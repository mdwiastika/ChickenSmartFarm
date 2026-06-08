import { Head, Link, useForm } from '@inertiajs/react';
import { index as coopIndex, update as coopUpdate } from '@/actions/App/Http/Controllers/CoopController';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

interface CoopInfo {
    node_id: string;
    coop_name: string;
    population: number;
    start_date: string;
}

interface Props {
    coop: CoopInfo;
}

export default function CoopsEdit({ coop }: Props) {
    const { data, setData, put, processing, errors } = useForm({
        coop_name: coop.coop_name,
        population: coop.population,
        start_date: coop.start_date,
    });

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        put(coopUpdate.url(coop.node_id));
    };

    return (
        <>
            <Head title="Edit Kandang" />

            <div className="mx-auto max-w-2xl px-4 py-8 sm:px-6 lg:px-8">
                <div className="mb-6">
                    <h1 className="text-2xl font-bold tracking-tight text-foreground">Edit Data Kandang</h1>
                    <p className="mt-1 text-sm text-muted-foreground">Perbarui informasi untuk kandang {coop.node_id}.</p>
                </div>

                <div className="rounded-xl border border-border bg-card shadow-sm p-6">
                    <form onSubmit={submit} className="space-y-6">
                        <div className="space-y-2">
                            <Label htmlFor="node_id">Node ID (MAC Address ESP32)</Label>
                            <Input
                                id="node_id"
                                value={coop.node_id}
                                disabled
                                className="bg-muted text-muted-foreground"
                            />
                            <p className="text-xs text-muted-foreground">Node ID adalah primary key dan tidak dapat diubah.</p>
                        </div>

                        <div className="space-y-2">
                            <Label htmlFor="coop_name">Nama Kandang</Label>
                            <Input
                                id="coop_name"
                                value={data.coop_name}
                                onChange={(e) => setData('coop_name', e.target.value)}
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
                                onChange={(e) => setData('population', Number(e.target.value))}
                                required
                            />
                            {errors.population && <p className="text-sm text-destructive">{errors.population}</p>}
                        </div>

                        <div className="space-y-2">
                            <Label htmlFor="start_date">Tanggal Mulai (Day In)</Label>
                            <Input
                                id="start_date"
                                type="date"
                                value={data.start_date.split('T')[0]} // Ensure format works with date input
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
                                Perbarui Kandang
                            </Button>
                        </div>
                    </form>
                </div>
            </div>
        </>
    );
}

CoopsEdit.layout = {
    breadcrumbs: [
        {
            title: 'Manajemen Kandang',
            href: '/coops',
        },
        {
            title: 'Edit Kandang',
            href: '#',
        },
    ],
};
