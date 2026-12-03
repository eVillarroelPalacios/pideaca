import { router, Stack, useRootNavigationState } from 'expo-router';
import * as Notifications from 'expo-notifications';
import { useEffect } from 'react';
import { Platform } from 'react-native';
import { StatusBar } from 'expo-status-bar';
import { SafeAreaProvider } from 'react-native-safe-area-context';

import { AuthProvider } from '@/auth/AuthContext';
import { ManagedProvider } from '@/auth/ManagedContext';
import { colors } from '@/theme';

/**
 * Tocar una notificación abre el detalle que corresponde según el rol:
 * - prestador (has_provider) -> /provider-order/[id]
 * - cliente -> /request/[id] (o la `url` que traiga el push)
 * Espera a que la navegación esté lista. Nunca rompe el arranque.
 */
function useNotificationObserver() {
  const navigationState = useRootNavigationState();

  useEffect(() => {
    // Las respuestas a notificaciones no existen en web (solo app nativa).
    if (Platform.OS === 'web') {
      return;
    }

    async function redirect(notification: Notifications.Notification) {
      try {
        const data = (notification.request.content.data ?? {}) as {
          order_id?: unknown;
          url?: unknown;
        };
        const orderId = typeof data.order_id === 'number' ? data.order_id : null;
        const url = typeof data.url === 'string' ? data.url : null;

        if (orderId !== null) {
          try {
            const { api } = await import('@/api/client');
            const me = await api.me();
            if (me.user?.has_provider) {
              router.push({
                pathname: '/provider-order/[id]',
                params: { id: String(orderId) },
              } as never);
              void Notifications.clearLastNotificationResponseAsync();
              const { syncBadgeCount } = await import('@/lib/notifications');
              void syncBadgeCount();
              return;
            }
          } catch {
            // Sin rol claro: cae al `url` /request/[id] del cliente.
          }

          router.push({
            pathname: '/request/[id]',
            params: { id: String(orderId) },
          } as never);
          void Notifications.clearLastNotificationResponseAsync();
          const { syncBadgeCount } = await import('@/lib/notifications');
          void syncBadgeCount();
          return;
        }

        if (url && url.startsWith('/')) {
          router.push(url as never);
          void Notifications.clearLastNotificationResponseAsync();
        }
      } catch {
        // Nunca rompe por una notificación.
      }
    }

    if (!navigationState?.key) {
      return;
    }

    void Notifications.getLastNotificationResponseAsync().then((last) => {
      if (last?.notification) {
        void redirect(last.notification);
      }
    });

    const responseSub = Notifications.addNotificationResponseReceivedListener(
      (response) => {
        void redirect(response.notification);
      },
    );

    // Con la app abierta: refresca el numerito del icono.
    const receivedSub = Notifications.addNotificationReceivedListener(() => {
      void import('@/lib/notifications').then((m) => m.syncBadgeCount());
    });

    return () => {
      responseSub.remove();
      receivedSub.remove();
    };
  }, [navigationState?.key]);
}

export default function RootLayout() {
  useNotificationObserver();

  // Updates propios (Fase 3, $0): una vez por arranque, maximo 1/dia.
  // Carga perezosa y diferida a proposito: nada de este chequeo corre en
  // el arranque en frio. Si el modulo fallara, el layout sigue en pie.
  useEffect(() => {
    const timer = setTimeout(() => {
      try {
        void import('@/lib/appUpdate').then((m) => m.checkForAppUpdate());
      } catch {
        // Nunca rompe el arranque.
      }
    }, 3000);
    return () => clearTimeout(timer);
  }, []);

  return (
    <SafeAreaProvider>
      <AuthProvider>
        <ManagedProvider>
          <StatusBar style="dark" />
          <Stack
            screenOptions={{
              headerShown: false,
              contentStyle: { backgroundColor: colors.background },
            }}
          >
            {/* Menú lateral: modal transparente que deja ver la pantalla anterior. */}
            <Stack.Screen
              name="menu"
              options={{
                animation: 'slide_from_left',
                contentStyle: { backgroundColor: 'transparent' },
                presentation: 'transparentModal',
              }}
            />
          </Stack>
        </ManagedProvider>
      </AuthProvider>
    </SafeAreaProvider>
  );
}
