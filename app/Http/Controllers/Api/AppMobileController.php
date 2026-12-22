<?php

namespace App\Http\Controllers\Api;

use App\Events\ChatMessageSent;
use App\Events\ConversationUpdated;
use App\Http\Controllers\Controller;
use App\Models\AppDevice;
use App\Models\CallCenterBroadcast;
use App\Models\CallCenterRecipient;
use App\Models\ChatMessage;
use App\Models\Conversation;
use App\Models\Setting;
use App\Services\BroadcastHelper;
use App\Services\WebChatBotService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class AppMobileController extends Controller
{
    public function __construct(
        protected WebChatBotService $engine
    ) {}

    /**
     * Devuelve el itinerario oficial de vuelos actualizado desde el panel CRM+.
     */
    public function itinerary(Request $request): JsonResponse
    {
        if (! $this->verifyAppSyncKey($request)) {
            return response()->json(['success' => false, 'message' => 'Clave de aplicación inválida.'], 401);
        }

        $itinerary = Setting::get('itinerary', []);
        $defaultWebUrl = config('services.airline.itinerario_web_url', 'https://tamep.bo/itinerarios');
        $defaultImageUrl = config('services.airline.itinerario_image_url', '');

        $effectiveImageUrl = $itinerary['image_url'] ?? null;
        $hasImage = false;

        if (! empty($itinerary['local_path']) && file_exists($itinerary['local_path'])) {
            $hasImage = true;
        } elseif (file_exists(public_path('images/itinerario.jpg'))) {
            $effectiveImageUrl = $effectiveImageUrl ?: url('images/itinerario.jpg');
            $hasImage = true;
        } elseif (file_exists(public_path('images/itinerario.png'))) {
            $effectiveImageUrl = $effectiveImageUrl ?: url('images/itinerario.png');
            $hasImage = true;
        } elseif (file_exists(public_path('images/itinerario.webp'))) {
            $effectiveImageUrl = $effectiveImageUrl ?: url('images/itinerario.webp');
            $hasImage = true;
        } elseif (! empty($defaultImageUrl)) {
            $effectiveImageUrl = $effectiveImageUrl ?: $defaultImageUrl;
            $hasImage = true;
        }

        return response()->json([
            'success' => true,
            'itinerary' => [
                'image_url' => $effectiveImageUrl,
                'web_url' => $itinerary['web_url'] ?? $defaultWebUrl,
                'caption' => trim((string) ($itinerary['caption'] ?? '')),
                'updated_at' => $itinerary['updated_at'] ?? null,
                'has_image' => $hasImage || ! empty($effectiveImageUrl),
            ],
        ]);
    }

    /**
     * Lista los avisos, promociones y alertas del usuario desde el hosting (bandeja Avisos).
     * Incluye tanto los enviados específicamente a su extensión/CI como los avisos globales (target_all).
     */
    public function notices(Request $request): JsonResponse
    {
        if (! $this->verifyAppSyncKey($request)) {
            return response()->json(['success' => false, 'message' => 'Clave de aplicación inválida.'], 401);
        }

        $identity = $this->resolveUserIdentity($request);
        if (! $identity['extension']) {
            return response()->json([
                'success' => false,
                'message' => 'Debes indicar la extensión o N° de carnet (CI) del usuario.',
            ], 422);
        }

        $extension = $identity['extension'];
        $limit = min(max((int) $request->query('limit', 50), 1), 100);
        $hasInboxCols = Schema::hasColumn('call_center_recipients', 'read_at');
        $hasBroadcastCols = Schema::hasColumn('call_center_broadcasts', 'target_all');

        // 1. Avisos dirigidos directamente al usuario
        $recipients = CallCenterRecipient::with('broadcast')
            ->where('extension', $extension)
            ->orderByDesc('id')
            ->limit($limit)
            ->get()
            ->filter(fn (CallCenterRecipient $r) => $r->broadcast !== null);

        $byBroadcastId = [];
        foreach ($recipients as $recipient) {
            $b = $recipient->broadcast;
            $byBroadcastId[$b->id] = $this->formatNotice($b, $recipient, $hasInboxCols, $hasBroadcastCols);
        }

        // 2. Avisos globales (target_all = true) que aún no tengan fila individual
        if ($hasBroadcastCols) {
            $globalBroadcasts = CallCenterBroadcast::where('target_all', true)
                ->orderByDesc('id')
                ->limit($limit)
                ->get();

            foreach ($globalBroadcasts as $b) {
                if (! isset($byBroadcastId[$b->id])) {
                    $byBroadcastId[$b->id] = $this->formatNotice($b, null, $hasInboxCols, true);
                }
            }
        }

        // Ordenar más recientes primero
        krsort($byBroadcastId);
        $notices = array_slice(array_values($byBroadcastId), 0, $limit);
        $unreadCount = count(array_filter($notices, fn (array $n) => ! $n['is_read']));

        return response()->json([
            'success' => true,
            'extension' => $extension,
            'unread_count' => $unreadCount,
            'total' => count($notices),
            'notices' => $notices,
        ]);
    }

    /**
     * Marca un aviso como leído en el hosting para métricas reales de lectura.
     */
    public function markNoticeRead(Request $request, CallCenterBroadcast $broadcast): JsonResponse
    {
        if (! $this->verifyAppSyncKey($request)) {
            return response()->json(['success' => false, 'message' => 'Clave de aplicación inválida.'], 401);
        }

        $identity = $this->resolveUserIdentity($request);
        if (! $identity['extension']) {
            return response()->json(['success' => false, 'message' => 'Extensión o CI requerido.'], 422);
        }

        $recipient = $this->findOrCreateRecipientForNotice($broadcast, $identity);

        if (Schema::hasColumn('call_center_recipients', 'read_at') && $recipient->read_at === null) {
            $recipient->update(['read_at' => now()]);
        }

        return response()->json([
            'success' => true,
            'message' => 'Aviso marcado como leído.',
            'notice_id' => $broadcast->id,
            'read_at' => $recipient->read_at?->toIso8601String() ?? now()->toIso8601String(),
        ]);
    }

    /**
     * Inicializa o retoma el chat de "Venta de Pasajes" de la app móvil en el CRM.
     */
    public function initChat(Request $request): JsonResponse
    {
        if (! $this->verifyAppSyncKey($request)) {
            return response()->json(['success' => false, 'message' => 'Clave de aplicación inválida.'], 401);
        }

        $identity = $this->resolveUserIdentity($request);
        if (! $identity['extension']) {
            return response()->json(['success' => false, 'message' => 'Extensión o CI requerido para iniciar chat.'], 422);
        }

        $conversation = $this->findOrCreateAppConversation($identity, $request);

        if (! $conversation->messages()->exists()) {
            $this->engine->replyMenuPrincipal($conversation);
        }

        $freshConv = $conversation->fresh(['assignedUser']);
        $messages = $freshConv->messages()
            ->with('agent:id,name')
            ->orderBy('id', 'asc')
            ->get()
            ->map(fn (ChatMessage $m) => $this->formatMessage($m));

        return response()->json([
            'success' => true,
            'conversation' => $this->formatConversation($freshConv),
            'messages' => $messages,
        ]);
    }

    /**
     * Inicia o retoma la conversación con un Agente de Ventas adjuntando el aviso/promoción
     * que el usuario estaba viendo en la pestaña "Avisos".
     */
    public function startChatFromNotice(Request $request): JsonResponse
    {
        if (! $this->verifyAppSyncKey($request)) {
            return response()->json(['success' => false, 'message' => 'Clave de aplicación inválida.'], 401);
        }

        $validated = $request->validate([
            'broadcast_id' => 'required|integer|exists:call_center_broadcasts,id',
            'extension' => 'nullable|string|max:30',
            'ci' => 'nullable|string|max:30',
            'display_name' => 'nullable|string|max:120',
            'phone' => 'nullable|string|max:30',
            'message' => 'nullable|string|max:1000',
        ]);

        $identity = $this->resolveUserIdentity($request);
        if (! $identity['extension']) {
            return response()->json(['success' => false, 'message' => 'Extensión o CI requerido.'], 422);
        }

        /** @var CallCenterBroadcast $broadcast */
        $broadcast = CallCenterBroadcast::findOrFail($validated['broadcast_id']);

        // 1. Registrar lectura e inicio de contacto comercial en el destinatario del aviso
        $recipient = $this->findOrCreateRecipientForNotice($broadcast, $identity);
        $recipientUpdates = [];
        if (Schema::hasColumn('call_center_recipients', 'read_at') && $recipient->read_at === null) {
            $recipientUpdates['read_at'] = now();
        }
        if (Schema::hasColumn('call_center_recipients', 'chat_started_at')) {
            $recipientUpdates['chat_started_at'] = now();
        }
        if (! empty($recipientUpdates)) {
            $recipient->update($recipientUpdates);
        }

        // 2. Encontrar o crear la conversación de Venta de Pasajes (channel = 'app')
        $conversation = $this->findOrCreateAppConversation($identity, $request);

        $session = $conversation->session_data ?? [];
        $session['last_notice_id'] = $broadcast->id;
        $session['last_notice_title'] = $broadcast->title;

        // Derivar directamente a la cola de Agentes de Ventas (mantener human_live si ya estaba con agente)
        $nextStatus = $conversation->status === 'human_live' ? 'human_live' : 'waiting_agent';

        $conversation->update([
            'status' => $nextStatus,
            'current_state' => 'AGENT_HANDOFF',
            'source_type' => 'app_notice',
            'source_id' => (string) $broadcast->id,
            'headline' => Str::limit($broadcast->title, 150),
            'body' => Str::limit($broadcast->message, 250),
            'referral_data' => [
                'broadcast_id' => $broadcast->id,
                'title' => $broadcast->title,
                'category' => $broadcast->category ?? 'aviso',
                'image_url' => $this->resolvePublicImageUrl($broadcast),
                'started_at' => now()->toIso8601String(),
            ],
            'session_data' => $session,
            'last_interaction_at' => now(),
        ]);

        // 3. Registrar mensaje del cliente con contexto completo del aviso
        $customNote = $this->sanitizeInput($validated['message'] ?? null, 800);
        $noticeExcerpt = Str::limit(trim((string) $broadcast->message), 220);
        $userMessageText = "Consulta desde Aviso: {$broadcast->title}\n\"{$noticeExcerpt}\"";
        if ($customNote) {
            $userMessageText .= "\n\n{$customNote}";
        } else {
            $userMessageText .= "\n\nHola, estoy interesado en este aviso y deseo comunicarme con un agente de ventas.";
        }

        $noticeImageUrl = $this->resolvePublicImageUrl($broadcast);
        $userMsg = ChatMessage::create([
            'conversation_id' => $conversation->id,
            'sender' => 'user',
            'message' => $userMessageText,
            'media_url' => $noticeImageUrl,
            'media_type' => $noticeImageUrl ? 'image' : null,
        ]);

        BroadcastHelper::safeBroadcast(new ChatMessageSent($userMsg, $conversation->id, $conversation));

        // 4. Confirmación automática para el cliente en la app
        $ackMsg = ChatMessage::create([
            'conversation_id' => $conversation->id,
            'sender' => 'bot',
            'message' => "Hemos derivado tu consulta sobre \"{$broadcast->title}\" a un Agente de Ventas de TAMep. En breve te atenderá por este chat.",
        ]);

        BroadcastHelper::safeBroadcast(new ChatMessageSent($ackMsg, $conversation->id, $conversation));
        BroadcastHelper::safeBroadcast(new ConversationUpdated($conversation->fresh(['assignedUser', 'latestLead']), 'waiting_agent'));

        $freshConv = $conversation->fresh(['assignedUser']);
        $messages = $freshConv->messages()
            ->with('agent:id,name')
            ->orderBy('id', 'asc')
            ->get()
            ->map(fn (ChatMessage $m) => $this->formatMessage($m));

        return response()->json([
            'success' => true,
            'message' => 'Conversación iniciada con el agente de ventas.',
            'conversation' => $this->formatConversation($freshConv),
            'messages' => $messages,
        ], 201);
    }

    /**
     * Envía un mensaje (texto, botón o archivo adjunto) desde la pestaña "Venta de Pasajes".
     */
    public function sendChatMessage(Request $request): JsonResponse
    {
        if (! $this->verifyAppSyncKey($request)) {
            return response()->json(['success' => false, 'message' => 'Clave de aplicación inválida.'], 401);
        }

        $identity = $this->resolveUserIdentity($request);
        if (! $identity['extension']) {
            return response()->json(['success' => false, 'message' => 'Extensión o CI requerido.'], 422);
        }

        $validated = $request->validate([
            'message' => 'nullable|string|max:1000',
            'button_id' => 'nullable|string|max:50',
            'button_title' => 'nullable|string|max:100',
            'file' => 'nullable|file|mimes:jpeg,jpg,png,webp,pdf|mimetypes:image/jpeg,image/png,image/webp,application/pdf|max:5120',
        ]);

        $cleanText = (string) ($this->sanitizeInput($validated['message'] ?? '', 1000) ?? '');
        $buttonId = isset($validated['button_id']) ? $this->sanitizeInput($validated['button_id'], 50) : null;
        $buttonTitle = isset($validated['button_title']) ? $this->sanitizeInput($validated['button_title'], 100) : null;

        if ($cleanText === '' && empty($buttonId) && ! $request->hasFile('file')) {
            return response()->json(['success' => false, 'message' => 'El mensaje no puede estar vacío.'], 422);
        }

        $conversation = $this->findOrCreateAppConversation($identity, $request);

        $mediaUrl = null;
        $mediaType = null;

        if ($request->hasFile('file')) {
            $file = $request->file('file');
            $validationError = $this->validateUploadedFileSecurity($file);
            if ($validationError !== null) {
                return response()->json(['success' => false, 'message' => $validationError], 422);
            }

            $mimeToExt = [
                'image/jpeg' => 'jpg',
                'image/png' => 'png',
                'image/webp' => 'webp',
                'application/pdf' => 'pdf',
            ];
            $safeExt = $mimeToExt[(string) $file->getMimeType()] ?? 'bin';
            $filename = 'app_'.Str::uuid()->toString().'.'.$safeExt;
            $path = $file->storeAs('uploads/appchat', $filename, 'public');
            $mediaUrl = asset("storage/{$path}");
            $mediaType = $safeExt === 'pdf' ? 'document' : 'image';
        }

        if ($conversation->status === 'bot_active') {
            $this->engine->processIncomingMessage(
                conversation: $conversation,
                text: $cleanText ?: ($buttonTitle ?: (string) $buttonId),
                mediaUrl: $mediaUrl,
                mediaType: $mediaType,
                buttonId: $buttonId,
                buttonTitle: $buttonTitle
            );
        } else {
            $norm = Str::lower($cleanText);
            if (in_array($norm, ['menu', 'inicio', 'volver', 'bot'], true) || $buttonId === 'menu_volver') {
                $conversation->update([
                    'status' => 'bot_active',
                    'current_state' => 'MENU_PRINCIPAL',
                    'last_interaction_at' => now(),
                ]);
                BroadcastHelper::safeBroadcast(new ConversationUpdated($conversation, 'returned_to_bot'));
                $this->engine->processIncomingMessage(
                    conversation: $conversation,
                    text: 'menu',
                    buttonId: 'menu_volver',
                    buttonTitle: 'Menú Principal'
                );
            } else {
                $userMsg = ChatMessage::create([
                    'conversation_id' => $conversation->id,
                    'sender' => 'user',
                    'message' => $cleanText !== '' ? $cleanText : ($buttonTitle ?? ''),
                    'media_url' => $mediaUrl,
                    'media_type' => $mediaType,
                ]);

                $conversation->update(['last_interaction_at' => now()]);

                BroadcastHelper::safeBroadcast(new ChatMessageSent($userMsg, $conversation->id, $conversation));
                BroadcastHelper::safeBroadcast(new ConversationUpdated($conversation, 'new_message'));
            }
        }

        $freshConv = $conversation->fresh(['assignedUser']);
        $messages = $freshConv->messages()
            ->with('agent:id,name')
            ->orderBy('id', 'asc')
            ->get()
            ->map(fn (ChatMessage $m) => $this->formatMessage($m));

        return response()->json([
            'success' => true,
            'conversation' => $this->formatConversation($freshConv),
            'messages' => $messages,
        ]);
    }

    /**
     * Obtiene mensajes recientes (con soporte after_id) para la pestaña "Venta de Pasajes".
     */
    public function getChatMessages(Request $request): JsonResponse
    {
        if (! $this->verifyAppSyncKey($request)) {
            return response()->json(['success' => false, 'message' => 'Clave de aplicación inválida.'], 401);
        }

        $identity = $this->resolveUserIdentity($request);
        if (! $identity['extension']) {
            return response()->json(['success' => false, 'message' => 'Extensión o CI requerido.'], 422);
        }

        $appPhoneKey = 'app_'.$identity['extension'];
        $conversation = Conversation::where('channel', 'app')
            ->where('phone', $appPhoneKey)
            ->first();

        if (! $conversation) {
            return response()->json([
                'success' => true,
                'conversation' => null,
                'messages' => [],
            ]);
        }

        $afterId = (int) $request->query('after_id', 0);
        $query = $conversation->messages()
            ->with('agent:id,name')
            ->orderBy('id', 'asc');

        if ($afterId > 0) {
            $query->where('id', '>', $afterId);
        }

        $messages = $query->get()->map(fn (ChatMessage $m) => $this->formatMessage($m));

        return response()->json([
            'success' => true,
            'conversation' => $this->formatConversation($conversation->fresh(['assignedUser'])),
            'messages' => $messages,
        ]);
    }

    /**
     * Resuelve la identidad del usuario móvil a partir de extension o ci (cruzando con app_devices).
     */
    protected function resolveUserIdentity(Request $request): array
    {
        $rawExt = trim((string) ($request->input('extension') ?? $request->query('extension') ?? ''));
        $rawCi = trim((string) ($request->input('ci') ?? $request->query('ci') ?? ''));
        $rawName = $this->sanitizeInput((string) ($request->input('display_name') ?? $request->input('name') ?? ''), 120);
        $rawPhone = preg_replace('/[^\d+]/', '', (string) ($request->input('phone') ?? '')) ?: null;

        /** @var AppDevice|null $device */
        $device = null;
        if (Schema::hasTable('app_devices')) {
            if ($rawExt !== '') {
                $device = AppDevice::where('extension', $rawExt)->first();
            }
            if (! $device && $rawCi !== '') {
                $normCi = AppDevice::normalizeCi($rawCi);
                if ($normCi) {
                    $device = AppDevice::where('ci_normalized', $normCi)->first();
                }
            }
        }

        $extension = $rawExt !== '' ? $rawExt : ($device?->extension ?? null);
        if (! $extension && $rawCi !== '') {
            $normCi = AppDevice::normalizeCi($rawCi);
            $extension = $normCi ? 'ci_'.$normCi : null;
        }

        return [
            'extension' => $extension ? preg_replace('/[^0-9A-Za-z._-]/', '', $extension) : null,
            'ci' => $rawCi !== '' ? strtoupper($rawCi) : ($device?->ci ?? null),
            'display_name' => $rawName ?: ($device?->display_name ?? null),
            'phone' => $rawPhone ?: ($device?->phone ?? null),
            'device' => $device,
        ];
    }

    /**
     * Encuentra o crea el registro de destinatario de un aviso para registrar lectura / chat.
     */
    protected function findOrCreateRecipientForNotice(CallCenterBroadcast $broadcast, array $identity): CallCenterRecipient
    {
        $recipient = CallCenterRecipient::where('broadcast_id', $broadcast->id)
            ->where('extension', $identity['extension'])
            ->first();

        if ($recipient) {
            return $recipient;
        }

        $data = [
            'broadcast_id' => $broadcast->id,
            'extension' => $identity['extension'],
            'extension_name' => $identity['display_name'] ?: "Usuario Ext. {$identity['extension']}",
            'status' => 'sent',
            'response_message' => 'Leído desde bandeja Avisos de la App',
            'sent_at' => $broadcast->created_at ?? now(),
        ];

        if (Schema::hasColumn('call_center_recipients', 'delivery_channel')) {
            $data['delivery_channel'] = 'app_inbox';
        }

        return CallCenterRecipient::create($data);
    }

    /**
     * Encuentra o crea la conversación única del usuario en el canal 'app'.
     */
    protected function findOrCreateAppConversation(array $identity, Request $request): Conversation
    {
        $appPhoneKey = 'app_'.$identity['extension'];
        $conversation = Conversation::where('channel', 'app')
            ->where('phone', $appPhoneKey)
            ->first();

        $displayName = $identity['display_name'] ?: "Usuario App ({$identity['extension']})";

        if (! $conversation) {
            return Conversation::create([
                'phone' => $appPhoneKey,
                'channel' => 'app',
                'visitor_ip' => (string) $request->ip(),
                'visitor_user_agent' => substr((string) $request->userAgent(), 0, 500),
                'contact_name' => $displayName,
                'status' => 'bot_active',
                'current_state' => 'MENU_PRINCIPAL',
                'last_interaction_at' => now(),
                'session_data' => [
                    'extension' => $identity['extension'],
                    'ci' => $identity['ci'],
                    'contact_phone' => $identity['phone'],
                    'passenger_name' => $displayName,
                ],
            ]);
        }

        $session = $conversation->session_data ?? [];
        $updates = [];

        if (! empty($identity['display_name']) && $identity['display_name'] !== $conversation->contact_name) {
            $updates['contact_name'] = $identity['display_name'];
            $session['passenger_name'] = $identity['display_name'];
        }
        if (! empty($identity['ci'])) {
            $session['ci'] = $identity['ci'];
        }
        if (! empty($identity['phone'])) {
            $session['contact_phone'] = $identity['phone'];
        }
        $session['extension'] = $identity['extension'];

        $updates['session_data'] = $session;
        $conversation->update($updates);

        return $conversation;
    }

    protected function resolvePublicImageUrl(CallCenterBroadcast $broadcast): ?string
    {
        if (! empty($broadcast->image_path)) {
            return asset('storage/'.ltrim($broadcast->image_path, '/'));
        }

        return $broadcast->image_url ?: null;
    }

    protected function formatNotice(
        CallCenterBroadcast $broadcast,
        ?CallCenterRecipient $recipient,
        bool $hasInboxCols,
        bool $hasBroadcastCols
    ): array {
        $readAt = ($hasInboxCols && $recipient?->read_at) ? $recipient->read_at->toIso8601String() : null;
        $chatStartedAt = ($hasInboxCols && $recipient?->chat_started_at) ? $recipient->chat_started_at->toIso8601String() : null;

        return [
            'id' => $broadcast->id,
            'recipient_id' => $recipient?->id,
            'title' => $broadcast->title,
            'category' => $hasBroadcastCols ? ($broadcast->category ?: 'aviso') : 'aviso',
            'content' => $broadcast->message,
            'image_url' => $this->resolvePublicImageUrl($broadcast),
            'cta_label' => $hasBroadcastCols ? ($broadcast->cta_label ?: 'Contactar con Agente de Ventas') : 'Contactar con Agente de Ventas',
            'created_at' => $broadcast->created_at?->toIso8601String(),
            'read_at' => $readAt,
            'is_read' => $readAt !== null,
            'chat_started_at' => $chatStartedAt,
        ];
    }

    protected function formatConversation(Conversation $conv): array
    {
        return [
            'id' => $conv->id,
            'status' => $conv->status,
            'channel' => $conv->channel,
            'contact_name' => $conv->contact_name,
            'current_state' => $conv->current_state,
            'assigned_agent' => $conv->assignedUser?->name,
            'last_interaction_at' => $conv->last_interaction_at?->toIso8601String(),
        ];
    }

    protected function formatMessage(ChatMessage $msg): array
    {
        return [
            'id' => $msg->id,
            'sender' => $msg->sender,
            'message' => $msg->message,
            'media_url' => $msg->media_url,
            'media_type' => $msg->media_type,
            'buttons' => $msg->buttons,
            'agent_name' => $msg->agent?->name,
            'created_at' => $msg->created_at?->toIso8601String(),
        ];
    }

    protected function sanitizeInput(?string $value, int $maxLength = 1000): ?string
    {
        if ($value === null) {
            return null;
        }
        $clean = strip_tags($value);
        $clean = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $clean) ?? $clean;
        $clean = trim($clean);

        return $clean !== '' ? mb_substr($clean, 0, $maxLength) : null;
    }

    protected function validateUploadedFileSecurity(UploadedFile $file): ?string
    {
        $realPath = $file->getRealPath();
        if (! $realPath || ! is_readable($realPath)) {
            return 'No se pudo verificar la integridad del archivo adjunto.';
        }

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $detectedMime = (string) $finfo->file($realPath);
        $allowedMimes = ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'];

        if (! in_array($detectedMime, $allowedMimes, true)) {
            return 'Tipo de archivo no permitido por políticas de seguridad.';
        }

        $rawContent = (string) file_get_contents($realPath, false, null, 0, 65536);
        if (preg_match('/(<\?php|<\?=|<script\b|phar:\/\/)/i', $rawContent)) {
            return 'El archivo contiene contenido no permitido por seguridad.';
        }

        if ($detectedMime === 'application/pdf') {
            if (! str_starts_with($rawContent, '%PDF-')) {
                return 'El documento PDF no posee una firma binaria válida.';
            }
        } else {
            $imgInfo = @getimagesize($realPath);
            if ($imgInfo === false || ($imgInfo[0] ?? 0) <= 0 || ($imgInfo[1] ?? 0) <= 0) {
                return 'El archivo de imagen no es válido o está corrupto.';
            }
        }

        return null;
    }

    protected function verifyAppSyncKey(Request $request): bool
    {
        $configuredKey = trim((string) config('services.app_sync.api_key', ''));
        if ($configuredKey === '') {
            return true;
        }

        $providedKey = trim((string) $request->header('X-App-Key', ''));

        return $providedKey !== '' && hash_equals($configuredKey, $providedKey);
    }
}
