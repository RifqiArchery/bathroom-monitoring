<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class BathroomController extends Controller
{
    public function update(Request $request)
    {
        $validated = $request->validate([
            'device_code' => 'required|string',
            'door_state' => 'required|in:open,closed',
            'battery_percent' => 'nullable|integer|min:0|max:100',
        ]);

        // Satu Bearer Token global dipakai oleh semua ESP.
        $token = $request->bearerToken();
        $sharedToken = config('services.bathroom_api_token');

        if (! $token || ! $sharedToken || ! hash_equals($sharedToken, $token)) {
            return response()->json([
                'success' => false,
                'message' => 'API token tidak valid atau belum dikonfigurasi.',
            ], 401);
        }

        // Device Code tetap unik untuk mengidentifikasi kamar mandi yang mengirim data.
        $device = DB::table('devices')
            ->where('device_code', $validated['device_code'])
            ->where('is_active', true)
            ->first();

        if (! $device) {
            return response()->json([
                'success' => false,
                'message' => 'Device Code tidak terdaftar atau perangkat tidak aktif.',
            ], 401);
        }

        $doorState = $validated['door_state'];
        $occupancy = $doorState === 'closed' ? 'occupied' : 'vacant';
        $now = now();

        DB::transaction(function () use ($device, $validated, $doorState, $occupancy, $now) {
            $bathroom = DB::table('bathrooms')
                ->where('id', $device->bathroom_id)
                ->lockForUpdate()
                ->first();

            if ($bathroom) {
                DB::table('bathrooms')
                    ->where('id', $device->bathroom_id)
                    ->update([
                        'door_state' => $doorState,
                        'occupancy_status' => $occupancy,
                        'last_changed_at' => $bathroom->door_state !== $doorState
                            ? $now
                            : $bathroom->last_changed_at,
                        'updated_at' => $now,
                    ]);
            }

            DB::table('devices')->where('id', $device->id)->update([
                'last_seen_at' => $now,
                'battery_percent' => $validated['battery_percent'] ?? null,
                'updated_at' => $now,
            ]);
        });

        return response()->json([
            'success' => true,
            'message' => 'Data kamar mandi berhasil diperbarui',
            'data' => [
                'device_code' => $validated['device_code'],
                'door_state' => $doorState,
                'occupancy_status' => $occupancy,
                'battery_percent' => $validated['battery_percent'] ?? null,
                'last_seen_at' => $now->toDateTimeString(),
            ],
        ]);
    }

    public function status()
    {
        $bathrooms = DB::table('bathrooms')
            ->leftJoin('devices', 'bathrooms.id', '=', 'devices.bathroom_id')
            ->select(
                'bathrooms.id',
                'bathrooms.name',
                'bathrooms.code',
                'bathrooms.location',
                'bathrooms.door_state',
                'bathrooms.occupancy_status',
                'devices.device_code',
                'devices.battery_percent',
                'devices.last_seen_at'
            )
            ->get();

        return response()->json(['success' => true, 'data' => $bathrooms]);
    }
}
