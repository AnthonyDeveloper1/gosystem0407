<?php

use App\Services\ProspectService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('prospects')) {
            return;
        }

        app(ProspectService::class)->repairStaleConversions();
    }

    public function down(): void
    {
        // No reversible: estados operativos corregidos según instalaciones existentes.
    }
};
