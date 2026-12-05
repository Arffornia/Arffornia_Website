<?php

namespace App\Http\Resources;

use App\Models\News;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One news card of the launcher, already in the request's locale.
 *
 * @property News $resource
 */
class LauncherNewsResource extends JsonResource
{
    public static $wrap = null;

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $news = $this->resource;

        return [
            'id' => $news->id,
            'title' => $news->title,
            'excerpt' => $news->excerpt(140),
            'image_url' => asset($news->imgUrl),
            'published_at' => $news->created_at?->toIso8601String(),
            'url' => url("/news/{$news->id}"),
        ];
    }
}
