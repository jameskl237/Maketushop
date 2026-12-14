<?php

namespace App\Models;

use App\Support\MediaUrl;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class Shop extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'description',
        'city',
        'district',
        'address',
        'maps_url',
        'phone',
        'delivery_fee',
        'logo',
        'banner',
        'user_id',
    ];

    protected $appends = ['logo_url', 'banner_url'];

    protected $casts = [
        'delivery_fee' => 'integer',
    ];

    /** Lien Google Maps : celui fourni par le vendeur, sinon une recherche sur l'adresse. */
    public function mapsLink(): string
    {
        if (filled($this->maps_url)) {
            return $this->maps_url;
        }

        $query = collect([$this->address, $this->district, $this->city, 'Cameroun'])->filter()->implode(', ');

        return 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode($query);
    }

    /** Adresse lisible : repère, quartier, ville. */
    public function fullAddress(): string
    {
        return collect([$this->address, $this->district, $this->city])->filter()->implode(', ');
    }

    public function getLogoUrlAttribute(): ?string
    {
        return MediaUrl::from($this->logo);
    }

    public function getBannerUrlAttribute(): ?string
    {
        return MediaUrl::from($this->banner);
    }

    // Une boutique appartient à un utilisateur (supplier)
    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function products()
    {
        return $this->hasMany(Product::class);
    }

    public function services(): HasMany
    {
        return $this->hasMany(Service::class);
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(ShopSubscription::class);
    }

    public function activeSubscription()
    {
        return $this->hasOne(ShopSubscription::class)
            ->where('status', ShopSubscription::STATUS_ACTIVE)
            ->where('ends_at', '>=', now())
            ->latestOfMany();
    }

    /** L'assistant IA WhatsApp est gratuit : configurable et utilisable sans abonnement. */
    public function hasAssistantAccess(): bool
    {
        return true;
    }

    /** Assistant IA WhatsApp de la boutique. */
    public function bot(): HasOne
    {
        return $this->hasOne(ShopBot::class)->where('channel', ShopBot::CHANNEL_WHATSAPP);
    }

    public function ratings(): MorphMany
    {
        return $this->morphMany(Rating::class, 'rateable');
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
