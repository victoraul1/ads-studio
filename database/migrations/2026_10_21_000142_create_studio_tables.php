<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('workflows', function (Blueprint $table) {
            $table->string('avatar_path')->nullable();
        });
        Schema::create('studio_assets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 20);
            $table->string('path');
            $table->string('name');
            $table->string('mime', 80);
            $table->unsignedBigInteger('size');
            $table->timestamps();
        });
        Schema::create('studio_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->uuid('token')->unique();
            $table->string('status', 40)->default('queued');
            $table->json('input');
            $table->json('result')->nullable();
            $table->text('error')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('studio_runs');
        Schema::dropIfExists('studio_assets');
        Schema::table('workflows', fn (Blueprint $table) => $table->dropColumn('avatar_path'));
    }
};
