<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('billing_settings', function (Blueprint $table) {
            $table->timestamp('ultima_generacion_automatica')->nullable()->after('estado');
            $table->string('ultima_generacion_ciclo', 7)->nullable()->after('ultima_generacion_automatica');
        });
    }

    public function down(): void
    {
        Schema::table('billing_settings', function (Blueprint $table) {
            $table->dropColumn(['ultima_generacion_automatica', 'ultima_generacion_ciclo']);
        });
    }
};
