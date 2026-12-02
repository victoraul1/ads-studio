<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->boolean('is_admin')->default(false);
            $t->boolean('must_change_password')->default(false);
        });
        Schema::create('workflows', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('slug')->unique();
            $t->text('description')->nullable();
            $t->timestamps();
        });
        Schema::create('workflow_versions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workflow_id')->constrained()->restrictOnDelete();
            $t->unsignedInteger('version');
            $t->longText('instructions');
            $t->json('stages');
            $t->json('input_schema')->nullable();
            $t->json('output_contract')->nullable();
            $t->timestamp('published_at')->nullable();
            $t->timestamps();
            $t->unique(['workflow_id', 'version']);
        });
        Schema::create('projects', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->restrictOnDelete();
            $t->foreignId('workflow_version_id')->nullable()->constrained()->restrictOnDelete();
            $t->string('title', 160);
            $t->longText('brief');
            $t->json('settings');
            $t->string('provider', 30);
            $t->string('status')->default('draft');
            $t->timestamps();
        });
        Schema::create('pipeline_runs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('project_id')->constrained()->restrictOnDelete();
            $t->foreignId('workflow_version_id')->constrained()->restrictOnDelete();
            $t->json('input_snapshot');
            $t->json('workflow_snapshot');
            $t->string('status')->default('queued');
            $t->string('error_kind')->nullable();
            $t->text('safe_error')->nullable();
            $t->timestamp('started_at')->nullable();
            $t->timestamp('finished_at')->nullable();
            $t->timestamps();
        });
        Schema::create('stage_runs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('pipeline_run_id')->constrained()->cascadeOnDelete();
            $t->unsignedInteger('position');
            $t->string('stage_key');
            $t->string('status')->default('pending');
            $t->unsignedInteger('attempts')->default(0);
            $t->json('checkpoint')->nullable();
            $t->string('error_kind')->nullable();
            $t->text('safe_error')->nullable();
            $t->timestamp('started_at')->nullable();
            $t->timestamp('finished_at')->nullable();
            $t->timestamps();
            $t->unique(['pipeline_run_id', 'position']);
        });
        Schema::create('outputs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('project_id')->constrained()->restrictOnDelete();
            $t->foreignId('pipeline_run_id')->unique()->constrained()->restrictOnDelete();
            $t->unsignedInteger('version');
            $t->longText('content');
            $t->json('structured')->nullable();
            $t->timestamps();
            $t->unique(['project_id', 'version']);
        });
        Schema::create('usage_records', function (Blueprint $t) {
            $t->id();
            $t->foreignId('stage_run_id')->constrained()->restrictOnDelete();
            $t->unsignedInteger('attempt');
            $t->string('provider');
            $t->string('model');
            $t->string('provider_request_id')->nullable();
            $t->unsignedBigInteger('input_tokens')->nullable();
            $t->unsignedBigInteger('cached_input_tokens')->nullable();
            $t->unsignedBigInteger('output_tokens')->nullable();
            $t->decimal('cost', 18, 8)->nullable();
            $t->string('currency', 3)->default('USD');
            $t->json('pricing_snapshot')->nullable();
            $t->timestamps();
            $t->unique(['stage_run_id', 'attempt']);
        });
    }

    public function down(): void
    {
        foreach (['usage_records', 'outputs', 'stage_runs', 'pipeline_runs', 'projects', 'workflow_versions', 'workflows'] as $table) {
            Schema::dropIfExists($table);
        } Schema::table('users', fn (Blueprint $t) => $t->dropColumn(['is_admin', 'must_change_password']));
    }
};
