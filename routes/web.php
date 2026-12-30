<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

Route::get('/', function () {
    return view('welcome');
});

Route::get('/bathroom-monitor', function () {
    return view('bathroom-dashboard');
});

// Tambah kamar mandi. Semua perangkat menggunakan satu token global dari .env.
Route::post('/bathroom-monitor/bathrooms', function (Request $request) {
    $validated = $request->validate([
        'name' => ['required', 'string', 'max:150'],
        'location' => ['required', 'string', 'max:150'],
        'device_code' => ['required', 'string', 'max:100', 'regex:/^[A-Za-z0-9_-]+$/', Rule::unique('devices', 'device_code')],
    ]);

    $sharedToken = config('services.bathroom_api_token');
    if (! $sharedToken) {
        return response()->json([
            'success' => false,
            'message' => 'BATHROOM_API_TOKEN belum diatur pada file .env dan config/services.php.',
        ], 500);
    }

    $now = now();
    $bathroomId = DB::transaction(function () use ($validated, $sharedToken, $now) {
        $bathroomId = DB::table('bathrooms')->insertGetId([
            'name' => $validated['name'],
            'code' => 'BATH-'.Str::upper(Str::random(12)),
            'location' => $validated['location'],
            'door_state' => 'unknown',
            'occupancy_status' => 'unknown',
            'last_changed_at' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        DB::table('devices')->insert([
            'bathroom_id' => $bathroomId,
            'device_code' => $validated['device_code'],
            // Kolom lama tetap diisi untuk kompatibilitas skema; semua nilainya sama.
            'api_token_hash' => hash('sha256', $sharedToken),
            'last_seen_at' => null,
            'battery_percent' => null,
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return $bathroomId;
    });

    return response()->json([
        'success' => true,
        'message' => 'Kamar mandi berhasil ditambahkan. Gunakan token global yang sama pada perangkat ESP.',
        'data' => ['bathroom_id' => $bathroomId, 'device_code' => $validated['device_code']],
    ], 201);
});

// Edit nama, lokasi, dan device_code kamar mandi.
Route::put('/bathroom-monitor/bathrooms/{id}', function (Request $request, $id) {
    $bathroom = DB::table('bathrooms')->where('id', $id)->first();
    if (! $bathroom) {
        return response()->json(['success' => false, 'message' => 'Kamar mandi tidak ditemukan.'], 404);
    }

    $device = DB::table('devices')->where('bathroom_id', $id)->first();
    if (! $device) {
        return response()->json(['success' => false, 'message' => 'Perangkat untuk kamar mandi ini tidak ditemukan.'], 404);
    }

    $validated = $request->validate([
        'name' => ['required', 'string', 'max:150'],
        'location' => ['required', 'string', 'max:150'],
        'device_code' => [
            'required', 'string', 'max:100', 'regex:/^[A-Za-z0-9_-]+$/',
            Rule::unique('devices', 'device_code')->ignore($device->id),
        ],
    ]);

    $now = now();
    DB::transaction(function () use ($id, $device, $validated, $now) {
        DB::table('bathrooms')->where('id', $id)->update([
            'name' => $validated['name'],
            'location' => $validated['location'],
            'updated_at' => $now,
        ]);

        DB::table('devices')->where('id', $device->id)->update([
            'device_code' => $validated['device_code'],
            'updated_at' => $now,
        ]);
    });

    return response()->json(['success' => true, 'message' => 'Data kamar mandi berhasil diperbarui.']);
});

// Hapus kamar mandi. Perangkat terkait ikut terhapus melalui foreign key cascade.
Route::delete('/bathroom-monitor/bathrooms/{id}', function ($id) {
    $deleted = DB::table('bathrooms')->where('id', $id)->delete();

    if (! $deleted) {
        return response()->json(['success' => false, 'message' => 'Kamar mandi tidak ditemukan.'], 404);
    }

    return response()->json(['success' => true, 'message' => 'Kamar mandi dan perangkat terkait berhasil dihapus.']);
});
