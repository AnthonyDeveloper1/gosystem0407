<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('billing_cycles')) {
            Schema::create('billing_cycles', function (Blueprint $table) {
                $table->id();
                $table->string('nombre', 80);
                $table->string('codigo', 30)->unique();
                $table->unsignedTinyInteger('dia_generacion_factura');
                $table->boolean('usar_ultimo_dia_si_no_existe')->default(false);
                $table->string('tipo_periodo', 30);
                $table->unsignedTinyInteger('dia_limite_pago');
                $table->unsignedTinyInteger('dia_corte');
                $table->unsignedTinyInteger('dias_gracia')->default(5);
                $table->string('hora_generacion', 5)->default('09:00');
                $table->string('hora_corte', 5)->default('13:00');
                $table->string('moneda', 3)->default('PEN');
                $table->decimal('igv_porcentaje', 5, 2)->default(18);
                $table->string('estado', 20)->default('activo');
                $table->timestamp('ultima_generacion_automatica')->nullable();
                $table->string('ultima_generacion_periodo', 20)->nullable();
                $table->boolean('es_principal')->default(false);
                $table->timestamps();
            });
        }

        if (DB::table('billing_cycles')->count() === 0) {
            DB::table('billing_cycles')->insert([
                [
                    'nombre'                        => 'Ciclo 15',
                    'codigo'                        => 'CICLO_15',
                    'dia_generacion_factura'        => 15,
                    'usar_ultimo_dia_si_no_existe'  => false,
                    'tipo_periodo'                  => 'ciclo_15',
                    'dia_limite_pago'               => 20,
                    'dia_corte'                     => 21,
                    'dias_gracia'                   => 5,
                    'hora_generacion'               => '09:00',
                    'hora_corte'                    => '13:00',
                    'moneda'                        => 'PEN',
                    'igv_porcentaje'                => 18,
                    'estado'                        => 'activo',
                    'es_principal'                  => true,
                    'created_at'                    => now(),
                    'updated_at'                    => now(),
                ],
                [
                    'nombre'                        => 'Ciclo 30',
                    'codigo'                        => 'CICLO_30',
                    'dia_generacion_factura'        => 30,
                    'usar_ultimo_dia_si_no_existe'  => true,
                    'tipo_periodo'                  => 'ciclo_30',
                    'dia_limite_pago'               => 5,
                    'dia_corte'                     => 6,
                    'dias_gracia'                   => 5,
                    'hora_generacion'               => '09:00',
                    'hora_corte'                    => '13:00',
                    'moneda'                        => 'PEN',
                    'igv_porcentaje'                => 18,
                    'estado'                        => 'activo',
                    'es_principal'                  => true,
                    'created_at'                    => now(),
                    'updated_at'                    => now(),
                ],
            ]);
        }

        Schema::table('clients', function (Blueprint $table) {
            if (! Schema::hasColumn('clients', 'ciclo_facturacion_id')) {
                $table->foreignId('ciclo_facturacion_id')->nullable()->after('precio_referencia')
                    ->constrained('billing_cycles')->nullOnDelete();
            }
            if (! Schema::hasColumn('clients', 'fecha_instalacion')) {
                $table->date('fecha_instalacion')->nullable()->after('precio_referencia');
            }
            if (! Schema::hasColumn('clients', 'facturacion_activa')) {
                $table->boolean('facturacion_activa')->default(true);
            }
            if (! Schema::hasColumn('clients', 'primer_periodo_inicio')) {
                $table->date('primer_periodo_inicio')->nullable();
            }
            if (! Schema::hasColumn('clients', 'primer_periodo_fin')) {
                $table->date('primer_periodo_fin')->nullable();
            }
            if (! Schema::hasColumn('clients', 'primer_monto_proporcional')) {
                $table->decimal('primer_monto_proporcional', 10, 2)->nullable();
            }
            if (! Schema::hasColumn('clients', 'primera_factura_generada')) {
                $table->boolean('primera_factura_generada')->default(false);
            }
        });

        Schema::table('invoices', function (Blueprint $table) {
            if (! Schema::hasColumn('invoices', 'tipo_factura')) {
                $table->string('tipo_factura', 20)->default('mensual')->after('client_id');
            }
            if (! Schema::hasColumn('invoices', 'billing_cycle_id')) {
                $table->foreignId('billing_cycle_id')->nullable()->after('client_id')
                    ->constrained('billing_cycles')->nullOnDelete();
            }
            if (! Schema::hasColumn('invoices', 'installation_id')) {
                $table->foreignId('installation_id')->nullable()
                    ->constrained('installations')->nullOnDelete();
            }
        });

        DB::statement('ALTER TABLE invoices ALTER COLUMN fecha_corte DROP NOT NULL');
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropConstrainedForeignId('installation_id');
            $table->dropConstrainedForeignId('billing_cycle_id');
            $table->dropColumn('tipo_factura');
        });

        Schema::table('clients', function (Blueprint $table) {
            $table->dropConstrainedForeignId('ciclo_facturacion_id');
            $table->dropColumn([
                'fecha_instalacion',
                'facturacion_activa',
                'primer_periodo_inicio',
                'primer_periodo_fin',
                'primer_monto_proporcional',
                'primera_factura_generada',
            ]);
        });

        Schema::dropIfExists('billing_cycles');
    }
};
