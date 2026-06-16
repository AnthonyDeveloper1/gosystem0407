<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('support_tickets', function (Blueprint $table) {
            $table->dropForeign(['client_id']);
        });

        DB::statement('ALTER TABLE support_tickets ALTER COLUMN client_id DROP NOT NULL');

        Schema::table('support_tickets', function (Blueprint $table) {
            $table->foreign('client_id')->references('id')->on('clients')->nullOnDelete();
            $table->date('fecha_atencion')->nullable()->after('telefono_contacto');
            $table->string('contacto_nombre', 200)->nullable()->after('fecha_atencion');
            $table->string('contacto_documento', 20)->nullable()->after('contacto_nombre');
            $table->text('contacto_direccion')->nullable()->after('contacto_documento');
            $table->index(['fecha_atencion', 'estado']);
        });

        DB::table('support_tickets')
            ->whereNull('fecha_atencion')
            ->update(['fecha_atencion' => DB::raw('DATE(created_at)')]);
    }

    public function down(): void
    {
        Schema::table('support_tickets', function (Blueprint $table) {
            $table->dropForeign(['client_id']);
            $table->dropIndex(['fecha_atencion', 'estado']);
            $table->dropColumn(['fecha_atencion', 'contacto_nombre', 'contacto_documento', 'contacto_direccion']);
        });

        DB::statement('ALTER TABLE support_tickets ALTER COLUMN client_id SET NOT NULL');

        Schema::table('support_tickets', function (Blueprint $table) {
            $table->foreign('client_id')->references('id')->on('clients')->cascadeOnDelete();
        });
    }
};
