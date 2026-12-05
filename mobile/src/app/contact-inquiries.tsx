import { router, useFocusEffect } from 'expo-router';
import { useCallback, useEffect, useRef, useState } from 'react';
import {
  FlatList,
  Image,
  Modal,
  Pressable,
  RefreshControl,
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
  type CountryVisit,
  formatInquiryDate,
  INQUIRY_FILTERS,
  INQUIRY_PRIORITY_OPTIONS,
  type InquiryFilter,
  inquiryPriorityLabel,
  inquiryRoleLabel,
  inquiryStatusLabel,
  inquiryStatusStyle,
  INQUIRY_TYPE_OPTIONS,
  inquiryTypeLabel,
  inquiryTypeStyle,
  type TopVisit,
  VISIT_RANGE_OPTIONS,
  type VisitRangeKey,
} from '@/lib/contactInquiries';
import { HelpButton } from '@/components/HelpButton';
import { type LocalPhoto, pickSingleImage } from '@/lib/media';
import { colors, radius, spacing } from '@/theme';
import type {
  ContactInquiry,
  ContactInquiryCounts,
  ContactInquiryPriority,
  ContactInquiryType,
  VisitStats,
} from '@/types/api';

const PAGE_SIZE = 20;
const POLL_MS = 8000;

const EMPTY_COUNTS: ContactInquiryCounts = {
  all: 0,
  new: 0,
  in_progress: 0,
  resolved: 0,
  closed: 0,
  mine: 0,
};

const RELATED_SOURCES: { value: 'service' | 'commerce'; label: string }[] = [
  { value: 'service', label: 'Servicio (hogar)' },
  { value: 'commerce', label: 'Pedido (comercio)' },
];

/** Posiciones fijas del mapa esquemático para los 4 países top. */
type VisitMapSlot = {
  left: `${number}%`;
  top: `${number}%`;
  tagLeft?: `${number}%`;
  tagTop?: `${number}%`;
};

const VISIT_MAP_SLOTS: VisitMapSlot[] = [
  { left: '18%', top: '38%', tagLeft: '18%', tagTop: '52%' },
  { left: '48%', top: '28%', tagLeft: '48%', tagTop: '42%' },
  { left: '24%', top: '60%' },
  { left: '28%', top: '78%' },
];

