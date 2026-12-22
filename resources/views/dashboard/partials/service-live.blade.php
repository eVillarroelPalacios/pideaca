{{-- Ventana de seguimiento en vivo y chat del trabajo (Modulo B). --}}
{{-- La abre el cliente ("Ver en vivo": mapa + chat) y el prestador ("Chat"). --}}
{{-- Mapa con Leaflet (la libreria ya esta cargada en el panel) y chat por --}}
{{-- polling: no hay websockets en el proyecto. --}}
<div id="fd-live-overlay" style="display:none;position:fixed;top:0;left:0;right:0;bottom:0;background:rgba(15,23,42,0.55);z-index:500;align-items:center;justify-content:center;padding:16px;">
    <div id="fd-live-box" style="background:#fff;border-radius:12px;max-height:92vh;display:flex;flex-direction:column;overflow:hidden;box-shadow:0 20px 60px rgba(15,23,42,0.35);">
        <div style="display:flex;align-items:center;justify-content:space-between;gap:10px;padding:14px 16px;border-bottom:1px solid #e5e7eb;">
            <div>
                <p id="fd-live-title" style="font-size:15px;font-weight:800;color:#0c2a4d;margin:0;">Seguimiento en vivo</p>
                <p id="fd-live-subtitle" style="font-size:12px;color:#64748b;margin:2px 0 0;">Servicio #<span id="fd-live-order">0</span></p>
            </div>
            <button type="button" onclick="window.FdServiceLive.close()" aria-label="Cerrar"
                style="background:#f1f5f9;border:1px solid #e2e8f0;color:#334155;border-radius:6px;padding:7px 12px;font-size:13px;font-weight:600;cursor:pointer;">Cerrar</button>
        </div>

        <div style="display:flex;flex-wrap:wrap;min-height:0;flex:1;">
            <div id="fd-live-map-wrap" class="fd-live-mapwrap">
                <div class="fd-live-head">
                    <div style="min-width:0;">
                        <span id="fd-live-status-chip" class="fd-live-chip">En camino</span>
                        <p id="fd-live-status-title" class="fd-live-title">Va en camino</p>
                        <p id="fd-live-status-sub" class="fd-live-sub">El prestador salió a atender tu servicio.</p>
                    </div>
                    <span id="fd-live-eta-chip" class="fd-live-eta-chip">Llega en 12 min</span>
                </div>

                <div id="fd-live-steps" class="fd-live-steps"></div>

                <div id="fd-live-map" class="fd-live-map"></div>
                <p id="fd-live-eta" class="fd-live-eta"></p>

                <div id="fd-live-card" class="fd-live-card" style="display:none;"></div>
            </div>

            <div id="fd-live-chat-panel" style="display:flex;flex-direction:column;border-left:1px solid #e5e7eb;">
                <p id="fd-live-chat-title" style="font-size:12px;font-weight:700;color:#0c2a4d;margin:0;padding:10px 12px;border-bottom:1px solid #e5e7eb;">Chat con el prestador</p>
                <div id="fd-live-chat-msgs" style="flex:1;overflow-y:auto;padding:10px 12px;background:#f8fafc;display:flex;flex-direction:column;gap:8px;"></div>
                <form id="fd-live-chat-form" style="display:flex;gap:8px;padding:10px;border-top:1px solid #e5e7eb;">
                    <input id="fd-live-chat-input" type="text" maxlength="1000" autocomplete="off"
                        placeholder="Escribí un mensaje..."
                        style="flex:1;min-width:0;border:1px solid #d1d5db;border-radius:6px;padding:9px 10px;font-size:13px;outline:none;">
                    <button type="submit" style="background:#D24C19;color:#fff;border:none;border-radius:6px;padding:9px 14px;font-size:13px;font-weight:700;cursor:pointer;">Enviar</button>
                </form>
            </div>
        </div>
    </div>
</div>

