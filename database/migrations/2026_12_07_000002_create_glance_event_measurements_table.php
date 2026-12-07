<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('glance_event_measurements', function (Blueprint $table): void {
            $table->date('day');
            $table->string('name');
            $table->string('measurement');
            $table->unsignedBigInteger('upper_bound');
            $table->unsignedBigInteger('occurrences');
            $table->primary(['day', 'name', 'measurement', 'upper_bound'], 'glance_measurements_primary');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('glance_event_measurements');
    }
};
