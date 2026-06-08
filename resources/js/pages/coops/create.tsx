import { Head, Link, useForm } from '@inertiajs/react';
import { index as coopIndex, store as coopStore } from '@/actions/App/Http/Controllers/CoopController';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

export default function CoopsCreate() {
    const { data, setData, post, processing, errors } = useForm({
        node_id: '',
        coop_name: '',
        population: '',
        start_date: '',
    });

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        post(coopStore.url());
    };

    return (
        <>
            <Head title="Tambah Kandang" />

            <div className="mx-auto max-w-2xl px-4 py-8 sm:px-6 lg:px-8">
                <div className="mb-6">
                    <h1 className="text-2xl font-bold tracking-tight text-foreground">Tambah Kandang Baru</h1>
                    <p className="mt-1 text-sm text-muted-foreground">Daftarkan perangkat ESP32 dan detail kandang.</p>
                </div>

                <div className="rounded-xl border border-border bg-card shadow-sm p-6">
                    <form onSubmit={submit} className="space-y-6">
                        <div className="space-y-2">
                            <Label htmlFor="node_id">Node ID (MAC Address ESP32)</Label>
                            <Input
                                id="node_id"
                                value={data.node_id}
                                onChange={(e) => setData('node_id', e.target.value)}
                                placeholder="Contoh: A4:CF:12:8B:3E:01"
                                required
                            />
                            {errors.node_id && <p className="text-sm text-destructive">{errors.node_id}</p>}
                        </div>

                        <div className="space-y-2">
                            <Label htmlFor="coop_name">Nama Kandang</Label>
                            <Input
                                id="coop_name"
                                value={data.coop_name}
                                onChange={(e) => setData('coop_name', e.target.value)}
                                placeholder="Contoh: Kandang Broiler A1"
                                required
                            />
                            {errors.coop_name && <p className="text-sm text-destructive">{errors.coop_name}</p>}
                        </div>

                        <div className="space-y-2">
                            <Label htmlFor="population">Populasi Ayam</Label>
                            <Input
                                id="population"
                                type="number"
                                min="1"
                                value={data.population}
                                onChange={(e) => setData('population', e.target.value)}
                                placeholder="Contoh: 1000"
                                required
                            />
                            {errors.population && <p className="text-sm text-destructive">{errors.population}</p>}
                        </div>

                        <div className="space-y-2">
                            <Label htmlFor="start_date">Tanggal Mulai (Day In)</Label>
                            <Input
                                id="start_date"
                                type="date"
                                value={data.start_date}
                                onChange={(e) => setData('start_date', e.target.value)}
                                required
                            />
                            {errors.start_date && <p className="text-sm text-destructive">{errors.start_date}</p>}
                        </div>

                        <div className="flex items-center justify-end gap-4 pt-4">
                            <Button type="button" variant="outline" asChild>
                                <Link href={coopIndex.url()}>Batal</Link>
                            </Button>
                            <Button type="submit" disabled={processing} className="bg-primary text-primary-foreground hover:bg-primary/90">
                                Simpan Kandang
                            </Button>
                        </div>
                    </form>
                </div>
            </div>
        </>
    );
}

CoopsCreate.layout = {
    breadcrumbs: [
        {
            title: 'Manajemen Kandang',
            href: '/coops',
        },
        {
            title: 'Tambah',
            href: '/coops/create',
        },
    ],
};
