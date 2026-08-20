<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Kolom bertipe "encrypted" cast menghasilkan payload base64 (iv+value+mac)
     * yang bisa melebihi 255 karakter, jadi kolomnya harus TEXT.
     */
    public function up(): void
    {
        Schema::table('api_keys', function (Blueprint $table) {
            $table->text('secret_key')->nullable()->change();
        });

        Schema::table('provider_settings', function (Blueprint $table) {
            $table->text('client_secret')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('api_keys', function (Blueprint $table) {
            $table->string('secret_key', 255)->nullable()->change();
        });

        Schema::table('provider_settings', function (Blueprint $table) {
            $table->string('client_secret', 255)->nullable()->change();
        });
    }
};
