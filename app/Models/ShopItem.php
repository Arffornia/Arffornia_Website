<?php

namespace App\Models;

use App\Models\Concerns\HasFrenchText;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string|null $slug
 * @property string $name
 * @property string $description
 * @property string $img_url
 * @property int $category_id
 * @property int $real_price
 * @property int $promo_price
 * @property bool $is_unique
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Collection<int, UserSale> $userSales
 * @property-read int|null $user_sales_count
 *
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ShopItem newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ShopItem newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ShopItem query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ShopItem whereCategoryId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ShopItem whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ShopItem whereDescription($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ShopItem whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ShopItem whereImgUrl($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ShopItem whereName($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ShopItem wherePromoPrice($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ShopItem whereRealPrice($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ShopItem whereUpdatedAt($value)
 *
 * @property array<array-key, mixed>|null $commands
 * @property list<array<string, mixed>>|null $contents
 *
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ShopItem whereCommands($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ShopItem whereIsUnique($value)
 *
 * @mixin \Eloquent
 */
class ShopItem extends Model
{
    use HasFactory, HasFrenchText;

    /** @var list<string> */
    protected array $frenchText = ['name', 'description'];

    // Public API responses keep their pre-#100 shape: `name`/`description` already hold the requested locale.
    protected $hidden = ['name_fr', 'description_fr', 'slug'];

    protected $table = 'shop_items';

    protected $fillable = [
        'slug',
        'name',
        'name_fr',
        'description',
        'description_fr',
        'img_url',
        'category_id',
        'real_price',
        'promo_price',
        'is_unique',
        'commands',
        'contents',
    ];

    public function userSales()
    {
        return $this->hasMany(UserSale::class);
    }

    protected $casts = [
        'commands' => 'array',
        'contents' => 'array',
    ];
}
