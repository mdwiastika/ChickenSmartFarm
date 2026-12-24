import { Head, router, useForm, usePoll } from '@inertiajs/react';
import {
    Activity,
    AlertTriangle,
    ArrowDown,
    ArrowUp,
    Droplets,
    Gauge,
    Moon,
    RefreshCcw,
    Rss,
    Sun,
    Thermometer,
    TrendingUp,
    Weight,
    Wifi,
    WifiOff,
    Zap,
} from 'lucide-react';
import { useCallback, useEffect, useMemo, useState } from 'react';
import {
    Area,
    AreaChart,
    Bar,
    BarChart,
    CartesianGrid,
    Legend,
    Line,
    LineChart,
    ResponsiveContainer,
    Tooltip,
    XAxis,
    YAxis,
} from 'recharts';

import { DisclosureCard } from '@/components/disclosure-card';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogBody,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useAppearance } from '@/hooks/use-appearance';
// ─── Types ───────────────────────────────────────────────────────
interface CoopInfo {
    node_id: string;
    coop_name: string;
    population: number;
    start_date: string;
    chicken_age_days: number;
}

interface RealtimeMetrics {
    temperature: number;
    humidity: number;
    thi_value: number;
    feed_weight_actual: number | null;
    fcr: number | null;
    average_weight: number | null;
    mortality: number | null;
    recorded_at: string | null;
}

interface SensorHistoryPoint {
    time: string;
    temperature: number;
    humidity: number;
    thi_value: number;
    feed_weight: number | null;
}

interface FeedingLogEntry {
    id: number;
    target_feed: number;
    dispensed_grams: number | null;
    opening_feed_grams: number | null;
    leftover_feed_grams: number | null;
    discarded_feed_grams: number | null;
    consumed_grams: number | null;
    measurement_url: string;
    status: string;
    timestamp: string;
}

interface DailyPerformanceEntry {
    date: string;
    total_feed: number;
    average_weight: number;
    fcr: number;
    mortality: number;
}

interface DeviceStatus {
    connection_status: string;
    power_status: string;
    last_seen: string;
    components: ComponentHealth | null;
}

interface ComponentHealth {
    sht31: 'ok' | 'unavailable';
    load_cell: 'ok' | 'unstable' | 'uncalibrated' | 'calibrating' | 'unavailable';
    servo_pwm: 'active' | 'unavailable';
}

interface MqttMessageEntry {
    id: number;
    topic: string;
    payload: string;
    qos: number;
    status: string;
    received_at: string;
}

interface DashboardProps {
    coops: CoopInfo[];
    selectedCoop: string | null;
    realtimeMetrics: RealtimeMetrics | null;
    sensorHistory: SensorHistoryPoint[] | null;
    feedingLogs: FeedingLogEntry[] | null;
    dailyPerformance: DailyPerformanceEntry[] | null;
    deviceStatus: DeviceStatus | null;
    recentMqttMessages: MqttMessageEntry[] | null;
}

// ─── Helpers ─────────────────────────────────────────────────────
function getTHIStatus(thi: number): { label: string; color: string; bgClass: string } {
    if (thi < 70) {
        return { label: 'Nyaman', color: '#10b981', bgClass: 'bg-emerald-500/10 text-emerald-700 ring-emerald-500/20 dark:text-emerald-400' };
    }

    if (thi < 76) {
        return { label: 'Stress Ringan', color: '#f59e0b', bgClass: 'bg-amber-500/10 text-amber-700 ring-amber-500/20 dark:text-amber-400' };
    }

    if (thi <= 81) {
        return { label: 'Stress Sedang', color: '#f97316', bgClass: 'bg-orange-500/10 text-orange-700 ring-orange-500/20 dark:text-orange-400' };
    }

    return { label: 'Stress Berat', color: '#ef4444', bgClass: 'bg-red-500/10 text-red-700 ring-red-500/20 dark:text-red-400' };
}

function formatDateTime(iso: string): string {
    return new Date(iso).toLocaleString('id-ID', {
        day: '2-digit',
        month: 'short',
        hour: '2-digit',
        minute: '2-digit',
    });
}

function formatTime(iso: string): string {
    return new Date(iso).toLocaleString('id-ID', {
        hour: '2-digit',
        minute: '2-digit',
    });
}

function timeAgo(iso: string): string {
    const diff = Date.now() - new Date(iso).getTime();
    const minutes = Math.floor(diff / 60000);

    if (minutes < 1) {
        return 'Baru saja';
    }

    if (minutes < 60) {
        return `${minutes} menit lalu`;
    }

    const hours = Math.floor(minutes / 60);

    if (hours < 24) {
        return `${hours} jam lalu`;
    }

    return `${Math.floor(hours / 24)} hari lalu`;
}

// ─── Theme-aware chart colors ────────────────────────────────────
function useChartTheme() {
    const { resolvedAppearance } = useAppearance();
    const isDark = resolvedAppearance === 'dark';

    return useMemo(
        () => ({
            gridStroke: isDark ? 'rgba(255,255,255,0.04)' : 'rgba(0,0,0,0.06)',
            axisLine: isDark ? 'rgba(255,255,255,0.06)' : 'rgba(0,0,0,0.1)',
            tickFill: isDark ? '#64748b' : '#94a3b8',
            legendColor: isDark ? '#94a3b8' : '#64748b',
            tooltipStyle: {
                contentStyle: {
                    background: isDark ? 'rgba(15, 23, 42, 0.95)' : 'rgba(255, 255, 255, 0.97)',
                    border: isDark ? '1px solid rgba(255,255,255,0.08)' : '1px solid rgba(0,0,0,0.08)',
                    borderRadius: '12px',
                    padding: '12px 16px',
                    fontSize: '12px',
                    color: isDark ? '#e2e8f0' : '#1e293b',
                    boxShadow: isDark ? '0 25px 50px -12px rgba(0, 0, 0, 0.5)' : '0 25px 50px -12px rgba(0, 0, 0, 0.15)',
                },
                labelStyle: { color: isDark ? '#94a3b8' : '#64748b', fontWeight: 500, marginBottom: '4px' },
                itemStyle: { padding: '2px 0' },
            },
        }),
        [isDark],
    );
}

