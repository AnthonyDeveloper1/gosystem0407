<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $driver = Schema::getConnection()->getDriverName();

        if ($driver === 'pgsql') {
            DB::statement('ALTER TABLE users DROP CONSTRAINT IF EXISTS users_role_check');
            DB::statement("ALTER TABLE users ADD CONSTRAINT users_role_check CHECK (role::text = ANY (ARRAY['admin'::text, 'vendedora'::text, 'supervisor'::text, 'atencion_cliente'::text]))");
        } elseif ($driver === 'mysql') {
            DB::statement("ALTER TABLE users MODIFY COLUMN role ENUM('admin', 'vendedora', 'supervisor', 'atencion_cliente') NOT NULL DEFAULT 'vendedora'");
        } else {
            Schema::table('users', function (Blueprint $table) {
                $table->string('role', 30)->default('vendedora')->change();
            });
        }

        Schema::table('prospects', function (Blueprint $table) {
            if (! Schema::hasColumn('prospects', 'motivo_rechazo')) {
                $table->text('motivo_rechazo')->nullable()->after('observacion_motivo');
            }
        });
    }

    public function down(): void
    {
        Schema::table('prospects', function (Blueprint $table) {
            if (Schema::hasColumn('prospects', 'motivo_rechazo')) {
                $table->dropColumn('motivo_rechazo');
            }
        });

        $driver = Schema::getConnection()->getDriverName();

        if ($driver === 'pgsql') {
            DB::statement('ALTER TABLE users DROP CONSTRAINT IF EXISTS users_role_check');
            DB::statement("ALTER TABLE users ADD CONSTRAINT users_role_check CHECK (role::text = ANY (ARRAY['admin'::text, 'vendedora'::text, 'supervisor'::text]))");
        } elseif ($driver === 'mysql') {
            DB::statement("ALTER TABLE users MODIFY COLUMN role ENUM('admin', 'vendedora', 'supervisor') NOT NULL DEFAULT 'vendedora'");
        }
    }
};
