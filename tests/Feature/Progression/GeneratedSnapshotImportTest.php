<?php

namespace Tests\Feature\Progression;

use App\Models\ModelSnapshot;
use App\Models\ProgressionDraft;
use App\Models\ProgressionGraph;
use App\Models\User;

/**
 * The fixture is a real `make progression-generate` output (Arffornia/docs scripts/progression_gen.py,
 * dump of 22 Nov 2026): 11 stages, 64 graphs with mod tags, 356 milestones. Regenerate it with
 * `python3 -c "import json,gzip,sys; gzip.open(sys.argv[2],'wt').write(json.dumps(json.load(open(sys.argv[1])),separators=(',',':'),ensure_ascii=False))" /tmp/arffornia-proposal.json tests/fixtures/progression/generated-snapshot.json.gz`.
 */
class GeneratedSnapshotImportTest extends ProgressionTestCase
{
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->admin();
    }

    private static function generated(): array
    {
        $raw = gzdecode((string) file_get_contents(base_path('tests/fixtures/progression/generated-snapshot.json.gz')));

        return json_decode((string) $raw, true, 512, JSON_THROW_ON_ERROR);
    }

    private function importGenerated(): array
    {
        $draft = $this->actingAs($this->admin, 'sanctum')->postJson('/api/progression/drafts')->assertSuccessful()->json();

        return $this->actingAs($this->admin, 'sanctum')->putJson("/api/progression/drafts/{$draft['id']}/document", [
            'revision' => $draft['revision'], 'document' => self::generated(),
        ])->assertOk()->json();
    }

    public function test_a_generated_snapshot_imports_as_a_draft_with_no_errors(): void
    {
        $draft = $this->importGenerated();

        $findings = $this->actingAs($this->admin, 'sanctum')->postJson("/api/progression/drafts/{$draft['id']}/validate")
            ->assertOk()->assertJsonPath('valid', true)->json('findings');
        $this->assertSame([], array_values(array_filter($findings, fn (array $f) => $f['severity'] === 'error')));
    }

    public function test_the_import_keeps_graph_tags_and_writes_no_live_table(): void
    {
        $draft = $this->importGenerated();

        $document = ProgressionDraft::findOrFail($draft['id'])->document;
        $this->assertSame(['automation', 'storage', 'tech'], collect($document['graphs'])->firstWhere('key', 'advanced_ae')['tags']);
        $this->assertSame(0, ProgressionGraph::count());
        $this->assertSame(0, ModelSnapshot::count());
    }

    public function test_publishing_the_generated_draft_serves_the_tags_in_the_model(): void
    {
        $draft = $this->importGenerated();

        $this->actingAs($this->admin, 'sanctum')->postJson("/api/progression/drafts/{$draft['id']}/publish", ['confirm_warnings' => true])->assertCreated();

        $graphs = collect($this->getJson('/api/progression/model')->assertOk()->json('graphs'));
        $this->assertSame(['farming', 'magic'], $graphs->firstWhere('key', 'mysticalagriculture')['tags']);
    }

    public function test_the_import_command_loads_the_file_into_the_draft_and_reports_zero_errors(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'proposal');
        file_put_contents($file, json_encode(self::generated()));

        $this->artisan('progression:import-draft', ['file' => $file])
            ->expectsOutputToContain('Errors: 0.')
            ->expectsOutputToContain('Not published.')
            ->assertSuccessful();

        $this->assertSame(64, count(ProgressionDraft::where('status', ProgressionDraft::STATUS_OPEN)->firstOrFail()->document['graphs']));
        unlink($file);
    }

    public function test_the_import_command_refuses_a_document_the_schema_rejects(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'proposal');
        $document = self::generated();
        $document['graphs'][0]['tags'] = ['Not A Tag'];
        file_put_contents($file, json_encode($document));

        $this->artisan('progression:import-draft', ['file' => $file])->expectsOutputToContain('import_invalid')->assertFailed();
        unlink($file);
    }

    public function test_an_admin_can_change_or_clear_the_tags_of_a_graph(): void
    {
        $draft = $this->importGenerated();
        $act = fn (array $draft, array $tags) => $this->actingAs($this->admin, 'sanctum')->postJson("/api/progression/drafts/{$draft['id']}/actions", [
            'revision' => $draft['revision'], 'action' => 'graph.update', 'payload' => ['key' => 'create', 'tags' => $tags],
        ]);

        $draft = $act($draft, ['tech', 'power'])->assertOk()->json();
        $act($draft, ['Tech'])->assertUnprocessable();
        $act($draft, [])->assertOk();

        $this->assertArrayNotHasKey('tags', collect(ProgressionDraft::findOrFail($draft['id'])->document['graphs'])->firstWhere('key', 'create'));
    }
}
