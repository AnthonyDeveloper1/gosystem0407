<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('message_logs')) {
            return;
        }

        Schema::table('message_logs', function (Blueprint $table) {
            if (! Schema::hasColumn('message_logs', 'prospect_id')) {
                $table->unsignedBigInteger('prospect_id')->nullable()->after('installation_id');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('message_logs')) {
            return;
        }

        Schema::table('message_logs', function (Blueprint $table) {
            if (Schema::hasColumn('message_logs', 'prospect_id')) {
                $table->dropColumn('prospect_id');
            }
        });
    }
};
