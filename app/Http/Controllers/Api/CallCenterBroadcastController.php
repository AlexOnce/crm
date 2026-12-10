<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AppDevice;
use App\Models\CallCenterBroadcast;
use App\Models\CallCenterRecipient;
use App\Services\FirebaseFcmService;
use App\Services\IssabelAmiService;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class CallCenterBroadcastController extends Controller
{
    /**
     * Consulta el estado del servicio de Avisos App (Hosting + Firebase FCM) y estado secundario de Issabel PBX.
     */
    public function status(IssabelAmiService $amiService, FirebaseFcmService $fcmService): JsonResponse
    {
        try {
            $test = $amiService->testConnection();
        } catch (\Throwable $e) {
            $test = [
                'success' => false,
                'message' => $e->getMessage(),
                'error_type' => 'connection_error',
            ];
        }

        $hasDevicesTable = Schema::hasTable('app_devices');
        $registeredAppCount = $hasDevicesTable
            ? AppDevice::where('is_active', true)->count()
            : 0;
        $pushReadyCount = $hasDevicesTable
            ? AppDevice::where('is_active', true)->whereNotNull('fcm_token')->where('fcm_token', '!=', '')->count()
            : 0;
        $ciLinkedCount = $hasDevicesTable
            ? AppDevice::where('is_active', true)->whereNotNull('ci')->where('ci', '!=', '')->count()
            : 0;

        return response()->json([
            'success' => true,
            'hosting_ready' => true,
            'connected' => (bool) ($test['success'] ?? false),
            'banner' => $test['banner'] ?? null,
            'message' => $test['message'] ?? '',
            'error_type' => $test['error_type'] ?? null,
            'diagnostic' => $test['diagnostic'] ?? null,
            'host' => $test['host'] ?? config('services.issabel.host'),
            'port' => $test['port'] ?? config('services.issabel.port'),
            'source_extension' => config('services.issabel.source_extension'),
            'sip_driver' => config('services.issabel.sip_driver'),
            'fcm_configured' => $fcmService->isConfigured(),
            'fcm_project_id' => $fcmService->getProjectId(),
            'registered_app_count' => $registeredAppCount,
            'push_ready_count' => $pushReadyCount,
            'ci_linked_count' => $ciLinkedCount,
        ]);
    }

    /**
     * Obtiene el directorio unificado de destinatarios:
     * combina dispositivos registrados en el hosting (app_devices) con usuarios de Issabel PBX (si responde).
     */
    public function extensions(IssabelAmiService $amiService): JsonResponse
    {
        $peers = [];
        try {
            $peers = $amiService->getExtensions();
        } catch (\Throwable $e) {
            Log::warning('CallCenterBroadcast: No se pudo consultar directorio Issabel (se usará app_devices del hosting)', [
                'error' => $e->getMessage(),
            ]);
        }

        $devicesByExt = Schema::hasTable('app_devices')
            ? AppDevice::where('is_active', true)->get()->keyBy('extension')
            : collect();

        $enrichedByExt = [];
        $pushReadyCount = 0;
        $ciLinkedCount = 0;
        $passengerCount = 0;
        $corporateCount = 0;
        $hasUserTypeCol = Schema::hasTable('app_devices') && Schema::hasColumn('app_devices', 'user_type');

        // 1. Procesar usuarios presentes en Issabel y enriquecer con app_devices
        foreach ($peers as $peer) {
            $ext = trim((string) ($peer['extension'] ?? ''));
            if ($ext === '') {
                continue;
            }

            /** @var AppDevice|null $device */
            $device = $devicesByExt->get($ext);

            $resolvedCi = trim((string) ($device?->ci ?: ($peer['ci'] ?? '')));
            $resolvedName = trim((string) ($peer['name'] ?? ''));
            if (($resolvedName === '' || str_starts_with($resolvedName, 'Usuario Ext.')) && ! empty($device?->display_name)) {
                $resolvedName = $device->display_name;
            }
            $resolvedEmail = $device?->email ?: ($peer['email'] ?? null);
            $userType = AppDevice::inferUserType(
                $ext,
                $resolvedEmail,
                $hasUserTypeCol ? ($device?->user_type ?: null) : null
            );
            $hasPush = ! empty($device?->fcm_token);

            $enrichedByExt[$ext] = array_merge($peer, [
                'extension' => $ext,
                'user_type' => $userType,
                'name' => $resolvedName !== '' ? $resolvedName : "Usuario Ext. {$ext}",
                'ci' => $resolvedCi,
                'has_push' => $hasPush,
                'app_registered' => $device !== null,
                'platform' => $device?->platform,
                'phone' => $device?->phone,
                'email' => $resolvedEmail,
                'last_seen_at' => $device?->last_seen_at?->toIso8601String(),
            ]);
        }

        // 2. Incorporar usuarios registrados directamente en el hosting (app_devices) que no estén en Issabel
        foreach ($devicesByExt as $ext => $device) {
            $extKey = trim((string) $ext);
            if ($extKey === '' || isset($enrichedByExt[$extKey])) {
                continue;
            }

            $userType = AppDevice::inferUserType(
                $extKey,
                $device->email,
                $hasUserTypeCol ? ($device->user_type ?: null) : null
            );

            $enrichedByExt[$extKey] = [
                'extension' => $extKey,
                'user_type' => $userType,
                'name' => $device->display_name ?: "Usuario App ({$extKey})",
                'ci' => trim((string) ($device->ci ?? '')),
                'online' => false,
                'status' => 'App Hosting',
                'has_push' => ! empty($device->fcm_token),
                'app_registered' => true,
                'platform' => $device->platform,
                'phone' => $device->phone,
                'email' => $device->email,
                'last_seen_at' => $device->last_seen_at?->toIso8601String(),
            ];
        }

        $enriched = array_values($enrichedByExt);
        usort($enriched, function (array $a, array $b) {
            if (($a['has_push'] ?? false) !== ($b['has_push'] ?? false)) {
                return ($b['has_push'] ?? false) <=> ($a['has_push'] ?? false);
            }
            if (($a['online'] ?? false) !== ($b['online'] ?? false)) {
                return ($b['online'] ?? false) <=> ($a['online'] ?? false);
            }

            return strnatcasecmp((string) ($a['name'] ?? ''), (string) ($b['name'] ?? ''));
        });

        foreach ($enriched as $item) {
            if (! empty($item['has_push'])) {
                $pushReadyCount++;
            }
            if (! empty($item['ci'])) {
                $ciLinkedCount++;
            }
            if (($item['user_type'] ?? 'passenger') === 'corporate') {
                $corporateCount++;
            } else {
                $passengerCount++;
            }
        }

        $onlineCount = count(array_filter($enriched, fn ($p) => ! empty($p['online'])));

        return response()->json([
            'success' => true,
            'extensions' => $enriched,
            'total' => count($enriched),
            'passenger_count' => $passengerCount,
            'corporate_count' => $corporateCount,
            'online_count' => $onlineCount,
            'push_ready_count' => $pushReadyCount,
            'ci_linked_count' => $ciLinkedCount,
        ]);
    }

    /**
     * Sube una imagen para el aviso y la aloja directamente en el hosting público del CRM.
     */
    public function uploadImage(Request $request): JsonResponse
    {
        $request->validate([
            'image' => 'required|file|image|mimes:jpeg,png,jpg,webp,gif|max:10240',
        ]);

        $file = $request->file('image');
        $filename = 'aviso_'.date('Ymd_His').'_'.uniqid().'.'.$file->getClientOriginalExtension();

        // Almacenamiento en el hosting CRM (URL HTTPS confiable para la App y Push FCM)
        $path = $file->storeAs('callcenter', $filename, 'public');
        $hostingImageUrl = asset('storage/'.$path);

        return response()->json([
            'success' => true,
            'message' => 'Imagen alojada correctamente en el servidor.',
            'image_url' => $hostingImageUrl,
            'image_path' => $path,
            'image_size' => $file->getSize(),
            'image_mime' => $file->getMimeType(),
            'image_name' => $file->getClientOriginalName(),
        ]);
    }

    /**
     * Publica un Aviso / Promoción / Alerta desde el hosting CRM exclusivamente hacia la bandeja
     * "Avisos / Anuncios" de la App Móvil y dispara notificación Push FCM en tiempo real.
     * No envía copias SIP MESSAGE para evitar que las alertas aparezcan como chats en cuentas corporativas.
     */
    public function send(Request $request, FirebaseFcmService $fcmService): JsonResponse
    {
        $validated = $request->validate([
            'title' => 'required|string|max:150',
            'category' => 'nullable|string|in:aviso,promocion,alerta,vuelo',
            'target_audience' => 'nullable|string|in:passenger,corporate,mixed',
            'message' => 'required|string|max:2000',
            'cta_label' => 'nullable|string|max:80',
            'target_all' => 'nullable|boolean',
            'extensions' => 'required|array|min:1',
            'extensions.*' => 'required|string|max:30',
            'extension_names' => 'nullable|array',
            'extension_names.*' => 'nullable|string|max:120',
            'source_extension' => 'nullable|string|max:30',
            'image_url' => 'nullable|string|max:500',
            'image_path' => 'nullable|string|max:255',
            'image_size' => 'nullable|integer',
            'image_mime' => 'nullable|string|max:50',
            'image_name' => 'nullable|string|max:150',
            'confirm_password' => 'required|string|max:128',
        ], [
            'confirm_password.required' => 'Debes ingresar tu contraseña para autorizar el envío del aviso.',
        ]);

        $authUser = $request->user();
        if (! $authUser || ! Hash::check($validated['confirm_password'], $authUser->password)) {
            Log::warning('Security: Contraseña incorrecta al intentar emitir aviso App', [
                'user_id' => $authUser?->id,
                'email' => $authUser?->email,
                'role' => $authUser?->role,
                'ip' => $request->ip(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'La contraseña ingresada es incorrecta. Emisión cancelada.',
            ], 422);
        }

        $sourceExt = $validated['source_extension'] ?: (string) config('services.issabel.source_extension', '1');
        $rawExtensions = array_values(array_unique(array_filter(array_map('trim', $validated['extensions']))));
        $category = $validated['category'] ?? 'aviso';
        $ctaLabel = trim((string) ($validated['cta_label'] ?? '')) ?: 'Contactar con Agente de Ventas';
        $targetAll = (bool) ($validated['target_all'] ?? false);

        if (empty($rawExtensions)) {
            return response()->json([
                'success' => false,
                'message' => 'Debes seleccionar al menos un destinatario válido.',
            ], 422);
        }

        $hasBroadcastAppCols = Schema::hasColumn('call_center_broadcasts', 'category');
        $hasAudienceCol = Schema::hasColumn('call_center_broadcasts', 'target_audience');
        $hasRecipientAppCols = Schema::hasColumn('call_center_recipients', 'delivery_channel');
        $hasUserTypeCol = Schema::hasTable('app_devices') && Schema::hasColumn('app_devices', 'user_type');

        $devicesByExt = Schema::hasTable('app_devices')
            ? AppDevice::whereIn('extension', $rawExtensions)->get()->keyBy('extension')
            : collect();

        // Determinar audiencia real (passenger / corporate / mixed)
        $hasPassengers = false;
        $hasCorporates = false;
        foreach ($rawExtensions as $extKey) {
            /** @var AppDevice|null $dev */
            $dev = $devicesByExt->get($extKey);
            $type = AppDevice::inferUserType($extKey, $dev?->email, $hasUserTypeCol ? ($dev?->user_type ?: null) : null);
            if ($type === 'corporate') {
                $hasCorporates = true;
            } else {
                $hasPassengers = true;
            }
        }
        $resolvedAudience = ($hasPassengers && $hasCorporates)
            ? 'mixed'
            : ($hasCorporates ? 'corporate' : 'passenger');

        DB::beginTransaction();
        try {
            $finalImageUrl = $validated['image_url'] ?? null;
            if (! empty($validated['image_path'])) {
                $finalImageUrl = asset('storage/'.ltrim($validated['image_path'], '/'));
            }

            // 1. Crear el registro maestro del aviso en el hosting (100% canal App, nunca SIP MESSAGE)
            $broadcastPayload = [
                'user_id' => $authUser->id,
                'title' => $validated['title'],
                'source_extension' => $sourceExt,
                'message' => $validated['message'],
                'image_path' => $validated['image_path'] ?? null,
                'image_url' => $finalImageUrl,
                'total_extensions' => count($rawExtensions),
                'sent_count' => 0,
                'failed_count' => 0,
                'status' => 'processing',
            ];

            if ($hasBroadcastAppCols) {
                $broadcastPayload['category'] = $category;
                $broadcastPayload['cta_label'] = $ctaLabel;
                $broadcastPayload['delivery_mode'] = 'app';
                $broadcastPayload['target_all'] = $targetAll;
            }
            if ($hasAudienceCol) {
                $broadcastPayload['target_audience'] = $resolvedAudience;
            }

            $broadcast = CallCenterBroadcast::create($broadcastPayload);

            $now = now();
            $recipientsData = [];
            $providedNames = is_array($validated['extension_names'] ?? null) ? $validated['extension_names'] : [];
            $fcmReady = $fcmService->isConfigured();

            $sentCount = 0;
            $pushSentCount = 0;
            $inboxOnlyCount = 0;

            foreach ($rawExtensions as $extKey) {
                $resolvedUserName = trim((string) ($providedNames[$extKey] ?? ''));
                /** @var AppDevice|null $device */
                $device = $devicesByExt->get($extKey);

                $pushOk = false;
                $pushNote = '';

                // 2. Despacho Push Móvil FCM v1 directo desde el hosting
                if ($device && ! empty($device->fcm_token)) {
                    if ($fcmReady) {
                        $pushRes = $fcmService->sendToToken(
                            $device->fcm_token,
                            $validated['title'],
                            $validated['message'],
                            $finalImageUrl,
                            [
                                'type' => 'tamep_broadcast',
                                'action' => 'open_notice',
                                'broadcast_id' => $broadcast->id,
                                'category' => $category,
                                'cta_label' => $ctaLabel,
                                'extension' => $extKey,
                            ]
                        );

                        if ($pushRes['success']) {
                            $pushOk = true;
                            $pushSentCount++;
                        } else {
                            $pushNote = ' (Push pendiente: '.$pushRes['message'].')';
                            if (! empty($pushRes['unregistered'])) {
                                $device->update(['fcm_token' => null]);
                            }
                        }
                    } else {
                        $pushNote = ' (Push FCM pendiente de configurar service-account.json)';
                    }
                }

                // El aviso SIEMPRE queda publicado y disponible en la bandeja "Avisos/Anuncios" del hosting
                $sentCount++;
                if (! $pushOk) {
                    $inboxOnlyCount++;
                }

                if ($pushOk) {
                    $channelUsed = 'push';
                    $responseMessage = 'Publicado en Avisos App + notificación Push FCM enviada';
                } else {
                    $channelUsed = 'app_inbox';
                    $responseMessage = 'Publicado en bandeja Avisos de la App (visible al abrir la app)'.$pushNote;
                }

                $row = [
                    'broadcast_id' => $broadcast->id,
                    'extension' => $extKey,
                    'extension_name' => $resolvedUserName !== '' ? $resolvedUserName : ($device?->display_name ?: "Usuario Ext. {$extKey}"),
                    'status' => 'sent',
                    'response_message' => $responseMessage,
                    'sent_at' => $now,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];

                if ($hasRecipientAppCols) {
                    $row['delivery_channel'] = $channelUsed;
                }

                $recipientsData[] = $row;
            }

            CallCenterRecipient::insert($recipientsData);

            $broadcast->update([
                'sent_count' => $sentCount,
                'failed_count' => 0,
                'status' => 'completed',
            ]);

            DB::commit();

            $parts = ["{$sentCount} publicado(s) en bandeja Avisos"];
            if ($pushSentCount > 0) {
                $parts[] = "{$pushSentCount} con alerta Push FCM";
            }

            return response()->json([
                'success' => true,
                'message' => 'Aviso emitido correctamente: '.implode(' • ', $parts).'.',
                'stats' => [
                    'total' => $sentCount,
                    'push_sent' => $pushSentCount,
                    'inbox_only' => $inboxOnlyCount,
                    'target_audience' => $resolvedAudience,
                ],
                'broadcast' => $broadcast->fresh(['recipients']),
            ], 201);
        } catch (Exception $e) {
            DB::rollBack();
            Log::error('CallCenterBroadcast: Error al emitir aviso', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Error al emitir el aviso: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * Retorna el historial paginado de avisos emitidos con métricas de lectura y chats iniciados.
     */
    public function index(Request $request): JsonResponse
    {
        $query = CallCenterBroadcast::with('user:id,name,email')
            ->orderBy('id', 'desc');

        if (Schema::hasColumn('call_center_recipients', 'read_at')) {
            $query->withCount([
                'recipients as read_count' => fn ($q) => $q->whereNotNull('read_at'),
                'recipients as chat_started_count' => fn ($q) => $q->whereNotNull('chat_started_at'),
            ]);
        }

        $broadcasts = $query->paginate((int) $request->query('per_page', 10));

        return response()->json([
            'success' => true,
            'broadcasts' => $broadcasts,
        ]);
    }

    /**
     * Retorna los detalles de un aviso con todos los destinatarios y métricas de lectura/contacto.
     */
    public function show(CallCenterBroadcast $broadcast): JsonResponse
    {
        $broadcast->load(['user:id,name,email', 'recipients']);

        if (Schema::hasColumn('call_center_recipients', 'read_at')) {
            $broadcast->loadCount([
                'recipients as read_count' => fn ($q) => $q->whereNotNull('read_at'),
                'recipients as chat_started_count' => fn ($q) => $q->whereNotNull('chat_started_at'),
            ]);
        }

        return response()->json([
            'success' => true,
            'broadcast' => $broadcast,
        ]);
    }

    /**
     * Reintenta notificación Push (y/o publicación) para destinatarios fallidos de emisiones anteriores.
     */
    public function retryFailed(CallCenterBroadcast $broadcast, IssabelAmiService $amiService, FirebaseFcmService $fcmService): JsonResponse
    {
        $failedRecipients = $broadcast->recipients()->where('status', 'failed')->get();

        if ($failedRecipients->isEmpty()) {
            return response()->json([
                'success' => false,
                'message' => 'No hay destinatarios fallidos pendientes de reintento en este aviso.',
            ], 422);
        }

        $extensionsToRetry = $failedRecipients->pluck('extension')->toArray();
        $devicesByExt = Schema::hasTable('app_devices')
            ? AppDevice::whereIn('extension', $extensionsToRetry)->get()->keyBy('extension')
            : collect();
        $fcmReady = $fcmService->isConfigured();
        $hasDeliveryCol = Schema::hasColumn('call_center_recipients', 'delivery_channel');

        $recovered = 0;
        $pushRecovered = 0;
        $now = now();

        foreach ($failedRecipients as $recipient) {
            $ext = (string) $recipient->extension;
            /** @var AppDevice|null $device */
            $device = $devicesByExt->get($ext);
            $pushOk = false;

            if ($fcmReady && $device && ! empty($device->fcm_token)) {
                $pushRes = $fcmService->sendToToken(
                    $device->fcm_token,
                    $broadcast->title,
                    $broadcast->message,
                    $broadcast->image_url,
                    [
                        'type' => 'tamep_broadcast',
                        'action' => 'open_notice',
                        'broadcast_id' => $broadcast->id,
                        'extension' => $ext,
                    ]
                );
                if ($pushRes['success']) {
                    $pushOk = true;
                    $pushRecovered++;
                }
            }

            $updateData = [
                'status' => 'sent',
                'response_message' => $pushOk
                    ? 'Publicado en Avisos App + Push FCM enviado en reintento'
                    : 'Publicado en bandeja Avisos de la App en reintento',
                'sent_at' => $now,
            ];
            if ($hasDeliveryCol) {
                $updateData['delivery_channel'] = $pushOk ? 'push' : 'app_inbox';
            }

            $recipient->update($updateData);
            $recovered++;
        }

        $totalSent = $broadcast->recipients()->where('status', 'sent')->count();
        $totalFailed = $broadcast->recipients()->where('status', 'failed')->count();

        $broadcast->update([
            'sent_count' => $totalSent,
            'failed_count' => $totalFailed,
            'status' => $totalFailed === 0 ? 'completed' : ($totalSent > 0 ? 'partial' : 'failed'),
        ]);

        return response()->json([
            'success' => true,
            'message' => "Reintento finalizado: {$recovered} publicado(s) en Avisos App ({$pushRecovered} con Push FCM).",
            'broadcast' => $broadcast->fresh(['recipients']),
        ]);
    }
}
