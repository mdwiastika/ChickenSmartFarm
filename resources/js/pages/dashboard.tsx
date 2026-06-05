import { Head, router, usePoll } from '@inertiajs/react';
import {
    Activity,
    AlertTriangle,
    ArrowDown,
    ArrowUp,
    Cpu,
    Droplets,
    Gauge,
    RefreshCcw,
    Rss,
    Thermometer,
    TrendingUp,
    Weight,
    Wifi,
    WifiOff,
    Zap,
} from 'lucide-react';
import { useCallback, useState } from 'react';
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
    feed_weight_actual: number;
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
    feed_weight: number;
}

interface FeedingLogEntry {
    id: number;
    target_feed: number;
    actual_feed: number;
    feed_waste: number;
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
}

interface ActuationLogEntry {
    id: number;
    fuzzy_target_g: number;
    servo_status: string;
    created_at: string;
}

interface DashboardProps {
    coops: CoopInfo[];
    selectedCoop: string | null;
    realtimeMetrics: RealtimeMetrics | null;
    sensorHistory: SensorHistoryPoint[] | null;
    feedingLogs: FeedingLogEntry[] | null;
    dailyPerformance: DailyPerformanceEntry[] | null;
    deviceStatus: DeviceStatus | null;
    actuationLogs: ActuationLogEntry[] | null;
}

// ─── Helpers ─────────────────────────────────────────────────────
function getTHIStatus(thi: number): { label: string; color: string; bgClass: string } {
    if (thi <= 74) return { label: 'Nyaman', color: '#10b981', bgClass: 'bg-emerald-500/10 text-emerald-400 ring-emerald-500/20' };
    if (thi <= 78) return { label: 'Stress Ringan', color: '#f59e0b', bgClass: 'bg-amber-500/10 text-amber-400 ring-amber-500/20' };
    if (thi <= 82) return { label: 'Stress Sedang', color: '#f97316', bgClass: 'bg-orange-500/10 text-orange-400 ring-orange-500/20' };
    return { label: 'Stress Berat', color: '#ef4444', bgClass: 'bg-red-500/10 text-red-400 ring-red-500/20' };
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
    if (minutes < 1) return 'Baru saja';
    if (minutes < 60) return `${minutes} menit lalu`;
    const hours = Math.floor(minutes / 60);
    if (hours < 24) return `${hours} jam lalu`;
    return `${Math.floor(hours / 24)} hari lalu`;
}

// ─── Sub-Components ──────────────────────────────────────────────

function SkeletonPulse({ className = '' }: { className?: string }) {
    return <div className={`animate-pulse rounded-lg bg-white/5 ${className}`} />;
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
        <div className="group relative overflow-hidden rounded-2xl border border-white/[0.06] bg-gradient-to-br from-white/[0.04] to-white/[0.01] p-5 backdrop-blur-xl transition-all duration-300 hover:border-white/[0.12] hover:shadow-lg hover:shadow-black/20">
            {/* Accent glow */}
            <div className="pointer-events-none absolute -top-12 -right-12 h-32 w-32 rounded-full opacity-20 blur-3xl transition-opacity group-hover:opacity-30" style={{ background: accentColor }} />

            <div className="relative flex items-start justify-between">
                <div className="space-y-2">
                    <p className="text-xs font-medium tracking-wider text-white/40 uppercase">{label}</p>
                    <div className="flex items-baseline gap-1.5">
                        <span className="text-3xl font-bold tracking-tight text-white">{value}</span>
                        <span className="text-sm font-medium text-white/40">{unit}</span>
                    </div>
                    {subtitle && (
                        <div className="flex items-center gap-1.5">
                            {trend === 'up' && <ArrowUp className="h-3.5 w-3.5 text-emerald-400" />}
                            {trend === 'down' && <ArrowDown className="h-3.5 w-3.5 text-red-400" />}
                            <p className="text-xs text-white/50">{subtitle}</p>
                        </div>
                    )}
                </div>
                <div className="rounded-xl p-2.5" style={{ background: `${accentColor}15` }}>
                    <Icon className="h-5 w-5" style={{ color: accentColor }} />
                </div>
            </div>
        </div>
    );
}

