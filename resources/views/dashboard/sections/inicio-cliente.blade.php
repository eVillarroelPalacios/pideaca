@php
    // Pantalla inicial solo para Cliente (sin página en base: se incluye
    // directo y se abre por defecto para ese rol). Las tarjetas solo
    // llevan a ventanas que el usuario realmente tiene.
    $inicioModulos = $modules ?? collect();
    $inicioUrls = $inicioModulos->flatMap(function ($m) { return $m->pages; })->pluck('url')->all();
    $inicioComercios = in_array('comercios', $inicioUrls, true);
    $inicioSolicitudes = in_array('solicitar-servicio', $inicioUrls, true);
    $inicioPedidos = in_array('mis-pedidos', $inicioUrls, true);
    $inicioMisServicios = in_array('mis-servicios', $inicioUrls, true);
    $inicioNombre = strtok(trim((string) ($user->name ?? '')), ' ') ?: 'Hola';
@endphp
<section id="dash-inicio-cliente" class="dash-section" style="display:none;max-width:1200px;margin:24px auto;padding:0 20px;">
    <div style="background:linear-gradient(180deg,#0c2a4d 0%,#071a30 100%);border-radius:8px;padding:28px 24px;color:#ffffff;margin-bottom:16px;">
        <h2 style="font-size:22px;font-weight:800;margin:0 0 6px;">Hola, {{ $inicioNombre }} 👋 ¿qué querés hacer hoy?</h2>
        <p style="font-size:14px;color:rgba(255,255,255,0.8);margin:0;">Elegí una opción y te llevamos directo, sin vueltas.</p>
    </div>
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:16px;margin-bottom:16px;">
        @if($inicioComercios)
        <button type="button" onclick="showDashSection('comercios')" style="background:#ffffff;border:2px solid #ea580c;border-radius:8px;padding:24px 20px;cursor:pointer;text-align:left;">
            <div style="margin-bottom:10px;line-height:0;">
                <svg width="48" height="48" viewBox="0 0 48 48" fill="none" aria-hidden="true">
                    <rect x="10" y="18" width="28" height="24" rx="1" fill="#ffffff" stroke="#0c2a4d" stroke-width="2.5"/>
                    <rect x="13" y="24" width="6" height="6" fill="#7fb8ec" stroke="#0c2a4d" stroke-width="2"/>
                    <rect x="30" y="24" width="6" height="6" fill="#7fb8ec" stroke="#0c2a4d" stroke-width="2"/>
                    <rect x="21" y="29" width="7" height="13" fill="#7fb8ec" stroke="#0c2a4d" stroke-width="2"/>
                    <rect x="8" y="8" width="32" height="10" rx="1" fill="#ffffff" stroke="#0c2a4d" stroke-width="2.5"/>
                    <rect x="13" y="8" width="4" height="10" fill="#ea580c"/>
                    <rect x="21" y="8" width="4" height="10" fill="#ea580c"/>
                    <rect x="29" y="8" width="4" height="10" fill="#ea580c"/>
                    <circle cx="12" cy="18" r="2" fill="#ea580c"/>
                    <circle cx="20" cy="18" r="2" fill="#ea580c"/>
                    <circle cx="28" cy="18" r="2" fill="#ea580c"/>
                    <circle cx="36" cy="18" r="2" fill="#ea580c"/>
                </svg>
            </div>
            <div style="font-size:17px;font-weight:800;color:#0c2a4d;margin-bottom:4px;">Pedir comida</div>
            <div style="font-size:13px;color:#6b7280;">Comercios con envío a domicilio</div>
        </button>
        @endif
        @if($inicioSolicitudes)
        <button type="button" onclick="showDashSection('solicitar-servicio')" style="background:#ffffff;border:2px solid #0c2a4d;border-radius:8px;padding:24px 20px;cursor:pointer;text-align:left;">
            <div style="margin-bottom:10px;line-height:0;">
                <svg width="48" height="48" viewBox="0 0 48 48" fill="none" aria-hidden="true">
                    <path d="M6 22 L22 8 L38 22" stroke="#0c2a4d" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"/>
                    <rect x="11" y="22" width="22" height="18" fill="#ffffff" stroke="#0c2a4d" stroke-width="2.5"/>
                    <rect x="19" y="30" width="7" height="10" fill="#ea580c" stroke="#0c2a4d" stroke-width="2"/>
                    <g transform="translate(34 34)">
                        <circle r="6.5" fill="#ffffff" stroke="#ea580c" stroke-width="2.5"/>
                        <g stroke="#ea580c" stroke-width="2.5" stroke-linecap="round">
                            <line x1="0" y1="-9.5" x2="0" y2="-6.5"/>
                            <line x1="0" y1="6.5" x2="0" y2="9.5"/>
                            <line x1="-9.5" y1="0" x2="-6.5" y2="0"/>
                            <line x1="6.5" y1="0" x2="9.5" y2="0"/>
                            <line x1="-6.7" y1="-6.7" x2="-4.6" y2="-4.6"/>
                            <line x1="6.7" y1="-6.7" x2="4.6" y2="-4.6"/>
                            <line x1="-6.7" y1="6.7" x2="-4.6" y2="4.6"/>
                            <line x1="6.7" y1="6.7" x2="4.6" y2="4.6"/>
                        </g>
                        <circle r="2" fill="#ea580c"/>
                    </g>
                </svg>
            </div>
            <div style="font-size:17px;font-weight:800;color:#0c2a4d;margin-bottom:4px;">Necesito un servicio</div>
            <div style="font-size:13px;color:#6b7280;">Plomeros, electricistas y más</div>
        </button>
        @endif
    </div>
    <div style="display:flex;gap:8px;flex-wrap:wrap;">
        @if($inicioPedidos)
        <button type="button" onclick="showDashSection('mis-pedidos')" style="padding:8px 16px;background:#ffffff;border:1px solid #d1d5db;border-radius:9999px;font-size:13px;font-weight:600;color:#0c2a4d;cursor:pointer;">🧾 Mis pedidos</button>
        @endif
        @if($inicioMisServicios)
        <button type="button" onclick="showDashSection('mis-servicios')" style="padding:8px 16px;background:#ffffff;border:1px solid #d1d5db;border-radius:9999px;font-size:13px;font-weight:600;color:#0c2a4d;cursor:pointer;">🛠️ Mis servicios</button>
        @endif
        <button type="button" onclick="openDashHelp()" style="padding:8px 16px;background:#ffffff;border:1px solid #d1d5db;border-radius:9999px;font-size:13px;font-weight:600;color:#0c2a4d;cursor:pointer;">❓ Ayuda</button>
    </div>
</section>
