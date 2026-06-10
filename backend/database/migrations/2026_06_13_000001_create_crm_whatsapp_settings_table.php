<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('crm_whatsapp_settings', function (Blueprint $table) {
            $table->id();
            $table->string('provider_name', 120)->nullable();
            $table->string('endpoint_api', 500)->nullable();
            $table->text('api_token')->nullable();
            $table->string('test_phone', 32)->nullable();
            $table->boolean('active')->default(false);
            $table->boolean('test_mode')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('crm_whatsapp_settings');
    }
};
