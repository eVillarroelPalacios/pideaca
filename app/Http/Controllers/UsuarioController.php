<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;
use App\Models\User;
use App\Models\Address;
use App\Models\DriverWallet;
use App\Models\DriverWithdrawalRequest;
use App\Models\Provider;
use App\Models\ProviderImage;
use App\Models\ProviderService;
use App\Models\ServiceType;
use App\Models\Page;
use App\Models\UserStatus;
use App\Services\DriverWalletService;
use Illuminate\Validation\ValidationException;

class UsuarioController extends Controller
{
    private function requireAuth()
    {
        if (!Auth::check()) {
            return response()->json(['error' => 'No autenticado'], 401);
        }
        return null;
    }

    private function loadFull(User $user)
    {
        $loaded = $user->load([
            'status',
            'typeUser',
            'addresses.country',
            'addresses.province',
            'addresses.region',
            'primaryAddress.country',
            'primaryAddress.province',
            'primaryAddress.region',
            'provider.category',
            'provider.images',
            'pages.module',
        ]);

        return $this->applyAccountFallbacks($loaded);
    }

    private function userJson(User $user)
    {
        return response()->json($this->loadFull($user));
    }

    public function index()
    {
        if ($this->requireAuth()) return $this->requireAuth();

        $users = User::with([
            'status',
            'typeUser',
            'pages.module',
            'addresses.country',
            'addresses.province',
            'addresses.region',
            'primaryAddress.country',
            'primaryAddress.province',
            'primaryAddress.region',
            'provider.category',
            'provider.images',
        ])->orderBy('name')->get();

        foreach ($users as $user) {
            $this->applyAccountFallbacks($user);
        }

        return response()->json($users);
    }

    public function show(User $user)
    {
        if ($this->requireAuth()) return $this->requireAuth();

        return $this->userJson($user);
    }

