<?php

namespace Tests\Feature;

use App\Contracts\StageHandler;
use App\Exceptions\OutputValidationFailure;
use App\Jobs\ProcessStage;
use App\Models\Output;
use App\Models\PipelineRun;
use App\Models\Project;
use App\Models\StageRun;
use App\Models\UsageRecord;
use App\Models\User;
use App\Models\Workflow;
use App\Models\WorkflowVersion;
use App\Services\Pipeline;
use App\Services\StageResult;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class FoundationTest extends TestCase
{
    use RefreshDatabase;

    private function owner(): User
    {
        return User::factory()->create(['must_change_password' => false, 'is_admin' => true]);
    }

    private function project(User $u): Project
    {
        return Project::create(['user_id' => $u->id, 'title' => 'A private brief', 'brief' => 'Original brief <script>alert(1)</script>', 'provider' => 'openai', 'settings' => ['audience' => 'Owners']]);
    }

    private function ready(Project $p): void
    {
        config(['ads.generation_enabled' => true, 'ads.providers.openai.key' => 'fake-test-only', 'ads.providers.openai.model' => 'fake-model', 'ads.handlers' => ['first' => TestHandler::class, 'last' => TestHandler::class]]);
        $w = Workflow::create(['name' => 'Test fixture only', 'slug' => 'test-only']);
        $v = WorkflowVersion::create(['workflow_id' => $w->id, 'version' => 1, 'instructions' => 'Fixture for automated testing only', 'stages' => [['key' => 'first'], ['key' => 'last']], 'output_contract' => ['fixture' => true], 'published_at' => now()]);
        $p->update(['workflow_version_id' => $v->id]);
        $p->refresh();
    }

    public function test_private_pages_require_login(): void
    {
        foreach (['/dashboard', '/projects', '/workflows', '/usage', '/settings'] as $url) {
            $this->get($url)->assertRedirect('/login');
        } $this->get('/register')->assertNotFound();
    }

    public function test_login_and_temporary_password_gate(): void
    {
        $u = $this->owner();
        $u->forceFill(['password' => 'TemporaryPassword123!', 'must_change_password' => true])->save();
        $this->post('/login', ['email' => $u->email, 'password' => 'TemporaryPassword123!'])->assertRedirect('/dashboard');
        $this->get('/dashboard')->assertRedirect('/password');
        $this->put('/password', ['current_password' => 'TemporaryPassword123!', 'password' => 'MyNewPrivatePassword456!', 'password_confirmation' => 'MyNewPrivatePassword456!'])->assertRedirect('/dashboard');
        $this->assertFalse($u->fresh()->must_change_password);
        $this->assertTrue(Hash::check('MyNewPrivatePassword456!', $u->fresh()->password));
    }

    public function test_repeated_bad_logins_are_limited(): void
    {
        $u = $this->owner();
        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['email' => $u->email, 'password' => 'wrong'])->assertSessionHasErrors('email');
        }
        $this->post('/login', ['email' => $u->email, 'password' => 'password'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_brief_is_saved_without_dispatch_and_secrets_are_not_exposed(): void
    {
        Queue::fake();
        config(['ads.providers.openai.key' => 'secret-not-for-browser']);
        $u = $this->owner();
        $this->actingAs($u)->post('/projects', ['title' => 'Launch', 'brief' => "  Keep this complete\n", 'provider' => 'anthropic', 'audience' => 'Creators'])->assertRedirect();
        $p = Project::firstOrFail();
        $this->assertSame("  Keep this complete\n", $p->brief);
        $this->assertSame('Creators', $p->settings['audience']);
        $this->assertNull($p->workflow_version_id);
        Queue::assertNothingPushed();
        $this->get('/settings')->assertOk()->assertDontSee('secret-not-for-browser');
        $this->post('/projects/'.$p->id.'/run')->assertSessionHasErrors('generation');
        Queue::assertNothingPushed();
    }

    public function test_other_users_cannot_view_modify_run_or_export_projects(): void
    {
        $p = $this->project($this->owner());
        $this->ready($p);
        Queue::fake();
        $run = app(Pipeline::class)->start($p);
        $output = Output::create(['project_id' => $p->id, 'pipeline_run_id' => $run->id, 'version' => 1, 'content' => 'Private output']);
        $this->actingAs($this->owner());
        $this->get('/projects/'.$p->id)->assertNotFound();
        $this->patch('/projects/'.$p->id, ['provider' => 'grok'])->assertNotFound();
        $this->post('/projects/'.$p->id.'/run')->assertNotFound();
        $this->post('/projects/'.$p->id.'/retry')->assertNotFound();
        $this->get('/projects/'.$p->id.'/outputs/'.$output->id.'/txt')->assertNotFound();
    }

    public function test_pages_render_empty_states_and_escape_brief(): void
    {
        $u = $this->owner();
        $p = $this->project($u);
        $this->actingAs($u);
        foreach (['/dashboard', '/projects', '/projects/create', '/workflows', '/usage', '/settings', '/password'] as $url) {
            $this->get($url)->assertOk();
        }
        $this->get('/projects/'.$p->id)->assertOk()->assertSee('&lt;script&gt;', false)->assertDontSee('<script>alert(1)</script>', false);
        $this->get('/workflows')->assertSee('No advertising workflows have been added yet.');
    }

    public function test_checkpoint_resume_keeps_completed_work_and_immutable_snapshot(): void
    {
        Queue::fake();
        $u = $this->owner();
        $p = $this->project($u);
        $this->ready($p);
        $run = app(Pipeline::class)->start($p);
        $stages = $run->stages()->get();
        (new ProcessStage($stages[0]->id))->handle();
        $this->assertSame('complete', $stages[0]->fresh()->status);
        config(['ads.handlers.last' => InvalidHandler::class]);
        (new ProcessStage($stages[1]->id))->handle();
        $this->assertSame('validation', $run->fresh()->error_kind);
        $this->assertSame(2, UsageRecord::count());
        $snapshot = $run->input_snapshot;
        $p->update(['provider' => 'grok']);
        config(['ads.handlers.last' => TestHandler::class]);
        app(Pipeline::class)->resume($p);
        (new ProcessStage($stages[1]->id))->handle();
        (new ProcessStage($stages[0]->id))->handle();
        $this->assertSame(1, $stages[0]->fresh()->attempts);
        $this->assertSame(2, $stages[1]->fresh()->attempts);
        $this->assertSame('complete', $run->fresh()->status);
        $this->assertSame($snapshot, $run->fresh()->input_snapshot);
        $this->assertSame(1, Output::count());
        $this->actingAs($u)->get('/projects/'.$p->id.'/outputs/'.Output::first()->id.'/txt')->assertOk()->assertSee('Complete final prompt');
        $this->get('/projects/'.$p->id.'/outputs/'.Output::first()->id.'/json')->assertJsonPath('version', 1);
    }

    public function test_published_versions_cannot_be_edited(): void
    {
        $p = $this->project($this->owner());
        $this->ready($p);
        $this->expectException(\LogicException::class);
        $p->workflowVersion->update(['instructions' => 'Changed']);
    }

    public function test_direct_worker_execution_respects_generation_kill_switch(): void
    {
        Queue::fake();
        $p = $this->project($this->owner());
        $this->ready($p);
        $run = app(Pipeline::class)->start($p);
        config(['ads.generation_enabled' => false]);
        (new ProcessStage($run->stages()->first()->id))->handle();
        $this->assertSame('configuration', $run->fresh()->error_kind);
        $this->assertSame(0, Output::count());
    }

    public function test_duplicate_active_run_is_rejected(): void
    {
        Queue::fake();
        $p = $this->project($this->owner());
        $this->ready($p);
        app(Pipeline::class)->start($p);
        $this->actingAs($p->user)->post('/projects/'.$p->id.'/run')->assertSessionHasErrors('generation');
        $this->assertSame(1, $p->runs()->count());
    }

    public function test_non_admin_cannot_view_provider_settings(): void
    {
        $this->actingAs(User::factory()->create())->get('/settings')->assertForbidden();
    }
}
class TestHandler implements StageHandler
{
    public function execute(PipelineRun $run, StageRun $stage): StageResult
    {
        return new StageResult(['completed' => $stage->stage_key], 'Complete final prompt', ['input_tokens' => 20, 'output_tokens' => 10, 'cost' => null]);
    }

    public function validate(StageResult $result, array $contract): void {}
}
class InvalidHandler extends TestHandler
{
    public function validate(StageResult $result, array $contract): void
    {
        throw new OutputValidationFailure('Test only');
    }
}
