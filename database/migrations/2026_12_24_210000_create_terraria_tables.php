<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Kept when the extension is removed, so each is made only when it is not there.
        if (! Schema::hasTable('terraria_plans')) {
            Schema::create('terraria_plans', function (Blueprint $table): void {
                $table->id();
                $table->unsignedInteger('server_id')->unique();
                $table->unsignedInteger('user_id')->nullable();
                $table->unsignedBigInteger('at')->nullable()->index();
                $table->string('what', 10)->default('restart');
                $table->string('daily', 5)->nullable();
                $table->string('zone', 64)->nullable();
                $table->string('message', 200)->nullable();
                $table->json('said')->nullable();
                $table->string('note', 20)->nullable();
                $table->foreign('server_id')->references('id')->on('servers')->cascadeOnDelete();
            });
        }
        if (! Schema::hasTable('terraria_changes')) {
            Schema::create('terraria_changes', function (Blueprint $table): void {
                $table->id();
                $table->unsignedInteger('server_id')->index();
                $table->unsignedInteger('user_id')->nullable();
                $table->string('kind', 12);
                $table->string('was', 60)->nullable();
                $table->string('version', 60);
                $table->string('step', 12);
                $table->string('state', 12)->index();
                $table->string('why', 30)->nullable();
                $table->json('data')->nullable();
                $table->unsignedSmallInteger('tries')->default(0);
                $table->unsignedBigInteger('beat')->default(0);
                $table->unsignedBigInteger('made')->default(0);
                $table->foreign('server_id')->references('id')->on('servers')->cascadeOnDelete();
            });
        }
    }

    public function down(): void {}
};
