import { router, useFocusEffect } from 'expo-router';
import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import {
  Alert,
  FlatList,
  Image,
  Linking,
  Pressable,
  RefreshControl,
  StyleSheet,
  Text,
  View,
} from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';

import { ApiError, api } from '@/api/client';
import { useAuth } from '@/auth/AuthContext';
import { ComboField } from '@/components/ComboField';
import { ErrorBanner } from '@/components/ErrorBanner';
import { LoadingScreen } from '@/components/LoadingScreen';
import { RatingModal } from '@/components/RatingModal';
import { HelpButton } from '@/components/HelpButton';
import { colors, radius, spacing } from '@/theme';
import type { ServiceOrderItem } from '@/types/api';

const PAGE_SIZE = 50;
const POLL_MS = 8000;

type Group = 'all' | 'pending' | 'confirmed' | 'completed' | 'cancelled';
type Quick = 'all' | 'today' | 'week' | 'month' | 'emergency' | 'quote';

const GROUPS: { code: Group; label: string; icon: string }[] = [
  { code: 'all', label: 'Todas las órdenes', icon: '🧾' },
  { code: 'pending', label: 'Pendientes', icon: '⏳' },
  { code: 'confirmed', label: 'Confirmados', icon: '✓' },
  { code: 'completed', label: 'Completados', icon: '📦' },
  { code: 'cancelled', label: 'Cancelados', icon: '✕' },
];

const GROUP_COUNT_BG: Record<Group, string> = {
  all: '#ffe4d6',
  pending: '#fef3c7',
  confirmed: '#dcfce7',
  completed: '#d1fae5',
  cancelled: '#fee2e2',
};

const GROUP_COUNT_FG: Record<Group, string> = {
  all: '#b23a0f',
  pending: '#b45309',
  confirmed: '#047857',
  completed: '#047857',
  cancelled: '#b91c1c',
};

const QUICK_OPTIONS: { value: Quick; label: string }[] = [
  { value: 'all', label: 'Todo' },
  { value: 'today', label: 'Hoy' },
  { value: 'week', label: 'Últimos 7 días' },
  { value: 'month', label: 'Últimos 30 días' },
  { value: 'emergency', label: 'Emergencias' },
  { value: 'quote', label: 'Presupuestos' },
];

const TYPE_LABEL: Record<string, string> = {
  EMERGENCY: 'Urgencia',
  SCHEDULED: 'Cita',
  QUOTE: 'Presupuesto',
};

const TYPE_COLOR: Record<string, string> = {
  EMERGENCY: '#b91c1c',
  SCHEDULED: '#1d4ed8',
  QUOTE: '#6d28d9',
};

const STATUS_LABEL: Record<string, string> = {
  PENDIENTE: 'Pendiente',
  PRESUPUESTADO: 'Presupuestado',
  EN_PROCESO: 'En proceso',
  COMPLETADO: 'Completado',
  CANCELADO: 'Cancelado',
};

const STATUS_COLOR: Record<string, string> = {
  PENDIENTE: '#b45309',
  PRESUPUESTADO: '#6d28d9',
  EN_PROCESO: '#0369a1',
  COMPLETADO: '#047857',
  CANCELADO: '#b91c1c',
};

function serviceGroupOf(status: string): Group {
  if (status === 'REQUESTED' || status === 'QUOTED') return 'pending';
  if (
    status === 'ACCEPTED' ||
    status === 'PROVIDER_DISPATCHED' ||
    status === 'IN_PROGRESS'
  )
    return 'confirmed';
  if (status === 'COMPLETED') return 'completed';
  if (status === 'CANCELLED') return 'cancelled';
  return 'pending';
}

function money(value: number | string | null | undefined): string | null {
  const n = Number(value);
  if (value === null || value === undefined || Number.isNaN(n) || n <= 0) return null;
  return `$${n.toLocaleString('es-AR', { maximumFractionDigits: 0 })}`;
}

