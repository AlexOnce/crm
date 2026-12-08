<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class AppDevice extends Model
{
    use HasFactory;

    protected $fillable = [
        'extension',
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
}
