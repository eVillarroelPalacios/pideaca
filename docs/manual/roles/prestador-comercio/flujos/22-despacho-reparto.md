# 16. Flujo: despacho y reparto

## Paso a paso

1. **El pedido queda listo.** El comercio lo marca listo en Pedidos
   (capítulo 6); según su modalidad sale a su **lista de confianza** o al
   **pool general** (nunca se libera solo por tiempo).

![Paso 1 — Pedido listo en el Centro de Despacho](img/flujo-despacho-paso1.jpg)

2. **La urgencia nace habilitada solo en horario.** El botón 🚨 de la
   tarjeta solo está prendido si el prestador está dentro de su horario
   de atención (Horarios de Atención en su perfil); fuera de horario el
   cliente pide cita o presupuesto.
2. **El repartidor lo toma.** En su Terminal (capítulo 8) ve la oferta con
   origen, destino y tarifa; al aceptar pasa a En Curso.

![Paso 2 — El repartidor toma la oferta](img/flujo-despacho-paso2.jpg)

3. **Retiro.** En el comercio retira el pedido y lo marca retirado en
   su terminal.
4. **Entrega y cobro.** Entrega en destino, ingresa el **PIN** que le
   dicta el cliente para confirmar (capítulo 39) y cobra según el
   medio del pedido (el repartidor se queda con el 100% del envío).

![Paso 4 — Entrega con PIN](img/flujo-despacho-paso4.jpg)

5. **Calificación mutua** y cierre; el dinero va a billeteras (capítulo 9).

## Si algo falla

- **Sin ofertas:** verificar estar EN LÍNEA, vehículo configurado y zona
  de cobertura; en despacho cerrado, pedir al comercio que agregue a la
  lista de confianza.
- **PIN inválido:** lo ve el cliente en su pedido; reintentar con el
  vigente (es por pedido). A los 3 intentos el caso queda marcado para
  revisión (capítulo 39).

## Referencia técnica

- API: `/api/v1/delivery/orders` (disponibles), `/orders/mine`
  (asignados), take/pickup/confirm, wallet y retiros del repartidor.
- Móvil: pantallas de Reparto (mismo flujo con token Bearer).