    public function store(Request $request)
    {
        if ($this->requireAuth()) return $this->requireAuth();

        $data = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255',
            'password' => 'required|string|min:4|confirmed',
            'user_status_id' => 'nullable|integer|exists:user_statuses,id',
            'type_user_id' => 'nullable|integer|exists:type_users,id',
        ]);

        $email = strtolower(trim($data['email']));

        $accountTotal = User::whereRaw('LOWER(email) = ?', [$email])->count();
        if ($accountTotal > 0 && ($accountTotal - 1) >= 3) {
            return response()->json([
                'success' => false,
                'message' => 'Este usuario principal ya tiene el máximo de 3 usuarios secundarios.',
            ], 422);
        }

        $statusId = $data['user_status_id'] ?? UserStatus::whereRaw('LOWER(status) = ?', ['activo'])->value('id');
        $typeId = $data['type_user_id'] ?? User::whereRaw('LOWER(email) = ?', [$email])->orderBy('id')->value('type_user_id');

        $user = DB::transaction(function () use ($data, $email, $statusId, $typeId) {
            return User::create([
                'name' => $data['name'],
                'email' => $email,
                'password' => Hash::make($data['password']),
                'user_status_id' => $statusId,
                'type_user_id' => $typeId,
            ]);
        });

        // El secundario nace con las páginas directas del principal: es lo que
        // alimenta su navbar (solo páginas asignadas, sin herencias implícitas).
        $principalId = User::whereRaw('LOWER(email) = ?', [$email])->where('id', '!=', $user->id)->min('id');
        $principal = $principalId ? User::whereKey($principalId)->first() : null;
        if ($principal) {
            $inherited = $principal->pages()->pluck('pages.id')->all() ?? [];
            if ($inherited !== []) {
                $user->pages()->syncWithoutDetaching($inherited);
            }
            // Misma bandeja ya verificada: hereda la activación del principal.
            // Sin esto el secundario nunca puede iniciar sesión directa.
            if ($principal->email_verified_at !== null && $user->email_verified_at === null) {
                $user->email_verified_at = $principal->email_verified_at;
                $user->save();
            }
        }

        return response()->json([
            'success' => true,
            'message' => 'Usuario creado correctamente.',
            'user' => $this->loadFull($user),
        ]);
    }

    public function update(Request $request, User $user)
    {
        if ($this->requireAuth()) return $this->requireAuth();

        $request->validate([
            'name' => 'sometimes|required|string|max:255',
            'email' => 'sometimes|required|email|max:255',
            'password' => 'nullable|string|min:4',
            'user_status_id' => 'nullable|integer|exists:user_statuses,id',
            'type_user_id' => 'nullable|integer|exists:type_users,id',
            'email_verified' => 'nullable|boolean',
        ]);

        // Update parcial: solo viajan los campos presentes (la edición
        // completa manda todo igual que antes; el cambio de clave en modo
        // gestionado manda solo password y ya no se rompe ni pisa nada).
        $data = [];
        foreach (['name', 'email', 'user_status_id', 'type_user_id'] as $field) {
            if ($request->has($field)) {
                $data[$field] = $request->input($field);
            }
        }

        if ($request->filled('password')) {
            $data['password'] = Hash::make($request->password);
        }

        if ($request->has('email_verified')) {
            $data['email_verified_at'] = $request->boolean('email_verified') ? now() : null;
        }

        $user->fill($data);
        $user->save();

        return response()->json([
            'success' => true,
            'message' => 'Usuario actualizado correctamente.',
            'user' => $this->loadFull($user),
        ]);
    }

    public function updateProvider(Request $request, User $user)
    {
        if ($this->requireAuth()) return $this->requireAuth();

        $request->validate([
            'business_name' => 'required|string|max:255',
            'description' => 'nullable|string|max:1000',
            'phone' => 'nullable|string|max:30',
            'whatsapp' => 'nullable|string|max:30',
            'zone' => 'nullable|string|max:255',
            'promo' => 'nullable|string|max:500',
            'hours' => 'nullable|array',
            'category_id' => 'nullable|integer|exists:groups,id',
            'is_active' => 'nullable|boolean',
            'delivery_fee_mode' => 'nullable|string|in:global,flat,distance',
            'delivery_fee_flat' => 'nullable|numeric|min:0|max:999999',
            'delivery_fee_base' => 'nullable|numeric|min:0|max:999999',
            'delivery_fee_per_km' => 'nullable|numeric|min:0|max:999999',
            'delivery_fee_min' => 'nullable|numeric|min:0|max:999999',
            'delivery_fee_max' => 'nullable|numeric|min:0|max:999999',
        ]);

        $data = [
            'business_name' => $request->business_name,
            'description' => $request->description,
            'phone' => $request->phone,
            'whatsapp' => $request->whatsapp,
            'zone' => $request->zone,
            'promo' => $request->promo,
            'hours' => $request->input('hours'),
            'is_active' => (bool) $request->input('is_active', true),
        ];
        if ($request->has('category_id')) {
            $data['category_id'] = $request->category_id;
        }

        $provider = $user->provider ?: $this->resolveAccountProvider($user);
        if ($provider) {
            $provider->update($data);

            // Paridad con el panel del comercio: el admin también puede
            // configurar la tarifa de envío, solo si viene en el request.
            if ($request->hasAny([
                'delivery_fee_mode',
                'delivery_fee_flat',
                'delivery_fee_base',
                'delivery_fee_per_km',
                'delivery_fee_min',
                'delivery_fee_max',
            ])) {
                $provider->update([
                    'delivery_fee_mode' => $request->input('delivery_fee_mode', $provider->delivery_fee_mode ?? 'global'),
                    'delivery_fee_flat' => $request->has('delivery_fee_flat') ? (float) $request->input('delivery_fee_flat') : (float) ($provider->delivery_fee_flat ?? 0),
                    'delivery_fee_base' => $request->has('delivery_fee_base') ? (float) $request->input('delivery_fee_base') : (float) ($provider->delivery_fee_base ?? 0),
                    'delivery_fee_per_km' => $request->has('delivery_fee_per_km') ? (float) $request->input('delivery_fee_per_km') : (float) ($provider->delivery_fee_per_km ?? 0),
                    'delivery_fee_min' => $request->has('delivery_fee_min') ? (float) $request->input('delivery_fee_min') : (float) ($provider->delivery_fee_min ?? 0),
                    'delivery_fee_max' => $request->has('delivery_fee_max') ? (float) $request->input('delivery_fee_max') : (float) ($provider->delivery_fee_max ?? 0),
                ]);
            }
        } else {
            $data['user_id'] = $user->id;
            if ($request->hasAny([
                'delivery_fee_mode',
                'delivery_fee_flat',
                'delivery_fee_base',
                'delivery_fee_per_km',
                'delivery_fee_min',
                'delivery_fee_max',
            ])) {
                $data['delivery_fee_mode'] = $request->input('delivery_fee_mode', 'global');
                $data['delivery_fee_flat'] = (float) $request->input('delivery_fee_flat', 0);
                $data['delivery_fee_base'] = (float) $request->input('delivery_fee_base', 0);
                $data['delivery_fee_per_km'] = (float) $request->input('delivery_fee_per_km', 0);
                $data['delivery_fee_min'] = (float) $request->input('delivery_fee_min', 0);
                $data['delivery_fee_max'] = (float) $request->input('delivery_fee_max', 0);
            }
            $provider = Provider::create($data);
        }

        return response()->json([
            'success' => true,
            'message' => 'Negocio actualizado correctamente.',
            'provider' => $provider->load('category'),
            'user' => $this->loadFull($user),
        ]);
    }

    public function storeAddress(Request $request, User $user)
    {
        if ($this->requireAuth()) return $this->requireAuth();

        $request->validate([
            'country_id' => 'required|exists:countries,id',
            'province_id' => 'nullable|exists:regions,id',
            'street' => 'nullable|string|max:255',
            'number' => 'nullable|string|max:20',
            'floor_apartment' => 'nullable|string|max:50',
            'postal_code' => 'nullable|string|max:20',
            'notes' => 'nullable|string|max:500',
            'is_primary' => 'nullable|boolean',
        ]);

        $owner = $user;
        if (!$user->addresses()->exists()) {
            $principal = $this->resolveAccountPrincipal($user);
            if ($principal && (int) $principal->id !== (int) $user->id) {
                $owner = $principal;
            }
        }

        $isPrimary = (bool) $request->input('is_primary', false);
        if ($isPrimary) {
            Address::where('user_id', $owner->id)->update(['is_primary' => false]);
        }

        $owner->addresses()->create([
            'country_id' => $request->country_id,
            'province_id' => $request->province_id,
            'street' => $request->street,
            'number' => $request->number,
            'floor_apartment' => $request->floor_apartment,
            'postal_code' => $request->postal_code,
            'notes' => $request->notes,
            'is_primary' => $isPrimary,
        ]);

        if (!$owner->addresses()->where('is_primary', true)->exists()) {
            $first = $owner->addresses()->orderBy('id')->first();
            if ($first) $first->update(['is_primary' => true]);
        }

        return response()->json([
            'success' => true,
            'message' => 'Dirección creada correctamente.',
            'user' => $this->loadFull($user),
        ]);
    }

    public function updateAddress(Request $request, User $user, Address $address)
    {
        if ($this->requireAuth()) return $this->requireAuth();

        if (!$this->canManageAddress($user, $address)) {
            return response()->json(['success' => false, 'message' => 'Dirección no encontrada.'], 404);
        }

        $request->validate([
            'country_id' => 'required|exists:countries,id',
            'province_id' => 'nullable|exists:regions,id',
            'street' => 'nullable|string|max:255',
            'number' => 'nullable|string|max:20',
            'floor_apartment' => 'nullable|string|max:50',
            'postal_code' => 'nullable|string|max:20',
            'notes' => 'nullable|string|max:500',
            'is_primary' => 'nullable|boolean',
        ]);

        $isPrimary = (bool) $request->input('is_primary', false);
        if ($isPrimary) {
            Address::where('user_id', $address->user_id)->where('id', '!=', $address->id)->update(['is_primary' => false]);
        }

        $address->update([
            'country_id' => $request->country_id,
            'province_id' => $request->province_id,
            'street' => $request->street,
            'number' => $request->number,
            'floor_apartment' => $request->floor_apartment,
            'postal_code' => $request->postal_code,
            'notes' => $request->notes,
            'is_primary' => $isPrimary,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Dirección actualizada correctamente.',
            'user' => $this->loadFull($user),
        ]);
    }

    public function destroyAddress(User $user, Address $address)
    {
        if ($this->requireAuth()) return $this->requireAuth();

        if (!$this->canManageAddress($user, $address)) {
            return response()->json(['success' => false, 'message' => 'Dirección no encontrada.'], 404);
        }

        $ownerId = $address->user_id;
        $wasPrimary = $address->is_primary;
        $address->delete();

        if ($wasPrimary) {
            $first = Address::where('user_id', $ownerId)->orderBy('id')->first();
            if ($first) $first->update(['is_primary' => true]);
        }

        return response()->json([
            'success' => true,
            'message' => 'Dirección eliminada correctamente.',
            'user' => $this->loadFull($user),
        ]);
    }

    public function storeImage(Request $request, User $user)
    {
        if ($this->requireAuth()) return $this->requireAuth();

        if (!$user->canAdvertise()) {
            return response()->json([
                'success' => false,
                'message' => 'La publicidad está disponible solo para usuarios Prestador con estado Activo o Prueba.',
            ], 403);
        }

        $provider = $user->provider ?: $this->resolveAccountProvider($user);
        if (!$provider) {
            return response()->json(['success' => false, 'message' => 'Primero creá el negocio del usuario.'], 400);
        }

        $request->validate([
            'image' => 'required|image|mimes:jpg,jpeg,png|max:5120',
        ]);

        $file = $request->file('image');
        $ext = strtolower($file->getClientOriginalExtension());
        $filename = 'provider_' . $provider->id . '.' . $ext;
        $destDir = public_path('images/publicidad');
        if (!is_dir($destDir)) {
            mkdir($destDir, 0755, true);
        }

        $oldPath = $destDir . '/' . $filename;
        if (file_exists($oldPath)) {
            unlink($oldPath);
        }

        $file->move($destDir, $filename);
        $this->resizeImage($destDir . '/' . $filename, $ext, 200);

        ProviderImage::where('provider_id', $provider->id)
            ->where('image_type', 'publicidad')
            ->delete();

        $image = ProviderImage::create([
            'provider_id' => $provider->id,
            'image_path' => $filename,
            'image_type' => 'publicidad',
            'is_primary' => true,
            'sort_order' => 1,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Publicidad subida correctamente.',
            'image' => $image,
            'user' => $this->loadFull($user),
        ]);
    }

    public function destroyImage(User $user, ProviderImage $image)
    {
        if ($this->requireAuth()) return $this->requireAuth();

        $provider = $user->provider ?: $this->resolveAccountProvider($user);
        if (!$provider || $image->provider_id !== $provider->id) {
            return response()->json(['success' => false, 'message' => 'Imagen no encontrada.'], 404);
        }

        $fullPath = public_path('images/publicidad/' . $image->image_path);
        if (file_exists($fullPath)) {
            unlink($fullPath);
        }

        $image->delete();

        return response()->json([
            'success' => true,
            'message' => 'Imagen eliminada correctamente.',
            'user' => $this->loadFull($user),
        ]);
    }

    private function resizeImage(string $path, string $ext, int $maxWidth)
    {
        $info = @getimagesize($path);
        if (!$info) return;

        $origW = $info[0];
        $origH = $info[1];
        if ($origW <= $maxWidth) return;

        $newW = $maxWidth;
        $newH = (int) round($origH * ($maxWidth / $origW));

        $src = match ($ext) {
            'jpg', 'jpeg' => imagecreatefromjpeg($path),
            'png' => imagecreatefrompng($path),
            default => null,
        };
        if (!$src) return;

        $dst = imagecreatetruecolor($newW, $newH);
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $newW, $newH, $origW, $origH);

        match ($ext) {
            'jpg', 'jpeg' => imagejpeg($dst, $path, 85),
            'png' => imagepng($dst, $path, 6),
        };

        imagedestroy($src);
        imagedestroy($dst);
    }

    public function destroy(User $user)
    {
        if ($this->requireAuth()) return $this->requireAuth();

        if ($user->id === Auth::id()) {
            return response()->json([
                'success' => false,
                'message' => 'No puedes inactivar tu propia cuenta.',
            ]);
        }

        $status = UserStatus::whereRaw('LOWER(status) IN (?, ?)', ['inactivo', 'inactive'])->first();
        if (!$status) {
            $status = UserStatus::create(['status' => 'Inactivo']);
        }

        DB::transaction(function () use ($user, $status) {
            $user->user_status_id = $status->id;
            $user->save();
            $user->pages()->detach();
        });

        return response()->json([
            'success' => true,
            'message' => 'Usuario inactivado correctamente.',
        ]);
    }

    private function isPrincipalAccountUser(User $user): bool
    {
        $email = (string) $user->email;
        if ($email === '') {
            return true;
        }

        $minId = User::whereRaw('LOWER(email) = ?', [strtolower($email)])->min('id');

        return (int) $user->id === (int) $minId;
    }

    private function applyPageToAccount(User $user, Page $page, bool $attach): int
    {
        $accountUsers = User::whereRaw('LOWER(email) = ?', [strtolower((string) $user->email)])->get();

        foreach ($accountUsers as $accountUser) {
            if ($attach) {
                $accountUser->pages()->syncWithoutDetaching([$page->id]);
            } else {
                $accountUser->pages()->detach($page->id);
            }
        }

        return $accountUsers->count();
    }

    public function attachPage(User $user, Page $page)
    {
        if ($this->requireAuth()) return $this->requireAuth();

        $user->pages()->syncWithoutDetaching([$page->id]);

        return response()->json([
            'success' => true,
            'message' => 'Página agregada al usuario.',
            'page_id' => $page->id,
            'cascaded' => false,
            'user' => $this->loadFull($user),
        ]);
    }

    public function detachPage(User $user, Page $page)
    {
        if ($this->requireAuth()) return $this->requireAuth();

        $cascaded = $this->isPrincipalAccountUser($user);

        if ($cascaded) {
            $count = $this->applyPageToAccount($user, $page, false);
            $message = $count > 1
                ? 'Página quitada del usuario principal y de ' . ($count - 1) . ' usuario(s) de la cuenta.'
                : 'Página quitada del usuario.';
        } else {
            $user->pages()->detach($page->id);
            $message = 'Página quitada del usuario.';
        }

        return response()->json([
            'success' => true,
            'message' => $message,
            'page_id' => $page->id,
            'cascaded' => $cascaded,
            'user' => $this->loadFull($user),
        ]);
    }

    private function resolveAccountPrincipal(User $user): ?User
    {
        $email = (string) $user->email;
        if ($email === '') {
            return null;
        }

        $principalId = User::whereRaw('LOWER(email) = ?', [strtolower($email)])->min('id');
        if (!$principalId) {
            return null;
        }

        if ((int) $principalId === (int) $user->id) {
            return $user;
        }

        return User::find($principalId);
    }

    private function applyAccountFallbacks(User $user): User
    {
        $principal = $this->resolveAccountPrincipal($user);
        $isShared = $principal && (int) $principal->id !== (int) $user->id;

        if ($user->provider) {
            $user->provider->loadMissing(['category', 'images']);
        } elseif ($isShared && $principal->provider) {
            $provider = $principal->provider;
            $provider->load(['category', 'images']);
            $user->setRelation('provider', $provider);
            $user->setAttribute('provider_shared', true);
        }

        $hasAddresses = $user->relationLoaded('addresses') && $user->addresses->isNotEmpty();
        if (!$hasAddresses && $isShared) {
            $principal->loadMissing([
                'addresses.country',
                'addresses.province',
                'addresses.region',
                'primaryAddress.country',
                'primaryAddress.province',
                'primaryAddress.region',
            ]);
            if ($principal->addresses->isNotEmpty()) {
                $user->setRelation('addresses', $principal->addresses);
                $user->setAttribute('addresses_shared', true);
            }
            if ($principal->primaryAddress) {
                $user->setRelation('primaryAddress', $principal->primaryAddress);
                $user->setAttribute('primary_address_shared', true);
            }
        } elseif (!$user->primary_address && $isShared) {
            $principal->loadMissing([
                'primaryAddress.country',
                'primaryAddress.province',
                'primaryAddress.region',
            ]);
            if ($principal->primaryAddress) {
                $user->setRelation('primaryAddress', $principal->primaryAddress);
                $user->setAttribute('primary_address_shared', true);
            }
        }

        if (!$user->status && $isShared) {
            $principal->loadMissing('status');
            if ($principal->status) {
                $user->setRelation('status', $principal->status);
            }
        }

        if (!$user->typeUser && $isShared) {
            $principal->loadMissing('typeUser');
            if ($principal->typeUser) {
                $user->setRelation('typeUser', $principal->typeUser);
            }
        }

        return $user;
    }

    private function resolveAccountProvider(User $user): ?Provider
    {
        if ($user->provider) {
            return $user->provider;
        }

        $principal = $this->resolveAccountPrincipal($user);
        if (!$principal || (int) $principal->id === (int) $user->id) {
            return null;
        }

        return $principal->provider;
    }

    private function canManageAddress(User $user, Address $address): bool
    {
        if ($address->user_id === $user->id) {
            return true;
        }

        $principal = $this->resolveAccountPrincipal($user);

        return $principal && $address->user_id === $principal->id;
    }

    private function resolveProviderForSubgroups(User $user): ?Provider
    {
        return $this->resolveAccountProvider($user);
    }

    public function subgroups(User $user)
    {
        if ($this->requireAuth()) return $this->requireAuth();

        $groups = \App\Models\Group::with(['subgroups' => function ($q) {
            $q->orderBy('description');
        }])->orderBy('description')->get();

        $provider = $this->resolveProviderForSubgroups($user);
        $selected = [];
        if ($provider) {
            $selected = $provider->subgroups()->pluck('sub_groups.id')->toArray();
        }

        return response()->json([
            'success' => true,
            'groups' => $groups,
            'selected' => $selected,
            'has_provider' => (bool) $provider,
        ]);
    }

    public function toggleSubgroup(Request $request, User $user)
    {
        if ($this->requireAuth()) return $this->requireAuth();

        $provider = $this->resolveProviderForSubgroups($user);
        if (!$provider) {
            return response()->json(['success' => false, 'message' => 'Este usuario no tiene negocio. Creá el negocio para asignar categorías.'], 400);
        }

        $request->validate([
            'subgroup_id' => 'required|exists:sub_groups,id',
        ]);

        $subgroupId = $request->input('subgroup_id');
        $subgroup = \App\Models\SubGroup::with('group.module')->find($subgroupId);
        $wasHogar = \App\Support\ServiceTypeDefaults::isHogarProvider($provider);
        $exists = $provider->subgroups()->where('subgroup_id', $subgroupId)->exists();

        if ($exists) {
            $provider->subgroups()->detach($subgroupId);
            $message = 'Subgrupo removido correctamente.';
        } else {
            $provider->subgroups()->attach($subgroupId);
            $message = 'Subgrupo agregado correctamente.';

            // Prestador de Hogar: al tildar su primera categoria de Hogar,
            // los tipos de servicio canonicos quedan activados de una.
            $becomesHogar = (! $wasHogar) && \App\Support\ServiceTypeDefaults::isHogarGroup($subgroup?->group);
            if ($becomesHogar) {
                \App\Support\ServiceTypeDefaults::apply($provider);
            }
        }

        return response()->json([
            'success' => true,
            'message' => $message,
            'selected' => $provider->subgroups()->pluck('sub_groups.id')->toArray(),
        ]);
    }

    private function resolveServiceProvider(User $user): ?Provider
    {
        return $this->resolveAccountProvider($user);
    }

    public function services(User $user)
    {
        if ($this->requireAuth()) return $this->requireAuth();

        $provider = $this->resolveServiceProvider($user);

        return response()->json([
            'success' => true,
            'services' => $provider ? $provider->services()->orderBy('sort_order')->get() : [],
        ]);
    }

    public function storeService(Request $request, User $user)
    {
        if ($this->requireAuth()) return $this->requireAuth();

        $provider = $this->resolveServiceProvider($user);
        if (!$provider) {
            return response()->json(['success' => false, 'message' => 'Este usuario no tiene negocio. Creá el negocio para agregar servicios.'], 400);
        }

        $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string|max:500',
        ]);

        $maxOrder = ProviderService::where('provider_id', $provider->id)->max('sort_order');

        $service = ProviderService::create([
            'provider_id' => $provider->id,
            'name' => $request->name,
            'description' => $request->description,
            'sort_order' => ($maxOrder ?? 0) + 1,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Servicio agregado correctamente.',
            'service' => $service,
        ]);
    }

    public function updateService(Request $request, User $user, ProviderService $service)
    {
        if ($this->requireAuth()) return $this->requireAuth();

        $provider = $this->resolveServiceProvider($user);
        if (!$provider || $service->provider_id !== $provider->id) {
            return response()->json(['success' => false, 'message' => 'Servicio no encontrado.'], 404);
        }

        $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string|max:500',
        ]);

        $service->update([
            'name' => $request->name,
            'description' => $request->input('description', $service->description),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Servicio actualizado correctamente.',
            'service' => $service,
        ]);
    }

    public function destroyService(User $user, ProviderService $service)
    {
        if ($this->requireAuth()) return $this->requireAuth();

        $provider = $this->resolveServiceProvider($user);
        if (!$provider || $service->provider_id !== $provider->id) {
            return response()->json(['success' => false, 'message' => 'Servicio no encontrado.'], 404);
        }

        $service->delete();

        return response()->json([
            'success' => true,
            'message' => 'Servicio eliminado correctamente.',
        ]);
    }

    public function serviceTypes(User $user)
    {
        if ($this->requireAuth()) return $this->requireAuth();

        $types = ServiceType::where('is_active', true)
            ->orderBy('sort_order')
            ->get(['id', 'code', 'name', 'description']);

        $provider = $this->resolveServiceProvider($user);
        $selected = $provider ? $provider->serviceTypes()->pluck('service_types.id')->all() : [];

        return response()->json([
            'success' => true,
            'service_types' => $types,
            'selected' => $selected,
        ]);
    }

    public function toggleServiceType(Request $request, User $user)
    {
        if ($this->requireAuth()) return $this->requireAuth();

        $request->validate([
            'service_type_id' => 'required|exists:service_types,id',
        ]);

        $owner = $this->resolveAccountPrincipal($user) ?? $user;
        $provider = $owner->provider;

        if (! $provider) {
            $provider = Provider::create([
                'user_id' => $owner->id,
                'business_name' => trim((string) $owner->name) !== '' ? trim((string) $owner->name) : 'Mi negocio',
                'is_active' => true,
            ]);
        }

        $serviceTypeId = $request->input('service_type_id');
        $exists = $provider->serviceTypes()->where('service_type_id', $serviceTypeId)->exists();

        if ($exists) {
            $provider->serviceTypes()->detach($serviceTypeId);
            $message = 'Tipo de servicio removido correctamente.';
        } else {
            $provider->serviceTypes()->attach($serviceTypeId);
            $message = 'Tipo de servicio agregado correctamente.';
        }

        return response()->json([
            'success' => true,
            'message' => $message,
            'selected' => $provider->serviceTypes()->pluck('service_types.id')->all(),
        ]);
    }

    /**
     * Solicitudes de retiro pendientes de todos los repartidores.
     * GET /admin/withdrawals
     */
    public function pendingWithdrawals()
    {
        if ($this->requireAuth()) return $this->requireAuth();

        if (! Auth::user()->hasPageUrl('usuarios')) {
            return response()->json(['success' => false, 'message' => 'No tenés permisos para administrar retiros.'], 403);
        }

        $requests = DriverWithdrawalRequest::with('user:id,name,email')
            ->where('status', DriverWithdrawalRequest::STATUS_PENDING)
            ->latest()
            ->get()
            ->map(fn (DriverWithdrawalRequest $withdrawal) => $this->withdrawalPayload($withdrawal));

        return response()->json([
            'success' => true,
            'withdrawals' => $requests,
        ]);
    }

    /**
     * Historial de retiros de un usuario + saldo actual.
     * GET /admin/users/{user}/withdrawals
     */
    public function withdrawals(User $user)
    {
        if ($this->requireAuth()) return $this->requireAuth();

        if (! Auth::user()->hasPageUrl('usuarios')) {
            return response()->json(['success' => false, 'message' => 'No tenés permisos para administrar retiros.'], 403);
        }

        $wallet = DriverWallet::where('user_id', $user->id)->first();

        $requests = DriverWithdrawalRequest::with('user:id,name,email')
            ->where('user_id', $user->id)
            ->latest()
            ->limit(100)
            ->get()
            ->map(fn (DriverWithdrawalRequest $withdrawal) => $this->withdrawalPayload($withdrawal));

        return response()->json([
            'success' => true,
            'balance' => (float) ($wallet->balance ?? 0),
            'withdrawals' => $requests,
        ]);
    }

    /**
     * Aprueba un retiro. El saldo ya fue descontado al solicitarlo.
     * POST /admin/withdrawals/{withdrawal}/approve
     */
    public function approveWithdrawal(DriverWithdrawalRequest $withdrawal, DriverWalletService $walletService)
    {
        if ($this->requireAuth()) return $this->requireAuth();

        if (! Auth::user()->hasPageUrl('usuarios')) {
            return response()->json(['success' => false, 'message' => 'No tenés permisos para administrar retiros.'], 403);
        }

        try {
            $approved = $walletService->approve($withdrawal, Auth::user());
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => collect($e->errors())->flatten()->first() ?: 'No se pudo aprobar el retiro.',
            ], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Retiro aprobado correctamente.',
            'withdrawal' => $this->withdrawalPayload($approved),
        ]);
    }

    /**
     * Rechaza un retiro y devuelve el monto a la billetera del repartidor.
     * POST /admin/withdrawals/{withdrawal}/reject
     */
    public function rejectWithdrawal(Request $request, DriverWithdrawalRequest $withdrawal, DriverWalletService $walletService)
    {
        if ($this->requireAuth()) return $this->requireAuth();

        if (! Auth::user()->hasPageUrl('usuarios')) {
            return response()->json(['success' => false, 'message' => 'No tenés permisos para administrar retiros.'], 403);
        }

        $data = $request->validate([
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $rejected = $walletService->reject($withdrawal, Auth::user(), $data['reason'] ?? null);
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => collect($e->errors())->flatten()->first() ?: 'No se pudo rechazar el retiro.',
            ], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Retiro rechazado. El monto volvió a la billetera del repartidor.',
            'withdrawal' => $this->withdrawalPayload($rejected),
        ]);
    }

    private function withdrawalPayload(DriverWithdrawalRequest $withdrawal): array
    {
        return [
            'id' => $withdrawal->id,
            'user_id' => $withdrawal->user_id,
            'user' => $withdrawal->relationLoaded('user') && $withdrawal->user ? [
                'id' => $withdrawal->user->id,
                'name' => $withdrawal->user->name,
                'email' => $withdrawal->user->email,
            ] : null,
            'amount' => (float) $withdrawal->amount,
            'status' => $withdrawal->status,
            'method' => $withdrawal->method,
            'reference' => $withdrawal->reference,
            'notes' => $withdrawal->notes,
            'created_at' => $withdrawal->created_at?->toIso8601String(),
            'reviewed_at' => $withdrawal->reviewed_at?->toIso8601String(),
        ];
    }
}
