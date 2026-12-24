import { Head, router, useForm } from '@inertiajs/react';
import { Edit, Plus, Sliders, Trash2 } from 'lucide-react';
import { useState } from 'react';
import {
    destroy as fuzzyRuleDestroy,
    index as fuzzyRuleIndex,
    store as fuzzyRuleStore,
    update as fuzzyRuleUpdate,
} from '@/actions/App/Http/Controllers/FuzzyRuleController';
import DebouncedSearch from '@/components/DebouncedSearch';
import { DisclosureCard } from '@/components/disclosure-card';
import Pagination from '@/components/Pagination';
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

interface FuzzyRuleInfo {
    id: number;
    age_phase: number;
    thi_level: number;
    target_feed: number;
    multiplier: number;
    description: string;
}

interface PaginatedFuzzyRules {
    data: FuzzyRuleInfo[];
    links: Array<{ url: string | null; label: string; active: boolean }>;
    from: number;
    to: number;
    total: number;
}

interface Props {
    fuzzyRules: PaginatedFuzzyRules;
    filters: {
        search: string | null;
    };
    success?: string;
}

export default function FuzzyRulesIndex({ fuzzyRules, filters, success }: Props) {
    const [isOpen, setIsOpen] = useState(false);
    const [editRule, setEditRule] = useState<FuzzyRuleInfo | null>(null);

    const { data, setData, post, put, processing, errors, reset, clearErrors } = useForm({
        age_phase: 1,
        thi_level: 1,
        target_feed: 0,
        multiplier: 1.0,
        description: '',
    });

    const handleSearchChange = (value: string) => {
        router.get(
            fuzzyRuleIndex.url(),
            { search: value },
            {
                preserveState: true,
                replace: true,
            }
        );
    };

    const handleCreateOpen = () => {
        reset();
        clearErrors();
        setEditRule(null);
        setIsOpen(true);
    };

    const handleEditOpen = (rule: FuzzyRuleInfo) => {
        clearErrors();
        setEditRule(rule);
        setData({
            age_phase: rule.age_phase,
            thi_level: rule.thi_level,
            target_feed: rule.target_feed,
            multiplier: rule.multiplier,
            description: rule.description,
        });
        setIsOpen(true);
    };

    const handleDelete = (id: number) => {
        if (confirm('Apakah Anda yakin ingin menghapus aturan fuzzy ini?')) {
            router.delete(fuzzyRuleDestroy.url(id), {
                preserveScroll: true,
            });
        }
    };

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();

        if (editRule) {
            put(fuzzyRuleUpdate.url(editRule.id), {
                onSuccess: () => {
                    setIsOpen(false);
                    reset();
                },
            });
        } else {
            post(fuzzyRuleStore.url(), {
                onSuccess: () => {
                    setIsOpen(false);
                    reset();
                },
            });
        }
    };

    // Helper functions for displaying statuses nicely
    const getAgePhaseLabel = (phase: number) => {
        switch (phase) {
            case 1:
                return 'Fase 1 (Starter 1: 1-7 hari)';
            case 2:
                return 'Fase 2 (Starter 2: 8-14 hari)';
            case 3:
                return 'Fase 3 (Finisher 1: 15-21 hari)';
            case 4:
                return 'Fase 4 (Finisher 2: 22-28 hari)';
            case 5:
                return 'Fase 5 (Finisher 3: 29-35 hari)';
            case 6:
                return 'Fase 6 (Finisher 4: >35 hari)';
            default:
                return `Fase ${phase}`;
        }
    };

    const getTHILevelBadge = (level: number) => {
        switch (level) {
            case 1:
                return (
                    <span className="inline-flex items-center rounded-full bg-emerald-50 dark:bg-emerald-950/40 px-2.5 py-0.5 text-xs font-medium text-emerald-700 dark:text-emerald-400 ring-1 ring-inset ring-emerald-600/10 dark:ring-emerald-400/20">
                        Level 1 (Nyaman)
                    </span>
                );
            case 2:
                return (
                    <span className="inline-flex items-center rounded-full bg-amber-50 dark:bg-amber-950/40 px-2.5 py-0.5 text-xs font-medium text-amber-700 dark:text-amber-400 ring-1 ring-inset ring-amber-600/10 dark:ring-amber-400/20">
                        Level 2 (Waspada)
                    </span>
                );
            case 3:
                return (
                    <span className="inline-flex items-center rounded-full bg-orange-50 dark:bg-orange-950/40 px-2.5 py-0.5 text-xs font-medium text-orange-700 dark:text-orange-400 ring-1 ring-inset ring-orange-600/10 dark:ring-orange-400/20">
                        Level 3 (Bahaya)
                    </span>
                );
            case 4:
                return (
                    <span className="inline-flex items-center rounded-full bg-rose-50 dark:bg-rose-950/40 px-2.5 py-0.5 text-xs font-medium text-rose-700 dark:text-rose-400 ring-1 ring-inset ring-rose-600/10 dark:ring-rose-400/20">
                        Level 4 (Sangat Bahaya)
                    </span>
                );
            default:
                return (
                    <span className="inline-flex items-center rounded-full bg-slate-50 dark:bg-slate-900 px-2.5 py-0.5 text-xs font-medium text-slate-700 dark:text-slate-300 ring-1 ring-inset ring-slate-600/10">
                        Level {level}
                    </span>
                );
        }
    };

    const renderActions = (rule: FuzzyRuleInfo) => (
        <div className="flex flex-wrap gap-2 xl:justify-end">
            <Button
                variant="ghost"
                size="sm"
                onClick={() => handleEditOpen(rule)}
                className="text-slate-500 hover:text-sky-600 xl:size-8 dark:text-slate-400 dark:hover:text-sky-400"
            >
                <Edit className="size-4" aria-hidden="true" />
                <span className="xl:sr-only">Edit aturan</span>
            </Button>
            <Button
                variant="ghost"
                size="sm"
                onClick={() => handleDelete(rule.id)}
                className="text-slate-500 hover:text-red-600 xl:size-8 dark:text-slate-400 dark:hover:text-red-400"
            >
                <Trash2 className="size-4" aria-hidden="true" />
                <span className="xl:sr-only">Hapus aturan</span>
            </Button>
        </div>
    );

    return (
        <>
            <Head title="Rule Base Fuzzy" />

            <div className="w-full min-w-0 space-y-6 px-4 py-6 sm:px-8">
                {/* Header */}
                <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                    <div>
                        <h1 className="text-2xl font-bold tracking-tight text-slate-900 dark:text-white flex items-center gap-2">
                            <Sliders className="size-6 shrink-0 text-sky-600 dark:text-sky-400" />
                            Fuzzy Rule Base
                        </h1>
                        <p className="mt-1 text-sm text-slate-500 dark:text-white/40">
                            Kelola aturan referensi. Jadwal pakan memakai parameter model Sugeno yang diekspor dari Colab.
                        </p>
                    </div>
                    <Button
                        onClick={handleCreateOpen}
                        className="bg-sky-600 hover:bg-sky-700 text-white dark:bg-sky-500 dark:hover:bg-sky-600"
                    >
                        <Plus className="mr-2 h-4 w-4" />
                        Tambah Rule
                    </Button>
                </div>

                {success && (
                    <div className="rounded-xl bg-emerald-50 dark:bg-emerald-950/20 border border-emerald-200 dark:border-emerald-800/40 p-4">
                        <p className="text-sm font-medium text-emerald-800 dark:text-emerald-400">{success}</p>
                    </div>
                )}

                {/* Table & Controls Card */}
                <div className="rounded-2xl border border-slate-200/80 bg-white shadow-sm dark:border-white/[0.06] dark:bg-slate-900/80 dark:shadow-none dark:backdrop-blur-xl overflow-hidden">
                    {/* Toolbar */}
                    <div className="border-b border-slate-100 p-4 sm:p-6 dark:border-white/[0.06]">
                        <DebouncedSearch
                            value={filters.search ?? ''}
                            onChange={handleSearchChange}
                            placeholder="Cari deskripsi atau parameter..."
                            className="w-full sm:max-w-xs"
                        />
                    </div>

                    <div className="space-y-2 p-4 sm:px-6 xl:hidden">
                        {fuzzyRules.data.length > 0 ? (
                            fuzzyRules.data.map((rule) => (
                                <DisclosureCard
                                    key={rule.id}
                                    summary={
                                        <div className="space-y-1">
                                            <span className="block text-sm font-semibold text-slate-900 dark:text-white">
                                                {getAgePhaseLabel(rule.age_phase)}
                                            </span>
                                            {getTHILevelBadge(rule.thi_level)}
                                        </div>
                                    }
                                >
                                    <dl className="grid grid-cols-2 gap-3 text-sm text-slate-700 dark:text-slate-300">
                                        <div>
                                            <dt className="text-xs text-slate-500 dark:text-slate-400">Target pakan (base)</dt>
                                            <dd>{rule.target_feed} gram</dd>
                                        </div>
                                        <div>
                                            <dt className="text-xs text-slate-500 dark:text-slate-400">Faktor multiplier</dt>
                                            <dd>x{rule.multiplier.toFixed(2)}</dd>
                                        </div>
                                    </dl>
                                    <p className="text-sm wrap-anywhere text-slate-700 dark:text-slate-300">{rule.description}</p>
                                    {renderActions(rule)}
                                </DisclosureCard>
                            ))
                        ) : (
                            <p className="px-4 py-8 text-center text-sm text-slate-500">Belum ada aturan fuzzy. Silakan tambah baru.</p>
                        )}
                    </div>

                    {/* Table Area */}
                    <div className="hidden overflow-x-auto xl:block">
                        <table className="w-full text-left border-collapse">
                            <thead>
                                <tr className="border-b border-slate-200 dark:border-white/[0.06] bg-slate-50/50 dark:bg-slate-800/30">
                                    <th className="px-6 py-4 text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                                        Fase Umur
                                    </th>
                                    <th className="px-6 py-4 text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                                        Tingkat THI
                                    </th>
                                    <th className="px-6 py-4 text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                                        Target Pakan (Base)
                                    </th>
                                    <th className="px-6 py-4 text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                                        Faktor Multiplier
                                    </th>
                                    <th className="px-6 py-4 text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                                        Deskripsi Aturan
                                    </th>
                                    <th className="px-6 py-4 text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400 text-right">
                                        Aksi
                                    </th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100 dark:divide-white/[0.06]">
                                {fuzzyRules.data.length > 0 ? (
                                    fuzzyRules.data.map((rule) => (
                                        <tr
                                            key={rule.id}
                                            className="transition-colors hover:bg-slate-50/60 dark:hover:bg-slate-800/20"
                                        >
                                            <td className="px-6 py-4 text-sm font-medium text-slate-900 dark:text-white">
                                                {getAgePhaseLabel(rule.age_phase)}
                                            </td>
                                            <td className="px-6 py-4 text-sm">
                                                {getTHILevelBadge(rule.thi_level)}
                                            </td>
                                            <td className="px-6 py-4 text-sm text-slate-700 dark:text-slate-300">
                                                <span className="font-semibold text-slate-950 dark:text-slate-50">
                                                    {rule.target_feed}
                                                </span>{' '}
                                                gram
                                            </td>
                                            <td className="px-6 py-4 text-sm text-slate-700 dark:text-slate-300">
                                                <span className="inline-flex items-center rounded bg-slate-100 dark:bg-slate-800 px-2 py-0.5 text-xs font-bold font-mono text-slate-800 dark:text-slate-200">
                                                    x{rule.multiplier.toFixed(2)}
                                                </span>
                                            </td>
                                            <td className="px-6 py-4 text-sm text-slate-500 dark:text-slate-400 max-w-xs truncate">
                                                {rule.description}
                                            </td>
                                            <td className="px-6 py-4 text-sm text-right">
                                                {renderActions(rule)}
                                            </td>
                                        </tr>
                                    ))
                                ) : (
                                    <tr>
                                        <td
                                            colSpan={6}
                                            className="px-6 py-10 text-center text-sm text-slate-400 dark:text-slate-500"
                                        >
                                            Belum ada aturan fuzzy. Silakan tambah baru.
                                        </td>
                                    </tr>
                                )}
                            </tbody>
                        </table>
                    </div>

                    {/* Pagination */}
                    <Pagination
                        links={fuzzyRules.links}
                        meta={{
                            from: fuzzyRules.from,
                            to: fuzzyRules.to,
                            total: fuzzyRules.total,
                        }}
                    />
                </div>
            </div>

            {/* Create / Edit Modal Dialog */}
            <Dialog
                open={isOpen}
                onOpenChange={(open) => {
                    if (!processing) {
                        setIsOpen(open);
                    }
                }}
            >
                <DialogContent className="border border-slate-200 bg-white sm:max-w-2xl dark:border-white/[0.08] dark:bg-slate-900">
                    <DialogHeader>
                        <DialogTitle className="text-slate-900 dark:text-white text-xl">
                            {editRule ? 'Edit Aturan Fuzzy' : 'Tambah Aturan Fuzzy Baru'}
                        </DialogTitle>
                        <DialogDescription className="text-slate-500 dark:text-white/40">
                            Masukkan parameter aturan fuzzy untuk perhitungan gramatur pakan.
                        </DialogDescription>
                    </DialogHeader>

                    <form onSubmit={handleSubmit} className="flex min-h-0 flex-auto flex-col">
                        <DialogBody className="space-y-4 sm:space-y-6">
                            <div className="grid grid-cols-1 gap-4 sm:gap-6 md:grid-cols-2">
                                {/* Fase Umur (age_phase) */}
                                <div className="space-y-2">
                                    <Label htmlFor="age_phase" className="text-slate-700 dark:text-slate-300 font-medium">
                                        Fase Umur
                                    </Label>
                                    <select
                                        id="age_phase"
                                        value={data.age_phase}
                                        onChange={(e) => setData('age_phase', parseInt(e.target.value))}
                                        className="w-full min-w-0 rounded-xl border border-slate-200 bg-white px-3 py-2 text-base text-slate-700 md:text-sm shadow-xs focus:border-sky-500/50 focus:ring-1 focus:ring-sky-500/30 focus:outline-hidden dark:border-white/[0.08] dark:bg-slate-800 dark:text-white focus:ring-2 focus:ring-sky-500 focus:border-sky-500"
                                    >
                                        <option value={1}>Fase 1 (Starter 1: 1-7 hari)</option>
                                        <option value={2}>Fase 2 (Starter 2: 8-14 hari)</option>
                                        <option value={3}>Fase 3 (Finisher 1: 15-21 hari)</option>
                                        <option value={4}>Fase 4 (Finisher 2: 22-28 hari)</option>
                                        <option value={5}>Fase 5 (Finisher 3: 29-35 hari)</option>
                                        <option value={6}>Fase 6 (Finisher 4: &gt;35 hari)</option>
                                    </select>
                                    {errors.age_phase && <p className="text-xs text-destructive">{errors.age_phase}</p>}
                                </div>

                                {/* Tingkat THI (thi_level) */}
                                <div className="space-y-2">
                                    <Label htmlFor="thi_level" className="text-slate-700 dark:text-slate-300 font-medium">
                                        Tingkat THI
                                    </Label>
                                    <select
                                        id="thi_level"
                                        value={data.thi_level}
                                        onChange={(e) => setData('thi_level', parseInt(e.target.value))}
                                        className="w-full min-w-0 rounded-xl border border-slate-200 bg-white px-3 py-2 text-base text-slate-700 md:text-sm shadow-xs focus:border-sky-500/50 focus:ring-1 focus:ring-sky-500/30 focus:outline-hidden dark:border-white/[0.08] dark:bg-slate-800 dark:text-white focus:ring-2 focus:ring-sky-500 focus:border-sky-500"
                                    >
                                        <option value={1}>Level 1 (Nyaman / Dingin-Normal)</option>
                                        <option value={2}>Level 2 (Waspada / Ringan)</option>
                                        <option value={3}>Level 3 (Bahaya / Sedang)</option>
                                        <option value={4}>Level 4 (Sangat Bahaya / Berat)</option>
                                    </select>
                                    {errors.thi_level && <p className="text-xs text-destructive">{errors.thi_level}</p>}
                                </div>

                                {/* Target Pakan (target_feed) */}
                                <div className="space-y-2">
                                    <Label htmlFor="target_feed" className="text-slate-700 dark:text-slate-300 font-medium">
                                        Target Pakan (Gram)
                                    </Label>
                                    <Input
                                        id="target_feed"
                                        type="number"
                                        min={0}
                                        value={data.target_feed}
                                        onChange={(e) => setData('target_feed', parseInt(e.target.value) || 0)}
                                        placeholder="Contoh: 120"
                                        required
                                        className="bg-white dark:bg-slate-800 dark:border-white/[0.08] dark:text-white focus-visible:ring-sky-500"
                                    />
                                    {errors.target_feed && <p className="text-xs text-destructive">{errors.target_feed}</p>}
                                </div>

                                {/* Multiplier (multiplier) */}
                                <div className="space-y-2">
                                    <Label htmlFor="multiplier" className="text-slate-700 dark:text-slate-300 font-medium">
                                        Faktor Multiplier
                                    </Label>
                                    <Input
                                        id="multiplier"
                                        type="number"
                                        step="0.01"
                                        min={0}
                                        value={data.multiplier}
                                        onChange={(e) => setData('multiplier', parseFloat(e.target.value) || 0)}
                                        placeholder="Contoh: 1.15"
                                        required
                                        className="bg-white dark:bg-slate-800 dark:border-white/[0.08] dark:text-white focus-visible:ring-sky-500"
                                    />
                                    {errors.multiplier && <p className="text-xs text-destructive">{errors.multiplier}</p>}
                                </div>
                            </div>

                            {/* Deskripsi (description) */}
                            <div className="space-y-2">
                                <Label htmlFor="description" className="text-slate-700 dark:text-slate-300 font-medium">
                                    Deskripsi Aturan
                                </Label>
                                <textarea
                                    id="description"
                                    rows={3}
                                    value={data.description}
                                    onChange={(e) => setData('description', e.target.value)}
                                    placeholder="Jelaskan dasar aturan fuzzy ini..."
                                    required
                                    className="w-full min-w-0 rounded-xl border border-slate-200 bg-white px-3 py-2 text-base text-slate-700 md:text-sm shadow-xs focus:border-sky-500/50 focus:ring-1 focus:ring-sky-500/30 focus:outline-hidden dark:border-white/[0.08] dark:bg-slate-800 dark:text-white focus:ring-2 focus:ring-sky-500 focus:border-sky-500"
                                />
                                {errors.description && <p className="text-xs text-destructive">{errors.description}</p>}
                            </div>
                        </DialogBody>
                        <DialogFooter>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => setIsOpen(false)}
                                disabled={processing}
                                className="dark:border-white/[0.08] dark:text-slate-300"
                            >
                                Batal
                            </Button>
                            <Button
                                type="submit"
                                disabled={processing}
                                className="bg-sky-600 hover:bg-sky-700 text-white dark:bg-sky-500 dark:hover:bg-sky-600"
                            >
                                {processing ? 'Menyimpan...' : 'Simpan'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </>
    );
}

FuzzyRulesIndex.layout = {
    breadcrumbs: [
        {
            title: 'Fuzzy Rule Base',
            href: '/fuzzy-rules',
        },
    ],
};
