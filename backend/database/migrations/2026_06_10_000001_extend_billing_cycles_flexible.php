<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('billing_cycles', function (Blueprint $table) {
            if (! Schema::hasColumn('billing_cycles', 'tipo_facturacion')) {
                $table->string('tipo_facturacion', 20)->default('prepago')->after('codigo');
            }
            if (! Schema::hasColumn('billing_cycles', 'dia_pago')) {
                $table->unsignedTinyInteger('dia_pago')->nullable()->after('tipo_facturacion');
            }
            if (! Schema::hasColumn('billing_cycles', 'crear_factura_modo')) {
                $table->string('crear_factura_modo', 20)->default('dias_antes')->after('dia_pago');
            }
            if (! Schema::hasColumn('billing_cycles', 'crear_factura_dias_antes')) {
                $table->unsignedSmallInteger('crear_factura_dias_antes')->default(5)->after('crear_factura_modo');
            }
            if (! Schema::hasColumn('billing_cycles', 'crear_factura_dias_personalizado')) {
                $table->unsignedSmallInteger('crear_factura_dias_personalizado')->nullable()->after('crear_factura_dias_antes');
            }
            if (! Schema::hasColumn('billing_cycles', 'aplicar_corte')) {
                $table->string('aplicar_corte', 30)->default('despues_gracia')->after('dias_gracia');
            }
            if (! Schema::hasColumn('billing_cycles', 'bajar_velocidad')) {
                $table->boolean('bajar_velocidad')->default(false)->after('aplicar_corte');
            }
            if (! Schema::hasColumn('billing_cycles', 'tipo_impuesto')) {
                $table->string('tipo_impuesto', 30)->default('incluido')->after('bajar_velocidad');
            }
            if (! Schema::hasColumn('billing_cycles', 'impuesto_1')) {
                $table->decimal('impuesto_1', 8, 2)->nullable()->after('igv_porcentaje');
            }
            if (! Schema::hasColumn('billing_cycles', 'impuesto_2')) {
                $table->decimal('impuesto_2', 8, 2)->nullable()->after('impuesto_1');
            }
            if (! Schema::hasColumn('billing_cycles', 'impuesto_3')) {
                $table->decimal('impuesto_3', 8, 2)->nullable()->after('impuesto_2');
            }
        });

        $defaults = [
            'CICLO_15' => [
                'nombre' => 'Ciclo 15',
                'tipo_facturacion' => 'prepago',
                'dia_pago' => 15,
                'usar_ultimo_dia_si_no_existe' => false,
                'crear_factura_modo' => 'dias_antes',
                'crear_factura_dias_antes' => 5,
                'dia_generacion_factura' => 10,
                'dia_limite_pago' => 15,
                'dia_corte' => 21,
                'dias_gracia' => 5,
                'aplicar_corte' => 'despues_gracia',
                'bajar_velocidad' => false,
                'tipo_impuesto' => 'incluido',
                'igv_porcentaje' => 18,
                'moneda' => 'PEN',
                'estado' => 'activo',
                'tipo_periodo' => 'ciclo_15',
            ],
            'CICLO_30' => [
                'nombre' => 'Ciclo 30',
                'tipo_facturacion' => 'prepago',
                'dia_pago' => 30,
                'usar_ultimo_dia_si_no_existe' => true,
                'crear_factura_modo' => 'dias_antes',
                'crear_factura_dias_antes' => 5,
                'dia_generacion_factura' => 25,
                'dia_limite_pago' => 30,
                'dia_corte' => 6,
                'dias_gracia' => 5,
                'aplicar_corte' => 'despues_gracia',
                'bajar_velocidad' => false,
                'tipo_impuesto' => 'incluido',
                'igv_porcentaje' => 18,
                'moneda' => 'PEN',
                'estado' => 'activo',
                'tipo_periodo' => 'ciclo_30',
            ],
        ];

        foreach ($defaults as $codigo => $data) {
            $row = DB::table('billing_cycles')->where('codigo', $codigo)->first();
            if (! $row) {
                continue;
            }

            $payload = array_merge($data, ['updated_at' => now()]);
            if (! $row->dia_pago) {
                DB::table('billing_cycles')->where('codigo', $codigo)->update($payload);
            } else {
                DB::table('billing_cycles')->where('codigo', $codigo)->update(
                    collect($payload)->only([
                        'tipo_facturacion', 'crear_factura_modo', 'crear_factura_dias_antes',
                        'aplicar_corte', 'bajar_velocidad', 'tipo_impuesto', 'updated_at',
                    ])->all()
                );
            }
        }

        foreach (DB::table('billing_cycles')->whereNull('dia_pago')->get() as $row) {
            DB::table('billing_cycles')->where('id', $row->id)->update([
                'dia_pago' => $row->dia_limite_pago ?: $row->dia_generacion_factura,
                'tipo_facturacion' => 'prepago',
                'crear_factura_modo' => 'dias_antes',
                'crear_factura_dias_antes' => 5,
                'aplicar_corte' => 'despues_gracia',
                'bajar_velocidad' => false,
                'tipo_impuesto' => 'incluido',
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('billing_cycles', function (Blueprint $table) {
            $cols = [
                'tipo_facturacion', 'dia_pago', 'crear_factura_modo', 'crear_factura_dias_antes',
                'crear_factura_dias_personalizado', 'aplicar_corte', 'bajar_velocidad',
                'tipo_impuesto', 'impuesto_1', 'impuesto_2', 'impuesto_3',
            ];
            foreach ($cols as $col) {
                if (Schema::hasColumn('billing_cycles', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
