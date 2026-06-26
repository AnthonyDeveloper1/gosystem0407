<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('installations')) {
            return;
        }

        Schema::table('installations', function (Blueprint $table) {
            if (! Schema::hasColumn('installations', 'ot_code')) {
                $table->string('ot_code', 20)->nullable()->unique()->after('id');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('installations') || ! Schema::hasColumn('installations', 'ot_code')) {
            return;
        }

        Schema::table('installations', function (Blueprint $table) {
            $table->dropUnique(['ot_code']);
            $table->dropColumn('ot_code');
        });
    }
};
