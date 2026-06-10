<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('prospects', function (Blueprint $table) {
            if (! Schema::hasColumn('prospects', 'converted_at')) {
                $table->timestamp('converted_at')->nullable()->after('reviewed_at');
            }
            if (! Schema::hasColumn('prospects', 'converted_by_id')) {
                $table->foreignId('converted_by_id')->nullable()->after('converted_at')
                    ->constrained('users')->nullOnDelete();
            }
            $table->index('converted_at');
            $table->index('converted_by_id');
        });
    }

    public function down(): void
    {
        Schema::table('prospects', function (Blueprint $table) {
            if (Schema::hasColumn('prospects', 'converted_by_id')) {
                $table->dropConstrainedForeignId('converted_by_id');
            }
            if (Schema::hasColumn('prospects', 'converted_at')) {
                $table->dropColumn('converted_at');
            }
        });
    }
};
