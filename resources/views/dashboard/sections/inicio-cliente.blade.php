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
    // Categorías por módulo para el dorso de cada tarjeta (sin tocar
    // controladores: se leen los grupos ya disponibles en la vista).
    $icFoodSubs = collect();
    $icHomeSubs = collect();
    foreach (($footerGroups ?? collect()) as $__g) {
        $__mod = strtolower(trim((string) optional($__g->module)->description));
        $__names = $__g->subgroups->pluck('description')->filter()->values();
        if (str_contains($__mod, 'mercado') || str_contains($__mod, 'comercio') || str_contains($__mod, 'gastronom')) {
            $icFoodSubs = $icFoodSubs->concat($__names);
        } elseif (str_contains($__mod, 'hogar') || str_contains($__mod, 'bienestar')) {
            $icHomeSubs = $icHomeSubs->concat($__names);
        }
    }
    $icFoodSubs = $icFoodSubs->unique()->values();
    $icHomeSubs = $icHomeSubs->unique()->values();
    if ($icFoodSubs->isEmpty() || $icHomeSubs->isEmpty()) {
        $__allSubs = collect();
        foreach (($footerGroups ?? collect()) as $__g) {
            $__allSubs = $__allSubs->concat($__g->subgroups->pluck('description'));
        }
        $__allSubs = $__allSubs->filter()->unique()->values();
        if ($icFoodSubs->isEmpty()) $icFoodSubs = $__allSubs;
        if ($icHomeSubs->isEmpty()) $icHomeSubs = $__allSubs;
    }
