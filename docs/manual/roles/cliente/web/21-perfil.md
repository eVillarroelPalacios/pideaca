# 23. Ventana web: Mi Perfil (detalle)

![Mi Perfil](img/web-perfil.png)

## Qué es

La ficha personal del usuario con sidebar por rol: datos del negocio,
horarios, servicios, promociones, pagos, publicidad, categorías,
dirección, usuarios, contraseñas y billetera. Arranca en el panel que
corresponde a su rol (negocio, dirección, vehículo o cuenta).

## Cómo se usa

1. **Mi Dirección**: país → provincia → calle/número/postal + notas.
   Sin dirección completa, el sistema bloquea la operatoria y trae acá.

![Paso 1 — Panel Mi Dirección](img/web-perfil-paso1.jpg)

2. El resto de los paneles dependen del rol (negocio, horarios y
   **promociones** para prestadores, vehículo para repartidores, etc.).
3. Cada panel guarda con su botón y muestra mensajes de éxito/error.
4. El panel **Mis Promociones** (solo prestador de Hogar titular) crea
   descuentos (% o monto, a qué aplica y vigencia) que se muestran
   solos en la tarjeta del prestador; sin promos vale el texto libre
   de Promoción en Datos del Negocio.
5. El panel **Mis Pagos** (solo prestador de Hogar titular) muestra el
   plan vigente, el estado de la cuenta (al día / deuda) y las facturas
   con su detalle; es de solo lectura.
6. El panel **Billetera** trae además la tarjeta **Cuenta de Mercado
   Pago** (solo si el usuario tiene vidriera): conectá tu cuenta para
   habilitar la operatoria. Los cobros con Mercado Pago los recauda
   PideAca y se liquidan al prestador desde Dinero.

## Detrás de escena (referencia técnica)

- Vista: `dash-perfil` en `dashboard.blade.php`.
- API: `/profile/*` con `page:` y titularidad; panel inicial por
  `$perfilPanelInicial` (negocio/dirección/vehículo/cuenta).
