<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales_leads', function (Blueprint $table) {
            if (! Schema::hasColumn('sales_leads', 'tipo_persona')) {
                $table->string('tipo_persona', 20)->nullable()->after('dni');
            }
            if (! Schema::hasColumn('sales_leads', 'telefono')) {
                $table->string('telefono', 15)->nullable()->after('celular');
            }
            if (! Schema::hasColumn('sales_leads', 'email')) {
                $table->string('email', 120)->nullable()->after('telefono');
            }
            if (! Schema::hasColumn('sales_leads', 'razon_social')) {
                $table->string('razon_social', 200)->nullable()->after('email');
            }
            if (! Schema::hasColumn('sales_leads', 'tipo_factura')) {
                $table->string('tipo_factura', 40)->nullable()->after('razon_social');
            }
            if (! Schema::hasColumn('sales_leads', 'regimen')) {
                $table->string('regimen', 40)->nullable()->after('tipo_factura');
            }
            if (! Schema::hasColumn('sales_leads', 'responsabilidad_fiscal')) {
                $table->string('responsabilidad_fiscal', 80)->nullable()->after('regimen');
            }
            if (! Schema::hasColumn('sales_leads', 'documento_fiscal')) {
                $table->string('documento_fiscal', 20)->nullable()->after('responsabilidad_fiscal');
            }
            if (! Schema::hasColumn('sales_leads', 'impuestos')) {
                $table->string('impuestos', 255)->nullable()->after('documento_fiscal');
            }
            if (! Schema::hasColumn('sales_leads', 'latitud')) {
                $table->decimal('latitud', 10, 7)->nullable()->after('referencia');
            }
            if (! Schema::hasColumn('sales_leads', 'longitud')) {
                $table->decimal('longitud', 10, 7)->nullable()->after('latitud');
            }
            if (! Schema::hasColumn('sales_leads', 'calle')) {
                $table->string('calle', 120)->nullable()->after('longitud');
            }
            if (! Schema::hasColumn('sales_leads', 'numero')) {
                $table->string('numero', 20)->nullable()->after('calle');
            }
            if (! Schema::hasColumn('sales_leads', 'ciudad')) {
                $table->string('ciudad', 80)->nullable()->after('numero');
            }
            if (! Schema::hasColumn('sales_leads', 'departamento')) {
                $table->string('departamento', 80)->nullable()->after('ciudad');
            }
            if (! Schema::hasColumn('sales_leads', 'punto_conexion')) {
                $table->string('punto_conexion', 80)->nullable()->after('departamento');
            }
            if (! Schema::hasColumn('sales_leads', 'datos_adicionales')) {
                $table->string('datos_adicionales', 255)->nullable()->after('punto_conexion');
            }
        });
    }

    public function down(): void
    {
        Schema::table('sales_leads', function (Blueprint $table) {
            $columns = [
                'tipo_persona', 'telefono', 'email', 'razon_social', 'tipo_factura',
                'regimen', 'responsabilidad_fiscal', 'documento_fiscal', 'impuestos',
                'latitud', 'longitud', 'calle', 'numero', 'ciudad', 'departamento',
                'punto_conexion', 'datos_adicionales',
            ];
            foreach ($columns as $column) {
                if (Schema::hasColumn('sales_leads', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
