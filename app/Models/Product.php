<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class Product extends Model
{
    use HasFactory;

    protected $fillable =[
        'name',
        'description',
        'long_description',
        'price',
        'promotion_price',
        'in_stock',
        'origin',
        'quantity',
        'category_id',
        'user_id',
        'shop_id',
        'code'
    ];

    protected $casts = [
        'in_stock' => 'boolean',
    ];

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'category_id');
    }

    public function medias(): HasMany
    {
        return $this->hasMany(Media::class);
    }

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class, 'shop_id');
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function orders()
    {
        return $this->belongsToMany(Order::class)
            ->withPivot('quantity', 'price');
    }

    public function ratings(): MorphMany
    {
        return $this->morphMany(Rating::class, 'rateable');
    }

    public function favorites(): MorphMany
    {
        return $this->morphMany(Favorite::class, 'favoritable');
    }

    /**
     * Valeur déjà chargée par withAvg('ratings as average_rating') si présente :
     * évite une requête par élément dans les listes (N+1).
     */
    public function getAverageRatingAttribute($value): float
    {
        if (! array_key_exists('average_rating', $this->attributes)) {
            $value = $this->ratings()->avg('score');
        }

        return round((float) ($value ?? 0), 1);
    }

    /** Idem avec withCount('ratings as ratings_count'). */
    public function getRatingsCountAttribute($value): int
    {
        return array_key_exists('ratings_count', $this->attributes)
            ? (int) $value
            : $this->ratings()->count();
    }

    /** Charge note moyenne et nombre d'avis en une seule requête. */
    public function scopeWithRatingStats($query)
    {
        return $query->withAvg('ratings as average_rating', 'score')
            ->withCount('ratings as ratings_count');
    }
}
