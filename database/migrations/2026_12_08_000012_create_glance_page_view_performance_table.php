<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('glance_page_view_performance', function (Blueprint $table): void {
            $table->date('day');
            $table->string('route');
            $path = $table->string('path', 400);
            if (in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
                $path->charset('utf8mb4')->collation('utf8mb4_bin');
            }
            $table->unsignedBigInteger('response_us')->default(0);
            $table->unsignedBigInteger('timed')->default(0);
            $table->unsignedBigInteger('html_bytes')->default(0);
            $table->unsignedBigInteger('sized')->default(0);
            $table->primary(['day', 'route', 'path'], 'glance_performance_primary');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('glance_page_view_performance');
    }
};
