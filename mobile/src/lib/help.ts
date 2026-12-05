/**
 * Ayuda en línea de la app (Fase 1): guía por pantalla + primeros pasos + FAQ.
 *
 * Sin base de datos: todo el contenido vive en este archivo. Espeja las
 * guías del panel web con textos adaptados a la app.
 */

export type HelpGuide = {
  title: string;
  steps: string[];
  tip: string;
};

export const HELP_BY_SCREEN: Record<string, HelpGuide> = {
  home: {
    title: 'Mi Perfil',
    steps: [
      'Completá tu dirección (país, provincia, calle y número).',
      'Verificá que tu correo y teléfono estén bien.',
      'Como prestador de Hogar titular, en Mis Promociones creá tus descuentos y en Mis Pagos ves tu plan y tus facturas.',
      'Desde AcountSidebar cambiás de sección o de cuenta.',
      'Si sos cliente, empezá por "¿Qué querés hacer hoy?".',
    ],
    tip: 'Sin dirección cargada, varias funciones la piden primero.',
  },
  menu: {
    title: 'Mi cuenta (menú)',
    steps: [
      'Acá están tus módulos: Hogar, Mercado, Reparto y Administrar.',
      'Tocá una fila para ir a esa pantalla.',
      'El botón Cerrar vuelve a donde estabas.',
    ],
    tip: 'Si te falta una sección, pedile al Admin que te asigne la página.',
  },
  comercios: {
    title: 'Comercios',
    steps: [
      'Vidriera de comercios con envío a domicilio.',
      'Buscá por nombre o mirá tus favoritos.',
      'Tocá una tarjeta para entrar a la tienda y pedir.',
    ],
    tip: 'La estrella guarda tus comercios favoritos.',
  },
  catalogo: {
    title: 'Catálogo',
    steps: [
      'Productos del comercio con foto y precio.',
      'Agregá unidades al carrito desde cada tarjeta.',
      'Confirmá el pedido para enviarlo a cocina.',
    ],
    tip: 'Revisá el carrito antes de confirmar.',
  },
  providers: {
    title: 'Prestadores (Solicitudes)',
    steps: [
      'Buscá prestadores por nombre o rubro.',
      'Filtrá por cercanía (usa el GPS del teléfono).',
      'Tocá una tarjeta para ver el perfil y pedir presupuesto.',
    ],
    tip: 'La estrella marca tus prestadores favoritos.',
  },
  repartidor: {
    title: 'Terminal del repartidor',
    steps: [
      'Configurá vehículo y zona antes de ponerte en línea.',
      'Aceptá las ofertas del radar sonoro.',
      'Para marcar la entrega, pedile al cliente su PIN de 4 dígitos e ingresalo.',
      'Si fallás 3 veces, el pedido se marca para revisión.',
      'Completá la entrega y pedí el retiro de tu saldo.',
    ],
    tip: 'Sin vehículo configurado no te llegan pedidos.',
  },
  dinero: {
    title: 'Dinero (solo Admin)',
    steps: [
      'Backoffice de pagos: comisiones, liquidaciones y cobros.',
      'Verificá los cobros pendientes de acreditación.',
      'Planes Hogar: creá planes, suscribí prestadores y marcá facturas como pagadas.',
      'Emití liquidaciones a comercios y repartidores.',
    ],
    tip: 'En la web tenés el flujo completo (búsqueda por país y lista de suscriptos).',
  },
  'mi-dinero': {
    title: 'Mi Dinero',
    steps: [
      'Tus liquidaciones, cobros y estado de cuenta.',
      'Si ves el aviso de deuda, regularizá en Billetera.',
      'Filtrá por estado y período.',
    ],
    tip: 'Con deuda no podés operar: regularizá primero.',
  },
  billetera: {
    title: 'Billetera',
    steps: [
      'Tus cuentas para cobrar, una por moneda.',
      'La primera queda como predeterminada.',
      'Si tenés vidriera, conectá tu Mercado Pago para cobrar directo con split automático.',
      'Desde acá pedís los retiros de tu saldo.',
    ],
    tip: 'Verificá CBU/alias antes de pedir un retiro.',
  },
  'my-orders': {
    title: 'Mis Pedidos',
    steps: [
      'Todo lo que compraste y su estado.',
      'Tocá un pedido para ver el detalle.',
      'Cada pedido activo muestra su PIN de 4 dígitos: mostráselo al repartidor para que confirme la entrega.',
      'Si lo olvidaste, generá uno nuevo: el anterior deja de funcionar.',
      'Si algo salió mal, usá "Reportar problema": un administrador lo revisa y puede reembolsarte.',
      'Calificá cuando lo recibas.',
    ],
    tip: 'El PIN solo lo ves vos: ni el repartidor ni el comercio lo reciben por el sistema.',
  },
  'provider-orders': {
    title: 'Mi comercio',
    steps: [
      'Tu vidriera y balance del comercio.',
      'Entrá a cada sección para gestionar catálogo y pedidos.',
      'Si no tenés comercio asociado, registrate como prestador.',
    ],
    tip: 'Todo lo de tu comercio se maneja desde acá.',
  },
  'contact-inquiries': {
    title: 'Consultas y Soporte',
    steps: [
      'Ventana única: el admin principal ve la Bandeja total, el asistente solo sus casos asignados y el resto ve Mis casos.',
      'El asistente gestiona usuarios y visitantes asignados desde el panel web; acá los atiende igual que en la web.',
      'Abrí un caso con categoría, prioridad y foto si hace falta (solo en Mis casos).',
      'Seguí la conversación en el detalle: te avisa con push.',
      'El botón de visitas (solo Admin principal) muestra de dónde viene el tráfico.',
    ],
    tip: 'Si sos Admin, asigná usuarios y visitantes a tus asistentes desde el panel web.',
  },
  pedidos: {
    title: 'Pedidos (Despacho)',
    steps: [
      'Tablero para preparar y despachar pedidos.',
      'Cada pedido muestra cliente, items y estado.',
      'Avanzá el estado a medida que avanzás.',
    ],
    tip: 'Atendé los nuevos primero y en orden.',
  },
  inventario: {
    title: 'Inventario',
    steps: [
      'Stock por producto e insumo.',
      'Registrá entradas y salidas.',
      'El stock en cero pausa la venta.',
    ],
    tip: 'Revisá el stock antes de abrir la tienda.',
  },
  suscripciones: {
    title: 'Suscripciones',
    steps: [
      'Planes Hogar con facturación periódica.',
      'Emití facturas y controlá mora.',
      'A los 15 días de mora el plan se suspende solo.',
    ],
    tip: 'Los pedidos se generan solos al vencer.',
  },
  subscriptions: {
    title: 'Mis Suscripciones',
    steps: [
      'Tus planes activos y vencimientos.',
      'Pagá desde acá para evitar la suspensión.',
      'La baja es desde esta misma pantalla.',
    ],
    tip: 'Pagá antes del vencimiento y no se corta.',
  },
  requests: {
    title: 'Solicitudes',
    steps: [
      'Buscá prestadores y pedí presupuesto.',
      'El botón de urgencia solo está prendido si el prestador está dentro de su horario.',
      'La tarjeta muestra su promo vigente, si tiene.',
      'El medio de pago de la urgencia es Mercado Pago o Efectivo.',
      'Describí bien lo que necesitás y coordiná día y hora.',
    ],
    tip: 'Más detalles = mejor presupuesto.',
  },
  notifications: {
    title: 'Notificaciones',
    steps: [
      'Avisos de pedidos, pagos y mensajes.',
      'Tocá una notificación para ir al detalle.',
      'Marcá como leídas las que ya viste.',
    ],
    tip: 'Activá los permisos del teléfono para no perderte nada.',
  },
};

