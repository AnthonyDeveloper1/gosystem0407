<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('prospects', function (Blueprint $table) {
            if (! Schema::hasColumn('prospects', 'celular_adicional_1')) {
                $table->string('celular_adicional_1', 15)->nullable()->after('celular');
            }
            if (! Schema::hasColumn('prospects', 'celular_adicional_2')) {
                $table->string('celular_adicional_2', 15)->nullable()->after('celular_adicional_1');
            }
            if (! Schema::hasColumn('prospects', 'fecha_tentativa_instalacion')) {
                $table->date('fecha_tentativa_instalacion')->nullable()->after('zona');
            }
        });
    }

    public function down(): void
    {
        Schema::table('prospects', function (Blueprint $table) {
            foreach (['celular_adicional_1', 'celular_adicional_2', 'fecha_tentativa_instalacion'] as $column) {
                if (Schema::hasColumn('prospects', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
