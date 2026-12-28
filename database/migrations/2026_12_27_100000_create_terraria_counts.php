<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Kept when the extension is removed, so it is made only when it is not there.
        if (Schema::hasTable('terraria_counts')) {
            return;
        }
        // A server whose game is asked every five minutes how many play. No row: it is not asked.
        Schema::create('terraria_counts', function (Blueprint $table): void {
            $table->unsignedInteger('server_id')->primary();
            $table->unsignedInteger('user_id');
            $table->unsignedBigInteger('due')->index();
            $table->foreign('server_id')->references('id')->on('servers')->cascadeOnDelete();
        });
    }

    public function down(): void {}
};