export default function ContactInquiriesScreen() {
  const { user } = useAuth();
  // Espejo web: bandeja total solo para el admin principal; el asistente
  // ve sus asignados; el resto ve únicamente sus propios casos.
  const isPrincipal = Boolean(user?.is_admin_principal ?? user?.is_admin);
  const isAssistant = Boolean(user?.is_support_assistant);
  const canManage = isPrincipal || isAssistant;
  // + Nuevo caso solo en Mis casos (bandeja nunca crea: ni admin ni asistentes).
  const canCreate = !canManage;
  const [items, setItems] = useState<ContactInquiry[]>([]);
  const [counts, setCounts] = useState<ContactInquiryCounts>(EMPTY_COUNTS);
  const [filter, setFilter] = useState<InquiryFilter>('all');
  const [typeFilter, setTypeFilter] = useState<ContactInquiryType | string | null>(null);
  const [priorityFilter, setPriorityFilter] = useState<ContactInquiryPriority | string | null>(null);
  const [roleFilter, setRoleFilter] = useState<string | null>(null);
  const [roleOptions, setRoleOptions] = useState<{ value: string; label: string }[]>([]);
  const [page, setPage] = useState(1);
  const [lastPage, setLastPage] = useState(1);
  const [total, setTotal] = useState(0);
  const [loading, setLoading] = useState(true);
  const [refreshing, setRefreshing] = useState(false);
  const [loadingMore, setLoadingMore] = useState(false);
  const [error, setError] = useState<string | null>(null);
  // Nuevo caso (misma ventana, se configura sola por rol).
  const [formOpen, setFormOpen] = useState(false);
  const [formType, setFormType] = useState<ContactInquiryType>('consulta');
  const [formPriority, setFormPriority] = useState<ContactInquiryPriority>('normal');
  const [formMessage, setFormMessage] = useState('');
  const [formRelatedSource, setFormRelatedSource] = useState<'service' | 'commerce' | null>(null);
  const [formRelatedId, setFormRelatedId] = useState('');
  const [formPhoto, setFormPhoto] = useState<LocalPhoto | null>(null);
  const [formSubmitting, setFormSubmitting] = useState(false);
  const [visitsVisible, setVisitsVisible] = useState(false);
  const [visitStats, setVisitStats] = useState<VisitStats | null>(null);
  const [visitRange, setVisitRange] = useState<VisitRangeKey>('d7');
  const [visitLoading, setVisitLoading] = useState(false);
  const [visitError, setVisitError] = useState<string | null>(null);

  // Estadísticas reales (misma fuente que el modal web). Se recargan
  // cada vez que se abre el modal. Los setState viven en los callbacks
  // (regla react-hooks/set-state-in-effect).
  const loadVisitStats = useCallback(async () => {
    setVisitLoading(true);
    setVisitError(null);

    try {
      const response = await api.contactInquiryVisitStats();
      setVisitStats(response.data);
    } catch (caught) {
      setVisitError(
        caught instanceof ApiError
          ? caught.message
          : 'No pudimos cargar las estadísticas.',
      );
    } finally {
      setVisitLoading(false);
    }
  }, []);

  useEffect(() => {
    if (!visitsVisible) {
      return;
    }

    let active = true;

    api
      .contactInquiryVisitStats()
      .then((response) => {
        if (active) {
          setVisitStats(response.data);
        }
      })
      .catch((caught: unknown) => {
        if (active) {
          setVisitError(
            caught instanceof ApiError
              ? caught.message
              : 'No pudimos cargar las estadísticas.',
          );
        }
      })
      .finally(() => {
        if (active) {
          setVisitLoading(false);
        }
      });

    return () => {
      active = false;
    };
  }, [visitsVisible]);

  const visitRangeData = visitStats?.ranges[visitRange] ?? { countries: [], days: [], top: [] };
  const visitRangeCountries: CountryVisit[] = visitRangeData.countries;
  const visitRangeTop: TopVisit[] = visitRangeData.top ?? [];
  const visitRangeDays = visitRangeData.days;
  const visitDayMax = Math.max(1, ...visitRangeDays.map((day) => day.visits));

  // Descarta respuestas viejas si el usuario cambia de filtro rápido.
  const requestId = useRef(0);
  // Firma de la primera página: solo repinta el sondeo si algo cambió.
  const listSig = useRef<string | null>(null);
  // Alcance fijo por rol: el admin siempre ve la bandeja, el resto
  // siempre ve sus propios casos (sin tabs).
  const showAll = canManage;

  const fetchPage = useCallback(
    async (nextPage: number, replace: boolean, silent = false) => {
      const id = ++requestId.current;

      try {
        const response = await api.contactInquiries({
          status: filter,
          type: typeFilter ?? undefined,
          priority: priorityFilter ?? undefined,
          role: roleFilter ?? undefined,
          mine: !showAll || undefined,
          per_page: PAGE_SIZE,
          page: nextPage,
        });

        if (id !== requestId.current) {
          return;
        }

        const roles = response.filters?.roles ?? [];
        setRoleOptions(roles.map((value) => ({ value, label: inquiryRoleLabel(value) })));

        if (silent && replace && nextPage === 1) {
          const sig = response.data
            .map((x) => `${x.id}:${x.status}`)
            .join('|');
          setCounts(response.counts);
          setPage(response.meta.current_page);
          setLastPage(response.meta.last_page);
          setTotal(response.meta.total);
          if (sig === listSig.current) {
            return;
          }
          listSig.current = sig;
          setItems(response.data);
          setError(null);
          return;
        }

        if (replace && nextPage === 1) {
          listSig.current = response.data
            .map((x) => `${x.id}:${x.status}`)
            .join('|');
        }
        setItems((current) => (replace ? response.data : [...current, ...response.data]));
        setCounts(response.counts);
        setPage(response.meta.current_page);
        setLastPage(response.meta.last_page);
        setTotal(response.meta.total);
        setError(null);
      } catch (caught) {
        if (id !== requestId.current) {
          return;
        }

        if (silent) {
          return;
        }
        setError(
          caught instanceof ApiError
            ? caught.message
            : 'No pudimos cargar las consultas.',
        );
      }
    },
    [filter, showAll, typeFilter, priorityFilter, roleFilter],
  );

  // Se recarga al entrar y cada vez que cambia el filtro.
  useFocusEffect(
    useCallback(() => {
      let active = true;

      setLoading(true);
      void fetchPage(1, true).finally(() => {
        if (active) {
          setLoading(false);
        }
      });

      return () => {
        active = false;
      };
    }, [fetchPage]),
  );

  // Sondeo en vivo: solo la pantalla enfocada, solo primera página,
  // y solo repinta si la firma cambió. Pull-to-refresh sigue intacto.
  useFocusEffect(
    useCallback(() => {
      const timer = setInterval(() => {
        if (page !== 1 || loadingMore || refreshing || visitsVisible) {
          return;
        }
        void fetchPage(1, true, true);
      }, POLL_MS);

      return () => clearInterval(timer);
    }, [fetchPage, page, loadingMore, refreshing, visitsVisible]),
  );

  async function handleRefresh() {
    setRefreshing(true);
    await fetchPage(1, true);
    setRefreshing(false);
  }

  async function handleLoadMore() {
    if (loadingMore || page >= lastPage) {
      return;
    }

    setLoadingMore(true);
    await fetchPage(page + 1, false);
    setLoadingMore(false);
  }

  function selectFilter(next: InquiryFilter) {
    if (next !== filter) {
      setFilter(next);
    }
  }

  function resetForm() {
    setFormType('consulta');
    setFormPriority('normal');
    setFormMessage('');
    setFormRelatedSource(null);
    setFormRelatedId('');
    setFormPhoto(null);
  }

  async function handlePickPhoto() {
    const picked = await pickSingleImage();

    if (picked) {
      setFormPhoto(picked);
    }
  }

  async function handleSubmitCase() {
    const message = formMessage.trim();

    if (!message) {
      setError('Escribí tu mensaje para crear el caso.');
      return;
    }

    const relatedId = Number(formRelatedId);

    if (formRelatedSource && (!Number.isInteger(relatedId) || relatedId <= 0)) {
      setError('Indicá el número del pedido linkeado o quitá el tipo.');
      return;
    }

    setFormSubmitting(true);
    setError(null);

    try {
      await api.createContactInquiry({
        inquiry_type: formType,
        message,
        priority: formPriority,
        ...(formRelatedSource ? { related_source: formRelatedSource } : {}),
        ...(formRelatedSource ? { related_id: relatedId } : {}),
        ...(formPhoto ? { photo: formPhoto } : {}),
      });
      resetForm();
      setFormOpen(false);
      await fetchPage(1, true);
    } catch (caught) {
      setError(
        caught instanceof ApiError ? caught.message : 'No pudimos crear el caso.',
      );
    } finally {
      setFormSubmitting(false);
    }
  }

  if (loading && items.length === 0) {
    return <LoadingScreen message="Cargando consultas…" />;
  }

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
        <Text style={styles.title}>Consultas y Soporte</Text>
        <HelpButton screen="contact-inquiries" />
        <Pressable
          accessibilityRole="button"
          accessibilityLabel="Actualizar consultas"
          onPress={() => void handleRefresh()}
          style={styles.refreshButton}
        >
          <Text style={styles.refreshText}>Actualizar</Text>
        </Pressable>
      </View>

      {isPrincipal ? (
        <View style={styles.visitsRow}>
          <Pressable
            accessibilityRole="button"
            accessibilityLabel="Ver visitas por país"
            onPress={() => {
              setVisitLoading(true);
              setVisitError(null);
              setVisitsVisible(true);
            }}
            style={({ pressed }) => [styles.visitsButton, pressed && styles.cardPressed]}
          >
            <Text style={styles.visitsButtonText}>🌐 Ver Visitas por País</Text>
          </Pressable>
        </View>
      ) : null}

      <View style={styles.scopeRow}>
        {showAll ? (
          <Text style={styles.scopeTitle}>
            {isAssistant ? 'Tus casos asignados' : `Bandeja${counts.all > 0 ? ` (${counts.all})` : ''}`}
          </Text>
        ) : (
          <Text style={styles.scopeTitle}>
            Mis casos{counts.mine > 0 ? ` (${counts.mine})` : ''}
          </Text>
        )}
        {canCreate ? (
          <Pressable
            accessibilityRole="button"
            accessibilityLabel={formOpen ? 'Cerrar nuevo caso' : 'Abrir un caso'}
            onPress={() => setFormOpen((open) => !open)}
            style={[styles.newCaseButton, formOpen && styles.newCaseButtonActive]}
          >
            <Text style={[styles.newCaseText, formOpen && styles.newCaseTextActive]}>
              {formOpen ? '✕ Cerrar' : '+ Nuevo caso'}
            </Text>
          </Pressable>
        ) : null}
      </View>

      {formOpen && canCreate ? (
        <View style={styles.formCard}>
          <Text style={styles.formTitle}>Abrir un caso</Text>
          <ComboField<ContactInquiryType>
            label="Categoría"
            value={formType}
            options={INQUIRY_TYPE_OPTIONS}
            onChange={(next) => setFormType(next)}
            title="Elegir categoría"
          />
          <ComboField<ContactInquiryPriority>
            label="Prioridad"
            value={formPriority}
            options={INQUIRY_PRIORITY_OPTIONS}
            onChange={(next) => setFormPriority(next)}
            title="Elegir prioridad"
          />
          <ComboField<'service' | 'commerce'>
            label="Pedido linkeado (opcional)"
            value={formRelatedSource}
            options={RELATED_SOURCES}
            onChange={(next) => setFormRelatedSource(next)}
            allowEmpty
            emptyLabel="Sin pedido linkeado"
            onClear={() => {
              setFormRelatedSource(null);
              setFormRelatedId('');
            }}
            title="Linkear pedido"
          />
          {formRelatedSource ? (
            <TextInput
              accessibilityLabel="Número del pedido"
              value={formRelatedId}
              onChangeText={setFormRelatedId}
              placeholder="Número del pedido"
              placeholderTextColor={colors.muted}
              keyboardType="numeric"
              style={styles.textInput}
            />
          ) : null}
          <TextInput
            accessibilityLabel="Mensaje del caso"
            value={formMessage}
            onChangeText={setFormMessage}
            placeholder="Contanos qué pasó…"
            placeholderTextColor={colors.muted}
            multiline
            numberOfLines={4}
            textAlignVertical="top"
            style={[styles.textInput, styles.messageInput]}
          />
          {formPhoto ? (
            <View style={styles.photoRow}>
              <Image source={{ uri: formPhoto.uri }} style={styles.photoThumb} />
              <Pressable
                accessibilityRole="button"
                accessibilityLabel="Quitar foto"
                onPress={() => setFormPhoto(null)}
                style={styles.photoRemove}
              >
                <Text style={styles.photoRemoveText}>Quitar</Text>
              </Pressable>
            </View>
          ) : (
            <Pressable
              accessibilityRole="button"
              accessibilityLabel="Adjuntar foto"
              onPress={() => void handlePickPhoto()}
              style={styles.photoButton}
            >
              <Text style={styles.photoButtonText}>📎 Adjuntar foto (opcional)</Text>
            </Pressable>
          )}
          <PrimaryButton
            title="Enviar caso"
            onPress={() => void handleSubmitCase()}
            loading={formSubmitting}
            disabled={formSubmitting}
          />
        </View>
      ) : null}

      <View style={styles.filterComboWrap}>
        <ComboField<InquiryFilter>
          label="Estado"
          value={filter}
          options={INQUIRY_FILTERS.map((option) => ({
            value: option.value,
            label: `${option.label} (${counts[option.value]})`,
          }))}
          onChange={(next) => selectFilter(next)}
          title="Filtrar por estado"
        />
      </View>

      <View style={styles.filterComboWrap}>
        <ComboField<string>
          label="Categoría"
          value={typeFilter}
          options={INQUIRY_TYPE_OPTIONS.map((option) => ({
            value: option.value as string,
            label: option.label,
          }))}
          onChange={(next) => setTypeFilter(next)}
          allowEmpty
          emptyLabel="Todas las categorías"
          onClear={() => setTypeFilter(null)}
          title="Filtrar por categoría"
        />
      </View>

      <View style={styles.filterComboWrap}>
        <ComboField<string>
          label="Prioridad"
          value={priorityFilter}
          options={INQUIRY_PRIORITY_OPTIONS.map((option) => ({
            value: option.value as string,
            label: option.label,
          }))}
          onChange={(next) => setPriorityFilter(next)}
          allowEmpty
          emptyLabel="Todas las prioridades"
          onClear={() => setPriorityFilter(null)}
          title="Filtrar por prioridad"
        />
      </View>

      {showAll ? (
        <View style={styles.filterComboWrap}>
          <ComboField<string>
            label="Rol"
            value={roleFilter}
            options={roleOptions}
            onChange={(next) => setRoleFilter(next)}
            allowEmpty
            emptyLabel="Todos los roles"
            onClear={() => setRoleFilter(null)}
            title="Filtrar por rol"
          />
        </View>
      ) : null}

      <View style={styles.listContainer}>
        <ErrorBanner message={error} />

        <FlatList
          data={items}
          keyExtractor={(item) => String(item.id)}
          contentContainerStyle={styles.list}
          refreshControl={
            <RefreshControl
              refreshing={refreshing}
              onRefresh={handleRefresh}
              tintColor={colors.brand}
              colors={[colors.brand]}
            />
          }
          onEndReached={handleLoadMore}
          onEndReachedThreshold={0.4}
          ListEmptyComponent={
            <View style={styles.empty}>
              <Text style={styles.emptyTitle}>No se encontraron consultas</Text>
              <Text style={styles.emptyText}>
                Los mensajes enviados desde el formulario de contacto del sitio van a aparecer acá.
              </Text>
            </View>
          }
          ListFooterComponent={
            <Text style={styles.count}>
              {total === 0
                ? ' '
                : `${items.length} de ${total}${page < lastPage ? ' · bajá para ver más' : ''}`}
            </Text>
          }
          renderItem={({ item }) => {
            const statusStyle = inquiryStatusStyle(item.status);
            const typeStyle = inquiryTypeStyle(item.inquiry_type);

            return (
              <Pressable
                accessibilityRole="button"
                onPress={() =>
                  router.push({
                    pathname: '/contact-inquiry/[id]',
                    params: { id: String(item.id) },
                  })
                }
                style={({ pressed }) => [styles.card, pressed && styles.cardPressed]}
              >
                <View style={styles.cardTop}>
                  <Text style={styles.cardName} numberOfLines={1}>
                    {item.full_name}
                  </Text>
                  <View
                    style={[
                      styles.badge,
                      { backgroundColor: statusStyle.background, borderColor: statusStyle.border },
                    ]}
                  >
                    <Text style={[styles.badgeText, { color: statusStyle.foreground }]}>
                      {inquiryStatusLabel(item.status)}
                    </Text>
                  </View>
                </View>

                <View style={styles.cardMeta}>
                  <View
                    style={[
                      styles.badge,
                      { backgroundColor: typeStyle.background, borderColor: typeStyle.border },
                    ]}
                  >
                    <Text style={[styles.badgeText, { color: typeStyle.foreground }]}>
                      {inquiryTypeLabel(item.inquiry_type)}
                    </Text>
                  </View>
                  {(item.priority ?? 'normal') === 'urgent' ? (
                    <View style={[styles.badge, styles.urgentBadge]}>
                      <Text style={[styles.badgeText, styles.urgentText]}>Urgente</Text>
                    </View>
                  ) : null}
                  <Text style={styles.cardDate}>{formatInquiryDate(item.created_at)}</Text>
                </View>

                <Text style={styles.cardMessage} numberOfLines={2}>
                  {item.message}
                </Text>
                <Text style={styles.cardEmail} numberOfLines={1}>
                  {item.email}
                  {(item.replies_count ?? 0) > 0 ? ` · 💬 ${item.replies_count}` : ''}
                  {item.role ? ` · ${inquiryRoleLabel(item.role)}` : ''}
                  {item.priority && item.priority !== 'normal'
                    ? ` · ${inquiryPriorityLabel(item.priority)}`
                    : ''}
                  {isPrincipal
                    ? ` · Atiende: ${item.assignee?.name ?? 'Sin asignar'}`
                    : ''}
                </Text>
              </Pressable>
            );
          }}
        />
      </View>

      <Modal
        visible={visitsVisible}
        transparent
        animationType="fade"
        onRequestClose={() => setVisitsVisible(false)}
      >
        <View style={styles.visitsOverlay}>
          <View style={styles.visitsCard}>
            <View style={styles.visitsHeader}>
              <Text style={styles.visitsTitle}>Estadísticas de Visitas por País</Text>
              <Pressable
                accessibilityRole="button"
                accessibilityLabel="Cerrar estadísticas"
                onPress={() => setVisitsVisible(false)}
                style={styles.visitsClose}
              >
                <Text style={styles.visitsCloseText}>✕</Text>
              </Pressable>
            </View>

            {visitLoading && !visitStats ? (
              <LoadingScreen message="Cargando estadísticas…" />
            ) : visitError && !visitStats ? (
              <View style={styles.visitsBody}>
                <ErrorBanner message={visitError} />
                <Pressable
                  accessibilityRole="button"
                  onPress={() => void loadVisitStats()}
                  style={styles.visitsRetryButton}
                >
                  <Text style={styles.visitsRetryText}>Reintentar</Text>
                </Pressable>
              </View>
            ) : (
            <FlatList
              data={visitRangeTop}
              keyExtractor={(item) => `${item.code}:${item.ip}`}
              contentContainerStyle={styles.visitsBody}
              ListHeaderComponent={
                <View>
                  <View style={styles.visitsKpis}>
                    <View style={styles.visitsKpi}>
                      <Text style={styles.visitsKpiLabel}>Total</Text>
                      <Text style={styles.visitsKpiValue}>{(visitStats?.total ?? 0).toLocaleString('es-AR')}</Text>
                    </View>
                    <View style={styles.visitsKpi}>
                      <Text style={styles.visitsKpiLabel}>Promedio/día</Text>
                      <Text style={styles.visitsKpiValue}>{(visitStats?.dailyAvg ?? 0).toLocaleString('es-AR')}</Text>
                    </View>
                    <View style={styles.visitsKpi}>
                      <Text style={styles.visitsKpiLabel}>Hoy</Text>
                      <Text style={styles.visitsKpiValue}>{(visitStats?.today ?? 0).toLocaleString('es-AR')}</Text>
                    </View>
                  </View>
                  <View style={styles.visitsRangeRow}>
                    {VISIT_RANGE_OPTIONS.map((option) => {
                      const active = visitRange === option.value;

                      return (
                        <Pressable
                          key={option.value}
                          accessibilityRole="button"
                          accessibilityState={{ selected: active }}
                          onPress={() => setVisitRange(option.value)}
                          style={[styles.filterChip, active && styles.filterChipActive]}
                        >
                          <Text style={[styles.filterText, active && styles.filterTextActive]}>
                            {option.label}
                          </Text>
                        </Pressable>
                      );
                    })}
                  </View>
                  <Text style={styles.visitsTableTitle}>TOP 10 VISITAS POR PAÍS E IP</Text>
                  <View style={styles.visitsTableHead}>
                    <Text style={[styles.visitsTh, { flex: 2 }]}>País</Text>
                    <Text style={[styles.visitsTh, { flex: 2 }]}>IP</Text>
                    <Text style={styles.visitsThRight}>Visitas</Text>
                    <Text style={styles.visitsThRight}>%</Text>
                  </View>
                  <View style={styles.visitsMap}>
                    <Text style={styles.visitsMapLabel}>MAPA MUNDIAL</Text>
                    <View style={styles.visitsMapBox}>
                      {visitRangeCountries.slice(0, 4).map((item, index) => (
                        <View
                          key={item.code}
                          style={[
                            styles.visitsDot,
                            {
                              backgroundColor: item.color,
                              left: VISIT_MAP_SLOTS[index].left,
                              top: VISIT_MAP_SLOTS[index].top,
                            },
                          ]}
                        />
                      ))}
                      {visitRangeCountries.slice(0, 2).map((item, index) => (
                        <Text
                          key={item.code}
                          style={[
                            styles.visitsMapTag,
                            {
                              left: VISIT_MAP_SLOTS[index].tagLeft,
                              top: VISIT_MAP_SLOTS[index].tagTop,
                            },
                          ]}
                        >
                          {item.code} {item.pct}%
                        </Text>
                      ))}
                    </View>
                    <View style={styles.visitsLegend}>
                      <Text style={styles.visitsLegendText}>● Mayor tráfico</Text>
                      <Text style={styles.visitsLegendText}>● Tráfico alto</Text>
                    </View>
                  </View>
                  <Text style={[styles.visitsMapLabel, { marginTop: spacing.md }]}>VISITAS POR DÍA</Text>
                  <View style={styles.visitsDailyRow}>
                    {visitRangeDays.map((day, index) => (
                      <View key={`${day.label}-${index}`} style={styles.visitsDayCol}>
                        <View
                          style={[
                            styles.visitsDayBar,
                            {
                              backgroundColor: day.visits > 0 ? '#ea580c' : colors.border,
                              height: Math.max(2, Math.round((day.visits / visitDayMax) * 56)),
                            },
                          ]}
                        />
                        <Text style={styles.visitsDayLabel}>
                          {visitRangeDays.length <= 10 || index % 5 === 0 ? day.label : ' '}
                        </Text>
                      </View>
                    ))}
                  </View>
                </View>
              }
              ListEmptyComponent={
                <View style={styles.empty}>
                  <Text style={styles.emptyTitle}>Aún no hay visitas registradas.</Text>
                </View>
              }
              renderItem={({ item }) => (
                <View style={styles.visitsTableRow}>
                  <Text style={[styles.visitsTableCell, { flex: 2 }]} numberOfLines={1}>
                    {item.flag} {item.name}
                  </Text>
                  <Text style={[styles.visitsTableCell, styles.visitsTableMono, { flex: 2 }]} numberOfLines={1}>
                    {item.ip}
                  </Text>
                  <Text style={[styles.visitsTableCell, styles.visitsTableNum]}>
                    {item.visits.toLocaleString('es-AR')}
                  </Text>
                  <Text style={[styles.visitsTableCell, styles.visitsTableNum, styles.visitsTableBold]}>
                    {`${Number(item.pct).toFixed(1)}%`}
                  </Text>
                </View>
              )}
              ListFooterComponent={
                <View style={styles.visitsFooter}>
                  <Pressable
                    accessibilityRole="button"
                    onPress={() => setVisitsVisible(false)}
                    style={styles.visitsCloseButton}
                  >
                    <Text style={styles.visitsCloseButtonText}>Cerrar</Text>
                  </Pressable>
                </View>
              }
            />
            )}
          </View>
        </View>
      </Modal>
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
  refreshButton: {
    alignItems: 'flex-end',
    minWidth: 70,
  },
  refreshText: {
    color: colors.brandDark,
    fontSize: 13,
    fontWeight: '700',
  },
  filterComboWrap: {
    paddingHorizontal: spacing.lg,
    paddingBottom: spacing.sm,
  },
  scopeRow: {
    alignItems: 'center',
    flexDirection: 'row',
    flexWrap: 'wrap',
    gap: spacing.sm,
    paddingHorizontal: spacing.lg,
    paddingBottom: spacing.sm,
  },
  scopeTitle: {
    color: colors.text,
    flex: 1,
    fontSize: 15,
    fontWeight: '800',
  },
  newCaseButton: {
    backgroundColor: colors.successSoft,
    borderColor: colors.success,
    borderRadius: radius.pill,
    borderWidth: 1,
    marginLeft: 'auto',
    paddingHorizontal: spacing.md,
    paddingVertical: spacing.sm,
  },
  newCaseButtonActive: {
    backgroundColor: colors.surface,
  },
  newCaseText: {
    color: colors.success,
    fontSize: 13,
    fontWeight: '700',
  },
  newCaseTextActive: {
    color: colors.muted,
  },
  formCard: {
    backgroundColor: colors.surface,
    borderColor: colors.brand,
    borderRadius: radius.lg,
    borderWidth: 1,
    marginBottom: spacing.md,
    marginHorizontal: spacing.lg,
    padding: spacing.lg,
  },
  formTitle: {
    color: colors.text,
    fontSize: 16,
    fontWeight: '800',
    marginBottom: spacing.sm,
  },
  textInput: {
    backgroundColor: colors.surface,
    borderColor: colors.border,
    borderRadius: radius.md,
    borderWidth: 1,
    color: colors.text,
    fontSize: 14,
    marginBottom: spacing.md,
    paddingHorizontal: spacing.md,
    paddingVertical: spacing.sm,
  },
  messageInput: {
    minHeight: 90,
  },
  photoButton: {
    alignItems: 'center',
    borderColor: colors.border,
    borderRadius: radius.md,
    borderStyle: 'dashed',
    borderWidth: 1,
    marginBottom: spacing.md,
    paddingVertical: spacing.md,
  },
  photoButtonText: {
    color: colors.muted,
    fontSize: 13,
    fontWeight: '600',
  },
  photoRow: {
    alignItems: 'center',
    flexDirection: 'row',
    gap: spacing.md,
    marginBottom: spacing.md,
  },
  photoThumb: {
    borderRadius: radius.md,
    height: 72,
    width: 72,
  },
  photoRemove: {
    padding: spacing.sm,
  },
  photoRemoveText: {
    color: colors.danger,
    fontSize: 13,
    fontWeight: '700',
  },
  urgentBadge: {
    backgroundColor: '#fee2e2',
    borderColor: '#fecaca',
  },
  urgentText: {
    color: '#b91c1c',
  },
  filterChip: {
    backgroundColor: colors.surface,
    borderColor: colors.border,
    borderRadius: radius.pill,
    borderWidth: 1,
    paddingHorizontal: spacing.md,
    paddingVertical: 6,
  },
  filterChipActive: {
    backgroundColor: colors.brand,
    borderColor: colors.brand,
  },
  filterText: {
    color: colors.text,
    fontSize: 12,
    fontWeight: '600',
  },
  filterTextActive: {
    color: colors.surface,
  },
  listContainer: {
    flex: 1,
    paddingHorizontal: spacing.lg,
  },
  list: {
    paddingBottom: spacing.xxl,
  },
  card: {
    backgroundColor: colors.surface,
    borderColor: colors.border,
    borderRadius: radius.lg,
    borderWidth: 1,
    marginBottom: spacing.md,
    padding: spacing.lg,
  },
  cardPressed: {
    opacity: 0.85,
  },
  cardTop: {
    alignItems: 'center',
    flexDirection: 'row',
    justifyContent: 'space-between',
    gap: spacing.sm,
  },
  cardName: {
    color: colors.text,
    flex: 1,
    fontSize: 15,
    fontWeight: '800',
  },
  cardMeta: {
    alignItems: 'center',
    flexDirection: 'row',
    gap: spacing.sm,
    marginTop: spacing.sm,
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
  cardDate: {
    color: colors.muted,
    fontSize: 12,
  },
  cardMessage: {
    color: colors.text,
    fontSize: 14,
    lineHeight: 20,
    marginTop: spacing.sm,
  },
  cardEmail: {
    color: colors.muted,
    fontSize: 12,
    marginTop: spacing.sm,
  },
  empty: {
    alignItems: 'center',
    paddingVertical: spacing.xxl,
  },
  emptyTitle: {
    color: colors.text,
    fontSize: 17,
    fontWeight: '700',
    marginBottom: spacing.xs,
  },
  emptyText: {
    color: colors.muted,
    fontSize: 14,
    textAlign: 'center',
  },
  count: {
    color: colors.muted,
    fontSize: 12,
    paddingTop: spacing.sm,
    textAlign: 'center',
  },
  visitsRow: {
    paddingHorizontal: spacing.lg,
    paddingBottom: spacing.sm,
  },
  visitsButton: {
    alignItems: 'center',
    backgroundColor: '#ea580c',
    borderRadius: radius.md,
    flexDirection: 'row',
    justifyContent: 'center',
    paddingVertical: 10,
  },
  visitsButtonText: {
    color: '#ffffff',
    fontSize: 13,
    fontWeight: '700',
  },
  visitsOverlay: {
    alignItems: 'center',
    backgroundColor: 'rgba(0,0,0,0.55)',
    flex: 1,
    justifyContent: 'center',
    padding: spacing.lg,
  },
  visitsCard: {
    backgroundColor: colors.surface,
    borderRadius: radius.lg,
    maxHeight: '90%',
    width: '100%',
  },
  visitsHeader: {
    alignItems: 'center',
    borderBottomColor: colors.border,
    borderBottomWidth: 1,
    flexDirection: 'row',
    justifyContent: 'space-between',
    padding: spacing.lg,
  },
  visitsTitle: {
    color: colors.text,
    flex: 1,
    fontSize: 16,
    fontWeight: '800',
  },
  visitsClose: {
    padding: spacing.xs,
  },
  visitsCloseText: {
    color: colors.muted,
    fontSize: 18,
  },
  visitsBody: {
    padding: spacing.lg,
  },
  visitsSubtitle: {
    color: colors.muted,
    fontSize: 13,
  },
  visitsTotal: {
    color: colors.text,
    fontSize: 26,
    fontWeight: '800',
    marginVertical: spacing.xs,
  },
  visitsSegments: {
    borderRadius: radius.pill,
    flexDirection: 'row',
    height: 10,
    marginVertical: spacing.sm,
    overflow: 'hidden',
  },
  visitsTableTitle: {
    color: colors.text,
    fontSize: 11,
    fontWeight: '800',
    letterSpacing: 0.5,
    marginTop: spacing.md,
    marginBottom: spacing.xs,
  },
  visitsTableHead: {
    borderBottomColor: colors.border,
    borderBottomWidth: 1,
    flexDirection: 'row',
    gap: spacing.sm,
    paddingHorizontal: spacing.xs,
    paddingVertical: 6,
  },
  visitsTh: {
    color: colors.muted,
    flex: 1,
    fontSize: 10,
    fontWeight: '700',
    letterSpacing: 0.5,
    textTransform: 'uppercase',
  },
  visitsThRight: {
    color: colors.muted,
    flex: 1,
    fontSize: 10,
    fontWeight: '700',
    letterSpacing: 0.5,
    textAlign: 'right',
    textTransform: 'uppercase',
  },
  visitsTableRow: {
    alignItems: 'center',
    borderBottomColor: '#f3f4f6',
    borderBottomWidth: 1,
    flexDirection: 'row',
    gap: spacing.sm,
    paddingHorizontal: spacing.xs,
    paddingVertical: 5,
  },
  visitsTableCell: {
    color: colors.text,
    flex: 1,
    fontSize: 12,
  },
  visitsTableMono: {
    fontFamily: 'monospace',
    fontSize: 11,
  },
  visitsTableNum: {
    fontVariant: ['tabular-nums'],
    textAlign: 'right',
  },
  visitsTableBold: {
    fontWeight: '700',
  },
  visitsMap: {
    backgroundColor: colors.background,
    borderColor: colors.border,
    borderRadius: radius.md,
    borderWidth: 1,
    marginTop: spacing.md,
    padding: spacing.md,
  },
  visitsMapLabel: {
    color: colors.text,
    fontSize: 11,
    fontWeight: '800',
    letterSpacing: 0.5,
    marginBottom: spacing.sm,
  },
  visitsMapBox: {
    backgroundColor: '#eef2f7',
    borderRadius: radius.sm,
    height: 150,
    position: 'relative',
  },
  visitsDot: {
    borderRadius: 7,
    height: 14,
    position: 'absolute',
    width: 14,
  },
  visitsMapTag: {
    color: '#0c2a4d',
    fontSize: 10,
    fontWeight: '800',
    position: 'absolute',
  },
  visitsLegend: {
    flexDirection: 'row',
    gap: spacing.md,
    marginTop: spacing.sm,
  },
  visitsLegendText: {
    color: colors.muted,
    fontSize: 12,
  },
  visitsKpis: {
    flexDirection: 'row',
    gap: spacing.sm,
    marginBottom: spacing.md,
  },
  visitsKpi: {
    backgroundColor: colors.background,
    borderColor: colors.border,
    borderRadius: radius.md,
    borderWidth: 1,
    flex: 1,
    padding: 10,
  },
  visitsKpiLabel: {
    color: colors.muted,
    fontSize: 10,
    fontWeight: '700',
    textTransform: 'uppercase',
  },
  visitsKpiValue: {
    color: colors.text,
    fontSize: 20,
    fontWeight: '800',
  },
  visitsRangeRow: {
    flexDirection: 'row',
    flexWrap: 'wrap',
    gap: spacing.sm,
    marginBottom: spacing.md,
  },
  visitsDailyRow: {
    alignItems: 'flex-end',
    backgroundColor: colors.background,
    borderColor: colors.border,
    borderRadius: radius.md,
    borderWidth: 1,
    flexDirection: 'row',
    minHeight: 96,
    padding: spacing.sm,
  },
  visitsDayCol: {
    alignItems: 'center',
    flex: 1,
    justifyContent: 'flex-end',
  },
  visitsDayBar: {
    borderRadius: 4,
    width: 8,
  },
  visitsDayLabel: {
    color: colors.muted,
    fontSize: 7,
    marginTop: 2,
  },
  visitsRetryButton: {
    backgroundColor: colors.brand,
    borderRadius: radius.md,
    marginTop: spacing.md,
    paddingVertical: 10,
  },
  visitsRetryText: {
    color: '#ffffff',
    fontSize: 13,
    fontWeight: '700',
    textAlign: 'center',
  },
  visitsBarHead: {
    flexDirection: 'row',
    justifyContent: 'space-between',
    marginTop: spacing.md,
  },
  visitsCountry: {
    color: colors.text,
    fontSize: 13,
    fontWeight: '700',
  },
  visitsPct: {
    color: colors.text,
    fontSize: 12,
    fontWeight: '800',
  },
  visitsTrack: {
    backgroundColor: colors.border,
    borderRadius: radius.pill,
    height: 8,
    marginTop: 6,
    overflow: 'hidden',
  },
  visitsFill: {
    height: 8,
  },
  visitsRowLine: {
    marginTop: 4,
  },
  visitsVisits: {
    color: colors.muted,
    fontSize: 12,
  },
  visitsFooter: {
    alignItems: 'flex-end',
    marginTop: spacing.lg,
  },
  visitsCloseButton: {
    backgroundColor: colors.background,
    borderColor: colors.border,
    borderRadius: radius.md,
    borderWidth: 1,
    paddingHorizontal: spacing.xl,
    paddingVertical: 10,
  },
  visitsCloseButtonText: {
    color: colors.text,
    fontSize: 13,
    fontWeight: '700',
  },
});
