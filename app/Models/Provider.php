<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Provider extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'category_id',
        'business_name',
        'description',
        'banner_image',
        'rating',
        'balance',
        'promo',
        'phone',
        'whatsapp',
        'zone',
        'hours',
        'is_active',
        'is_verified',
        'base_visit_fee',
        'has_inventory_control',
        'trusted_drivers_enabled',
        'delivery_fee_mode',
        'delivery_fee_flat',
        'delivery_fee_base',
        'delivery_fee_per_km',
        'delivery_fee_min',
        'delivery_fee_max',
    ];

    protected $casts = [
        'hours' => 'array',
        'rating' => 'decimal:2',
        'balance' => 'decimal:2',
        'is_active' => 'boolean',
        'is_verified' => 'boolean',
        'base_visit_fee' => 'decimal:2',
        'has_inventory_control' => 'boolean',
        'trusted_drivers_enabled' => 'boolean',
        'delivery_fee_flat' => 'decimal:2',
        'delivery_fee_base' => 'decimal:2',
        'delivery_fee_per_km' => 'decimal:2',
        'delivery_fee_min' => 'decimal:2',
        'delivery_fee_max' => 'decimal:2',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Promos gestionadas por el prestador ("Mis promociones").
     */
    public function promos(): HasMany
    {
        return $this->hasMany(ProviderPromo::class);
    }

    /**
     * Promos vigentes hoy y activas, para exhibir en tarjetas.
     *
     * @return \Illuminate\Support\Collection<int, ProviderPromo>
     */
    public function promosVigentes()
    {
        $all = $this->relationLoaded('promos')
            ? $this->promos
            : $this->promos()->active()->latest('id')->get();

        return $all->filter(fn (ProviderPromo $p) => $p->isVigente())->values();
    }

    public function usesInventory(): bool
    {
        return (bool) $this->has_inventory_control;
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Group::class, 'category_id');
    }

    public function services(): HasMany
    {
        return $this->hasMany(ProviderService::class)->orderBy('sort_order');
    }

    public function images(): HasMany
    {
        return $this->hasMany(ProviderImage::class)->orderBy('sort_order');
    }

    public function subgroups()
    {
        return $this->belongsToMany(SubGroup::class, 'provider_subgroups', 'provider_id', 'subgroup_id');
    }

    /**
     * Tipos de servicio que ofrece el prestador.
     *
     * Siempre en el orden canonico (Urgencias 24/7, Cita programada,
     * Presupuesto): asi los botones de la tarjeta del cliente se ven
     * iguales en todos los prestadores, sin importar en que orden los
     * haya activado.
     */
    public function serviceTypes(): BelongsToMany
    {
        return $this->belongsToMany(ServiceType::class, 'provider_service_types', 'provider_id', 'service_type_id')
            ->orderBy('service_types.sort_order')
            ->orderBy('service_types.id');
    }

    public function categories(): HasMany
    {
        return $this->hasMany(Category::class)->orderBy('sort_order');
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class)->orderBy('sort_order');
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class)->latest();
    }

    public function serviceOrders(): HasMany
    {
        return $this->hasMany(ServiceOrder::class, 'merchant_id')->latest();
    }

    public function subscriptionPlans(): HasMany
    {
        return $this->hasMany(SubscriptionPlan::class);
    }

    public function customerSubscriptions(): HasMany
    {
        return $this->hasMany(CustomerSubscription::class);
    }

    public function favorites(): HasMany
    {
        return $this->hasMany(Favorite::class);
    }

    public function providerDrivers(): HasMany
    {
        return $this->hasMany(ProviderDriver::class);
    }

    public function bannerImages(): HasMany
    {
        return $this->hasMany(ProviderImage::class)
            ->where('image_type', 'banner')
            ->orderBy('sort_order');
    }

    public function primaryBannerImage()
    {
        return $this->hasOne(ProviderImage::class)
            ->where('image_type', 'banner')
            ->where('is_primary', true);
    }
}