export function helpFor(screen: string | string[] | undefined): HelpGuide {
  const key = Array.isArray(screen) ? screen[0] : (screen ?? '');
  return (
    HELP_BY_SCREEN[key] ?? {
      title: 'Ayuda',
      steps: [
        'Explorá las opciones y filtros de la pantalla.',
        'Tocá cada tarjeta para ver su detalle.',
        'Bajá para cargar más elementos.',
      ],
      tip: 'Si algo no aparece, puede ser un permiso: consultá al Admin.',
    }
  );
}

export const HELP_FIRST_STEPS: { role: string; steps: string[] }[] = [
  { role: 'Cliente', steps: ['Empezá en tu Inicio: elegí Pedir comida o Necesito un servicio.', 'Completá tu dirección en Mi Perfil.', 'Armá tu primer pedido y seguilo en Mis pedidos.'] },
  { role: 'Comercio', steps: ['Cargá tu catálogo con fotos y precios.', 'Verificá tu zona de cobertura.', 'Atendé los pedidos del tablero en orden.'] },
  { role: 'Prestador', steps: ['Completá tus rubros y zonas.', 'Respondé las solicitudes que te lleguen.', 'Actualizá cada trabajo hasta cerrarlo.'] },
  { role: 'Repartidor', steps: ['Configurá vehículo y zona de cobertura.', 'Ponete EN LÍNEA en la Terminal.', 'Aceptá, entregá y retirá tu saldo.'] },
];

