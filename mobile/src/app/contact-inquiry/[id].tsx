import { router, useFocusEffect, useLocalSearchParams } from 'expo-router';
import { useCallback, useState } from 'react';
import {
  Image,
  Linking,
  Pressable,
  RefreshControl,
  ScrollView,
  StyleSheet,
  Text,
  TextInput,
  View,
} from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';

import { ApiError, api } from '@/api/client';
import { useAuth } from '@/auth/AuthContext';
import { ComboField } from '@/components/ComboField';
import { ErrorBanner } from '@/components/ErrorBanner';
import { LoadingScreen } from '@/components/LoadingScreen';
import { PrimaryButton } from '@/components/PrimaryButton';
import {
  formatInquiryDate,
  INQUIRY_STATUS_OPTIONS,
  inquiryPriorityLabel,
  inquiryRoleLabel,
  inquiryStatusLabel,
  inquiryStatusStyle,
  inquiryTypeLabel,
  inquiryTypeStyle,
  replyMailto,
} from '@/lib/contactInquiries';
import { colors, radius, spacing } from '@/theme';
import type { ContactInquiry, ContactInquiryStatus } from '@/types/api';

/**
 * Detalle de un caso de Consultas y Soporte con su hilo de respuestas.
 * Misma ventana para todos los roles: el autor y la bandeja responden acá.
 */
