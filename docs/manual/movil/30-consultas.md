# 4. Pantalla móvil: Consultas y Soporte

![Consultas y Soporte en la app](img/movil-consultas.png)

## Qué es

La ventana única de soporte en la app (espejo de la ventana web del
capítulo 2). Misma pantalla para todos, configurada por rol:

- **Admin principal → Bandeja total**: todos los casos + filtro por
  rol + estadísticas + asignación a asistentes.
- **Asistente (secundario de la cuenta del Admin con la página) →
  Bandeja recortada**: solo los casos de sus usuarios y visitantes
  asignados; responde y resuelve, pero no crea casos.
- **Resto → Mis casos**: solo los propios + **+ Nuevo caso**.

## Cómo se usa

1. El encabezado muestra Bandeja o Mis casos con sus conteos (sin tabs:
   el alcance es fijo).
2. Combos de filtro por estado (Todas, Nuevas, En proceso, Resueltas,
   Cerradas), categoría, prioridad y —solo Admin— rol.
3. **+ Nuevo caso** (todos menos Admin): categoría, prioridad, pedido
   linkeado opcional, mensaje y foto opcional de galería.
4. Cada tarjeta muestra nombre, estado, tipo, fecha, mensaje, correo,
   badge de Urgente, respuestas (💬) y rol; tocarla abre el detalle
   (`/contact-inquiry/[id]`) con el hilo, caja de respuesta, foto y —
   solo Admin— cambio de estado.
5. Responder un caso resuelto/cerrado lo **reabre** a En proceso. Cada
   respuesta del Admin llega con **push + badge** en el icono.
6. El botón naranja **"Ver Visitas por País"** (solo Admin) abre el modal
   de estadísticas reales: KPIs, filtros Hoy/7d/Mensual, distribución por
   país con totales y promedio diario, mapa y barras por día.
7. **Actualizar** recarga manual; además la lista se sondea sola cada 8 s
   mientras la pantalla está enfocada (solo repinta si algo cambió).
8. La **campana 🔔** del encabezado muestra las no leídas y abre cada
   aviso en su detalle (pedido, solicitud, trabajo o caso). Ver
   capítulo 40.
9. Desde **Ayuda en línea** hay botón "Abrir un caso".

## Referencia técnica

- Pantallas: `mobile/src/app/contact-inquiries.tsx`,
  `mobile/src/app/contact-inquiry/[id].tsx` (Expo Router).
- Etiquetas y alcances: `mobile/src/lib/contactInquiries.ts`.
- Datos: `api.contactInquiries()`, `createContactInquiry()`,
  `replyContactInquiry()` (`/api/mobile/v1/contact-inquiries`, Bearer;
  la bandeja es solo Admin, el resto ve sus casos).
- Estadísticas: `api.contactInquiryVisitStats()`
  (`GET /api/mobile/v1/contact-inquiries/visits-stats` con Bearer,
  misma fuente que el modal web, solo Admin).
- Sin librerías nativas nuevas: modal con `Modal` de React Native y mapa
  estilizado con vistas (para no exigir development build).
