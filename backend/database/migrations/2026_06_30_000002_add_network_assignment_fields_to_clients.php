<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            if (! Schema::hasColumn('clients', 'network_vlan_id')) {
                $table->unsignedSmallInteger('network_vlan_id')->nullable()->after('ip_pool_address_id');
            }
            if (! Schema::hasColumn('clients', 'network_assignment_status')) {
                $table->string('network_assignment_status', 32)->nullable()->after('network_vlan_id');
            }
            if (! Schema::hasColumn('clients', 'network_assignment_origin')) {
                $table->string('network_assignment_origin', 40)->nullable()->after('network_assignment_status');
            }
            if (! Schema::hasColumn('clients', 'network_assigned_at')) {
                $table->timestamp('network_assigned_at')->nullable()->after('network_assignment_origin');
            }
            if (! Schema::hasColumn('clients', 'network_assignment_message')) {
                $table->text('network_assignment_message')->nullable()->after('network_assigned_at');
            }
            if (! Schema::hasColumn('clients', 'pon_network_mapping_id')) {
                $table->foreignId('pon_network_mapping_id')
                    ->nullable()
                    ->after('network_assignment_message')
                    ->constrained('pon_network_mappings')
                    ->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            if (Schema::hasColumn('clients', 'pon_network_mapping_id')) {
                $table->dropConstrainedForeignId('pon_network_mapping_id');
            }
            foreach ([
                'network_assignment_message',
                'network_assigned_at',
                'network_assignment_origin',
                'network_assignment_status',
                'network_vlan_id',
            ] as $column) {
                if (Schema::hasColumn('clients', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
