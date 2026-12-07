<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('glance_page_view_hours', function (Blueprint $table): void {
            $table->date('day');
            $table->unsignedTinyInteger('hour');
            $table->string('route');
            $table->unsignedBigInteger('views');
            $table->primary(['day', 'hour', 'route']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('glance_page_view_hours');
    }
};
