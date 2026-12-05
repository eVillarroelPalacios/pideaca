import { router } from 'expo-router';
import { useState } from 'react';
import {
  ActivityIndicator,
  Animated,
  Pressable,
  ScrollView,
  StyleSheet,
  Text,
  View,
} from 'react-native';

import { api } from '@/api/client';
import { colors, radius, spacing } from '@/theme';

/**
 * Hub inicial del Cliente: misma apariencia y comportamiento que el inicio
 * web (héroe azul compacto + 2 tarjetas lado a lado + pills).
 *
 * Idéntico a la web: tocar una tarjeta la gira y muestra el dorso con las
 * categorías del grupo (chips + botón Ir + × para volver). En táctil no hay
 * hover; la navegación pasa por los botones "Ir" del dorso.
 *
 * Datos en vivo con endpoints accesibles al cliente (la web lee los grupos
 * en el servidor): Comercio = rubros distintos de los comercios publicados,
 * Hogar = rubros del hogar de `/service-subgroups`. Se cargan solo al girar
 * por primera vez y se cachean.
 */
export function ClientHomeHub({ name }: { name: string }) {
  const firstName = name.trim().split(/\s+/)[0] || 'Hola';

  return (
    <FlipHub firstName={firstName} />
  );
}

function FlipHub({ firstName }: { firstName: string }) {
  return (
    <View style={styles.wrap}>
      <View style={styles.hero}>
        <Text style={styles.heroTitle}>Hola, {firstName} 👋 ¿qué querés hacer hoy?</Text>
        <Text style={styles.heroSub}>Elegí una opción y te llevamos directo, sin vueltas.</Text>
      </View>

      <View style={styles.cards}>
        <FlipCard
          accessibilityLabel="Pedir comida"
          icon="🏪"
          title="Pedir comida"
          sub="Comercios con envío a domicilio"
          backTitle="Categorías · Comercio"
          goLabel="Comercios"
          onGo={() => router.push('/comercios')}
          loadCategories={loadFoodCategories}
        />
        <FlipCard
          accessibilityLabel="Necesito un servicio"
          icon="🏠"
          title="Necesito un servicio"
          sub="Plomeros, electricistas y más"
          backTitle="Categorías · Hogar"
          goLabel="Prestadores"
          onGo={() => router.push('/providers')}
          loadCategories={loadHomeCategories}
        />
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

/** Una sola llamada cacheada para ambas tarjetas (espejo del inicio web). */
let homeCategoriesCache: Promise<{ food: string[]; home: string[] }> | null = null;

function getHomeCategories(): Promise<{ food: string[]; home: string[] }> {
  if (!homeCategoriesCache) {
    homeCategoriesCache = api
      .homeCategories()
      .then((response) => response.data)
      .catch((error: unknown) => {
        homeCategoriesCache = null;
        throw error;
      });
  }
  return homeCategoriesCache;
}

/** Categorías del dorso Comercio (idénticas a la web). */
async function loadFoodCategories(): Promise<string[]> {
  const data = await getHomeCategories();
  return [...data.food].sort((a, b) => a.localeCompare(b, 'es'));
}

/** Categorías del dorso Hogar (idénticas a la web). */
async function loadHomeCategories(): Promise<string[]> {
  const data = await getHomeCategories();
  return [...data.home].sort((a, b) => a.localeCompare(b, 'es'));
}

function FlipCard({
  accessibilityLabel,
  icon,
  title,
  sub,
  backTitle,
  goLabel,
  onGo,
  loadCategories,
}: {
  accessibilityLabel: string;
  icon: string;
  title: string;
  sub: string;
  backTitle: string;
  goLabel: string;
  onGo: () => void;
  loadCategories: () => Promise<string[]>;
}) {
  const [progress] = useState(() => new Animated.Value(0));
  const [flipped, setFlipped] = useState(false);
  const [categories, setCategories] = useState<string[] | null>(null);
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState<string | null>(null);

  // Fundido + leve escala en lugar de rotateY 3D: el backfaceVisibility no
  // es fiable en Android y mostraba ambas caras mezcladas. Mismo flujo que
  // la web (frente <-> dorso con categorías) sin caras superpuestas rotas.
  const frontOpacity = progress.interpolate({
    inputRange: [0, 1],
    outputRange: [1, 0],
  });
  const frontScale = progress.interpolate({
    inputRange: [0, 1],
    outputRange: [1, 0.96],
  });
  const backOpacity = progress.interpolate({
    inputRange: [0, 1],
    outputRange: [0, 1],
  });
  const backScale = progress.interpolate({
    inputRange: [0, 1],
    outputRange: [0.96, 1],
  });

  function animate(to: 0 | 1) {
    Animated.timing(progress, {
      duration: 250,
      toValue: to,
      useNativeDriver: true,
    }).start();
  }

  function handleFlip() {
    if (flipped) {
      return;
    }
    setFlipped(true);
    animate(1);
    if (categories === null && !loading) {
      setLoading(true);
      setError(null);
      loadCategories()
        .then((items) => setCategories(items))
        .catch(() =>
          setError('No pudimos cargar las categorías. Probá de nuevo.'),
        )
        .finally(() => setLoading(false));
    }
  }

  function handleClose() {
    setFlipped(false);
    animate(0);
  }

  function handleRetry() {
    if (loading) {
      return;
    }
    setLoading(true);
    setError(null);
    loadCategories()
      .then((items) => setCategories(items))
      .catch(() =>
        setError('No pudimos cargar las categorías. Probá de nuevo.'),
      )
      .finally(() => setLoading(false));
  }

  return (
    <View style={styles.flip}>
      <Animated.View
        style={[styles.face, { opacity: frontOpacity, transform: [{ scale: frontScale }] }]}
        pointerEvents={flipped ? 'none' : 'auto'}
      >
        <Pressable
          accessibilityRole="button"
          accessibilityLabel={`${accessibilityLabel}: ver categorías`}
          onPress={handleFlip}
          style={({ pressed }) => [styles.card, pressed && styles.pressed]}
        >
          <View style={styles.iconBox}>
            <Text style={styles.icon}>{icon}</Text>
          </View>
          <Text style={styles.cardTitle} numberOfLines={1}>{title}</Text>
          <Text style={styles.cardSub} numberOfLines={2}>{sub}</Text>
          <View style={styles.arrowWrap}>
            <View style={styles.arrow}>
              <Text style={styles.arrowText}>↗</Text>
            </View>
          </View>
        </Pressable>
      </Animated.View>

      <Animated.View
        style={[
          styles.face,
          styles.back,
          { opacity: backOpacity, transform: [{ scale: backScale }] },
        ]}
        pointerEvents={flipped ? 'auto' : 'none'}
        accessibilityLabel={backTitle}
      >
        <View style={styles.backHeader}>
          <Text style={styles.backTitle} numberOfLines={1}>{backTitle}</Text>
          <Pressable
            accessibilityRole="button"
            accessibilityLabel="Volver"
            onPress={handleClose}
            style={styles.close}
          >
            <Text style={styles.closeText}>×</Text>
          </Pressable>
        </View>

        <View style={styles.chipsWrap}>
          {loading ? (
            <ActivityIndicator color={ORANGE_DARK} style={styles.loader} />
          ) : error ? (
            <Pressable
              accessibilityRole="button"
              accessibilityLabel="Reintentar cargar categorías"
              onPress={handleRetry}
            >
              <Text style={styles.errorText}>{error}</Text>
            </Pressable>
          ) : categories && categories.length > 0 ? (
            <ScrollView
              style={styles.chipsScroll}
              contentContainerStyle={styles.chips}
              showsVerticalScrollIndicator
              nestedScrollEnabled
            >
              {categories.map((item) => (
                <View key={item} style={styles.chip}>
                  <Text style={styles.chipText}>{item}</Text>
                </View>
              ))}
            </ScrollView>
          ) : categories ? (
            <Text style={styles.emptyText}>Sin categorías por ahora</Text>
          ) : null}
        </View>

        <Pressable
          accessibilityRole="button"
          accessibilityLabel={goLabel}
          onPress={onGo}
          style={({ pressed }) => [styles.go, pressed && styles.goPressed]}
        >
          <View style={styles.goRow}>
            <Text style={styles.goText} numberOfLines={1}>{goLabel}</Text>
            <Text style={styles.goArrow}>→</Text>
          </View>
        </Pressable>
      </Animated.View>
    </View>
  );
}

const NAVY = '#0c2a4d';
const ORANGE = '#ea580c';
const ORANGE_DARK = '#D24C19';

const styles = StyleSheet.create({
  wrap: {
    marginBottom: spacing.md,
  },
  hero: {
    backgroundColor: NAVY,
    borderRadius: 8,
    marginBottom: spacing.md,
    paddingHorizontal: spacing.lg,
    paddingVertical: 10,
  },
  heroTitle: {
    color: '#ffffff',
    fontSize: 18,
    fontWeight: '800',
    marginBottom: 2,
  },
  heroSub: {
    color: 'rgba(255,255,255,0.8)',
    fontSize: 13,
  },
  cards: {
    flexDirection: 'row',
    gap: 10,
    marginBottom: spacing.md,
  },
  flip: {
    flex: 1,
    minHeight: 250,
  },
  face: {
    width: '100%',
  },
  card: {
    backgroundColor: colors.surface,
    borderColor: ORANGE,
    borderRadius: 8,
    borderWidth: 2,
    minHeight: 250,
    paddingHorizontal: spacing.md,
    paddingVertical: spacing.lg,
  },
  back: {
    backgroundColor: colors.surface,
    borderColor: ORANGE,
    borderRadius: 8,
    borderWidth: 2,
    bottom: 0,
    left: 0,
    minHeight: 250,
    padding: spacing.md,
    position: 'absolute',
    right: 0,
    top: 0,
  },
  pressed: {
    opacity: 0.92,
  },
  iconBox: {
    alignItems: 'center',
    alignSelf: 'center',
    backgroundColor: '#fff7ed',
    borderColor: '#fed7aa',
    borderRadius: 999,
    borderWidth: 2,
    height: 72,
    justifyContent: 'center',
    marginBottom: spacing.sm,
    width: 72,
  },
  icon: {
    color: ORANGE_DARK,
    fontSize: 32,
  },
  cardTitle: {
    color: NAVY,
    fontSize: 14,
    fontWeight: '800',
    marginBottom: 2,
    marginTop: 6,
  },
  cardSub: {
    color: colors.muted,
    fontSize: 11,
  },
  arrowWrap: {
    alignItems: 'flex-end',
    marginTop: 'auto',
    paddingTop: spacing.md,
  },
  arrow: {
    alignItems: 'center',
    backgroundColor: ORANGE_DARK,
    borderColor: ORANGE_DARK,
    borderRadius: 19,
    borderWidth: 1,
    elevation: 3,
    height: 38,
    justifyContent: 'center',
    shadowColor: '#0f172a',
    shadowOffset: { width: 0, height: 4 },
    shadowOpacity: 0.18,
    shadowRadius: 6,
    width: 38,
  },
  arrowText: {
    color: '#ffffff',
    fontSize: 20,
    fontWeight: '800',
    lineHeight: 22,
  },
  backHeader: {
    alignItems: 'center',
    flexDirection: 'row',
    gap: spacing.sm,
    justifyContent: 'space-between',
    marginBottom: spacing.sm,
  },
  backTitle: {
    color: NAVY,
    flex: 1,
    fontSize: 12,
    fontWeight: '800',
  },
  close: {
    alignItems: 'center',
    backgroundColor: colors.surface,
    borderColor: '#e5e7eb',
    borderRadius: 14,
    borderWidth: 1,
    height: 28,
    justifyContent: 'center',
    width: 28,
  },
  closeText: {
    color: NAVY,
    fontSize: 16,
    fontWeight: '600',
    lineHeight: 18,
  },
  chipsWrap: {
    flex: 1,
    minHeight: 0,
  },
  chipsScroll: {
    flex: 1,
  },
  chips: {
    flexDirection: 'row',
    flexWrap: 'wrap',
    gap: 6,
  },
  chip: {
    backgroundColor: colors.surface,
    borderColor: '#e5e7eb',
    borderRadius: 999,
    borderWidth: 1,
    paddingHorizontal: 8,
    paddingVertical: 4,
  },
  chipText: {
    color: '#334155',
    fontSize: 11,
  },
  loader: {
    marginTop: spacing.md,
  },
  errorText: {
    color: colors.danger,
    fontSize: 12,
  },
  emptyText: {
    color: '#94a3b8',
    fontSize: 12,
  },
  go: {
    backgroundColor: ORANGE_DARK,
    borderColor: ORANGE_DARK,
    borderRadius: 6,
    borderWidth: 1,
    marginTop: spacing.sm,
    paddingHorizontal: 14,
    paddingVertical: 9,
  },
  goPressed: {
    opacity: 0.9,
  },
  goRow: {
    alignItems: 'center',
    flexDirection: 'row',
    justifyContent: 'center',
  },
  goText: {
    color: colors.surface,
    flexShrink: 1,
    fontSize: 12,
    fontWeight: '700',
    textAlign: 'center',
  },
  goArrow: {
    color: colors.surface,
    flexShrink: 0,
    fontSize: 12,
    fontWeight: '700',
    marginLeft: 4,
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
