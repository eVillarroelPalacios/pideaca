import type { ProfileFlags } from '@/types/api';

/**
 * Secciones del "Mi Perfil" (sidebar de la web).
 *
 * Es la misma lista y las mismas condiciones de `dashboard.blade.php`:
 * cada item se muestra según el rol/permisos del usuario efectivo
 * (el propio o el gestionado por un Admin). La usan Mi Perfil y la
 * pantalla Usuarios para que el sidebar sea idéntico en ambas.
 */
export type PanelKey =
  | 'negocio'
  | 'horarios'
  | 'servicios'
  | 'promociones'
  | 'pagos'
  | 'repartidores'
  | 'retiros'
  | 'imagenes'
  | 'categorias'
  | 'direccion'
  | 'usuarios'
  | 'vehiculo'
  | 'cuenta'
  | 'billetera';

export type ProfilePanel = {
  key: PanelKey;
  label: string;
  icon: string;
};

export const PANEL_META: ProfilePanel[] = [
  { key: 'negocio', label: 'Datos del Negocio', icon: '🏪' },
  { key: 'horarios', label: 'Horarios de Atención', icon: '🕒' },
  { key: 'servicios', label: 'Mis Servicios', icon: '🧰' },
  { key: 'promociones', label: 'Mis Promociones', icon: '🎁' },
  { key: 'pagos', label: 'Mis Pagos', icon: '🧾' },
  { key: 'repartidores', label: 'Repartidores de confianza', icon: '🛵' },
  { key: 'retiros', label: 'Retiros de repartidores', icon: '💸' },
  { key: 'imagenes', label: 'Publicidad', icon: '🖼️' },
  { key: 'categorias', label: 'Categorías', icon: '🏷️' },
  { key: 'vehiculo', label: 'Mi Vehículo', icon: '🚗' },
  { key: 'direccion', label: 'Mi Dirección', icon: '📍' },
  { key: 'usuarios', label: 'Usuarios', icon: '👥' },
  { key: 'cuenta', label: 'Contraseñas', icon: '🔐' },
  { key: 'billetera', label: 'Billetera', icon: '💳' },
];

type Options = {
  /**
   * En modo gestionado Mi Perfil oculta el panel Usuarios (se administra
   * desde la pantalla Usuarios). La pantalla Usuarios sí lo muestra como
   * sección activa.
   */
  keepUsersInManaged?: boolean;
};

/**
 * Filtra las secciones visibles. Sin perfil cargado solo queda Contraseñas,
 * igual que el fallback de la web.
 */
export function visiblePanels(
  flags: ProfileFlags | null | undefined,
  managedId: number | null,
  options: Options = {},
): ProfilePanel[] {
  if (!flags) {
    return PANEL_META.filter((panel) => panel.key === 'cuenta');
  }

  const hiddenInManaged: PanelKey[] = managedId
    ? [
        'repartidores',
        'retiros',
        'vehiculo',
        ...(options.keepUsersInManaged ? [] : (['usuarios'] as PanelKey[])),
      ]
    : [];

  return PANEL_META.filter((panel) => {
    if (hiddenInManaged.includes(panel.key)) {
      return false;
    }
    if (panel.key === 'cuenta') {
      return true;
    }
    if (panel.key === 'billetera') {
      return true;
    }
    if (panel.key === 'vehiculo') {
      return flags.is_repartidor;
    }
    if (panel.key === 'direccion') {
      return flags.can_see_address;
    }
    if (panel.key === 'usuarios') {
      return flags.can_manage_users;
    }
    if (panel.key === 'repartidores') {
      return flags.can_see_trusted_drivers;
    }
    if (panel.key === 'promociones') {
      return flags.can_manage_promos ?? flags.can_configure_business;
    }
    if (panel.key === 'pagos') {
      return flags.can_see_membership ?? flags.can_configure_business;
    }
    if (panel.key === 'retiros') {
      return flags.can_see_withdrawals ?? flags.can_configure_business;
    }

    // Negocio, horarios, servicios, publicidad y categorías.
    return flags.can_configure_business;
  });
}
