<?php

return [

    /*
    |---------------------------------------------------------------------------
    | Citas programadas y presupuestos (Modulo B - Servicios del hogar)
    |---------------------------------------------------------------------------
    | slot_minutes      : duracion fija de cada franja de la agenda. El
    |                     solape se calcula contra esta ventana.
    | deposit_percent   : seña que cobra la reserva cuando el cliente elige
    |                     DEPOSIT; con FULL se cobra el total del servicio.
    | max_quote_photos  : fotos que puede adjuntar el cliente al pedir
    |                     presupuesto (ademas de un video opcional).
    | uploads_dir       : destino de fotos/videos de presupuestos. Solo los
    |                     tests lo cambian (temporal fuera del arbol indexado).
    | service_deposit_percent : seña del trabajo de un prestador (urgencia,
    |                     cita o presupuesto aceptado): 10% del total
    |                     aprobado. Se cobra por Mercado Pago y queda
    |                     retenida en garantia en la cuenta de PideAca hasta
    |                     que el trabajo se finalize.
    */
    'slot_minutes' => (int) env('BOOKINGS_SLOT_MINUTES', 60),

    'deposit_percent' => (float) env('BOOKINGS_DEPOSIT_PERCENT', 50),

    'service_deposit_percent' => (float) env('BOOKINGS_SERVICE_DEPOSIT_PERCENT', 10),

    'max_quote_photos' => (int) env('BOOKINGS_MAX_QUOTE_PHOTOS', 5),

    'uploads_dir' => env('BOOKINGS_UPLOADS_DIR', null),

];
