<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('installations', function (Blueprint $table) {
            if (! Schema::hasColumn('installations', 'evidencias_campo_at')) {
                $table->timestamp('evidencias_campo_at')->nullable()->after('longitud_instalacion');
            }
            if (! Schema::hasColumn('installations', 'rx_onu_dbm')) {
                $table->decimal('rx_onu_dbm', 6, 2)->nullable()->after('evidencias_campo_at');
            }
            if (! Schema::hasColumn('installations', 'rx_olt_dbm')) {
                $table->decimal('rx_olt_dbm', 6, 2)->nullable()->after('rx_onu_dbm');
            }
        });
    }

    public function down(): void
    {
        Schema::table('installations', function (Blueprint $table) {
            $columns = ['evidencias_campo_at', 'rx_onu_dbm', 'rx_olt_dbm'];
            foreach ($columns as $column) {
                if (Schema::hasColumn('installations', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
