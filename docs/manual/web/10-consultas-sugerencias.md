# 2. Ventana web: Consultas y Soporte

![Consultas y Soporte](img/web-consultas.png)

## Qué es

Ventana única de soporte para todos los roles. Misma pantalla, dos modos
automáticos:

- **Admin → Bandeja**: todos los casos, con filtros por estado, categoría,
  rol y prioridad. Responde en el hilo, cambia estados y cierra.
- **Resto (cliente, prestador, comercio, repartidor) → Mis casos**: solo
  sus propios casos, botón **+ Nuevo caso**, hilo y respuesta propia. No
  hay tabs: el alcance es fijo por rol.

El formulario público de Contactos no se toca: sus mensajes entran como
rol Visitante y se responden por correo automático.

## Cómo se usa (usuario)

1. **+ Nuevo caso**: categoría (consulta, sugerencia, reclamo, pedido,
   pagos, cuenta, error de la app, rubro, otro), prioridad (Normal /
   Urgente), pedido linkeado opcional (tipo + número), mensaje y foto
   opcional.
2. **Mis casos**: filtros por estado, categoría y prioridad; cada fila
   muestra cliente/mensaje, badges de tipo y prioridad, fecha compacta
   (`04/12 10:12`) y estado, sin scroll horizontal.
3. **Ver** abre el detalle: datos, hilo de conversación y caja de
   respuesta. Responder un caso resuelto/cerrado lo **reabre** a En
   proceso automáticamente.

## Cómo se usa (Admin)

1. **Bandeja** con todo + filtro por rol. La columna Prioridad marca los
   urgentes en rojo.
2. **Ver** abre el detalle: hilo completo, respuesta in-app (más
   "Responder por correo" como alternativa) y cambio de estado
   (Nueva → En proceso → Resuelta → Cerrada).
3. Al responder a un registrado le llega **push + badge**; al responder a
   un **visitante** le llega un **correo automático** (ellos no tienen
   cuenta ni push).
4. Al resolver/cerrar un caso de registrado también se le avisa por push.

## Estadísticas de visitas por país (solo Admin)

El botón naranja **"Ver Visitas por País"** (arriba a la derecha, solo
visible para Admin) abre un modal con KPIs (total histórico, promedio
diario, visitas de hoy), filtros Hoy / Últimos 7 días / Mensual, dona por
país, barras de progreso, lista con bandera/visitas/%/promedio diario,
mapa mundial y gráfico de barras SVG con las visitas por día. Los datos
son reales: el middleware `TrackSiteVisit` registra una visita única por
IP y día en `site_visits` (solo landing de invitados), y
`DashboardController` envía `$visitStats` agrupado por país y por día.

## Detrás de escena (referencia técnica)

- Vista: `resources/views/dashboard/sections/consultas-sugerencias.blade.php`
  (`data-ci-mode`/`data-ci-admin`/`data-ci-user-id` deciden el modo).
- JS: `loadContactInquiries()` / `renderContactInquiries()` /
  `submitContactInquiryCase()` / hilo en `public/js/dashboard-app.js`
  (sondeo silencioso cada 8 s solo si la ventana está visible y algo
  cambió); entrada universal desde el modal de Ayuda ("Abrir un caso en
  Soporte").
- API web (sesión): `GET /contact-inquiries` (página
  `consultas-sugerencias`, bandeja), `POST .../status`, `GET/POST
  .../{id}/replies`, más `GET/POST /contact-inquiries/mine[/{id}/replies]`
  (solo auth, alcance por dueño, sin tocar middlewares existentes).
- Modelo `ContactInquiry`: `STATUSES` (new/in_progress/resolved/closed),
  `TYPES` (9 categorías), `PRIORITIES`, `ROLES`, `roleFor()`; hilos en
  `contact_inquiry_replies`; mails en `ContactInquiryReplyMail` (solo
  visitantes).
