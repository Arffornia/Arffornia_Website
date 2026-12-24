<?php

namespace App\Console\Commands;

use App\Content\PackVisibility;
use App\Models\News;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use RuntimeException;

/**
 * Writes the news posts of resources/news/showcase.php, keyed by slug: a rerun updates them in place,
 * so the text can be fixed in the repo and pushed again. Those written for another pack than `site.pack` are left out.
 */
class SeedShowcaseNews extends Command
{
    protected $signature = 'news:seed-showcase';

    protected $description = 'Create or update the showcase news posts from resources/news';

    public function handle(PackVisibility $visibility): int
    {
        foreach (require resource_path('news/showcase.php') as $post) {
            if ($visibility->hides('news', $post['slug'])) {
                $this->line("skipped {$post['slug']}: not for the pack ".config('site.pack'));

                continue;
            }
            $news = News::firstOrNew(['slug' => $post['slug']]);
            $created = ! $news->exists;
            $news->forceFill([
                'title' => $post['title'],
                'title_fr' => $post['title_fr'],
                'content' => $this->body($post['slug'], 'en'),
                'content_fr' => $this->body($post['slug'], 'fr'),
                'imgUrl' => $post['image'],
                'created_at' => Carbon::parse($post['date'], 'Europe/Paris')->utc(),
            ])->save();

            $this->line(($created ? 'created ' : 'updated ').$post['slug']." (#{$news->id})");
        }

        return self::SUCCESS;
    }

    private function body(string $slug, string $locale): string
    {
        $path = resource_path("news/{$slug}/{$locale}.html");
        if (! is_file($path)) {
            throw new RuntimeException("Missing news body {$path}");
        }

        return trim(file_get_contents($path));
    }
}
