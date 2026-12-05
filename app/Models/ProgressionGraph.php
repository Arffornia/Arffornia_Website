<?php

namespace App\Models;

use App\Models\Concerns\HasFrenchText;
use App\Progression\Keys;
use Illuminate\Database\Eloquent\Model;

class ProgressionGraph extends Model
{
    use HasFrenchText;

    /** @var list<string> */
    protected array $frenchText = ['name'];

    protected $fillable = ['id', 'name', 'icon_item_id', 'categories', 'key', 'mod_id', 'branch', 'name_fr', 'tags'];

    protected $casts = ['categories' => 'array', 'tags' => 'array'];

    protected static function booted(): void
    {
        static::creating(function (ProgressionGraph $graph) {
            if ($graph->key === null && $graph->name !== null) {
                $graph->key = Keys::forNewGraph($graph->name);
            }
        });
    }

    public function milestones()
    {
        return $this->hasMany(Milestone::class, 'graph_id');
    }
}
