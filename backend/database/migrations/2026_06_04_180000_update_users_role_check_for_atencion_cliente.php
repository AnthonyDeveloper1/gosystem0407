<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Actualiza users_role_check en PostgreSQL para permitir atencion_cliente.
 * No modifica filas existentes ni recrea la tabla users.
 */
return new class extends Migration
{
    private const CONSTRAINT = 'users_role_check';

    /** @var list<string> */
    private const ROLES_UP = ['admin', 'vendedora', 'supervisor', 'atencion_cliente'];

    /** @var list<string> */
    private const ROLES_DOWN = ['admin', 'vendedora', 'supervisor'];

    public function up(): void
    {
        if (Schema::getConnection()->getDriverName() !== 'pgsql') {
            return;
        }

        $this->replaceRoleCheck(self::ROLES_UP);
    }

    public function down(): void
    {
        if (Schema::getConnection()->getDriverName() !== 'pgsql') {
            return;
        }

        $this->replaceRoleCheck(self::ROLES_DOWN);
    }

    /**
     * @param  list<string>  $roles
     */
    private function replaceRoleCheck(array $roles): void
    {
        $allowed = implode(', ', array_map(
            fn (string $role) => DB::getPdo()->quote($role),
            $roles
        ));

        DB::statement('ALTER TABLE users DROP CONSTRAINT IF EXISTS ' . self::CONSTRAINT);
        DB::statement(
            'ALTER TABLE users ADD CONSTRAINT ' . self::CONSTRAINT
            . ' CHECK (role IN (' . $allowed . '))'
        );
    }
};
