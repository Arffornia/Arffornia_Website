<?php

namespace App\Repositories;

use App\Models\News;
use Illuminate\Support\Collection;

class NewsRepository
{
    /**
     * Get size newest news
     *
     * @return Collection<News>
     */
    public function getNewestNews(int $size)
    {
        return News::forPack()->orderBy('created_at', 'desc')->take($size)->get();
    }

    /**
     * Get all newest news
     *
     * @return Collection<News>
     */
    public function getAllNewestNews()
    {
        return News::forPack()->orderBy('created_at', 'desc')->orderBy('id', 'desc')->get();
    }

    /**
     * Get news by id
     *
     * @return Collection<News>
     */
    public function getNews(int $id)
    {
        return News::forPack()->findOrFail($id);
    }

    /** The news just before and just after this one in the list order (newest first). */
    public function neighbours(News $news): array
    {
        $newer = News::forPack()->where(fn ($q) => $q->where('created_at', '>', $news->created_at)
            ->orWhere(fn ($q) => $q->where('created_at', $news->created_at)->where('id', '>', $news->id)))
            ->orderBy('created_at')->orderBy('id')->first();
        $older = News::forPack()->where(fn ($q) => $q->where('created_at', '<', $news->created_at)
            ->orWhere(fn ($q) => $q->where('created_at', $news->created_at)->where('id', '<', $news->id)))
            ->orderByDesc('created_at')->orderByDesc('id')->first();

        return ['newer' => $newer, 'older' => $older];
    }
}
