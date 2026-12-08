<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('glance_health', function (Blueprint $table): void {
            $table->string('name', 32)->primary();
            $table->unsignedBigInteger('completed_at');
            $table->unsignedBigInteger('deleted_rows');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('glance_health');
    }
};
