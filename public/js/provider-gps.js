/**
 * Compartir la ubicacion del prestador desde el panel web.
 *
 * El prestador decide si la comparte (boton explicito). Mientras comparte,
 * el navegador envia su posicion al backend; el cliente la ve en el mapa del
 * modal "Ver en vivo". La posicion vive en cache y vence sola: si el
 * prestador cierra la pestana, deja de compartirse.
 */
(function () {
    if (window.FdProviderGps) {
        return;
    }

    var API = (window.APP_BASE || '/') + 'api/v1/provider/service-orders';

    // Cada cuanto se envia la posicion (ms).
    var POST_MS = 25000;

    var state = {
        watchId: null,
        orderId: null,
        lastPost: 0,
        timer: null
    };

    function csrfToken() {
        var meta = document.querySelector('meta[name="csrf-token"]');
        return meta ? meta.content : '';
    }

    function toast(text, ok) {
        if (window.fdToast) {
            window.fdToast(text, !ok);
            return;
        }
        if (window.FdServicioUI && window.FdServicioUI.toast) {
            window.FdServicioUI.toast(text, ok);
            return;
        }
        alert(text);
    }

    function post(url, data) {
        return fetch(url, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': csrfToken()
            },
            body: JSON.stringify(data || {})
        }).then(function (r) { return r.json().catch(function () { return {}; }); });
    }

    function send(orderId, coords) {
        var ahora = Date.now();

        if (ahora - state.lastPost < POST_MS) {
            return;
        }

        state.lastPost = ahora;

        post(API + '/' + orderId + '/gps', {
            latitude: coords.latitude,
            longitude: coords.longitude,
            accuracy: coords.accuracy
        }).then(function (json) {
            if (json && json.success === false) {
                stop();
                toast(json.message || 'No pudimos compartir la ubicación.', false);
                refresh();
            }
        });
    }

    function start(orderId) {
        if (state.watchId !== null) {
            return;
        }

        if (!navigator.geolocation) {
            toast('Tu navegador no permite compartir la ubicación.', false);
            return;
        }

        state.orderId = Number(orderId);

        state.watchId = navigator.geolocation.watchPosition(
            function (pos) {
                send(state.orderId, pos.coords);
            },
            function (err) {
                stop();
                toast(
                    'No pudimos compartir la ubicación: '
                        + (err && err.message ? err.message : 'permiso denegado.'),
                    false
                );
                refresh();
            },
            { enableHighAccuracy: true, timeout: 20000, maximumAge: 10000 }
        );

        // Si el navegador no dispara el watcher (permiso ya resuelto), se
        // manda la posicion actual una vez para que el mapa no quede vacio.
        navigator.geolocation.getCurrentPosition(
            function (pos) {
                send(state.orderId, pos.coords);
            },
            function () {}
        );

        refresh();
    }

    function stop() {
        if (state.watchId !== null && navigator.geolocation) {
            navigator.geolocation.clearWatch(state.watchId);
        }

        state.watchId = null;
        state.orderId = null;
        state.lastPost = 0;

        if (state.timer) {
            clearInterval(state.timer);
            state.timer = null;
        }
    }

    /**
     * Redibuja las tarjetas del panel para reflejar el estado del GPS.
     */
    function refresh() {
        if (window.FdServicioUI && typeof window.FdServicioUI.onChanged === 'function') {
            window.FdServicioUI.onChanged();
        }
    }

    window.FdProviderGps = {
        isSharing: function (orderId) {
            return state.watchId !== null && state.orderId === Number(orderId);
        },
        toggle: function (orderId) {
            if (window.FdProviderGps.isSharing(orderId)) {
                stop();
                refresh();
                return;
            }

            start(orderId);
        },
        stop: stop
    };
})();
