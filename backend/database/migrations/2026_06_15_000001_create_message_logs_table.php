<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('message_logs', function (Blueprint $table) {
            $table->id();
            $table->string('channel', 32)->default('whatsapp');
            $table->string('context', 120)->nullable();
            $table->string('template_code', 80)->nullable();
            $table->unsignedBigInteger('template_id')->nullable();
            $table->string('recipient', 32)->nullable();
            $table->text('message')->nullable();
            $table->string('status', 32);
            $table->text('response')->nullable();
            $table->timestamps();

            $table->index(['channel', 'status']);
            $table->index('template_code');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('message_logs');
    }
};
