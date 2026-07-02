<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('company_profiles', function (Blueprint $table) {
            $table->id();
            $table->string('trade_name')->default('GO Systems');
            $table->string('legal_name')->nullable();
            $table->string('ruc', 20)->nullable();
            $table->string('address')->nullable();
            $table->string('country', 64)->default('Perú');
            $table->string('country_code', 4)->default('PE');
            $table->string('timezone', 64)->default('America/Lima');
            $table->string('locale', 8)->default('es');
            $table->string('currency', 8)->default('PEN');
            $table->string('currency_symbol', 8)->default('S/');
            $table->string('phone_code', 8)->default('+51');
            $table->string('phone', 32)->nullable();
            $table->string('email')->nullable();
            $table->boolean('block_country_login')->default(true);
            $table->string('portal_name')->default('GO Systems');
            $table->string('pwa_app_name')->default('GO Systems');
            $table->string('pwa_theme_color', 16)->default('#1677ff');
            $table->boolean('messaging_include_corporate')->default(false);
            $table->boolean('messaging_include_personal')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('company_profiles');
    }
};
