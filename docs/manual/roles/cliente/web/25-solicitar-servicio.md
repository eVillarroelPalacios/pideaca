# 27. Ventana web: Solicitudes (buscar prestador)

![Solicitudes](img/web-solicitar-servicio.png)

## Qué es

El buscador de prestadores del cliente: tarjetas por rubro con foto,
calificación y promo, con favoritos, filtros y búsqueda. Desde acá nacen
las urgencias, citas y presupuestos.

## Cómo se usa

1. Buscador por texto + filtros; tabs de favoritos y todos.

![Paso 1 — Buscador y tarjetas de prestadores](img/web-solicitar-paso1.jpg)

2. Cada tarjeta lleva a pedir: urgencia directa (botón 🚨 prendido solo
   si el prestador está dentro de su horario de atención), cita
   programada o presupuesto (con fotos/video y contexto dinámico).
3. La tarjeta muestra la promo vigente del prestador (Mis Promociones,
   solo Hogar) o su texto legacy; el medio de pago de la urgencia es
   Mercado Pago o Efectivo.
4. El seguimiento posterior vive en Mis Pedidos / Mis Servicios.

## Detrás de escena (referencia técnica)

- Vista: `dashboard.sections.solicitar-servicio`.
- JS: `loadProviders()`, `fdSubscribeToProvider` en el bundle.
- API: `/api/v1/service-providers`, favoritos, creación de urgencias,
  citas y presupuestos con adjuntos (`UploadFiles` con reintento).
