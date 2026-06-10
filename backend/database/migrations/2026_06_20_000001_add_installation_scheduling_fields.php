<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('installations')) {
            return;
        }

        Schema::table('installations', function (Blueprint $table) {
            if (! Schema::hasColumn('installations', 'fecha_programada_instalacion')) {
                $table->date('fecha_programada_instalacion')->nullable()->after('fecha');
            }
            if (! Schema::hasColumn('installations', 'turno_instalacion')) {
                $table->string('turno_instalacion', 30)->nullable()->after('fecha_programada_instalacion');
            }
            if (! Schema::hasColumn('installations', 'tecnico_id')) {
                $table->foreignId('tecnico_id')->nullable()->after('user_id')->constrained('users')->nullOnDelete();
            }
            if (! Schema::hasColumn('installations', 'prioridad_instalacion')) {
                $table->string('prioridad_instalacion', 20)->default('normal')->after('turno_instalacion');
            }
            if (! Schema::hasColumn('installations', 'duracion_estimada_instalacion')) {
                $table->string('duracion_estimada_instalacion', 30)->nullable()->after('prioridad_instalacion');
            }
            if (! Schema::hasColumn('installations', 'referencia_instalacion')) {
                $table->text('referencia_instalacion')->nullable()->after('duracion_estimada_instalacion');
            }
            if (! Schema::hasColumn('installations', 'observacion_instalacion')) {
                $table->text('observacion_instalacion')->nullable()->after('referencia_instalacion');
            }
        });

        if (Schema::hasColumn('installations', 'fecha_programada_instalacion')
            && Schema::hasColumn('installations', 'fecha')) {
            DB::statement('
                UPDATE installations
                SET fecha_programada_instalacion = fecha
                WHERE fecha_programada_instalacion IS NULL AND fecha IS NOT NULL
            ');
        }

        if (Schema::hasColumn('installations', 'tecnico_id')
            && Schema::hasColumn('installations', 'user_id')) {
            DB::statement('
                UPDATE installations i
                SET tecnico_id = i.user_id
                WHERE i.tecnico_id IS NULL
                  AND i.user_id IS NOT NULL
                  AND EXISTS (
                      SELECT 1 FROM users u
                      WHERE u.id = i.user_id AND u.role = \'tecnico\'
                  )
            ');
        }

        DB::statement('ALTER TABLE installations ALTER COLUMN fecha DROP NOT NULL');
        DB::statement('ALTER TABLE installations ALTER COLUMN user_id DROP NOT NULL');
        DB::statement('ALTER TABLE installations ALTER COLUMN hora_inicio DROP NOT NULL');
        DB::statement('ALTER TABLE installations ALTER COLUMN hora_fin DROP NOT NULL');
    }

    public function down(): void
    {
        if (! Schema::hasTable('installations')) {
            return;
        }

        Schema::table('installations', function (Blueprint $table) {
            $columns = [
                'observacion_instalacion',
                'referencia_instalacion',
                'duracion_estimada_instalacion',
                'prioridad_instalacion',
            ];

            foreach ($columns as $column) {
                if (Schema::hasColumn('installations', $column)) {
                    $table->dropColumn($column);
                }
            }

            if (Schema::hasColumn('installations', 'tecnico_id')) {
                $table->dropConstrainedForeignId('tecnico_id');
            }

            foreach (['turno_instalacion', 'fecha_programada_instalacion'] as $column) {
                if (Schema::hasColumn('installations', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
