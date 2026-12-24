<?php

namespace App\Achievements;

use App\Content\PackVisibility;
use App\Models\Achievement;
use App\Models\UserAchievement;
use App\Progression\Finding;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The catalogue of spec 024: drafts, publish and retire, and the version the mod polls. Every publish or retire
 * takes the next catalogue revision, so the version only goes up.
 */
class AchievementCatalogue
{
    /** @var array<string, list<AchievementDocument>> */
    private array $memo = [];

    public function __construct(private readonly AchievementLint $lint, private readonly PackVisibility $visibility) {}

    public function version(): int
    {
        return (int) Achievement::max('catalogue_revision');
    }

    /** @return list<AchievementDocument> published, the set that can be earned */
    public function published(): array
    {
        return $this->memo['published'] ??= Achievement::where('status', Achievement::PUBLISHED)->orderBy('id')->get()
            ->map(fn (Achievement $a) => $a->doc())->values()->all();
    }

    /** @return list<AchievementDocument> published and retired: everything a wall can show */
    public function listed(): array
    {
        return $this->memo['listed'] ??= Achievement::whereIn('status', [Achievement::PUBLISHED, Achievement::RETIRED])->orderBy('id')->get()
            ->map(fn (Achievement $a) => $a->doc())->values()->all();
    }

    /** The version the mod polls: another one after each publish, and after a change of what the pack hides. */
    public function servedVersion(): int
    {
        return $this->version() * 1000 + $this->visibility->fingerprint();
    }

    /**
     * What the game server gets: the listed entries without what the pack cannot reach. One that a player won before
     * goes out as retired, which the mod shows to its holders only.
     *
     * @return list<AchievementDocument>
     */
    public function served(): array
    {
        $held = $this->heldLevels();
        $served = [];
        foreach ($this->listed() as $doc) {
            $shown = $this->visibility->achievement($doc, $held[$doc->id()] ?? 0);
            if ($shown !== null) {
                $served[] = $this->visibility->achievement($doc) === null ? new AchievementDocument([...$shown->data, 'status' => Achievement::RETIRED]) : $shown;
            }
        }

        return $served;
    }

    /** @return array<string, int> achievement id => the highest level a player holds */
    public function heldLevels(): array
    {
        return UserAchievement::active()->groupBy('achievement_id')->selectRaw('achievement_id, MAX(level) as level')
            ->pluck('level', 'achievement_id')->map(fn ($level) => (int) $level)->all();
    }

    public function document(string $id): ?AchievementDocument
    {
        foreach ($this->listed() as $doc) {
            if ($doc->id() === $id) {
                return $doc;
            }
        }

        return null;
    }

    /**
     * @return list<Finding>
     */
    public function lint(array $document): array
    {
        return $this->lint->lint($document, $this->published());
    }

    /**
     * Creates or replaces an entry. A draft saves with lint errors, so it can be finished later; a published entry
     * must stay clean, and saving it bumps its version and the catalogue revision, since the mod reads it at once.
     *
     * @return array{achievement: Achievement, findings: list<Finding>}
     *
     * @throws ValidationException when the document is not an achievement at all, or a published one has errors
     */
    public function save(array $document, string $actor, ?string $expectedId = null): array
    {
        $id = $document['id'] ?? null;
        if (! is_string($id) || ($expectedId !== null && $id !== $expectedId)) {
            throw ValidationException::withMessages(['document' => __('achievements_admin.errors.id')]);
        }
        unset($document['status']);
        $findings = $this->lint($document);
        $existing = Achievement::find($id);
        $live = $existing !== null && $existing->status === Achievement::PUBLISHED;
        $errors = array_values(array_filter($findings, fn (Finding $f) => $f->isError()));
        if ($live && $errors !== []) {
            throw ValidationException::withMessages(['document' => __('achievements_admin.errors.published_lint', ['count' => count($errors)])]);
        }
        if (! isset($document['version']) || ! is_int($document['version'])) {
            $document['version'] = 1;
        }

        $achievement = DB::transaction(function () use ($existing, $document, $id, $actor, $live) {
            $achievement = $existing ?? new Achievement(['id' => $id, 'status' => Achievement::DRAFT]);
            if ($existing !== null) {
                $document['version'] = max((int) $document['version'], $existing->version + ($live ? 1 : 0));
            }
            $achievement->fill(['document' => $document, 'version' => $document['version'], 'updated_by' => $actor]);
            if ($live) {
                $achievement->catalogue_revision = $this->version() + 1;
            }
            $achievement->save();
            AchievementAudit::log($existing === null ? 'create' : 'update', $id, null, null, $actor);

            return $achievement;
        });
        $this->memo = [];

        return ['achievement' => $achievement, 'findings' => $findings];
    }

