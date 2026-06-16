<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('support_tickets', function (Blueprint $table) {
            $table->text('seguimiento_motivo')->nullable()->after('longitud');
            $table->timestamp('seguimiento_at')->nullable()->after('seguimiento_motivo');
        });
    }

    public function down(): void
    {
        Schema::table('support_tickets', function (Blueprint $table) {
            $table->dropColumn(['seguimiento_motivo', 'seguimiento_at']);
        });
    }
};
