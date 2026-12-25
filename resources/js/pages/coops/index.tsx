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
import { Head, router, useForm, usePoll } from '@inertiajs/react';
import { Edit, Plus, Settings2, Trash2 } from 'lucide-react';
import {
    destroy as coopDestroy,
    firmware as coopFirmware,
    index as coopIndex,
    store as coopStore,
    update as coopUpdate,
    uploadFirmware as coopUploadFirmware,
} from '@/actions/App/Http/Controllers/CoopController';
import DebouncedSearch from '@/components/DebouncedSearch';
import { DisclosureCard } from '@/components/disclosure-card';
import Pagination from '@/components/Pagination';
import { useEffect, useId, useRef, useState } from 'react';

interface CoopInfo {
    node_id: string;
    coop_name: string;
    population: number;
    start_date: string;
    feeding_times: string[];
    daily_target: { grams_per_bird: string; total_grams: string } | null;
    tare_url: string | null;
    device_settings_url: string | null;
    device_settings: DeviceSettings | null;
    supports_close_lead_ranges: boolean;
    device_settings_online: boolean;
    latest_settings_command: CommandStatus | null;
    is_esp32: boolean;
    firmware_version: number | null;
    last_firmware_version: number | null;
    firmware_release: number | null;
    firmware_release_version: number | null;
    latest_firmware_command: CommandStatus | null;
    latest_command: {
        id: number;
        operation: 'feed' | 'tare';
        target_grams: number;
        display_status: string;
        result: {
            actual_grams: number | null;
            reason?: string | null;
            measurement_error?: string;
        } | null;
    } | null;
}

interface DeviceSettings {
    servo_open_deg: number;
    servo_closed_deg: number;
    close_lead_grams: number;
    close_lead_ranges?: { min_grams: number; lead_grams: number }[];
    tolerance_grams: number;
    max_open_seconds: number;
}

interface CommandStatus {
    id: number;
    display_status: string;
    result: { reason?: string | null } | null;
}

interface PaginatedCoops {
    data: CoopInfo[];
    links: Array<{ url: string | null; label: string; active: boolean }>;
    from: number;
    to: number;
    total: number;
}

interface Props {
    coops: PaginatedCoops;
    feedingTimezone: string;
    filters: {
        search: string | null;
    };
    success?: string;
}

function CoopFeedingDetails({ coop }: { coop: CoopInfo }) {
    const command = coop.latest_command;

    return (
        <div className="space-y-1 wrap-anywhere">
            <div>{coop.feeding_times.length ? coop.feeding_times.join(' · ') : 'Jadwal belum aktif'}</div>
            {coop.daily_target && (
                <div className="text-xs text-muted-foreground">
                    Patokan hari ini {Number(coop.daily_target.grams_per_bird).toLocaleString('id-ID')} g/ekor
                    {' · '}{Number(coop.daily_target.total_grams).toLocaleString('id-ID')} g/kandang
                </div>
            )}
            {command && (
                <div className="text-xs text-muted-foreground">
                    {command.operation === 'tare'
                        ? `Kalibrasi nol #${command.id}`
                        : `Perintah #${command.id} · ${command.target_grams.toLocaleString('id-ID')} g`}
                    {' · '}{commandStatus[command.display_status] ?? command.display_status}
                    {command.operation === 'tare' && command.display_status === 'completed' && ' · Titik nol tersimpan'}
                    {command.display_status !== 'completed' && command.result?.reason && (
                        <> · {commandReason[command.result.reason] ?? command.result.reason}</>
                    )}
                    {command.result?.measurement_error === 'end_weight_above_start' && (
                        <> · Hasil timbang tidak valid. Berat akhir melebihi berat awal.</>
                    )}
                    {command.result?.actual_grams != null && (
                        <> · Keluar {command.result.actual_grams.toLocaleString('id-ID')} g</>
                    )}
                </div>
            )}
        </div>
    );
}

const pendingStatuses = ['queued', 'dispatching', 'sent', 'accepted'];

const deviceFields = [
    { key: 'servo_open_deg', label: 'Sudut buka (°)', min: 5, max: 180 },
    { key: 'servo_closed_deg', label: 'Sudut tutup (°)', min: 0, max: 175 },
    { key: 'close_lead_grams', label: 'Kompensasi tutup tetap (g)', min: 0, max: 30 },
    { key: 'tolerance_grams', label: 'Toleransi target (g)', min: 1, max: 10 },
    { key: 'max_open_seconds', label: 'Batas waktu buka (detik)', min: 5, max: 60 },
] as const;

function DeviceSettingsStatus({ command }: { command: CommandStatus | null }) {
    if (!command) {
        return null;
    }

    const status = command.display_status === 'completed'
        ? 'Setelan tersimpan di ESP32'
        : (commandStatus[command.display_status] ?? command.display_status);
    const reason = command.result?.reason;

    return (
        <p role="status" className="text-xs wrap-anywhere text-muted-foreground">
            {`Setelan #${command.id} · ${status}`}
            {command.display_status !== 'completed' && reason && ` · ${commandReason[reason] ?? reason}`}
        </p>
    );
}