<style>
    /* El tamano de la ventana va por CSS (no inline) para que la variante
       "solo chat" del prestador pueda ajustarla. */
    #fd-live-overlay{ --fd-orange:#D24C19; --fd-navy:#0c2a4d; }
    #fd-live-overlay > #fd-live-box{
        width:100%;max-width:940px;
    }
    #fd-live-chat-panel{
        flex:0 0 340px;max-width:340px;min-height:320px;
    }

    /* Sin mapa (chat del prestador) la ventana se ajusta al contenido: si
       no, queda una caja de 940 px con medio panel vacio. */
    #fd-live-overlay.fd-live-sin-mapa > #fd-live-box{
        width:auto;min-width:320px;max-width:400px;
    }
    #fd-live-overlay.fd-live-sin-mapa #fd-live-chat-panel{
        flex:1 1 auto;max-width:none;min-height:0;border-left:none;
    }
    #fd-live-overlay.fd-live-sin-mapa #fd-live-chat-msgs{
        height:240px;
    }

    /* ------------------------------------------------- estado del traslado */
    /* La columna izquierda es una columna flexible con scroll propio: si el
       contenido no entra (pantalla chica) scrollea adentro en vez de
       desbordar la ventana y dejar fuera la card del prestador. */
    #fd-live-overlay .fd-live-mapwrap{
        display:flex;flex-direction:column;min-height:0;overflow-y:auto;
        flex:1 1 460px;min-width:0;
    }
    #fd-live-overlay .fd-live-map{
        flex:none;height:240px;background:#f1f5f9;border-radius:8px;
    }
    #fd-live-overlay .fd-live-eta{
        font-size:12px;color:#334155;margin:0;padding:8px 12px;
        border-top:1px solid #e5e7eb;background:#f8fafc;
    }
    #fd-live-overlay .fd-live-head{
        display:flex;align-items:flex-start;justify-content:space-between;gap:10px;
        padding:12px 14px 0;
    }
    #fd-live-overlay .fd-live-chip{
        display:inline-block;background:#fff7ed;color:var(--fd-orange);border:1px solid #fdba74;
        border-radius:9999px;padding:3px 10px;font-size:10.5px;font-weight:800;
        letter-spacing:.04em;text-transform:uppercase;
    }
    #fd-live-overlay .fd-live-title{
        margin:7px 0 0;font-size:16px;font-weight:800;color:var(--fd-navy);line-height:1.25;
    }
    #fd-live-overlay .fd-live-sub{
        margin:3px 0 0;font-size:12.5px;color:#64748b;line-height:1.4;
    }
    #fd-live-overlay .fd-live-eta-chip{
        flex:none;display:inline-block;background:#fff;border:1px solid #fdba74;color:var(--fd-orange);
        border-radius:9999px;padding:6px 12px;font-size:12.5px;font-weight:800;white-space:nowrap;
    }

    /* ------------------------------------------------------- pasos del viaje */
    #fd-live-overlay .fd-live-steps{
        display:flex;align-items:flex-start;padding:12px 14px 4px;overflow-x:auto;
    }
    #fd-live-overlay .fd-live-step{
        display:flex;flex-direction:column;align-items:center;width:76px;flex:none;
    }
    #fd-live-overlay .fd-live-step-ico{
        width:32px;height:32px;border-radius:50%;display:flex;align-items:center;justify-content:center;
        border:1px solid #e2e8f0;background:#e2e8f0;font-size:14px;
    }
    #fd-live-overlay .fd-live-step.done .fd-live-step-ico,
    #fd-live-overlay .fd-live-step.now .fd-live-step-ico{
        background:var(--fd-orange);border-color:var(--fd-orange);
    }
    #fd-live-overlay .fd-live-step.now .fd-live-step-ico{
        box-shadow:0 0 0 5px #ffe9df;
    }
    #fd-live-overlay .fd-live-step-label{
        margin-top:6px;font-size:11px;line-height:1.25;text-align:center;color:#94a3b8;font-weight:600;
    }
    #fd-live-overlay .fd-live-step.done .fd-live-step-label{ color:#334155; }
    #fd-live-overlay .fd-live-step.now .fd-live-step-label{ color:var(--fd-orange); font-weight:800; }
    #fd-live-overlay .fd-live-step-line{
        flex:1;min-width:14px;height:3px;border-radius:2px;background:#e2e8f0;margin-top:29px;
    }
    #fd-live-overlay .fd-live-step-line.done{ background:var(--fd-orange); }

    /* ---------------------------------------------------- card del prestador */
    #fd-live-overlay .fd-live-card{
        display:flex;align-items:center;gap:10px;margin:10px 14px 14px;padding:10px 12px;
        border:1px solid #e5e7eb;border-radius:10px;background:#fff;
    }
    #fd-live-overlay .fd-live-card-avatar{
        width:40px;height:40px;border-radius:50%;overflow:hidden;flex:none;
        border:2px solid var(--fd-orange);background:#fff;
    }
    #fd-live-overlay .fd-live-card-avatar img{
        width:100%;height:100%;object-fit:cover;display:block;
    }
    #fd-live-overlay .fd-live-card-text{ min-width:0; flex:1; }
    #fd-live-overlay .fd-live-card-name{
        margin:0;font-size:13.5px;font-weight:800;color:var(--fd-navy);
    }
    #fd-live-overlay .fd-live-card-sub{
        margin:2px 0 0;font-size:12px;color:#64748b;
        white-space:nowrap;overflow:hidden;text-overflow:ellipsis;
    }
    #fd-live-overlay .fd-live-card-meta{
        margin:3px 0 0;font-size:11.5px;color:var(--fd-orange);font-weight:700;
    }
    #fd-live-overlay .fd-live-card-actions{
        display:flex;gap:6px;flex:none;flex-wrap:wrap;justify-content:flex-end;
    }
    #fd-live-overlay .fd-live-card-btn{
        display:inline-flex;align-items:center;gap:4px;background:#fff;border:1px solid #cbd5e1;
        color:#0c2a4d;border-radius:6px;padding:7px 11px;font-size:11.5px;font-weight:700;
        text-decoration:none;cursor:pointer;white-space:nowrap;
    }
    #fd-live-overlay .fd-live-card-btn.brand{
        background:var(--fd-orange);border-color:var(--fd-orange);color:#fff;
    }
    #fd-live-overlay .fd-live-card-btn:hover{ opacity:.9; }

    /* El marcador del prestador se desliza por la calle entre cada polling. */
    #fd-live-overlay .fd-track-divicon.fd-live-driver{
        transition:transform 4.5s linear;
    }

    #fd-live-overlay .fd-live-bubble{
        max-width:88%;padding:8px 11px;border-radius:12px;font-size:13px;line-height:1.45;word-break:break-word;
    }
    #fd-live-overlay .fd-live-bubble.mine{
        align-self:flex-end;background:#D24C19;color:#fff;border-bottom-right-radius:4px;
    }
    #fd-live-overlay .fd-live-bubble.otro{
        align-self:flex-start;background:#fff;border:1px solid #e2e8f0;color:#1f2937;border-bottom-left-radius:4px;
    }
    #fd-live-overlay .fd-live-time{
        display:block;font-size:10px;opacity:0.75;margin-top:3px;
    }
    #fd-live-overlay .fd-pin{
        display:flex;align-items:center;justify-content:center;border-radius:50%;color:#fff;font-weight:800;font-size:13px;
        box-shadow:0 2px 8px rgba(15,23,42,0.35);border:2px solid #fff;
    }
    #fd-live-overlay .fd-pin-origin{width:38px;height:38px;background:#0c2a4d;}
    #fd-live-overlay .fd-pin-dest{width:38px;height:38px;background:#047857;}
    #fd-live-overlay .fd-pin-provider{
        width:44px;height:44px;background:#fff;border:3px solid #D24C19;overflow:hidden;
    }
    #fd-live-overlay .fd-pin-provider img{
        width:100%;height:100%;border-radius:50%;display:block;object-fit:cover;
    }
    #fd-live-overlay .fd-live-label{
        position:absolute;top:46px;left:50%;transform:translateX(-50%);background:#0f172a;color:#fff;
        font-size:11px;font-weight:700;padding:2px 7px;border-radius:9999px;white-space:nowrap;
    }
