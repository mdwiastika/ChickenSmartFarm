import { Head, router } from '@inertiajs/react';
import {
    Activity,
    ArrowDown,
    LineChart,
    Scale,
    TrendingDown,
    Weight,
} from 'lucide-react';
import { index as fcrReportIndex } from '@/actions/App/Http/Controllers/FcrReportController';
import DebouncedSearch from '@/components/DebouncedSearch';
import { DisclosureCard } from '@/components/disclosure-card';
import Pagination from '@/components/Pagination';

interface CoopOption {
    node_id: string;
    coop_name: string;
}

interface PerformanceInfo {
    id: number;
    coop_id: string;
    coop_name: string;
    date: string;
    total_feed: number;
    average_weight: number;
    fcr: number;
    mortality: number;
}

interface PaginatedPerformances {
    data: PerformanceInfo[];
    links: Array<{ url: string | null; label: string; active: boolean }>;
    from: number;
    to: number;
    total: number;
}

interface Props {
    coops: CoopOption[];
    selectedCoop: string;
    metrics: {
        total_feed: number;
        average_weight: number;
        current_fcr: number;
        total_waste: number;
        measured_sessions: number;
    };
    comparison: {
        fuzzy: { fcr: number; feed: number; waste: number };
        conventional: { fcr: number; feed: number; waste: number };
    };
    performances: PaginatedPerformances;
    filters: {
        coop_id: string;
        search: string | null;
    };
}

const formatPerformanceDate = (date: string) =>
    new Date(date).toLocaleDateString('id-ID', {
        day: 'numeric',
        month: 'long',
        year: 'numeric',
    });

