<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (Schema::hasTable('call_center_broadcasts')) {
            Schema::table('call_center_broadcasts', function (Blueprint $table) {
                if (! Schema::hasColumn('call_center_broadcasts', 'category')) {
                    $table->string('category', 30)->default('aviso')->after('title')->index();
                }
                if (! Schema::hasColumn('call_center_broadcasts', 'cta_label')) {
                    $table->string('cta_label', 80)->default('Contactar con Agente de Ventas')->after('image_url');
                }
                if (! Schema::hasColumn('call_center_broadcasts', 'delivery_mode')) {
                    $table->string('delivery_mode', 20)->default('app')->after('cta_label');
                }
                if (! Schema::hasColumn('call_center_broadcasts', 'target_all')) {
                    $table->boolean('target_all')->default(false)->after('delivery_mode')->index();
                }
            });
        }

        if (Schema::hasTable('call_center_recipients')) {
            Schema::table('call_center_recipients', function (Blueprint $table) {
                if (! Schema::hasColumn('call_center_recipients', 'delivery_channel')) {
                    $table->string('delivery_channel', 20)->default('app_inbox')->after('status');
                }
                if (! Schema::hasColumn('call_center_recipients', 'read_at')) {
                    $table->timestamp('read_at')->nullable()->after('sent_at');
                }
                if (! Schema::hasColumn('call_center_recipients', 'chat_started_at')) {
                    $table->timestamp('chat_started_at')->nullable()->after('read_at');
                }
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('call_center_recipients')) {
            Schema::table('call_center_recipients', function (Blueprint $table) {
                $cols = array_filter(['delivery_channel', 'read_at', 'chat_started_at'], fn ($c) => Schema::hasColumn('call_center_recipients', $c));
                if (! empty($cols)) {
                    $table->dropColumn($cols);
                }
            });
        }

        if (Schema::hasTable('call_center_broadcasts')) {
            Schema::table('call_center_broadcasts', function (Blueprint $table) {
                $cols = array_filter(['category', 'cta_label', 'delivery_mode', 'target_all'], fn ($c) => Schema::hasColumn('call_center_broadcasts', $c));
                if (! empty($cols)) {
                    $table->dropColumn($cols);
                }
            });
        }
    }
};
