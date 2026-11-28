import { router } from 'expo-router';
import { Pressable, StyleSheet, Text, View } from 'react-native';

import { colors, radius, spacing } from '@/theme';

/**
 * Hub inicial del Cliente: misma apariencia que el inicio web
 * (héroe azul + 2 tarjetas + pills). Solo se muestra si el rol es Cliente.
 */
export function ClientHomeHub({ name }: { name: string }) {
  const firstName = name.trim().split(/\s+/)[0] || 'Hola';

  return (
    <View style={styles.wrap}>
      <View style={styles.hero}>
        <Text style={styles.heroTitle}>Hola, {firstName} 👋 ¿qué querés hacer hoy?</Text>
        <Text style={styles.heroSub}>Elegí una opción y te llevamos directo, sin vueltas.</Text>
      </View>

      <View style={styles.cards}>
        <Pressable
          accessibilityRole="button"
          accessibilityLabel="Pedir comida"
          onPress={() => router.push('/comercios')}
          style={[styles.card, styles.cardFood]}
        >
          <View style={[styles.iconBox, styles.iconFood]}>
            <Text style={styles.icon}>🏪</Text>
          </View>
          <Text style={styles.cardTitle}>Pedir comida</Text>
          <Text style={styles.cardSub}>Comercios con envío a domicilio</Text>
        </Pressable>

        <Pressable
          accessibilityRole="button"
          accessibilityLabel="Necesito un servicio"
          onPress={() => router.push('/providers')}
          style={[styles.card, styles.cardService]}
        >
          <View style={[styles.iconBox, styles.iconService]}>
            <Text style={styles.icon}>🏠</Text>
          </View>
          <Text style={styles.cardTitle}>Necesito un servicio</Text>
          <Text style={styles.cardSub}>Plomeros, electricistas y más</Text>
        </Pressable>
      </View>

      <View style={styles.pills}>
        <Pressable
          accessibilityRole="button"
          accessibilityLabel="Mis pedidos"
          onPress={() => router.push('/my-orders')}
          style={styles.pill}
        >
          <Text style={styles.pillText}>🧾 Mis pedidos</Text>
        </Pressable>
        <Pressable
          accessibilityRole="button"
          accessibilityLabel="Mis servicios"
          onPress={() => router.push('/requests')}
          style={styles.pill}
        >
          <Text style={styles.pillText}>🛠️ Mis servicios</Text>
        </Pressable>
        <Pressable
          accessibilityRole="button"
          accessibilityLabel="Ayuda"
          onPress={() => router.push('/ayuda')}
          style={styles.pill}
        >
          <Text style={styles.pillText}>❓ Ayuda</Text>
        </Pressable>
      </View>
    </View>
  );
}

const NAVY = '#0c2a4d';
const ORANGE = '#ea580c';

const styles = StyleSheet.create({
  wrap: {
    marginBottom: spacing.md,
  },
  hero: {
    backgroundColor: NAVY,
    borderRadius: radius.lg,
    marginBottom: spacing.md,
    padding: spacing.lg,
  },
  heroTitle: {
    color: '#ffffff',
    fontSize: 20,
    fontWeight: '800',
    marginBottom: 4,
  },
  heroSub: {
    color: 'rgba(255,255,255,0.8)',
    fontSize: 13,
  },
  cards: {
    flexDirection: 'row',
    gap: spacing.md,
    marginBottom: spacing.md,
  },
  card: {
    backgroundColor: colors.surface,
    borderRadius: radius.lg,
    borderWidth: 2,
    flex: 1,
    padding: spacing.lg,
  },
  cardFood: {
    borderColor: ORANGE,
  },
  cardService: {
    borderColor: NAVY,
  },
  iconBox: {
    alignItems: 'center',
    borderRadius: radius.md,
    height: 52,
    justifyContent: 'center',
    marginBottom: spacing.sm,
    width: 52,
  },
  iconFood: {
    backgroundColor: '#fff3ea',
  },
  iconService: {
    backgroundColor: '#eef2f7',
  },
  icon: {
    fontSize: 30,
  },
  cardTitle: {
    color: NAVY,
    fontSize: 16,
    fontWeight: '800',
    marginBottom: 2,
  },
  cardSub: {
    color: colors.muted,
    fontSize: 12,
  },
  pills: {
    flexDirection: 'row',
    flexWrap: 'wrap',
    gap: spacing.sm,
  },
  pill: {
    backgroundColor: colors.surface,
    borderColor: colors.border,
    borderRadius: radius.pill,
    borderWidth: 1,
    paddingHorizontal: spacing.md,
    paddingVertical: 8,
  },
  pillText: {
    color: colors.text,
    fontSize: 12,
    fontWeight: '600',
  },
});
