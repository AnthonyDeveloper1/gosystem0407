<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('prospects', function (Blueprint $table) {
            if (! Schema::hasColumn('prospects', 'turno_tentativo_instalacion')) {
                $table->string('turno_tentativo_instalacion', 30)
                    ->nullable()
                    ->after('fecha_tentativa_instalacion');
            }
        });
    }

    public function down(): void
    {
        Schema::table('prospects', function (Blueprint $table) {
            if (Schema::hasColumn('prospects', 'turno_tentativo_instalacion')) {
                $table->dropColumn('turno_tentativo_instalacion');
            }
        });
    }
};
