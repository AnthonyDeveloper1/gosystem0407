<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pon_network_mappings', function (Blueprint $table) {
            if (! Schema::hasColumn('pon_network_mappings', 'client_vlan_id')) {
                $table->unsignedSmallInteger('client_vlan_id')->nullable()->after('pon_type');
            }
        });
    }

    public function down(): void
    {
        Schema::table('pon_network_mappings', function (Blueprint $table) {
            if (Schema::hasColumn('pon_network_mappings', 'client_vlan_id')) {
                $table->dropColumn('client_vlan_id');
            }
        });
    }
};
