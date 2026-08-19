<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('provider_settings', function (Blueprint $table) {
            $table->id();
            $table->string('environment', 20)->default('sandbox');
            $table->string('base_url');
            $table->string('client_id');
            $table->string('client_secret')->nullable();
            $table->string('partner_id')->nullable();
            $table->string('channel_id')->nullable();
            $table->text('private_key')->nullable();
            $table->text('public_key')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('provider_settings');
    }
};
