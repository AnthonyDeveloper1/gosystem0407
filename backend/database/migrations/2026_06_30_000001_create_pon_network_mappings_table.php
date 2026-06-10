<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pon_network_mappings', function (Blueprint $table) {
            $table->id();
            $table->string('smartolt_olt_id', 32);
            $table->string('smartolt_olt_name', 120)->nullable();
            $table->string('board', 16);
            $table->string('port', 16);
            $table->string('pon_type', 16)->default('gpon');
            $table->unsignedSmallInteger('vlan_id');
            $table->foreignId('mikrotik_router_id')->constrained('mikrotik_routers')->restrictOnDelete();
            $table->foreignId('ip_pool_id')->constrained('ip_pools')->restrictOnDelete();
            $table->string('zona', 120)->nullable();
            $table->string('estado', 16)->default('activo');
            $table->text('observacion')->nullable();
            $table->timestamps();

            $table->unique(
                ['smartolt_olt_id', 'board', 'port', 'pon_type'],
                'pon_network_mappings_olt_board_port_type_unique'
            );
            $table->index(['estado', 'smartolt_olt_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pon_network_mappings');
    }
};