@endphp
<style>
#dash-inicio-cliente .ic-flip{position:relative;height:100%;min-height:340px;perspective:1000px;cursor:pointer;}
#dash-inicio-cliente .ic-flip-inner{position:relative;width:100%;height:100%;transform-style:preserve-3d;transition:transform .65s cubic-bezier(.4,.2,.2,1);}
#dash-inicio-cliente .ic-flip.flipped .ic-flip-inner{transform:rotateY(180deg);}
#dash-inicio-cliente .ic-flip-face{-webkit-backface-visibility:hidden;backface-visibility:hidden;}
#dash-inicio-cliente .ic-flip-front{position:relative;z-index:2;height:100%;cursor:pointer;transform:translateY(0);transition:box-shadow 0.2s ease,transform 0.2s ease,border-color 0.2s ease;}
#dash-inicio-cliente .ic-avatar{transition:transform 0.2s ease;}
#dash-inicio-cliente .ic-action{transition:background-color 0.2s ease,transform 0.2s ease,color 0.2s ease,border-color 0.2s ease;}
@media (hover: hover){
#dash-inicio-cliente .ic-flip:hover .ic-flip-front{transform:translateY(-4px);box-shadow:0 16px 30px -8px rgba(0,0,0,0.18),0 6px 12px rgba(0,0,0,0.08);border-color:#f97316 !important;}
#dash-inicio-cliente .ic-flip:hover .ic-avatar{transform:scale(1.05);}
#dash-inicio-cliente .ic-flip-front:hover .ic-action,#dash-inicio-cliente .ic-flip:hover .ic-action{background-color:#ffffff !important;color:#D24C19 !important;border-color:#D24C19 !important;transform:translate(2px,-2px);}
}
#dash-inicio-cliente .ic-flip-back{position:absolute;inset:0;transform:rotateY(180deg);background:#ffffff;border:2px solid #ea580c;border-radius:8px;overflow-y:auto;display:flex;flex-direction:column;gap:8px;padding:16px;box-sizing:border-box;}
#dash-inicio-cliente .ic-flip .ic-flip-back{pointer-events:none;}
#dash-inicio-cliente .ic-flip.flipped .ic-flip-back{pointer-events:auto;}
#dash-inicio-cliente .ic-flip.flipped .ic-flip-front{pointer-events:none;}
#dash-inicio-cliente .ic-flip-back::-webkit-scrollbar{width:4px;}
#dash-inicio-cliente .ic-flip-back::-webkit-scrollbar-thumb{background:#fdba74;border-radius:4px;}
#dash-inicio-cliente .ic-chip{display:inline-block;font-size:12px;color:#334155;background:#ffffff;border:1px solid #e5e7eb;border-radius:9999px;padding:5px 11px;}
#dash-inicio-cliente .ic-grid{display:grid;grid-template-columns:repeat(2,1fr);gap:16px;margin-bottom:16px;}
@media (max-width:520px){
#dash-inicio-cliente .ic-grid{gap:10px;}
#dash-inicio-cliente .ic-flip{min-height:250px;}
#dash-inicio-cliente .ic-flip-front{padding:16px 12px !important;}
#dash-inicio-cliente .ic-avatar{width:72px !important;height:72px !important;}
#dash-inicio-cliente .ic-title{font-size:14px !important;margin:6px 0 2px !important;}
#dash-inicio-cliente .ic-sub{font-size:11px !important;}
}
</style>
<section id="dash-inicio-cliente" class="dash-section" style="display:none;max-width:1200px;margin:24px auto;padding:0 20px;">
    <div style="background:linear-gradient(180deg,#0c2a4d 0%,#071a30 100%);border-radius:8px;padding:10px 16px;color:#ffffff;margin-bottom:12px;">
        <h2 style="font-size:18px;font-weight:800;margin:0 0 2px;">Hola, {{ $inicioNombre }} 👋 ¿qué querés hacer hoy?</h2>
        <p style="font-size:13px;color:rgba(255,255,255,0.8);margin:0;">Elegí una opción y te llevamos directo, sin vueltas.</p>
    </div>
    <div class="ic-grid">
        @if($inicioComercios)
        <div class="ic-flip" data-ic-flip>
            <div class="ic-flip-inner">
                <div class="ic-flip-face ic-flip-front" role="button" tabindex="0" data-ic-front aria-label="Pedir comida: ver categorías" style="background:#ffffff;border:2px solid #ea580c;border-radius:8px;padding:24px 20px;text-align:left;height:100%;box-sizing:border-box;display:flex;flex-direction:column;">
                    <div style="display:flex;justify-content:center;margin-bottom:12px;line-height:0;">
                        <span class="ic-avatar" style="display:inline-flex;align-items:center;justify-content:center;width:104px;height:104px;border-radius:50%;background:#fff7ed;border:2px solid #fed7aa;">
                            @include('partials.group-icon', ['description' => 'Comercio & Gastronomía', 'size' => 56, 'color' => '#D24C19'])
                        </span>
                    </div>
                    <div class="ic-title" style="font-size:17px;font-weight:800;color:#0c2a4d;margin:8px 0 4px;">Pedir comida</div>
                    <div class="ic-sub" style="font-size:13px;color:#6b7280;">Comercios con envío a domicilio</div>
                    <div style="display:flex;justify-content:flex-end;margin-top:auto;padding-top:24px;">
                        <span class="ic-action" style="display:inline-flex;align-items:center;justify-content:center;width:38px;height:38px;border-radius:50%;background-color:#D24C19;border:1px solid #D24C19;color:#ffffff;box-shadow:0 4px 10px rgba(210,76,25,0.28);" aria-hidden="true"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><line x1="7" y1="17" x2="17" y2="7"></line><polyline points="7 7 17 7 17 17"></polyline></svg></span>
                    </div>
                </div>
                <div class="ic-flip-face ic-flip-back" aria-label="Categorías de comercio">
                    <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;">
                        <strong style="font-size:13px;color:#0c2a4d;">Categorías · Comercio</strong>
                        <button type="button" data-ic-close aria-label="Volver" style="flex:none;width:28px;height:28px;border-radius:50%;border:1px solid #e5e7eb;background:#fff;color:#0c2a4d;font-size:14px;line-height:1;cursor:pointer;">×</button>
                    </div>
                    <div style="flex:1;overflow-y:auto;display:flex;flex-wrap:wrap;gap:6px;align-content:flex-start;">
                        @forelse($icFoodSubs as $__s)
                            <span class="ic-chip">{{ $__s }}</span>
                        @empty
                            <span style="font-size:12px;color:#94a3b8;">Sin categorías por ahora</span>
                        @endforelse
                    </div>
                    <button type="button" onclick="showDashSection('comercios')" style="background:#D24C19;border:1px solid #D24C19;border-radius:6px;padding:10px 14px;color:#fff;font-size:13px;font-weight:700;cursor:pointer;">Ir a Comercios →</button>
                </div>
            </div>
        </div>
        @endif
        @if($inicioSolicitudes)
        <div class="ic-flip" data-ic-flip>
            <div class="ic-flip-inner">
                <div class="ic-flip-face ic-flip-front" role="button" tabindex="0" data-ic-front aria-label="Necesito un servicio: ver categorías" style="background:#ffffff;border:2px solid #ea580c;border-radius:8px;padding:24px 20px;text-align:left;height:100%;box-sizing:border-box;display:flex;flex-direction:column;">
                    <div style="display:flex;justify-content:center;margin-bottom:12px;line-height:0;">
                        <span class="ic-avatar" style="display:inline-flex;align-items:center;justify-content:center;width:104px;height:104px;border-radius:50%;background:#fff7ed;border:2px solid #fed7aa;">
                            @include('partials.group-icon', ['description' => 'Servicios del Hogar & Bienestar', 'size' => 56, 'color' => '#D24C19'])
                        </span>
                    </div>
                    <div class="ic-title" style="font-size:17px;font-weight:800;color:#0c2a4d;margin:8px 0 4px;">Necesito un servicio</div>
                    <div class="ic-sub" style="font-size:13px;color:#6b7280;">Plomeros, electricistas y más</div>
                    <div style="display:flex;justify-content:flex-end;margin-top:auto;padding-top:24px;">
                        <span class="ic-action" style="display:inline-flex;align-items:center;justify-content:center;width:38px;height:38px;border-radius:50%;background-color:#D24C19;border:1px solid #D24C19;color:#ffffff;box-shadow:0 4px 10px rgba(210,76,25,0.28);" aria-hidden="true"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><line x1="7" y1="17" x2="17" y2="7"></line><polyline points="7 7 17 7 17 17"></polyline></svg></span>
                    </div>
                </div>
                <div class="ic-flip-face ic-flip-back" aria-label="Categorías de hogar">
                    <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;">
                        <strong style="font-size:13px;color:#0c2a4d;">Categorías · Hogar</strong>
                        <button type="button" data-ic-close aria-label="Volver" style="flex:none;width:28px;height:28px;border-radius:50%;border:1px solid #e5e7eb;background:#fff;color:#0c2a4d;font-size:14px;line-height:1;cursor:pointer;">×</button>
                    </div>
                    <div style="flex:1;overflow-y:auto;display:flex;flex-wrap:wrap;gap:6px;align-content:flex-start;">
                        @forelse($icHomeSubs as $__s)
                            <span class="ic-chip">{{ $__s }}</span>
                        @empty
                            <span style="font-size:12px;color:#94a3b8;">Sin categorías por ahora</span>
                        @endforelse
                    </div>
                    <button type="button" onclick="showDashSection('solicitar-servicio')" style="background:#D24C19;border:1px solid #D24C19;border-radius:6px;padding:10px 14px;color:#fff;font-size:13px;font-weight:700;cursor:pointer;">Buscar prestadores →</button>
                </div>
            </div>
        </div>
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
<script>
(function () {
    // Giro de las tarjetas del inicio: clic en el frente gira al dorso
    // (categorías del grupo), × vuelve al frente. Solo el frente gira:
    // los clics del dorso (chips, scroll, botón Ir) no alteran el giro.
    // Se usa delegación porque la sección vive dentro del dashboard.
    function icClosest(el, sel) {
        if (!el || !el.closest) return null;
        var n = el.closest(sel);
        if (!n) return null;
        var scope = document.getElementById('dash-inicio-cliente');
        return (scope && scope.contains(n)) ? n : null;
    }
    document.addEventListener('click', function (e) {
        var closeBtn = icClosest(e.target, '[data-ic-close]');
        if (closeBtn) {
            var cardToClose = closeBtn.closest('[data-ic-flip]');
            if (cardToClose) cardToClose.classList.remove('flipped');
            e.stopPropagation();
            return;
        }
        var front = icClosest(e.target, '[data-ic-front]');
        if (front) {
            var card = front.closest('[data-ic-flip]');
            if (card) card.classList.add('flipped');
        }
    });
    document.addEventListener('keydown', function (e) {
        if (e.key !== 'Enter' && e.key !== ' ') return;
        var front = icClosest(e.target, '[data-ic-front]');
        if (!front) return;
        e.preventDefault();
        var card = front.closest('[data-ic-flip]');
        if (card) card.classList.add('flipped');
    });
})();
</script>