export default function FcrReport({
    coops,
    selectedCoop,
    metrics,
    comparison,
    performances,
    filters,
}: Props) {
    const handleCoopFilterChange = (coopId: string) => {
        router.get(
            fcrReportIndex.url(),
            { coop_id: coopId, search: filters.search ?? '' },
            { preserveState: true, replace: true }
        );
    };

    const handleSearchChange = (value: string) => {
        router.get(
            fcrReportIndex.url(),
            { coop_id: filters.coop_id, search: value },
            { preserveState: true, replace: true }
        );
    };

    // Calculate savings percentages
    const feedSaved = Math.max(0, comparison.conventional.feed - comparison.fuzzy.feed);
    const wasteSaved = Math.max(0, comparison.conventional.waste - comparison.fuzzy.waste);
    const hasMeasurements = metrics.measured_sessions > 0;
    const formatWaste = (kg: number) => hasMeasurements
        ? `${kg.toLocaleString('id-ID', { maximumFractionDigits: 4 })} kg`
        : '—';
    const wasteReduction = comparison.conventional.waste > 0 ? (wasteSaved / comparison.conventional.waste) * 100 : 0;
    const fcrImprovement = Math.max(
        0,
        ((comparison.conventional.fcr - comparison.fuzzy.fcr) / comparison.conventional.fcr) * 100
    );

    return (
        <>
            <Head title="Laporan Performa & FCR" />

            <div className="w-full min-w-0 space-y-6 px-4 py-6 sm:px-8">
                {/* Header Area */}
                <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                    <div>
                        <h1 className="text-2xl font-bold tracking-tight text-slate-900 dark:text-white flex items-center gap-2">
                            <LineChart className="size-6 shrink-0 text-indigo-600 dark:text-indigo-400" />
                            Laporan Performa & FCR
                        </h1>
                        <p className="mt-1 text-sm text-slate-500 dark:text-white/40">
                            Analisis efisiensi pakan, pertumbuhan bobot ayam, dan perbandingan efektivitas Fuzzy Logic.
                        </p>
                    </div>

                    {/* Filter Kandang */}
                    <div className="grid min-w-0 gap-2 sm:w-48 sm:shrink-0">
                        <label htmlFor="report-coop" className="text-sm font-medium text-slate-500 dark:text-slate-400">
                            Filter Kandang
                        </label>
                        <select
                            id="report-coop"
                            value={selectedCoop}
                            onChange={(e) => handleCoopFilterChange(e.target.value)}
                            className="w-full min-w-0 rounded-xl border border-slate-200 bg-white px-4 py-2 text-sm text-slate-700 shadow-xs focus:border-sky-500/50 focus:ring-1 focus:ring-sky-500/30 focus:outline-hidden dark:border-white/[0.08] dark:bg-slate-800 dark:text-white"
                        >
                            <option value="all">Semua Kandang</option>
                            {coops.map((coop) => (
                                <option key={coop.node_id} value={coop.node_id}>
                                    {coop.coop_name}
                                </option>
                            ))}
                        </select>
                    </div>
                </div>

                {/* 1. Top Metrics Cards */}
                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 sm:gap-6 xl:grid-cols-4">
                    {/* Total Konsumsi Pakan */}
                    <div className="rounded-2xl border border-slate-200/80 bg-white p-6 shadow-xs dark:border-white/[0.06] dark:bg-slate-900/80">
                        <div className="flex items-center justify-between">
                            <span className="text-sm font-medium text-slate-500 dark:text-slate-400">Total Konsumsi Pakan</span>
                            <div className="rounded-lg bg-sky-50 dark:bg-sky-950/40 p-2 text-sky-600 dark:text-sky-400">
                                <Activity className="h-5 w-5" />
                            </div>
                        </div>
                        <div className="mt-4 flex items-baseline gap-2">
                            <span className="text-2xl font-bold text-slate-900 dark:text-white">
                                {metrics.total_feed.toLocaleString('id-ID')}
                            </span>
                            <span className="text-sm font-semibold text-slate-500">kg</span>
                        </div>
                        <p className="mt-2 text-xs text-slate-400">Pakan disalurkan secara kumulatif.</p>
                    </div>

                    {/* Rata-rata Bobot Badan */}
                    <div className="rounded-2xl border border-slate-200/80 bg-white p-6 shadow-xs dark:border-white/[0.06] dark:bg-slate-900/80">
                        <div className="flex items-center justify-between">
                            <span className="text-sm font-medium text-slate-500 dark:text-slate-400">Bobot Badan Aktual</span>
                            <div className="rounded-lg bg-emerald-50 dark:bg-emerald-950/40 p-2 text-emerald-600 dark:text-emerald-400">
                                <Weight className="h-5 w-5" />
                            </div>
                        </div>
                        <div className="mt-4 flex items-baseline gap-2">
                            <span className="text-2xl font-bold text-slate-900 dark:text-white">
                                {metrics.average_weight > 0 ? metrics.average_weight.toFixed(3) : '—'}
                            </span>
                            <span className="text-sm font-semibold text-slate-500">kg / ekor</span>
                        </div>
                        <p className="mt-2 text-xs text-slate-400">Rerata bobot badan aktual saat ini.</p>
                    </div>

                    {/* FCR Saat Ini */}
                    <div className="rounded-2xl border border-slate-200/80 bg-white p-6 shadow-xs dark:border-white/[0.06] dark:bg-slate-900/80">
                        <div className="flex items-center justify-between">
                            <span className="text-sm font-medium text-slate-500 dark:text-slate-400">Current FCR</span>
                            <div className="rounded-lg bg-amber-50 dark:bg-amber-950/40 p-2 text-amber-600 dark:text-amber-400">
                                <Scale className="h-5 w-5" />
                            </div>
                        </div>
                        <div className="mt-4 flex items-baseline gap-2">
                            <span className="text-2xl font-bold text-slate-900 dark:text-white">
                                {metrics.current_fcr > 0 ? metrics.current_fcr.toFixed(2) : '—'}
                            </span>
                            {fcrImprovement > 0 && (
                                <span className="inline-flex items-center gap-0.5 rounded bg-emerald-50 dark:bg-emerald-950/40 px-1.5 py-0.5 text-xs font-semibold text-emerald-600 dark:text-emerald-400">
                                    <ArrowDown className="h-3 w-3" />
                                    {fcrImprovement.toFixed(1)}%
                                </span>
                            )}
                        </div>
                        <p className="mt-2 text-xs text-slate-400">FCR lebih rendah = Efisiensi pakan lebih baik.</p>
                    </div>

                    {/* Total Feed Waste */}
                    <div className="rounded-2xl border border-slate-200/80 bg-white p-6 shadow-xs dark:border-white/[0.06] dark:bg-slate-900/80">
                        <div className="flex items-center justify-between">
                            <span className="text-sm font-medium text-slate-500 dark:text-slate-400">Pakan Terbuang Terukur</span>
                            <div className="rounded-lg bg-rose-50 dark:bg-rose-950/40 p-2 text-rose-600 dark:text-rose-400">
                                <TrendingDown className="h-5 w-5" />
                            </div>
                        </div>
                        <div className="mt-4 flex items-baseline gap-2">
                            <span className="text-2xl font-bold text-slate-900 dark:text-white">
                                {formatWaste(metrics.total_waste)}
                            </span>
                        </div>
                        <p className="mt-2 text-xs text-slate-400">{hasMeasurements ? `${metrics.measured_sessions} sesi dengan catatan timbang` : 'Belum ada catatan timbang.'}</p>
                    </div>
                </div>

                {/* 2. Analytical Comparison: Fuzzy Logic vs Conventional */}
                <div className="grid grid-cols-1 lg:grid-cols-3 gap-6">
                    {/* Comparative Cards Section */}
                    <div className="@container space-y-6 rounded-2xl border border-slate-200/80 bg-white p-4 shadow-xs sm:p-6 lg:col-span-2 dark:border-white/[0.06] dark:bg-slate-900/80">
                        <div>
                            <h2 className="text-lg font-bold text-slate-900 dark:text-white">
                                Perbandingan Efisiensi Metode
                            </h2>
                            <p className="text-xs text-slate-500 dark:text-white/40">
                                Mengontraskan performa Fuzzy Logic otomatis dengan estimasi model konvensional statis.
                            </p>
                        </div>

                        <div className="grid grid-cols-1 gap-4 @lg:grid-cols-2 @lg:gap-6">
                            {/* Fuzzy Logic Card */}
                            <div className="rounded-xl border border-emerald-200/60 bg-emerald-50/20 p-5 dark:border-emerald-950/40 dark:bg-emerald-950/10 space-y-4">
                                <div className="flex flex-wrap items-center justify-between gap-2">
                                    <span className="text-sm font-bold text-emerald-800 dark:text-emerald-400">Fuzzy Logic (Aktif)</span>
                                    <span className="inline-flex items-center rounded-full bg-emerald-100 dark:bg-emerald-900/60 px-2.5 py-0.5 text-xs font-semibold text-emerald-800 dark:text-emerald-400">
                                        Efisien
                                    </span>
                                </div>
                                <div className="space-y-2.5">
                                    <div className="flex justify-between items-center text-xs">
                                        <span className="text-slate-500 dark:text-slate-400">Rasio FCR:</span>
                                        <span className="font-bold text-slate-800 dark:text-slate-200">{comparison.fuzzy.fcr.toFixed(2)}</span>
                                    </div>
                                    <div className="flex justify-between items-center text-xs">
                                        <span className="text-slate-500 dark:text-slate-400">Total Pakan:</span>
                                        <span className="font-bold text-slate-800 dark:text-slate-200">{comparison.fuzzy.feed.toLocaleString('id-ID')} kg</span>
                                    </div>
                                    <div className="flex justify-between items-center text-xs">
                                        <span className="text-slate-500 dark:text-slate-400">Feed Waste:</span>
                                        <span className="font-bold text-slate-800 dark:text-slate-200">{formatWaste(comparison.fuzzy.waste)}</span>
                                    </div>
                                </div>
                            </div>

                            {/* Conventional Card */}
                            <div className="rounded-xl border border-slate-200 bg-slate-50/50 p-5 dark:border-white/[0.06] dark:bg-slate-900/40 space-y-4">
                                <div className="flex flex-wrap items-center justify-between gap-2">
                                    <span className="text-sm font-bold text-slate-600 dark:text-slate-400">Konvensional (Estimasi)</span>
                                    <span className="inline-flex items-center rounded-full bg-slate-100 dark:bg-slate-800 px-2.5 py-0.5 text-xs font-semibold text-slate-600 dark:text-slate-400">
                                        Baseline Standard
                                    </span>
                                </div>
                                <div className="space-y-2.5">
                                    <div className="flex justify-between items-center text-xs">
                                        <span className="text-slate-500 dark:text-slate-400">Rasio FCR:</span>
                                        <span className="font-bold text-slate-800 dark:text-slate-200">{comparison.conventional.fcr.toFixed(2)}</span>
                                    </div>
                                    <div className="flex justify-between items-center text-xs">
                                        <span className="text-slate-500 dark:text-slate-400">Total Pakan:</span>
                                        <span className="font-bold text-slate-800 dark:text-slate-200">{comparison.conventional.feed.toLocaleString('id-ID')} kg</span>
                                    </div>
                                    <div className="flex justify-between items-center text-xs">
                                        <span className="text-slate-500 dark:text-slate-400">Feed Waste:</span>
                                        <span className="font-bold text-slate-800 dark:text-slate-200">{formatWaste(comparison.conventional.waste)}</span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    {/* Summary Savings Card */}
                    <div className="rounded-2xl border border-indigo-200/50 bg-indigo-50/20 p-6 shadow-xs dark:border-indigo-950/40 dark:bg-indigo-950/10 flex flex-col justify-between space-y-6">
                        <div>
                            <h2 className="text-md font-bold text-indigo-950 dark:text-indigo-300">
                                Estimasi Pakan Terselamatkan
                            </h2>
                            <p className="text-xs text-indigo-600/70 dark:text-indigo-400/60 mt-1">
                                Berkat optimalisasi takaran pakan menggunakan Fuzzy Logic.
                            </p>
                        </div>

                        <div className="space-y-4 py-2">
                            <div className="flex items-center gap-3">
                                <div className="rounded-full bg-indigo-100 dark:bg-indigo-900/60 p-2 text-indigo-700 dark:text-indigo-300">
                                    <ArrowDown className="h-5 w-5" />
                                </div>
                                <div>
                                    <p className="text-xs text-slate-500 dark:text-slate-400">Pakan Terselamatkan</p>
                                    <p className="text-lg font-bold text-slate-900 dark:text-white">
                                        {feedSaved.toLocaleString('id-ID')} kg
                                    </p>
                                </div>
                            </div>

                            <div className="flex items-center gap-3">
                                <div className="rounded-full bg-indigo-100 dark:bg-indigo-900/60 p-2 text-indigo-700 dark:text-indigo-300">
                                    <TrendingDown className="h-5 w-5" />
                                </div>
                                <div>
                                    <p className="text-xs text-slate-500 dark:text-slate-400">Estimasi Reduksi Pakan Terbuang</p>
                                    <p className="text-lg font-bold text-slate-900 dark:text-white">
                                        {formatWaste(wasteSaved)}{hasMeasurements && comparison.conventional.waste > 0 && ` (${wasteReduction.toFixed(1)}%)`}
                                    </p>
                                </div>
                            </div>
                        </div>

                        <div className="border-t border-indigo-200/30 pt-4 text-xs text-slate-500 dark:text-slate-400">
                            Fuzzy Logic mengadaptasi takaran pakan harian berdasarkan THI real-time, menghindari pakan tidak habis saat suhu kandang panas.
                        </div>
                    </div>
                </div>

                {/* 3. Server-side Datatable: Daily Performance Logs */}
                <div className="rounded-2xl border border-slate-200/80 bg-white shadow-xs dark:border-white/[0.06] dark:bg-slate-900/80 overflow-hidden">
                    {/* Toolbar */}
                    <div className="flex flex-col gap-4 border-b border-slate-100 p-4 sm:flex-row sm:items-center sm:justify-between sm:p-6 dark:border-white/[0.06]">
                        <div>
                            <h3 className="text-md font-bold text-slate-900 dark:text-white">Catatan Performa Harian</h3>
                            <p className="text-xs text-slate-400 mt-0.5">Histori pakan harian, berat badan, FCR, dan mortalitas.</p>
                        </div>
                        <DebouncedSearch
                            value={filters.search ?? ''}
                            onChange={handleSearchChange}
                            placeholder="Cari tanggal (YYYY-MM-DD)..."
                            className="w-full sm:max-w-xs"
                        />
                    </div>

                    <div className="space-y-2 p-4 sm:px-6 xl:hidden">
                        {performances.data.length > 0 ? (
                            performances.data.map((perf) => (
                                <DisclosureCard
                                    key={perf.id}
                                    summary={
                                        <>
                                            <span className="block text-sm font-semibold wrap-anywhere text-slate-900 dark:text-white">
                                                {perf.coop_name}
                                            </span>
                                            <time dateTime={perf.date} className="text-xs text-slate-500 dark:text-slate-400">
                                                {formatPerformanceDate(perf.date)}
                                            </time>
                                        </>
                                    }
                                >
                                    <dl className="grid grid-cols-2 gap-3 text-sm text-slate-700 dark:text-slate-300">
                                        <div>
                                            <dt className="text-xs text-slate-500 dark:text-slate-400">Konsumsi pakan</dt>
                                            <dd>{perf.total_feed.toLocaleString('id-ID')} kg</dd>
                                        </div>
                                        <div>
                                            <dt className="text-xs text-slate-500 dark:text-slate-400">Bobot rata-rata</dt>
                                            <dd>{perf.average_weight.toFixed(3)} kg</dd>
                                        </div>
                                        <div>
                                            <dt className="text-xs text-slate-500 dark:text-slate-400">FCR</dt>
                                            <dd>{perf.fcr.toFixed(2)}</dd>
                                        </div>
                                        <div>
                                            <dt className="text-xs text-slate-500 dark:text-slate-400">Mortalitas (akumulatif)</dt>
                                            <dd>{perf.mortality.toFixed(2)}%</dd>
                                        </div>
                                    </dl>
                                </DisclosureCard>
                            ))
                        ) : (
                            <p className="px-4 py-8 text-center text-sm text-slate-500">Belum ada catatan performa harian untuk filter ini.</p>
                        )}
                    </div>

                    {/* Table */}
                    <div className="hidden overflow-x-auto xl:block">
                        <table className="w-full text-left border-collapse">
                            <thead>
                                <tr className="border-b border-slate-200 dark:border-white/[0.06] bg-slate-50/50 dark:bg-slate-800/30">
                                    <th className="px-6 py-4 text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                                        Kandang
                                    </th>
                                    <th className="px-6 py-4 text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                                        Tanggal
                                    </th>
                                    <th className="px-6 py-4 text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                                        Konsumsi Pakan
                                    </th>
                                    <th className="px-6 py-4 text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                                        Bobot Badan (Rata-rata)
                                    </th>
                                    <th className="px-6 py-4 text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                                        FCR
                                    </th>
                                    <th className="px-6 py-4 text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                                        Mortalitas (Akumulatif)
                                    </th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100 dark:divide-white/[0.06]">
                                {performances.data.length > 0 ? (
                                    performances.data.map((perf) => (
                                        <tr
                                            key={perf.id}
                                            className="transition-colors hover:bg-slate-50/60 dark:hover:bg-slate-800/20"
                                        >
                                            <td className="px-6 py-4 text-sm font-medium text-slate-900 dark:text-white">
                                                {perf.coop_name}
                                            </td>
                                            <td className="px-6 py-4 text-sm text-slate-700 dark:text-slate-300">
                                                {formatPerformanceDate(perf.date)}
                                            </td>
                                            <td className="px-6 py-4 text-sm text-slate-700 dark:text-slate-300">
                                                <span className="font-semibold text-slate-900 dark:text-white">
                                                    {perf.total_feed.toLocaleString('id-ID')}
                                                </span>{' '}
                                                kg
                                            </td>
                                            <td className="px-6 py-4 text-sm text-slate-700 dark:text-slate-300">
                                                <span className="font-semibold text-slate-900 dark:text-white">
                                                    {perf.average_weight.toFixed(3)}
                                                </span>{' '}
                                                kg
                                            </td>
                                            <td className="px-6 py-4 text-sm">
                                                <span className="inline-flex items-center rounded bg-amber-50 dark:bg-amber-950/40 px-2 py-0.5 text-xs font-bold font-mono text-amber-700 dark:text-amber-400">
                                                    {perf.fcr.toFixed(2)}
                                                </span>
                                            </td>
                                            <td className="px-6 py-4 text-sm">
                                                <span className="inline-flex items-center rounded-full bg-red-50 dark:bg-red-950/40 px-2.5 py-0.5 text-xs font-semibold text-red-700 dark:text-red-400">
                                                    {perf.mortality.toFixed(2)}%
                                                </span>
                                            </td>
                                        </tr>
                                    ))
                                ) : (
                                    <tr>
                                        <td
                                            colSpan={6}
                                            className="px-6 py-10 text-center text-sm text-slate-400 dark:text-slate-500"
                                        >
                                            Belum ada catatan performa harian untuk filter ini.
                                        </td>
                                    </tr>
                                )}
                            </tbody>
                        </table>
                    </div>

                    {/* Pagination */}
                    <Pagination
                        links={performances.links}
                        meta={{
                            from: performances.from,
                            to: performances.to,
                            total: performances.total,
                        }}
                    />
                </div>
            </div>
        </>
    );
}

FcrReport.layout = {
    breadcrumbs: [
        {
            title: 'Laporan Performa & FCR',
            href: '/reports/fcr',
        },
    ],
};