function FirmwareStatus({ coop }: { coop: CoopInfo }) {
    const command = coop.latest_firmware_command;

    if (!command && coop.firmware_version === null) {
        return null;
    }

    return (
        <p role="status" className="text-xs wrap-anywhere text-muted-foreground">
            {coop.firmware_version !== null && `Firmware v${coop.firmware_version}`}
            {command && (
                <>
                    {coop.firmware_version !== null && ' · '}
                    {`Update #${command.id} · ${commandStatus[command.display_status] ?? command.display_status}`}
                    {command.display_status !== 'completed' && command.result?.reason && (
                        <> · {commandReason[command.result.reason] ?? command.result.reason}</>
                    )}
                </>
            )}
        </p>
    );
}

function FirmwareDialog({ coop, onClose }: { coop: CoopInfo; onClose: () => void }) {
    const uploadFormId = useId();
    const form = useForm({ version: coop.firmware_release ?? 0 });
    const nextVersion = Math.min(2147483647, Math.max(1, coop.last_firmware_version ?? 0, coop.firmware_release ?? 0, coop.firmware_release_version ?? 0) + 1);
    const uploadForm = useForm<{ version: string; firmware: File | null }>({ version: String(nextVersion), firmware: null });
    const fileInput = useRef<HTMLInputElement>(null);
    const pending = pendingStatuses.includes(coop.latest_firmware_command?.display_status ?? '');
    const ready = !pending && coop.firmware_version !== null && form.data.version > coop.firmware_version;
    const processing = form.processing || uploadForm.processing;

    function install() {
        if (ready && !processing) {
            form.post(coopFirmware.url(coop.node_id), { preserveScroll: true, onSuccess: onClose });
        }
    }

    function upload(event: React.FormEvent<HTMLFormElement>) {
        event.preventDefault();

        if (uploadForm.data.firmware && !processing) {
            uploadForm.post(coopUploadFirmware.url(coop.node_id), {
                preserveScroll: true,
                forceFormData: true,
                onSuccess: () => {
                    uploadForm.reset('firmware');

                    if (fileInput.current) {
                        fileInput.current.value = '';
                    }
                },
            });
        }
    }

    return (
        <Dialog open onOpenChange={(open) => {
            if (!open && !processing) {
                onClose();
            }
        }}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Update firmware {coop.coop_name}</DialogTitle>
                    <DialogDescription>ESP32 akan restart setelah memasang firmware. Pastikan daya dan Wi-Fi tetap tersambung.</DialogDescription>
                </DialogHeader>
                <DialogBody className="space-y-4">
                    <div className="space-y-1 text-sm">
                        <FirmwareStatus coop={coop} />
                        {coop.firmware_version === null && <p>Tunggu ESP32 online dengan firmware yang mendukung OTA.</p>}
                        {coop.firmware_release !== null ? (
                            <p className="font-medium">Rilis di server v{coop.firmware_release}</p>
                        ) : (
                            <p>{coop.firmware_release_version === null ? 'Belum ada rilis yang tersedia untuk perangkat ini.' : `Rilis v${coop.firmware_release_version} terdaftar. Periksa ketersediaan file dan konfigurasi IoT.`}</p>
                        )}
                    </div>

                    <form id={uploadFormId} className="grid min-w-0 gap-3 rounded-lg border p-3" onSubmit={upload}>
                        <p className="text-sm font-medium">Upload rilis baru</p>
                        <div className="space-y-1.5">
                            <Label htmlFor="firmware-upload-version">Versi firmware</Label>
                            <Input
                                id="firmware-upload-version"
                                type="number"
                                inputMode="numeric"
                                min={1}
                                max={2147483647}
                                step={1}
                                required
                                value={uploadForm.data.version}
                                disabled={processing}
                                aria-invalid={Boolean(uploadForm.errors.version)}
                                onChange={(event) => uploadForm.setData('version', event.target.value)}
                            />
                            <p className="text-xs text-muted-foreground">Samakan dengan FIRMWARE_VERSION saat build di PlatformIO.</p>
                            {uploadForm.errors.version && <p role="alert" className="text-xs text-destructive">{uploadForm.errors.version}</p>}
                        </div>
                        <div className="min-w-0 space-y-1.5">
                            <Label htmlFor="firmware-file">File firmware.bin</Label>
                            <Input
                                ref={fileInput}
                                id="firmware-file"
                                type="file"
                                accept=".bin"
                                required
                                disabled={processing}
                                aria-invalid={Boolean(uploadForm.errors.firmware)}
                                onChange={(event) => uploadForm.setData('firmware', event.target.files?.[0] ?? null)}
                            />
                            <p className="text-xs text-muted-foreground">Maksimal 1,25 MiB. Rilis ini hanya untuk Node ID {coop.node_id}.</p>
                            {uploadForm.errors.firmware && <p role="alert" className="text-xs text-destructive">{uploadForm.errors.firmware}</p>}
                        </div>
                        {uploadForm.progress && (
                            <progress aria-label="Progres upload firmware" className="h-2 w-full" max={100} value={uploadForm.progress.percentage ?? 0} />
                        )}
                    </form>
                    {form.errors.version && <p role="alert" className="text-sm text-destructive">{form.errors.version}</p>}
                </DialogBody>
                <DialogFooter>
                    <Button className="hidden sm:inline-flex" type="button" variant="outline" onClick={onClose} disabled={processing}>Tutup</Button>
                    <Button type="submit" form={uploadFormId} variant="outline" disabled={!uploadForm.data.firmware || processing}>
                        {uploadForm.processing ? 'Mengunggah…' : 'Upload firmware'}
                    </Button>
                    <Button type="button" onClick={install} disabled={!ready || processing}>
                        {form.processing ? 'Mengirim…' : 'Pasang firmware'}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

const suggestedRanges = [
    { min_grams: 1000, lead_grams: 17 },
    { min_grams: 2501, lead_grams: 21 },
    { min_grams: 3500, lead_grams: 25 },
    { min_grams: 5000, lead_grams: 25 },
];

function rangeInputs(ranges: typeof suggestedRanges) {
    return ranges.map((row) => ({ min_grams: String(row.min_grams), lead_grams: String(row.lead_grams) }));
}

function DeviceSettingsDialog({ coop, onClose }: { coop: CoopInfo; onClose: () => void }) {
    const active = coop.device_settings;
    const form = useForm({
        servo_open_deg: String(active?.servo_open_deg ?? ''),
        servo_closed_deg: String(active?.servo_closed_deg ?? ''),
        close_lead_grams: String(active?.close_lead_grams ?? ''),
        close_lead_ranges: rangeInputs(active?.close_lead_ranges ?? []),
        tolerance_grams: String(active?.tolerance_grams ?? ''),
        max_open_seconds: String(active?.max_open_seconds ?? ''),
        hopper_empty: false,
    });
    const pending = pendingStatuses.includes(coop.latest_settings_command?.display_status ?? '');
    const available = active !== null && coop.device_settings_online;
    const closedAngleChanged = active !== null && Number(form.data.servo_closed_deg) !== active.servo_closed_deg;
    const requestError = (form.errors as typeof form.errors & { settings?: string }).settings ?? form.errors.hopper_empty;
    const ranges = form.data.close_lead_ranges;
    const lastMinimum = Number(ranges.at(-1)?.min_grams ?? 0);

    function updateRange(index: number, key: 'min_grams' | 'lead_grams', value: string) {
        form.setData('close_lead_ranges', ranges.map((row, i) => i === index ? { ...row, [key]: value } : row));
        form.clearErrors('close_lead_ranges', `close_lead_ranges.${index}.${key}`);
    }

    function submit(event: React.FormEvent<HTMLFormElement>) {
        event.preventDefault();

        if (!coop.device_settings_url || !available || pending) {
            return;
        }

        form.post(coop.device_settings_url, { preserveScroll: true, onSuccess: onClose });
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
                    <DialogTitle>Setelan aktuator {coop.coop_name}</DialogTitle>
                    <DialogDescription>
                        Sudut buka dipakai pada sesi berikutnya. Kompensasi memulai penutupan sebelum target tercapai.
                    </DialogDescription>
                </DialogHeader>
                <form className="flex min-h-0 flex-auto flex-col" onSubmit={submit}>
                    <DialogBody className="space-y-4">
                        {!available && (
                            <p role="status" className="text-sm text-muted-foreground">
                                {active ? 'Tunggu ESP32 kembali online untuk mengirim setelan.' : 'Tunggu ESP32 melaporkan setelannya setelah firmware terbaru dipasang.'}
                            </p>
                        )}
                        <DeviceSettingsStatus command={coop.latest_settings_command} />
                        {active && (
                            <>
                                <fieldset disabled={!available || pending || form.processing} className="grid min-w-0 grid-cols-1 gap-3 sm:grid-cols-2">
                                    {deviceFields.map(({ key, label, min, max }) => (
                                        <div key={key} className="space-y-1.5">
                                            <Label htmlFor={key}>{label}</Label>
                                            <Input
                                                id={key}
                                                type="number"
                                                inputMode="numeric"
                                                min={min}
                                                max={max}
                                                step="1"
                                                required
                                                value={form.data[key]}
                                                aria-invalid={Boolean(form.errors[key])}
                                                onChange={(event) => form.setData(key, event.target.value)}
                                            />
                                            {form.errors[key] && <p role="alert" className="text-xs text-destructive">{form.errors[key]}</p>}
                                        </div>
                                    ))}
                                </fieldset>
                                {coop.supports_close_lead_ranges ? (
                                    <fieldset className="min-w-0 space-y-3 border-t pt-4" disabled={!available || pending || form.processing}>
                                        <Label className="flex items-center gap-2">
                                            <input
                                                type="checkbox"
                                                className="size-4 shrink-0"
                                                checked={ranges.length > 0}
                                                onChange={(event) => {
                                                    form.clearErrors();
                                                    form.setData('close_lead_ranges', event.target.checked
                                                        ? rangeInputs(active.close_lead_ranges ?? suggestedRanges)
                                                        : []);
                                                }}
                                            />
                                            Kompensasi tutup berdasarkan berat
                                        </Label>
                                        {ranges.length > 0 && (
                                            <>
                                                <p className="text-xs text-muted-foreground">
                                                    ESP32 menimbang isi hopper sebelum membuka katup dan membulatkan ke gram terdekat.
                                                    Di bawah batas pertama, kompensasi tetap berlaku. Batas terakhir berlaku sampai 10 kg.
                                                </p>
                                                {ranges.map((range, index) => {
                                                    const minimum = Number(range.min_grams);
                                                    const maximum = index + 1 < ranges.length ? Number(ranges[index + 1].min_grams) - 1 : 10000;
                                                    const startError = form.errors[`close_lead_ranges.${index}.min_grams`];
                                                    const leadError = form.errors[`close_lead_ranges.${index}.lead_grams`];

                                                    return (
                                                        <div key={index} className="space-y-2 rounded-lg border p-3">
                                                            <div className="flex items-center justify-between gap-2">
                                                                <span className="text-sm font-medium">
                                                                    {range.min_grams !== '' && minimum >= 0 && maximum >= minimum
                                                                        ? `${(minimum / 1000).toLocaleString('id-ID')}–${(maximum / 1000).toLocaleString('id-ID')} kg`
                                                                        : 'Periksa batas berat'}
                                                                </span>
                                                                <Button
                                                                    type="button"
                                                                    size="sm"
                                                                    variant="ghost"
                                                                    aria-label={`Hapus rentang ${index + 1}`}
                                                                    onClick={() => {
                                                                        form.clearErrors();
                                                                        form.setData('close_lead_ranges', ranges.filter((_, i) => i !== index));
                                                                    }}
                                                                >
                                                                    Hapus
                                                                </Button>
                                                            </div>
                                                            <div className="grid grid-cols-2 gap-3">
                                                                <div className="min-w-0 space-y-1.5">
                                                                    <Label htmlFor={`min-grams-${index}`}>Mulai (g)</Label>
                                                                    <Input
                                                                        id={`min-grams-${index}`}
                                                                        type="number" inputMode="numeric" step="1" required
                                                                        min={index === 0 ? 0 : Number(ranges[index - 1].min_grams) + 1}
                                                                        max={9999}
                                                                        value={range.min_grams}
                                                                        aria-invalid={Boolean(startError)}
                                                                        onChange={(event) => updateRange(index, 'min_grams', event.target.value)}
                                                                    />
                                                                </div>
                                                                <div className="min-w-0 space-y-1.5">
                                                                    <Label htmlFor={`lead-grams-${index}`}>Kompensasi (g)</Label>
                                                                    <Input
                                                                        id={`lead-grams-${index}`}
                                                                        type="number" inputMode="numeric" step="1" required min={0} max={30}
                                                                        value={range.lead_grams}
                                                                        aria-invalid={Boolean(leadError)}
                                                                        onChange={(event) => updateRange(index, 'lead_grams', event.target.value)}
                                                                    />
                                                                </div>
                                                            </div>
                                                            {(startError || leadError) && <p role="alert" className="text-xs text-destructive">{startError ?? leadError}</p>}
                                                        </div>
                                                    );
                                                })}
                                                <Button
                                                    type="button"
                                                    variant="outline"
                                                    className="w-full"
                                                    disabled={ranges.length >= 8 || lastMinimum >= 9999}
                                                    onClick={() => form.setData('close_lead_ranges', [...ranges, {
                                                        min_grams: String(Math.min(9999, lastMinimum + 1000)),
                                                        lead_grams: ranges[ranges.length - 1].lead_grams,
                                                    }])}
                                                >
                                                    <Plus /> Tambah rentang
                                                </Button>
                                                <p className="text-xs text-muted-foreground">
                                                    Maksimal 8 rentang. Uji saran 21 g untuk 2,501–3,499 kg dan 25 g untuk 5–10 kg sebelum mengandalkannya.
                                                </p>
                                            </>
                                        )}
                                        {form.errors.close_lead_ranges && <p role="alert" className="text-xs text-destructive">{form.errors.close_lead_ranges}</p>}
                                    </fieldset>
                                ) : (
                                    <p className="text-xs text-muted-foreground">
                                        Kompensasi berdasarkan berat tersedia setelah ESP32 melaporkan setelan firmware v6 atau lebih baru.
                                    </p>
                                )}
                                {closedAngleChanged && (
                                    <Label className="items-start">
                                        <input
                                            type="checkbox"
                                            checked={form.data.hopper_empty}
                                            onChange={(event) => form.setData('hopper_empty', event.target.checked)}
                                            disabled={!available || pending || form.processing}
                                            required
                                        />
                                        Hopper sudah kosong dan jalur gerak katup bebas.
                                    </Label>
                                )}
                                {requestError && <p role="alert" className="text-sm text-destructive">{requestError}</p>}
                            </>
                        )}
                    </DialogBody>
                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={onClose} disabled={form.processing}>Tutup</Button>
                        {active && (
                            <Button type="submit" disabled={!available || pending || form.processing || (closedAngleChanged && !form.data.hopper_empty)}>
                                {form.processing ? 'Mengirim…' : 'Kirim ke ESP32'}
                            </Button>
                        )}
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

const coopDateFormat = new Intl.DateTimeFormat('id-ID', {
    day: 'numeric', month: 'long', year: 'numeric', timeZone: 'UTC',
});

export default function CoopsIndex({ coops, feedingTimezone, filters, success }: Props) {
    const [isOpen, setIsOpen] = useState(false);
    const [editCoop, setEditCoop] = useState<CoopInfo | null>(null);
    const [tareCoop, setTareCoop] = useState<CoopInfo | null>(null);
    const [settingsNodeId, setSettingsNodeId] = useState<string | null>(null);
    const [firmwareNodeId, setFirmwareNodeId] = useState<string | null>(null);
    const tareForm = useForm({ hopper_empty: false });
    const settingsCoop = coops.data.find(({ node_id }) => node_id === settingsNodeId);
    const firmwareCoop = coops.data.find(({ node_id }) => node_id === firmwareNodeId);

    const { data, setData, post, put, processing, errors, reset, clearErrors } = useForm({
        node_id: '',
        coop_name: '',
        population: 0,
        start_date: '',
        feeding_times: [] as string[],
    });

    usePoll(30_000, { only: ['coops'] });
    const maintenancePending = coops.data.some(({ latest_command, latest_settings_command, latest_firmware_command }) =>
        (latest_command?.operation === 'tare' && pendingStatuses.includes(latest_command.display_status))
        || pendingStatuses.includes(latest_settings_command?.display_status ?? '')
        || pendingStatuses.includes(latest_firmware_command?.display_status ?? ''),
    );
    useEffect(() => {
        if (!maintenancePending && settingsNodeId === null && firmwareNodeId === null) {
            return;
        }

        const poll = router.poll(2500, { only: ['coops'] });

        return () => poll.destroy();
    }, [maintenancePending, settingsNodeId, firmwareNodeId]);

    function submitTare(event: React.FormEvent) {
        event.preventDefault();

        if (tareCoop?.tare_url) {
            tareForm.post(tareCoop.tare_url, {
                preserveScroll: true,
                onSuccess: () => setTareCoop(null),
            });
        }
    }

    const handleDelete = (id: string) => {
        if (confirm('Apakah Anda yakin ingin menghapus kandang ini? Data terkait akan ikut terhapus.')) {
            router.delete(coopDestroy.url(id), {
                preserveScroll: true,
            });
        }
    };

    const handleSearchChange = (value: string) => {
        router.get(
            coopIndex.url(),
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
        setEditCoop(null);
        setIsOpen(true);
    };

    const handleEditOpen = (coop: CoopInfo) => {
        clearErrors();
        setEditCoop(coop);
        // Format date string to YYYY-MM-DD for date input
        const dateOnly = coop.start_date ? coop.start_date.split('T')[0] : '';
        setData({
            node_id: coop.node_id,
            coop_name: coop.coop_name,
            population: coop.population,
            start_date: dateOnly,
            feeding_times: coop.feeding_times,
        });
        setIsOpen(true);
    };

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();

        if (editCoop) {
            put(coopUpdate.url(editCoop.node_id), {
                onSuccess: () => {
                    setIsOpen(false);
                    reset();
                },
            });
        } else {
            post(coopStore.url(), {
                onSuccess: () => {
                    setIsOpen(false);
                    reset();
                },
            });
        }
    };

    const renderActions = (coop: CoopInfo) => (
        <div className="flex flex-wrap items-center gap-2 xl:justify-end">
            {coop.device_settings_url && (
                <Button type="button" size="sm" variant="outline" onClick={() => setSettingsNodeId(coop.node_id)}>
                    <Settings2 className="size-4" />
                    Setelan alat
                </Button>
            )}
            {coop.tare_url && (
                <Button type="button" size="sm" variant="outline" onClick={() => {
                    tareForm.reset();
                    tareForm.clearErrors();
                    setTareCoop(coop);
                }}>
                    Kalibrasi nol
                </Button>
            )}
            {coop.is_esp32 && (
                <Button type="button" size="sm" variant="outline" onClick={() => setFirmwareNodeId(coop.node_id)}>
                    Update firmware
                </Button>
            )}
            <Button
                type="button"
                variant="ghost"
                size="icon"
                aria-label={`Ubah ${coop.coop_name}`}
                onClick={() => handleEditOpen(coop)}
                className="h-8 w-8 text-slate-500 hover:text-sky-600 dark:text-slate-400 dark:hover:text-sky-400"
            >
                <Edit className="h-4 w-4" />
            </Button>
            <Button
                type="button"
                variant="ghost"
                size="icon"
                aria-label={`Hapus ${coop.coop_name}`}
                onClick={() => handleDelete(coop.node_id)}
                className="h-8 w-8 text-slate-500 hover:text-red-600 dark:text-slate-400 dark:hover:text-red-400"
            >
                <Trash2 className="h-4 w-4" />
            </Button>
        </div>
    );

    return (
        <>
            <Head title="Manajemen Kandang" />

            <div className="w-full min-w-0 space-y-6 px-4 py-6 sm:px-6 lg:px-8">
                {/* Header */}
                <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                    <div>
                        <h1 className="text-2xl font-bold tracking-tight text-slate-900 dark:text-white">
                            Manajemen Kandang
                        </h1>
                        <p className="mt-1 text-sm text-slate-500 dark:text-white/40">
                            Kelola data perangkat ESP32 dan kandang ayam Anda secara real-time.
                        </p>
                    </div>
                    <Button
                        onClick={handleCreateOpen}
                        className="bg-sky-600 hover:bg-sky-700 text-white dark:bg-sky-500 dark:hover:bg-sky-600"
                    >
                        <Plus className="mr-2 h-4 w-4" />
                        Tambah Kandang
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
                    <div className="flex flex-col items-center justify-between gap-4 border-b border-slate-100 p-4 sm:flex-row sm:p-6 dark:border-white/[0.06]">
                        <DebouncedSearch
                            value={filters.search ?? ''}
                            onChange={handleSearchChange}
                            placeholder="Cari nama kandang atau Node ID..."
                            className="w-full sm:max-w-xs"
                        />
                    </div>

                    <div className="grid grid-cols-1 gap-3 p-4 sm:grid-cols-2 xl:hidden">
                        {coops.data.length === 0 && <p className="py-6 text-center text-sm text-muted-foreground sm:col-span-2">Belum ada data kandang. Silakan tambah baru.</p>}
                        {coops.data.map((coop) => (
                            <DisclosureCard key={coop.node_id} summary={
                                <>
                                    <div className="text-sm font-semibold wrap-anywhere">{coop.coop_name}</div>
                                    <div className="text-xs text-muted-foreground">{coop.population.toLocaleString('id-ID')} ekor</div>
                                </>
                            }>
                                <dl className="grid grid-cols-2 gap-3 text-sm">
                                    <div className="min-w-0">
                                        <dt className="text-xs text-muted-foreground">Node ID ESP32</dt>
                                        <dd className="font-mono text-xs wrap-anywhere">{coop.node_id}</dd>
                                    </div>
                                    <div>
                                        <dt className="text-xs text-muted-foreground">Tanggal Mulai</dt>
                                        <dd>{coopDateFormat.format(new Date(coop.start_date))}</dd>
                                    </div>
                                    <div className="col-span-2">
                                        <dt className="text-xs text-muted-foreground">Jadwal dan Target Pakan</dt>
                                        <dd className="space-y-1">
                                            <CoopFeedingDetails coop={coop} />
                                            <DeviceSettingsStatus command={coop.latest_settings_command} />
                                            <FirmwareStatus coop={coop} />
                                        </dd>
                                    </div>
                                </dl>
                                {renderActions(coop)}
                            </DisclosureCard>
                        ))}
                    </div>

                    <div className="hidden overflow-x-auto xl:block">
                        <table className="w-full text-left border-collapse">
                            <thead>
                                <tr className="border-b border-slate-200 dark:border-white/[0.06] bg-slate-50/50 dark:bg-slate-800/30">
                                    <th className="px-6 py-4 text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                                        Nama Kandang
                                    </th>
                                    <th className="px-6 py-4 text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                                        Node ID ESP32
                                    </th>
                                    <th className="px-6 py-4 text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                                        Populasi
                                    </th>
                                    <th className="px-6 py-4 text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                                        Tanggal Mulai
                                    </th>
                                    <th className="px-6 py-4 text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                                        Jadwal dan Target Pakan
                                    </th>
                                    <th className="px-6 py-4 text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400 text-right">
                                        Aksi
                                    </th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100 dark:divide-white/[0.06]">
                                {coops.data.length > 0 ? (
                                    coops.data.map((coop) => (
                                        <tr
                                            key={coop.node_id}
                                            className="transition-colors hover:bg-slate-50/60 dark:hover:bg-slate-800/20"
                                        >
                                            <td className="px-6 py-4 text-sm font-medium wrap-anywhere text-slate-900 dark:text-white">
                                                {coop.coop_name}
                                            </td>
                                            <td className="px-6 py-4 text-sm font-mono text-slate-500 dark:text-slate-400">
                                                <span className="inline-flex items-center rounded-lg bg-slate-100 dark:bg-slate-800 px-2.5 py-1 text-xs font-mono text-slate-700 dark:text-slate-300 ring-1 ring-inset ring-slate-600/10 dark:ring-white/10">
                                                    {coop.node_id}
                                                </span>
                                            </td>
                                            <td className="px-6 py-4 text-sm text-slate-700 dark:text-slate-300">
                                                <span className="inline-flex items-center rounded-full bg-sky-50 dark:bg-sky-950/40 px-2.5 py-0.5 text-xs font-medium text-sky-700 dark:text-sky-400 ring-1 ring-inset ring-sky-700/10 dark:ring-sky-400/20">
                                                    {coop.population.toLocaleString('id-ID')} ekor
                                                </span>
                                            </td>
                                            <td className="px-6 py-4 text-sm text-slate-700 dark:text-slate-300">
                                                {coopDateFormat.format(new Date(coop.start_date))}
                                            </td>
                                            <td className="px-6 py-4 text-sm text-slate-700 dark:text-slate-300">
                                                <CoopFeedingDetails coop={coop} />
                                                <DeviceSettingsStatus command={coop.latest_settings_command} />
                                                <FirmwareStatus coop={coop} />
                                            </td>
                                            <td className="px-6 py-4 text-sm text-right">
                                                {renderActions(coop)}
                                            </td>
                                        </tr>
                                    ))
                                ) : (
                                    <tr>
                                        <td
                                            colSpan={6}
                                            className="px-6 py-10 text-center text-sm text-slate-400 dark:text-slate-500"
                                        >
                                            Belum ada data kandang. Silakan tambah baru.
                                        </td>
                                    </tr>
                                )}
                            </tbody>
                        </table>
                    </div>

                    {/* Pagination */}
                    <Pagination
                        links={coops.links}
                        meta={{
                            from: coops.from,
                            to: coops.to,
                            total: coops.total,
                        }}
                    />
                </div>
            </div>

            {firmwareCoop && (
                <FirmwareDialog
                    key={`${firmwareCoop.node_id}-${firmwareCoop.firmware_release}-${firmwareCoop.firmware_release_version}`}
                    coop={firmwareCoop}
                    onClose={() => setFirmwareNodeId(null)}
                />
            )}

            {settingsCoop && (
                <DeviceSettingsDialog
                    key={`${settingsCoop.node_id}-${settingsCoop.device_settings !== null}-${settingsCoop.supports_close_lead_ranges}`}
                    coop={settingsCoop}
                    onClose={() => setSettingsNodeId(null)}
                />
            )}

            <Dialog
                open={tareCoop !== null}
                onOpenChange={(open) => {
                    if (!open && !tareForm.processing) {
                        setTareCoop(null);
                    }
                }}
            >
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Kalibrasi nol {tareCoop?.coop_name}</DialogTitle>
                        <DialogDescription>
                            Kosongkan hopper dan biarkan timbangan stabil sampai ESP32 mengonfirmasi titik nol tersimpan.
                        </DialogDescription>
                    </DialogHeader>
                    <form className="flex min-h-0 flex-auto flex-col" onSubmit={submitTare}>
                        <DialogBody className="space-y-4">
                            <Label className="flex items-center gap-2">
                                <input
                                    type="checkbox"
                                    checked={tareForm.data.hopper_empty}
                                    onChange={(event) => tareForm.setData('hopper_empty', event.target.checked)}
                                    disabled={tareForm.processing}
                                    required
                                />
                                Hopper sudah kosong dan tidak sedang disentuh
                            </Label>
                            {tareForm.errors.hopper_empty && <p role="alert" className="text-sm text-destructive">{tareForm.errors.hopper_empty}</p>}
                        </DialogBody>
                        <DialogFooter>
                            <Button type="button" variant="outline" disabled={tareForm.processing} onClick={() => setTareCoop(null)}>Batal</Button>
                            <Button type="submit" disabled={!tareForm.data.hopper_empty || tareForm.processing}>
                                {tareForm.processing ? 'Mengirim…' : 'Kirim kalibrasi'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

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
                            {editCoop ? 'Edit Data Kandang' : 'Tambah Kandang Baru'}
                        </DialogTitle>
                        <DialogDescription className="text-slate-500 dark:text-white/40">
                            Lengkapi informasi detail kandang di bawah ini.
                        </DialogDescription>
                    </DialogHeader>

                    <form onSubmit={handleSubmit} className="flex min-h-0 flex-auto flex-col">
                        <DialogBody>
                            <div className="grid grid-cols-1 gap-4 sm:gap-6 md:grid-cols-2">
                                {/* Node ID (MAC Address) */}
                                <div className="space-y-2">
                                    <Label htmlFor="node_id" className="text-slate-700 dark:text-slate-300 font-medium">
                                        Node ID ESP32
                                    </Label>
                                    <Input
                                        id="node_id"
                                        value={data.node_id}
                                        onChange={(e) => setData('node_id', e.target.value)}
                                        placeholder="Contoh: A4:CF:12:8B:3E:01"
                                        required
                                        disabled={!!editCoop}
                                        className={`bg-white dark:bg-slate-800 dark:border-white/[0.08] dark:text-white focus-visible:ring-sky-500 ${
                                            editCoop ? 'bg-slate-50 text-slate-400 dark:bg-slate-800/40 dark:text-slate-500' : ''
                                        }`}
                                    />
                                    {errors.node_id && <p className="text-xs text-destructive">{errors.node_id}</p>}
                                    {editCoop && <p className="text-xs text-slate-400">Node ID tidak dapat diubah setelah disimpan.</p>}
                                </div>

                                {/* Nama Kandang */}
                                <div className="space-y-2">
                                    <Label htmlFor="coop_name" className="text-slate-700 dark:text-slate-300 font-medium">
                                        Nama Kandang
                                    </Label>
                                    <Input
                                        id="coop_name"
                                        value={data.coop_name}
                                        onChange={(e) => setData('coop_name', e.target.value)}
                                        placeholder="Contoh: Kandang Broiler A1"
                                        required
                                        className="bg-white dark:bg-slate-800 dark:border-white/[0.08] dark:text-white focus-visible:ring-sky-500"
                                    />
                                    {errors.coop_name && <p className="text-xs text-destructive">{errors.coop_name}</p>}
                                </div>

                                {/* Populasi Ayam */}
                                <div className="space-y-2">
                                    <Label htmlFor="population" className="text-slate-700 dark:text-slate-300 font-medium">
                                        Populasi Ayam (Ekor)
                                    </Label>
                                    <Input
                                        id="population"
                                        type="number"
                                        min="1"
                                        value={data.population || ''}
                                        onChange={(e) => setData('population', parseInt(e.target.value) || 0)}
                                        placeholder="Contoh: 1000"
                                        required
                                        className="bg-white dark:bg-slate-800 dark:border-white/[0.08] dark:text-white focus-visible:ring-sky-500"
                                    />
                                    {errors.population && <p className="text-xs text-destructive">{errors.population}</p>}
                                </div>

                                {/* Tanggal Mulai */}
                                <div className="space-y-2">
                                    <Label htmlFor="start_date" className="text-slate-700 dark:text-slate-300 font-medium">
                                        Tanggal Mulai (Day In)
                                    </Label>
                                    <Input
                                        id="start_date"
                                        type="date"
                                        value={data.start_date}
                                        onChange={(e) => setData('start_date', e.target.value)}
                                        required
                                        className="bg-white dark:bg-slate-800 dark:border-white/[0.08] dark:text-white focus-visible:ring-sky-500"
                                    />
                                    {errors.start_date && <p className="text-xs text-destructive">{errors.start_date}</p>}
                                </div>
                                <fieldset className="min-w-0 space-y-3 md:col-span-2">
                                    <legend className="text-sm font-medium">Jam pemberian pakan ({feedingTimezone})</legend>
                                    <p className="text-xs text-slate-500 dark:text-slate-400">
                                        Satu jam untuk setiap sesi. Kosongkan semua jam untuk mematikan jadwal.
                                    </p>
                                    <div className="space-y-2">
                                        {data.feeding_times.map((time, index) => {
                                            const error = errors[`feeding_times.${index}`];

                                            return (
                                                <div key={index} className="space-y-1">
                                                    <div className="flex items-center gap-2">
                                                        <Input
                                                            className="min-w-0 flex-1"
                                                            aria-label={`Jam sesi ${index + 1}`}
                                                            type="time"
                                                            value={time}
                                                            required
                                                            onChange={(event) =>
                                                                setData('feeding_times', data.feeding_times.map((value, position) =>
                                                                    position === index ? event.target.value : value,
                                                                ))
                                                            }
                                                        />
                                                        <Button className="shrink-0" type="button" variant="outline" onClick={() => setData('feeding_times', data.feeding_times.filter((_, position) => position !== index))}>
                                                            Hapus
                                                        </Button>
                                                    </div>
                                                    {error && <p className="text-xs text-destructive">{error}</p>}
                                                </div>
                                            );
                                        })}
                                    </div>
                                    <Button
                                        className="w-full sm:w-auto"
                                        type="button"
                                        variant="outline"
                                        disabled={data.feeding_times.length >= 1440}
                                        onClick={() => setData('feeding_times', [...data.feeding_times, ''])}
                                    >
                                        <Plus className="h-4 w-4" /> Tambah sesi
                                    </Button>
                                    {errors.feeding_times && <p className="text-xs text-destructive">{errors.feeding_times}</p>}
                                </fieldset>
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

const commandStatus: Record<string, string> = {
    queued: 'Antrean',
    dispatching: 'Mengirim ke broker',
    sent: 'Terkirim',
    accepted: 'Diproses ESP32',
    completed: 'Selesai',
    failed: 'Gagal',
    rejected: 'Ditolak ESP32',
    unconfirmed: 'Belum ada konfirmasi',
    blocked: 'Melebihi kapasitas hopper',
};

const commandReason: Record<string, string> = {
    device_busy: 'ESP32 masih menangani sesi sebelumnya',
    insufficient_stock: 'Stok hopper kurang dari target',
    invalid_target: 'Target di luar jangkauan perangkat',
    invalid_settings: 'Nilai setelan di luar batas perangkat',
    hopper_not_empty: 'Hopper harus kosong untuk mengubah sudut tutup',
    scale_calibrating: 'Timbangan sedang dikalibrasi',
    scale_not_ready: 'Pembacaan timbangan belum siap atau belum stabil',
    scale_timeout: 'HX711 tidak mengirim cukup sampel untuk kalibrasi',
    scale_unavailable: 'Pembacaan timbangan terhenti saat katup terbuka',
    storage_error: 'ESP32 gagal menyimpan perintah',
    device_restarted: 'ESP32 sempat restart saat sesi berlangsung',
    final_weight_unstable: 'Berat akhir tidak stabil',
    open_timeout: 'Waktu buka katup habis',
    outside_tolerance: 'Berat yang keluar di luar toleransi target',
    ota_unavailable: 'Fitur OTA perangkat belum siap',
    ota_version_invalid: 'Versi firmware harus lebih baru',
    ota_invalid_release: 'Informasi rilis tidak valid',
    ota_download_error: 'Gagal mengunduh firmware lewat HTTPS',
    ota_download_timeout: 'Unduhan firmware melewati batas waktu',
    ota_flash_error: 'Gagal menulis atau memilih partisi firmware',
    ota_hash_error: 'Gagal menghitung checksum firmware',
    ota_hash_mismatch: 'Checksum firmware tidak cocok',
    ota_invalid_image: 'File tidak dapat dijalankan sebagai firmware ESP32',
    ota_boot_version_mismatch: 'Rilis gagal dikonfirmasi setelah restart atau perangkat kembali ke versi sebelumnya',
    ota_boot_unconfirmed: 'Firmware baru gagal terhubung kembali ke MQTT',
};

CoopsIndex.layout = {
    breadcrumbs: [
        {
            title: 'Manajemen Kandang',
            href: '/coops',
        },
    ],
};
