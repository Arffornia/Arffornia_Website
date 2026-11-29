<?php
namespace App\Services;

use App\Models\News;
use App\Repositories\NewsRepository;
use Illuminate\Database\Eloquent\Collection;


class NewsService {

    private NewsRepository $repository;

    public function __construct(NewsRepository $repository) {
        $this->repository = $repository;
    }

    /**
     * Get size newest news
     *
     * @param integer $size
     * @return Collection<News>
     */
    public function getNewestNews(int $size) {
        return $this->repository->getNewestNews($size)->map->inLocale();
    }

    /**
     * Get all newest news
     *
     * @return Collection<News>
     */
    public function getAllNewestNews() {
        return $this->repository->getAllNewestNews()->map->inLocale();
    }

    /**
     * The English columns are NOT NULL: a news written only in French stores '' there and falls back to French.
     *
     * @param array<string, string|null> $data
     */
    public function save(News $news, array $data): News {
        $news->fill([
            'title' => $data['title'] ?? '',
            'title_fr' => $data['title_fr'] ?? null,
            'content' => $data['content'] ?? '',
            'content_fr' => $data['content_fr'] ?? null,
            'imgUrl' => $data['imgUrl'],
        ])->save();

        return $news;
    }

    /**
     * Get news by id
     *
     * @param integer $id
     * @return News
     */
    public function getNews(int $id) {
        return $this->repository->getNews($id)->inLocale();
    }

    /**
     * @return array{newer: News|null, older: News|null}
     */
    public function neighbours(News $news): array
    {
        return array_map(fn (?News $item) => $item?->inLocale(), $this->repository->neighbours($news));
    }
}
