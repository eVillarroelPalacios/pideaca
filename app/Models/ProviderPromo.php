<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Promo gestionada por el prestador ("Mis promociones").
 * Solo exhibición en Fase A: no altera ningún cálculo de dinero.
 */
class ProviderPromo extends Model
{
    public const TIPO_PERCENT = 'percent';

    public const TIPO_FIXED = 'fixed';

    public const APLICA_FIRST = 'first_service';

    public const APLICA_ALL = 'all';

    public const SERVICE_TYPES = ['EMERGENCY', 'SCHEDULED', 'QUOTE'];

    protected $fillable = [
        'provider_id',
        'titulo',
        'tipo',
        'valor',
        'aplica_a',
        'service_types',
        'vigente_desde',
        'vigente_hasta',
        'activa',
    ];

    protected $casts = [
        'valor' => 'float',
        'service_types' => 'array',
        'vigente_desde' => 'date',
        'vigente_hasta' => 'date',
        'activa' => 'boolean',
    ];

    public function provider(): BelongsTo
    {
        return $this->belongsTo(Provider::class);
    }

    /**
     * Vigente hoy (o sin fechas) y marcada activa.
     */
    public function isVigente(): bool
    {
        if (! $this->activa) {
            return false;
        }

        $today = today();

        if ($this->vigente_desde && $today->lt($this->vigente_desde)) {
            return false;
        }

        if ($this->vigente_hasta && $today->gt($this->vigente_hasta)) {
            return false;
        }

        return true;
    }

    public function scopeActive($query)
    {
        return $query->where('activa', true);
    }

    /**
     * Validación compartida web + móvil.
     */
    public static function rules(): array
    {
        return [
            'titulo' => ['required', 'string', 'max:120'],
            'tipo' => ['required', 'string', 'in:percent,fixed'],
            'valor' => ['required', 'numeric', 'min:0.01', 'max:1000000'],
            'aplica_a' => ['required', 'string', 'in:first_service,all'],
            'service_types' => ['nullable', 'array', 'max:3'],
            'service_types.*' => ['string', 'in:EMERGENCY,SCHEDULED,QUOTE'],
            'vigente_desde' => ['nullable', 'date'],
            'vigente_hasta' => ['nullable', 'date', 'after_or_equal:vigente_desde'],
            'activa' => ['nullable', 'boolean'],
        ];
    }

    /**
     * Normaliza el payload validado (tipos + fechas + % tope 100).
     */
    public static function normalize(array $data): array
    {
        if (($data['tipo'] ?? null) === self::TIPO_PERCENT) {
            $data['valor'] = min(100, (float) $data['valor']);
        }

        if (array_key_exists('service_types', $data) && empty($data['service_types'])) {
            $data['service_types'] = null;
        }

        if (! array_key_exists('activa', $data)) {
            $data['activa'] = true;
        }

        return $data;
    }

    /**
     * Etiqueta corta para tarjetas ("10% en tu primer servicio").
     */
    public function etiqueta(): string
    {
        $valor = $this->tipo === self::TIPO_PERCENT
            ? rtrim(rtrim(number_format($this->valor, 2, ',', ''), '0'), ',').'%'
            : '$'.number_format($this->valor, 2, ',', '.');

        $base = $this->titulo !== '' ? $this->titulo : ($valor.' de descuento');

        if ($this->aplica_a === self::APLICA_FIRST && ! str_contains(mb_strtolower($base), 'primer')) {
            $base .= ' en tu primer servicio';
        }

        return $base;
    }
}
