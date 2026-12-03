import * as Device from 'expo-device';
import * as Notifications from 'expo-notifications';
import { AndroidImportance } from 'expo-notifications';
import { Platform } from 'react-native';

import { api } from '@/api/client';

// Cómo se muestra una notificación que llega con la app abierta.
// Sonido + badge en el icono (lo que pide el prestador en calle).
Notifications.setNotificationHandler({
  handleNotification: async () => ({
    shouldShowBanner: true,
    shouldShowList: true,
    shouldPlaySound: true,
    shouldSetBadge: true,
  }),
});

let cachedToken: string | null = null;

/** Canal de Android (obligatorio desde Android 8 para que suene/muestre). */
async function ensureAndroidChannel(): Promise<void> {
  if (Platform.OS !== 'android') {
    return;
  }

  await Notifications.setNotificationChannelAsync('pideaca', {
    name: 'PideAca',
    importance: AndroidImportance.HIGH,
  });
}

/**
 * Pone el numerito del icono (badge) con los no leídos del servidor.
 * Nunca lanza: si falla, simplemente no cambia el badge.
 */
export async function syncBadgeCount(): Promise<void> {
  try {
    if (Platform.OS === 'web') {
      return;
    }

    const response = await api.notifications({ per_page: 1, page: 1 });
    await Notifications.setBadgeCountAsync(Math.max(0, response.meta.unread_count));
  } catch {
    // No rompe nada: el badge queda como estaba.
  }
}

/** Limpia el numerito del icono (al leer todo / cerrar sesión). Nunca lanza. */
export async function clearBadge(): Promise<void> {
  try {
    if (Platform.OS === 'web') {
      return;
    }

    await Notifications.setBadgeCountAsync(0);
  } catch {
    // Nada que hacer.
  }
}

/**
 * Pide permiso, obtiene el ExponentPushToken y lo registra en el API.
 * Devuelve null si no hay permiso, no es un dispositivo físico o falla.
 * Nunca lanza: las notificaciones son opcionales.
 */
export async function registerPushToken(): Promise<string | null> {
  try {
    if (!Device.isDevice) {
      return null;
    }

    await ensureAndroidChannel();

    const { status: existingStatus } = await Notifications.getPermissionsAsync();
    let finalStatus = existingStatus;

    if (existingStatus !== 'granted') {
      const { status } = await Notifications.requestPermissionsAsync();
      finalStatus = status;
    }

    if (finalStatus !== 'granted') {
      return null;
    }

    const token = (await Notifications.getExpoPushTokenAsync()).data;
    cachedToken = token;

    await api.registerPushToken(token, Platform.OS === 'ios' ? 'ios' : 'android');

    // Al activar, sincroniza el numerito con lo que haya sin leer.
    void syncBadgeCount();

    return token;
  } catch {
    return null;
  }
}

/** Borra el token del servidor (al cerrar sesión). Nunca lanza. */
export async function unregisterPushToken(): Promise<void> {
  try {
    const token = cachedToken ?? (await Notifications.getExpoPushTokenAsync()).data;
    cachedToken = null;

    await api.unregisterPushToken(token);
    await clearBadge();
  } catch {
    // Si no hay token o falla la red, no pasa nada.
  }
}
