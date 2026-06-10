<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('installations', function (Blueprint $table) {
            $table->string('smartolt_sn', 64)->nullable()->after('error_mikrotik');
            $table->string('smartolt_olt_id', 40)->nullable()->after('smartolt_sn');
            $table->string('smartolt_olt_name', 120)->nullable()->after('smartolt_olt_id');
            $table->string('smartolt_board', 20)->nullable()->after('smartolt_olt_name');
            $table->string('smartolt_port', 20)->nullable()->after('smartolt_board');
            $table->string('smartolt_pon_type', 20)->nullable()->after('smartolt_port');
            $table->string('smartolt_onu_type', 120)->nullable()->after('smartolt_pon_type');
            $table->string('smartolt_status', 40)->nullable()->after('smartolt_onu_type');
            $table->timestamp('smartolt_authorized_at')->nullable()->after('smartolt_status');
            $table->json('smartolt_authorization_response')->nullable()->after('smartolt_authorized_at');
        });
    }

    public function down(): void
    {
        Schema::table('installations', function (Blueprint $table) {
            $table->dropColumn([
                'smartolt_sn',
                'smartolt_olt_id',
                'smartolt_olt_name',
                'smartolt_board',
                'smartolt_port',
                'smartolt_pon_type',
                'smartolt_onu_type',
                'smartolt_status',
                'smartolt_authorized_at',
                'smartolt_authorization_response',
            ]);
        });
    }
};