</style>

<script>
(function () {
    if (!window.FdServiceLive) {
        var POLL_MS = 5000;

        var state = {
            orderId: null,
            role: 'cliente',
            showMap: true,
            timer: null,
            map: null,
            marker: null,
            route: null,
            routeCasing: null,
            origin: null,
            dest: null,
            lastMessageId: 0,
            sending: false
        };

        // Logo de PideAca para el marcador del prestador.
        var LOGO_PIDEACA = '{{ asset('images/favicon-pideaca-32.png') }}';

        function esc(value) {
            if (window.escapeHtml) return window.escapeHtml(value);
            return String(value == null ? '' : value)
                .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;').replace(/'/g, '&#039;');
        }

        function apiBase(role) {
            return role === 'prestador'
                ? window.APP_BASE + '/api/v1/provider/service-orders/'
                : window.APP_BASE + '/api/v1/customer/service-orders/';
        }

        function get(url, cb) {
            fetch(url, { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
                .then(function (r) { return r.json().catch(function () { return {}; }); })
                .then(function (json) { cb(json); })
                .catch(function () { cb({}); });
        }

        function post(url, body, cb) {
            var meta = document.querySelector('meta[name="csrf-token"]');
            fetch(url, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': meta ? meta.content : ''
                },
                body: JSON.stringify(body || {})
            })
                .then(function (r) { return r.json().catch(function () { return {}; }); })
                .then(function (json) { cb(json); })
                .catch(function () { cb({}); });
        }

        function timeText(iso) {
            if (!iso) return '';
            var d = new Date(iso);
            if (isNaN(d.getTime())) return '';
            return d.toLocaleTimeString('es-AR', { hour: '2-digit', minute: '2-digit' });
        }

        // ------------------------------------------------- estado del traslado

        // Los pasos del viaje (patron de las apps de reparto).
        var PASOS = [
            { key: 'ACCEPTED', label: 'Aceptado', icon: '✓' },
            { key: 'PROVIDER_DISPATCHED', label: 'En camino', icon: '🛵' },
            { key: 'IN_PROGRESS', label: 'Trabajando', icon: '🔧' },
            { key: 'COMPLETED', label: 'Completado', icon: '🏠' }
        ];

        var ESTADOS = {
            ACCEPTED: {
                chip: 'Confirmado',
                title: 'Tu prestador confirmó',
                sub: 'Está organizando el trabajo para salir.'
            },
            PROVIDER_DISPATCHED: {
                chip: 'En camino',
                title: 'Va en camino',
                sub: 'El prestador salió a atender tu servicio.'
            },
            IN_PROGRESS: {
                chip: 'Trabajando',
                title: 'Está trabajando en tu domicilio',
                sub: 'Cuando termine, vas a poder liberar el pago.'
            },
            COMPLETED: {
                chip: 'Completado',
                title: 'Terminó el trabajo',
                sub: 'Confirmá y liberá el pago cuando estés conforme.'
            }
        };

        function paintStatus(data) {
            var estado = ESTADOS[data.status] || {
                chip: 'En camino',
                title: 'Va en camino',
                sub: 'El prestador salió a atender tu servicio.'
            };

            var chip = document.getElementById('fd-live-status-chip');
            var title = document.getElementById('fd-live-status-title');
            var sub = document.getElementById('fd-live-status-sub');

            if (chip) chip.textContent = estado.chip;
            if (title) title.textContent = estado.title;
            if (sub) sub.textContent = estado.sub;
        }

        function paintSteps(status) {
            var box = document.getElementById('fd-live-steps');
            if (!box) return;

            var actual = 0;
            for (var i = 0; i < PASOS.length; i++) {
                if (PASOS[i].key === status) { actual = i; break; }
            }

            var html = '';

            PASOS.forEach(function (paso, i) {
                var done = i < actual;
                var now = i === actual;

                html += '<div class="fd-live-step' + (done ? ' done' : '') + (now ? ' now' : '') + '">'
                    + '<div class="fd-live-step-ico">' + paso.icon + '</div>'
                    + '<div class="fd-live-step-label">' + esc(paso.label) + '</div>'
                    + '</div>';

                if (i < PASOS.length - 1) {
                    html += '<div class="fd-live-step-line' + (done ? ' done' : '') + '"></div>';
                }
            });

            box.innerHTML = html;
        }

        // ------------------------------------------------- card del prestador

        /**
         * Por que no se puede mostrar el mapa: le decimos al cliente que
         * falta (y al prestador que cargue su direccion).
         */
        function mapMessage(data) {
            if (data.map_reason === 'provider_address') {
                return 'El prestador todavía no cargó su dirección con ubicación: todavía no se puede mostrar el mapa.';
            }

            if (data.map_reason === 'client_address') {
                return 'Cargá tu dirección con ubicación en tu perfil para poder ver el mapa.';
            }

            if (data.status === 'IN_PROGRESS') {
                return 'El prestador está trabajando en tu domicilio.';
            }

            if (data.status === 'COMPLETED') {
                return 'El trabajo terminó. Confirmá y liberá el pago cuando estés conforme.';
            }

            return 'El mapa todavía no está disponible.';
        }

        function phoneDigits(phone) {
            return String(phone || '').replace(/[^\d+]/g, '');
        }

        function paintCard(data, mins) {
            var card = document.getElementById('fd-live-card');
            if (!card) return;

            if (!data.provider || !data.map_available) {
                card.style.display = 'none';
                card.innerHTML = '';
                return;
            }

            var p = data.provider;
            var km = data.route_distance_m ? (Math.round(data.route_distance_m / 100) / 10) : null;

            var meta = [];
            if (km !== null) meta.push('Estamos a ' + km + ' km');
            if (mins !== null) meta.push('Llega en ' + mins + ' min');

            var html = '<div class="fd-live-card-avatar"><img src="' + LOGO_PIDEACA + '" alt="PideAca"></div>'
                + '<div class="fd-live-card-text">'
                + '<p class="fd-live-card-name">' + esc(p.business_name || 'El prestador') + '</p>'
                + '<p class="fd-live-card-sub">' + esc(data.origin.address || '') + '</p>'
                + '<p class="fd-live-card-meta">' + esc(meta.join(' · ')) + '</p>'
                + '</div>';

            var digitos = phoneDigits(p.phone || p.whatsapp);

            if (digitos) {
                html += '<div class="fd-live-card-actions">'
                    + '<a class="fd-live-card-btn" href="tel:' + digitos + '">☎ Llamar</a>'
                    + '<a class="fd-live-card-btn brand" target="_blank" rel="noopener" href="https://wa.me/'
                    + digitos + '?text=' + encodeURIComponent('Hola ' + (p.business_name || '') + ', soy el cliente del servicio #'
                    + (data.order_id || '') + '.') + '">WhatsApp</a>'
                    + '</div>';
            }

            card.innerHTML = html;
            card.style.display = 'flex';
        }

        // ------------------------------------------------------------- mapa

        function initMap() {
            var el = document.getElementById('fd-live-map');
            if (!el || typeof L === 'undefined') return;

            try {
                if (state.map) { state.map.remove(); state.map = null; }
            } catch (e) { state.map = null; }

            state.marker = null;
            state.route = null;
            state.routeCasing = null;
            state.origin = null;
            state.dest = null;

            el.innerHTML = '';
            state.map = L.map(el, { scrollWheelZoom: false }).setView([-34.6037, -58.3816], 12);
            L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
                maxZoom: 19,
                attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>'
            }).addTo(state.map);
        }

        function pinIcon(html, size) {
            return L.divIcon({
                className: 'fd-track-divicon',
                html: html,
                iconSize: [size, size],
                iconAnchor: [size / 2, size / 2]
            });
        }

        // El marcador del prestador lleva el logo de PideAca.
        function providerIcon(etaLabel) {
            return pinIcon(
                '<div class="fd-pin fd-pin-provider"><img src="' + LOGO_PIDEACA + '" alt="PideAca"></div>'
                + '<span class="fd-live-label">' + esc(etaLabel || 'En camino') + '</span>',
                44
            );
        }

        function paintMap(data) {
            if (!state.map || !data) return;

            var eta = document.getElementById('fd-live-eta');
            var etaChip = document.getElementById('fd-live-eta-chip');

            var mins = (data.eta_minutes !== null && data.eta_minutes !== undefined) ? data.eta_minutes : null;

            paintStatus(data);
            paintSteps(data.status);

            if (!data.map_available || !data.origin || !data.destination) {
                if (eta) {
                    eta.textContent = mapMessage(data);
                }
                if (etaChip) etaChip.style.display = 'none';
                paintCard(data, mins);
                return;
            }

            var o = [data.origin.latitude, data.origin.longitude];
            var d = [data.destination.latitude, data.destination.longitude];

            // La ruta real viene del backend (OSRM); si no hay, se traza la
            // recta entre los dos puntos.
            var recorrido = (data.route && data.route.length > 1)
                ? data.route.map(function (p) { return [p.latitude, p.longitude]; })
                : [o, d];

            // El globo del marcador lleva el nombre del prestador (como en las
            // apps de reparto); el ETA va en el chip del encabezado.
            var etiqueta = String((data.provider && data.provider.business_name) || 'El prestador').split(' ')[0];

            if (!state.origin) {
                state.origin = o;
                state.dest = d;

                L.marker(o, { icon: pinIcon('<div class="fd-pin fd-pin-origin">P</div>', 38), title: data.origin.label })
                    .addTo(state.map).bindPopup(esc(data.origin.label));
                L.marker(d, { icon: pinIcon('<div class="fd-pin fd-pin-dest">&#8965;</div>', 38), title: 'Tu domicilio' })
                    .addTo(state.map).bindPopup('Tu domicilio');

                state.marker = L.marker(o, {
                    icon: providerIcon(etiqueta),
                    title: 'Tu prestador',
                    className: 'fd-track-divicon fd-live-driver'
                }).addTo(state.map);

                // Casing blanco debajo de la linea naranja: el recorrido se
                // lee como una ruta, no como un trazo de color.
                state.routeCasing = L.polyline(recorrido, {
                    color: '#ffffff', weight: 11, opacity: 0.95, lineJoin: 'round', lineCap: 'round'
                }).addTo(state.map);

                state.route = L.polyline(recorrido, {
                    color: '#D24C19', weight: 6, opacity: 0.95, lineJoin: 'round', lineCap: 'round'
                }).addTo(state.map);

                state.map.fitBounds(L.latLngBounds(recorrido).pad(0.25));
            }

            if (data.provider_location) {
                var pos = [parseFloat(data.provider_location.latitude), parseFloat(data.provider_location.longitude)];
                state.marker.setLatLng(pos);
                state.marker.setIcon(providerIcon(etiqueta));
            }

            if (etaChip) {
                etaChip.style.display = mins !== null ? 'inline-block' : 'none';
                etaChip.textContent = mins !== null ? ('Llega en ' + mins + ' min') : '';
            }

            paintCard(data, mins);

            if (eta) {
                var_extra = '';

                if (data.route_distance_m) {
                    var_extra = ' · ' + Math.round(data.route_distance_m / 100) / 10 + ' km';
                }

                eta.textContent = mins !== null
                    ? 'Llega en ' + mins + ' min' + var_extra + ' · posición estimada'
                    : 'Posición estimada del prestador';
            }
        }

        function tickLocation() {
            if (!state.orderId || !state.showMap) return;

            get(apiBase('cliente') + state.orderId + '/provider-location', function (json) {
                if (json && json.success && json.data) paintMap(json.data);
            });
        }

        // ------------------------------------------------------------- chat

        function bubble(message) {
            var mine = !!message.mine;
            var who = message.sender && message.sender.role === 'prestador' ? 'Prestador' : 'Cliente';
            return '<div class="fd-live-bubble ' + (mine ? 'mine' : 'otro') + '">'
                + (mine ? '' : '<b>' + esc(who) + '</b><br>')
                + esc(message.body)
                + '<span class="fd-live-time">' + esc(timeText(message.created_at)) + '</span>'
                + '</div>';
        }

        function paintChat(data) {
            var box = document.getElementById('fd-live-chat-msgs');
            if (!box || !data) return;

            var messages = data.messages || [];
            if (!messages.length) {
                var conQuien = state.role === 'prestador' ? 'cliente' : 'prestador';
                box.innerHTML = '<p style="font-size:12.5px;color:#94a3b8;margin:0;">Todavia no hay mensajes. Escribile al ' + conQuien + '.</p>';
                return;
            }

            var html = messages.map(bubble).join('');
            if (box.innerHTML !== html) {
                var nearBottom = box.scrollHeight - box.scrollTop - box.clientHeight < 120;
                box.innerHTML = html;
                if (nearBottom) box.scrollTop = box.scrollHeight;
            }
        }

        function tickChat() {
            if (!state.orderId) return;

            get(apiBase(state.role) + state.orderId + '/messages', function (json) {
                if (!json || !json.success) return;

                paintChat(json.data);

                if ((json.data.unread_count || 0) > 0) {
                    post(apiBase(state.role) + state.orderId + '/messages/read', {}, function () {});
                }
            });
        }

        function sendMessage(event) {
            event.preventDefault();
            if (!state.orderId || state.sending) return;

            var input = document.getElementById('fd-live-chat-input');
            var body = (input.value || '').trim();
            if (!body) return;

            state.sending = true;

            post(apiBase(state.role) + state.orderId + '/messages', { body: body }, function (json) {
                state.sending = false;

                if (!json || !json.success) {
                    window.fdToast ? window.fdToast('No pudimos enviar el mensaje.', false) : alert('No pudimos enviar el mensaje.');
                    return;
                }

                input.value = '';
                tickChat();
            });
        }

        // ------------------------------------------------------------- API

        window.FdServiceLive = {
            open: function (orderId, opts) {
                opts = opts || {};

                state.orderId = Number(orderId);
                state.role = opts.role === 'prestador' ? 'prestador' : 'cliente';
                state.showMap = opts.showMap !== false;
                state.lastMessageId = 0;

                var overlay = document.getElementById('fd-live-overlay');
                var mapWrap = document.getElementById('fd-live-map-wrap');
                var orderEl = document.getElementById('fd-live-order');
                var tituloEl = document.getElementById('fd-live-title');
                var chatTituloEl = document.getElementById('fd-live-chat-title');
                var esPrestador = state.role === 'prestador';

                if (orderEl) orderEl.textContent = state.orderId;
                if (mapWrap) mapWrap.style.display = state.showMap ? 'block' : 'none';

                // El titulo y el encabezado del chat cambian segun quien mira.
                if (tituloEl) tituloEl.textContent = esPrestador ? 'Chat con el cliente' : 'Seguimiento en vivo';
                if (chatTituloEl) chatTituloEl.textContent = esPrestador ? 'Chat con el cliente' : 'Chat con el prestador';

                if (overlay) {
                    overlay.classList.toggle('fd-live-sin-mapa', !state.showMap);
                    overlay.style.display = 'flex';
                }

                if (state.showMap) initMap();

                tickChat();
                tickLocation();

                if (state.timer) clearInterval(state.timer);
                state.timer = setInterval(function () {
                    if (document.hidden) return;
                    tickChat();
                    tickLocation();
                }, POLL_MS);
            },

            close: function () {
                var overlay = document.getElementById('fd-live-overlay');
                if (overlay) overlay.style.display = 'none';

                if (state.timer) { clearInterval(state.timer); state.timer = null; }

                try { if (state.map) { state.map.remove(); state.map = null; } } catch (e) {}
                state.marker = null;
                state.route = null;
                state.origin = null;
                state.dest = null;
            }
        };

        var form = document.getElementById('fd-live-chat-form');
        if (form) form.addEventListener('submit', sendMessage);

        var overlay = document.getElementById('fd-live-overlay');
        if (overlay) {
            overlay.addEventListener('click', function (event) {
                if (event.target === overlay) window.FdServiceLive.close();
            });
        }

        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' && state.orderId) window.FdServiceLive.close();
        });
    }
})();
</script>