export const HELP_FAQ: { q: string; a: string }[] = [
  { q: 'No veo una sección en mi menú', a: 'Pedile al Admin que te asigne esa página. Sin página asignada, la sección no aparece.' },
  { q: 'Olvidé mi contraseña', a: 'En el ingreso tocá "¿Olvidaste tu contraseña?" y seguí el correo de recuperación.' },
  { q: 'Un pedido quedó trabado', a: 'Revisá su estado en Mis Pedidos. Si no avanza, abrí un caso en Consultas y Soporte.' },
  { q: '¿Cómo cobro lo que gané?', a: 'En Billetera pedí el retiro a tu cuenta cargada. Verificá CBU/alias antes.' },
  { q: 'No me llegan pedidos (repartidor)', a: 'Verificá: vehículo configurado, zona con comercios y estado EN LÍNEA.' },
  { q: '¿Dónde veo mis facturas del plan Hogar?', a: 'En Mi cuenta → Mis Pagos: tu plan, el estado de tu cuenta y cada factura con su vencimiento.' },
  { q: '¿Por qué no puedo pedir una urgencia a un prestador?', a: 'El botón de urgencia solo se prende dentro de su horario de atención. Fuera de horario pedí cita o presupuesto.' },
  { q: '¿Qué es el PIN de entrega?', a: 'Un código de 4 dígitos que solo ves vos en Mis Pedidos. El repartidor te lo pide para confirmar la entrega; si lo olvidaste, generá uno nuevo desde el pedido.' },
  { q: 'No me llegó el pedido, ¿cómo reclamo?', a: 'En Mis Pedidos tocá "Reportar problema" dentro del pedido y contá qué pasó. Un administrador lo revisa y puede reembolsarte a tu Mercado Pago.' },
  { q: '¿Cómo publico una promoción de mi comercio?', a: 'Como prestador titular, andá a Mi cuenta → Mis Promociones y creala (porcentaje o monto, a qué aplica y vigencia). Se muestra sola en tu tarjeta.' },
  { q: '¿A quién pregunto si no está acá?', a: 'Abrí un caso en Consultas y Soporte: elegí categoría y prioridad y te respondemos con seguimiento.' },
  { q: '¿Cómo abro un caso de soporte?', a: 'En Consultas y Soporte tocá "+ Nuevo caso", elegí la categoría (pedido, pagos, cuenta, error de la app u otra), contanos qué pasó y, si querés, linkeá el pedido y adjuntá una foto.' },
  { q: '¿Cómo sigo mi caso?', a: 'En "Mis casos" ves el estado (Nueva, En proceso, Resuelta, Cerrada) y el hilo completo. Cada respuesta te llega con push y badge en el icono.' },
  { q: 'Respondieron mi caso pero sigue sin resolverse', a: 'Respondé en el mismo hilo: el caso se reabre solo a En proceso y el equipo lo retoma.' },
  { q: 'Escribí por el formulario web sin tener cuenta', a: 'Te respondemos por correo a la dirección que dejaste. Si querés seguimiento en la app, registrate y abrí tus casos desde Consultas y Soporte.' },
];
