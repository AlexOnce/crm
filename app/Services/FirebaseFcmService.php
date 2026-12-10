<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Cliente nativo de Firebase Cloud Messaging HTTP v1 (sin dependencias externas).
 * Autentica mediante Service Account JSON (JWT RS256 -> OAuth2) y envía
 * notificaciones Push de alta prioridad a dispositivos Android/iOS.
 */
class FirebaseFcmService
{
    protected string $credentialsPath;

    protected ?array $credentials = null;

    public function __construct()
    {
        $configured = (string) config('services.fcm.credentials_path', '');
        if ($configured !== '' && ! str_starts_with($configured, DIRECTORY_SEPARATOR) && ! preg_match('/^[A-Za-z]:[\\\\\/]/', $configured)) {
            $this->credentialsPath = base_path($configured);
        } else {
            $this->credentialsPath = $configured !== ''
                ? $configured
                : storage_path('app/firebase/service-account.json');
        }
    }

    /**
     * Indica si las credenciales del Service Account de Firebase están disponibles y válidas.
     */
    public function isConfigured(): bool
    {
        $creds = $this->loadCredentials();

        return $creds !== null
            && ! empty($creds['project_id'])
            && ! empty($creds['client_email'])
            && ! empty($creds['private_key']);
    }

    /**
     * Devuelve el ID del proyecto Firebase configurado (o null si no está configurado).
     */
    public function getProjectId(): ?string
    {
        $creds = $this->loadCredentials();

        return $creds['project_id'] ?? null;
    }

    /**
     * Envía una notificación Push vía FCM HTTP v1 a un token de dispositivo.
     *
     * @param  array<string, scalar|null>  $data
     * @return array{success: bool, message: string, fcm_message_id?: string, unregistered?: bool}
     */
    public function sendToToken(
        string $fcmToken,
        string $title,
        string $body,
        ?string $imageUrl = null,
        array $data = []
    ): array {
        $fcmToken = trim($fcmToken);
        if ($fcmToken === '') {
            return [
                'success' => false,
                'message' => 'El dispositivo no tiene token FCM registrado.',
            ];
        }

        if (! $this->isConfigured()) {
            return [
                'success' => false,
                'message' => 'Firebase FCM v1 no configurado en el servidor (falta service-account.json).',
            ];
        }

        $accessToken = $this->getAccessToken();
        if (! $accessToken) {
            return [
                'success' => false,
                'message' => 'No se pudo obtener token OAuth2 de Google Firebase.',
            ];
        }

        $projectId = $this->getProjectId();
        $endpoint = "https://fcm.googleapis.com/v1/projects/{$projectId}/messages:send";

        // Todos los valores en "data" de FCM v1 deben ser strings
        $stringData = [
            'type' => 'tamep_broadcast',
            'title' => $title,
            'body' => $body,
        ];
        if (! empty($imageUrl)) {
            $stringData['image_url'] = $imageUrl;
        }
        foreach ($data as $k => $v) {
            if ($v !== null) {
                $stringData[(string) $k] = (string) $v;
            }
        }

        $notificationPayload = [
            'title' => $title,
            'body' => $body,
        ];
        if (! empty($imageUrl)) {
            $notificationPayload['image'] = $imageUrl;
        }

        $androidNotification = [
            'channel_id' => 'tamep_broadcasts_v2',
            'sound' => 'message_notification',
            'default_sound' => false,
            'default_vibrate_timings' => true,
            'notification_priority' => 'PRIORITY_HIGH',
        ];
        if (! empty($imageUrl)) {
            $androidNotification['image'] = $imageUrl;
        }

        $payload = [
            'message' => [
                'token' => $fcmToken,
                'notification' => $notificationPayload,
                'data' => $stringData,
                'android' => [
                    'priority' => 'HIGH',
                    'ttl' => '86400s',
                    'notification' => $androidNotification,
                ],
            ],
        ];

        try {
            $response = Http::timeout(12)
                ->withToken($accessToken)
                ->acceptJson()
                ->post($endpoint, $payload);

            if ($response->successful()) {
                return [
                    'success' => true,
                    'message' => 'Entregado vía Push Móvil (Firebase FCM).',
                    'fcm_message_id' => (string) ($response->json('name') ?? ''),
                ];
            }

            $errJson = $response->json();
            $errMsg = $errJson['error']['message'] ?? ("HTTP {$response->status()}");
            $errCode = '';
            foreach (($errJson['error']['details'] ?? []) as $detail) {
                if (! empty($detail['errorCode'])) {
                    $errCode = (string) $detail['errorCode'];
                    break;
                }
            }

            $isUnregistered = in_array($errCode, ['UNREGISTERED', 'INVALID_ARGUMENT'], true)
                || str_contains(strtoupper($errMsg), 'UNREGISTERED');

            Log::warning('FirebaseFcmService: Error enviando Push', [
                'status' => $response->status(),
                'error_code' => $errCode,
                'message' => $errMsg,
            ]);

            return [
                'success' => false,
                'message' => "Error Push FCM ({$errCode}): {$errMsg}",
                'unregistered' => $isUnregistered,
            ];
        } catch (\Throwable $e) {
            Log::error('FirebaseFcmService: Excepción enviando Push', [
                'error' => $e->getMessage(),
            ]);

            return [
                'success' => false,
                'message' => 'Error de red enviando Push FCM: '.$e->getMessage(),
            ];
        }
    }

    /**
     * Carga y cachea en memoria el archivo JSON de Service Account de Firebase.
     */
    protected function loadCredentials(): ?array
    {
        if ($this->credentials !== null) {
            return $this->credentials;
        }

        if (! is_file($this->credentialsPath) || ! is_readable($this->credentialsPath)) {
            return null;
        }

        $decoded = json_decode((string) file_get_contents($this->credentialsPath), true);
        if (! is_array($decoded)) {
            return null;
        }

        $this->credentials = $decoded;

        return $this->credentials;
    }

    /**
     * Obtiene (y cachea por 50 minutos) un token OAuth2 válido para el scope de Firebase Messaging.
     */
    protected function getAccessToken(): ?string
    {
        $creds = $this->loadCredentials();
        if (! $creds) {
            return null;
        }

        $cacheKey = 'fcm_oauth2_access_token_'.md5((string) ($creds['client_email'] ?? ''));

        return Cache::remember($cacheKey, now()->addMinutes(50), function () use ($creds) {
            $now = time();
            $header = $this->base64UrlEncode(json_encode(['alg' => 'RS256', 'typ' => 'JWT']));
            $claimSet = $this->base64UrlEncode(json_encode([
                'iss' => $creds['client_email'],
                'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
                'aud' => 'https://oauth2.googleapis.com/token',
                'iat' => $now,
                'exp' => $now + 3600,
            ]));

            $signatureInput = "{$header}.{$claimSet}";
            $signature = '';
            $ok = @openssl_sign($signatureInput, $signature, (string) $creds['private_key'], OPENSSL_ALGO_SHA256);
            if (! $ok) {
                Log::error('FirebaseFcmService: No se pudo firmar JWT RS256 con la llave privada del Service Account.');

                return null;
            }

            $jwt = $signatureInput.'.'.$this->base64UrlEncode($signature);

            $response = Http::asForm()
                ->timeout(10)
                ->post('https://oauth2.googleapis.com/token', [
                    'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                    'assertion' => $jwt,
                ]);

            if (! $response->successful()) {
                Log::error('FirebaseFcmService: Fallo solicitando token OAuth2', [
                    'status' => $response->status(),
                    'body' => $response->body(),
                ]);

                return null;
            }

            return $response->json('access_token') ?: null;
        });
    }

    protected function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }
}
