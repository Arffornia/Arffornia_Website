<?php

namespace App\Models;

use App\Achievements\AchievementDocument;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One catalogue entry of spec 024. `document` is the JSON of the schema; `status` is the column, which wins over the
 * document's own field.
 *
 * @property string $id
 * @property int $version
 * @property array<string, mixed> $document
 * @property string $status
 * @property int $catalogue_revision
 * @property Carbon|null $published_at
 * @property string|null $updated_by
 */
class Achievement extends Model
{
    public const DRAFT = 'draft';

    public const PUBLISHED = 'published';

    public const RETIRED = 'retired';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['id', 'version', 'document', 'status', 'catalogue_revision', 'published_at', 'updated_by'];

    protected $casts = [
        'document' => 'array',
        'published_at' => 'datetime',
    ];

    public function doc(): AchievementDocument
    {
        return new AchievementDocument([...$this->document, 'status' => $this->status]);
    }
}