// ─── Sub-Components ──────────────────────────────────────────────

function SkeletonPulse({ className = '' }: { className?: string }) {
    return <div className={`animate-pulse rounded-lg bg-slate-200 dark:bg-white/5 ${className}`} />;
}

function ThemeToggle() {
    const { appearance, updateAppearance } = useAppearance();

    const cycleTheme = () => {
        const next = appearance === 'light' ? 'dark' : appearance === 'dark' ? 'system' : 'light';
        updateAppearance(next);
    };

    return (
        <button
            onClick={cycleTheme}
            className="rounded-xl border border-slate-200 bg-white/80 p-2 text-slate-600 shadow-sm backdrop-blur-sm transition-all hover:bg-slate-50 hover:shadow-md dark:border-white/[0.08] dark:bg-slate-800/60 dark:text-white/60 dark:hover:bg-slate-700/60"
            title={`Tema: ${appearance === 'system' ? 'Sistem' : appearance === 'dark' ? 'Gelap' : 'Terang'}`}
        >
            {appearance === 'dark' ? (
                <Moon className="h-4 w-4" />
            ) : appearance === 'light' ? (
                <Sun className="h-4 w-4" />
            ) : (
                <div className="relative h-4 w-4">
                    <Sun className="absolute h-4 w-4 opacity-50 dark:opacity-0" />
                    <Moon className="absolute h-4 w-4 opacity-0 dark:opacity-50" />
                </div>
            )}
        </button>
    );
}

function MetricCard({
    icon: Icon,
    label,
    value,
    unit,
    subtitle,
    trend,
    accentColor,
}: {
    icon: React.ElementType;
    label: string;
    value: string | number;
    unit: string;
    subtitle?: string;
    trend?: 'up' | 'down' | 'neutral';
    accentColor: string;
}) {
    return (
        <div className="group relative min-w-0 overflow-hidden rounded-2xl border border-slate-200/80 bg-white p-3 shadow-sm transition-all duration-300 hover:border-slate-300 hover:shadow-md sm:p-5 dark:border-white/[0.06] dark:bg-slate-900/80 dark:shadow-none dark:backdrop-blur-xl dark:hover:border-white/[0.12] dark:hover:shadow-lg dark:hover:shadow-black/20">
            {/* Accent glow */}
            <div className="pointer-events-none absolute -top-12 -right-12 h-32 w-32 rounded-full opacity-10 blur-3xl transition-opacity group-hover:opacity-20 dark:opacity-20 dark:group-hover:opacity-30" style={{ background: accentColor }} />

            <div className="relative flex items-start justify-between">
                <div className="space-y-2">
                    <p className="text-xs font-medium tracking-wider text-slate-400 uppercase dark:text-white/40">{label}</p>
                    <div className="flex flex-wrap items-baseline gap-x-1.5">
                        <span className="text-2xl font-bold tracking-tight text-slate-900 sm:text-3xl dark:text-white">{value}</span>
                        <span className="text-sm font-medium text-slate-400 dark:text-white/40">{unit}</span>
                    </div>
                    {subtitle && (
                        <div className="flex items-center gap-1.5">
                            {trend === 'up' && <ArrowUp className="h-3.5 w-3.5 text-emerald-500" />}
                            {trend === 'down' && <ArrowDown className="h-3.5 w-3.5 text-red-500" />}
                            <p className="text-xs text-slate-500 dark:text-white/50">{subtitle}</p>
                        </div>
                    )}
                </div>
                <div className="hidden shrink-0 rounded-xl p-2.5 sm:block" style={{ background: `${accentColor}15` }}>
                    <Icon className="h-5 w-5" style={{ color: accentColor }} />
                </div>
            </div>
        </div>
    );
}

function ConnectionBadge({ status }: { status: DeviceStatus | null }) {
    const isOnline = status?.connection_status === 'online';

    return (
        <div className={`inline-flex items-center gap-2 rounded-full px-3 py-1.5 text-xs font-medium ring-1 ring-inset ${isOnline ? 'bg-emerald-500/10 text-emerald-600 ring-emerald-500/20 dark:text-emerald-400' : 'bg-red-500/10 text-red-600 ring-red-500/20 dark:text-red-400'}`}>
            <span className="relative flex h-2 w-2">
                {isOnline && <span className="absolute inline-flex h-full w-full animate-ping rounded-full bg-emerald-400 opacity-75" />}
                <span className={`relative inline-flex h-2 w-2 rounded-full ${isOnline ? 'bg-emerald-500' : 'bg-red-500'}`} />
            </span>
            {isOnline ? 'Online' : 'Offline'}
            {status && <span className="text-slate-400 dark:text-white/30">· {timeAgo(status.last_seen)}</span>}
        </div>
    );
}

