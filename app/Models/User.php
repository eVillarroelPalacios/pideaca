<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'phone',
        'password',
        'user_status_id',
        'type_user_id',
        'assigned_assistant_id',
        'email_verified_at',
        'vehicle_type',
        'vehicle_plate',
    ];

    /**
     * Tipos de vehiculo que puede declarar un repartidor.
     * La clave es el valor persistido y el texto lo que ve el usuario.
     */
    public const VEHICLE_TYPES = [
        'moto_150' => 'Motocicleta (150cc)',
        'moto_250' => 'Motocicleta (250cc)',
        'auto' => 'Auto',
        'camioneta' => 'Camioneta',
        'bici' => 'Bicicleta',
        'pie' => 'A pie',
    ];

    public const DEFAULT_VEHICLE_TYPE = 'moto_150';

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function status()
    {
        return $this->belongsTo(UserStatus::class, 'user_status_id');
    }

    public function typeUser()
    {
        return $this->belongsTo(TypeUser::class, 'type_user_id');
    }

    /**
     * El usuario tiene el rol operativo de repartidor.
     */
    public function isDriver(): bool
    {
        return strcasecmp((string) $this->typeUser?->description, 'Repartidor') === 0;
    }

    /**
     * Etiqueta visible del vehiculo guardado (o el valor por defecto).
     */
    public function vehicleTypeLabel(): string
    {
        return self::VEHICLE_TYPES[$this->vehicle_type] ?? self::VEHICLE_TYPES[self::DEFAULT_VEHICLE_TYPE];
    }

    /**
     * Lowercase status names that grant access to the advertising module.
     */
    public const ADVERTISING_STATUSES = ['activo', 'prueba'];

    /**
     * Only Prestador users with an Activo/Prueba status can have advertising.
     */
    public function canAdvertise(): bool
    {
        $type = $this->typeUser ? strtolower(trim($this->typeUser->description)) : '';
        $status = $this->status ? strtolower(trim($this->status->status)) : '';

        return $type === 'prestador' && in_array($status, self::ADVERTISING_STATUSES, true);
    }

    /**
     * Query-level version of canAdvertise(), for filtering providers on the public site.
     */
    public function scopeAdvertisable($query)
    {
        $statuses = self::ADVERTISING_STATUSES;

        return $query
            ->whereHas('typeUser', function ($q) {
                $q->whereRaw('LOWER(description) = ?', ['prestador']);
            })
            ->whereHas('status', function ($q) use ($statuses) {
                $q->whereRaw('LOWER(status) IN ('.implode(', ', array_fill(0, count($statuses), '?')).')', $statuses);
            });
    }

    public function pages()
    {
        return $this->belongsToMany(Page::class, 'page_user', 'user_id', 'page_id');
    }

    /**
     * Asistente (usuario secundario) responsable de este usuario en
     * Consultas y Soporte. Null = sin asignar (lo atiende el Admin).
     */
    public function assignedAssistant()
    {
        return $this->belongsTo(User::class, 'assigned_assistant_id');
    }

    /**
     * Usuarios que este asistente tiene a cargo.
     */
    public function assistedUsers()
    {
        return $this->hasMany(User::class, 'assigned_assistant_id');
    }

    public function typeAssignedPages()
    {
        return $this->typeUser
            ? $this->typeUser->assignedPages
            : collect();
    }

    /**
     * Si la cuenta tiene usuarios secundarios (mismo email): solo entonces
     * el principal necesita administrar usuarios aunque su tipo no traiga
     * la pagina. Sin secundarios no hay nada que administrar.
     */
    public function hasSecondaryUsers(): bool
    {
        $email = strtolower(trim((string) $this->email));

        if ($email === '') {
            return false;
        }

        return static::whereRaw('LOWER(email) = ?', [$email])
            ->where('id', '!=', $this->id)
            ->exists();
    }

    /**
     * El usuario principal (padre) de la cuenta: el de menor id entre los
     * usuarios que comparten el email de la cuenta.
     */
    public function isAccountPrincipal(): bool
    {
        $email = strtolower(trim((string) $this->email));

        if ($email === '') {
            return false;
        }

        $principalId = static::whereRaw('LOWER(email) = ?', [$email])->min('id');

        return $principalId !== null && (int) $principalId === (int) $this->id;
    }

    /**
     * Rol administrador (bypass total de permisos puntuales).
     */
    public function isAdmin(): bool
    {
        $tipo = strtolower(trim((string) $this->typeUser?->description));
        $rol = strtolower(trim((string) ($this->role ?? '')));

        return str_contains($tipo, 'admin') || str_contains($rol, 'admin');
    }

    /**
     * Admin principal de su cuenta: admin Y titular (el de menor id con
     * su email). Los secundarios con tipo Admin NO entran acá: en
     * Consultas y Soporte se los trata como asistentes (solo asignados).
     */
    public function isAdminPrincipal(): bool
    {
        return $this->isAdmin() && $this->isAccountPrincipal();
    }

    /**
     * Asistente de soporte: secundario (no titular) bajo una cuenta cuyo
     * principal es Admin, con la página Consultas y Soporte. Solo ellos
     * (y el admin principal) ven la bandeja; un prestador/cliente con
     * cuenta propia, aunque tenga la página, ve Mis casos.
     */
    public function isSupportAssistant(): bool
    {
        if ($this->isAdminPrincipal() || $this->isAccountPrincipal()) {
            return false;
        }

        if (! $this->hasPageUrl('consultas-sugerencias')) {
            return false;
        }

        $email = strtolower(trim((string) $this->email));
        if ($email === '') {
            return false;
        }

        $principalId = static::whereRaw('LOWER(email) = ?', [$email])->min('id');
        if ($principalId === null || (int) $principalId === (int) $this->id) {
            return false;
        }

        $principal = static::find($principalId);

        return $principal !== null && $principal->isAdmin();
    }

    /**
     * Permiso real del usuario: la pagina es la unidad de permiso del sistema
     * (manda el menu), asi que se busca tanto en lo que se le asigno a el como
     * en la plantilla de su tipo de usuario.
     */
    public function hasPageUrl(string ...$urls): bool
    {
        $urls = array_filter($urls);

        if ($urls === []) {
            return false;
        }

        // El Admin omite cualquier validación puntual: acceso total.
        if ($this->isAdmin()) {
            return true;
        }

        if ($this->pages()->whereIn('pages.url', $urls)->exists()) {
            return true;
        }

        // Sin tipo de usuario no hay plantilla de permisos que heredar:
        // sin este guard, $this->typeUser->assignedPages() lanza
        // "Attempt to read property on null" (500) para usuarios con
        // type_user_id nulo y sin paginas asignadas directo.
        if (! $this->typeUser) {
            return false;
        }

        return $this->typeUser
            ->assignedPages()
            ->whereIn('pages.url', $urls)
            ->exists();
    }

    public function addresses()
    {
        return $this->hasMany(Address::class);
    }

    public function primaryAddress()
    {
        return $this->hasOne(Address::class)
            ->wherePrimary()
            ->orderBy('sort_order')
            ->orderBy('id');
    }

    public function provider()
    {
        return $this->hasOne(Provider::class);
    }

    public function orders()
    {
        return $this->hasMany(Order::class)->latest();
    }

    public function serviceOrders()
    {
        return $this->hasMany(ServiceOrder::class, 'customer_id')->latest();
    }

    public function marketingLogs()
    {
        return $this->hasMany(MarketingLog::class);
    }

    public function favorites()
    {
        return $this->hasMany(Favorite::class);
    }

    public function driverWallet()
    {
        return $this->hasOne(DriverWallet::class);
    }

    public function deliveries()
    {
        return $this->hasMany(Order::class, 'driver_id')->latest();
    }

    public function walletTransactions()
    {
        return $this->hasMany(WalletTransaction::class)->latest();
    }

    public function providerDrivers()
    {
        return $this->hasMany(ProviderDriver::class);
    }

    public function membershipSubscription()
    {
        return $this->hasOne(MembershipSubscription::class);
    }

    public function payoutAccounts()
    {
        return $this->hasMany(PayoutAccount::class)->latest();
    }

    public function pushTokens()
    {
        return $this->hasMany(PushToken::class);
    }

    public function userNotifications()
    {
        return $this->hasMany(UserNotification::class)->latest();
    }
}
