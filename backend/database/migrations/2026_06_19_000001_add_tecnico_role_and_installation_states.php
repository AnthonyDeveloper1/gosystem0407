<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('users')) {
            DB::statement('ALTER TABLE users DROP CONSTRAINT IF EXISTS users_role_check');
            DB::statement("ALTER TABLE users ADD CONSTRAINT users_role_check CHECK (role::text = ANY (ARRAY[
                'admin'::text,
                'vendedora'::text,
                'supervisor'::text,
                'atencion_cliente'::text,
                'tecnico'::text
            ]))");
        }

        if (Schema::hasTable('installations')) {
            DB::statement('ALTER TABLE installations DROP CONSTRAINT IF EXISTS installations_estado_check');
            DB::statement("ALTER TABLE installations ADD CONSTRAINT installations_estado_check CHECK (estado::text = ANY (ARRAY[
                'pendiente'::text,
                'en_camino'::text,
                'en_proceso'::text,
                'observado'::text,
                'finalizado'::text,
                'completado'::text
            ]))");
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('installations')) {
            DB::statement("UPDATE installations SET estado = 'en_proceso' WHERE estado IN ('en_camino', 'observado', 'finalizado')");
            DB::statement('ALTER TABLE installations DROP CONSTRAINT IF EXISTS installations_estado_check');
            DB::statement("ALTER TABLE installations ADD CONSTRAINT installations_estado_check CHECK (estado::text = ANY (ARRAY[
                'pendiente'::text,
                'en_proceso'::text,
                'completado'::text
            ]))");
        }

        if (Schema::hasTable('users')) {
            DB::statement("UPDATE users SET role = 'supervisor' WHERE role = 'tecnico'");
            DB::statement('ALTER TABLE users DROP CONSTRAINT IF EXISTS users_role_check');
            DB::statement("ALTER TABLE users ADD CONSTRAINT users_role_check CHECK (role::text = ANY (ARRAY[
                'admin'::text,
                'vendedora'::text,
                'supervisor'::text,
                'atencion_cliente'::text
            ]))");
        }
    }
};