function CoopSelector({
    coops,
    selected,
    onChange,
}: {
    coops: CoopInfo[];
    selected: string | null;
    onChange: (nodeId: string) => void;
}) {
    if (coops.length <= 1) {
        return null;
    }

    return (
        <select
            id="coop-selector"
            aria-label="Pilih kandang"
            value={selected ?? ''}
            onChange={(e) => onChange(e.target.value)}
            className="w-full min-w-0 max-w-full rounded-xl border border-slate-200 bg-white px-4 py-2 text-sm text-slate-700 shadow-sm transition-colors focus:border-sky-500/50 focus:ring-1 focus:ring-sky-500/30 focus:outline-none sm:w-auto sm:max-w-56 dark:border-white/[0.08] dark:bg-slate-800/60 dark:text-white/80 dark:shadow-none dark:backdrop-blur-sm"
        >
            {coops.map((coop) => (
                <option key={coop.node_id} value={coop.node_id} className="bg-white text-slate-900 dark:bg-[#0f1729] dark:text-white">
                    {coop.coop_name}
                </option>
            ))}
        </select>
    );
}

// ─── Shared panel class ──────────────────────────────────────────
const panelClass = 'min-w-0 rounded-2xl border border-slate-200/80 bg-white p-4 shadow-sm sm:p-6 dark:border-white/[0.06] dark:bg-slate-900/80 dark:shadow-none dark:backdrop-blur-xl';
const subPanelClass = 'rounded-xl bg-slate-50 p-3 ring-1 ring-slate-200/60 dark:bg-slate-800/50 dark:ring-white/[0.06]';

const componentStatusLabels = {
    ok: { label: 'ON', color: 'text-emerald-700 dark:text-emerald-400' },
    active: { label: 'PWM aktif', color: 'text-emerald-700 dark:text-emerald-400' },
    unstable: { label: 'Berat belum stabil', color: 'text-amber-700 dark:text-amber-400' },
    uncalibrated: { label: 'Perlu kalibrasi nol', color: 'text-amber-700 dark:text-amber-400' },
    calibrating: { label: 'Sedang dikalibrasi', color: 'text-amber-700 dark:text-amber-400' },
    unavailable: { label: 'Tidak terbaca', color: 'text-red-700 dark:text-red-400' },
    unknown: { label: 'Belum ada laporan', color: 'text-muted-foreground' },
} as const;

function ComponentStatusPanel({ components }: { components: ComponentHealth | null }) {
    const items = [
        { label: 'Servo', status: components?.servo_pwm },
        { label: 'Suhu & kelembapan', status: components?.sht31 },
        { label: 'Load cell', status: components?.load_cell },
    ] as const;

    return (
        <section className={panelClass} aria-labelledby="component-status-title">
            <h2 id="component-status-title" className="mb-3 text-base font-semibold text-slate-900 dark:text-white">Status Komponen</h2>
            <dl className="grid grid-cols-1 gap-3 sm:grid-cols-3">
                {items.map(({ label, status }) => {
                    const badge = componentStatusLabels[status ?? 'unknown'];
                    const badgeLabel = label === 'Servo' && status === 'unavailable' ? 'PWM tidak aktif' : badge.label;

                    return (
                        <div key={label} className={subPanelClass}>
                            <dt className="text-sm font-medium">{label}</dt>
                            <dd className={`mt-1 text-sm font-semibold ${badge.color}`}>{badgeLabel}</dd>
                            {label === 'Servo' && <dd className="mt-1 text-xs text-muted-foreground">Gerak dan daya servo belum terukur.</dd>}
                        </div>
                    );
                })}
            </dl>
        </section>
    );
}

// ─── Main Dashboard ──────────────────────────────────────────────
const grams = new Intl.NumberFormat('id-ID', { maximumFractionDigits: 1 });

function FeedingStatus({ status }: { status: string }) {
    const colors = status === 'Completed'
        ? 'bg-emerald-500/10 text-emerald-700 ring-emerald-500/20 dark:text-emerald-400'
        : status === 'Partial'
            ? 'bg-amber-500/10 text-amber-700 ring-amber-500/20 dark:text-amber-400'
            : 'bg-red-500/10 text-red-700 ring-red-500/20 dark:text-red-400';

    return <span className={`inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium ring-1 ring-inset ${colors}`}>{status}</span>;
}

function FeedingMeasurementResult({ log }: { log: FeedingLogEntry }) {
    if (log.leftover_feed_grams === null) {
return 'Belum dicatat';
}

    return (
        <>
            <div>Sisa {grams.format(log.leftover_feed_grams)} g</div>
            <div>Terbuang {grams.format(log.discarded_feed_grams ?? 0)} g</div>
            {log.consumed_grams !== null && <div>Dimakan {grams.format(log.consumed_grams)} g</div>}
        </>
    );
}

function FeedingMeasurementAction({ log, onEdit }: { log: FeedingLogEntry; onEdit: (log: FeedingLogEntry) => void }) {
    if (log.dispensed_grams === null) {
return null;
}

    return (
        <Button type="button" size="sm" variant="outline" onClick={() => onEdit(log)}>
            {log.leftover_feed_grams === null ? 'Catat sisa' : 'Ubah catatan'}
        </Button>
    );
}

