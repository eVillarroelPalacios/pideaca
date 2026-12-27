/**
 * Ayuda en linea del panel (Fase 1): boton "?" por ventana + Centro de Ayuda.
 *
 * Sin base de datos: todo el contenido vive en este archivo. Sin tocar
 * dashboard-app.js: la seccion visible se detecta por DOM y el overlay es
 * propio (no reutiliza funciones del panel).
 */
(function () {
  'use strict';

  var SECTION_HELP = {
    'perfil': { title: 'Mi Perfil', steps: ['Completá tu dirección (país, provincia, calle y número) para presupuestos y envíos: al guardarla queda ubicada en el mapa y así aparecés en las búsquedas por cercanía.', 'Subí tu foto y verificá que tu correo y teléfono estén bien.', 'En el panel Billetera cargá tus cuentas de cobro; si tenés vidriera o sos repartidor, conectá tu Mercado Pago para habilitar la operatoria. Los cobros los recauda PideAca y se liquidan después.', 'Como prestador de Hogar titular, en Mis Promociones creá tus descuentos (se muestran solos en tu tarjeta) y en Mis Pagos ves tu plan, tu deuda y tus facturas.', 'Si gestionás una cuenta (Admin), elegila arriba para cambiar de contexto.'], tip: 'Sin dirección cargada, varias funciones piden completarla primero.' },
    'usuarios': { title: 'Gestión de Usuarios', steps: ['La tabla muestra todos los usuarios: filtrá por nombre, correo o rol.', 'Crear usuario: botón Nuevo, completá datos y asignale tipo y páginas.', 'El botón de páginas define a qué ventanas entra cada usuario.', 'Los secundarios comparten el email del titular (máx. 3) y heredan su activación: entran con su propia clave.', 'Para que un secundario sea Asistente de soporte necesita tipo no-Admin y la página Consultas y Soporte.'], tip: 'Un usuario sin páginas asignadas ve el panel vacío.' },
    'tipo-usuarios': { title: 'Tipos de Usuario', steps: ['Cada tipo (Admin, Cliente, Comercio…) define un rol dentro del sistema.', 'Creá o editá tipos con su descripción.', 'Asigná el tipo al crear o editar cada usuario.'], tip: 'No borres un tipo que tenga usuarios asignados.' },
    'estados-usuarios': { title: 'Estados de Usuario', steps: ['Los estados (Activo, Inactivo…) controlan quién puede entrar.', 'Un usuario Inactivo no puede iniciar sesión.', 'Cambiá el estado desde la fila del usuario.'], tip: 'Para suspender a alguien, pasalo a Inactivo en vez de borrarlo.' },
    'modulos': { title: 'Módulos', steps: ['Los módulos agrupan las ventanas del menú (Hogar, Mercado, Administrar…).', 'Podés crear, renombrar y ordenar módulos.', 'Cada módulo muestra solo sus páginas con contenido habilitado.'], tip: 'El módulo Administrar siempre va al final del menú.' },
    'paginas': { title: 'Páginas', steps: ['Cada página es una ventana del panel con su URL interna.', 'Asigná páginas a módulos y a usuarios (permisos).', 'Una página sin URL muestra "pronto" en el menú.'], tip: 'Los permisos se asignan por usuario en Gestión de Usuarios.' },
    'grupos': { title: 'Grupos', steps: ['Los grupos organizan a los usuarios (familias, equipos, sucursales).', 'Creá grupos con nombre y estado.', 'Asigná usuarios al grupo desde sus fichas.'], tip: 'Los reportes Hogar se filtran por grupo.' },
    'estados-grupos': { title: 'Estados de Grupos', steps: ['Definen si un grupo está activo o no.', 'Los grupos inactivos no aparecen en selectores.', 'Cambiá el estado desde la fila del grupo.'], tip: 'Revisá esto si un grupo "desapareció" de un selector.' },
    'sub-grupos': { title: 'Subgrupos', steps: ['Subdividen un grupo en partes más chicas.', 'Cada subgrupo cuelga de un grupo padre.', 'Se usan para clasificar servicios y reportes.'], tip: 'Primero tiene que existir el grupo padre.' },
    'consultas-sugerencias': { title: 'Consultas y Soporte', steps: ['Ventana única con tres vistas: el Admin principal ve la Bandeja total, el Asistente ve solo los casos de sus usuarios asignados, y el resto ve Mis casos.', 'Mis casos: botón + Nuevo caso (categoría, prioridad, pedido linkeado y foto opcional), filtros por estado, categoría y prioridad. Solo acá se crean casos.', 'Bandeja del Admin: tabla agrupada por usuario con filtros por estado, categoría, rol, prioridad y Asistente Asignado; "Ver casos" despliega el historial y abre el detalle.', 'Asignar a Asistentes (solo Admin): modal para repartir usuarios completos y visitantes (por email) entre los secundarios de tu cuenta; los casos actuales y futuros los siguen solos.', 'El Asistente responde y resuelve sus casos, pero no crea casos ni ve botones de Admin.', 'El botón "Ver Visitas por País" (solo Admin) muestra de dónde viene el tráfico.'], tip: 'Los visitantes sin cuenta los atiende el Admin o el asistente que tenga su email asignado; se les responde por correo.' },
    'comercios': { title: 'Comercios', steps: ['Lista de comercios con envío a domicilio.', 'Cada comercio tiene tienda, catálogo y zona de cobertura.', 'Desde acá armás tu pedido como cliente.'], tip: 'Usá el buscador y los favoritos para encontrar rápido tus tiendas.' },
    'mi-catalogo': { title: 'Mi Catálogo', steps: ['Cargá tus productos con foto, precio y stock.', 'Organizalos por rubro para que se vean bien en la tienda.', 'Lo que publiques acá aparece en tu vidriera.'], tip: 'Sin foto ni precio, el producto no se publica.' },
    'inventario': { title: 'Inventario', steps: ['Controlá stock por producto e insumo.', 'Registrá entradas y salidas para no vender sin stock.', 'Activá el control de inventario si tu comercio lo usa.'], tip: 'El stock en cero pausa la venta de ese producto.' },
    'unidades-medida': { title: 'Unidades de Medida', steps: ['Catálogo de unidades (kg, litro, unidad…).', 'Se usan al cargar productos e insumos.', 'No borres una unidad que ya esté en uso.'], tip: 'Pedí al Admin que agregue la que te falte.' },
    'tipo-monedas': { title: 'Tipos de Moneda', steps: ['Monedas habilitadas del sistema ($, USD…).', 'Cada precio y billetera usa una de estas monedas.', 'El Admin define cuáles están activas.'], tip: 'Si tu moneda no aparece, pedila al Admin.' },
    'pedidos': { title: 'Pedidos (Despacho)', steps: ['Tablero de pedidos del mercado para preparar y despachar.', 'Cada pedido muestra cliente, items y estado.', 'Avanzá el estado a medida que lo preparás y entregás.'], tip: 'Los pedidos nuevos suenan/llegan primero: atendelos en orden.' },
    'mis-pedidos': { title: 'Mis Pedidos', steps: ['Acá ves todo lo que compraste y su estado.', 'Tocá un pedido para ver el detalle y el repartidor.', 'Cada pedido activo muestra su PIN de entrega de 4 dígitos: mostráselo al repartidor para que confirme la entrega (en retiro en local, mostralo en el mostrador).', 'Si lo olvidaste, generá uno nuevo: el anterior deja de funcionar.', 'Si algo salió mal, usá "Reportar problema" en el pedido: un administrador lo revisa y puede reembolsarte.', 'Calificá cuando lo recibas.'], tip: 'El PIN solo lo ves vos: ni el repartidor ni el comercio lo reciben por el sistema. Al cerrarse el pedido, el PIN desaparece de tu pantalla.' },
    'repartidor': { title: 'Repartidor', steps: ['Ponete EN LÍNEA para recibir ofertas de reparto.', 'Configurá vehículo y zona de cobertura primero.', 'Aceptá, retirá, entregá y cobrá tu ganancia.', 'Para marcar la entrega, pedile al cliente su PIN de 4 dígitos e ingresalo: sin PIN correcto no se confirma.', 'Si fallás 3 veces, el pedido se marca para revisión: pedile al cliente que genere uno nuevo.', 'Pedí el retiro de tu saldo disponible cuando quieras.'], tip: 'Sin vehículo configurado no te llegan pedidos.' },
    'reportes-repartidor': { title: 'Reportes Repartidor', steps: ['Rendimiento de repartos: viajes, ganancias y aceptación.', 'Filtrá por período para ver tu evolución.', 'La calificación sale de los clientes.'], tip: 'Baja aceptación = menos ofertas. Mantenete en línea.' },
    'ordenes-servicio': { title: 'Órdenes de Servicio', steps: ['Trabajos de prestadores (plomero, electricista…).', 'Cada orden tiene estado: pendiente, en curso, terminada.', 'El cliente la sigue desde Mis Servicios.'], tip: 'Actualizá el estado para que el cliente vea el avance.' },
    'ordenes-gestion': { title: 'Órdenes y Gestión', steps: ['Vista de gestión de todas las órdenes de servicio.', 'Asigná, priorizá y cerrá órdenes.', 'Filtrá por estado para ver qué está pendiente.'], tip: 'Las pendientes hace días conviene reasignarlas.' },
    'gestionar-solicitudes': { title: 'Gestionar Solicitudes', steps: ['Solicitudes que te llegan como prestador.', 'Aceptá o rechazá cada una con su motivo.', 'Al aceptar se genera la orden de servicio.'], tip: 'Respondé rápido: las solicitudes vencen.' },
    'solicitar-servicio': { title: 'Solicitar Servicio', steps: ['Buscá prestadores por rubro o cercanía.', 'Con el Filtro de distancia elegí Por distancia, fijá el Radio (1 a 50 km), escribí tu Ubicación de referencia y Aplicá: solo aparecen los que están dentro del radio.', 'El botón de urgencia (🚨) solo está prendido si el prestador está dentro de su horario de atención; fuera de horario pedí cita o presupuesto.', 'La tarjeta muestra la promo vigente del prestador, si tiene.', 'Elegí medio de pago de la tarifa base: Mercado Pago o Efectivo.', 'Pedí presupuesto describiendo lo que necesitás y coordiná día y hora desde la solicitud.'], tip: 'Cuantos más detalles pongas, mejor el presupuesto.' },
    'mis-servicios': { title: 'Mis Servicios', steps: ['Tus contrataciones y su estado.', 'Seguí cada trabajo y chateá con el prestador.', 'Calificá al terminar.'], tip: 'Todo tu historial queda guardado acá.' },
    'reportes': { title: 'Reportes', steps: ['Tablero general de reportes del sistema.', 'Elegí el reporte y el período.', 'Exportá o imprimí lo que necesites.'], tip: 'Los reportes salen con los datos al día.' },
    'reportes-hogar': { title: 'Reportes Hogar', steps: ['Consumos y gastos del hogar por grupo.', 'Compará períodos para detectar subas.', 'Filtrá por grupo o subgrupo.'], tip: 'Útil para dividir gastos del grupo.' },
    'dinero': { title: 'Dinero (Admin)', steps: ['Backoffice de pagos: comisiones, liquidaciones y cobros.', 'Verificá los cobros pendientes de acreditación.', 'Transferí a prestadores de Hogar y Comercio el neto de cobros aprobados por Mercado Pago recaudados por PideAca.', 'Planes Hogar: creá planes en ARS o EUR, suscribí prestadores con el buscador por país, y gestioná la lista de suscriptos (dar de baja no borra nada).', 'La matriz PideAca concentra las cuentas del sistema.'], tip: 'Solo Admin: cada movimiento queda auditado.' },
    'billetera': { title: 'Billetera de cobro', steps: ['Cargá tus cuentas (titular + CBU/alias); la primera queda predeterminada.', 'Si tenés vidriera, conectá tu Mercado Pago para habilitar la operatoria: los cobros los recauda PideAca y se liquidan al prestador desde Dinero.', 'Pedí los retiros de tu saldo contra tus cuentas cargadas.'], tip: 'Sin billetera activa no podés operar: cargá al menos una.' },
    'billeteras-pais': { title: 'Billeteras por País', steps: ['Cuentas donde cobrás, una por moneda.', 'La primera queda como predeterminada.', 'Las liquidaciones llegan a tu billetera.'], tip: 'Verificá que tu CBU/alias esté bien antes de pedir un retiro.' },
    'finanzas': { title: 'Finanzas', steps: ['Salud financiera de tu negocio: costos y márgenes.', 'Revisá qué productos dejan más ganancia.', 'Ajustá precios según el costo real.'], tip: 'Cargá bien los costos para que el margen sea real.' },
    'retencion': { title: 'Retención', steps: ['Clientes en riesgo y acciones de recupero.', 'Enviá el mensaje de recuperación sugerido.', 'Medí cuántos vuelven.'], tip: 'Reaccioná a tiempo: un cliente perdido cuesta más.' },
    'suscripciones': { title: 'Suscripciones', steps: ['Planes Hogar con facturación periódica.', 'Emití facturas y controlá mora y suspensiones.', 'Los pedidos se generan solos al vencer.'], tip: 'A los 15 días de mora el plan se suspende solo.' },
    'mis-suscripciones': { title: 'Mis Suscripciones', steps: ['Tus planes activos y próximos vencimientos.', 'Pagá desde acá para evitar la suspensión.', 'Darte de baja es desde esta misma pantalla.'], tip: 'Pagá antes del vencimiento y no se corta el servicio.' },
    'inicio-cliente': { title: 'Inicio (Cliente)', steps: ['Elegí Pedir comida para ir a los comercios.', 'Elegí Necesito un servicio para buscar prestador.', 'Con Mis pedidos seguís tus compras.'], tip: 'Esta es tu pantalla inicial: volvé con el logo o el menú.' },
  };

  var FIRST_STEPS = [
    { role: 'Cliente', steps: ['Empezá en tu Inicio: elegí Pedir comida o Necesito un servicio.', 'Completá tu dirección en Mi Perfil.', 'Armá tu primer pedido y seguilo en Mis pedidos.'] },
    { role: 'Comercio', steps: ['Cargá tu catálogo con fotos y precios.', 'Verificá tu zona de cobertura.', 'Atendé los pedidos del tablero en orden.'] },
    { role: 'Prestador', steps: ['Completá Mis Servicios con tus rubros.', 'Respondé las solicitudes que te lleguen.', 'Actualizá cada orden hasta cerrarla.'] },
    { role: 'Repartidor', steps: ['Configurá vehículo y zona de cobertura.', 'Ponete EN LÍNEA en la Terminal.', 'Aceptá, entregá y retirá tu saldo.'] },
    { role: 'Admin', steps: ['Creá usuarios y asignales páginas.', 'Cargá catálogos base (monedas, unidades, tipos).', 'Controlá Dinero y las visitas del sitio.'] }
  ];

  var FAQ = [
    { q: 'No veo una ventana en mi menú', a: 'Pedile al Admin que te asigne esa página en Gestión de Usuarios. Sin página asignada, la ventana no aparece.' },
    { q: 'Olvidé mi contraseña', a: 'En la pantalla de ingreso tocá "¿Olvidaste tu contraseña?" y seguí el correo de recuperación.' },
    { q: 'Un pedido quedó trabado', a: 'Revisá su estado en Mis Pedidos (cliente) o en Pedidos (comercio). Si no avanza, abrí un caso en Consultas y Soporte.' },
    { q: '¿Cómo cobro lo que gané?', a: 'Los cobros con Mercado Pago los recauda PideAca y se liquidan a tu favor; en Billetera o Mi Dinero seguís tus liquidaciones y pedís el retiro a tu cuenta cargada. Verificá CBU/alias antes.' },
    { q: 'No me llegan pedidos (repartidor)', a: 'Verificá: vehículo configurado, zona con comercios, estado EN LÍNEA y buena aceptación.' },
    { q: '¿Cómo publico un producto?', a: 'En Mi Catálogo: foto, precio, stock y rubro. Sin esos datos no se publica.' },
    { q: '¿Qué significan los estados del pedido?', a: 'Pendiente → en preparación → en camino → entregado. Se avanzan solos o desde el tablero.' },
    { q: '¿Por qué no puedo pedir una urgencia a un prestador?', a: 'El botón de urgencia solo se prende dentro de su horario de atención (Mi Perfil → Horarios de Atención del prestador). Fuera de horario podés pedir cita programada o presupuesto.' },
    { q: '¿Cómo doy de baja a un prestador de su plan?', a: 'En Dinero → Planes Hogar, buscá al prestador en “Prestadores suscriptos” y tocá Dar de baja. Deja de facturar períodos nuevos; las facturas emitidas se mantienen. Para cambiarlo de plan: dalo de baja y suscribilo al nuevo.' },
    { q: '¿Qué es el PIN de entrega?', a: 'Un código de 4 dígitos que solo ves vos en Mis Pedidos. El repartidor te lo pide para confirmar la entrega; si lo olvidaste, generá uno nuevo desde el pedido. Cuando el pedido se cierra, el PIN desaparece de tu pantalla.' },
    { q: 'No me llegó el pedido, ¿cómo reclamo?', a: 'En Mis Pedidos tocá "Reportar problema" dentro del pedido y contá qué pasó. Un administrador lo revisa y puede reembolsarte total o parcialmente a tu Mercado Pago. Si cancelás antes de que el comercio confirme, el reembolso es automático.' },
    { q: '¿Cómo publico una promoción de mi comercio?', a: 'Como prestador titular, andá a Mi Perfil → Mis Promociones: creá la promo (porcentaje o monto, a qué aplica y vigencia). Se muestra sola en tu tarjeta. Sin promos, se muestra el texto libre de Datos del Negocio.' },
    { q: '¿Dónde veo mis facturas del plan Hogar?', a: 'En Mi Perfil → Mis Pagos: tu plan vigente, el estado de tu cuenta y cada factura con monto, período y vencimiento. Para pagar coordiná con el equipo PideAca.' },
    { q: 'Pagué con Mercado Pago pero el pedido no avanza', a: 'Con Mercado Pago el pedido (y su reparto) solo avanzan con el cobro verificado. Si pagaste recién, esperá unos segundos y usá "Verificar ahora". Sin pago acreditado no se puede confirmar, preparar ni entregar.' },
    { q: '¿Qué es la campana de notificaciones?', a: 'Es el centro de avisos (arriba a la derecha, junto a tu nombre). El número indica cuántas tenés sin leer y se actualiza solo. Al abrirla ves las últimas con su icono y hace cuánto llegaron; tocar una te lleva directo a la ventana afectada (el pedido, la solicitud o el caso de soporte) y la marca como leída. "Marcar todas como leídas" limpia el contador.' },
    { q: 'Envié o modifiqué una propuesta y el cliente no se entera', a: 'Cada vez que enviás una propuesta (nueva o modificada) el cliente recibe una notificación con campana que abre su solicitud. Si no la ve, pedile que revise la campana o sus notificaciones push.' },
    { q: '¿Cómo filtro prestadores por distancia?', a: 'En el buscador abrí el Filtro de distancia, elegí Por distancia, fijá el Radio (1 a 50 km), escribí tu Ubicación de referencia y tocá Aplicar. Solo aparecen los que están dentro del radio; el contador muestra cuántos pasaron el filtro.' },
    { q: 'Un prestador no me aparece con el filtro de distancia', a: 'Si está fuera del radio es lo esperado: el filtro excluye todo lo que excede la distancia. Si debería estar cerca, pedile que revise su Mi Dirección (calle y número exactos) y la vuelva a guardar para actualizar su punto en el mapa.' },
    { q: '¿A quién pregunto si no está acá?', a: 'Abrí un caso en Consultas y Soporte: elegí categoría y prioridad y te respondemos con seguimiento.' },
    { q: '¿Cómo asigno usuarios a un asistente?', a: 'En Consultas y Soporte tocá "Asignar a Asistentes", elegí al asistente (secundario de tu cuenta), tildá usuarios o pasá a la vista Solo visitantes para los emails sin cuenta, y Guardar Asignación. Los casos actuales y futuros de esos usuarios los ve ese asistente.' },
    { q: 'Soy asistente, ¿qué veo en Soporte?', a: 'Solo los casos de los usuarios y visitantes que te asignaron, con sus filtros. Podés responder y cambiar estados, pero no crear casos ni asignar.' },
    { q: '¿Cómo abro un caso de soporte?', a: 'En Consultas y Soporte tocá "+ Nuevo caso", elegí la categoría (pedido, pagos, cuenta, error de la app u otra), contá qué pasó y, si querés, linkeá el pedido y adjuntá una foto.' },
    { q: '¿Cómo sigo mi caso?', a: 'En "Mis casos" ves el estado (Nueva, En proceso, Resuelta, Cerrada) y la conversación completa.' },
    { q: 'Respondieron mi caso pero sigue sin resolverse', a: 'Respondé en el mismo hilo: el caso se reabre solo a En proceso y el equipo lo retoma.' },
    { q: 'Escribí por el formulario web sin tener cuenta', a: 'Te respondemos por correo a la dirección que dejaste.' },
  ];

  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"]/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c];
    });
  }

  function currentKey() {
    var sections = document.querySelectorAll('.dash-section');
    for (var i = 0; i < sections.length; i++) {
      if (sections[i].style.display !== 'none' && sections[i].id.indexOf('dash-') === 0) {
        var key = sections[i].id.slice(5);
        if (key === '/repartidor/reportes' || key === 'repartidor/reportes') key = 'reportes-repartidor';
        // En Mi Perfil, el "?" sigue al panel activo (Billetera tiene guía propia).
        if (key === 'perfil') {
          var panel = document.querySelector('.profile-panel.active');
          var panelKey = panel ? panel.getAttribute('data-panel') : null;
          if (panelKey === 'billetera' && SECTION_HELP.billetera) return 'billetera';
        }
        return key;
      }
    }
    return 'perfil';
  }

  function sectionGuide(key) {
    return SECTION_HELP[key] || {
      title: 'Esta ventana',
      steps: ['Explorá las opciones y filtros de la parte superior.', 'Tocá cada fila o tarjeta para ver su detalle.', 'Usá Actualizar si los datos parecen viejos.'],
      tip: 'Si algo no aparece, puede ser un permiso: consultá al Admin.'
    };
  }

  function guideHtml(key) {
    var g = sectionGuide(key);
    var html = '<p style="font-size:13px;color:#6b7280;margin:0 0 10px;">Guía rápida: <strong style="color:#0c2a4d;">' + esc(g.title) + '</strong></p>';
    html += '<ol style="margin:0 0 10px;padding-left:20px;list-style-type:decimal;font-size:13px;color:#374151;line-height:1.7;">';
    for (var i = 0; i < g.steps.length; i++) {
      html += '<li>' + esc(g.steps[i]) + '</li>';
    }
    html += '</ol>';
    html += '<p style="font-size:12px;background:#fffbeb;border:1px solid #fde68a;border-radius:6px;padding:8px 10px;color:#92400e;margin:0;">💡 ' + esc(g.tip) + '</p>';
    return html;
  }

  function firstStepsHtml() {
    var html = '';
    for (var i = 0; i < FIRST_STEPS.length; i++) {
      var r = FIRST_STEPS[i];
      html += '<p style="font-size:13px;font-weight:800;color:#0c2a4d;margin:12px 0 4px;">' + esc(r.role) + '</p>';
      html += '<ol style="margin:0;padding-left:20px;list-style-type:decimal;font-size:13px;color:#374151;line-height:1.7;">';
      for (var j = 0; j < r.steps.length; j++) {
        html += '<li>' + esc(r.steps[j]) + '</li>';
      }
      html += '</ol>';
    }
    return html;
  }

  function faqHtml() {
    var html = '';
    for (var i = 0; i < FAQ.length; i++) {
      html += '<p style="font-size:13px;font-weight:700;color:#0c2a4d;margin:12px 0 2px;">' + esc(FAQ[i].q) + '</p>';
      html += '<p style="font-size:13px;color:#374151;margin:0;line-height:1.6;">' + esc(FAQ[i].a) + '</p>';
    }
    return html;
  }

  function setTab(tab) {
    var tabs = ['win', 'start', 'faq'];
    for (var i = 0; i < tabs.length; i++) {
      var btn = document.getElementById('dh-tab-' + tabs[i]);
      var pane = document.getElementById('dh-pane-' + tabs[i]);
      if (btn) btn.style.cssText += ';' + (tabs[i] === tab
        ? 'background:#0c2a4d;border-color:#0c2a4d;color:#fff;'
        : 'background:#fff;border-color:#d1d5db;color:#374151;');
      if (pane) pane.style.display = tabs[i] === tab ? 'block' : 'none';
    }
  }

  function openDashHelp(key) {
    var overlay = document.getElementById('dh-overlay');
    if (!overlay) {
      overlay = document.createElement('div');
      overlay.id = 'dh-overlay';
      overlay.style.cssText = 'display:none;position:fixed;top:0;left:0;right:0;bottom:0;background:rgba(0,0,0,0.55);z-index:300;align-items:center;justify-content:center;padding:16px;';
      overlay.onclick = function (e) { if (e.target === overlay) closeDashHelp(); };
      overlay.innerHTML =
        '<div style="background:#fff;width:100%;max-width:640px;border-radius:8px;box-shadow:0 12px 40px rgba(0,0,0,.25);max-height:92vh;overflow-y:auto;">' +
        '<div style="padding:14px 18px;border-bottom:1px solid #e5e7eb;display:flex;align-items:center;justify-content:space-between;position:sticky;top:0;background:#fff;">' +
        '<h3 style="font-size:16px;font-weight:700;color:#0c2a4d;margin:0;">Ayuda en línea</h3>' +
        '<button type="button" onclick="closeDashHelp()" aria-label="Cerrar ayuda" style="background:none;border:none;cursor:pointer;padding:4px;color:#6b7280;font-size:20px;line-height:1;">&times;</button>' +
        '</div>' +
        '<div style="padding:16px 18px;">' +
        '<div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:12px;">' +
        '<button type="button" id="dh-tab-win" onclick="dhSetTab(\'win\')" style="padding:6px 12px;border:1px solid #d1d5db;border-radius:9999px;font-size:12px;font-weight:600;cursor:pointer;">Esta ventana</button>' +
        '<button type="button" id="dh-tab-start" onclick="dhSetTab(\'start\')" style="padding:6px 12px;border:1px solid #d1d5db;border-radius:9999px;font-size:12px;font-weight:600;cursor:pointer;">Primeros pasos</button>' +
        '<button type="button" id="dh-tab-faq" onclick="dhSetTab(\'faq\')" style="padding:6px 12px;border:1px solid #d1d5db;border-radius:9999px;font-size:12px;font-weight:600;cursor:pointer;">Preguntas</button>' +
        '</div>' +
        '<div id="dh-pane-win"></div>' +
        '<div id="dh-pane-start" style="display:none;">' + firstStepsHtml() + '</div>' +
        '<div id="dh-pane-faq" style="display:none;">' + faqHtml() + '</div>' +
        '</div>' +
        '<div style="padding:12px 18px;border-top:1px solid #e5e7eb;display:flex;gap:8px;justify-content:flex-end;flex-wrap:wrap;">' +
        '<button type="button" onclick="closeDashHelp();if(typeof showDashSection===\'function\')showDashSection(\'consultas-sugerencias\')" style="padding:8px 18px;background:#D24C19;border:1px solid #D24C19;border-radius:4px;font-size:13px;font-weight:600;cursor:pointer;color:#fff;">Abrir un caso en Soporte</button>' +
        '<button type="button" onclick="closeDashHelp()" style="padding:8px 18px;background:#f3f4f6;border:1px solid #d1d5db;border-radius:4px;font-size:13px;font-weight:600;cursor:pointer;color:#374151;">Cerrar</button>' +
        '</div></div>';
      document.body.appendChild(overlay);
    }
    var resolved = key || currentKey();
    var pane = document.getElementById('dh-pane-win');
    if (pane) pane.innerHTML = guideHtml(resolved);
    overlay.style.display = 'flex';
    document.body.style.overflow = 'hidden';
    setTab('win');
  }

  function closeDashHelp() {
    var overlay = document.getElementById('dh-overlay');
    if (overlay) overlay.style.display = 'none';
    document.body.style.overflow = '';
  }

  window.openDashHelp = openDashHelp;
  window.closeDashHelp = closeDashHelp;
  window.dhSetTab = setTab;

  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') closeDashHelp();
  });

  // Botón flotante "?" abre la guía de la ventana visible.
  document.addEventListener('DOMContentLoaded', function () {
    if (document.getElementById('dh-fab')) return;
    var fab = document.createElement('button');
    fab.id = 'dh-fab';
    fab.type = 'button';
    fab.title = 'Ayuda de esta ventana';
    fab.setAttribute('aria-label', 'Ayuda de esta ventana');
    fab.style.cssText = 'position:fixed;right:16px;bottom:16px;z-index:250;width:44px;height:44px;border-radius:50%;background:#D24C19;color:#fff;font-size:20px;font-weight:800;border:none;cursor:pointer;box-shadow:0 4px 14px rgba(0,0,0,.3);';
    fab.textContent = '?';
    fab.onclick = function () { openDashHelp(); };
    document.body.appendChild(fab);
  });
})();