export default function ContactInquiryDetailScreen() {
  const { id } = useLocalSearchParams<{ id: string }>();
  const inquiryId = Number(id);
  const invalidId = !Number.isInteger(inquiryId) || inquiryId <= 0;
  const { user } = useAuth();

  const [inquiry, setInquiry] = useState<ContactInquiry | null>(null);
  const [loading, setLoading] = useState(!invalidId);
  const [refreshing, setRefreshing] = useState(false);
  const [error, setError] = useState<string | null>(invalidId ? 'Caso inválido.' : null);
  const [reply, setReply] = useState('');
  const [sending, setSending] = useState(false);
  const [acting, setActing] = useState(false);

  const isPrincipal = Boolean(user?.is_admin_principal ?? user?.is_admin);
  const isAssistant = Boolean(user?.is_support_assistant);
  // Bandeja (admin total o asistente asignado): responde y cambia estados.
  const isPrivileged = isPrincipal || isAssistant;

  const load = useCallback(
    async (silent = false) => {
      if (invalidId) {
        return;
      }

      if (!silent) {
        setLoading(true);
      }

      try {
        const response = await api.contactInquiry(inquiryId);
        setInquiry(response.data.contact_inquiry);
        setError(null);
      } catch (caught) {
        if (!silent) {
          setError(
            caught instanceof ApiError ? caught.message : 'No pudimos cargar el caso.',
          );
        }
      } finally {
        if (!silent) {
          setLoading(false);
        }
      }
    },
    [inquiryId, invalidId],
  );

  useFocusEffect(
    useCallback(() => {
      void load();
    }, [load]),
  );

  async function handleRefresh() {
    setRefreshing(true);
    await load(true);
    setRefreshing(false);
  }

  async function handleReply() {
    const body = reply.trim();

    if (!body) {
      setError('Escribí tu respuesta.');
      return;
    }

    setSending(true);
    setError(null);

    try {
      const response = await api.replyContactInquiry(inquiryId, body);
      setInquiry(response.contact_inquiry);
      setReply('');
    } catch (caught) {
      setError(
        caught instanceof ApiError ? caught.message : 'No pudimos enviar la respuesta.',
      );
    } finally {
      setSending(false);
    }
  }

  async function handleStatus(next: ContactInquiryStatus) {
    setActing(true);
    setError(null);

    try {
      const response = await api.updateContactInquiryStatus(inquiryId, next);
      setInquiry((current) =>
        current ? { ...current, status: response.contact_inquiry.status } : current,
      );
      await load(true);
    } catch (caught) {
      setError(
        caught instanceof ApiError ? caught.message : 'No pudimos cambiar el estado.',
      );
    } finally {
      setActing(false);
    }
  }

  if (loading) {
    return <LoadingScreen message="Cargando caso…" />;
  }

  const statusStyle = inquiry ? inquiryStatusStyle(inquiry.status) : null;
  const typeStyle = inquiry ? inquiryTypeStyle(inquiry.inquiry_type) : null;

  return (
    <SafeAreaView style={styles.safe} edges={['top', 'left', 'right']}>
      <View style={styles.header}>
        <Pressable
          accessibilityRole="button"
          onPress={() => router.back()}
          style={styles.backButton}
        >
          <Text style={styles.backText}>‹ Atrás</Text>
        </Pressable>
        <Text style={styles.title}>Caso #{inquiry?.id ?? id}</Text>
        <View style={styles.headerSpacer} />
      </View>

      <ScrollView
        contentContainerStyle={styles.content}
        keyboardShouldPersistTaps="handled"
        refreshControl={
          <RefreshControl
            refreshing={refreshing}
            onRefresh={handleRefresh}
            tintColor={colors.brand}
            colors={[colors.brand]}
          />
        }
      >
        <ErrorBanner message={error} />

        {!inquiry ? (
          <View style={styles.empty}>
            <Text style={styles.emptyText}>
              No encontramos este caso. Puede que ya no esté disponible.
            </Text>
          </View>
        ) : (
          <>
            <View style={styles.badges}>
              {statusStyle ? (
                <View
                  style={[
                    styles.badge,
                    { backgroundColor: statusStyle.background, borderColor: statusStyle.border },
                  ]}
                >
                  <Text style={[styles.badgeText, { color: statusStyle.foreground }]}>
                    {inquiryStatusLabel(inquiry.status)}
                  </Text>
                </View>
              ) : null}
              {typeStyle ? (
                <View
                  style={[
                    styles.badge,
                    { backgroundColor: typeStyle.background, borderColor: typeStyle.border },
                  ]}
                >
                  <Text style={[styles.badgeText, { color: typeStyle.foreground }]}>
                    {inquiryTypeLabel(inquiry.inquiry_type)}
                  </Text>
                </View>
              ) : null}
              {(inquiry.priority ?? 'normal') === 'urgent' ? (
                <View style={[styles.badge, styles.urgentBadge]}>
                  <Text style={[styles.badgeText, styles.urgentText]}>Urgente</Text>
                </View>
              ) : null}
            </View>

            <View style={styles.card}>
              <Text style={styles.cardName}>{inquiry.full_name}</Text>
              <Text style={styles.cardEmail}>{inquiry.email}</Text>
              <Text style={styles.cardMeta}>
                {inquiryRoleLabel(inquiry.role)} · {formatInquiryDate(inquiry.created_at)}
                {inquiry.related_source && inquiry.related_id
                  ? ` · Pedido #${inquiry.related_id}`
                  : ''}
                {isPrivileged ? ` · Atiende: ${inquiry.assignee?.name ?? 'Sin asignar'}` : ''}
              </Text>
              <Text style={styles.cardMessage}>{inquiry.message}</Text>
              {inquiry.photo_url ? (
                <Image source={{ uri: inquiry.photo_url }} style={styles.photo} />
              ) : null}
            </View>

            <Text style={styles.sectionTitle}>
              Respuestas{(inquiry.replies?.length ?? 0) > 0 ? ` (${inquiry.replies?.length})` : ''}
            </Text>

            {(inquiry.replies ?? []).length === 0 ? (
              <Text style={styles.noReplies}>Todavía no hay respuestas en este caso.</Text>
            ) : (
              (inquiry.replies ?? []).map((item) => (
                <View
                  key={item.id}
                  style={[styles.reply, item.author.is_admin && styles.replyAdmin]}
                >
                  <Text style={styles.replyAuthor}>
                    {item.author.is_admin ? '🛎️ PideAca' : (item.author.name ?? 'Usuario')}
                    <Text style={styles.replyDate}>
                      {' '}
                      · {formatInquiryDate(item.created_at)}
                    </Text>
                  </Text>
                  <Text style={styles.replyBody}>{item.body}</Text>
                </View>
              ))
            )}

            <Text style={styles.sectionTitle}>Responder</Text>
            <TextInput
              accessibilityLabel="Tu respuesta"
              value={reply}
              onChangeText={setReply}
              placeholder="Escribí tu respuesta…"
              placeholderTextColor={colors.muted}
              multiline
              numberOfLines={3}
              textAlignVertical="top"
              style={styles.input}
            />
            <PrimaryButton
              title="Enviar respuesta"
              onPress={() => void handleReply()}
              loading={sending}
              disabled={sending}
            />
            {isPrivileged ? (
              <Pressable
                accessibilityRole="link"
                accessibilityLabel="Responder por correo"
                onPress={() => {
                  void Linking.openURL(
                    replyMailto(inquiry.email, inquiry.inquiry_type),
                  ).catch(() => undefined);
                }}
                style={styles.mailLink}
              >
                <Text style={styles.mailLinkText}>Responder por correo</Text>
              </Pressable>
            ) : null}

            {isPrivileged ? (
              <View style={styles.adminBox}>
                <Text style={styles.sectionTitle}>Estado (bandeja)</Text>
                <ComboField<ContactInquiryStatus>
                  label="Estado del caso"
                  value={inquiry.status as ContactInquiryStatus}
                  options={INQUIRY_STATUS_OPTIONS.map((option) => ({
                    value: option.value,
                    label: `${option.label}${option.value === inquiry.status ? ' (actual)' : ''}`,
                  }))}
                  onChange={(next) => void handleStatus(next)}
                  title="Cambiar estado"
                />
                {acting ? <Text style={styles.acting}>Guardando…</Text> : null}
              </View>
            ) : (
              <Text style={styles.priorityLine}>
                Prioridad: {inquiryPriorityLabel(inquiry.priority)}
              </Text>
            )}
          </>
        )}
      </ScrollView>
    </SafeAreaView>
  );
}

