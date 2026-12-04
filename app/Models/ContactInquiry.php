<?php

namespace App\Models;

use App\Support\ProviderCommerce;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ContactInquiry extends Model
{
    public const UPDATED_AT = null;

    public const STATUSES = ['new', 'in_progress', 'resolved', 'closed'];

    public const STATUS_LABELS = [
        'new' => 'Nueva',
        'in_progress' => 'En proceso',
        'resolved' => 'Resuelta',
        'closed' => 'Cerrada',
    ];

    /**
     * Tipos: los 3 históricos del formulario público + categorías del
     * centro de soporte para usuarios logueados (misma columna).
     */
    public const TYPES = [
        'consulta',
        'sugerencia',
        'reclamo',
        'pedido',
        'pagos',
        'cuenta',
        'error_app',
        'rubro',
        'otro',
    ];

    public const TYPE_LABELS = [
        'consulta' => 'Consulta',
        'sugerencia' => 'Sugerencia',
        'reclamo' => 'Reclamo',
        'pedido' => 'Pedido / servicio',
        'pagos' => 'Pagos',
        'cuenta' => 'Cuenta',
        'error_app' => 'Error de la app',
        'rubro' => 'Rubro / zona',
        'otro' => 'Otro',
    ];

    public const PRIORITIES = ['normal', 'urgent'];

    public const PRIORITY_LABELS = [
        'normal' => 'Normal',
        'urgent' => 'Urgente',
    ];

    public const ROLES = ['visitante', 'cliente', 'prestador', 'comercio', 'repartidor', 'admin'];

    public const ROLE_LABELS = [
        'visitante' => 'Visitante',
        'cliente' => 'Cliente',
        'prestador' => 'Prestador',
        'comercio' => 'Comercio',
        'repartidor' => 'Repartidor',
        'admin' => 'Admin',
    ];

    protected $fillable = [
        'full_name',
        'email',
        'inquiry_type',
        'message',
        'status',
        'user_id',
        'role',
        'priority',
        'related_source',
        'related_id',
        'photo_path',
    ];

    protected $casts = [
        'created_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function replies(): HasMany
    {
        return $this->hasMany(ContactInquiryReply::class)->orderBy('id');
    }

    /**
     * Rol del autor para la ventana única (la misma para todos los
     * usuarios, se configura sola). No se confía en el cliente.
     */
    public static function roleFor(?User $user): string
    {
        if (! $user) {
            return 'visitante';
        }

        if ($user->isAdmin()) {
            return 'admin';
        }

        if ($user->isDriver()) {
            return 'repartidor';
        }

        $provider = $user->provider;

        if ($provider) {
            return ProviderCommerce::isComercio($provider) ? 'comercio' : 'prestador';
        }

        return 'cliente';
    }
}
