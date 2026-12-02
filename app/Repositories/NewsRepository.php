<?php
namespace App\Repositories;

use App\Models\News;
use Illuminate\Support\Collection;

class NewsRepository {
    /**
     * Get size newest news
     *
     * @param integer $size
     * @return Collection<News>
     */
    public function getNewestNews(int $size) {
        return News::orderBy("created_at", 'desc')->take($size)->get();
    }

    /**
     * Get all newest news
     *
     * @return Collection<News>
     */
    public function getAllNewestNews() {
        return News::orderBy("created_at", 'desc')->orderBy('id', 'desc')->get();
    }

    /**
     * Get news by id
     *
     * @param integer $id
     * @return Collection<News>
     */
    public function getNews(int $id) {
        return News::findOrFail($id);
    }

    /** The news just before and just after this one in the list order (newest first). */
    public function neighbours(News $news): array
    {
        $newer = News::where(fn ($q) => $q->where('created_at', '>', $news->created_at)
            ->orWhere(fn ($q) => $q->where('created_at', $news->created_at)->where('id', '>', $news->id)))
            ->orderBy('created_at')->orderBy('id')->first();
        $older = News::where(fn ($q) => $q->where('created_at', '<', $news->created_at)
            ->orWhere(fn ($q) => $q->where('created_at', $news->created_at)->where('id', '<', $news->id)))
            ->orderByDesc('created_at')->orderByDesc('id')->first();

        return ['newer' => $newer, 'older' => $older];
    }
}
