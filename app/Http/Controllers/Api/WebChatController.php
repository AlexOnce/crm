<?php

namespace App\Http\Controllers\Api;

use App\Events\ChatMessageSent;
use App\Events\ConversationUpdated;
use App\Http\Controllers\Controller;
use App\Models\ChatMessage;
use App\Models\Conversation;
use App\Services\BroadcastHelper;
use App\Services\WebChatBotService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class WebChatController extends Controller
{
    /**
     * Tiempo máximo de inactividad de una sesión de chat web (en horas).
     */
    protected const SESSION_TTL_HOURS = 24;

    public function __construct(
        protected WebChatBotService $engine
    ) {}

    /**
     * Obtiene la conversación activa a partir del token del visitante.
     * Verifica el hash SHA-256 (con compatibilidad retroactiva) y valida expiración TTL.
     */
    protected function getConversationByToken(Request $request): ?Conversation
    {
        $rawToken = $request->header('X-Visitor-Token') ?? $request->input('visitor_token');
        if (! $rawToken || ! is_string($rawToken) || strlen($rawToken) < 20 || strlen($rawToken) > 64) {
            return null;
        }

        // Validar solo caracteres alfanuméricos permitidos en el token
        if (! preg_match('/^[a-zA-Z0-9]+$/', $rawToken)) {
            return null;
        }

        $hashedToken = hash('sha256', $rawToken);

        $conversation = Conversation::where('channel', 'web')
            ->where(function ($q) use ($hashedToken, $rawToken) {
                $q->where('visitor_token', $hashedToken)
                    ->orWhere('visitor_token', $rawToken);
            })
            ->first();

        if (! $conversation) {
            return null;
        }

        // Expiración automática por inactividad (TTL 24 horas)
        if ($conversation->last_interaction_at && $conversation->last_interaction_at->lt(now()->subHours(self::SESSION_TTL_HOURS))) {
            $conversation->update([
                'visitor_token' => null,
                'status' => 'bot_active',
                'current_state' => 'MENU_PRINCIPAL',
            ]);

            return null;
        }

        // Vinculación estricta de sesión al User-Agent (Anti-Session Hijacking / Anti-Falsificación)
        $currentUaHash = hash('sha256', substr((string) $request->userAgent(), 0, 500));
        $storedUaHash = $conversation->session_data['ua_hash'] ?? null;
        if ($storedUaHash && ! hash_equals($storedUaHash, $currentUaHash)) {
            return null;
        }

        // Migrar transparentemente tokens antiguos en texto plano a SHA-256
        if ($conversation->visitor_token === $rawToken) {
            $conversation->update(['visitor_token' => $hashedToken]);
        }

        return $conversation;
    }

    /**
     * Sanitiza nombres y textos eliminando etiquetas HTML y caracteres de control.
     */
    protected function sanitizeInput(?string $value, int $maxLength = 100): ?string
    {
        if ($value === null) {
            return null;
        }
        $clean = strip_tags($value);
        $clean = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $clean) ?? $clean;
        $clean = trim(preg_replace('/\s+/u', ' ', $clean) ?? $clean);

        return $clean !== '' ? mb_substr($clean, 0, $maxLength) : null;
    }

    /**
     * Inicializar o reanudar sesión de Chat Web para un visitante.
     */
    public function init(Request $request): JsonResponse
    {
        $rawHeaderToken = $request->header('X-Visitor-Token') ?? $request->input('visitor_token');
        $conversation = $this->getConversationByToken($request);
        $fromIdentification = $request->boolean('from_identification');

        // Protección Honeypot anti-bots: si un bot llena el campo oculto 'website', rechazar
        if ($request->filled('website')) {
            return response()->json([
                'success' => false,
                'message' => 'Solicitud rechazada por validación de seguridad.',
            ], 422);
        }

        // Validar aceptación obligatoria de normativas EPTAM y formato de datos al identificarse
        if ($fromIdentification || ! $conversation) {
            if ($fromIdentification && (! $request->boolean('terms_accepted') || ! $request->boolean('privacy_accepted'))) {
                return response()->json([
                    'success' => false,
                    'message' => 'Debes aceptar los Términos y Condiciones y la Política de Privacidad de EPTAM para iniciar el chat.',
                ], 422);
            }

            if ($fromIdentification) {
                $cleanCheckName = $this->sanitizeInput((string) $request->input('name', ''), 80) ?? '';
                $cleanCheckPhone = preg_replace('/[^\d+]/', '', (string) $request->input('phone', '')) ?? '';

                if (mb_strlen($cleanCheckName) < 3 || ! preg_match('/^[\p{L}\s.\'-]{3,80}$/u', $cleanCheckName)) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Por favor ingresa un nombre y apellido válido (solo letras, mínimo 3 caracteres).',
                    ], 422);
                }

                if (! preg_match('/^(?:\+?591)?[567]\d{7}$/', $cleanCheckPhone)) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Por favor ingresa un número de celular válido de Bolivia (8 dígitos, iniciando con 5, 6 o 7).',
                    ], 422);
                }
            }
        }

        $rawTokenToReturn = null;

        if (! $conversation) {
            $ip = (string) $request->ip();
            $rateKey = 'webchat_create_session:'.$ip;
            if (RateLimiter::tooManyAttempts($rateKey, 10)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Demasiados intentos de inicio de sesión desde tu conexión. Por favor espera unos minutos.',
                ], 429);
            }
            RateLimiter::hit($rateKey, 600);

            $rawTokenToReturn = Str::random(48);
            $hashedToken = hash('sha256', $rawTokenToReturn);
            $ua = substr((string) $request->userAgent(), 0, 500);
            $name = $request->filled('name') ? $this->sanitizeInput((string) $request->input('name'), 80) : null;
            $phone = $request->filled('phone') ? substr(preg_replace('/[^\d+]/', '', (string) $request->input('phone')) ?? '', 0, 20) : null;

            // Generar identificador telefónico interno único para la sesión web
            $dummyPhone = 'web_'.substr(md5($hashedToken.microtime(true)), 0, 16);

            $conversation = Conversation::create([
                'phone' => $dummyPhone,
                'channel' => 'web',
                'visitor_token' => $hashedToken,
                'visitor_ip' => $ip,
                'visitor_user_agent' => $ua,
                'contact_name' => $name,
                'status' => 'bot_active',
                'current_state' => 'MENU_PRINCIPAL',
                'last_interaction_at' => now(),
                'session_data' => [
                    'contact_phone' => $phone,
                    'passenger_name' => $name,
                    'terms_accepted' => $request->boolean('terms_accepted', true),
                    'privacy_accepted' => $request->boolean('privacy_accepted', true),
                    'policies_accepted_at' => now()->toIso8601String(),
                    'consent_ip' => $ip,
                    'ua_hash' => hash('sha256', $ua),
                ],
            ]);

            // Enviar saludo inicial y menú automático del bot directamente con opciones interactivas
            $this->engine->replyMenuPrincipal($conversation);
        } else {
            $rawTokenToReturn = is_string($rawHeaderToken) ? $rawHeaderToken : '';
            // Si ya existe la conversación pero se envían datos actualizados de identificación
            $updates = [];
            $session = $conversation->session_data ?? [];

            if ($request->filled('name')) {
                $cleanName = $this->sanitizeInput((string) $request->input('name'), 80);
                if (! empty($cleanName) && $cleanName !== $conversation->contact_name) {
                    $updates['contact_name'] = $cleanName;
                    $session['passenger_name'] = $cleanName;
                }
            }
            if ($request->filled('phone')) {
                $cleanPhone = substr(preg_replace('/[^\d+]/', '', (string) $request->input('phone')) ?? '', 0, 20);
                if (! empty($cleanPhone)) {
                    $session['contact_phone'] = $cleanPhone;
                }
            }

            if ($fromIdentification) {
                $session['terms_accepted'] = $request->boolean('terms_accepted', true);
                $session['privacy_accepted'] = $request->boolean('privacy_accepted', true);
                $session['policies_accepted_at'] = now()->toIso8601String();
                $session['consent_ip'] = (string) $request->ip();
            }

            $hasMessages = $conversation->messages()->exists();

            // Si viene desde la identificación o si no tiene mensajes previos, activar bot en menú principal
            if (! $hasMessages || ($fromIdentification && $conversation->status !== 'human_live')) {
                $updates['status'] = 'bot_active';
                $updates['current_state'] = 'MENU_PRINCIPAL';
                $updates['assigned_user_id'] = null;
            }

            $updates['last_interaction_at'] = now();
            $updates['session_data'] = $session;
            $conversation->update($updates);

            // Enviar primer mensaje con las opciones disponibles de inmediato
            if (! $hasMessages || ($fromIdentification && $conversation->status !== 'human_live')) {
                $this->engine->replyMenuPrincipal($conversation);
            }
        }

        $messages = $conversation->messages()
            ->with('agent:id,name')
            ->orderBy('id', 'asc')
            ->get()
            ->map(fn ($m) => $this->formatMessage($m));

        return response()->json([
            'success' => true,
            'token' => $rawTokenToReturn,
            'conversation' => [
                'status' => $conversation->status,
                'contact_name' => $conversation->contact_name,
                'current_state' => $conversation->current_state,
                'assigned_agent' => $conversation->assignedUser?->name,
                'last_interaction_at' => $conversation->last_interaction_at,
            ],
            'messages' => $messages,
        ]);
    }

    /**
     * Enviar mensaje desde la web hacia el CRM / Chatbot.
     */
    public function sendMessage(Request $request): JsonResponse
    {
        $conversation = $this->getConversationByToken($request);

        if (! $conversation) {
            return response()->json([
                'success' => false,
                'message' => 'Sesión de chat inválida o expirada.',
            ], 401);
        }

        $validated = $request->validate([
            'message' => 'nullable|string|max:1000',
            'button_id' => 'nullable|string|max:50',
            'button_title' => 'nullable|string|max:100',
            'file' => 'nullable|file|mimes:jpeg,jpg,png,webp,pdf|mimetypes:image/jpeg,image/png,image/webp,application/pdf|max:5120',
        ]);

        $rawText = $validated['message'] ?? '';
        $buttonId = isset($validated['button_id']) ? $this->sanitizeInput($validated['button_id'], 50) : null;
        $buttonTitle = isset($validated['button_title']) ? $this->sanitizeInput($validated['button_title'], 100) : null;

        // Sanitización estricta anti-XSS y caracteres de control
        $cleanText = (string) ($this->sanitizeInput($rawText, 1000) ?? '');

        if (empty($cleanText) && empty($buttonId) && ! $request->hasFile('file')) {
            return response()->json([
                'success' => false,
                'message' => 'El mensaje no puede estar vacío.',
            ], 422);
        }

        $mediaUrl = null;
        $mediaType = null;

        if ($request->hasFile('file')) {
            $file = $request->file('file');
            $validationError = $this->validateUploadedFileSecurity($file);
            if ($validationError !== null) {
                return response()->json([
                    'success' => false,
                    'message' => $validationError,
                ], 422);
            }

            $mimeToExt = [
                'image/jpeg' => 'jpg',
                'image/png' => 'png',
                'image/webp' => 'webp',
                'application/pdf' => 'pdf',
            ];
            $realMime = (string) $file->getMimeType();
            $safeExt = $mimeToExt[$realMime] ?? 'bin';
            $filename = 'web_'.Str::uuid()->toString().'.'.$safeExt;
            $path = $file->storeAs('uploads/webchat', $filename, 'public');
            $mediaUrl = asset("storage/{$path}");
            $mediaType = $safeExt === 'pdf' ? 'document' : 'image';
        }

        // Si la conversación está en bot_active, procesar a través del motor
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
            // Conversación atendida por asesor humano o en espera (waiting_agent / human_live)
            // Verificar si el usuario solicita reiniciar al menú del bot
            $norm = Str::lower($cleanText);
            if (in_array($norm, ['menu', 'inicio', 'volver', 'bot']) || $buttonId === 'menu_volver') {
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

                // Notificar en vivo al panel del agente en CRM
                BroadcastHelper::safeBroadcast(new ChatMessageSent($userMsg, $conversation->id, $conversation));
                BroadcastHelper::safeBroadcast(new ConversationUpdated($conversation, 'new_message'));
            }
        }

        $freshConv = $conversation->fresh(['assignedUser']);
        $newMessages = $freshConv->messages()
            ->with('agent:id,name')
            ->orderBy('id', 'asc')
            ->get()
            ->map(fn ($m) => $this->formatMessage($m));

        return response()->json([
            'success' => true,
            'conversation' => [
                'status' => $freshConv->status,
                'contact_name' => $freshConv->contact_name,
                'current_state' => $freshConv->current_state,
                'assigned_agent' => $freshConv->assignedUser?->name,
                'last_interaction_at' => $freshConv->last_interaction_at,
            ],
            'messages' => $newMessages,
        ]);
    }

    /**
     * Obtener mensajes recientes (polling reactivo o sincronización).
     */
    public function getMessages(Request $request): JsonResponse
    {
        $conversation = $this->getConversationByToken($request);

        if (! $conversation) {
            return response()->json([
                'success' => false,
                'message' => 'Sesión no encontrada.',
            ], 401);
        }

        $afterId = (int) $request->query('after_id', 0);

        $query = $conversation->messages()
            ->with('agent:id,name')
            ->orderBy('id', 'asc');

        if ($afterId > 0) {
            $query->where('id', '>', $afterId);
        }

        $messages = $query->get()->map(fn ($m) => $this->formatMessage($m));

        $freshConv = $conversation->fresh(['assignedUser']);

        return response()->json([
            'success' => true,
            'conversation' => [
                'status' => $freshConv->status,
                'contact_name' => $freshConv->contact_name,
                'current_state' => $freshConv->current_state,
                'assigned_agent' => $freshConv->assignedUser?->name,
                'last_interaction_at' => $freshConv->last_interaction_at,
            ],
            'messages' => $messages,
        ]);
    }

    /**
     * Actualizar datos del pasajero / visitante (Nombre, Teléfono).
     */
    public function updateContact(Request $request): JsonResponse
    {
        $conversation = $this->getConversationByToken($request);

        if (! $conversation) {
            return response()->json([
                'success' => false,
                'message' => 'Sesión no encontrada.',
            ], 401);
        }

        $validated = $request->validate([
            'name' => 'nullable|string|max:100',
            'phone' => 'nullable|string|max:30',
        ]);

        $updates = [];
        $session = $conversation->session_data ?? [];

        if (! empty($validated['name'])) {
            $updates['contact_name'] = strip_tags(trim($validated['name']));
            $session['passenger_name'] = $updates['contact_name'];
        }

        if (! empty($validated['phone'])) {
            $cleanPhone = preg_replace('/[^\d+]/', '', $validated['phone']);
            $session['contact_phone'] = $cleanPhone;
        }

        $updates['session_data'] = $session;
        $conversation->update($updates);

        BroadcastHelper::safeBroadcast(new ConversationUpdated($conversation->fresh(), 'contact_updated'));

        return response()->json([
            'success' => true,
            'conversation' => [
                'contact_name' => $conversation->contact_name,
                'phone' => $session['contact_phone'] ?? $conversation->phone,
            ],
        ]);
    }

    /**
     * Cerrar e invalidar de forma segura la sesión actual cuando el usuario reinicia el chat.
     */
    public function closeSession(Request $request): JsonResponse
    {
        $conversation = $this->getConversationByToken($request);

        if (! $conversation) {
            return response()->json([
                'success' => true,
                'message' => 'Sesión ya cerrada o expirada.',
            ]);
        }

        $wasWithAgent = in_array($conversation->status, ['waiting_agent', 'human_live'], true);
        $session = $conversation->session_data ?? [];
        $session['closed_at'] = now()->toIso8601String();
        unset($session['visitor_token']);

        $conversation->update([
            'visitor_token' => null,
            'status' => 'bot_active',
            'current_state' => 'MENU_PRINCIPAL',
            'session_data' => $session,
            'last_interaction_at' => now(),
        ]);

        if ($wasWithAgent) {
            $closeMsg = ChatMessage::create([
                'conversation_id' => $conversation->id,
                'sender' => 'bot',
                'message' => '🔄 El pasajero finalizó o reinició su sesión de chat desde la página web.',
            ]);
            BroadcastHelper::safeBroadcast(new ChatMessageSent($closeMsg, $conversation->id, $conversation));
            BroadcastHelper::safeBroadcast(new ConversationUpdated($conversation, 'returned_to_bot'));
        }

        return response()->json([
            'success' => true,
            'message' => 'Sesión de chat finalizada e invalidada correctamente.',
        ]);
    }

    /**
     * Inspecciona los Magic Bytes reales, estructura de imagen/PDF y descarta payloads maliciosos (OWASP File Upload).
     */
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

        // Inspeccionar contenido en busca de firmas de código ejecutable o scripts inyectados (polyglots)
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

    /**
     * Formatear el mensaje de forma segura para el frontend público.
     */
    protected function formatMessage(ChatMessage $msg): array
    {
        return [
            'id' => $msg->id,
            'sender' => $msg->sender, // 'user', 'bot', 'agent'
            'message' => $msg->message,
            'media_url' => $msg->media_url,
            'media_type' => $msg->media_type,
            'buttons' => $msg->buttons,
            'agent_name' => $msg->agent?->name,
            'created_at' => $msg->created_at?->toIso8601String(),
        ];
    }
}

