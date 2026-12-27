# 39. Flujo: PIN de entrega y disputas

![PIN y reclamo en Mis Pedidos](img/web-mis-pedidos.png)

![PIN y reclamo en la app](img/movil-my-orders.png)

## Qué es

La prueba de entrega y la garantía del comprador, en web y app con el
mismo funcionamiento:

- **PIN de entrega**: código de 4 dígitos que solo ve el comprador.
  El repartidor lo pide en destino y lo ingresa para confirmar; sin PIN
  correcto no hay entrega registrada.
- **Disputa "no me llegó"**: el comprador reporta el problema desde el
  pedido; un administrador media y puede reembolsar vía Mercado Pago.

## PIN de entrega, paso a paso

1. Al confirmarse el pedido se genera un **PIN de 4 dígitos**.
2. El cliente lo ve en **Mis Pedidos** (web y app), dentro de la
   tarjeta del pedido activo, con el botón **Generar nuevo**.

![Paso 2 — PIN visible en Mis Pedidos](img/flujo-pin-paso2.jpg)
3. En destino, el repartidor **ingresa ese PIN** en su terminal para
   marcar entregado. Recién ahí se acredita su tarifa.
4. En **retiro en local**, el cliente lo muestra en el mostrador.
5. **PIN olvidado**: el cliente genera uno nuevo; el anterior deja de
   funcionar y los intentos se resetean.
6. **3 intentos fallidos** marcan el pedido para revisión (posible
   fraude), pero el PIN correcto sigue funcionando: no se bloquea.
7. **Pedido cerrado**: al marcarse entregado, el PIN desaparece de
   **Mis Pedidos** (web y app) y ya no se puede regenerar.

> El PIN nunca viaja al repartidor ni al comercio por el sistema: solo
> lo ve el comprador. El comercio y el repartidor reciben únicamente un
> aviso de que el pedido tiene PIN.

## Disputa y reembolso, paso a paso

1. El comprador toca **Reportar problema** dentro del pedido (desde
   confirmado hasta entregado) y cuenta qué pasó. Solo una disputa
   abierta por pedido; si ya hay una, se reutiliza.

![Paso 1 — Botón Reportar problema](img/flujo-disputa-paso1.jpg)

2. El pedido sigue su curso normal: la disputa vive aparte y no lo
   frena.
3. El **administrador** ve la bandeja de disputas con el pedido, el
   cliente y el motivo, y resuelve:
   - **Reembolsar** (total o parcial) vía Mercado Pago, directo al
     medio con que se pagó.
   - **Liberar** (el reclamo no procede; el dinero sigue su curso).
   - **Rechazar** el reclamo.
4. **Cancelación temprana**: si el cliente cancela antes de que el
   comercio confirme y ya había pagado por Mercado Pago, el reembolso
   total es **automático**.

## Si algo falla

- **PIN inválido**: verificar el vigente en Mis Pedidos (quizás se
  generó uno nuevo); a los 3 intentos el caso queda marcado para
  revisión.
- **Reembolso que no impacta**: si Mercado Pago no responde, la disputa
  queda abierta para gestión manual; la cancelación o entrega nunca se
  rompen por un fallo de reembolso.

## Detrás de escena (referencia técnica)

- PIN: `orders.delivery_pin` (+ `delivery_pin_attempts`); se genera al
  crear si viene vacío; el comercio/repartidor solo reciben
  `has_delivery_pin`.
- API web: `POST /api/orders/{id}/delivery-pin/regenerate`,
  `POST /api/orders/{id}/disputes`,
  `GET /api/admin/disputes`,
  `POST /api/admin/disputes/{id}/resolve`.
- API móvil: `POST /market/orders/{id}/delivery-pin/regenerate`,
  `POST /market/orders/{id}/disputes`.
- Lógica en `App\Services\OrderDisputeService`; reembolso vía
  `MercadoPagoGateway::refundPayment()` con token del vendedor si hay
  split; monto registrado en `charges.refunded_amount`.
