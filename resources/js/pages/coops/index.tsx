import { Head, Link } from '@inertiajs/react';
import { router } from '@inertiajs/react';
import { Plus, Edit, Trash2 } from 'lucide-react';
import { create as coopCreate, edit as coopEdit, destroy as coopDestroy } from '@/actions/App/Http/Controllers/CoopController';
import { Button } from '@/components/ui/button';

interface CoopInfo {
    node_id: string;
    coop_name: string;
    population: number;
    start_date: string;
}

interface Props {
    coops: CoopInfo[];
    success?: string;
}

export default function CoopsIndex({ coops, success }: Props) {
    const handleDelete = (id: string) => {
        if (confirm('Apakah Anda yakin ingin menghapus kandang ini? Data terkait akan ikut terhapus.')) {
            router.delete(coopDestroy.url(id));
        }
    };

    return (
        <>
            <Head title="Manajemen Kandang" />

            <div className="mx-auto max-w-7xl px-4 py-8 sm:px-6 lg:px-8">
                <div className="flex items-center justify-between mb-6">
                    <div>
                        <h1 className="text-2xl font-bold tracking-tight text-foreground">Daftar Kandang</h1>
                        <p className="mt-1 text-sm text-muted-foreground">Kelola data perangkat ESP32 dan kandang ayam Anda.</p>
                    </div>
                    <Button asChild className="bg-primary hover:bg-primary/90 text-primary-foreground">
                        <Link href={coopCreate.url()}>
                            <Plus className="mr-2 h-4 w-4" />
                            Tambah Kandang
                        </Link>
                    </Button>
                </div>

                {success && (
                    <div className="mb-4 rounded-md bg-emerald-50 p-4 dark:bg-emerald-900/30 border border-emerald-200 dark:border-emerald-800">
                        <p className="text-sm font-medium text-emerald-800 dark:text-emerald-400">{success}</p>
                    </div>
                )}

                <div className="overflow-hidden rounded-xl border border-border bg-card shadow-sm">
                    <table className="min-w-full divide-y divide-border">
                        <thead className="bg-muted/50">
                            <tr>
                                <th scope="col" className="px-6 py-3 text-left text-xs font-medium uppercase tracking-wider text-muted-foreground">Nama Kandang</th>
                                <th scope="col" className="px-6 py-3 text-left text-xs font-medium uppercase tracking-wider text-muted-foreground">Node ID (MAC)</th>
                                <th scope="col" className="px-6 py-3 text-left text-xs font-medium uppercase tracking-wider text-muted-foreground">Populasi</th>
                                <th scope="col" className="px-6 py-3 text-left text-xs font-medium uppercase tracking-wider text-muted-foreground">Tanggal Mulai</th>
                                <th scope="col" className="px-6 py-3 text-right text-xs font-medium uppercase tracking-wider text-muted-foreground">Aksi</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-border bg-card">
                            {coops.length > 0 ? (
                                coops.map((coop) => (
                                    <tr key={coop.node_id} className="transition-colors hover:bg-muted/50">
                                        <td className="whitespace-nowrap px-6 py-4 text-sm font-medium text-foreground">{coop.coop_name}</td>
                                        <td className="whitespace-nowrap px-6 py-4 text-sm font-mono text-muted-foreground">{coop.node_id}</td>
                                        <td className="whitespace-nowrap px-6 py-4 text-sm text-foreground">{coop.population.toLocaleString('id-ID')} ekor</td>
                                        <td className="whitespace-nowrap px-6 py-4 text-sm text-foreground">{new Date(coop.start_date).toLocaleDateString('id-ID')}</td>
                                        <td className="whitespace-nowrap px-6 py-4 text-right text-sm font-medium">
                                            <div className="flex justify-end gap-3">
                                                <Link href={coopEdit.url(coop.node_id)} className="text-indigo-600 hover:text-indigo-900 dark:text-indigo-400 dark:hover:text-indigo-300">
                                                    <Edit className="h-4 w-4" />
                                                </Link>
                                                <button onClick={() => handleDelete(coop.node_id)} className="text-red-600 hover:text-red-900 dark:text-red-400 dark:hover:text-red-300">
                                                    <Trash2 className="h-4 w-4" />
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                ))
                            ) : (
                                <tr>
                                    <td colSpan={5} className="px-6 py-8 text-center text-sm text-muted-foreground">
                                        Belum ada data kandang. Silakan tambah baru.
                                    </td>
                                </tr>
                            )}
                        </tbody>
                    </table>
                </div>
            </div>
        </>
    );
}

CoopsIndex.layout = {
    breadcrumbs: [
        {
            title: 'Manajemen Kandang',
            href: '/coops',
        },
    ],
};
