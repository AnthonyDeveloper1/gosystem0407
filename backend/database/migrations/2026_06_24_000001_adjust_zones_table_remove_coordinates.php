<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('zones')) {
            return;
        }

        Schema::table('zones', function (Blueprint $table) {
            $columnsToDrop = array_filter([
                Schema::hasColumn('zones', 'latitude') ? 'latitude' : null,
                Schema::hasColumn('zones', 'longitude') ? 'longitude' : null,
            ]);

            if ($columnsToDrop !== []) {
                $table->dropColumn($columnsToDrop);
            }
        });

        if (Schema::hasColumn('zones', 'withdrawal_months')) {
            Schema::table('zones', function (Blueprint $table) {
                $table->renameColumn('withdrawal_months', 'equipment_withdrawal_months');
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('zones')) {
            return;
        }

        if (Schema::hasColumn('zones', 'equipment_withdrawal_months')) {
            Schema::table('zones', function (Blueprint $table) {
                $table->renameColumn('equipment_withdrawal_months', 'withdrawal_months');
            });
        }

        Schema::table('zones', function (Blueprint $table) {
            if (! Schema::hasColumn('zones', 'latitude')) {
                $table->decimal('latitude', 10, 7)->nullable();
            }
            if (! Schema::hasColumn('zones', 'longitude')) {
                $table->decimal('longitude', 10, 7)->nullable();
            }
        });
    }
};
