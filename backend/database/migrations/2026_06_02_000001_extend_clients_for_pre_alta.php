<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            $table->string('tipo_documento', 10)->default('dni')->after('id');
            $table->string('email')->nullable()->after('apellidos');
            $table->string('telefono_3', 15)->nullable()->after('telefono_2');
            $table->enum('modo_cobro', ['prepago', 'postpago'])->nullable()->after('plan_id');
            $table->enum('tecnologia', ['pppoe', 'simple_queue'])->nullable()->after('modo_cobro');
            $table->foreignId('pppoe_plan_id')->nullable()->after('tecnologia')
                ->constrained('pppoe_plans')->nullOnDelete();
            $table->decimal('precio_referencia', 10, 2)->nullable()->after('pppoe_plan_id');
            $table->foreignId('ip_pool_address_id')->nullable()->after('ip_address')
                ->constrained('ip_pool_addresses')->nullOnDelete();
            $table->text('notas_tecnicas')->nullable()->after('referencia');
            $table->boolean('aviso_whatsapp')->default(false)->after('notas_tecnicas');
            $table->boolean('aviso_email')->default(false)->after('aviso_whatsapp');
        });

        DB::statement('ALTER TABLE clients ALTER COLUMN dni TYPE varchar(11)');
        DB::statement('ALTER TABLE clients ALTER COLUMN apellidos DROP NOT NULL');
        DB::statement('ALTER TABLE clients ALTER COLUMN departamento DROP NOT NULL');
        DB::statement('ALTER TABLE clients ALTER COLUMN provincia DROP NOT NULL');
        DB::statement('ALTER TABLE clients ALTER COLUMN distrito DROP NOT NULL');

        DB::statement('ALTER TABLE clients DROP CONSTRAINT IF EXISTS clients_estado_check');
        DB::statement("ALTER TABLE clients ADD CONSTRAINT clients_estado_check CHECK (estado IN (
            'pre_registro', 'en_proceso', 'finalizada', 'suspendido', 'baja', 'activo', 'moroso', 'pendiente_instalacion'
        ))");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE clients DROP CONSTRAINT IF EXISTS clients_estado_check');
        DB::statement("ALTER TABLE clients ADD CONSTRAINT clients_estado_check CHECK (estado IN (
            'pre_registro', 'en_proceso', 'finalizada', 'suspendido', 'baja', 'activo', 'moroso'
        ))");

        Schema::table('clients', function (Blueprint $table) {
            $table->dropForeign(['pppoe_plan_id']);
            $table->dropForeign(['ip_pool_address_id']);
            $table->dropColumn([
                'tipo_documento',
                'email',
                'telefono_3',
                'modo_cobro',
                'tecnologia',
                'pppoe_plan_id',
                'ip_pool_address_id',
                'precio_referencia',
                'notas_tecnicas',
                'aviso_whatsapp',
                'aviso_email',
            ]);
        });

        DB::statement('ALTER TABLE clients ALTER COLUMN dni TYPE varchar(8)');
    }
};
