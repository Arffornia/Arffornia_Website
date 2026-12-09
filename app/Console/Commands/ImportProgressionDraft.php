<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Progression\Editor\DraftActionRefused;
use App\Progression\Editor\DraftPublisher;
use App\Progression\Editor\DraftService;
use App\Progression\Finding;
use App\Progression\StagedRecipes;
use Illuminate\Console\Command;

/**
 * Spec 019: loads a snapshot document (the generator's /tmp/arffornia-proposal.json, or an editor export)
 * into the editor's open draft, as the editor's Import button does. Only progression_drafts is written:
 * the live tables and the published model change when an admin publishes from /admin/progression.
 */
class ImportProgressionDraft extends Command
{
    protected $signature = 'progression:import-draft
        {file : Snapshot JSON file}
        {--user= : Id or player name of the admin the draft history names}';

    protected $description = 'Imports a progression snapshot JSON into the editor draft (no publish) and prints its checks.';

    public function handle(DraftService $drafts, DraftPublisher $publisher): int
    {
        $path = (string) $this->argument('file');
        if (! is_file($path) || ! is_readable($path)) {
            $this->error("Cannot read {$path}.");

            return self::FAILURE;
        }
        try {
            $document = StagedRecipes::decode((string) file_get_contents($path));
        } catch (\JsonException $e) {
            $this->error("{$path} is not JSON: {$e->getMessage()}");

            return self::FAILURE;
        }
        if (! is_array($document)) {
            $this->error("{$path} is not a JSON object.");

            return self::FAILURE;
        }

        $userId = null;
        if ($this->option('user') !== null) {
            $reference = (string) $this->option('user');
            $user = ctype_digit($reference) ? User::find((int) $reference) : User::where('name', $reference)->first();
            if ($user === null || ! $user->hasRole('admin')) {
                $this->error("No admin {$reference}.");

                return self::FAILURE;
            }
            $userId = $user->id;
        }

        try {
            [$draft, $created] = $drafts->openOrCreate($userId, null);
            [$draft, $changes] = $drafts->import($draft, $draft->revision, $userId, $document);
        } catch (DraftActionRefused $e) {
            $this->error("Import refused ({$e->reason}): ".($e->params['detail'] ?? json_encode($e->params)));

            return self::FAILURE;
        }

        $findings = $publisher->findings($draft);
        $this->report($findings);
        $this->info(sprintf(
            'Draft %d %s, revision %d, %d changes: %d graphs, %d milestones. Not published.',
            $draft->id,
            $created ? 'created' : 'replaced',
            $draft->revision,
            count($changes),
            count($draft->document['graphs']),
            count($draft->document['milestones']),
        ));

        return self::SUCCESS;
    }

    /** @param list<Finding> $findings */
    private function report(array $findings): void
    {
        $bySeverity = ['error' => 0, 'warning' => 0, 'info' => 0];
        $byCode = [];
        foreach ($findings as $finding) {
            $bySeverity[$finding->severity]++;
            $byCode["{$finding->severity} {$finding->code}"] = ($byCode["{$finding->severity} {$finding->code}"] ?? 0) + 1;
        }
        ksort($byCode);
        $this->table(['Finding', 'Count'], array_map(fn ($k, $v) => [$k, $v], array_keys($byCode), $byCode));
        $this->line("Errors: {$bySeverity['error']}. Warnings: {$bySeverity['warning']}. Notes: {$bySeverity['info']}.");
        foreach ($findings as $finding) {
            if ($finding->isError()) {
                $this->line("error {$finding->code} {$finding->subject}: {$finding->message}");
            }
        }
    }
}
