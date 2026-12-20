{{--
    Cabecera de la sidebar lateral (avatar + nombre + rol + badges de sector).

    Se usa en el panel de perfil ("Datos del Negocio") y en la vista
    "Órdenes y Gestión" para que ambas compartan exactamente el mismo
    encabezado. Variables esperadas:
      $user, $esHogarPanel, $esComercioPanel
      $mostrarManaged (opcional): muestra el aviso "Administrando".
--}}
<div style="padding:16px 20px;border-bottom:1px solid #e2e8f0;">
    <div style="display:flex;align-items:center;gap:10px;">
        <div style="width:38px;height:38px;border-radius:50%;background:#D24C19;color:white;display:flex;align-items:center;justify-content:center;font-size:15px;font-weight:700;flex-shrink:0;">{{ strtoupper(substr($user->name, 0, 1)) }}</div>
        <div style="min-width:0;">
            <div style="font-size:13px;font-weight:600;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">{{ $user->name }}</div>
            <div style="font-size:11px;color:#94a3b8;">{{ $user->typeUser ? $user->typeUser->description : '' }}</div>
        </div>
    </div>
    @if($user->provider && ($esHogarPanel || $esComercioPanel))
    <div style="display:flex;gap:6px;flex-wrap:wrap;margin-top:10px;">
        @if($esHogarPanel)
        <span style="font-size:10px;font-weight:700;padding:2px 8px;border-radius:9999px;background:#fff7ed;border:1px solid #fed7aa;color:#c2410c;">Hogar</span>
        @endif
        @if($esComercioPanel)
        <span style="font-size:10px;font-weight:700;padding:2px 8px;border-radius:9999px;background:#eff6ff;border:1px solid #bfdbfe;color:#1d4ed8;">Comercio</span>
        @endif
    </div>
    @endif
    @if($mostrarManaged ?? false)
    <div id="profile-managed-badge" style="display:none;margin-top:12px;padding:10px 12px;background:#fff7ed;border:1px solid #fdba74;border-radius:4px;">
        <div style="font-size:10px;font-weight:700;color:#9a3412;text-transform:uppercase;letter-spacing:.5px;">Administrando</div>
        <div style="font-size:13px;font-weight:700;color:#0f172a;margin-top:2px;"><span id="profile-managed-name"></span> <span style="font-weight:500;color:#64748b;">(<span id="profile-managed-role"></span>)</span></div>
        <button type="button" onclick="umExitManagedUser()" style="margin-top:8px;background:#fff;border:1px solid #fdba74;color:#D24C19;border-radius:4px;padding:6px 10px;font-size:11px;font-weight:700;cursor:pointer;">Volver a mi cuenta</button>
    </div>
    @endif
</div>
