<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('callback_logs', function (Blueprint $table) {
            $table->id();
            $table->string('provider', 30)->default('snap');
            $table->string('endpoint');
            $table->json('payload')->nullable();
            $table->boolean('signature_valid')->default(false);
            $table->unsignedSmallInteger('status_code')->nullable();
            $table->timestamps();

            $table->index(['provider', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('callback_logs');
    }
};
