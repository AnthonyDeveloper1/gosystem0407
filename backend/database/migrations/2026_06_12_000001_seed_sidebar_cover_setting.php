<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $exists = DB::table('settings')->where('key', 'sidebar_cover_path')->exists();

        if (! $exists) {
            DB::table('settings')->insert([
                'key'        => 'sidebar_cover_path',
                'value'      => '',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        DB::table('settings')->where('key', 'sidebar_cover_path')->delete();
    }
};
