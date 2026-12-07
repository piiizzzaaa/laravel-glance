<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('glance_page_view_targets', function (Blueprint $table): void {
            $table->date('day');
            $table->string('route');
            $path = $table->string('path', 400);

            if (in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
                $path->charset('utf8mb4')->collation('utf8mb4_bin');
            }

            $table->unsignedBigInteger('views');
            $table->primary(['day', 'route', 'path'], 'glance_targets_primary');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('glance_page_view_targets');
    }
};
