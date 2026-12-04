import type { ContactInquiryStatus, ContactInquiryType } from '@/types/api';

/**
 * Etiquetas y colores de "Consultas y Soporte".
 *
 * Espeja los textos y la paleta de la seccion web para que el admin vea lo
 * mismo en la app y en el panel.
 */

export type InquiryFilter = ContactInquiryStatus | 'all';

export const INQUIRY_FILTERS: { value: InquiryFilter; label: string }[] = [
  { value: 'all', label: 'Todas' },
  { value: 'new', label: 'Nuevas' },
  { value: 'in_progress', label: 'En proceso' },
  { value: 'resolved', label: 'Resueltas' },
  { value: 'closed', label: 'Cerradas' },
];

export const INQUIRY_STATUS_OPTIONS: { value: ContactInquiryStatus; label: string }[] = [
  { value: 'new', label: 'Nueva' },
  { value: 'in_progress', label: 'En proceso' },
  { value: 'resolved', label: 'Resuelta' },
  { value: 'closed', label: 'Cerrada' },
];

type BadgeStyle = {
  background: string;
  border: string;
  foreground: string;
};

const STATUS_STYLES: Record<ContactInquiryStatus, BadgeStyle> = {
  new: { background: '#eff6ff', border: '#bfdbfe', foreground: '#1d4ed8' },
  in_progress: { background: '#fffbeb', border: '#fde68a', foreground: '#b45309' },
  resolved: { background: '#d1fae5', border: '#a7f3d0', foreground: '#047857' },
  closed: { background: '#f1f5f9', border: '#cbd5e1', foreground: '#64748b' },
};

const TYPE_STYLES: Record<string, BadgeStyle> = {
  consulta: { background: '#eef2ff', border: '#c7d2fe', foreground: '#4338ca' },
  sugerencia: { background: '#fdf4ff', border: '#f5d0fe', foreground: '#a21caf' },
  reclamo: { background: '#fef2f2', border: '#fecaca', foreground: '#b91c1c' },
  pedido: { background: '#fff7ed', border: '#fed7aa', foreground: '#c2410c' },
  pagos: { background: '#ecfdf5', border: '#a7f3d0', foreground: '#047857' },
  cuenta: { background: '#f5f3ff', border: '#ddd6fe', foreground: '#6d28d9' },
  error_app: { background: '#fef2f2', border: '#fecaca', foreground: '#b91c1c' },
  rubro: { background: '#eff6ff', border: '#bfdbfe', foreground: '#1d4ed8' },
  otro: { background: '#f8fafc', border: '#e2e8f0', foreground: '#475569' },
};

const TYPE_LABELS: Record<string, string> = {
  consulta: 'Consulta',
  sugerencia: 'Sugerencia',
  reclamo: 'Reclamo',
  pedido: 'Pedido / servicio',
  pagos: 'Pagos',
  cuenta: 'Cuenta',
  error_app: 'Error de la app',
  rubro: 'Rubro / zona',
  otro: 'Otro',
};

export const INQUIRY_TYPE_OPTIONS: { value: ContactInquiryType; label: string }[] = (
  Object.keys(TYPE_LABELS) as ContactInquiryType[]
).map((value) => ({ value, label: TYPE_LABELS[value] }));

export const INQUIRY_PRIORITY_OPTIONS: { value: 'normal' | 'urgent'; label: string }[] = [
  { value: 'normal', label: 'Normal' },
  { value: 'urgent', label: 'Urgente' },
];

const ROLE_LABELS: Record<string, string> = {
  visitante: 'Visitante',
  cliente: 'Cliente',
  prestador: 'Prestador',
  comercio: 'Comercio',
  repartidor: 'Repartidor',
  admin: 'Admin',
};

export function inquiryRoleLabel(role: string | null | undefined): string {
  if (!role) {
    return '—';
  }

  return ROLE_LABELS[role] ?? role;
}

export function inquiryPriorityLabel(priority: string | null | undefined): string {
  return priority === 'urgent' ? 'Urgente' : 'Normal';
}

export function inquiryStatusLabel(status: string | null | undefined): string {
  return INQUIRY_STATUS_OPTIONS.find((option) => option.value === status)?.label ?? 'Nueva';
}

export function inquiryTypeLabel(type: string | null | undefined): string {
  return TYPE_LABELS[type as ContactInquiryType] ?? 'Consulta';
}

export function inquiryStatusStyle(status: string | null | undefined): BadgeStyle {
  return STATUS_STYLES[status as ContactInquiryStatus] ?? STATUS_STYLES.new;
}

export function inquiryTypeStyle(type: string | null | undefined): BadgeStyle {
  return TYPE_STYLES[type as ContactInquiryType] ?? TYPE_STYLES.consulta;
}

/** Fecha y hora con el mismo formato que usa la web (es-AR). */
export function formatInquiryDate(iso: string | null): string {
  if (!iso) {
    return '—';
  }

  const date = new Date(iso);

  if (Number.isNaN(date.getTime())) {
    return '—';
  }

  return date.toLocaleString('es-AR', {
    day: '2-digit',
    month: '2-digit',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
  });
}

/** Enlace mailto con el asunto que arma la web ("Responder por correo"). */
export function replyMailto(email: string, type: string | null | undefined): string {
  const subject = encodeURIComponent(
    `Respuesta a tu ${inquiryTypeLabel(type).toLowerCase()} - PideAca`,
  );

  return `mailto:${email}?subject=${subject}`;
}

/** Rango del modal de visitas (igual que los filtros de la web). */
export type VisitRangeKey = 'today' | 'd7' | 'd30';

export const VISIT_RANGE_OPTIONS: { value: VisitRangeKey; label: string }[] = [
  { value: 'today', label: 'Hoy' },
  { value: 'd7', label: 'Últimos 7 días' },
  { value: 'd30', label: 'Mensual' },
];

/**
 * Visita por país (misma estructura que la web).
 * Para datos reales se usa el endpoint visits-stats.
 */
export type CountryVisit = {
  code: string;
  name: string;
  flag: string;
  visits: number;
  pct: number;
  color: string;
  dailyAvg: number;
};

/**
 * Fila del Top 10 por país e IP (misma estructura que la web).
 */
export type TopVisit = {
  code: string;
  name: string;
  flag: string;
  ip: string;
  visits: number;
  pct: number;
};