function ConnectionBadge({ status }: { status: DeviceStatus | null }) {
    const isOnline = status?.connection_status === 'online';
    return (
        <div className={`inline-flex items-center gap-2 rounded-full px-3 py-1.5 text-xs font-medium ring-1 ring-inset ${isOnline ? 'bg-emerald-500/10 text-emerald-400 ring-emerald-500/20' : 'bg-red-500/10 text-red-400 ring-red-500/20'}`}>
            <span className={`relative flex h-2 w-2`}>
                {isOnline && <span className="absolute inline-flex h-full w-full animate-ping rounded-full bg-emerald-400 opacity-75" />}
                <span className={`relative inline-flex h-2 w-2 rounded-full ${isOnline ? 'bg-emerald-400' : 'bg-red-400'}`} />
            </span>
            {isOnline ? 'Online' : 'Offline'}
            {status && <span className="text-white/30">· {timeAgo(status.last_seen)}</span>}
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
    if (coops.length <= 1) return null;
    return (
        <select
            id="coop-selector"
            value={selected ?? ''}
            onChange={(e) => onChange(e.target.value)}
            className="rounded-xl border border-white/[0.08] bg-white/[0.04] px-4 py-2 text-sm text-white/80 backdrop-blur-sm transition-colors focus:border-sky-500/50 focus:ring-1 focus:ring-sky-500/30 focus:outline-none"
        >
            {coops.map((coop) => (
                <option key={coop.node_id} value={coop.node_id} className="bg-[#0f1729] text-white">
                    {coop.coop_name}
                </option>
            ))}
        </select>
    );
}

// Chart tooltip styling
const chartTooltipStyle = {
    contentStyle: {
        background: 'rgba(15, 23, 42, 0.95)',
        border: '1px solid rgba(255,255,255,0.08)',
        borderRadius: '12px',
        padding: '12px 16px',
        fontSize: '12px',
        color: '#e2e8f0',
        boxShadow: '0 25px 50px -12px rgba(0, 0, 0, 0.5)',
    },
    labelStyle: { color: '#94a3b8', fontWeight: 500, marginBottom: '4px' },
    itemStyle: { padding: '2px 0' },
};

// ─── Main Dashboard ──────────────────────────────────────────────
export default function Dashboard({
    coops,
    selectedCoop,
    realtimeMetrics,
    sensorHistory,
    feedingLogs,
    dailyPerformance,
    deviceStatus,
    actuationLogs,
}: DashboardProps) {
    const [activeChartTab, setActiveChartTab] = useState<'sensor' | 'performance'>('sensor');

    // Auto-refresh every 30 seconds for near-real-time monitoring
    usePoll(30_000, { only: ['realtimeMetrics', 'deviceStatus'] });

    const handleCoopChange = useCallback(
        (nodeId: string) => {
            router.get('/dashboard', { coop: nodeId }, { preserveState: true, preserveScroll: true });
        },
        [],
    );

    const selectedCoopInfo = coops.find((c) => c.node_id === selectedCoop);
    const thiStatus = realtimeMetrics ? getTHIStatus(realtimeMetrics.thi_value) : null;

    const isEmpty = coops.length === 0;

    return (
        <>
            <Head title="Dashboard - Smart Farming" />

            <div className="min-h-screen bg-[#0a0e1a]">
                {/* Header area */}
                <div className="px-4 pt-6 pb-4 sm:px-6 lg:px-8">
                    <div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <h1 className="text-2xl font-bold tracking-tight text-white">
                                🐔 Smart Farming Dashboard
                            </h1>
                            {selectedCoopInfo && (
                                <p className="mt-1 text-sm text-white/40">
                                    {selectedCoopInfo.coop_name} · Populasi {selectedCoopInfo.population.toLocaleString('id-ID')} ekor · Umur{' '}
                                    <span className="font-semibold text-sky-400">{selectedCoopInfo.chicken_age_days} hari</span>
                                </p>
                            )}
                        </div>
                        <div className="flex items-center gap-3">
                            <ConnectionBadge status={deviceStatus} />
                            <CoopSelector coops={coops} selected={selectedCoop} onChange={handleCoopChange} />
                        </div>
                    </div>
                </div>

                {isEmpty ? (
                    <div className="flex flex-col items-center justify-center px-6 py-32 text-center">
                        <div className="rounded-2xl bg-white/[0.03] p-6 ring-1 ring-white/[0.06]">
                            <Rss className="mx-auto h-12 w-12 text-white/20" />
                        </div>
                        <h2 className="mt-6 text-lg font-semibold text-white/60">Belum Ada Kandang</h2>
                        <p className="mt-2 max-w-sm text-sm text-white/30">
                            Hubungkan perangkat ESP32 Anda untuk mulai monitoring kandang ayam secara real-time.
                        </p>
                    </div>
                ) : (
                    <div className="space-y-6 px-4 pb-8 sm:px-6 lg:px-8">
                        {/* ───── Real-time Metric Cards ───── */}
                        <div className="grid grid-cols-2 gap-4 lg:grid-cols-4 xl:grid-cols-5">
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
                                value={realtimeMetrics?.feed_weight_actual.toFixed(1) ?? '—'}
                                unit="kg"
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
                        <div className="rounded-2xl border border-white/[0.06] bg-gradient-to-br from-white/[0.03] to-white/[0.01] p-6 backdrop-blur-xl">
                            <div className="mb-6 flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                                <h2 className="text-lg font-semibold text-white">Tren Historis — 7 Hari Terakhir</h2>
                                <div className="inline-flex rounded-xl bg-white/[0.04] p-1 ring-1 ring-white/[0.06]">
                                    {(['sensor', 'performance'] as const).map((tab) => (
                                        <button
                                            key={tab}
                                            onClick={() => setActiveChartTab(tab)}
                                            className={`rounded-lg px-4 py-1.5 text-sm font-medium transition-all ${activeChartTab === tab ? 'bg-sky-500/20 text-sky-400 shadow-sm' : 'text-white/40 hover:text-white/60'}`}
                                        >
                                            {tab === 'sensor' ? 'Sensor & Pakan' : 'Performa Harian'}
                                        </button>
                                    ))}
                                </div>
                            </div>

                            {activeChartTab === 'sensor' ? (
                                sensorHistory ? (
                                    <div className="grid gap-6 lg:grid-cols-2">
                                        {/* Temperature & Humidity Chart */}
                                        <div>
                                            <p className="mb-3 text-xs font-medium tracking-wider text-white/30 uppercase">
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
                                                    <CartesianGrid strokeDasharray="3 3" stroke="rgba(255,255,255,0.04)" />
                                                    <XAxis
                                                        dataKey="time"
                                                        tick={{ fill: '#64748b', fontSize: 10 }}
                                                        axisLine={{ stroke: 'rgba(255,255,255,0.06)' }}
                                                        tickLine={false}
                                                        tickFormatter={(v: string) => {
                                                            const d = new Date(v);
                                                            return `${d.getDate()}/${d.getMonth() + 1} ${String(d.getHours()).padStart(2, '0')}:00`;
                                                        }}
                                                        interval="preserveStartEnd"
                                                        minTickGap={60}
                                                    />
                                                    <YAxis yAxisId="temp" tick={{ fill: '#64748b', fontSize: 10 }} axisLine={false} tickLine={false} domain={['auto', 'auto']} />
                                                    <YAxis yAxisId="hum" orientation="right" tick={{ fill: '#64748b', fontSize: 10 }} axisLine={false} tickLine={false} domain={[40, 100]} />
                                                    <Tooltip {...chartTooltipStyle} />
                                                    <Legend wrapperStyle={{ fontSize: '11px', color: '#94a3b8' }} />
                                                    <Area yAxisId="temp" type="monotone" dataKey="temperature" name="Suhu (°C)" stroke="#f97316" fill="url(#tempGrad)" strokeWidth={2} dot={false} />
                                                    <Area yAxisId="hum" type="monotone" dataKey="humidity" name="Kelembapan (%)" stroke="#06b6d4" fill="url(#humGrad)" strokeWidth={2} dot={false} />
                                                </AreaChart>
                                            </ResponsiveContainer>
                                        </div>

                                        {/* THI & Feed Weight Chart */}
                                        <div>
                                            <p className="mb-3 text-xs font-medium tracking-wider text-white/30 uppercase">
                                                THI Index & Sisa Pakan
                                            </p>
                                            <ResponsiveContainer width="100%" height={280}>
                                                <LineChart data={sensorHistory}>
                                                    <CartesianGrid strokeDasharray="3 3" stroke="rgba(255,255,255,0.04)" />
                                                    <XAxis
                                                        dataKey="time"
                                                        tick={{ fill: '#64748b', fontSize: 10 }}
                                                        axisLine={{ stroke: 'rgba(255,255,255,0.06)' }}
                                                        tickLine={false}
                                                        tickFormatter={(v: string) => {
                                                            const d = new Date(v);
                                                            return `${d.getDate()}/${d.getMonth() + 1} ${String(d.getHours()).padStart(2, '0')}:00`;
                                                        }}
                                                        interval="preserveStartEnd"
                                                        minTickGap={60}
                                                    />
                                                    <YAxis yAxisId="thi" tick={{ fill: '#64748b', fontSize: 10 }} axisLine={false} tickLine={false} />
                                                    <YAxis yAxisId="feed" orientation="right" tick={{ fill: '#64748b', fontSize: 10 }} axisLine={false} tickLine={false} />
                                                    <Tooltip {...chartTooltipStyle} />
                                                    <Legend wrapperStyle={{ fontSize: '11px', color: '#94a3b8' }} />
                                                    <Line yAxisId="thi" type="monotone" dataKey="thi_value" name="THI" stroke="#8b5cf6" strokeWidth={2} dot={false} />
                                                    <Line yAxisId="feed" type="monotone" dataKey="feed_weight" name="Pakan (kg)" stroke="#10b981" strokeWidth={2} dot={false} />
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
                                <div className="grid gap-6 lg:grid-cols-2">
                                    {/* FCR & Weight Chart */}
                                    <div>
                                        <p className="mb-3 text-xs font-medium tracking-wider text-white/30 uppercase">
                                            FCR & Berat Badan
                                        </p>
                                        <ResponsiveContainer width="100%" height={280}>
                                            <LineChart data={dailyPerformance}>
                                                <CartesianGrid strokeDasharray="3 3" stroke="rgba(255,255,255,0.04)" />
                                                <XAxis dataKey="date" tick={{ fill: '#64748b', fontSize: 11 }} axisLine={false} tickLine={false} />
                                                <YAxis yAxisId="fcr" tick={{ fill: '#64748b', fontSize: 10 }} axisLine={false} tickLine={false} label={{ value: 'FCR', angle: -90, position: 'insideLeft', fill: '#64748b', fontSize: 10 }} />
                                                <YAxis yAxisId="weight" orientation="right" tick={{ fill: '#64748b', fontSize: 10 }} axisLine={false} tickLine={false} label={{ value: 'kg', angle: 90, position: 'insideRight', fill: '#64748b', fontSize: 10 }} />
                                                <Tooltip {...chartTooltipStyle} />
                                                <Legend wrapperStyle={{ fontSize: '11px', color: '#94a3b8' }} />
                                                <Line yAxisId="fcr" type="monotone" dataKey="fcr" name="FCR" stroke="#f59e0b" strokeWidth={2.5} dot={{ r: 3, fill: '#f59e0b' }} />
                                                <Line yAxisId="weight" type="monotone" dataKey="average_weight" name="BB Rata-rata (kg)" stroke="#06b6d4" strokeWidth={2.5} dot={{ r: 3, fill: '#06b6d4' }} />
                                            </LineChart>
                                        </ResponsiveContainer>
                                    </div>

                                    {/* Feed & Mortality Chart */}
                                    <div>
                                        <p className="mb-3 text-xs font-medium tracking-wider text-white/30 uppercase">
                                            Total Pakan & Mortalitas
                                        </p>
                                        <ResponsiveContainer width="100%" height={280}>
                                            <BarChart data={dailyPerformance}>
                                                <CartesianGrid strokeDasharray="3 3" stroke="rgba(255,255,255,0.04)" />
                                                <XAxis dataKey="date" tick={{ fill: '#64748b', fontSize: 11 }} axisLine={false} tickLine={false} />
                                                <YAxis yAxisId="feed" tick={{ fill: '#64748b', fontSize: 10 }} axisLine={false} tickLine={false} />
                                                <YAxis yAxisId="mortality" orientation="right" tick={{ fill: '#64748b', fontSize: 10 }} axisLine={false} tickLine={false} />
                                                <Tooltip {...chartTooltipStyle} />
                                                <Legend wrapperStyle={{ fontSize: '11px', color: '#94a3b8' }} />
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
                        <div className="grid gap-6 lg:grid-cols-2">
                            {/* Feeding Log Table */}
                            <div className="rounded-2xl border border-white/[0.06] bg-gradient-to-br from-white/[0.03] to-white/[0.01] p-6 backdrop-blur-xl">
                                <div className="mb-4 flex items-center justify-between">
                                    <h3 className="text-base font-semibold text-white">Log Pemberian Pakan</h3>
                                    <span className="text-xs text-white/30">7 hari terakhir</span>
                                </div>
                                {feedingLogs ? (
                                    <div className="overflow-x-auto">
                                        <table className="w-full text-left text-sm">
                                            <thead>
                                                <tr className="border-b border-white/[0.06]">
                                                    <th className="pb-3 pr-4 text-xs font-medium tracking-wider text-white/30 uppercase">Waktu</th>
                                                    <th className="pb-3 pr-4 text-xs font-medium tracking-wider text-white/30 uppercase">Target</th>
                                                    <th className="pb-3 pr-4 text-xs font-medium tracking-wider text-white/30 uppercase">Aktual</th>
                                                    <th className="pb-3 pr-4 text-xs font-medium tracking-wider text-white/30 uppercase">Waste</th>
                                                    <th className="pb-3 text-xs font-medium tracking-wider text-white/30 uppercase">Status</th>
                                                </tr>
                                            </thead>
                                            <tbody className="divide-y divide-white/[0.04]">
                                                {feedingLogs.slice(0, 10).map((log) => (
                                                    <tr key={log.id} className="transition-colors hover:bg-white/[0.02]">
                                                        <td className="py-3 pr-4 text-xs text-white/60">{formatDateTime(log.timestamp)}</td>
                                                        <td className="py-3 pr-4 font-medium text-white/80">{log.target_feed.toFixed(1)} kg</td>
                                                        <td className="py-3 pr-4 font-medium text-white/80">{log.actual_feed.toFixed(1)} kg</td>
                                                        <td className="py-3 pr-4 text-amber-400/80">{log.feed_waste.toFixed(1)} kg</td>
                                                        <td className="py-3">
                                                            <span
                                                                className={`inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium ring-1 ring-inset ${log.status === 'Completed'
                                                                    ? 'bg-emerald-500/10 text-emerald-400 ring-emerald-500/20'
                                                                    : log.status === 'Partial'
                                                                        ? 'bg-amber-500/10 text-amber-400 ring-amber-500/20'
                                                                        : 'bg-red-500/10 text-red-400 ring-red-500/20'
                                                                    }`}
                                                            >
                                                                {log.status}
                                                            </span>
                                                        </td>
                                                    </tr>
                                                ))}
                                            </tbody>
                                        </table>
                                    </div>
                                ) : (
                                    <div className="space-y-3">
                                        {[...Array(5)].map((_, i) => (
                                            <SkeletonPulse key={i} className="h-10 w-full" />
                                        ))}
                                    </div>
                                )}
                            </div>

                            {/* Device Status & Actuation Logs */}
                            <div className="space-y-6">
                                {/* Device Info Card */}
                                <div className="rounded-2xl border border-white/[0.06] bg-gradient-to-br from-white/[0.03] to-white/[0.01] p-6 backdrop-blur-xl">
                                    <h3 className="mb-4 text-base font-semibold text-white">Status Perangkat</h3>
                                    {deviceStatus ? (
                                        <div className="grid grid-cols-3 gap-4">
                                            <div className="rounded-xl bg-white/[0.03] p-3 ring-1 ring-white/[0.06]">
                                                <div className="flex items-center gap-2">
                                                    {deviceStatus.connection_status === 'online' ? (
                                                        <Wifi className="h-4 w-4 text-emerald-400" />
                                                    ) : (
                                                        <WifiOff className="h-4 w-4 text-red-400" />
                                                    )}
                                                    <span className="text-xs text-white/40">Koneksi</span>
                                                </div>
                                                <p className="mt-1 text-sm font-semibold text-white capitalize">
                                                    {deviceStatus.connection_status}
                                                </p>
                                            </div>
                                            <div className="rounded-xl bg-white/[0.03] p-3 ring-1 ring-white/[0.06]">
                                                <div className="flex items-center gap-2">
                                                    <Zap className="h-4 w-4 text-amber-400" />
                                                    <span className="text-xs text-white/40">Daya</span>
                                                </div>
                                                <p className="mt-1 text-sm font-semibold text-white">
                                                    {deviceStatus.power_status}
                                                </p>
                                            </div>
                                            <div className="rounded-xl bg-white/[0.03] p-3 ring-1 ring-white/[0.06]">
                                                <div className="flex items-center gap-2">
                                                    <RefreshCcw className="h-4 w-4 text-sky-400" />
                                                    <span className="text-xs text-white/40">Terakhir</span>
                                                </div>
                                                <p className="mt-1 text-sm font-semibold text-white">
                                                    {timeAgo(deviceStatus.last_seen)}
                                                </p>
                                            </div>
                                        </div>
                                    ) : (
                                        <SkeletonPulse className="h-20 w-full" />
                                    )}
                                </div>

                                {/* Actuation Logs */}
                                <div className="rounded-2xl border border-white/[0.06] bg-gradient-to-br from-white/[0.03] to-white/[0.01] p-6 backdrop-blur-xl">
                                    <div className="mb-4 flex items-center justify-between">
                                        <h3 className="text-base font-semibold text-white">Log Aktuasi Servo</h3>
                                        <Cpu className="h-4 w-4 text-white/20" />
                                    </div>
                                    {actuationLogs ? (
                                        <div className="max-h-[280px] space-y-2 overflow-y-auto pr-1">
                                            {actuationLogs.slice(0, 10).map((log) => (
                                                <div
                                                    key={log.id}
                                                    className="flex items-center justify-between rounded-lg bg-white/[0.02] px-4 py-3 ring-1 ring-white/[0.04] transition-colors hover:bg-white/[0.04]"
                                                >
                                                    <div className="flex items-center gap-3">
                                                        <div className={`h-2.5 w-2.5 rounded-full ${log.servo_status === 'Terbuka' ? 'bg-emerald-400 shadow-[0_0_6px_rgba(16,185,129,0.4)]' : 'bg-white/20'}`} />
                                                        <div>
                                                            <p className="text-sm font-medium text-white/80">
                                                                Servo{' '}
                                                                <span className={log.servo_status === 'Terbuka' ? 'text-emerald-400' : 'text-white/40'}>
                                                                    {log.servo_status}
                                                                </span>
                                                            </p>
                                                            <p className="text-xs text-white/30">{formatDateTime(log.created_at)}</p>
                                                        </div>
                                                    </div>
                                                    <div className="text-right">
                                                        <p className="text-sm font-semibold text-amber-400/90">{log.fuzzy_target_g.toFixed(1)}g</p>
                                                        <p className="text-[10px] text-white/25">Target Fuzzy</p>
                                                    </div>
                                                </div>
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
