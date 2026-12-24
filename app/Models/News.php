<?php

namespace App\Models;

use App\Content\PackVisibility;
use App\Models\Concerns\HasFrenchText;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property string $title
 * @property string $content
 * @property string $imgUrl
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 *
 * @method static \Illuminate\Database\Eloquent\Builder|News forPack()
 * @method static \Illuminate\Database\Eloquent\Builder|News newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|News newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|News query()
 * @method static \Illuminate\Database\Eloquent\Builder|News whereContent($value)
 * @method static \Illuminate\Database\Eloquent\Builder|News whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|News whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|News whereImgUrl($value)
 * @method static \Illuminate\Database\Eloquent\Builder|News whereTitle($value)
 * @method static \Illuminate\Database\Eloquent\Builder|News whereUpdatedAt($value)
 *
 * @mixin \Eloquent
 */
class News extends Model
{
    use HasFactory, HasFrenchText;

    protected $fillable = ['slug', 'title', 'title_fr', 'content', 'content_fr', 'imgUrl'];

    protected $hidden = ['title_fr', 'content_fr'];

    /** @var list<string> */
    protected array $frenchText = ['title', 'content'];

    /** @param Builder<News> $query */
    public function scopeForPack(Builder $query): void
    {
        $query->where(fn (Builder $q) => $q->whereNull('slug')->orWhereNotIn('slug', app(PackVisibility::class)->hidden('news')));
    }

    /** Plain text of the current `content` attribute: call it on an {@see inLocale()} copy. */
    public function plainText(): string
    {
        $text = html_entity_decode(strip_tags(preg_replace('/<(\/p|\/h[1-6]|\/li|br\s*\/?)>/i', '$0 ', (string) $this->content)), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim(preg_replace('/\s+/u', ' ', $text));
    }

    /** The first paragraph, so a heading never runs into the teaser; the whole text when there is none. Markdown marks are dropped too. */
    public function excerpt(int $limit): string
    {
        $source = preg_match('/<p\b[^>]*>(.*?)<\/p>/is', (string) $this->content, $match) ? $match[1] : (string) $this->content;
        $text = html_entity_decode(strip_tags($source), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace(['/!?\[([^\]]*)\]\([^)]*\)/u', '/^\s*(#{1,6}|>|[-*+])\s+/mu', '/(\*\*|__|`)/u'], ['$1', '', ''], $text);

        return Str::limit(trim(preg_replace('/\s+/u', ' ', $text)), $limit, '…', preserveWords: true);
    }

    /** At 200 words a minute, never less than one. */
    public function readingMinutes(): int
    {
        $words = preg_split('/\s+/u', $this->plainText(), -1, PREG_SPLIT_NO_EMPTY);

        return max(1, (int) round(count($words) / 200));
    }
}
