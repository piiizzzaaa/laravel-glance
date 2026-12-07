<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('glance_page_views', function (Blueprint $table): void {
            $table->date('day');
            $table->string('route');
            $table->unsignedBigInteger('views');
            $table->primary(['day', 'route']);
        });

        Schema::create('glance_page_view_batches', function (Blueprint $table): void {
            $table->uuid('id')->primary();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('glance_page_view_batches');
        Schema::dropIfExists('glance_page_views');
    }
};
