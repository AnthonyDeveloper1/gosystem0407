<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('smartolt_settings', function (Blueprint $table) {
            if (! Schema::hasColumn('smartolt_settings', 'test_endpoint')) {
                $table->string('test_endpoint', 80)
                    ->default('get_all_onus_details')
                    ->after('is_enabled');
            }
        });
    }

    public function down(): void
    {
        Schema::table('smartolt_settings', function (Blueprint $table) {
            if (Schema::hasColumn('smartolt_settings', 'test_endpoint')) {
                $table->dropColumn('test_endpoint');
            }
        });
    }
};
