<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AppDevice;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class AppDeviceController extends Controller
{
    /**
     * Registra o sincroniza un dispositivo móvil (Extensión SIP + Carnet CI + Token FCM)
     * llamado automáticamente desde la aplicación Android/iOS TAMep.
     */
    public function register(Request $request): JsonResponse
    {
        if (! $this->verifyAppSyncKey($request)) {
            return response()->json([
                'success' => false,
                'message' => 'Clave de sincronización de aplicación inválida.',
            ], 401);
        }

        $validated = $request->validate([
            'extension' => ['required', 'string', 'max:30', 'regex:/^[0-9A-Za-z._-]+$/'],
            'user_type' => 'nullable|string|in:passenger,corporate',
            'ci' => ['nullable', 'string', 'max:30', 'regex:/^[0-9A-Za-z\-\s]{4,25}$/'],
            'display_name' => 'nullable|string|max:150',
            'phone' => 'nullable|string|max:30',
            'email' => 'nullable|email|max:150',
            'fcm_token' => 'nullable|string|max:4096',
            'platform' => 'nullable|string|in:android,ios,desktop,web',
            'app_version' => 'nullable|string|max:40',
            'device_model' => 'nullable|string|max:100',
        ]);

        $extension = trim($validated['extension']);
        $device = AppDevice::firstOrNew(['extension' => $extension]);

        if (array_key_exists('ci', $validated) && trim((string) $validated['ci']) !== '') {
            $cleanCi = strtoupper(trim((string) $validated['ci']));
            $device->ci = $cleanCi;
            $device->ci_normalized = AppDevice::normalizeCi($cleanCi);
        }

        if (! empty($validated['display_name'])) {
            $device->display_name = trim($validated['display_name']);
        }
        if (! empty($validated['phone'])) {
            $device->phone = preg_replace('/[^\d+]/', '', $validated['phone']);
        }
        if (! empty($validated['email'])) {
            $device->email = strtolower(trim($validated['email']));
        }
        if (! empty($validated['fcm_token'])) {
            $device->fcm_token = trim($validated['fcm_token']);
        }

        $device->platform = $validated['platform'] ?? ($device->platform ?: 'android');
        if (! empty($validated['app_version'])) {
            $device->app_version = trim($validated['app_version']);
        }
        if (! empty($validated['device_model'])) {
            $device->device_model = trim($validated['device_model']);
        }

        if (Schema::hasColumn('app_devices', 'user_type')) {
            $device->user_type = AppDevice::inferUserType(
                $extension,
                $device->email,
                $validated['user_type'] ?? ($device->exists ? $device->user_type : null)
            );
        }

        $device->is_active = true;
        $device->last_seen_at = now();
        $device->save();

        Log::info('AppDevice: Dispositivo sincronizado', [
            'extension' => $device->extension,
            'user_type' => $device->user_type ?? AppDevice::inferUserType($device->extension, $device->email),
            'has_ci' => ! empty($device->ci),
            'has_fcm' => ! empty($device->fcm_token),
            'platform' => $device->platform,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Dispositivo sincronizado correctamente.',
            'device' => [
                'extension' => $device->extension,
                'user_type' => $device->user_type ?? AppDevice::inferUserType($device->extension, $device->email),
                'ci' => $device->ci,
                'display_name' => $device->display_name,
                'has_push' => ! empty($device->fcm_token),
                'platform' => $device->platform,
                'last_seen_at' => $device->last_seen_at?->toIso8601String(),
            ],
        ]);
    }

    /**
     * Actualiza únicamente el token FCM cuando Firebase lo rota en segundo plano.
     */
    public function updateFcmToken(Request $request): JsonResponse
    {
        if (! $this->verifyAppSyncKey($request)) {
            return response()->json([
                'success' => false,
                'message' => 'Clave de sincronización inválida.',
            ], 401);
        }

        $validated = $request->validate([
            'extension' => ['required', 'string', 'max:30', 'regex:/^[0-9A-Za-z._-]+$/'],
            'fcm_token' => 'required|string|max:4096',
            'platform' => 'nullable|string|in:android,ios,desktop,web',
        ]);

        $extension = trim($validated['extension']);
        $device = AppDevice::updateOrCreate(
            ['extension' => $extension],
            [
                'fcm_token' => trim($validated['fcm_token']),
                'platform' => $validated['platform'] ?? 'android',
                'is_active' => true,
                'last_seen_at' => now(),
            ]
        );

        return response()->json([
            'success' => true,
            'message' => 'Token Push FCM actualizado.',
            'extension' => $device->extension,
        ]);
    }

    /**
     * Permite a un administrador asociar o corregir manualmente el N° de Carnet (CI)
     * y datos de contacto de una extensión desde el panel de Avisos Call Center.
     */
    public function upsertByAdmin(Request $request, string $extension): JsonResponse
    {
        $extension = trim($extension);
        if ($extension === '' || ! preg_match('/^[0-9A-Za-z._-]+$/', $extension)) {
            return response()->json([
                'success' => false,
                'message' => 'Extensión inválida.',
            ], 422);
        }

        $validated = $request->validate([
            'ci' => ['nullable', 'string', 'max:30'],
            'user_type' => 'nullable|string|in:passenger,corporate',
            'display_name' => 'nullable|string|max:150',
            'phone' => 'nullable|string|max:30',
            'email' => 'nullable|email|max:150',
        ]);

        $cleanCi = isset($validated['ci']) && trim((string) $validated['ci']) !== ''
            ? strtoupper(trim((string) $validated['ci']))
            : null;

        $device = AppDevice::firstOrNew(['extension' => $extension]);
        $device->ci = $cleanCi;
        $device->ci_normalized = AppDevice::normalizeCi($cleanCi);

        if (array_key_exists('display_name', $validated) && trim((string) $validated['display_name']) !== '') {
            $device->display_name = trim((string) $validated['display_name']);
        }
        if (array_key_exists('phone', $validated)) {
            $device->phone = $validated['phone'] ? preg_replace('/[^\d+]/', '', (string) $validated['phone']) : null;
        }
        if (array_key_exists('email', $validated)) {
            $device->email = $validated['email'] ? strtolower(trim((string) $validated['email'])) : null;
        }

        if (Schema::hasColumn('app_devices', 'user_type')) {
            $device->user_type = AppDevice::inferUserType(
                $extension,
                $device->email,
                $validated['user_type'] ?? ($device->exists ? $device->user_type : null)
            );
        }

        $device->is_active = true;
        $device->save();

        return response()->json([
            'success' => true,
            'message' => "Datos del usuario (Ext {$extension}) actualizados correctamente.",
            'device' => [
                'extension' => $device->extension,
                'user_type' => $device->user_type ?? AppDevice::inferUserType($device->extension, $device->email),
                'ci' => $device->ci,
                'display_name' => $device->display_name,
                'phone' => $device->phone,
                'email' => $device->email,
                'has_push' => ! empty($device->fcm_token),
            ],
        ]);
    }

    /**
     * Valida la cabecera X-App-Key si APP_SYNC_API_KEY está configurada en .env.
     */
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
