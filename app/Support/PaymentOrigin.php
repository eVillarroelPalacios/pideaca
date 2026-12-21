<?php

namespace App\Support;

/**
 * Origen del pago: desde que aplicacion (web o movil) y desde que ventana
 * se lanzo el cobro, para devolver al usuario a esa misma pantalla cuando
 * el pago termina de procesarse.
 *
 * El cliente nunca manda una URL: solo la aplicacion, la pantalla y un id de
 * referencia. El destino se resuelve aca contra una lista blanca, asi que no
 * hay forma de injectar un redirect a un sitio externo.
 */
class PaymentOrigin
{
    public const APP_WEB = 'web';

    public const APP_MOBILE = 'movil';

    // Ventanas de la web (secciones del panel).
    public const SCREEN_MIS_SERVICIOS = 'mis-servicios';

    public const SCREEN_COMERCIOS = 'comercios';

    // Ventanas de la app movil (deep links).
    public const SCREEN_REQUEST_DETAIL = 'request-detail';

    public const SCREEN_COMERCIO_DETAIL = 'comercio-detail';

    /** Esquema del deep link de la app movil. */
    public const APP_SCHEME = 'pideaca';

    /**
     * Destino de retorno por aplicacion y pantalla.
     *
     * Cada pantalla declara su ruta base y como se le agrega la referencia
     * (el id de la orden o del comercio):
     *   query -> la referencia va como parametro de la URL (opcional)
     *   path  -> la referencia va como segmento de la ruta (obligatoria)
     *   none  -> la pantalla no usa referencia
     *
     * @var array<string, array<string, array{base: string, mode: string}>>
     */
    private const SCREENS = [
        self::APP_WEB => [
            self::SCREEN_MIS_SERVICIOS => ['base' => '/?section=mis-servicios', 'mode' => 'query'],
            self::SCREEN_COMERCIOS => ['base' => '/?section=comercios', 'mode' => 'none'],
        ],
        self::APP_MOBILE => [
            self::SCREEN_REQUEST_DETAIL => ['base' => self::APP_SCHEME.':///request', 'mode' => 'path'],
            self::SCREEN_COMERCIO_DETAIL => ['base' => self::APP_SCHEME.':///comercio', 'mode' => 'path'],
        ],
    ];

    /**
     * Origen de un pago lanzado desde la web.
     *
     * @return array{app: string, screen: string, ref: string|null, return_path: string}
     */
    public static function web(string $screen, ?string $ref = null): array
    {
        return self::resolve(self::APP_WEB, $screen, $ref);
    }

    /**
     * Origen de un pago lanzado desde la app movil.
     *
     * @return array{app: string, screen: string, ref: string|null, return_path: string}
     */
    public static function mobile(string $screen, ?string $ref = null): array
    {
        return self::resolve(self::APP_MOBILE, $screen, $ref);
    }

    /**
     * Resuelve el destino del retorno. Una pantalla desconocida (o una app
     * desconocida) cae en el destino generico de su aplicacion.
     *
     * @return array{app: string, screen: string|null, ref: string|null, return_path: string}
     */
    public static function resolve(?string $app, ?string $screen, ?string $ref = null): array
    {
        $app = self::normalizeApp($app);
        $screen = strtolower(trim((string) $screen));
        $ref = self::normalizeRef($ref);

        $known = self::SCREENS[$app] ?? [];

        if ($screen === '' || ! isset($known[$screen])) {
            return [
                'app' => $app,
                'screen' => null,
                'ref' => $ref,
                'return_path' => self::fallback($app),
            ];
        }

        $base = $known[$screen]['base'];
        $mode = $known[$screen]['mode'];

        if ($mode === 'path') {
            // Las pantallas de la app necesitan el id para armar el deep link.
            if ($ref === null) {
                return [
                    'app' => $app,
                    'screen' => null,
                    'ref' => null,
                    'return_path' => self::fallback($app),
                ];
            }

            $path = $base.'/'.rawurlencode($ref);
        } elseif ($mode === 'query' && $ref !== null) {
            $path = $base.'&order='.rawurlencode($ref);
        } else {
            $path = $base;
        }

        return [
            'app' => $app,
            'screen' => $screen,
            'ref' => $ref,
            'return_path' => $path,
        ];
    }

    /**
     * Destino generico cuando no se sabe de donde vino el pago.
     */
    public static function fallback(?string $app = null): string
    {
        return self::normalizeApp($app) === self::APP_MOBILE
            ? self::APP_SCHEME.':///'
            : '/';
    }

    /**
     * Reconstruye el destino a partir de app + pantalla + referencia.
     * Se usa cuando el retorno llega solo con esos datos (sin leer la BD).
     *
     * @return array{app: string, screen: string|null, ref: string|null, return_path: string}
     */
    public static function fromRequest(?string $app, ?string $screen, ?string $ref = null): array
    {
        return self::resolve($app, $screen, $ref);
    }

    /**
     * El destino guardado es confiable solo si es una ruta propia o el deep
     * link de la app: cualquier otra cosa se descarta.
     */
    public static function isSafePath(?string $path): bool
    {
        if (! is_string($path) || $path === '') {
            return false;
        }

        // "//sitio.com" es una URL relativa al protocolo: no es una ruta propia.
        if (str_starts_with($path, '//')) {
            return false;
        }

        return str_starts_with($path, '/') || str_starts_with($path, self::APP_SCHEME.'://');
    }

    /**
     * Solo 'web' o 'movil'; cualquier otra cosa se toma como web.
     */
    private static function normalizeApp(?string $app): string
    {
        $app = strtolower(trim((string) $app));

        return $app === self::APP_MOBILE ? self::APP_MOBILE : self::APP_WEB;
    }

    /**
     * Referencia (id de orden o comercio): solo digitos y guiones, para que
     * no pueda romper el deep link.
     */
    private static function normalizeRef(?string $ref): ?string
    {
        $ref = trim((string) $ref);

        if ($ref === '') {
            return null;
        }

        $ref = preg_replace('/[^A-Za-z0-9_-]/', '', $ref) ?? '';

        return $ref === '' ? null : $ref;
    }
}
