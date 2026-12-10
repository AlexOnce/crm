<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class AppDevice extends Model
{
    use HasFactory;

    protected $fillable = [
        'extension',
        'user_type',
        'ci',
        'ci_normalized',
        'display_name',
        'phone',
        'email',
        'fcm_token',
        'platform',
        'app_version',
        'device_model',
        'is_active',
        'last_seen_at',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'last_seen_at' => 'datetime',
        ];
    }

    /**
     * Normaliza un número de carnet (CI) quitando guiones/espacios en mayúsculas.
     */
    public static function normalizeCi(?string $ci): ?string
    {
        if ($ci === null) {
            return null;
        }

        $norm = preg_replace('/[^A-Z0-9]/', '', strtoupper(trim($ci)));

        return $norm !== '' ? $norm : null;
    }

    /**
     * Clasifica una extensión como personal corporativo ('corporate') o pasajero ('passenger').
     * Regla oficial TAMep: extensiones 1000-1999 o correos @tamep -> corporate; 2000-8999 -> passenger.
     */
    public static function inferUserType(?string $extension, ?string $email = null, ?string $explicit = null): string
    {
        $explicitClean = strtolower(trim((string) ($explicit ?? '')));
        if (in_array($explicitClean, ['corporate', 'passenger'], true)) {
            return $explicitClean;
        }

        $ext = trim((string) ($extension ?? ''));
        if ($ext !== '' && ctype_digit($ext)) {
            $num = (int) $ext;
            if ($num >= 1000 && $num <= 1999) {
                return 'corporate';
            }
            if ($num >= 2000) {
                return 'passenger';
            }
        }

        $cleanEmail = strtolower(trim((string) ($email ?? '')));
        if ($cleanEmail !== '' && preg_match('/^[a-z0-9._%+-]+@tamep(\.[a-z0-9.-]+)?$/i', $cleanEmail)) {
            return 'corporate';
        }

        return 'passenger';
    }
}
