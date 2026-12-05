<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Progression\Editor\DraftActionRefused;
use App\Progression\Editor\DraftPublisher;
use App\Progression\Editor\DraftService;
use App\Progression\Editor\PublishRefused;
use App\Progression\Finding;
use Illuminate\Console\Command;

/**
 * Spec 019: publishes the editor's open draft through DraftPublisher, the code path of the editor's Publish
 * button, so agents can publish on staging from `kubectl exec`. Production publishing stays a human decision:
 * the command refuses there unless --allow-production is passed.
 */
class PublishProgressionDraft extends Command
{
    protected $signature = 'progression:publish-draft
        {--note= : Publish note, recorded on the snapshot (required)}
        {--user= : Id or player name of the admin the snapshot and draft history name}
        {--dry-run : Print the checks and the changes, publish nothing}
        {--force-warnings : Publish even when the checks report warnings}
        {--allow-production : Allow running when APP_ENV is production}';

    protected $description = 'Publishes the progression editor draft, as the editor Publish button does.';

    public function handle(DraftService $drafts, DraftPublisher $publisher): int
    {
        if ($this->laravel->environment('production') && ! $this->option('allow-production')) {
            $this->error('Refusing to publish in production without --allow-production: production publishing is a human decision.');

            return self::FAILURE;
        }
        $note = trim((string) $this->option('note'));
        if ($note === '' || mb_strlen($note) > 2000) {
            $this->error('--note is required (at most 2000 characters).');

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

        $draft = $drafts->open();
        if ($draft === null) {
            $this->error('There is no open draft. Load one with progression:import-draft or the editor.');

            return self::FAILURE;
        }

        $findings = $publisher->findings($draft);
        $this->reportFindings($findings);
        $this->reportChanges($publisher->diff($draft, 'published'));

        $errors = array_filter($findings, fn (Finding $f) => $f->isError());
        $warnings = array_filter($findings, fn (Finding $f) => $f->severity === 'warning');
        if ($errors !== []) {
            $this->error('Refused: the checks report errors.');

            return self::FAILURE;
        }
        if ($warnings !== [] && ! $this->option('force-warnings')) {
            $this->error('Refused: the checks report warnings. Pass --force-warnings to publish anyway.');

            return self::FAILURE;
        }
        if ($this->option('dry-run')) {
            $this->info("Dry run: draft {$draft->id} not published.");

            return self::SUCCESS;
        }

        try {
            [$version] = $publisher->publish($draft, $userId, $note, (bool) $this->option('force-warnings'), 'cli');
        } catch (PublishRefused $refused) {
            $this->reportFindings($refused->findings);
            $this->error("Publish refused ({$refused->reason}).");

            return self::FAILURE;
        } catch (DraftActionRefused $refused) {
            $this->error("Publish refused ({$refused->reason}).");

            return self::FAILURE;
        }

        $this->info("Published draft {$draft->id} as version {$version}.");

        return self::SUCCESS;
    }

    /** @param list<Finding> $findings */
    private function reportFindings(array $findings): void
    {
        $bySeverity = ['error' => 0, 'warning' => 0, 'info' => 0];
        foreach ($findings as $finding) {
            $bySeverity[$finding->severity]++;
            if ($finding->severity !== 'info') {
                $this->line("{$finding->severity} {$finding->code} {$finding->subject}: {$finding->message}");
            }
        }
        $this->line("Errors: {$bySeverity['error']}. Warnings: {$bySeverity['warning']}. Notes: {$bySeverity['info']}.");
    }

    /** The rows of the editor's Changes list. */
    private function reportChanges(array $diff): void
    {
        $this->line($diff['against'] === null ? 'Changes against nothing published:' : "Changes against version {$diff['against']}:");
        if ($diff['empty']) {
            $this->line('No changes.');

            return;
        }
        $fields = fn (array $c) => implode(', ', $c['fields']);
        $rows = [
            ...array_map(fn ($k) => "added milestone {$k}", $diff['milestones']['added']),
            ...array_map(fn ($k) => "removed milestone {$k}", $diff['milestones']['removed']),
            ...array_map(fn ($m) => "moved milestone {$m['key']}: stage {$m['from']['stage']} -> {$m['to']['stage']}, graph {$m['from']['graph']} -> {$m['to']['graph']}", $diff['milestones']['moved']),
            ...array_map(fn ($c) => "changed milestone {$c['key']}: {$fields($c)}", $diff['milestones']['changed']),
            ...array_map(fn ($l) => "added link {$l['from']} -> {$l['to']}", $diff['links']['added']),
            ...array_map(fn ($l) => "removed link {$l['from']} -> {$l['to']}", $diff['links']['removed']),
            ...array_map(fn ($u) => "added recipe {$u['item']} on {$u['milestone']}", $diff['unlocks']['added']),
            ...array_map(fn ($u) => "removed recipe {$u['item']} on {$u['milestone']}", $diff['unlocks']['removed']),
            ...array_map(fn ($u) => "changed recipe {$u['item']} on {$u['milestone']}: {$fields($u)}", $diff['unlocks']['changed']),
            ...array_map(fn ($n) => "added stage {$n}", $diff['stages']['added']),
            ...array_map(fn ($n) => "removed stage {$n}", $diff['stages']['removed']),
            ...array_map(fn ($c) => "changed stage {$c['key']}: {$fields($c)}", $diff['stages']['changed']),
            ...array_map(fn ($k) => "added graph {$k}", $diff['graphs']['added']),
            ...array_map(fn ($k) => "removed graph {$k}", $diff['graphs']['removed']),
            ...array_map(fn ($c) => "changed graph {$c['key']}: {$fields($c)}", $diff['graphs']['changed']),
        ];
        foreach ($rows as $row) {
            $this->line($row);
        }
        $count = fn (string $section) => sprintf('%d added, %d removed, %d changed', count($diff[$section]['added'] ?? []), count($diff[$section]['removed'] ?? []), count($diff[$section]['changed'] ?? []));
        $this->line(sprintf(
            'Milestones: %s, %d moved. Recipes: %s. Graphs: %s. Stages: %s. Links: %d added, %d removed.',
            $count('milestones'),
            count($diff['milestones']['moved']),
            $count('unlocks'),
            $count('graphs'),
            $count('stages'),
            count($diff['links']['added']),
            count($diff['links']['removed']),
        ));
    }
}
