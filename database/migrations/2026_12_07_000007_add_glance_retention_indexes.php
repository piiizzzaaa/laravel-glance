<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const BATCH_TABLES = ['glance_page_view_batches', 'glance_event_batches'];

    public function up(): void
    {
        $migratedAt = now()->timestamp;

        foreach (self::BATCH_TABLES as $table) {
            Schema::table($table, function (Blueprint $table): void {
                $table->unsignedBigInteger('claimed_at')->nullable()->index();
            });

            DB::table($table)->whereNull('claimed_at')->update(['claimed_at' => $migratedAt]);
        }

        Schema::table('glance_page_titles', function (Blueprint $table): void {
            $table->index('observed_at');
        });
    }

    public function down(): void
    {
        foreach (self::BATCH_TABLES as $table) {
            Schema::table($table, function (Blueprint $table): void {
                $table->dropIndex(['claimed_at']);
                $table->dropColumn('claimed_at');
            });
        }

        Schema::table('glance_page_titles', function (Blueprint $table): void {
            $table->dropIndex(['observed_at']);
        });
    }
};