function fmtDateTime(iso: string | null | undefined): string {
  if (!iso) return '';
  const d = new Date(iso);
  if (Number.isNaN(d.getTime())) return '';
  return d.toLocaleString('es-AR', {
    day: '2-digit',
    month: '2-digit',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
  });
}

function fmtTime(iso: string | null | undefined): string {
  if (!iso) return '';
  const d = new Date(iso);
  if (Number.isNaN(d.getTime())) return '';
  return d.toLocaleTimeString('es-AR', { hour: '2-digit', minute: '2-digit' });
}

function addressText(o: ServiceOrderItem): string {
  const parts: string[] = [];
  if (o.address_street) parts.push(o.address_street);
  if (o.address_unit) parts.push(o.address_unit);
  if (o.address_neighborhood) parts.push(o.address_neighborhood);
  if (parts.length) return parts.join(' · ');
  if (o.address) return o.address;
  return 'Sin dirección cargada';
}

function mapUrl(o: ServiceOrderItem): string | null {
  const lat = Number(o.latitude);
  const lng = Number(o.longitude);
  const query =
    Number.isFinite(lat) && Number.isFinite(lng) && (lat !== 0 || lng !== 0)
      ? `${lat},${lng}`
      : addressText(o);
  if (!query || query === 'Sin dirección cargada') return null;
  return `https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(query)}`;
}

function customerName(o: ServiceOrderItem): string {
  const c = o.customer as { name?: string } | null | undefined;
  if (c?.name) return c.name;
  return 'Cliente';
}

function myQuote(o: ServiceOrderItem) {
  const list = o.quotes ?? [];
  return list.find((q) => q.provider_id) ?? list[0] ?? o.quote ?? null;
}

function budgetRows(o: ServiceOrderItem) {
  const rows: { label: string; value?: number; text?: string; strong?: boolean }[] = [];
  const proposal = myQuote(o);
  const price = Number(proposal?.proposed_price ?? 0);
  if (price > 0) {
    rows.push({ label: 'Tu propuesta', value: price });
    if (proposal?.estimated_time) rows.push({ label: 'Tiempo estimado', text: proposal.estimated_time });
    if (proposal?.details) rows.push({ label: 'Detalle de la propuesta', text: proposal.details });
  }
  if (Number(o.visit_fee) > 0) rows.push({ label: 'Tarifa base', value: Number(o.visit_fee) });
  if (Number(o.additional_cost) > 0)
    rows.push({
      label: o.order_type === 'QUOTE' ? 'Presupuesto asignado' : 'Costo adicional',
      value: Number(o.additional_cost),
    });
  if (Number(o.total_amount) > 0)
    rows.push({ label: 'Total del trabajo', value: Number(o.total_amount), strong: true });
  if (Number(o.deposit_amount) > 0) rows.push({ label: 'Seña retenida', value: Number(o.deposit_amount) });
  if (Number(o.commission_amount) > 0)
    rows.push({ label: 'Comisión pideaca', value: Number(o.commission_amount) });
  if (o.estimate_details) rows.push({ label: 'Detalle del presupuesto', text: o.estimate_details });
  return rows;
}

function timelineMini(o: ServiceOrderItem) {
  const steps: { label: string; at: string | null }[] = [
    { label: 'Solicitud recibida', at: o.created_at },
    { label: o.order_type === 'QUOTE' ? 'Presupuesto confirmado por el cliente' : 'Aceptada por el prestador', at: (o as { accepted_at?: string | null }).accepted_at ?? null },
    { label: 'Trabajo iniciado / en camino', at: (o as { started_at?: string | null }).started_at ?? null },
    { label: 'Trabajo completado', at: (o as { completed_at?: string | null }).completed_at ?? null },
  ];
  const order: Record<string, number> = {
    REQUESTED: 0,
    QUOTED: 0,
    ACCEPTED: 1,
    PROVIDER_DISPATCHED: 2,
    IN_PROGRESS: 2,
    COMPLETED: 3,
    CANCELLED: 0,
  };
  const current = order[o.status] ?? 0;
  const cancelled = o.status === 'CANCELLED';
  const finished = o.status === 'COMPLETED';
  return steps.map((step, i) => {
    let state: 'done' | 'active' | 'pending' | 'off' = 'pending';
    if (cancelled) state = i === 0 ? 'done' : 'off';
    else if (i < current) state = 'done';
    else if (i === current) state = finished ? 'done' : 'active';
    else if (step.at) state = 'done';
    return { ...step, state };
  });
}

