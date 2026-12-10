<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('app_devices') && ! Schema::hasColumn('app_devices', 'user_type')) {
            Schema::table('app_devices', function (Blueprint $table) {
                $table->string('user_type', 20)->default('passenger')->after('extension')->index();
            });

            // Clasificar registros existentes: extensiones 1000-1999 o correos @tamep -> corporate
            DB::table('app_devices')->orderBy('id')->chunkById(200, function ($rows) {
                foreach ($rows as $row) {
                    $ext = trim((string) $row->extension);
                    $email = strtolower(trim((string) ($row->email ?? '')));
                    $isCorporate = (ctype_digit($ext) && (int) $ext >= 1000 && (int) $ext <= 1999)
                        || (bool) preg_match('/^[a-z0-9._%+-]+@tamep(\.[a-z0-9.-]+)?$/i', $email);

                    DB::table('app_devices')
                        ->where('id', $row->id)
                        ->update(['user_type' => $isCorporate ? 'corporate' : 'passenger']);
                }
            });
        }

        if (Schema::hasTable('call_center_broadcasts') && ! Schema::hasColumn('call_center_broadcasts', 'target_audience')) {
            Schema::table('call_center_broadcasts', function (Blueprint $table) {
                $table->string('target_audience', 20)->default('passenger')->after('category')->index();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('app_devices') && Schema::hasColumn('app_devices', 'user_type')) {
            Schema::table('app_devices', function (Blueprint $table) {
                $table->dropIndex(['user_type']);
                $table->dropColumn('user_type');
            });
        }

        if (Schema::hasTable('call_center_broadcasts') && Schema::hasColumn('call_center_broadcasts', 'target_audience')) {
            Schema::table('call_center_broadcasts', function (Blueprint $table) {
                $table->dropIndex(['target_audience']);
                $table->dropColumn('target_audience');
            });
        }
    }
};
