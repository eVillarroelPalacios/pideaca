import { ActivityIndicator, Image, Pressable, StyleSheet, Text, View } from 'react-native';

import { resolveAssetUrl } from '@/lib/assets';
import { colors, radius, spacing } from '@/theme';
import type { ProviderCard } from '@/types/api';

type Props = {
  provider: ProviderCard;
  selected?: boolean;
  favoriteBusy?: boolean;
  /** Tocar la tarjeta: navegar al detalle o elegir al prestador. */
  onPress?: () => void;
  /** Estrella de favorito. Si no se pasa, no se muestra. */
  onToggleFavorite?: () => void;
  /** Botones de servicio. Si no se pasa, se muestran como información. */
  onSelectService?: (code: string, name: string) => void;
};

const SERVICE_ICONS: Record<string, string> = {
  EMERGENCY: '🚨',
  SCHEDULED: '📅',
  QUOTE: '🧾',
};

/**
 * Tarjeta de prestador con el mismo esquema que la web de Solicitar Servicio:
 * cabecera con foto/logo circular, avatar, rating, promo, servicios que
 * ofrece y estrella de favorito. Reutilizada en Nueva solicitud y en
 * Prestadores.
 */
export function ProviderAdCard({
  provider,
  selected = false,
  favoriteBusy = false,
  onPress,
  onToggleFavorite,
  onSelectService,
}: Props) {
  const banner = resolveAssetUrl(provider.publicidad_image);
  const initial = provider.business_name.trim().charAt(0).toUpperCase() || 'P';
  const rating =
    provider.rating !== null
      ? `★ ${provider.rating.toFixed(1)} (${provider.ratings_count})`
      : '★ Sin calificar';

  return (
    <View style={[styles.card, selected && styles.cardSelected]}>
      <Pressable
        accessibilityRole="button"
        accessibilityState={{ selected }}
        disabled={!onPress}
        onPress={onPress}
        style={({ pressed }) => [styles.pressable, pressed && onPress ? styles.pressed : null]}
      >
        <View style={styles.header}>
          {banner ? (
            <Image
              source={{ uri: banner }}
              style={[styles.headerCircle, styles.headerImage]}
              resizeMode="cover"
              accessibilityIgnoresInvertColors
            />
          ) : (
            <View style={[styles.headerCircle, styles.headerFallback]}>
              <Text style={styles.headerInitial}>{initial}</Text>
            </View>
          )}

          <View
            style={[
              styles.availability,
              provider.is_available_now ? styles.availabilityOpen : styles.availabilityClosed,
            ]}
          >
            <Text
              style={[
                styles.availabilityText,
                provider.is_available_now
                  ? styles.availabilityTextOpen
                  : styles.availabilityTextClosed,
              ]}
            >
              {provider.is_available_now ? 'Disponible' : 'Cerrado'}
            </Text>
          </View>
        </View>

        <View style={styles.body}>
          <View style={styles.avatar}>
            <Text style={styles.avatarText}>{initial}</Text>
          </View>

          <View style={styles.info}>
            <Text style={styles.name} numberOfLines={1}>
              {provider.is_verified ? '✓ ' : ''}
              {provider.business_name}
            </Text>
            <Text style={styles.rating} numberOfLines={1}>
              {rating}
              {provider.zone ? ` · ${provider.zone}` : ''}
            </Text>
          </View>
        </View>

        {(provider.promos?.[0]?.etiqueta ?? provider.promo) ? (
          <View style={styles.promo}>
            <Text style={styles.promoText} numberOfLines={2}>
              🎁 {provider.promos?.[0]?.etiqueta ?? provider.promo}
            </Text>
          </View>
        ) : null}

        {provider.subgroups.length > 0 ? (
          <Text style={styles.tags} numberOfLines={1}>
            {provider.subgroups.map((subgroup) => subgroup.description).join(' · ')}
          </Text>
        ) : null}
      </Pressable>

      {onToggleFavorite ? (
        <Pressable
          accessibilityRole="button"
          accessibilityLabel={
            provider.is_favorite ? 'Quitar de favoritos' : 'Agregar a favoritos'
          }
          accessibilityState={{ selected: provider.is_favorite, busy: favoriteBusy }}
          disabled={favoriteBusy}
          onPress={onToggleFavorite}
          style={({ pressed }) => [styles.favorite, pressed && styles.favoritePressed]}
        >
          {favoriteBusy ? (
            <ActivityIndicator size="small" color={colors.brand} />
          ) : (
            <Text
              style={[styles.favoriteStar, provider.is_favorite && styles.favoriteStarActive]}
            >
              {provider.is_favorite ? '★' : '☆'}
            </Text>
          )}
        </Pressable>
      ) : null}

      {provider.service_types.length > 0 ? (
        <View style={styles.services}>
          {provider.service_types.map((type) => {
            const icon = SERVICE_ICONS[type.code] ?? '🛠️';
            // La urgencia solo se ofrece si el prestador está en línea
            // (misma regla que la web y que la etiqueta Disponible/Cerrado).
            const closedEmergency =
              type.code === 'EMERGENCY' && provider.is_available_now === false;

            return onSelectService ? (
              <Pressable
                key={type.code}
                accessibilityRole="button"
                accessibilityLabel={
                  closedEmergency ? `${type.name} (fuera de horario)` : type.name
                }
                accessibilityState={{ disabled: closedEmergency }}
                disabled={closedEmergency}
                onPress={() => onSelectService(type.code, type.name)}
                style={({ pressed }) => [
                  styles.service,
                  styles.serviceAction,
                  closedEmergency && styles.serviceDisabled,
                  pressed && !closedEmergency && styles.servicePressed,
                ]}
              >
                <Text style={[styles.serviceIcon, styles.serviceIconAction]}>{icon}</Text>
              </Pressable>
            ) : (
              <View key={type.code} style={[styles.service, styles.serviceInfo]}>
                <Text style={styles.serviceIcon}>{icon}</Text>
                <Text style={[styles.serviceText, styles.serviceTextInfo]} numberOfLines={1}>
                  {type.name}
                </Text>
              </View>
            );
          })}
        </View>
      ) : null}
    </View>
  );
}

