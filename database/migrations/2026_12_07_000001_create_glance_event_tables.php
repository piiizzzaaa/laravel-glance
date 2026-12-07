<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('glance_events', function (Blueprint $table): void {
            $table->date('day');
            $table->string('name');
            $table->unsignedBigInteger('occurrences');
            $table->primary(['day', 'name']);
        });

        Schema::create('glance_event_batches', function (Blueprint $table): void {
            $table->uuid('id')->primary();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('glance_event_batches');
        Schema::dropIfExists('glance_events');
    }
};