export default function ProviderOrdersScreen() {
  const { user } = useAuth();
  const [allOrders, setAllOrders] = useState<ServiceOrderItem[]>([]);
  const [group, setGroup] = useState<Group>('all');
  const [quick, setQuick] = useState<Quick>('all');
  const [client, setClient] = useState<string | null>(null);
  const [loading, setLoading] = useState(true);
  const [refreshing, setRefreshing] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [actingId, setActingId] = useState<number | null>(null);
  const [ratingOrder, setRatingOrder] = useState<ServiceOrderItem | null>(null);
  const [ratingSubmitting, setRatingSubmitting] = useState(false);
  const [ratingError, setRatingError] = useState<string | null>(null);
  const listSig = useRef<string | null>(null);

  const fetchAll = useCallback(async (silent = false) => {
    try {
      const response = await api.providerOrders({ per_page: PAGE_SIZE, page: 1 });
      const list = response.data.orders;
      if (silent) {
        const sig = list.map((o) => `${o.id}:${o.status}:${o.display_status}`).join('|');
        if (sig === listSig.current) return;
        listSig.current = sig;
      } else {
        listSig.current = list.map((o) => `${o.id}:${o.status}:${o.display_status}`).join('|');
      }
      setAllOrders(list);
      setError(null);
    } catch (caught) {
      if (!silent) {
        setError(
          caught instanceof ApiError ? caught.message : 'No pudimos cargar las órdenes.',
        );
      }
    }
  }, []);

  useEffect(() => {
    let active = true;
    // eslint-disable-next-line react-hooks/set-state-in-effect
    void fetchAll(false).finally(() => {
      if (active) setLoading(false);
    });
    return () => {
      active = false;
    };
  }, [fetchAll]);

  useFocusEffect(
    useCallback(() => {
      const timer = setInterval(() => {
        if (refreshing || ratingOrder) return;
        void fetchAll(true);
      }, POLL_MS);
      return () => clearInterval(timer);
    }, [fetchAll, refreshing, ratingOrder]),
  );

  const counts = useMemo(() => {
    const c: Record<Group, number> = { all: 0, pending: 0, confirmed: 0, completed: 0, cancelled: 0 };
    for (const o of allOrders) {
      const g = serviceGroupOf(o.status);
      c.all += 1;
      c[g] += 1;
    }
    return c;
  }, [allOrders]);

  const clientOptions = useMemo(() => {
    const seen = new Map<string, string>();
    for (const o of allOrders) {
      const name = customerName(o).trim();
      if (!name || name === 'Cliente') continue;
      seen.set(name.toLowerCase(), name);
    }
    return [...seen.values()].sort((a, b) => a.localeCompare(b, 'es')).map((name) => ({
      value: name,
      label: name,
    }));
  }, [allOrders]);

  const filtered = useMemo(() => {
    const now = new Date();
    const startOfToday = new Date(now.getFullYear(), now.getMonth(), now.getDate()).getTime();
    return allOrders.filter((o) => {
      if (group !== 'all' && serviceGroupOf(o.status) !== group) return false;
      if (quick === 'emergency' && o.order_type !== 'EMERGENCY') return false;
      if (quick === 'quote' && o.order_type !== 'QUOTE') return false;
      if (quick === 'today' || quick === 'week' || quick === 'month') {
        const t = o.created_at ? new Date(o.created_at).getTime() : 0;
        if (!t) return false;
        const days = quick === 'today' ? 0 : quick === 'week' ? 6 : 29;
        if (t < startOfToday - days * 86400000) return false;
      }
      if (client && customerName(o).toLowerCase() !== client.toLowerCase()) return false;
      return true;
    });
  }, [allOrders, group, quick, client]);

  async function handleRefresh() {
    setRefreshing(true);
    await fetchAll(false);
    setRefreshing(false);
  }

  async function handleAccept(o: ServiceOrderItem) {
    Alert.alert('Aceptar solicitud', 'La solicitud queda a tu nombre. ¿Confirmás?', [
      { text: 'Volver', style: 'cancel' },
      {
        text: 'Sí, aceptar',
        onPress: () => {
          setActingId(o.id);
          api
            .acceptProviderOrder(o.id)
            .then((r) => {
              setAllOrders((cur) => cur.map((x) => (x.id === o.id ? r.data.order : x)));
            })
            .catch((caught: unknown) => {
              setError(caught instanceof ApiError ? caught.message : 'No se pudo aceptar.');
            })
            .finally(() => setActingId(null));
        },
      },
    ]);
  }

  async function handleComplete(o: ServiceOrderItem) {
    router.push({ pathname: '/provider-order/[id]', params: { id: String(o.id) } });
  }

  function openRating(order: ServiceOrderItem) {
    setRatingError(null);
    setRatingOrder(order);
  }

  async function handleRate(stars: number, comment: string) {
    if (!ratingOrder) return;
    setRatingSubmitting(true);
    setRatingError(null);
    try {
      const response = await api.rateServiceOrder(ratingOrder.id, stars, comment);
      setAllOrders((cur) => cur.map((x) => (x.id === ratingOrder.id ? response.data.order : x)));
      setRatingOrder(null);
    } catch (caught) {
      setRatingError(caught instanceof ApiError ? caught.message : 'No pudimos guardar la calificación.');
    } finally {
      setRatingSubmitting(false);
    }
  }

  if (loading) {
    return <LoadingScreen message="Cargando órdenes…" />;
  }

  if (!user?.has_provider) {
    return (
      <SafeAreaView style={styles.safe}>
        <View style={styles.header}>
          <Pressable accessibilityRole="button" onPress={() => router.back()} style={styles.backButton}>
            <Text style={styles.backText}>‹ Atrás</Text>
          </Pressable>
          <Text style={styles.title}>Órdenes y Gestión</Text>
          <View style={styles.headerSpacer} />
        </View>
        <View style={styles.empty}>
          <Text style={styles.emptyTitle}>Sin comercio asociado</Text>
          <Text style={styles.emptyText}>
            Tu usuario no tiene un comercio asociado. Completá tu perfil de prestador para gestionar tus órdenes.
          </Text>
        </View>
      </SafeAreaView>
    );
  }

  return (
    <SafeAreaView style={styles.safe} edges={['top', 'left', 'right']}>
      <View style={styles.header}>
        <Pressable accessibilityRole="button" onPress={() => router.back()} style={styles.backButton}>
          <Text style={styles.backText}>‹ Atrás</Text>
        </Pressable>
        <Text style={styles.title}>Órdenes y Gestión</Text>
        <HelpButton screen="provider-orders" />
        <View style={styles.headerSpacer} />
      </View>
      <Text style={styles.subtitle}>Gestiona y consulta el historial de tus servicios en un solo lugar.</Text>

      <View style={styles.tabs}>
        {GROUPS.map((t) => {
          const active = group === t.code;
          const count = counts[t.code];
          return (
            <Pressable
              key={t.code}
              accessibilityRole="tab"
              accessibilityLabel={`${t.label}${count > 0 ? `, ${count}` : ''}`}
              accessibilityState={{ selected: active }}
              onPress={() => setGroup(t.code)}
              style={[styles.tab, active && styles.tabActive]}
            >
              <Text style={[styles.tabIcon, active && styles.tabIconActive]}>{t.icon}</Text>
              {count > 0 ? (
                <View
                  style={[
                    styles.count,
                    { backgroundColor: active ? '#fff' : GROUP_COUNT_BG[t.code] },
                  ]}
                >
                  <Text
                    style={[
                      styles.countText,
                      { color: active ? '#D24C19' : GROUP_COUNT_FG[t.code] },
                    ]}
                  >
                    {count}
                  </Text>
                </View>
              ) : null}
            </Pressable>
          );
        })}
      </View>

      <View style={styles.filtersRow}>
        <View style={styles.filterHalf}>
          <ComboField
            label="Cliente"
            value={client}
            options={clientOptions}
            onChange={(v) => setClient(v)}
            placeholder="Buscar o elegir cliente..."
            allowEmpty
            emptyLabel="Todos los clientes"
            onClear={() => setClient(null)}
            searchPlaceholder="Escribir nombre del cliente..."
            title="Buscar o elegir cliente"
          />
        </View>
        <View style={styles.filterHalf}>
          <ComboField<Quick>
            label="Filtros rápidos"
            value={quick}
            options={QUICK_OPTIONS}
            onChange={(v) => setQuick(v)}
            title="Filtros rápidos"
          />
        </View>
      </View>

      <View style={styles.listContainer}>
        <ErrorBanner message={error} />
        <FlatList
          data={filtered}
          keyExtractor={(item) => String(item.id)}
          contentContainerStyle={styles.list}
          refreshControl={
            <RefreshControl refreshing={refreshing} onRefresh={handleRefresh} tintColor={colors.brand} colors={[colors.brand]} />
          }
          ListEmptyComponent={
            <View style={styles.empty}>
              <Text style={styles.emptyTitle}>
                {counts.all === 0 ? 'Todavía no hay órdenes. Cuando recibas solicitudes o pedidos van a aparecer acá.' : 'Ninguna orden coincide con los filtros actuales.'}
              </Text>
            </View>
          }
          ListFooterComponent={
            <Text style={styles.countFooter}>
              {filtered.length === 0 ? ' ' : `${filtered.length}${filtered.length === 1 ? ' orden' : ' órdenes'}`}
            </Text>
          }
          renderItem={({ item }) => {
            const typeLabel = TYPE_LABEL[item.order_type] ?? item.order_type;
            const typeColor = TYPE_COLOR[item.order_type] ?? '#6b7280';
            const statusLabel = STATUS_LABEL[item.display_status] ?? item.status_label;
            const statusColor = STATUS_COLOR[item.display_status] ?? '#6b7280';
            const total = Number((item as { total_amount?: unknown }).total_amount ?? 0);
            const quotePrice = Number(myQuote(item)?.proposed_price ?? 0);
            const amount = total > 0 ? total : quotePrice;
            const rows = budgetRows(item);
            const steps = timelineMini(item);
            const isPool = item.merchant_id === null;
            const canAccept =
              item.status === 'REQUESTED' &&
              (item.order_type === 'EMERGENCY' || item.order_type === 'SCHEDULED');
            const canComplete = ['ACCEPTED', 'PROVIDER_DISPATCHED', 'IN_PROGRESS'].includes(item.status) && !isPool;
            const url = mapUrl(item);
            return (
              <View style={styles.card}>
                <View style={styles.cardTop}>
                  <View style={styles.cardTopLeft}>
                    <View style={styles.badges}>
                      <View style={[styles.badge, { backgroundColor: `${typeColor}1a` }]}>
                        <Text style={[styles.badgeText, { color: typeColor }]}>{typeLabel}</Text>
                      </View>
                      <View style={[styles.badge, { backgroundColor: `${statusColor}1a` }]}>
                        <Text style={[styles.badgeText, { color: statusColor }]}>{statusLabel}</Text>
                      </View>
                      {isPool ? (
                        <View style={[styles.badge, { backgroundColor: '#D24C191a' }]}>
                          <Text style={[styles.badgeText, { color: '#D24C19' }]}>Disponible</Text>
                        </View>
                      ) : null}
                      <Text style={styles.orderId}>#{item.id}</Text>
                    </View>
                    <Text style={styles.clientLine}>
                      Cliente: <Text style={styles.clientName}>{customerName(item)}</Text>
                      <Text style={styles.subgroup}> · {item.sub_group.description}</Text>
                    </Text>
                  </View>
                  <View style={styles.cardTopRight}>
                    <Text style={styles.amount}>{amount > 0 ? money(amount) : 'A cotizar'}</Text>
                    <Text style={styles.date}>{fmtDateTime(item.created_at)}</Text>
                  </View>
                </View>

                <View style={styles.locationRow}>
                  <View style={styles.locationLeft}>
                    <Text style={styles.location}>📍 {addressText(item)}</Text>
                    {url ? (
                      <Pressable accessibilityRole="link" onPress={() => void Linking.openURL(url)}>
                        <Text style={styles.mapLink}>Abrir en el mapa →</Text>
                      </Pressable>
                    ) : null}
                  </View>
                </View>

                {item.description ? <Text style={styles.description}>{item.description}</Text> : null}
                {item.scheduled_at ? (
                  <Text style={styles.scheduled}>Cita: {fmtDateTime(item.scheduled_at)}</Text>
                ) : null}

                {item.photo_url || (item.attachments?.length ?? 0) > 0 ? (
                  <View style={styles.attachRow}>
                    {item.photo_url ? <Image source={{ uri: item.photo_url }} style={styles.attachImg} /> : null}
                    {(item.attachments ?? [])
                      .filter((a) => a.url)
                      .map((a, i) => (
                        <Image key={`${a.url}-${i}`} source={{ uri: a.url as string }} style={styles.attachImg} />
                      ))}
                  </View>
                ) : null}

                {rows.length ? (
                  <View style={styles.budget}>
                    {rows.map((r, i) => (
                      <View key={i} style={styles.budgetRow}>
                        <Text style={r.strong ? styles.budgetLabelStrong : styles.budgetLabel}>{r.label}</Text>
                        <Text style={r.strong ? styles.budgetValueStrong : styles.budgetValue}>
                          {r.text ?? money(r.value ?? null) ?? '—'}
                        </Text>
                      </View>
                    ))}
                    {item.payment_method ? (
                      <Text style={styles.payment}>
                        Medio de pago: {item.payment_method}
                        {item.payment_mode ? ` · ${item.payment_mode === 'FULL' ? 'Pago total' : 'Con seña'}` : ''}
                      </Text>
                    ) : null}
                  </View>
                ) : (
                  <Text style={styles.noBudget}>Todavía no hay un presupuesto asignado.</Text>
                )}

                <View style={styles.timeline}>
                  {steps.map((s, i) => {
                    const dot = s.state === 'done' ? '#047857' : s.state === 'active' ? '#D24C19' : '#cbd5e1';
                    const txt = s.state === 'pending' || s.state === 'off' ? '#94a3b8' : '#475569';
                    return (
                      <View key={i} style={styles.step}>
                        <View style={[styles.dot, { backgroundColor: dot }]} />
                        <Text style={[styles.stepText, { color: txt }]}>
                          {s.label}
                          {s.at ? ` ${fmtTime(s.at)}` : ''}
                        </Text>
                        {i < steps.length - 1 ? <Text style={styles.sep}>›</Text> : null}
                      </View>
                    );
                  })}
                </View>

                <View style={styles.actions}>
                  <Pressable
                    accessibilityRole="button"
                    onPress={() => router.push({ pathname: '/provider-order/[id]', params: { id: String(item.id) } })}
                    style={[styles.btn, styles.btnDetail]}
                  >
                    <Text style={styles.btnText}>Ver Detalle</Text>
                  </Pressable>
                  {canAccept ? (
                    <Pressable
                      accessibilityRole="button"
                      disabled={actingId === item.id}
                      onPress={() => void handleAccept(item)}
                      style={[styles.btn, styles.btnAccept]}
                    >
                      <Text style={styles.btnText}>{actingId === item.id ? 'Aceptando…' : 'Aceptar'}</Text>
                    </Pressable>
                  ) : null}
                  {canComplete ? (
                    <Pressable
                      accessibilityRole="button"
                      onPress={() => void handleComplete(item)}
                      style={[styles.btn, styles.btnComplete]}
                    >
                      <Text style={styles.btnText}>Finalizar servicio</Text>
                    </Pressable>
                  ) : null}
                  {item.status === 'COMPLETED' && !item.provider_rated ? (
                    <Pressable
                      accessibilityRole="button"
                      onPress={() => openRating(item)}
                      style={[styles.btn, styles.btnRate]}
                    >
                      <Text style={styles.btnText}>Calificar cliente</Text>
                    </Pressable>
                  ) : null}
                </View>
                {item.status === 'COMPLETED' && item.provider_rated ? (
                  <Text style={styles.rated}>★ Ya calificaste al cliente{item.provider_rating ? ` (${item.provider_rating.stars}/5)` : ''}</Text>
                ) : null}
              </View>
            );
          }}
        />
      </View>

      <RatingModal
        key={ratingOrder?.id ?? 'closed'}
        visible={ratingOrder !== null}
        title="Calificar al cliente"
        subtitle={ratingOrder ? `Solicitud #${ratingOrder.id}` : null}
        submitting={ratingSubmitting}
        error={ratingError}
        onClose={() => {
          if (!ratingSubmitting) setRatingOrder(null);
        }}
        onSubmit={handleRate}
      />
    </SafeAreaView>
  );
}