const styles = StyleSheet.create({
  safe: {
    backgroundColor: colors.background,
    flex: 1,
  },
  header: {
    alignItems: 'center',
    flexDirection: 'row',
    justifyContent: 'space-between',
    paddingHorizontal: spacing.lg,
    paddingVertical: spacing.md,
  },
  backButton: {
    minWidth: 70,
  },
  backText: {
    color: colors.brandDark,
    fontSize: 16,
    fontWeight: '600',
  },
  title: {
    color: colors.text,
    fontSize: 18,
    fontWeight: '800',
  },
  headerSpacer: {
    minWidth: 70,
  },
  content: {
    padding: spacing.lg,
    paddingBottom: spacing.xxl,
  },
  empty: {
    alignItems: 'center',
    paddingVertical: spacing.xxl,
  },
  emptyText: {
    color: colors.muted,
    fontSize: 14,
    textAlign: 'center',
  },
  badges: {
    flexDirection: 'row',
    flexWrap: 'wrap',
    gap: spacing.sm,
    marginBottom: spacing.md,
  },
  badge: {
    borderRadius: radius.pill,
    borderWidth: 1,
    paddingHorizontal: spacing.sm,
    paddingVertical: 2,
  },
  badgeText: {
    fontSize: 11,
    fontWeight: '700',
  },
  urgentBadge: {
    backgroundColor: '#fee2e2',
    borderColor: '#fecaca',
  },
  urgentText: {
    color: '#b91c1c',
  },
  card: {
    backgroundColor: colors.surface,
    borderColor: colors.border,
    borderRadius: radius.lg,
    borderWidth: 1,
    marginBottom: spacing.md,
    padding: spacing.lg,
  },
  cardName: {
    color: colors.text,
    fontSize: 16,
    fontWeight: '800',
  },
  cardEmail: {
    color: colors.muted,
    fontSize: 12,
    marginTop: 2,
  },
  cardMeta: {
    color: colors.muted,
    fontSize: 12,
    marginTop: spacing.xs,
  },
  cardMessage: {
    color: colors.text,
    fontSize: 14,
    lineHeight: 20,
    marginTop: spacing.sm,
  },
  photo: {
    borderRadius: radius.md,
    height: 220,
    marginTop: spacing.md,
    width: '100%',
  },
  sectionTitle: {
    color: colors.text,
    fontSize: 15,
    fontWeight: '800',
    marginBottom: spacing.sm,
    marginTop: spacing.md,
  },
  noReplies: {
    color: colors.muted,
    fontSize: 13,
  },
  reply: {
    backgroundColor: colors.surface,
    borderColor: colors.border,
    borderRadius: radius.lg,
    borderWidth: 1,
    marginBottom: spacing.sm,
    padding: spacing.md,
  },
  replyAdmin: {
    borderColor: colors.brand,
    borderLeftWidth: 4,
  },
  replyAuthor: {
    color: colors.text,
    fontSize: 13,
    fontWeight: '800',
  },
  replyDate: {
    color: colors.muted,
    fontWeight: '400',
  },
  replyBody: {
    color: colors.text,
    fontSize: 14,
    lineHeight: 20,
    marginTop: 4,
  },
  input: {
    backgroundColor: colors.surface,
    borderColor: colors.border,
    borderRadius: radius.md,
    borderWidth: 1,
    color: colors.text,
    fontSize: 14,
    marginBottom: spacing.md,
    minHeight: 80,
    paddingHorizontal: spacing.md,
    paddingVertical: spacing.sm,
  },
  adminBox: {
    marginTop: spacing.md,
  },
  mailLink: {
    alignItems: 'center',
    paddingVertical: spacing.md,
  },
  mailLinkText: {
    color: colors.brandDark,
    fontSize: 13,
    fontWeight: '700',
  },
  acting: {
    color: colors.muted,
    fontSize: 12,
  },
  priorityLine: {
    color: colors.muted,
    fontSize: 12,
    marginTop: spacing.md,
  },
});
