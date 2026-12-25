<?php

namespace App\Http\Controllers;

use App\Models\Coop;
use App\Models\DeviceStatusLog;
use App\Models\FeedCommand;
use App\Services\FeederFirmware;
use App\Services\FeederSettings;
use App\Services\FeedingSchedule;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class CoopController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $search = $request->input('search');
        $query = Coop::where('user_id', auth()->id());

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('coop_name', 'like', '%'.$search.'%')
                    ->orWhere('node_id', 'like', '%'.$search.'%');
            });
        }

        $coops = $query->latest('start_date')->paginate(10)->withQueryString();
        $coopIds = $coops->getCollection()->pluck('node_id');
        $times = DB::table('coop_feeding_schedules')->whereIn('coop_id', $coopIds)->orderBy('feed_time')
            ->get()->groupBy('coop_id');
        $targets = DB::table('daily_feed_targets')->whereIn('coop_id', $coopIds)
            ->where('feeding_date', now(config('iot.timezone'))->toDateString())
            ->get()->keyBy('coop_id');
        $commands = FeedCommand::whereIn('id', FeedCommand::selectRaw('max(id)')->whereIn('coop_id', $coopIds)
            ->whereIn('operation', [FeedCommand::FEED, FeedCommand::TARE])->groupBy('coop_id'))
            ->get()->keyBy('coop_id');
        $settingsCommands = FeedCommand::whereIn('id', FeedCommand::selectRaw('max(id)')->whereIn('coop_id', $coopIds)
            ->where('operation', FeedCommand::SETTINGS)->groupBy('coop_id'))
            ->get()->keyBy('coop_id');
        $firmwareCommands = FeedCommand::whereIn('id', FeedCommand::selectRaw('max(id)')->whereIn('coop_id', $coopIds)
            ->where('operation', FeedCommand::FIRMWARE)->groupBy('coop_id'))
            ->get()->keyBy('coop_id');
        $heartbeats = DeviceStatusLog::whereIn('id', DeviceStatusLog::selectRaw('max(id)')->whereIn('coop_id', $coopIds)
            ->groupBy('coop_id'))->get()->keyBy('coop_id');
        $now = CarbonImmutable::now('UTC');

        $coops->through(fn (Coop $coop) => [
            ...Arr::except($coop->toArray(), 'device_settings'),
            'feeding_times' => $times->get($coop->node_id, collect())->pluck('feed_time')->map(fn (string $time) => substr($time, 0, 5))->all(),
            'daily_target' => $targets->get($coop->node_id),
            'latest_command' => $commands->get($coop->node_id)?->only(['id', 'operation', 'target_grams', 'display_status', 'result']),
            'tare_url' => FeedingSchedule::isDeviceId($coop->node_id) ? route('coops.tare', $coop, absolute: false) : null,
            'device_settings_url' => FeedingSchedule::isDeviceId($coop->node_id) ? route('coops.device-settings', $coop, absolute: false) : null,
            'device_settings' => $coop->device_settings['values'] ?? null,
            'supports_close_lead_ranges' => $coop->device_settings['supports_close_lead_ranges'] ?? false,
            'device_settings_online' => FeederSettings::recentlyReported($coop, $now),
            'latest_settings_command' => $settingsCommands->get($coop->node_id)?->only(['id', 'display_status', 'result']),
            'is_esp32' => FeedingSchedule::isDeviceId($coop->node_id),
            'firmware_version' => FeederFirmware::version($heartbeats->get($coop->node_id), $now),
            'firmware_release' => FeederFirmware::availableRelease($coop),
            'last_firmware_version' => $heartbeats->get($coop->node_id)?->component_health['firmware_version'] ?? null,
            'latest_firmware_command' => $firmwareCommands->get($coop->node_id)?->only(['id', 'display_status', 'result']),
        ]);

        return inertia('coops/index', [
            'coops' => $coops,
            'feedingTimezone' => config('iot.timezone'),
            'filters' => [
                'search' => $search,
            ],
        ]);
    }

    public function tare(Request $request, Coop $coop, FeedingSchedule $feeding): RedirectResponse
    {
        abort_unless($request->user()->coops()->whereKey($coop->node_id)->exists(), 404);
        $request->validate(['hopper_empty' => 'accepted'], ['hopper_empty.accepted' => 'Pastikan hopper sudah kosong.']);

        try {
            $feeding->tare($coop, CarbonImmutable::now('UTC'));
        } catch (InvalidArgumentException $error) {
            throw ValidationException::withMessages(['hopper_empty' => $error->getMessage()]);
        }

        return back();
    }

    public function deviceSettings(Request $request, Coop $coop, FeedingSchedule $feeding): RedirectResponse
    {
        abort_unless($request->user()->coops()->whereKey($coop->node_id)->exists(), 404);
        $request->validate(['hopper_empty' => ['sometimes', 'boolean']]);
        $validated = FeederSettings::validator($request->all())->validate();
        if (isset($coop->device_settings['values']['close_lead_ranges']) && ! array_key_exists('close_lead_ranges', $validated)) {
            throw ValidationException::withMessages(['settings' => 'Muat ulang halaman untuk mengatur rentang berat yang aktif.']);
        }
        $settings = FeederSettings::integers($validated);

        try {
            $feeding->configureDevice($coop, $settings, $request->boolean('hopper_empty'), CarbonImmutable::now('UTC'));
        } catch (InvalidArgumentException $error) {
            throw ValidationException::withMessages(['settings' => $error->getMessage()]);
        }

        return back();
    }

    public function firmware(Request $request, Coop $coop, FeedingSchedule $feeding): RedirectResponse
    {
        abort_unless($request->user()->coops()->whereKey($coop->node_id)->exists(), 404);
        $validated = $request->validate(['version' => ['required', 'integer', 'min:1', 'max:'.FeederFirmware::MAX_VERSION]]);

        try {
            $feeding->updateFirmware($coop, (int) $validated['version'], CarbonImmutable::now('UTC'));
        } catch (InvalidArgumentException $error) {
            throw ValidationException::withMessages(['version' => $error->getMessage()]);
        }

        return back();
    }

    public function uploadFirmware(Request $request, Coop $coop): RedirectResponse
    {
        abort_unless($request->user()->coops()->whereKey($coop->node_id)->exists(), 404);
        $validated = $request->validate([
            'version' => ['required', 'integer', 'min:1', 'max:'.FeederFirmware::MAX_VERSION],
            'firmware' => ['required', 'file', 'extensions:bin', 'max:'.(FeederFirmware::MAX_IMAGE_BYTES / 1024)],
        ], [
            'firmware.extensions' => 'Pilih file firmware.bin dari hasil build PlatformIO.',
            'firmware.max' => 'Firmware melebihi kapasitas partisi OTA (1,25 MiB).',
        ]);

        try {
            FeederFirmware::storeRelease($coop, (int) $validated['version'], $validated['firmware']);
        } catch (InvalidArgumentException $error) {
            throw ValidationException::withMessages(['firmware' => $error->getMessage()]);
        }

        return back()->with('success', 'Rilis firmware telah disimpan.');
    }

    public function downloadFirmware(Request $request, FeedCommand $command): BinaryFileResponse
    {
        abort_unless($request->secure(), 403);
        abort_unless(config('iot.enabled') && $command->operation === FeedCommand::FIRMWARE
            && in_array($command->status, ['dispatching', 'sent', 'accepted'], true)
            && FeedingSchedule::isDeviceId($command->coop_id), 404);

        $version = $command->parameters['version'];
        $disk = Storage::disk('local');
        $path = FeederFirmware::path($command->coop_id, $version);
        abort_unless($disk->fileExists($path), 404);

        return response()->file($disk->path($path), [
            'Content-Type' => 'application/octet-stream',
            'Cache-Control' => 'private, no-store',
            'Referrer-Policy' => 'no-referrer',
        ]);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        return inertia('coops/create');
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'node_id' => 'required|string|unique:coops,node_id',
            'coop_name' => 'required|string|max:255',
            'population' => 'required|integer|min:1',
            'start_date' => 'required|date',
            'feeding_times' => ['sometimes', 'array', 'list', 'max:1440'],
            'feeding_times.*' => ['required', 'date_format:H:i', 'distinct'],
        ]);

        $validated['user_id'] = auth()->id();
        DB::transaction(function () use ($validated) {
            $coop = Coop::create(Arr::except($validated, 'feeding_times'));
            $this->saveFeedingTimes($coop, $validated['feeding_times'] ?? []);
        });

        return redirect()->route('coops.index')->with('success', 'Kandang berhasil ditambahkan!');
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id)
    {
        // Not implemented, dashboard handles showing specific coop data
        return redirect()->route('dashboard', ['coop' => $id]);
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(string $id)
    {
        $coop = Coop::where('user_id', auth()->id())->findOrFail($id);

        return inertia('coops/edit', [
            'coop' => $coop,
        ]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        $coop = Coop::where('user_id', auth()->id())->findOrFail($id);

        $validated = $request->validate([
            'coop_name' => 'required|string|max:255',
            'population' => 'required|integer|min:1',
            'start_date' => 'required|date',
            'feeding_times' => ['sometimes', 'array', 'list', 'max:1440'],
            'feeding_times.*' => ['required', 'date_format:H:i', 'distinct'],
        ]);

        DB::transaction(function () use ($coop, $validated) {
            $coop = Coop::lockForUpdate()->findOrFail($coop->node_id);
            $coop->update(Arr::except($validated, 'feeding_times'));
            if (array_key_exists('feeding_times', $validated)) {
                $this->saveFeedingTimes($coop, $validated['feeding_times']);
            }
        });

        return redirect()->route('coops.index')->with('success', 'Data kandang berhasil diperbarui!');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        $coop = Coop::where('user_id', auth()->id())->findOrFail($id);
        $coop->delete();

        return redirect()->route('coops.index')->with('success', 'Kandang berhasil dihapus!');
    }

    /** @param list<string> $times */
    private function saveFeedingTimes(Coop $coop, array $times): void
    {
        if ($times !== [] && ! FeedingSchedule::isDeviceId($coop->node_id)) {
            throw ValidationException::withMessages(['feeding_times' => 'Gunakan Node ID ESP32 yang tercetak di Serial untuk mengaktifkan jadwal.']);
        }

        DB::table('coop_feeding_schedules')->where('coop_id', $coop->node_id)->delete();
        if ($times !== []) {
            DB::table('coop_feeding_schedules')->insert(array_map(
                fn (string $time) => ['coop_id' => $coop->node_id, 'feed_time' => $time],
                $times,
            ));
        }
    }
}