    /** @throws ValidationException when the lint finds an error */
    public function publish(Achievement $achievement, string $actor): Achievement
    {
        $errors = array_values(array_filter($this->lint($achievement->document), fn (Finding $f) => $f->isError()));
        if ($errors !== []) {
            throw ValidationException::withMessages(['document' => __('achievements_admin.errors.publish_lint', ['count' => count($errors)])]);
        }

        return $this->setStatus($achievement, Achievement::PUBLISHED, $actor);
    }

    public function retire(Achievement $achievement, string $actor): Achievement
    {
        return $this->setStatus($achievement, Achievement::RETIRED, $actor);
    }

    /** Seasonal and event achievements retire on their own once their window and its grace are over. */
    public function retireExpired(?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now();
        $grace = (int) config('achievements.window_grace_hours');
        $retired = 0;
        foreach (Achievement::where('status', Achievement::PUBLISHED)->get() as $achievement) {
            $window = $achievement->doc()->window();
            if ($window !== null && $window['until']->addHours($grace)->lt($now)) {
                $this->setStatus($achievement, Achievement::RETIRED, 'system');
                $retired++;
            }
        }

        return $retired;
    }

    /**
     * Loads the starting catalogue (resources/achievements/catalogue.json): new entries are created and published,
     * existing ones keep their row and are replaced only when the file has a higher version.
     *
     * @return array{created: int, updated: int, unchanged: int}
     */
    public function seed(string $path, string $actor): array
    {
        $file = json_decode((string) file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
        $counts = ['created' => 0, 'updated' => 0, 'unchanged' => 0];
        DB::transaction(function () use ($file, $actor, &$counts) {
            foreach ($file['achievements'] as $document) {
                $existing = Achievement::find($document['id']);
                if ($existing !== null && $existing->version >= $document['version']) {
                    $counts['unchanged']++;

                    continue;
                }
                $status = $existing?->status ?? Achievement::PUBLISHED;
                $achievement = $existing ?? new Achievement(['id' => $document['id']]);
                $achievement->fill(['document' => $document, 'version' => $document['version'], 'status' => $status, 'updated_by' => $actor,
                    'published_at' => $achievement->published_at ?? now(), 'catalogue_revision' => $this->version() + 1]);
                $achievement->save();
                AchievementAudit::log($existing === null ? 'seed' : 'update', $document['id'], null, null, $actor);
                $counts[$existing === null ? 'created' : 'updated']++;
            }
        });
        $this->memo = [];

        return $counts;
    }

    private function setStatus(Achievement $achievement, string $status, string $actor): Achievement
    {
        DB::transaction(function () use ($achievement, $status, $actor) {
            $achievement->forceFill([
                'status' => $status,
                'published_at' => $status === Achievement::PUBLISHED ? ($achievement->published_at ?? now()) : $achievement->published_at,
                'catalogue_revision' => $this->version() + 1,
                'updated_by' => $actor,
            ])->save();
            AchievementAudit::log($status === Achievement::PUBLISHED ? 'publish' : 'retire', $achievement->id, null, null, $actor);
        });
        $this->memo = [];

        return $achievement;
    }
}
