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
            if (! Schema::hasColumn('installations', 'finalized_at')) {
                $table->timestamp('finalized_at')->nullable()->after('instalado_at');
            }
            if (! Schema::hasColumn('installations', 'finalized_by_id')) {
                $table->foreignId('finalized_by_id')->nullable()->after('finalized_at')
                    ->constrained('users')->nullOnDelete();
            }
        });

        if (Schema::hasColumn('installations', 'wizard_data')) {
            $rows = DB::table('installations')
                ->whereNotNull('wizard_data')
                ->whereIn('estado', ['finalizado', 'completado'])
                ->get(['id', 'wizard_data', 'instalado_at', 'finalized_at', 'finalized_by_id']);

            foreach ($rows as $row) {
                $wizard = json_decode($row->wizard_data, true);
                if (! is_array($wizard)) {
                    continue;
                }

                $updates = [];
                if (! $row->finalized_at && ! empty($wizard['finalized_at'])) {
                    $updates['finalized_at'] = $wizard['finalized_at'];
                } elseif (! $row->finalized_at && $row->instalado_at) {
                    $updates['finalized_at'] = $row->instalado_at;
                }

                if (! $row->finalized_by_id && ! empty($wizard['finalized_by_id'])) {
                    $updates['finalized_by_id'] = $wizard['finalized_by_id'];
                }

                if ($updates !== []) {
                    DB::table('installations')->where('id', $row->id)->update($updates);
                }
            }
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('installations')) {
            return;
        }

        Schema::table('installations', function (Blueprint $table) {
            if (Schema::hasColumn('installations', 'finalized_by_id')) {
                $table->dropConstrainedForeignId('finalized_by_id');
            }
            if (Schema::hasColumn('installations', 'finalized_at')) {
                $table->dropColumn('finalized_at');
            }
        });
    }
};
