<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\ModelCatalogController;
use App\Http\Controllers\ProjectController;
use App\Http\Controllers\StudioController;
use App\Http\Middleware\RequirePasswordChange;
use App\Models\Output;
use App\Models\Project;
use App\Models\StudioRun;
use App\Models\UsageRecord;
use App\Models\Workflow;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard');
Route::middleware('guest')->group(function () {
    Route::view('/login', 'auth.login')->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:12,1');
});
Route::middleware(['auth', 'auth.session', RequirePasswordChange::class])->group(function () {
    Route::get('/studio', [StudioController::class, 'index'])->name('studio.index');
    Route::get('/studio/models/{provider}', ModelCatalogController::class)->whereIn('provider', ['anthropic', 'openai', 'grok'])->middleware('throttle:30,1')->name('studio.models');
    Route::post('/studio', [StudioController::class, 'store'])->name('studio.store');
    Route::get('/studio/projects/{project}', [StudioController::class, 'show'])->name('studio.show');
    Route::put('/studio/projects/{project}/audio-source', [StudioController::class, 'audioSource'])->name('studio.audio-source');
    Route::put('/studio/projects/{project}/models', [StudioController::class, 'configure'])->name('studio.configure');
    Route::post('/studio/projects/{project}/assets', [StudioController::class, 'upload'])->middleware('throttle:30,1')->name('studio.upload');
    Route::post('/studio/projects/{project}/assets/{asset}/replace', [StudioController::class, 'replaceAsset'])->middleware('throttle:30,1')->name('studio.asset-replace');
    Route::post('/studio/projects/{project}/characters/reset', [StudioController::class, 'resetCharacters'])->name('studio.characters-reset');
    Route::get('/studio/assets/{asset}', [StudioController::class, 'asset'])->name('studio.asset');
    Route::post('/studio/workflows/{workflow}/avatar', [StudioController::class, 'avatar'])->name('studio.avatar');
    Route::get('/studio/workflows/{workflow}/avatar', [StudioController::class, 'avatarFile'])->name('studio.avatar-file');
    Route::get('/studio/workflows/{workflow}/poses/{pose}', [StudioController::class, 'characterPose'])->name('studio.character-pose');
    Route::post('/studio/projects/{project}/run', [StudioController::class, 'run'])->middleware('throttle:6,1')->name('studio.run');
    Route::post('/studio/projects/{project}/runs/{run}/copy', [StudioController::class, 'editCopy'])->middleware('throttle:6,1')->name('studio.copy');
    Route::post('/studio/projects/{project}/runs/{run}/resume', [StudioController::class, 'resume'])->middleware('throttle:6,1')->name('studio.resume');
    Route::get('/studio/projects/{project}/runs/{run}/characters.zip', [StudioController::class, 'downloadCharacters'])->name('studio.characters-download');
    Route::get('/studio/projects/{project}/runs/{run}/progress', [StudioController::class, 'progress'])->name('studio.progress');
    Route::get('/studio/projects/{project}/runs/{run}/{format}', [StudioController::class, 'output'])->name('studio.output');
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    Route::view('/password', 'auth.password')->name('password.edit');
    Route::put('/password', [AuthController::class, 'password'])->middleware('throttle:6,1')->name('password.update');
    Route::get('/dashboard', function (Request $r) {
        $projects = Project::where('user_id', $r->user()->id);

        return view('dashboard', ['recent' => (clone $projects)->latest()->limit(5)->get(), 'projectCount' => (clone $projects)->count(), 'outputCount' => Output::whereIn('project_id', (clone $projects)->select('id'))->count() + StudioRun::whereIn('project_id', (clone $projects)->select('id'))->where('status', 'complete')->count(), 'workflowCount' => Workflow::whereHas('versions', fn ($q) => $q->whereNotNull('published_at'))->count()]);
    })->name('dashboard');
    Route::get('/workflows', [StudioController::class, 'index'])->name('workflows');
    Route::get('/settings', function (Request $r) {
        abort_unless($r->user()->is_admin, 403);

        return view('settings');
    })->name('settings');
    Route::get('/usage', function (Request $r) {
        $usage = UsageRecord::query()->join('stage_runs', 'stage_runs.id', '=', 'usage_records.stage_run_id')->join('pipeline_runs', 'pipeline_runs.id', '=', 'stage_runs.pipeline_run_id')->join('projects', 'projects.id', '=', 'pipeline_runs.project_id')->where('projects.user_id', $r->user()->id)->select('usage_records.*');

        return view('usage', ['records' => $usage->latest('usage_records.id')->paginate(20), 'studioRuns' => StudioRun::with('project')->whereHas('project', fn ($q) => $q->where('user_id', $r->user()->id))->latest()->limit(20)->get()]);
    })->name('usage');
    Route::resource('projects', ProjectController::class)->only(['index', 'create', 'store', 'show', 'update']);
    Route::post('/projects/{project}/run', [ProjectController::class, 'run'])->middleware('throttle:6,1')->name('projects.run');
    Route::post('/projects/{project}/retry', [ProjectController::class, 'retry'])->middleware('throttle:6,1')->name('projects.retry');
    Route::get('/projects/{project}/outputs/{output}/{format}', [ProjectController::class, 'export'])->name('outputs.export');
});
