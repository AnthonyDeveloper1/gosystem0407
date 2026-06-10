<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('prospect_evidence', function (Blueprint $table) {
            $table->id();
            $table->foreignId('prospect_id')->constrained('prospects')->cascadeOnDelete();
            $table->string('type', 50);
            $table->string('title', 150);
            $table->string('file_url', 500);
            $table->string('thumbnail_url', 500)->nullable();
            $table->string('file_name', 255);
            $table->string('mime_type', 80);
            $table->unsignedInteger('size_bytes');
            $table->unsignedSmallInteger('width')->nullable();
            $table->unsignedSmallInteger('height')->nullable();
            $table->foreignId('created_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('prospect_id');
            $table->index('type');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('prospect_evidence');
    }
};
