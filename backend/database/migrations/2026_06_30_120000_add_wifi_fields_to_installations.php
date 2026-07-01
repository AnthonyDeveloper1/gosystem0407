<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('installations', function (Blueprint $table) {
            if (! Schema::hasColumn('installations', 'ssid_wifi')) {
                $table->string('ssid_wifi', 100)->nullable()->after('smartolt_provisioning_response');
            }
            if (! Schema::hasColumn('installations', 'clave_wifi')) {
                $table->string('clave_wifi', 100)->nullable()->after('ssid_wifi');
            }
            if (! Schema::hasColumn('installations', 'wifi_status')) {
                $table->string('wifi_status', 20)->nullable()->after('clave_wifi');
            }
            if (! Schema::hasColumn('installations', 'wifi_applied_at')) {
                $table->timestamp('wifi_applied_at')->nullable()->after('wifi_status');
            }
        });
    }

    public function down(): void
    {
        Schema::table('installations', function (Blueprint $table) {
            $cols = ['ssid_wifi', 'clave_wifi', 'wifi_status', 'wifi_applied_at'];
            foreach ($cols as $col) {
                if (Schema::hasColumn('installations', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
