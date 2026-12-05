<?php

namespace Tests\Feature\Progression;

use App\Models\ModelSnapshot;
use App\Models\ProgressionDraft;
use App\Models\ProgressionDraftEntry;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** `progression:publish-draft` publishes the editor draft through the editor's own publish path. */
class PublishProgressionDraftCommandTest extends ProgressionTestCase
{
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->admin();
    }

    private function openDraft(): array
    {
        return $this->actingAs($this->admin, 'sanctum')->postJson('/api/progression/drafts')->assertSuccessful()->json();
    }

    private function act(array $draft, string $action, array $payload): array
    {
        return $this->actingAs($this->admin, 'sanctum')->postJson("/api/progression/drafts/{$draft['id']}/actions", [
            'revision' => $draft['revision'], 'action' => $action, 'payload' => $payload,
        ])->assertOk()->json();
    }

    /** A draft with neither errors nor warnings that adds one milestone to the published model. */
    private function cleanDraft(): array
    {
        $this->milestone(['name' => 'First'])->requirements()->create(['item_id' => 'minecraft:stone', 'display_name' => 'Stone', 'amount' => 1]);
        $this->publish()->assertCreated();

        return $this->openDraft();
    }

    private function addSecond(array $draft): array
    {
        $draft = $this->act($draft, 'milestone.create', ['title' => ['en' => 'Second'], 'graph' => 'arffornia', 'stage' => 1]);

        return $this->act($draft, 'requirement.upsert', ['key' => 'arffornia/second', 'item' => 'minecraft:dirt', 'count' => 1]);
    }

    private function generatedDraft(): array
    {
        $raw = gzdecode((string) file_get_contents(base_path('tests/fixtures/progression/generated-snapshot.json.gz')));
        $draft = $this->openDraft();

        return $this->actingAs($this->admin, 'sanctum')->putJson("/api/progression/drafts/{$draft['id']}/document", [
            'revision' => $draft['revision'], 'document' => json_decode((string) $raw, true, 512, JSON_THROW_ON_ERROR),
        ])->assertOk()->json();
    }

    /**
     * Row ids and foreign keys are dropped: Postgres sequences do not roll back, so a second publish gets
     * new ids. The snapshot document, compared in full, keeps the structure by key.
     *
     * @return array<string, list<array<string, mixed>>>
     */
    private function publishedState(): array
    {
        $tables = ['stages', 'progression_graphs', 'milestones', 'milestone_requirements', 'milestone_unlocks', 'recipes', 'milestone_closure', 'model_snapshots'];
        $volatile = ['created_at', 'updated_at', 'published_at'];

        return collect($tables)->mapWithKeys(fn (string $table) => [$table => DB::table($table)->orderBy('id')->get()
            ->map(fn ($row) => array_filter(
                array_diff_key((array) $row, array_flip($volatile)),
                fn (string $column) => $column !== 'id' && ! str_ends_with($column, '_id'),
                ARRAY_FILTER_USE_KEY,
            ))->all()])->all();
    }

    public function test_publish_succeeds_and_freezes_a_version(): void
    {
        $draft = $this->addSecond($this->cleanDraft());

        $this->artisan('progression:publish-draft', ['--note' => 'agent publish'])
            ->expectsOutputToContain('added milestone arffornia/second')
            ->expectsOutputToContain('Published draft')
            ->assertSuccessful();

        $snapshot = ModelSnapshot::orderByDesc('version')->firstOrFail();
        $this->assertSame(2, $snapshot->version);
        $this->assertSame('agent publish', $snapshot->notes);
        $this->assertSame(ProgressionDraft::STATUS_PUBLISHED, ProgressionDraft::findOrFail($draft['id'])->status);
        $entry = ProgressionDraftEntry::where('draft_id', $draft['id'])->where('type', 'publish')->firstOrFail();
        $this->assertSame(['user_id' => null, 'subject' => 'version 2 via cli'], ['user_id' => $entry->user_id, 'subject' => $entry->subject]);
    }

    public function test_the_history_entry_names_the_given_user(): void
    {
        $draft = $this->cleanDraft();

        $this->artisan('progression:publish-draft', ['--note' => 'n', '--user' => $this->admin->name])->assertSuccessful();

        $this->assertSame($this->admin->id, ProgressionDraftEntry::where('draft_id', $draft['id'])->where('type', 'publish')->firstOrFail()->user_id);
    }

    public function test_the_command_refuses_a_user_who_is_not_an_admin(): void
    {
        $this->cleanDraft();
        $player = User::factory()->create(['role' => 'user']);

        $this->artisan('progression:publish-draft', ['--note' => 'n', '--user' => (string) $player->id])->expectsOutputToContain('No admin')->assertFailed();
        $this->assertSame(1, ModelSnapshot::count());
    }

    public function test_publish_is_refused_when_the_checks_report_errors(): void
    {
        $this->stage(2);
        $draft = $this->cleanDraft();
        $draft = $this->act($draft, 'milestone.create', ['title' => ['en' => 'Later'], 'graph' => 'arffornia', 'stage' => 2]);
        $this->act($draft, 'link.create', ['from' => 'arffornia/later', 'to' => 'arffornia/first']);

        $this->artisan('progression:publish-draft', ['--note' => 'n', '--force-warnings' => true])
            ->expectsOutputToContain('requires_later_stage')
            ->expectsOutputToContain('Refused: the checks report errors.')
            ->assertFailed();

        $this->assertSame(1, ModelSnapshot::count());
    }

    public function test_publish_is_refused_on_warnings_without_force_warnings(): void
    {
        $draft = $this->cleanDraft();
        $this->act($draft, 'milestone.create', ['title' => ['en' => 'Second'], 'graph' => 'arffornia', 'stage' => 1]);

        $this->artisan('progression:publish-draft', ['--note' => 'n'])
            ->expectsOutputToContain('warning no_validation arffornia/second')
            ->expectsOutputToContain('--force-warnings')
            ->assertFailed();
        $this->assertSame(1, ModelSnapshot::count());

        $this->artisan('progression:publish-draft', ['--note' => 'n', '--force-warnings' => true])->assertSuccessful();
        $this->assertSame(2, ModelSnapshot::count());
    }

    public function test_dry_run_prints_the_changes_and_changes_nothing(): void
    {
        $draft = $this->addSecond($this->cleanDraft());
        $before = $this->publishedState();

        $this->artisan('progression:publish-draft', ['--note' => 'n', '--dry-run' => true])
            ->expectsOutputToContain('added milestone arffornia/second')
            ->expectsOutputToContain('not published')
            ->assertSuccessful();

        $this->assertSame($before, $this->publishedState());
        $this->assertTrue(ProgressionDraft::findOrFail($draft['id'])->isOpen());
    }

    public function test_the_command_refuses_production_without_allow_production(): void
    {
        $this->cleanDraft();
        $this->app['env'] = 'production';

        $this->artisan('progression:publish-draft', ['--note' => 'n'])->expectsOutputToContain('--allow-production')->assertFailed();
        $this->assertSame(1, ModelSnapshot::count());

        $this->artisan('progression:publish-draft', ['--note' => 'n', '--allow-production' => true])->assertSuccessful();
        $this->assertSame(2, ModelSnapshot::count());
    }

    public function test_the_note_is_required(): void
    {
        $this->cleanDraft();

        $this->artisan('progression:publish-draft')->expectsOutputToContain('--note is required')->assertFailed();
    }

    public function test_the_command_publishes_the_same_tables_as_the_editor(): void
    {
        $this->generatedDraft();

        DB::beginTransaction();
        $draftId = ProgressionDraft::where('status', ProgressionDraft::STATUS_OPEN)->value('id');
        $this->actingAs($this->admin, 'sanctum')->postJson("/api/progression/drafts/{$draftId}/publish", ['notes' => 'same', 'confirm_warnings' => true])->assertCreated();
        $viaEditor = $this->publishedState();
        DB::rollBack();

        $this->artisan('progression:publish-draft', ['--note' => 'same', '--user' => (string) $this->admin->id, '--force-warnings' => true])->assertSuccessful();

        $this->assertNotSame([], $viaEditor['milestones']);
        $this->assertSame($viaEditor, $this->publishedState());
    }
}