const styles = StyleSheet.create({
  card: {
    backgroundColor: colors.surface,
    borderColor: colors.border,
    borderRadius: radius.lg,
    borderWidth: 1,
    marginBottom: spacing.md,
    overflow: 'hidden',
  },
  cardSelected: {
    backgroundColor: colors.brandSoft,
    borderColor: colors.brand,
    borderWidth: 2,
  },
  pressable: {
    overflow: 'hidden',
  },
  pressed: {
    opacity: 0.85,
  },
  header: {
    alignItems: 'center',
    backgroundColor: '#f1f5f9',
    borderBottomColor: colors.border,
    borderBottomWidth: 1,
    height: 140,
    justifyContent: 'center',
    width: '100%',
  },
  headerCircle: {
    alignItems: 'center',
    backgroundColor: colors.surface,
    borderColor: '#ffffff',
    borderRadius: 48,
    borderWidth: 3,
    elevation: 3,
    height: 96,
    justifyContent: 'center',
    shadowColor: '#0f172a',
    shadowOffset: { width: 0, height: 4 },
    shadowOpacity: 0.1,
    shadowRadius: 6,
    width: 96,
  },
  headerImage: {
    backgroundColor: '#f1f5f9',
  },
  headerFallback: {
    backgroundColor: colors.brandSoft,
  },
  headerInitial: {
    color: colors.brand,
    fontSize: 36,
    fontWeight: '800',
  },
  availability: {
    borderRadius: radius.pill,
    left: spacing.sm,
    paddingHorizontal: spacing.sm,
    paddingVertical: 3,
    position: 'absolute',
    top: spacing.sm,
  },
  availabilityOpen: {
    backgroundColor: colors.successSoft,
  },
  availabilityClosed: {
    backgroundColor: colors.background,
  },
  availabilityText: {
    fontSize: 11,
    fontWeight: '700',
  },
  availabilityTextOpen: {
    color: colors.success,
  },
  availabilityTextClosed: {
    color: colors.muted,
  },
  body: {
    alignItems: 'center',
    flexDirection: 'row',
    paddingHorizontal: spacing.md,
    paddingTop: spacing.md,
  },
  avatar: {
    alignItems: 'center',
    backgroundColor: colors.brandSoft,
    borderColor: colors.border,
    borderRadius: radius.pill,
    borderWidth: 1,
    height: 44,
    justifyContent: 'center',
    marginRight: spacing.md,
    width: 44,
  },
  avatarText: {
    color: colors.brandDark,
    fontSize: 18,
    fontWeight: '800',
  },
  info: {
    flex: 1,
  },
  name: {
    color: colors.text,
    fontSize: 16,
    fontWeight: '800',
  },
  rating: {
    color: colors.muted,
    fontSize: 13,
    marginTop: 2,
  },
  promo: {
    backgroundColor: colors.brandSoft,
    borderRadius: radius.sm,
    marginHorizontal: spacing.md,
    marginTop: spacing.sm,
    paddingHorizontal: spacing.sm,
    paddingVertical: spacing.xs,
  },
  promoText: {
    color: colors.brandDark,
    fontSize: 12,
    fontWeight: '700',
  },
  tags: {
    color: colors.brandDark,
    fontSize: 12,
    paddingHorizontal: spacing.md,
    paddingTop: spacing.sm,
  },
  favorite: {
    alignItems: 'center',
    backgroundColor: colors.surface,
    borderColor: colors.border,
    borderRadius: radius.pill,
    borderWidth: 1,
    height: 36,
    justifyContent: 'center',
    position: 'absolute',
    right: spacing.sm,
    top: spacing.sm,
    width: 36,
  },
  favoritePressed: {
    opacity: 0.7,
  },
  favoriteStar: {
    color: colors.muted,
    fontSize: 20,
    lineHeight: 24,
  },
  favoriteStarActive: {
    color: '#f59e0b',
  },
  services: {
    flexDirection: 'row',
    flexWrap: 'wrap',
    gap: spacing.sm,
    padding: spacing.md,
  },
  service: {
    alignItems: 'center',
    borderRadius: radius.sm,
    flexDirection: 'row',
    gap: 4,
    paddingHorizontal: spacing.md,
    paddingVertical: spacing.sm,
  },
  serviceAction: {
    alignItems: 'center',
    backgroundColor: colors.brand,
    borderRadius: radius.md,
    height: 38,
    justifyContent: 'center',
    paddingHorizontal: 0,
    paddingVertical: 0,
    width: 38,
  },
  serviceInfo: {
    backgroundColor: colors.background,
    borderColor: colors.border,
    borderWidth: 1,
  },
  servicePressed: {
    opacity: 0.8,
  },
  serviceDisabled: {
    backgroundColor: '#e5e7eb',
    opacity: 0.6,
  },
  serviceIcon: {
    fontSize: 12,
  },
  serviceIconAction: {
    fontSize: 16,
  },
  serviceText: {
    fontSize: 12,
    fontWeight: '700',
  },
  serviceTextInfo: {
    color: colors.text,
  },
});