function FeedingMeasurementDialog({ log, onClose }: { log: FeedingLogEntry; onClose: () => void }) {
    const form = useForm({
        opening_feed_grams: String(log.opening_feed_grams ?? ''),
        leftover_feed_grams: String(log.leftover_feed_grams ?? ''),
        discarded_feed_grams: String(log.discarded_feed_grams ?? ''),
    });

    const fields = [
        { key: 'opening_feed_grams', label: 'Sisa awal di tempat pakan (g)', hint: 'Isi jika ada sisa sebelum sesi dimulai.' },
        { key: 'leftover_feed_grams', label: 'Sisa akhir yang masih bisa dipakai (g)', hint: 'Masukkan 0 jika tidak ada.' },
        { key: 'discarded_feed_grams', label: 'Pakan dibuang atau tercecer (g)', hint: 'Timbang terpisah dari sisa yang masih bisa dipakai.' },
    ] as const;

    function save(event: React.FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.transform((data) => ({
            opening_feed_grams: data.opening_feed_grams.replace(',', '.'),
            leftover_feed_grams: data.leftover_feed_grams.replace(',', '.'),
            discarded_feed_grams: data.discarded_feed_grams.replace(',', '.'),
        }));
        form.patch(log.measurement_url, { preserveScroll: true, onSuccess: onClose });
    }

    return (
        <Dialog
            open
            onOpenChange={(open) => {
                if (!open && !form.processing) {
                    onClose();
                }
            }}
        >
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Catat sisa pakan</DialogTitle>
                    <DialogDescription>
                        {formatDateTime(log.timestamp)} · Pakan keluar {grams.format(log.dispensed_grams ?? 0)} g
                    </DialogDescription>
                </DialogHeader>
                <form className="flex min-h-0 flex-auto flex-col" onSubmit={save}>
                    <DialogBody className="space-y-4">
                        {fields.map(({ key, label, hint }) => (
                            <div key={key} className="grid gap-1.5">
                                <Label htmlFor={key}>{label}</Label>
                                <Input
                                    id={key}
                                    inputMode="decimal"
                                    required={key === 'leftover_feed_grams'}
                                    value={form.data[key]}
                                    aria-invalid={Boolean(form.errors[key])}
                                    aria-describedby={`${key}-hint`}
                                    onChange={(event) => form.setData(key, event.target.value)}
                                />
                                <p id={`${key}-hint`} className="text-xs text-muted-foreground">{hint}</p>
                                {form.errors[key] && <p role="alert" className="text-xs text-destructive">{form.errors[key]}</p>}
                            </div>
                        ))}
                    </DialogBody>
                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={onClose} disabled={form.processing}>Batal</Button>
                        <Button type="submit" disabled={form.processing}>{form.processing ? 'Menyimpan…' : 'Simpan hasil timbang'}</Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

export default function Dashboard({
    coops,
    selectedCoop,
    realtimeMetrics,
    sensorHistory,
    feedingLogs,
    dailyPerformance,
    deviceStatus,
    recentMqttMessages,
}: DashboardProps) {
    const [activeChartTab, setActiveChartTab] = useState<'sensor' | 'performance'>('sensor');
    const chart = useChartTheme();

    const [currentTime, setCurrentTime] = useState(() => Date.now());
    const [measurementLog, setMeasurementLog] = useState<FeedingLogEntry | null>(null);
    useEffect(() => {
        const timer = setInterval(() => {
            setCurrentTime(Date.now());
        }, 10000);

        return () => clearInterval(timer);
    }, []);

    const isInactive = deviceStatus?.last_seen
        ? currentTime - new Date(deviceStatus.last_seen).getTime() > 120_000
        : false;

    usePoll(30_000, () => ({
        only: ['realtimeMetrics', 'deviceStatus', 'feedingLogs', 'recentMqttMessages'],
        data: selectedCoop ? { coop: selectedCoop } : {},
        preserveUrl: true,
    }));
    usePoll(120_000, () => ({
        only: ['sensorHistory'],
        data: selectedCoop ? { coop: selectedCoop } : {},
        preserveUrl: true,
    }));

    const handleCoopChange = useCallback(
        (nodeId: string) => {
            setMeasurementLog(null);
            router.get('/dashboard', { coop: nodeId }, { preserveState: true, preserveScroll: true });
        },
        [],
    );

    const selectedCoopInfo = coops.find((c) => c.node_id === selectedCoop);
    const thiStatus = realtimeMetrics ? getTHIStatus(realtimeMetrics.thi_value) : null;

    const isEmpty = coops.length === 0;

    // Shared tick formatter
    const timeTick = (v: string) => {
        const d = new Date(v);

        return `${d.getDate()}/${d.getMonth() + 1} ${String(d.getHours()).padStart(2, '0')}:00`;
    };

    return (
        <>
            <Head title="Dashboard - Smart Farming" />

            <div className="min-h-screen bg-slate-50 transition-colors dark:bg-[#0a0e1a]">
                {/* Header area */}
                <div className="px-4 pt-6 pb-4 sm:px-6 lg:px-8">
                    <div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <h1 className="text-2xl font-bold tracking-tight text-slate-900 dark:text-white">
                                Dashboard
                            </h1>
                            {selectedCoopInfo && (
                                <p className="mt-1 text-sm wrap-anywhere text-slate-500 dark:text-white/40">
                                    {selectedCoopInfo.coop_name} · Populasi {selectedCoopInfo.population.toLocaleString('id-ID')} ekor · Umur{' '}
                                    <span className="font-semibold text-sky-600 dark:text-sky-400">{selectedCoopInfo.chicken_age_days} hari</span>
                                </p>
                            )}
                        </div>
                        <div className="flex min-w-0 flex-wrap items-center gap-3 sm:justify-end">
                            <ThemeToggle />
                            <ConnectionBadge status={deviceStatus} />
                            <CoopSelector coops={coops} selected={selectedCoop} onChange={handleCoopChange} />
                        </div>
                    </div>
                </div>

                {isEmpty ? (
                    <div className="flex flex-col items-center justify-center px-6 py-32 text-center">
                        <div className="rounded-2xl bg-slate-100 p-6 ring-1 ring-slate-200 dark:bg-slate-800/50 dark:ring-white/[0.06]">
                            <Rss className="mx-auto h-12 w-12 text-slate-300 dark:text-white/20" />
                        </div>
                        <h2 className="mt-6 text-lg font-semibold text-slate-600 dark:text-white/60">Belum Ada Kandang</h2>
                        <p className="mt-2 max-w-sm text-sm text-slate-400 dark:text-white/30">
                            Hubungkan perangkat ESP32 Anda untuk mulai monitoring kandang ayam secara real-time.
                        </p>
                    </div>
                ) : (
                    <div className="space-y-6 px-4 pb-8 sm:px-6 lg:px-8">
                        {/* Warning Alert Card */}
                        {isInactive && (
                            <div className="rounded-2xl border border-amber-200/80 bg-amber-50/50 p-5 dark:border-amber-900/30 dark:bg-amber-950/20 shadow-sm flex items-start gap-4 transition-all">
                                <div className="rounded-xl bg-amber-100 p-2.5 dark:bg-amber-950/40 text-amber-600 dark:text-amber-400 shrink-0">
                                    <AlertTriangle className="h-5 w-5" />
                                </div>
                                <div className="space-y-1">
                                    <h4 className="text-sm font-bold text-amber-800 dark:text-amber-400">
                                        Peringatan: Perangkat Offline / Tidak Mengirim Data
                                    </h4>
                                    <p className="text-xs text-amber-700/80 dark:text-amber-500/70 leading-relaxed">
                                        Koneksi ke perangkat ESP32 terputus atau tidak mengirimkan data log sensor baru dalam 2 menit terakhir (Terakhir mengirim data: <span className="font-semibold">{deviceStatus?.last_seen ? timeAgo(deviceStatus.last_seen) : 'Tidak diketahui'}</span>). Silakan periksa koneksi internet kandang, catu daya ESP32, atau log MQTT.
                                    </p>
                                </div>
                            </div>
                        )}

                        {/* ───── Real-time Metric Cards ───── */}
                        <div className="grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-4 xl:grid-cols-5">
                            <MetricCard
                                icon={Thermometer}
                                label="Suhu"
                                value={realtimeMetrics?.temperature.toFixed(1) ?? '—'}
                                unit="°C"
                                subtitle={realtimeMetrics ? `THI ${realtimeMetrics.thi_value.toFixed(1)}` : undefined}
                                accentColor="#f97316"
                            />
                            <MetricCard
                                icon={Droplets}
                                label="Kelembapan"
                                value={realtimeMetrics?.humidity.toFixed(1) ?? '—'}
                                unit="%"
                                accentColor="#06b6d4"
                            />
                            <MetricCard
                                icon={Gauge}
                                label="THI Index"
                                value={realtimeMetrics?.thi_value.toFixed(1) ?? '—'}
                                unit=""
                                subtitle={thiStatus?.label}
                                accentColor={thiStatus?.color ?? '#8b5cf6'}
                            />
                            <MetricCard
                                icon={Weight}
                                label="Sisa Pakan"
                                value={realtimeMetrics?.feed_weight_actual?.toFixed(1) ?? '—'}
                                unit="g"
                                subtitle={realtimeMetrics?.recorded_at ? timeAgo(realtimeMetrics.recorded_at) : undefined}
                                accentColor="#10b981"
                            />
                            <MetricCard
                                icon={TrendingUp}
                                label="FCR"
                                value={realtimeMetrics?.fcr?.toFixed(2) ?? '—'}
                                unit=""
                                subtitle={
                                    realtimeMetrics?.average_weight
                                        ? `BB: ${realtimeMetrics.average_weight.toFixed(2)} kg`
                                        : undefined
                                }
                                accentColor="#8b5cf6"
                            />
                        </div>

                        <ComponentStatusPanel components={
                            deviceStatus?.connection_status === 'online' && !isInactive ? (deviceStatus.components ?? null) : null
                        } />

                        {/* ───── THI Status Bar ───── */}
                        {thiStatus && realtimeMetrics && (
                            <div className={`flex items-center gap-3 rounded-xl px-4 py-3 ring-1 ring-inset ${thiStatus.bgClass}`}>
                                {realtimeMetrics.thi_value > 78 ? (
                                    <AlertTriangle className="h-4 w-4 shrink-0" />
                                ) : (
                                    <Activity className="h-4 w-4 shrink-0" />
                                )}
                                <span className="text-sm font-medium">
                                    Status Lingkungan: <strong>{thiStatus.label}</strong>
                                    {realtimeMetrics.thi_value > 78 &&
                                        ' — Perhatian: Suhu tinggi dapat menurunkan konsumsi pakan dan meningkatkan mortalitas.'}
                                </span>
                            </div>
                        )}

                        {/* ───── Chart Area ───── */}
                        <div className={panelClass}>
                            <div className="mb-6 flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                                <h2 className="text-lg font-semibold text-slate-900 dark:text-white">Tren Historis — 7 Hari Terakhir</h2>
                                <div className="grid grid-cols-2 rounded-xl bg-slate-100 p-1 ring-1 ring-slate-200/60 sm:inline-grid dark:bg-slate-800/50 dark:ring-white/[0.06]">
                                    {(['sensor', 'performance'] as const).map((tab) => (
                                        <button
                                            key={tab}
                                            onClick={() => setActiveChartTab(tab)}
                                            aria-pressed={activeChartTab === tab}
                                            className={`rounded-lg px-2 py-1.5 text-sm font-medium transition-all sm:px-4 ${activeChartTab === tab ? 'bg-white text-sky-600 shadow-sm dark:bg-sky-500/20 dark:text-sky-400' : 'text-slate-400 hover:text-slate-600 dark:text-white/40 dark:hover:text-white/60'}`}
                                        >
                                            {tab === 'sensor' ? 'Sensor & Pakan' : 'Performa Harian'}
                                        </button>
                                    ))}
                                </div>
                            </div>

                            {activeChartTab === 'sensor' ? (
                                sensorHistory ? (
                                    <div className="grid grid-cols-1 gap-6 lg:grid-cols-2">
                                        {/* Temperature & Humidity Chart */}
                                        <div className="min-w-0">
                                            <p className="mb-3 text-xs font-medium tracking-wider text-slate-400 uppercase dark:text-white/30">
                                                Suhu & Kelembapan
                                            </p>
                                            <ResponsiveContainer width="100%" height={280}>
                                                <AreaChart data={sensorHistory}>
                                                    <defs>
                                                        <linearGradient id="tempGrad" x1="0" y1="0" x2="0" y2="1">
                                                            <stop offset="0%" stopColor="#f97316" stopOpacity={0.3} />
                                                            <stop offset="100%" stopColor="#f97316" stopOpacity={0} />
                                                        </linearGradient>
                                                        <linearGradient id="humGrad" x1="0" y1="0" x2="0" y2="1">
                                                            <stop offset="0%" stopColor="#06b6d4" stopOpacity={0.3} />
                                                            <stop offset="100%" stopColor="#06b6d4" stopOpacity={0} />
                                                        </linearGradient>
                                                    </defs>
                                                    <CartesianGrid strokeDasharray="3 3" stroke={chart.gridStroke} />
                                                    <XAxis dataKey="time" tick={{ fill: chart.tickFill, fontSize: 10 }} axisLine={{ stroke: chart.axisLine }} tickLine={false} tickFormatter={timeTick} interval="preserveStartEnd" minTickGap={60} />
                                                    <YAxis yAxisId="temp" width={40} tick={{ fill: chart.tickFill, fontSize: 10 }} axisLine={false} tickLine={false} domain={['auto', 'auto']} />
                                                    <YAxis yAxisId="hum" width={40} orientation="right" tick={{ fill: chart.tickFill, fontSize: 10 }} axisLine={false} tickLine={false} domain={[40, 100]} />
                                                    <Tooltip {...chart.tooltipStyle} />
                                                    <Legend wrapperStyle={{ fontSize: '11px', color: chart.legendColor }} />
                                                    <Area yAxisId="temp" type="monotone" dataKey="temperature" name="Suhu (°C)" stroke="#f97316" fill="url(#tempGrad)" strokeWidth={2} dot={false} />
                                                    <Area yAxisId="hum" type="monotone" dataKey="humidity" name="Kelembapan (%)" stroke="#06b6d4" fill="url(#humGrad)" strokeWidth={2} dot={false} />
                                                </AreaChart>
                                            </ResponsiveContainer>
                                        </div>

                                        {/* THI & Feed Weight Chart */}
                                        <div className="min-w-0">
                                            <p className="mb-3 text-xs font-medium tracking-wider text-slate-400 uppercase dark:text-white/30">
                                                THI Index & Sisa Pakan
                                            </p>
                                            <ResponsiveContainer width="100%" height={280}>
                                                <LineChart data={sensorHistory}>
                                                    <CartesianGrid strokeDasharray="3 3" stroke={chart.gridStroke} />
                                                    <XAxis dataKey="time" tick={{ fill: chart.tickFill, fontSize: 10 }} axisLine={{ stroke: chart.axisLine }} tickLine={false} tickFormatter={timeTick} interval="preserveStartEnd" minTickGap={60} />
                                                    <YAxis yAxisId="thi" width={40} tick={{ fill: chart.tickFill, fontSize: 10 }} axisLine={false} tickLine={false} />
                                                    <YAxis yAxisId="feed" width={48} orientation="right" tick={{ fill: chart.tickFill, fontSize: 10 }} axisLine={false} tickLine={false} />
                                                    <Tooltip {...chart.tooltipStyle} />
                                                    <Legend wrapperStyle={{ fontSize: '11px', color: chart.legendColor }} />
                                                    <Line yAxisId="thi" type="monotone" dataKey="thi_value" name="THI" stroke="#8b5cf6" strokeWidth={2} dot={false} />
                                                    <Line yAxisId="feed" type="monotone" dataKey="feed_weight" name="Pakan (g)" stroke="#10b981" strokeWidth={2} dot={false} />
                                                </LineChart>
                                            </ResponsiveContainer>
                                        </div>
                                    </div>
                                ) : (
                                    <div className="grid gap-6 lg:grid-cols-2">
                                        <SkeletonPulse className="h-[320px]" />
                                        <SkeletonPulse className="h-[320px]" />
                                    </div>
                                )
                            ) : dailyPerformance ? (
                                <div className="grid grid-cols-1 gap-6 lg:grid-cols-2">
                                    {/* FCR & Weight Chart */}
                                    <div className="min-w-0">
                                        <p className="mb-3 text-xs font-medium tracking-wider text-slate-400 uppercase dark:text-white/30">
                                            FCR & Berat Badan
                                        </p>
                                        <ResponsiveContainer width="100%" height={280}>
                                            <LineChart data={dailyPerformance}>
                                                <CartesianGrid strokeDasharray="3 3" stroke={chart.gridStroke} />
                                                <XAxis dataKey="date" tick={{ fill: chart.tickFill, fontSize: 11 }} axisLine={false} tickLine={false} />
                                                <YAxis yAxisId="fcr" tick={{ fill: chart.tickFill, fontSize: 10 }} axisLine={false} tickLine={false} label={{ value: 'FCR', angle: -90, position: 'insideLeft', fill: chart.tickFill, fontSize: 10 }} />
                                                <YAxis yAxisId="weight" orientation="right" tick={{ fill: chart.tickFill, fontSize: 10 }} axisLine={false} tickLine={false} label={{ value: 'kg', angle: 90, position: 'insideRight', fill: chart.tickFill, fontSize: 10 }} />
                                                <Tooltip {...chart.tooltipStyle} />
                                                <Legend wrapperStyle={{ fontSize: '11px', color: chart.legendColor }} />
                                                <Line yAxisId="fcr" type="monotone" dataKey="fcr" name="FCR" stroke="#f59e0b" strokeWidth={2.5} dot={{ r: 3, fill: '#f59e0b' }} />
                                                <Line yAxisId="weight" type="monotone" dataKey="average_weight" name="BB Rata-rata (kg)" stroke="#06b6d4" strokeWidth={2.5} dot={{ r: 3, fill: '#06b6d4' }} />
                                            </LineChart>
                                        </ResponsiveContainer>
                                    </div>

                                    {/* Feed & Mortality Chart */}
                                    <div className="min-w-0">
                                        <p className="mb-3 text-xs font-medium tracking-wider text-slate-400 uppercase dark:text-white/30">
                                            Total Pakan & Mortalitas
                                        </p>
                                        <ResponsiveContainer width="100%" height={280}>
                                            <BarChart data={dailyPerformance}>
                                                <CartesianGrid strokeDasharray="3 3" stroke={chart.gridStroke} />
                                                <XAxis dataKey="date" tick={{ fill: chart.tickFill, fontSize: 11 }} axisLine={false} tickLine={false} />
                                                <YAxis yAxisId="feed" tick={{ fill: chart.tickFill, fontSize: 10 }} axisLine={false} tickLine={false} />
                                                <YAxis yAxisId="mortality" orientation="right" tick={{ fill: chart.tickFill, fontSize: 10 }} axisLine={false} tickLine={false} />
                                                <Tooltip {...chart.tooltipStyle} />
                                                <Legend wrapperStyle={{ fontSize: '11px', color: chart.legendColor }} />
                                                <Bar yAxisId="feed" dataKey="total_feed" name="Total Pakan (kg)" fill="#10b981" radius={[4, 4, 0, 0]} opacity={0.8} />
                                                <Line yAxisId="mortality" type="monotone" dataKey="mortality" name="Mortalitas (%)" stroke="#ef4444" strokeWidth={2} dot={{ r: 3, fill: '#ef4444' }} />
                                            </BarChart>
                                        </ResponsiveContainer>
                                    </div>
                                </div>
                            ) : (
                                <div className="grid gap-6 lg:grid-cols-2">
                                    <SkeletonPulse className="h-[320px]" />
                                    <SkeletonPulse className="h-[320px]" />
                                </div>
                            )}
                        </div>

                        {/* ───── Data Tables ───── */}
                        <div className="grid min-w-0 grid-cols-1 gap-6 2xl:grid-cols-[minmax(0,3fr)_minmax(0,2fr)]">
                            {/* Feeding Log Table */}
                            <div className={panelClass}>
                                <div className="mb-4 flex flex-wrap items-center justify-between gap-x-3 gap-y-1">
                                    <h3 className="text-base font-semibold text-slate-900 dark:text-white">Log Pemberian Pakan</h3>
                                    <span className="text-xs text-slate-400 dark:text-white/30">7 hari terakhir</span>
                                </div>
                                {feedingLogs?.length === 0 ? (
                                    <p className="py-4 text-sm text-muted-foreground">Belum ada sesi pakan dalam 7 hari terakhir.</p>
                                ) : feedingLogs ? (
                                    <>
                                        <div className="max-h-96 space-y-2 overflow-y-auto lg:hidden">
                                            {feedingLogs.map((log) => (
                                                <DisclosureCard key={log.id} summary={
                                                    <div className="flex flex-wrap items-center justify-between gap-2">
                                                        <span className="text-sm font-medium">{formatDateTime(log.timestamp)}</span>
                                                        <FeedingStatus status={log.status} />
                                                    </div>
                                                }>
                                                    <dl className="grid grid-cols-2 gap-3 text-sm">
                                                        <div>
                                                            <dt className="text-xs text-muted-foreground">Target</dt>
                                                            <dd>{grams.format(log.target_feed * 1000)} g</dd>
                                                        </div>
                                                        <div>
                                                            <dt className="text-xs text-muted-foreground">Pakan keluar</dt>
                                                            <dd>{log.dispensed_grams === null ? 'Tidak terukur' : `${grams.format(log.dispensed_grams)} g`}</dd>
                                                        </div>
                                                        <div className="col-span-2">
                                                            <dt className="text-xs text-muted-foreground">Hasil timbang</dt>
                                                            <dd><FeedingMeasurementResult log={log} /></dd>
                                                        </div>
                                                    </dl>
                                                    <FeedingMeasurementAction log={log} onEdit={setMeasurementLog} />
                                                </DisclosureCard>
                                            ))}
                                        </div>
                                        <div className="hidden max-h-96 overflow-auto lg:block">
                                            <table className="w-full text-left text-sm">
                                                <thead>
                                                    <tr className="border-b border-slate-100 dark:border-white/[0.06]">
                                                        <th className="pb-3 pr-4 text-xs font-medium tracking-wider text-slate-400 uppercase dark:text-white/30">Waktu</th>
                                                        <th className="pb-3 pr-4 text-xs font-medium tracking-wider text-slate-400 uppercase dark:text-white/30">Target</th>
                                                        <th className="pb-3 pr-4 text-xs font-medium tracking-wider text-slate-400 uppercase dark:text-white/30">Pakan keluar</th>
                                                        <th className="pb-3 pr-4 text-xs font-medium tracking-wider text-slate-400 uppercase dark:text-white/30">Hasil timbang</th>
                                                        <th className="pb-3 pr-4 text-xs font-medium tracking-wider text-slate-400 uppercase dark:text-white/30">Status</th>
                                                        <th className="pb-3 text-xs font-medium tracking-wider text-slate-400 uppercase dark:text-white/30">Aksi</th>
                                                    </tr>
                                                </thead>
                                                <tbody className="divide-y divide-slate-50 dark:divide-white/[0.04]">
                                                    {feedingLogs.map((log) => (
                                                        <tr key={log.id} className="transition-colors hover:bg-slate-50/80 dark:hover:bg-slate-800/40">
                                                            <td className="py-3 pr-4 text-xs text-slate-500 dark:text-white/60">{formatDateTime(log.timestamp)}</td>
                                                            <td className="py-3 pr-4 whitespace-nowrap text-slate-700 dark:text-white/80">{grams.format(log.target_feed * 1000)} g</td>
                                                            <td className="py-3 pr-4 whitespace-nowrap text-slate-700 dark:text-white/80">{log.dispensed_grams === null ? 'Tidak terukur' : `${grams.format(log.dispensed_grams)} g`}</td>
                                                            <td className="py-3 pr-4 text-xs whitespace-nowrap text-slate-500 dark:text-white/60">
                                                                <FeedingMeasurementResult log={log} />
                                                            </td>
                                                            <td className="py-3 pr-4">
                                                                <FeedingStatus status={log.status} />
                                                            </td>
                                                            <td className="py-3">
                                                                <FeedingMeasurementAction log={log} onEdit={setMeasurementLog} />
                                                            </td>
                                                        </tr>
                                                    ))}
                                                </tbody>
                                            </table>
                                        </div>
                                    </>
                                ) : (
                                    <div className="space-y-3">
                                        {[...Array(5)].map((_, i) => (
                                            <SkeletonPulse key={i} className="h-10 w-full" />
                                        ))}
                                    </div>
                                )}
                            </div>
                            {measurementLog && (
                                <FeedingMeasurementDialog
                                    key={measurementLog.id}
                                    log={measurementLog}
                                    onClose={() => setMeasurementLog(null)}
                                />
                            )}

                            {/* Device Status & MQTT Messages */}
                            <div className="min-w-0 space-y-6">
                                {/* Device Info Card */}
                                <div className={panelClass}>
                                    <h3 className="mb-4 text-base font-semibold text-slate-900 dark:text-white">Status Perangkat</h3>
                                    {deviceStatus ? (
                                        <div className="grid grid-cols-2 gap-3 sm:grid-cols-3">
                                            <div className={subPanelClass}>
                                                <div className="flex items-center gap-2">
                                                    {deviceStatus.connection_status === 'online' ? (
                                                        <Wifi className="h-4 w-4 text-emerald-500" />
                                                    ) : (
                                                        <WifiOff className="h-4 w-4 text-red-500" />
                                                    )}
                                                    <span className="text-xs text-slate-400 dark:text-white/40">Koneksi</span>
                                                </div>
                                                <p className="mt-1 text-sm font-semibold text-slate-800 capitalize dark:text-white">
                                                    {deviceStatus.connection_status}
                                                </p>
                                            </div>
                                            <div className={subPanelClass}>
                                                <div className="flex items-center gap-2">
                                                    <Zap className="h-4 w-4 text-amber-500" />
                                                    <span className="text-xs text-slate-400 dark:text-white/40">Daya</span>
                                                </div>
                                                <p className="mt-1 text-sm font-semibold text-slate-800 dark:text-white">
                                                    {deviceStatus.power_status}
                                                </p>
                                            </div>
                                            <div className={subPanelClass}>
                                                <div className="flex items-center gap-2">
                                                    <RefreshCcw className="h-4 w-4 text-sky-500" />
                                                    <span className="text-xs text-slate-400 dark:text-white/40">Terakhir</span>
                                                </div>
                                                <p className="mt-1 text-sm font-semibold text-slate-800 dark:text-white">
                                                    {timeAgo(deviceStatus.last_seen)}
                                                </p>
                                            </div>
                                        </div>
                                    ) : (
                                        <SkeletonPulse className="h-20 w-full" />
                                    )}
                                </div>

                                {/* MQTT Messages */}
                                <div className={panelClass}>
                                    <div className="mb-4 flex items-center justify-between">
                                        <h3 className="text-base font-semibold text-slate-900 dark:text-white">Pesan MQTT Terbaru</h3>
                                        <Rss className="h-4 w-4 text-slate-300 dark:text-white/20" />
                                    </div>
                                    {recentMqttMessages?.length === 0 ? (
                                        <p className="text-sm text-muted-foreground">Belum ada pesan MQTT untuk kandang ini.</p>
                                    ) : recentMqttMessages ? (
                                        <div className="max-h-72 space-y-2 overflow-y-auto">
                                            {recentMqttMessages.slice(0, 8).map((msg) => (
                                                <DisclosureCard key={msg.id} summary={
                                                    <div className="flex flex-wrap items-center justify-between gap-x-3 gap-y-1">
                                                        <code className="min-w-0 text-xs font-medium wrap-anywhere text-sky-600 dark:text-sky-400/80">
                                                            {msg.topic.split('/').slice(-2).join('/')}
                                                        </code>
                                                        <span className="text-[10px] text-slate-400 dark:text-white/25">
                                                            QoS {msg.qos} · {formatTime(msg.received_at)}
                                                        </span>
                                                    </div>
                                                }>
                                                    <code className="block text-xs wrap-anywhere text-muted-foreground">{msg.topic}</code>
                                                    <pre className="text-xs wrap-anywhere whitespace-pre-wrap text-slate-700 dark:text-slate-300">{msg.payload}</pre>
                                                </DisclosureCard>
                                            ))}
                                        </div>
                                    ) : (
                                        <div className="space-y-2">
                                            {[...Array(4)].map((_, i) => (
                                                <SkeletonPulse key={i} className="h-16 w-full" />
                                            ))}
                                        </div>
                                    )}
                                </div>
                            </div>
                        </div>
                    </div>
                )}
            </div>
        </>
    );
}

Dashboard.layout = {
    breadcrumbs: [
        {
            title: 'Dashboard',
            href: '/dashboard',
        },
    ],
};
