# 40. Campana de notificaciones (web y app)

## Qué es

La campana concentra todos los avisos del sistema en un solo lugar,
en la web y en la app. Cada notificación lleva a la pantalla afectada
con un clic y se puede marcar como leída.

## Dónde está

- **Web:** icono 🔔 al final del NAV (arriba a la derecha, junto a tu
  nombre), con contador naranja de no leídas. Se actualiza solo cada
  30 s.
- **App:** icono 🔔 en el encabezado de las pantallas (Inicio,
  Comercios, Mis pedidos, etc.), con el mismo contador.

## Cómo se usa

1. El número indica cuántas tenés sin leer; si no hay número, estás
   al día.

![Paso 1 — Campana con contador](img/web-notif-paso1.jpg)

2. Tocá la campana para abrir el panel con las últimas (icono, título,
   detalle y hace cuánto llegaron); las no leídas se destacan.

![Paso 2 — Panel de notificaciones](img/web-notif-paso2.jpg)

3. Tocá una notificación para ir **directo al detalle**: tu pedido, tu
   solicitud, el trabajo del prestador o el caso de soporte. Al
   abrirla queda como leída y el contador baja solo.
4. **Marcar todas como leídas** limpia el contador de una vez.
5. En la app, tocar la notificación push hace lo mismo.

## Qué notificaciones llegan

| Tipo | Cuándo sale | A quién le llega | Al tocar abre |
|------|---------------|------------------|---------------|
| Pedido Mercado confirmado / en preparación / en camino / entregado / cancelado | Cambia el estado del pedido | Cliente y comercio | Mis Pedidos (cliente) o Pedidos (comercio), web y app |
| Nuevo pedido Mercado | Se crea el pedido | Comercio | Tablero Pedidos |
| Propuesta de servicio (nueva o modificada) | El prestador envía o modifica su propuesta | Cliente | La solicitud en Mis Servicios / solicitud |
| Trabajo asignado / confirmado / en camino / completado / cancelado (Hogar) | Cambia la orden de servicio | Cliente y prestador | La orden o el trabajo |
| Cotización recibida | Un prestador oferta tu solicitud | Cliente | La solicitud |
| Calificación recibida | Te califican | Prestador o comercio | El detalle correspondiente |
| Caso de soporte nuevo | Se crea un caso | Admin principal y asistente asignado | El caso en Consultas y Soporte |
| Respuesta / resolución de caso | Hay respuesta o se resuelve/cierra | Autor del caso, Admin y asistente a cargo | El hilo del caso |
| Asignación a asistente | El Admin te asigna usuarios o visitantes | Asistente | Consultas y Soporte |

## Reglas importantes

- **Mercado Pago verificado o nada:** con Mercado Pago, ni el
  comercio ni el repartidor (web o app) pueden avanzar ni entregar el
  pedido sin cobro verificado ("aún no está acreditado"); efectivo y
  transferencia siguen igual, y cancelar siempre se puede.
- **Cada envío de propuesta avisa:** tanto si es nueva como si el
  prestador la modifica, el cliente recibe la notificación.
- Las notificaciones push de la app llevan al mismo destino que la
  campana.

## Detrás de escena (referencia técnica)

- Web: campana en `resources/views/dashboard.blade.php` (NAV),
  panel + sondeo en `public/js/dashboard-notifications.js`
  (endpoints `GET /notifications/recent`,
  `POST /notifications/read-all|/{id}/read`,
  `GET /contact-inquiries/{id}/detail` para abrir el caso directo).
- App: `mobile/src/components/NotificationBell.tsx` (campana en los
  encabezados) + ruteo por `kind` (`market`/`service`) e `inquiry_id`
  en `notifications.tsx` y `_layout.tsx`.
- Origen: observadores de Eloquent (`MarketOrderObserver`,
  `ServiceOrder*`, `ServiceQuoteObserver` con `kind`) y
  `PushNotifier` (fila en `user_notifications` + push Expo);
  `MarketOrderObserver` se registra en `AppServiceProvider`.
- Puerta de pago: `Order::requiresVerifiedPayment()` /
  `hasVerifiedCharge()`; bloqueo 422 en `OrderController`,
  `ProviderDispatchController` y `DeliveryOrderController` (web y
  API).
