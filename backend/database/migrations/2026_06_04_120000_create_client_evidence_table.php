<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('client_evidence', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained('clients')->cascadeOnDelete();
            $table->string('type', 50);
            $table->string('title', 150);
            $table->text('description')->nullable();
            $table->string('file_url', 500);
            $table->string('thumbnail_url', 500)->nullable();
            $table->string('file_name', 255);
            $table->string('mime_type', 80);
            $table->unsignedInteger('size_bytes');
            $table->unsignedSmallInteger('width')->nullable();
            $table->unsignedSmallInteger('height')->nullable();
            $table->string('origin', 30);
            $table->foreignId('created_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('client_id');
            $table->index('type');
            $table->index('origin');
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('client_evidence');
    }
};