const styles = StyleSheet.create({
  safe: { backgroundColor: colors.background, flex: 1 },
  header: {
    alignItems: 'center',
    flexDirection: 'row',
    justifyContent: 'space-between',
    paddingHorizontal: spacing.lg,
    paddingTop: spacing.md,
  },
  backButton: { minWidth: 70 },
  backText: { color: colors.brandDark, fontSize: 16, fontWeight: '600' },
  title: { color: '#0c2a4d', fontSize: 18, fontWeight: '700' },
  headerSpacer: { minWidth: 70 },
  subtitle: { color: '#6b7280', fontSize: 13, paddingHorizontal: spacing.lg, marginTop: 4, marginBottom: spacing.md },
  tabs: {
    alignItems: 'center',
    backgroundColor: '#f3f4f6',
    borderRadius: radius.pill,
    flexDirection: 'row',
    gap: 4,
    marginHorizontal: spacing.lg,
    padding: 4,
  },
  tab: {
    alignItems: 'center',
    borderRadius: radius.pill,
    flex: 1,
    flexDirection: 'row',
    gap: 4,
    justifyContent: 'center',
    paddingHorizontal: 6,
    paddingVertical: 8,
  },
  tabActive: {
    backgroundColor: '#D24C19',
    elevation: 3,
    shadowColor: '#D24C19',
    shadowOffset: { width: 0, height: 2 },
    shadowOpacity: 0.28,
    shadowRadius: 8,
  },
  tabIcon: { color: '#4b5563', fontSize: 16, fontWeight: '700' },
  tabIconActive: { color: '#fff' },
  count: {
    alignItems: 'center',
    borderRadius: radius.pill,
    justifyContent: 'center',
    minWidth: 20,
    height: 20,
    paddingHorizontal: 5,
  },
  countText: { fontSize: 11, fontWeight: '700' },
  filtersRow: { flexDirection: 'row', gap: spacing.md, paddingHorizontal: spacing.lg, marginTop: spacing.md },
  filterHalf: { flex: 1 },
  listContainer: { flex: 1, paddingHorizontal: spacing.lg, marginTop: spacing.sm },
  list: { paddingBottom: spacing.xxl },
  card: {
    backgroundColor: '#fff',
    borderColor: '#e5e7eb',
    borderRadius: 8,
    borderWidth: 1,
    marginBottom: spacing.md,
    padding: spacing.lg,
  },
  cardTop: { flexDirection: 'row', justifyContent: 'space-between', gap: 10 },
  cardTopLeft: { flex: 1, minWidth: 0 },
  cardTopRight: { alignItems: 'flex-end' },
  badges: { alignItems: 'center', flexDirection: 'row', flexWrap: 'wrap', gap: 6 },
  badge: { borderRadius: radius.pill, paddingHorizontal: 9, paddingVertical: 2 },
  badgeText: { fontSize: 11, fontWeight: '700' },
  orderId: { color: '#9ca3af', fontSize: 11 },
  clientLine: { color: '#6b7280', fontSize: 12, marginTop: 4 },
  clientName: { color: '#334155', fontWeight: '700' },
  subgroup: { color: '#6b7280' },
  amount: { color: '#0f172a', fontSize: 15, fontWeight: '700' },
  date: { color: '#6b7280', fontSize: 11, marginTop: 2 },
  locationRow: { flexDirection: 'row', justifyContent: 'space-between', marginTop: 10 },
  locationLeft: { flex: 1 },
  location: { color: '#334155', fontSize: 12 },
  mapLink: { color: '#1d4ed8', fontSize: 11, fontWeight: '700', marginTop: 6 },
  description: { color: '#374151', fontSize: 12, marginTop: 10 },
  scheduled: { color: '#0c2a4d', fontSize: 12, fontWeight: '600', marginTop: 6 },
  attachRow: { flexDirection: 'row', flexWrap: 'wrap', gap: 8, marginTop: 10 },
  attachImg: { borderColor: '#e5e7eb', borderRadius: 6, borderWidth: 1, height: 72, width: 72 },
  budget: { borderTopColor: '#e2e8f0', borderTopWidth: 1, borderStyle: 'dashed', gap: 4, marginTop: 10, paddingTop: 10 },
  budgetRow: { flexDirection: 'row', justifyContent: 'space-between', gap: 10 },
  budgetLabel: { color: '#475569', fontSize: 12 },
  budgetValue: { color: '#475569', fontSize: 12 },
  budgetLabelStrong: { color: '#0f172a', fontSize: 13, fontWeight: '700' },
  budgetValueStrong: { color: '#0f172a', fontSize: 13, fontWeight: '700' },
  payment: { color: '#6b7280', fontSize: 11, marginTop: 8 },
  noBudget: { color: '#6b7280', fontSize: 12, marginTop: 10 },
  timeline: { borderTopColor: '#e2e8f0', borderTopWidth: 1, borderStyle: 'dashed', flexDirection: 'row', flexWrap: 'wrap', gap: 6, marginTop: 10, paddingTop: 10, alignItems: 'center' },
  step: { alignItems: 'center', flexDirection: 'row', gap: 4 },
  dot: { borderRadius: 4, height: 8, width: 8 },
  stepText: { fontSize: 11, fontWeight: '600' },
  sep: { color: '#e2e8f0' },
  actions: { flexDirection: 'row', flexWrap: 'wrap', gap: 8, marginTop: 12 },
  btn: { borderRadius: 4, paddingHorizontal: 16, paddingVertical: 9 },
  btnDetail: { backgroundColor: '#0c2a4d' },
  btnAccept: { backgroundColor: '#047857' },
  btnComplete: { backgroundColor: '#047857' },
  btnRate: { backgroundColor: '#D24C19' },
  btnText: { color: '#fff', fontSize: 12, fontWeight: '600' },
  rated: { color: '#16a34a', fontSize: 13, fontWeight: '700', marginTop: spacing.md },
  empty: { alignItems: 'center', paddingVertical: spacing.xxl },
  emptyTitle: { color: '#6b7280', fontSize: 14, textAlign: 'center' },
  emptyText: { color: '#6b7280', fontSize: 14, textAlign: 'center' },
  countFooter: { color: '#6b7280', fontSize: 12, paddingVertical: spacing.md, textAlign: 'center' },
});
