<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('glance_page_titles', function (Blueprint $table): void {
            $table->string('route');
            $path = $table->string('path', 400);

            if (in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
                $path->charset('utf8mb4')->collation('utf8mb4_bin');
            }

            $table->string('locale', 24);
            $table->string('title', 200);
            $table->unsignedBigInteger('observed_at');
            $table->primary(['route', 'path', 'locale'], 'glance_titles_primary');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('glance_page_titles');
    }
};
