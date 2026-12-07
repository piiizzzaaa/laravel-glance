<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('glance_page_view_dimensions', function (Blueprint $table): void {
            $table->date('day');
            $table->string('dimension', 64);
            $table->string('value', 253);
            $table->unsignedBigInteger('views');
            $table->primary(['day', 'dimension', 'value'], 'glance_dimensions_primary');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('glance_page_view_dimensions');
    }
};
