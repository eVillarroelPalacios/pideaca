# 2. Ventana web: Consultas y Soporte

![Consultas y Soporte](img/web-consultas.png)

## Qué es

Ventana única de soporte para todos los roles. Misma pantalla, tres
vistas automáticas:

- **Admin principal → Bandeja total**: todos los casos de todos los
  usuarios, con filtros por estado, categoría, rol, prioridad y
  Asistente Asignado. Responde en el hilo, cambia estados, cierra y
  reparte trabajo a sus asistentes.
- **Asistente (usuario secundario de la cuenta del Admin, con la página
  Consultas y Soporte) → Bandeja recortada**: solo los casos de los
  usuarios y visitantes que tiene asignados. Responde y resuelve, pero
  **no** crea casos ni ve botones de Admin (ni Asignar, ni Visitas,
  ni filtro/columna de asignado).
- **Resto (cliente, prestador, comercio, repartidor) → Mis casos**: solo
  sus propios casos, botón **+ Nuevo caso**, hilo y respuesta propia. No
  hay tabs: el alcance es fijo por rol. En este modo no se ve el filtro
  de Rol.

El formulario público de Contactos no se toca: sus mensajes entran como
rol Visitante y se responden por correo automático.

## Cómo se usa (usuario)

1. **+ Nuevo caso** (solo en Mis casos): categoría (consulta,
   sugerencia, reclamo, pedido, pagos, cuenta, error de la app, rubro,
   otro), prioridad (Normal / Urgente), pedido linkeado opcional (tipo +
   número), mensaje y foto opcional. Al crearlo se avisa con campana al
   Admin principal y a tu asistente asignado, si tenés.

![Paso 1 — Bandeja, filtros y botón Nuevo caso](img/web-consultas-paso1.jpg)

2. **Mis casos**: filtros por estado, categoría y prioridad; cada grupo
   muestra usuario, casos y cuántos siguen activos.
3. **Ver casos** despliega el historial del usuario y **Ver** abre el
   detalle: datos, hilo de conversación y caja de respuesta. Responder
   un caso resuelto/cerrado lo **reabre** a En proceso automáticamente.

## Cómo se usa (Admin: asignar a Asistentes)

1. Botón **"Asignar a Asistentes"** (arriba a la derecha, solo Admin
   principal) abre el modal **Asignar Clientes a Asistentes**.

![Paso 1 — Modal Asignar a Asistentes](img/web-consultas-asignar-paso1.jpg)

2. Elegí el asistente (combo con los secundarios de tu cuenta que
   tienen la página, `Nombre - email`): se tildan solos sus usuarios
   actuales.
3. La tabla lista usuarios con checkbox, nombre/correo, tipo, estado y
   asistente actual; los ya asignados a **otro** asistente no tienen
   check (primero hay que liberarlos desde su asistente).
4. Filtros por tipo de usuario y estado. La vista **Solo visitantes**
   hace lo mismo con los emails sin cuenta (no aparecen si no hay
   asistente elegido).
5. **Guardar Asignación** asigna los tildados nuevos y libera los
   destildados del asistente; el asistente recibe push. **Cancelar**
   cierra sin guardar.
6. Los casos **actuales y futuros** de esos usuarios (o emails) le
   aparecen al asistente automáticamente; en la tabla se ven con su
   badge y el filtro **Asistente Asignado** (Todos / Sin asignar /
   cada uno) los separa.

## Cómo se usa (Asistente)

1. Entrá con tu propia clave (el secundario hereda la activación del
   titular, no necesita correo propio).
2. Ves tu bandeja recortada con tus usuarios y sus casos; el resto de
   filtros funciona igual sobre lo tuyo.
3. Respondé y cambiá estados como el Admin, pero solo en lo tuyo. Para
   ser asistente el usuario debe ser secundario de la cuenta del Admin
   y tener la página Consultas y Soporte (se gestiona en Usuarios).

## Cómo se usa (Admin: hilo y avisos)

1. **Ver** abre el detalle: hilo completo, respuesta in-app (más
   "Responder por correo" como alternativa) y cambio de estado
   (Nueva → En proceso → Resuelta → Cerrada).
2. Al responder a un registrado le llega **push + badge**; al responder a
   un **visitante** le llega un **correo automático** (ellos no tienen
   cuenta ni push). Lo mismo vale para las respuestas de un asistente.
3. Al resolver/cerrar un caso de registrado también se le avisa por push.

## Estadísticas de visitas por país (solo Admin principal)

El botón naranja **"Ver Visitas por País"** (arriba a la derecha, solo
visible para el Admin principal) abre un modal con KPIs (total
histórico, promedio diario, visitas de hoy), filtros Hoy / Últimos 7
días / Mensual, dona por país, barras de progreso, lista con
bandera/visitas/%/promedio diario, mapa mundial y gráfico de barras
SVG con las visitas por día. Los datos son reales: el middleware
`TrackSiteVisit` registra una visita única por IP y día en `site_visits`
(solo landing de invitados), y `DashboardController` envía
`$visitStats` agrupado por país y por día.

## Detrás de escena (referencia técnica)

- Vista: `resources/views/dashboard/sections/consultas-sugerencias.blade.php`
  (`data-ci-mode`/`data-ci-admin`/`data-ci-user-id` deciden el modo;
  `isAdminPrincipal()` / `isSupportAssistant()` en `User`).
- JS: `loadContactInquiries()` / `renderContactInquiries()` /
  `submitContactInquiryCase()` / hilo / modal de asignación en
  `public/js/dashboard-app.js` (sondeo silencioso cada 8 s solo si la
  ventana está visible y algo cambió); entrada universal desde el
  modal de Ayuda ("Abrir un caso en Soporte").
- API web (sesión): `GET /contact-inquiries` (página
  `consultas-sugerencias`, bandeja recortada por rol),
  `POST .../status`, `GET/POST .../{id}/replies`, más
  `GET/POST /contact-inquiries/mine[/{id}/replies]`
  (solo auth, alcance por dueño, sin tocar middlewares existentes).
- Asignación (solo Admin principal):
  `GET /contact-inquiries-assignees` (secundarios con la página),
  `GET /contact-inquiries-users` (clientes con tipo/estado/asistente),
  `POST .../users/assign-modal`, `GET /contact-inquiries-visitors`
  (emails con conteos) y `POST .../visitors/assign-modal`.
  Columnas `users.assigned_assistant_id` y tabla
  `visitor_assistant_assignments` (email → asistente).
- Modelo `ContactInquiry`: `STATUSES` (new/in_progress/resolved/closed),
  `TYPES` (9 categorías), `PRIORITIES`, `ROLES`, `roleFor()`; hilos en
  `contact_inquiry_replies`; mails en `ContactInquiryReplyMail` (solo
  visitantes).
