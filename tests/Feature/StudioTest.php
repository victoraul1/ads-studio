<?php

namespace Tests\Feature;

use App\Jobs\RunStudioGraph;
use App\Models\Project;
use App\Models\StudioAsset;
use App\Models\StudioRun;
use App\Models\User;
use App\Models\Workflow;
use App\Models\WorkflowVersion;
use App\Services\StudioEngine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class StudioTest extends TestCase
{
    use RefreshDatabase;

    private function owner(): User
    {
        return User::factory()->create(['is_admin' => true, 'must_change_password' => false]);
    }

    private function models(): array
    {
        return array_fill_keys(['intake', 'creative', 'validator', 'assembler'], ['provider' => 'anthropic', 'model' => 'fixture']);
    }

    private function project(User $owner): Project
    {
        $workflow = Workflow::create(['name' => 'Fixture workflow', 'slug' => 'fixture']);
        $version = WorkflowVersion::create(['workflow_id' => $workflow->id, 'version' => 1, 'instructions' => 'Fixture', 'stages' => [], 'input_schema' => ['studio' => ['slug' => 'fixture', 'name' => 'Fixture workflow', 'character' => 'Fixed character', 'animation' => 'Fixed animation', 'typography' => 'Inter', 'voice' => 'Warm voice', 'duration_min' => 40, 'duration_max' => 50]], 'published_at' => now()]);

        return Project::create(['user_id' => $owner->id, 'workflow_version_id' => $version->id, 'title' => 'Test ad', 'brief' => 'A <script>bad()</script> product', 'provider' => 'anthropic', 'settings' => ['studio' => true, 'audience' => 'California adults', 'language' => 'English', 'models' => $this->models()]]);
    }

    private function ready(Project $project): void
    {
        config(['ads.generation_enabled' => true, 'ads.providers.anthropic.key' => 'fixture-secret', 'studio.elevenlabs_key' => 'fixture-tts', 'studio.voices.fixture' => 'voice']);
        foreach (range(1, 6) as $i) {
            StudioAsset::create(['project_id' => $project->id, 'kind' => $i === 6 ? 'reference' : 'product', 'path' => 'fixture/'.$i, 'name' => 'asset-'.$i, 'mime' => $i === 6 ? 'video/mp4' : 'image/png', 'size' => 10]);
        }
    }

    private function png(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('portrait.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII='));
    }

    public function test_import_is_idempotent_and_publishes_all_fifteen_workflows(): void
    {
        $this->artisan('ads:import-workflows')->assertSuccessful();
        $this->artisan('ads:import-workflows')->assertSuccessful();
        $this->assertDatabaseCount('workflows', 15);
        $this->assertDatabaseCount('workflow_versions', 15);
        $this->actingAs($this->owner())->get('/studio')->assertOk()->assertSee('Alice — Hogar, construcción y proptech')->assertSee('Marco — Viajes y hotelería');
    }

    public function test_catalog_rename_preserves_workflow_identity_avatar_and_published_instructions(): void
    {
        $this->artisan('ads:import-workflows')->assertSuccessful();
        $workflow = Workflow::where('slug', 'construction-houses')->firstOrFail();
        $workflow->update(['avatar_path' => 'avatars/owner-portrait.png']);
        $version = $workflow->versions()->firstOrFail();
        $originalSchema = $version->input_schema;
        config(['workflow_catalog.construction-houses' => ['name' => 'Alice — Updated name', 'description' => 'Updated industry description', 'character' => 'Alice — Guide']]);

        $this->artisan('ads:import-workflows')->assertSuccessful();

        $this->assertDatabaseCount('workflows', 15);
        $this->assertDatabaseCount('workflow_versions', 15);
        $this->assertSame($workflow->id, Workflow::where('slug', 'construction-houses')->firstOrFail()->id);
        $this->assertSame('avatars/owner-portrait.png', $workflow->fresh()->avatar_path);
        $this->assertSame($originalSchema, $version->fresh()->input_schema);
        $this->assertSame('Updated industry description', $workflow->fresh()->description);
        $this->actingAs($this->owner())->get('/studio')->assertOk()->assertSee('Alice — Updated name')->assertSee('Updated industry description')->assertSee('Alice — Guide');
    }

    public function test_studio_saves_brief_without_dispatch_and_requires_valid_workflow(): void
    {
        Queue::fake();
        $owner = $this->owner();
        $project = $this->project($owner);
        $data = ['title' => 'New ad', 'brief' => 'Description', 'audience' => 'Audience', 'language' => 'Spanish', 'models' => $this->models(), 'workflow_version_id' => $project->workflow_version_id];
        $this->get('/studio')->assertRedirect('/login');
        $this->actingAs($owner)->post('/studio', $data)->assertRedirect();
        $this->assertDatabaseHas('projects', ['title' => 'New ad', 'brief' => 'Description']);
        Queue::assertNothingPushed();
        $this->post('/studio', array_merge($data, ['workflow_version_id' => 99999]))->assertSessionHasErrors('workflow_version_id');
        $this->get(route('studio.show', $project))->assertOk()->assertSee('&lt;script&gt;bad()', false)->assertDontSee('<script>bad()', false);
    }

    public function test_initial_form_saves_a_draft_then_uploads_all_media_before_generation(): void
    {
        Storage::fake('local');
        Queue::fake();
        $owner = $this->owner();
        $fixture = $this->project($owner);
        $data = ['title' => 'Campaign with media', 'brief' => 'A browser game', 'audience' => 'US gamers', 'language' => 'English', 'models' => $this->models(), 'workflow_version_id' => $fixture->workflow_version_id];
        $this->actingAs($owner)->get(route('studio.index'))->assertOk()
            ->assertSee('brief-product-files')->assertSee('brief-footage-files')->assertSee('brief-reference-file')->assertSee('Save brief &amp; media', false);
        $response = $this->postJson(route('studio.store'), $data)->assertCreated()->assertJsonStructure(['project_url', 'upload_url']);
        $project = Project::where('title', 'Campaign with media')->sole();
        $this->assertSame($owner->id, $project->user_id);
        $this->assertSame(route('studio.show', $project), $response->json('project_url'));
        foreach ([['product', $this->png()], ['footage', UploadedFile::fake()->create('takeoff.mp4', 10, 'video/mp4')], ['footage', UploadedFile::fake()->create('landing.mov', 10, 'video/quicktime')], ['reference', UploadedFile::fake()->create('style.mp4', 10, 'video/mp4')]] as [$kind, $file]) {
            $upload = $this->postJson($response->json('upload_url'), ['kind' => $kind, 'files' => [$file]])->assertCreated();
            $asset = StudioAsset::findOrFail($upload->json('assets.0.id'));
            $this->assertSame($project->id, $asset->project_id);
            $this->assertSame($kind, $asset->kind);
            Storage::disk('local')->assertExists($asset->path);
        }
        $this->assertDatabaseCount('studio_assets', 4);
        $this->assertDatabaseCount('studio_runs', 0);
        Queue::assertNothingPushed();
        $this->postJson(route('studio.store'), array_merge($data, ['title' => '']))->assertUnprocessable()->assertJsonValidationErrors('title');
        $this->assertDatabaseCount('projects', 2);
    }

    public function test_private_assets_and_outputs_are_owner_only(): void
    {
        Storage::fake('local');
        $owner = $this->owner();
        $project = $this->project($owner);
        $this->ready($project);
        $asset = StudioAsset::first();
        Storage::disk('local')->put($asset->path, 'private-data');
        $run = StudioRun::create(['project_id' => $project->id, 'token' => (string) Str::uuid(), 'status' => 'complete', 'input' => [], 'result' => ['deliverable' => ['prompt' => 'Private prompt', 'storyboard' => []]]]);
        $this->actingAs($owner)->get(route('studio.asset', $asset))->assertOk();
        $this->get(route('studio.output', [$project, $run, 'txt']))->assertOk()->assertSee('Private prompt');
        $this->actingAs($this->owner())->get(route('studio.asset', $asset))->assertNotFound();
        $this->get(route('studio.show', $project))->assertNotFound();
        $this->get(route('studio.output', [$project, $run, 'json']))->assertNotFound();
        $this->post(route('studio.upload', $project), ['kind' => 'product', 'files' => [$this->png()]])->assertNotFound();
        $this->post(route('studio.copy', [$project, $run]), ['copy' => 'New copy'])->assertNotFound();
    }

    public function test_image_upload_and_admin_avatar_replacement_reject_executables(): void
    {
        Storage::fake('local');
        $owner = $this->owner();
        $project = $this->project($owner);
        $workflow = $project->workflowVersion->workflow;
        $this->actingAs($owner)->post(route('studio.upload', $project), ['kind' => 'product', 'files' => [$this->png()]])->assertSessionHasNoErrors();
        $asset = StudioAsset::firstOrFail();
        Storage::disk('local')->assertExists($asset->path);
        $this->assertSame('image/png', $asset->mime);
        $this->post(route('studio.upload', $project), ['kind' => 'product', 'files' => [UploadedFile::fake()->createWithContent('bad.png', '<?php system("id");')]])->assertSessionHasErrors('files.0');
        $this->assertDatabaseCount('studio_assets', 1);
        $this->post(route('studio.avatar', $workflow), ['avatar' => $this->png()])->assertSessionHasNoErrors();
        Storage::disk('local')->assertExists($workflow->fresh()->avatar_path);
        $this->actingAs(User::factory()->create(['is_admin' => false, 'must_change_password' => false]))->post(route('studio.avatar', $workflow), ['avatar' => $this->png()])->assertForbidden();
    }

    public function test_avatar_json_upload_returns_a_fresh_preview_without_redirecting(): void
    {
        Storage::fake('local');
        $owner = $this->owner();
        $workflow = $this->project($owner)->workflowVersion->workflow;
        $this->actingAs($owner);

        $first = $this->postJson(route('studio.avatar', $workflow), ['avatar' => $this->png()]);
        $first->assertOk()->assertJsonStructure(['avatar_url']);
        $previousPath = $workflow->fresh()->avatar_path;
        Storage::disk('local')->assertExists($previousPath);
        $this->get($first->json('avatar_url'))->assertOk()->assertHeader('Content-Type', 'image/png');

        $replacement = $this->postJson(route('studio.avatar', $workflow), ['avatar' => $this->png()]);
        $replacement->assertOk();
        $this->assertNotSame($first->json('avatar_url'), $replacement->json('avatar_url'));
        Storage::disk('local')->assertMissing($previousPath);
        Storage::disk('local')->assertExists($workflow->fresh()->avatar_path);
        $this->get($replacement->json('avatar_url'))->assertOk();
    }

    public function test_avatar_json_failures_preserve_the_existing_image(): void
    {
        Storage::fake('local');
        $owner = $this->owner();
        $workflow = $this->project($owner)->workflowVersion->workflow;
        $this->actingAs($owner)->postJson(route('studio.avatar', $workflow), ['avatar' => $this->png()])->assertOk();
        $previousPath = $workflow->fresh()->avatar_path;

        $this->postJson(route('studio.avatar', $workflow), ['avatar' => UploadedFile::fake()->createWithContent('bad.png', '<?php echo "bad";')])
            ->assertUnprocessable()->assertJsonValidationErrors('avatar');
        $this->assertSame($previousPath, $workflow->fresh()->avatar_path);
        $this->actingAs(User::factory()->create(['is_admin' => false, 'must_change_password' => false]))
            ->postJson(route('studio.avatar', $workflow), ['avatar' => $this->png()])->assertForbidden();
        $this->assertSame($previousPath, $workflow->fresh()->avatar_path);
        Storage::disk('local')->assertExists($previousPath);
    }

    public function test_run_requires_configuration_and_complete_pack_and_prevents_duplicates(): void
    {
        Queue::fake();
        $owner = $this->owner();
        $project = $this->project($owner);
        $this->actingAs($owner)->post(route('studio.run', $project))->assertSessionHasErrors('configuration');
        Queue::assertNothingPushed();
        config(['ads.generation_enabled' => true, 'ads.providers.anthropic.key' => 'secret', 'studio.elevenlabs_key' => 'tts', 'studio.voices.fixture' => 'voice']);
        $this->post(route('studio.run', $project))->assertSessionHasErrors('assets');
        $this->ready($project);
        $this->post(route('studio.run', $project))->assertSessionHasNoErrors();
        $run = StudioRun::firstOrFail();
        $this->assertSame('queued', $run->status);
        $this->assertCount(6, $run->input['assets']);
        $this->assertSame('Fixed character', $run->input['workflow']['character']);
        $this->post(route('studio.run', $project))->assertSessionHasErrors('run');
        $this->assertDatabaseCount('studio_runs', 1);
        Queue::assertPushed(RunStudioGraph::class, 1);
    }

    public function test_worker_rechecks_generation_switch_before_any_provider_work(): void
    {
        Queue::fake();
        $project = $this->project($this->owner());
        $this->ready($project);
        $run = app(StudioEngine::class)->start($project);
        config(['ads.generation_enabled' => false]);
        (new RunStudioGraph($run->id))->handle(app(StudioEngine::class));
        $this->assertSame('failed', $run->fresh()->status);
        $this->assertStringContainsString('disabled', $run->fresh()->error);
    }

    public function test_copy_revision_preserves_original_input_and_creates_new_copy_id(): void
    {
        Queue::fake();
        $owner = $this->owner();
        $project = $this->project($owner);
        $this->ready($project);
        $run = app(StudioEngine::class)->start($project);
        $run->update(['status' => 'complete', 'result' => ['style' => ['character' => 'Original immutable character'], 'concept' => 'Original concept', 'copy' => 'Old copy', 'copy_id' => 'old']]);
        $project->update(['brief' => 'Changed brief']);
        $this->actingAs($owner)->post(route('studio.copy', [$project, $run]), ['copy' => 'Edited spoken copy.'])->assertSessionHasNoErrors();
        $new = StudioRun::latest('id')->first();
        $this->assertSame('Edited spoken copy.', $new->input['copy']);
        $this->assertTrue($new->input['copy_revision']);
        $this->assertSame('A <script>bad()</script> product', $new->input['brief']);
        $this->assertSame('Original immutable character', $new->input['style']['character']);
        $this->assertNotSame('old', $new->input['copy_id']);
        $this->assertSame('Old copy', $run->fresh()->result['copy']);
        Queue::assertPushed(RunStudioGraph::class, 2);
    }

    public function test_model_changes_do_not_mutate_run_snapshots(): void
    {
        Queue::fake();
        $owner = $this->owner();
        $project = $this->project($owner);
        $this->ready($project);
        $run = app(StudioEngine::class)->start($project);
        $models = $this->models();
        $models['creative'] = ['provider' => 'grok', 'model' => 'new-model'];
        $this->actingAs($owner)->put(route('studio.configure', $project), ['models' => $models])->assertSessionHasNoErrors();
        $this->assertSame('grok', $project->fresh()->settings['models']['creative']['provider']);
        $this->assertSame('anthropic', $run->fresh()->input['models']['creative']['provider']);
    }

    public function test_run_snapshots_avatar_so_later_replacement_cannot_change_character_reference(): void
    {
        Queue::fake();
        Storage::fake('local');
        $owner = $this->owner();
        $project = $this->project($owner);
        $this->ready($project);
        $workflow = $project->workflowVersion->workflow;
        $this->actingAs($owner)->post(route('studio.avatar', $workflow), ['avatar' => $this->png()])->assertSessionHasNoErrors();
        $run = app(StudioEngine::class)->start($project);
        $character = StudioAsset::where('kind', 'character')->firstOrFail();
        $this->assertContains($character->id, array_column($run->input['assets'], 'id'));
        $this->post(route('studio.avatar', $workflow), ['avatar' => $this->png()])->assertSessionHasNoErrors();
        Storage::disk('local')->assertExists($character->path);
        Queue::assertPushed(RunStudioGraph::class, 1);
    }

    public function test_configured_poses_are_private_and_snapshotted_with_usage_for_copy_revisions(): void
    {
        Queue::fake();
        Storage::fake('local');
        $owner = $this->owner();
        $project = $this->project($owner);
        $this->ready($project);
        $poses = [
            'thinking' => ['name' => 'thinking.png', 'label' => 'Thinking', 'usage' => 'Question or hook', 'path' => 'poses/thinking.png'],
            'phone' => ['name' => 'phone.png', 'label' => 'Phone', 'usage' => 'Discovery', 'path' => 'poses/phone.png'],
        ];
        config(['workflow_characters.fixture' => $poses]);
        foreach ($poses as $pose) {
            $image = $this->png();
            Storage::disk('local')->put($pose['path'], file_get_contents($image->getRealPath()));
        }
        $url = route('studio.character-pose', [$project->workflowVersion->workflow, 'phone']);
        $this->get($url)->assertRedirect('/login');
        $this->actingAs($owner)->get($url)->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->get(route('studio.character-pose', [$project->workflowVersion->workflow, 'unknown']))->assertNotFound();
        $this->get('/studio')->assertOk()->assertSee('Character poses · 2')->assertSee('Thinking');

        $run = app(StudioEngine::class)->start($project);
        $characters = array_values(array_filter($run->input['assets'], fn ($asset) => $asset['kind'] === 'character'));
        $this->assertCount(2, $characters);
        $this->assertSame('thinking', $characters[0]['pose']);
        $this->assertSame('Discovery', $characters[1]['suggested_use']);
        $snapshot = StudioAsset::findOrFail($characters[1]['id']);
        $original = Storage::disk('local')->get($snapshot->path);
        Storage::disk('local')->put('poses/phone.png', 'replacement');
        $this->assertSame($original, Storage::disk('local')->get($snapshot->path));

        $run->update(['status' => 'complete', 'result' => ['style' => ['character' => 'Fixed'], 'concept' => 'Concept']]);
        config(['workflow_characters.fixture' => []]);
        $revision = app(StudioEngine::class)->start($project, $run, 'Revised copy');
        $this->assertSame($run->input['assets'], $revision->input['assets']);
        $this->assertSame(2, StudioAsset::where('kind', 'character')->count());
        Queue::assertPushed(RunStudioGraph::class, 2);
    }

    public function test_character_downloads_preserve_files_and_zip_only_selected_run_images(): void
    {
        Storage::fake('local');
        $owner = $this->owner();
        $project = $this->project($owner);
        $this->actingAs($owner)->post(route('studio.upload', $project), ['kind' => 'character', 'files' => [$this->png(), $this->png()]])->assertSessionHasNoErrors();
        $characters = StudioAsset::where('kind', 'character')->orderBy('id')->get();
        $characters[0]->update(['name' => '../pose.png']);
        $characters[1]->update(['name' => 'pose.png']);
        $run = StudioRun::create(['project_id' => $project->id, 'token' => (string) Str::uuid(), 'status' => 'complete', 'input' => ['assets' => $characters->map(fn ($asset) => ['id' => $asset->id, 'kind' => 'character'])->all()], 'result' => []]);
        $this->post(route('studio.upload', $project), ['kind' => 'character', 'files' => [$this->png()]])->assertSessionHasNoErrors();
        $this->get(route('studio.asset', ['asset' => $characters[0], 'download' => 1]))->assertOk()->assertDownload('pose.png')->assertHeader('Content-Type', 'image/png');
        $this->get(route('studio.asset', $characters[0]))->assertOk()->assertHeader('Content-Disposition', 'inline');
        $response = $this->get(route('studio.characters-download', [$project, $run]))->assertOk()->assertDownload('characters-run-'.$run->id.'.zip')->assertHeader('Content-Type', 'application/zip');
        $path = $response->baseResponse->getFile()->getPathname();
        $zip = new \ZipArchive;
        try {
            $this->assertTrue($zip->open($path));
            $this->assertSame(2, $zip->numFiles);
            foreach ($characters as $asset) {
                $this->assertSame(Storage::disk('local')->get($asset->path), $zip->getFromName($asset->id.'-pose.png'));
            }
            $zip->close();
        } finally {
            @unlink($path);
        }
        $this->get(route('studio.show', $project))->assertOk()->assertSee('Download all (ZIP)')->assertSee('Download image');
        $this->assertDatabaseCount('studio_assets', 3);
    }

    public function test_character_downloads_reject_unauthorized_wrong_run_and_missing_files(): void
    {
        Storage::fake('local');
        $owner = $this->owner();
        $project = $this->project($owner);
        $character = StudioAsset::create(['project_id' => $project->id, 'kind' => 'character', 'path' => 'pose.png', 'name' => 'pose.png', 'mime' => 'image/png', 'size' => 10]);
        Storage::disk('local')->put($character->path, 'PNG fixture');
        $run = StudioRun::create(['project_id' => $project->id, 'token' => (string) Str::uuid(), 'status' => 'complete', 'input' => ['assets' => [['id' => $character->id, 'kind' => 'character']]], 'result' => []]);
        $url = route('studio.characters-download', [$project, $run]);
        $this->get($url)->assertRedirect('/login');
        $this->actingAs($this->owner())->get($url)->assertNotFound();
        $this->get(route('studio.asset', ['asset' => $character, 'download' => 1]))->assertNotFound();
        $other = $project->replicate();
        $other->save();
        $this->actingAs($owner)->get(route('studio.characters-download', [$other, $run]))->assertNotFound();
        $character->update(['project_id' => $other->id]);
        $this->get($url)->assertNotFound();
        $character->update(['project_id' => $project->id]);
        Storage::disk('local')->delete($character->path);
        $this->get($url)->assertNotFound();
        $this->get(route('studio.asset', ['asset' => $character, 'download' => 1]))->assertNotFound();
        $run->update(['input' => ['assets' => []]]);
        $this->get($url)->assertNotFound();
    }

    public function test_character_png_uploads_append_to_project_selection_and_are_private(): void
    {
        Storage::fake('local');
        $owner = $this->owner();
        $project = $this->project($owner);
        $url = route('studio.upload', $project);
        $this->post($url, ['kind' => 'character', 'files' => [$this->png()]])->assertRedirect('/login');
        $this->actingAs($owner)->post($url, ['kind' => 'character', 'files' => [$this->png()]])->assertSessionHasNoErrors()->assertRedirect(route('studio.show', $project).'#project-character-images');
        $first = StudioAsset::sole();
        $this->post($url, ['kind' => 'character', 'files' => [$this->png(), $this->png()]])->assertSessionHasNoErrors();
        $ids = $project->fresh()->settings['character_asset_ids'];
        $this->assertCount(3, $ids);
        $this->assertSame($first->id, $ids[0]);
        Storage::disk('local')->assertExists($first->path);
        $this->get(route('studio.asset', $first))->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->get(route('studio.show', $project))->assertOk()->assertSee('3/7 uploaded')->assertSee('Upload character images');
        $this->actingAs($this->owner())->post($url, ['kind' => 'character', 'files' => [$this->png()]])->assertNotFound();
        $this->get(route('studio.asset', $first))->assertNotFound();
        $this->post(route('studio.characters-reset', $project))->assertNotFound();
        $this->assertDatabaseCount('studio_assets', 3);
    }

    public function test_character_upload_rejects_non_png_and_more_than_seven_poses_without_partial_changes(): void
    {
        Storage::fake('local');
        $owner = $this->owner();
        $project = $this->project($owner);
        $url = route('studio.upload', $project);
        $this->actingAs($owner)->post($url, ['kind' => 'character', 'files' => [UploadedFile::fake()->image('pose.jpg')]])->assertSessionHasErrors('files.0');
        $this->post($url, ['kind' => 'character', 'files' => array_map(fn () => $this->png(), range(1, 8))])->assertSessionHasErrors('files');
        $this->assertDatabaseCount('studio_assets', 0);
        $this->post($url, ['kind' => 'character', 'files' => array_map(fn () => $this->png(), range(1, 7))])->assertSessionHasNoErrors();
        $this->post($url, ['kind' => 'character', 'files' => [$this->png()]])->assertSessionHasErrors('files');
        $this->assertCount(7, $project->fresh()->settings['character_asset_ids']);
        $this->assertDatabaseCount('studio_assets', 7);
    }

    public function test_uploaded_characters_override_defaults_and_reset_preserves_completed_run_and_copy_edits(): void
    {
        Queue::fake();
        Storage::fake('local');
        $owner = $this->owner();
        $project = $this->project($owner);
        $this->ready($project);
        config(['workflow_characters.fixture' => ['default' => ['name' => 'default.png', 'label' => 'Default', 'usage' => 'Hook', 'path' => 'poses/default.png']]]);
        Storage::disk('local')->put('poses/default.png', 'default image');
        $this->actingAs($owner)->post(route('studio.upload', $project), ['kind' => 'character', 'files' => [$this->png(), $this->png()]])->assertSessionHasNoErrors();
        $run = app(StudioEngine::class)->start($project);
        $characterIds = collect($run->input['assets'])->where('kind', 'character')->pluck('id')->all();
        $this->assertSame($project->fresh()->settings['character_asset_ids'], $characterIds);
        $this->assertSame('uploaded', $run->input['character_reference']['source']);
        $this->assertStringContainsString('replace the default workflow character', $run->input['workflow']['character']);
        $this->assertSame('Fixed animation', $run->input['workflow']['animation']);
        $this->assertSame('voice', $run->input['voice_id']);
        $run->update(['status' => 'complete', 'result' => ['style' => ['character' => 'Uploaded'], 'concept' => 'Concept']]);
        $this->post(route('studio.characters-reset', $project))->assertSessionHasNoErrors();
        $this->assertSame([], $project->fresh()->settings['character_asset_ids']);
        Storage::disk('local')->assertExists(StudioAsset::findOrFail($characterIds[0])->path);
        $edited = app(StudioEngine::class)->start($project, $run, 'Edited copy');
        $this->assertSame($run->input['assets'], $edited->input['assets']);
        $this->assertSame('uploaded', $edited->input['character_reference']['source']);
        $edited->update(['status' => 'complete']);
        $fresh = app(StudioEngine::class)->start($project);
        $defaultIds = collect($fresh->input['assets'])->where('kind', 'character')->pluck('id')->all();
        $this->assertCount(1, $defaultIds);
        $this->assertSame('workflow', $fresh->input['character_reference']['source']);
        $this->get(route('studio.show', [$project, 'run' => $run->id]))->assertOk()->assertViewHas('characterAssets', fn ($assets) => $assets->pluck('id')->all() === $characterIds);
        $this->get(route('studio.show', $project))->assertOk()->assertViewHas('characterAssets', fn ($assets) => $assets->pluck('id')->all() === $defaultIds);
        Queue::assertPushed(RunStudioGraph::class, 3);
    }

    public function test_missing_or_foreign_selected_character_prevents_dispatch(): void
    {
        Queue::fake();
        Storage::fake('local');
        $owner = $this->owner();
        $project = $this->project($owner);
        $this->ready($project);
        $this->actingAs($owner)->post(route('studio.upload', $project), ['kind' => 'character', 'files' => [$this->png()]])->assertSessionHasNoErrors();
        $character = StudioAsset::where('kind', 'character')->sole();
        Storage::disk('local')->delete($character->path);
        $this->post(route('studio.run', $project))->assertSessionHasErrors('assets');
        $otherProject = $project->replicate();
        $otherProject->save();
        $character->update(['project_id' => $otherProject->id]);
        Storage::disk('local')->put($character->path, 'image');
        $this->post(route('studio.run', $project))->assertSessionHasErrors('assets');
        Queue::assertNothingPushed();
    }

    public function test_missing_configured_pose_prevents_dispatch_instead_of_silently_dropping_character(): void
    {
        Queue::fake();
        Storage::fake('local');
        $owner = $this->owner();
        $project = $this->project($owner);
        $this->ready($project);
        config(['workflow_characters.fixture' => ['phone' => ['path' => 'missing.png']]]);

        $this->actingAs($owner)->post(route('studio.run', $project))->assertSessionHasErrors('assets');
        $this->assertDatabaseCount('studio_runs', 0);
        $this->assertSame(0, StudioAsset::where('kind', 'character')->count());
        Queue::assertNothingPushed();
    }

    public function test_completed_output_desk_renders_prompt_and_unified_assets_without_scene_instructions(): void
    {
        $owner = $this->owner();
        $project = $this->project($owner);
        $this->ready($project);
        $run = StudioRun::create(['project_id' => $project->id, 'token' => (string) Str::uuid(), 'status' => 'complete', 'input' => [], 'result' => [
            'copy_id' => 'copy-fixture', 'copy' => 'Approved copy.', 'concept' => 'A product concept',
            'validation' => ['approved' => true, 'issues' => [], 'review_notes' => 'Check facts.'],
            'deliverable' => ['prompt' => '<script>bad()</script> Master prompt', 'audio_duration' => 45, 'storyboard' => [['shot' => 1, 'start' => 0, 'end' => 45, 'voiceover' => 'Approved copy.', 'visual' => 'Show product.', 'on_screen_text' => '', 'asset_ids' => [StudioAsset::first()->id]]]],
        ]]);
        $this->actingAs($owner)->get(route('studio.show', $project))->assertOk()->assertSee('Master prompt for Claude')->assertSee('Project asset library')->assertDontSee('Audio-aligned storyboard')->assertDontSee('Show product.')->assertSee('Approved copy.')->assertDontSee('<script>bad()</script>', false);
        $this->get('/usage')->assertOk()->assertSee('LangGraph production runs')->assertSee('Test ad');
    }

    public function test_existing_prompt_and_downloads_use_chat_attachments_without_internal_locations(): void
    {
        $owner = $this->owner();
        $project = $this->project($owner);
        $this->ready($project);
        $assets = [['id' => 7, 'kind' => 'footage', 'name' => 'takeoff.mov', 'url' => '/studio/assets/7', 'path' => '/var/www/private/takeoff.mov']];
        $prompt = "Use https://carrierstrike2.com as the CTA.\nAsset manifest:\n".json_encode($assets, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\nTimed storyboard:\n[]";
        $run = StudioRun::create(['project_id' => $project->id, 'token' => (string) Str::uuid(), 'status' => 'complete', 'input' => [], 'result' => ['deliverable' => ['prompt' => $prompt, 'assets' => $assets, 'style' => ['animation' => 'Orbital Particle Reveal'], 'storyboard' => [], 'audio_duration' => 45]]]);

        $this->actingAs($owner)->get(route('studio.show', $project))->assertOk()->assertSee('ATTACHMENTS IN THIS CHAT:')->assertSee('takeoff.mov')->assertDontSee('/studio/assets/7')->assertDontSee('/var/www/private');
        $this->get(route('studio.output', [$project, $run, 'txt']))->assertOk()->assertSee('https://carrierstrike2.com', false)->assertSee('takeoff.mov')->assertDontSee('/studio/assets/7')->assertDontSee('/var/www/private');
        $this->get(route('studio.output', [$project, $run, 'json']))->assertOk()->assertJsonPath('assets.0.name', 'takeoff.mov')->assertJsonMissingPath('assets.0.url')->assertJsonMissingPath('assets.0.path')->assertJsonPath('style.animation', 'Orbital Particle Reveal');
        $this->assertSame($prompt, $run->fresh()->result['deliverable']['prompt']);
    }

    public function test_replacing_product_preserves_old_run_and_uses_replacement_in_future_runs(): void
    {
        Storage::fake('local');
        Queue::fake();
        $owner = $this->owner();
        $project = $this->project($owner);
        $this->ready($project);
        $asset = StudioAsset::where('kind', 'product')->firstOrFail();
        Storage::disk('local')->put($asset->path, 'original');
        $oldRun = StudioRun::create(['project_id' => $project->id, 'token' => (string) Str::uuid(), 'status' => 'complete', 'input' => ['assets' => [['id' => $asset->id, 'kind' => 'product']]], 'result' => []]);
        $url = route('studio.asset-replace', [$project, $asset]);

        $this->actingAs($owner)->post($url, ['file' => $this->png()])->assertRedirect()->assertSessionHasNoErrors();
        $replacement = StudioAsset::where('name', 'portrait.png')->firstOrFail();
        $this->assertSame('original', Storage::disk('local')->get($asset->path));
        $this->assertSame($asset->id, $oldRun->fresh()->input['assets'][0]['id']);
        $newRun = app(StudioEngine::class)->start($project->fresh());
        $ids = array_column($newRun->input['assets'], 'id');
        $this->assertContains($replacement->id, $ids);
        $this->assertNotContains($asset->id, $ids);
        $this->post($url, ['file' => $this->png()])->assertUnprocessable();
    }

    public function test_replacing_one_character_preserves_the_other_poses_and_old_run(): void
    {
        Storage::fake('local');
        $owner = $this->owner();
        $project = $this->project($owner);
        $first = StudioAsset::create(['project_id' => $project->id, 'kind' => 'character', 'name' => 'first.png', 'path' => 'poses/first.png', 'mime' => 'image/png', 'size' => 10]);
        $second = StudioAsset::create(['project_id' => $project->id, 'kind' => 'character', 'name' => 'second.png', 'path' => 'poses/second.png', 'mime' => 'image/png', 'size' => 10]);
        $run = StudioRun::create(['project_id' => $project->id, 'token' => (string) Str::uuid(), 'status' => 'complete', 'input' => ['assets' => [['id' => $first->id, 'kind' => 'character'], ['id' => $second->id, 'kind' => 'character']]], 'result' => []]);

        $this->actingAs($owner)->post(route('studio.asset-replace', [$project, $first]), ['file' => $this->png()])->assertRedirect()->assertSessionHasNoErrors();
        $replacement = StudioAsset::where('name', 'portrait.png')->firstOrFail();
        $this->assertSame([$replacement->id, $second->id], $project->fresh()->settings['character_asset_ids']);
        $this->assertSame($first->id, $run->fresh()->input['assets'][0]['id']);
    }

    public function test_asset_replacement_rejects_other_owners_wrong_projects_and_invalid_files(): void
    {
        Storage::fake('local');
        $owner = $this->owner();
        $project = $this->project($owner);
        $this->ready($project);
        $asset = StudioAsset::where('kind', 'product')->firstOrFail();
        $url = route('studio.asset-replace', [$project, $asset]);

        $this->actingAs($this->owner())->post($url, ['file' => $this->png()])->assertNotFound();
        $this->actingAs($owner)->post($url, ['file' => UploadedFile::fake()->create('bad.txt', 1, 'text/plain')])->assertSessionHasErrors('file');
        $otherProject = $project->replicate();
        $otherProject->save();
        $this->post(route('studio.asset-replace', [$otherProject, $asset]), ['file' => $this->png()])->assertNotFound();
        $this->assertDatabaseCount('studio_assets', 6);
    }

    public function test_project_cost_includes_failed_and_completed_runs_but_excludes_other_projects(): void
    {
        Storage::fake('local');
        $owner = $this->owner();
        $project = $this->project($owner);
        $otherProject = $project->replicate();
        $otherProject->save();
        $runs = [];
        foreach ([[$project, 'failed', 1000], [$project, 'complete', 2000], [$otherProject, 'complete', 9000]] as [$target, $status, $tokens]) {
            $history = StudioRun::create(['project_id' => $target->id, 'token' => (string) Str::uuid(), 'status' => $status, 'input' => [], 'result' => []]);
            mkdir($history->directory(), 0770, true);
            file_put_contents($history->directory().'/usage.jsonl', json_encode(['role' => 'creative', 'provider' => 'anthropic', 'model' => 'claude-sonnet-5-5', 'usage' => ['input_tokens' => $tokens, 'output_tokens' => 100]])."\n".json_encode(['role' => 'audio', 'provider' => 'elevenlabs', 'characters' => 200])."\n");
            $runs[] = $history;
        }
        try {
            $this->actingAs($owner)->get(route('studio.show', $project))->assertOk()->assertViewHas('projectCost', fn (array $cost): bool => abs($cost['usd'] - 0.008) < 0.0000001 && $cost['characters'] === 400);
            $this->get(route('studio.show', [$project, 'run' => $runs[0]->id]))->assertOk()->assertViewHas('projectCost', fn (array $cost): bool => abs($cost['usd'] - 0.008) < 0.0000001);
            $this->getJson(route('studio.progress', [$project, $runs[1]]))->assertOk()->assertSee('0.0080')->assertSee('400 characters');
        } finally {
            foreach ($runs as $history) {
                unlink($history->directory().'/usage.jsonl');
                rmdir($history->directory());
            }
        }
    }

    public function test_live_progress_is_owner_only_and_identifies_the_active_stage(): void
    {
        Storage::fake('local');
        $owner = $this->owner();
        $project = $this->project($owner);
        $run = StudioRun::create(['project_id' => $project->id, 'token' => (string) Str::uuid(), 'status' => 'running', 'input' => [], 'result' => []]);
        mkdir($run->directory(), 0770, true);
        file_put_contents($run->directory().'/progress.json', json_encode(['node' => 'Creative', 'stages' => [['name' => 'Creative', 'status' => 'running', 'started_at' => 123, 'elapsed' => 0]]]));
        $url = route('studio.progress', [$project, $run]);
        try {
            $this->get($url)->assertRedirect(route('login'));
            $this->actingAs($owner)->getJson($url)->assertOk()->assertJsonPath('status', 'running')->assertSee('agent-card running')->assertSee('Expected text total');
            $this->actingAs($this->owner())->getJson($url)->assertNotFound();
        } finally {
            unlink($run->directory().'/progress.json');
            rmdir($run->directory());
        }
    }

    public function test_voiceover_download_prefers_mp4_preserves_legacy_mp3_and_is_private(): void
    {
        Storage::fake('local');
        $owner = $this->owner();
        $project = $this->project($owner);
        $run = StudioRun::create(['project_id' => $project->id, 'token' => (string) Str::uuid(), 'status' => 'complete', 'input' => [], 'result' => []]);
        mkdir($run->directory(), 0770, true);
        try {
            file_put_contents($run->directory().'/audio.mp3', 'legacy audio');
            $url = route('studio.output', [$project, $run, 'audio']);
            $this->actingAs($owner)->get($url)->assertOk()->assertHeader('Content-Type', 'audio/mpeg');
            file_put_contents($run->directory().'/audio.mp4', 'MP4 audio fixture');
            $this->get($url)->assertOk()->assertHeader('Content-Type', 'audio/mp4')->assertHeader('Content-Disposition', 'inline; filename="audio.mp4"');
            $this->actingAs(User::factory()->create())->get($url)->assertNotFound();
        } finally {
            @unlink($run->directory().'/audio.mp3');
            @unlink($run->directory().'/audio.mp4');
            rmdir($run->directory());
        }
    }

    public function test_uploaded_voiceover_replaces_elevenlabs_requirement_and_keeps_run_snapshot(): void
    {
        Storage::fake('local');
        Queue::fake();
        $owner = $this->owner();
        $project = $this->project($owner);
        $this->ready($project);
        config(['studio.elevenlabs_key' => null, 'studio.voices.fixture' => null, 'ads.providers.openai.key' => 'test']);
        $samples = str_repeat("\0", 75 * 8000 * 2);
        $wav = 'RIFF'.pack('V', 36 + strlen($samples)).'WAVEfmt '.pack('VvvVVvv', 16, 1, 1, 8000, 16000, 2, 16).'data'.pack('V', strlen($samples)).$samples;
        $audio = fn () => UploadedFile::fake()->createWithContent('voice.wav', $wav);
        $this->actingAs($owner)->get(route('studio.show', $project))->assertOk()->assertSee('fixed ElevenLabs voice ID');
        $this->post(route('studio.upload', $project), ['kind' => 'voiceover', 'files' => [$audio()]])->assertSessionHasNoErrors();
        $asset = StudioAsset::where('kind', 'voiceover')->sole();
        Storage::disk('local')->assertExists($asset->path);
        $this->get(route('studio.show', $project))->assertOk()->assertSee('Your recording')->assertDontSee('fixed ElevenLabs voice ID');
        $this->post(route('studio.run', $project))->assertSessionHasNoErrors();
        $run = StudioRun::sole();
        $this->assertSame('uploaded', $run->input['audio_source']);
        $this->assertSame($asset->id, $run->input['uploaded_audio']['asset_id']);
        $this->post(route('studio.upload', $project), ['kind' => 'voiceover', 'files' => [$audio()]])->assertSessionHasNoErrors();
        $this->assertNotSame($asset->id, $project->fresh()->settings['voiceover_asset_id']);
        $this->assertSame($asset->id, $run->fresh()->input['uploaded_audio']['asset_id']);
        $this->put(route('studio.audio-source', $project), ['audio_source' => 'elevenlabs'])->assertSessionHasNoErrors();
        $this->get(route('studio.show', $project))->assertOk()->assertSee('fixed ElevenLabs voice ID');
        Queue::assertPushed(RunStudioGraph::class, 1);
    }

    public function test_uploaded_voiceover_requires_valid_duration_ownership_and_selected_file(): void
    {
        Storage::fake('local');
        Queue::fake();
        $owner = $this->owner();
        $project = $this->project($owner);
        $this->ready($project);
        config(['ads.providers.openai.key' => 'test']);
        $url = route('studio.upload', $project);
        $this->actingAs($owner)->post($url, ['kind' => 'voiceover', 'files' => [UploadedFile::fake()->createWithContent('bad.mp3', '<?php echo "bad";')]])->assertSessionHasErrors();
        $samples = str_repeat("\0", 90360 * 8 * 2);
        $wav = 'RIFF'.pack('V', 36 + strlen($samples)).'WAVEfmt '.pack('VvvVVvv', 16, 1, 1, 8000, 16000, 2, 16).'data'.pack('V', strlen($samples)).$samples;
        $this->post($url, ['kind' => 'voiceover', 'files' => [UploadedFile::fake()->createWithContent('long.wav', $wav)]])->assertSessionHasErrors(['voiceover' => 'This recording is 90.36 seconds; the maximum is 90 seconds. Upload a shorter recording.']);
        $this->put(route('studio.audio-source', $project), ['audio_source' => 'uploaded'])->assertSessionHasNoErrors();
        $this->post(route('studio.run', $project))->assertSessionHasErrors('audio');
        $this->assertSame(0, StudioAsset::where('kind', 'voiceover')->count());
        $this->actingAs($this->owner())->put(route('studio.audio-source', $project), ['audio_source' => 'uploaded'])->assertNotFound();
        $this->post($url, ['kind' => 'voiceover', 'files' => [UploadedFile::fake()->create('test.mp3', 10, 'audio/mpeg')]])->assertNotFound();
        Queue::assertNothingPushed();
    }

    public function test_library_upload_card_accepts_images_and_videos_and_remains_after_the_last_asset(): void
    {
        Storage::fake('local');
        Queue::fake();
        $owner = $this->owner();
        $project = $this->project($owner);
        $run = StudioRun::create(['project_id' => $project->id, 'token' => (string) Str::uuid(), 'status' => 'complete', 'input' => [], 'result' => ['deliverable' => ['prompt' => 'Saved master prompt', 'audio_duration' => 45]]]);
        $this->actingAs($owner)->get(route('studio.show', $project))->assertOk()->assertSee('Add video or image');
        foreach ([[$this->png(), 'product'], [UploadedFile::fake()->create('new-clip.mp4', 100, 'video/mp4'), 'footage']] as [$file, $kind]) {
            $response = $this->postJson(route('studio.upload', $project), ['kind' => 'media', 'files' => [$file]])->assertCreated();
            $asset = StudioAsset::findOrFail($response->json('assets.0.id'));
            $this->assertSame($kind, $asset->kind);
            Storage::disk('local')->assertExists($asset->path);
            $this->get(route('studio.show', $project))->assertOk()->assertSeeInOrder([$asset->name, 'Add video or image']);
        }
        $this->assertSame([], $run->fresh()->input);
        $this->assertSame('Saved master prompt', $run->fresh()->result['deliverable']['prompt']);
        Queue::assertNothingPushed();
    }

    public function test_library_upload_rejects_invalid_files_limits_and_other_owners(): void
    {
        Storage::fake('local');
        $owner = $this->owner();
        $project = $this->project($owner);
        $url = route('studio.upload', $project);
        $this->post($url, ['kind' => 'media', 'files' => [$this->png()]])->assertRedirect(route('login'));
        $this->actingAs($owner);
        foreach ([UploadedFile::fake()->createWithContent('bad.png', '<?php echo "bad";'), UploadedFile::fake()->create('large.mp4', 102401, 'video/mp4'), $this->png()->size(10241)] as $file) {
            $this->postJson($url, ['kind' => 'media', 'files' => [$file]])->assertUnprocessable()->assertJsonValidationErrors('files.0');
        }
        $this->postJson($url, ['kind' => 'media', 'files' => [$this->png(), $this->png()]])->assertUnprocessable()->assertJsonValidationErrors('files');
        $this->assertDatabaseCount('studio_assets', 0);
        $this->ready($project);
        $this->postJson($url, ['kind' => 'media', 'files' => [$this->png()]])->assertUnprocessable()->assertJsonValidationErrors('files');
        $this->actingAs($this->owner())->postJson($url, ['kind' => 'media', 'files' => [$this->png()]])->assertNotFound();
        $this->assertDatabaseCount('studio_assets', 6);
    }

    public function test_footage_upload_is_private_validated_and_included_in_run_snapshots(): void
    {
        Storage::fake('local');
        Queue::fake();
        $owner = $this->owner();
        $project = $this->project($owner);
        $this->ready($project);
        $this->actingAs($owner)->post(route('studio.upload', $project), [
            'kind' => 'footage', 'files' => [UploadedFile::fake()->create('carrier-takeoff.mp4', 100, 'video/mp4')],
        ])->assertSessionHasNoErrors();
        $clip = StudioAsset::where('kind', 'footage')->sole();
        Storage::disk('local')->assertExists($clip->path);
        $this->get(route('studio.asset', $clip))->assertOk()->assertHeader('Content-Type', 'video/mp4');
        $this->get(route('studio.show', $project))->assertOk()->assertSee('Product / gameplay footage')->assertSee('carrier-takeoff.mp4');
        $run = app(StudioEngine::class)->start($project);
        $this->assertContains($clip->id, array_column($run->input['assets'], 'id'));
        $this->assertSame('footage', collect($run->input['assets'])->firstWhere('id', $clip->id)['kind']);
        $this->post(route('studio.upload', $project), ['kind' => 'footage', 'files' => [UploadedFile::fake()->create('landing.mov', 100, 'video/quicktime')]])->assertSessionHasNoErrors();
        $this->assertCount(1, array_filter($run->fresh()->input['assets'], fn ($asset) => $asset['kind'] === 'footage'));
        $this->post(route('studio.upload', $project), ['kind' => 'footage', 'files' => [UploadedFile::fake()->createWithContent('bad.mp4', '<?php echo "bad";')]])->assertSessionHasErrors('files.0');
        $this->post(route('studio.upload', $project), ['kind' => 'footage', 'files' => [UploadedFile::fake()->create('large.mp4', 102401, 'video/mp4')]])->assertSessionHasErrors('files.0');
        $this->post(route('studio.upload', $project), ['kind' => 'footage', 'files' => [UploadedFile::fake()->create('one.mp4', 1, 'video/mp4'), UploadedFile::fake()->create('two.mp4', 1, 'video/mp4')]])->assertSessionHasErrors('files');
        $this->assertSame(2, StudioAsset::where('kind', 'footage')->count());
        $this->actingAs($this->owner())->get(route('studio.asset', $clip))->assertNotFound();
        $this->post(route('studio.upload', $project), ['kind' => 'footage', 'files' => [UploadedFile::fake()->create('other.mp4', 1, 'video/mp4')]])->assertNotFound();
        Queue::assertPushed(RunStudioGraph::class, 1);
    }

    public function test_queued_footage_uploads_return_private_previews_and_preserve_saved_clips_on_failure(): void
    {
        Storage::fake('local');
        $owner = $this->owner();
        $project = $this->project($owner);
        $this->actingAs($owner);
        foreach (['takeoff.mp4', 'landing.mov'] as $name) {
            $response = $this->postJson(route('studio.upload', $project), [
                'kind' => 'footage', 'files' => [UploadedFile::fake()->create($name, 100, $name === 'takeoff.mp4' ? 'video/mp4' : 'video/quicktime')],
            ])->assertCreated()->assertJsonPath('assets.0.name', $name)->assertJsonMissingPath('assets.0.path');
            $asset = StudioAsset::findOrFail($response->json('assets.0.id'));
            Storage::disk('local')->assertExists($asset->path);
            $this->assertSame($project->id, $asset->project_id);
            $this->get($response->json('assets.0.url'))->assertOk();
        }
        $this->postJson(route('studio.upload', $project), [
            'kind' => 'footage', 'files' => [UploadedFile::fake()->createWithContent('bad.mp4', '<?php echo "bad";')],
        ])->assertUnprocessable()->assertJsonValidationErrors('files.0');
        $this->assertSame(2, StudioAsset::where('project_id', $project->id)->count());
        $this->actingAs($this->owner())->postJson(route('studio.upload', $project), [
            'kind' => 'footage', 'files' => [UploadedFile::fake()->create('other.mp4', 1, 'video/mp4')],
        ])->assertNotFound();
    }

    public function test_saved_workflow_style_allows_a_run_without_an_uploaded_reference(): void
    {
        Queue::fake();
        $project = $this->project($this->owner());
        $this->ready($project);
        StudioAsset::where('project_id', $project->id)->where('kind', 'reference')->update(['kind' => 'footage']);
        StudioAsset::where('project_id', $project->id)->where('kind', 'product')->where('id', '!=', StudioAsset::where('kind', 'product')->first()->id)->delete();
        $response = $this->actingAs($project->user)->get(route('studio.show', $project))->assertOk()->assertSee('Workflow default');
        $document = new \DOMDocument;
        @$document->loadHTML($response->getContent());
        $xpath = new \DOMXPath($document);
        $button = $xpath->query('//form[@action="'.route('studio.run', $project).'"]/button')->item(0);
        $this->assertNotNull($button);
        $this->assertFalse($button->hasAttribute('disabled'));
        $this->actingAs($project->user)->post(route('studio.run', $project))->assertSessionHasNoErrors();
        $run = StudioRun::sole();
        $this->assertSame(['source' => 'workflow', 'workflow_version_id' => $project->workflow_version_id], $run->input['animation_reference']);
        $this->assertSame('Fixed animation', $run->input['workflow']['animation']);
        Queue::assertPushed(RunStudioGraph::class, 1);
    }

    public function test_missing_default_style_and_reference_prevents_dispatch(): void
    {
        Queue::fake();
        $project = $this->project($this->owner());
        $this->ready($project);
        StudioAsset::where('kind', 'reference')->delete();
        $schema = $project->workflowVersion->input_schema;
        $schema['studio']['animation'] = '';
        $version = $project->workflowVersion->replicate();
        $version->version = 2;
        $version->input_schema = $schema;
        $version->save();
        $project->update(['workflow_version_id' => $version->id]);

        $this->actingAs($project->user)->post(route('studio.run', $project))->assertSessionHasErrors('assets');

        $this->assertDatabaseCount('studio_runs', 0);
        Queue::assertNothingPushed();
    }

    public function test_latest_reference_is_selected_without_changing_previous_run_or_copy_revision(): void
    {
        Queue::fake();
        $project = $this->project($this->owner());
        $this->ready($project);
        $first = app(StudioEngine::class)->start($project);
        $first->update(['status' => 'complete', 'result' => ['style' => ['animation' => 'Analyzed original'], 'concept' => 'Original']]);
        $latest = StudioAsset::create(['project_id' => $project->id, 'kind' => 'reference', 'path' => 'fixture/new', 'name' => 'new.mov', 'mime' => 'video/quicktime', 'size' => 10]);

        $second = app(StudioEngine::class)->start($project);

        $this->assertSame($latest->id, $second->input['animation_reference']['asset_id']);
        $references = array_values(array_filter($second->input['assets'], fn ($asset) => $asset['kind'] === 'reference'));
        $this->assertSame([$latest->id], array_column($references, 'id'));
        $this->assertNotSame($latest->id, $first->fresh()->input['animation_reference']['asset_id']);
        $second->update(['status' => 'failed']);
        $revision = app(StudioEngine::class)->start($project, $first, 'Revised copy');
        $this->assertSame($first->input['animation_reference'], $revision->input['animation_reference']);
        $this->assertSame('Analyzed original', $revision->input['style']['animation']);
        Queue::assertPushed(RunStudioGraph::class, 3);
    }

    public function test_worker_rejects_reference_from_another_project_before_starting_engine(): void
    {
        Queue::fake();
        Storage::fake('local');
        $project = $this->project($this->owner());
        $this->ready($project);
        $run = app(StudioEngine::class)->start($project);
        $asset = StudioAsset::findOrFail($run->input['animation_reference']['asset_id']);
        $other = $project->replicate();
        $other->user_id = $this->owner()->id;
        $other->save();
        $asset->update(['project_id' => $other->id]);
        Storage::disk('local')->put($asset->path, 'private video');

        (new RunStudioGraph($run->id))->handle(app(StudioEngine::class));

        $this->assertSame('failed', $run->fresh()->status);
        $this->assertStringContainsString('reference is unavailable', $run->fresh()->error);
        $this->assertFileDoesNotExist($run->directory().'/reference-video');
        @rmdir($run->directory());
    }

    public function test_product_image_limit_applies_across_uploads_without_partial_saves(): void
    {
        Storage::fake('local');
        $project = $this->project($this->owner());
        $this->actingAs($project->user);
        $this->postJson(route('studio.upload', $project), ['kind' => 'product', 'files' => [$this->png()]])->assertCreated();
        $this->postJson(route('studio.upload', $project), ['kind' => 'product', 'files' => [$this->png(), $this->png(), $this->png(), $this->png()]])->assertCreated();
        $this->assertSame(5, StudioAsset::where('project_id', $project->id)->where('kind', 'product')->count());
        $this->postJson(route('studio.upload', $project), ['kind' => 'product', 'files' => [$this->png()]])->assertUnprocessable()->assertJsonValidationErrors('files');
        $this->assertSame(5, StudioAsset::where('project_id', $project->id)->count());
        $this->assertCount(5, Storage::disk('local')->allFiles('studio-assets/'.$project->id));
    }

    public function test_zero_or_more_than_five_images_prevents_a_run(): void
    {
        Queue::fake();
        $project = $this->project($this->owner());
        $this->ready($project);
        StudioAsset::create(['project_id' => $project->id, 'kind' => 'product', 'path' => 'fixture/extra', 'name' => 'extra.png', 'mime' => 'image/png', 'size' => 10]);
        $this->actingAs($project->user)->post(route('studio.run', $project))->assertSessionHasErrors('assets');
        $this->assertDatabaseCount('studio_runs', 0);

        StudioAsset::where('project_id', $project->id)->where('kind', 'product')->delete();
        $this->post(route('studio.run', $project))->assertSessionHasErrors('assets');
        $this->assertDatabaseCount('studio_runs', 0);
        Queue::assertNothingPushed();
    }
}
