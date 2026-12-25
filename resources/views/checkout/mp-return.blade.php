<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pago - PideAca</title>
</head>
<body style="margin:0;padding:24px;background-color:#f1f5f9;font-family:Arial,Helvetica,sans-serif;text-align:center;">
    <div style="max-width:480px;margin:40px auto;background:#fff;border:1px solid #e2e8f0;border-radius:8px;padding:32px 24px;">
        @if ($status === 'approved' || $status === 'success')
            <h1 style="font-size:20px;color:#047857;">¡Pago acreditado!</h1>
            <p style="font-size:14px;color:#334155;">Tu pago fue confirmado. El comercio ya puede preparar tu pedido.</p>
        @elseif ($status === 'failure')
            <h1 style="font-size:20px;color:#b91c1d;">El pago no se completó</h1>
            <p style="font-size:14px;color:#334155;">Podés intentarlo de nuevo desde tu pedido.</p>
        @else
            <h1 style="font-size:20px;color:#0c2a4d;">Pago en proceso</h1>
            <p style="font-size:14px;color:#334155;">Estamos esperando la confirmación. Te avisaremos cuando se acredite.</p>
        @endif

        @if ($isMobile)
            <p style="font-size:13px;color:#64748b;">Te llevamos de vuelta a la app para que sigas donde estabas.</p>
            <p>
                <a id="pideaca-abrir"
                   href="{{ $returnPath }}"
                   style="display:inline-block;background:#D24C19;color:#fff;font-size:14px;font-weight:700;text-decoration:none;border-radius:6px;padding:12px 22px;">Abrir PideAca</a>
            </p>
            <p style="margin-top:6px;">
                <a href="{{ url('/') }}" style="color:#64748b;font-size:13px;">¿No se abre la app? Entrá al sitio web</a>
            </p>
        @else
            <p id="pideaca-web-hint" style="font-size:13px;color:#64748b;">Podés volver a la pestaña donde estabas y confirmar tu pedido.</p>
            <p>
                <a href="{{ $returnPath }}"
                   style="display:inline-block;background:#D24C19;color:#fff;font-size:14px;font-weight:700;text-decoration:none;border-radius:6px;padding:12px 22px;">Volver a PideAca</a>
            </p>
        @endif
    </div>

    <script>
    (function () {
        var destino = @json($returnPath);
        var esMovil = @json($isMobile);

        if (!destino) {
            return;
        }

        if (esMovil) {
            // El movil vuelve a la app por deep link; el boton queda por si el
            // auto-redi no corre o la app no esta instalada.
            setTimeout(function () {
                try {
                    window.location.replace(destino);
                } catch (e) {
                    // Sin deep link instalado el boton "Abrir PideAca" sigue
                    // siendo la salida manual.
                }
            }, 1200);
            return;
        }

        @if (! $isMobile)
        // Web: si el pago se abrio en una pestana nueva, cerramos esta y
        // devolvemos el foco a la pestana original (que ya hace polling del
        // estado). Asi no quedan dos pestanas del panel abiertas.
        try {
            var origen = window.opener;
            if (origen && !origen.closed) {
                origen.focus();
                self.close();
                // Si el navegador bloqueo el cierre, seguimos al fallback.
                setTimeout(function () {
                    if (!self.closed) {
                        window.location.replace(destino);
                    }
                }, 400);
                return;
            }
        } catch (e) {
            // Si no se puede acceder al opener, usamos el fallback.
        }
        @endif

        // Fallback: sin pestana original (misma pestana, popup bloqueado o
        // acceso directo), redirigimos a la seccion de origen.
        setTimeout(function () {
            try {
                window.location.replace(destino);
            } catch (e) {}
        }, 2200);
    })();
    </script>
</body>
</html>
