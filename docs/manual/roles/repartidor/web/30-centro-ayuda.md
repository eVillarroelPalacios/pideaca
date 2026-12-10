# 37. Ventana web: Centro de Ayuda

![Centro de Ayuda](img/web-ayuda.png)

![Ayuda contextual de la ventana](img/web-ayuda-fab.png)

## Qué es

La ayuda en línea del panel: un botón **"Ayuda"** en el navbar y un
botón flotante **"?"** que abren la guía de la ventana visible en ese
momento, sin salir de donde estás.

## Cómo se usa

1. El botón **"Ayuda"** (arriba) o el **"?"** (abajo a la derecha) abren
   el Centro de Ayuda.

![Paso 1 — Modal de ayuda](img/web-ayuda-paso1.jpg)

2. La pestaña **Esta ventana** muestra la guía rápida de la sección
   actual: pasos numerados + un tip.
3. **Primeros pasos** trae la ruta inicial por rol (Cliente, Comercio,
   Prestador, Repartidor, Admin).
4. **Preguntas** responde lo más común (permisos, contraseña, pedidos
   trabados, cobros, PIN de entrega y reclamos).
5. Se cierra con **Cerrar**, la **×** o la tecla **Escape**.
6. La **campana de notificaciones** vive aparte, en el NAV (ver
   capítulo 40): no es parte de la Ayuda.

## Referencia técnica

- Botón navbar + botón flotante + overlay en
  `resources/views/dashboard.blade.php`.
- Contenido y lógica en `public/js/dashboard-help.js` (sin base de
  datos: 28 guías + primeros pasos + FAQ en el propio archivo).
