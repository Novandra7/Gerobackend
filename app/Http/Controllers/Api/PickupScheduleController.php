<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PickupSchedule;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class PickupScheduleController extends Controller
{
    /**
     * GET /api/pickup-schedules
     * List jadwal penjemputan user atau mitra
     */
    public function index(Request $request)
    {
        $user = Auth::user();
        
        $query = PickupSchedule::withTrashed()->with(['user', 'assignedMitra']);

        // Filter berdasarkan role
        if ($user->role === 'end_user') {
            // End user hanya lihat jadwal sendiri
            $query->where('user_id', $user->id);
        } elseif ($user->role === 'mitra') {
            // Mitra lihat jadwal yang di-assign ke dia atau pending
            $query->where(function($q) use ($user) {
                $q->where('assigned_mitra_id', $user->id)
                  ->orWhere('status', 'pending');
            });
        }
        // Admin bisa lihat semua

        // Filter by status
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        // Filter by date range
        if ($request->filled('date_from')) {
            $query->whereDate('scheduled_pickup_at', '>=', $request->date_from);
        }

        if ($request->filled('date_to')) {
            $query->whereDate('scheduled_pickup_at', '<=', $request->date_to);
        }

        // Filter upcoming (untuk today's schedule di dashboard)
        if ($request->filled('upcoming') && $request->upcoming == 'true') {
            $query->upcoming();
        }

        $schedules = $query->latest('scheduled_pickup_at')->paginate(20);

        return response()->json([
            'success' => true,
            'data' => $schedules,
        ]);
    }

    /**
     * POST /api/pickup-schedules
     * Buat jadwal penjemputan baru (End User)
     */
    public function store(Request $request)
    {
        $user = Auth::user();

        // Validasi input
        $validated = $request->validate([
            'is_scheduled_active'                  => 'required|boolean',
            'scheduled_weight'                     => 'nullable|numeric|min:0|max:1000',
            'additional_wastes'                    => 'nullable|array',
            'additional_wastes.*.type'             => 'required|in:Campuran,Organik,Anorganik,B3,Elektronik',
            'additional_wastes.*.estimated_weight' => 'required|numeric|min:0|max:1000',
            'notes'                                => 'nullable|string|max:1000',
            'waste_image'                          => 'nullable|image|mimes:jpeg,png,jpg,heic|max:5120',
            'pickup_time_start'                    => 'nullable|date_format:H:i',
            'pickup_time_end'                      => 'nullable|date_format:H:i',
        ], [
            'is_scheduled_active.required'                  => 'Status sampah hari ini wajib diisi.',
            'is_scheduled_active.boolean'                   => 'Status sampah hari ini harus bernilai true atau false.',
            'scheduled_weight.numeric'                      => 'Berat sampah terjadwal harus berupa angka.',
            'scheduled_weight.min'                          => 'Berat sampah terjadwal minimal 0 kg.',
            'scheduled_weight.max'                          => 'Berat sampah terjadwal maksimal 1000 kg.',
            'additional_wastes.*.type.required'             => 'Jenis sampah wajib dipilih.',
            'additional_wastes.*.type.in'                   => 'Jenis sampah tidak valid. Pilih: Campuran, Organik, Anorganik, B3, atau Elektronik.',
            'additional_wastes.*.estimated_weight.required' => 'Estimasi berat wajib diisi.',
            'additional_wastes.*.estimated_weight.numeric'  => 'Berat harus berupa angka.',
            'additional_wastes.*.estimated_weight.min'      => 'Berat minimal 0 kg.',
            'additional_wastes.*.estimated_weight.max'      => 'Berat maksimal 1000 kg per jenis.',
            'waste_image.image'                             => 'File harus berupa gambar.',
            'waste_image.mimes'                             => 'Format gambar tidak valid. Gunakan: jpeg, png, jpg, atau heic.',
            'waste_image.max'                               => 'Ukuran gambar maksimal 5 MB.',
        ]);

        // Validasi: minimal harus ada 1 sampah (scheduled atau additional)
        if (!$validated['is_scheduled_active'] && empty($validated['additional_wastes'])) {
            return response()->json([
                'success' => false,
                'message' => 'Pilih minimal satu jenis sampah (hari ini atau tambahan)',
            ], 422);
        }

        try {
            DB::beginTransaction();

            // Upload gambar sampah (jika ada)
            $wasteImagePath = null;
            if ($request->hasFile('waste_image')) {
                $image = $request->file('waste_image');
                $imageName = time() . '_' . $image->getClientOriginalName();
                $wasteImagePath = $image->storeAs('uploads/pickup-schedules', $imageName, 'public');
            }

            // Ambil data user untuk lokasi
            $userData = User::with('defaultAddress')->findOrFail($user->id);
            $defaultAddress = $userData->defaultAddress;

            // Tentukan hari ini untuk schedule_day
            $today = Carbon::now();
            $dayName = strtolower($today->locale('id')->dayName); // senin, selasa, dst
            
            // Map hari ke jenis sampah (sesuai jadwal Gerobaks)
            $wasteSchedule = $this->getWasteTypeForDay($dayName);

            // Hitung waktu penjemputan (besok pagi sesuai jadwal)
            $scheduledPickupDate = Carbon::tomorrow();
            $pickupTimeStart = $validated['pickup_time_start'] ?? '06:00';
            $scheduledPickupAt = Carbon::parse($scheduledPickupDate->format('Y-m-d') . ' ' . $pickupTimeStart);

            // Generate estimated_weights (map of type => weight)
            $estimatedWeights = $this->generateEstimatedWeights(
                $validated['is_scheduled_active'],
                $wasteSchedule,
                $validated['scheduled_weight'] ?? null,
                !empty($validated['additional_wastes']),
                $validated['additional_wastes'] ?? []
            );

            // Hitung total estimasi berat (scheduled + tambahan)
            $totalEstimatedWeight = 0;
            if ($validated['is_scheduled_active'] && isset($validated['scheduled_weight'])) {
                $totalEstimatedWeight += (float) $validated['scheduled_weight'];
            }
            if (!empty($validated['additional_wastes'])) {
                foreach ($validated['additional_wastes'] as $waste) {
                    $totalEstimatedWeight += (float) ($waste['estimated_weight'] ?? 0);
                }
            }

            // Buat jadwal penjemputan
            $schedule = PickupSchedule::create([
                'user_id' => $user->id,
                
                // Lokasi dari alamat default user
                'pickup_address' => $defaultAddress?->address ?? 'Alamat belum diisi',
                'latitude'       => $defaultAddress?->latitude ?? null,
                'longitude'      => $defaultAddress?->longitude ?? null,
                'address_id'     => $defaultAddress?->id ?? null,
                'user_name' => $userData->name,
                'user_phone' => $userData->phone,
                
                // Jadwal hari ini
                'schedule_day' => $dayName,
                'waste_type_scheduled' => $wasteSchedule,
                'scheduled_weight' => $validated['scheduled_weight'] ?? null,
                'is_scheduled_active' => $validated['is_scheduled_active'],
                
                // Waste details
                'estimated_weights' => $estimatedWeights,
                
                // Waktu penjemputan
                'pickup_time_start' => $validated['pickup_time_start'] ?? '06:00:00',
                'pickup_time_end' => $validated['pickup_time_end'] ?? '08:00:00',
                'scheduled_pickup_at' => $scheduledPickupAt,
                
                // Sampah tambahan
                'additional_wastes' => !empty($validated['additional_wastes'])
                    ? $validated['additional_wastes']
                    : null,
                
                // Catatan
                'notes' => $validated['notes'] ?? null,
                
                // Foto sampah
                'waste_image' => $wasteImagePath,
                
                // Status awal
                'status' => 'pending',
            ]);

            DB::commit();

            // TODO: Kirim notifikasi ke mitra terdekat
            $this->notifyNearbyMitras($schedule);

            // Log for debugging
            Log::info('Pickup schedule created', [
                'schedule_id' => $schedule->id,
                'user_id' => $user->id,
                'scheduled_weight' => $schedule->scheduled_weight,
                'total_estimated_weight' => $totalEstimatedWeight,
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Jadwal penjemputan berhasil dibuat',
                'data' => [
                    'id' => $schedule->id,
                    'schedule_day' => $schedule->schedule_day,
                    'waste_type_scheduled' => $schedule->waste_type_scheduled,
                    'scheduled_weight' => $schedule->scheduled_weight,
                    'is_scheduled_active' => $schedule->is_scheduled_active,
                    'scheduled_pickup_at' => $schedule->scheduled_pickup_at->format('Y-m-d H:i:s'),
                    'pickup_time_start' => $schedule->pickup_time_start,
                    'pickup_time_end' => $schedule->pickup_time_end,
                    'pickup_address' => $schedule->pickup_address,
                    'waste_summary' => $schedule->waste_summary,
                    'total_estimated_weight' => $totalEstimatedWeight,
                    'status' => $schedule->status,
                ],
            ], 201);

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Error creating pickup schedule: ' . $e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Gagal membuat jadwal: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * GET /api/pickup-schedules/{id}
     * Detail jadwal penjemputan
     */
    public function show(int $id)
    {
        $user = Auth::user();

        $schedule = PickupSchedule::with(['user', 'assignedMitra'])->findOrFail($id);

        // Authorization check
        if ($user->role === 'end_user' && $schedule->user_id !== $user->id) {
            return response()->json([
                'success' => false,
                'message' => 'Anda tidak memiliki akses ke jadwal ini',
            ], 403);
        }

        if ($user->role === 'mitra' && $schedule->assigned_mitra_id !== $user->id && $schedule->status !== 'pending') {
            return response()->json([
                'success' => false,
                'message' => 'Anda tidak memiliki akses ke jadwal ini',
            ], 403);
        }

        return response()->json([
            'success' => true,
            'data' => $schedule,
        ]);
    }

    /**
     * PUT /api/pickup-schedules/{id}
     * Update jadwal (hanya jika status pending)
     */
    public function update(Request $request, int $id)
    {
        $user = Auth::user();

        $schedule = PickupSchedule::findOrFail($id);

        // Authorization: hanya user pemilik
        if ($schedule->user_id !== $user->id) {
            return response()->json([
                'success' => false,
                'message' => 'Anda tidak memiliki akses',
            ], 403);
        }

        // Hanya bisa update jika status pending
        if ($schedule->status !== 'pending') {
            return response()->json([
                'success' => false,
                'message' => 'Jadwal tidak dapat diubah (status: ' . $schedule->status . ')',
            ], 422);
        }

        $validated = $request->validate([
            'is_scheduled_active'                  => 'sometimes|boolean',
            'additional_wastes'                    => 'sometimes|nullable|array',
            'additional_wastes.*.type'             => 'required|in:Campuran,Organik,Anorganik,B3,Elektronik',
            'additional_wastes.*.estimated_weight' => 'required|numeric|min:0|max:1000',
            'notes'                                => 'nullable|string|max:1000',
            'waste_image'                          => 'nullable|image|mimes:jpeg,png,jpg,heic|max:5120',
        ], [
            'additional_wastes.*.type.required'             => 'Jenis sampah wajib dipilih.',
            'additional_wastes.*.type.in'                   => 'Jenis sampah tidak valid. Pilih: Campuran, Organik, Anorganik, B3, atau Elektronik.',
            'additional_wastes.*.estimated_weight.required' => 'Estimasi berat wajib diisi.',
            'additional_wastes.*.estimated_weight.numeric'  => 'Berat harus berupa angka.',
            'additional_wastes.*.estimated_weight.max'      => 'Berat maksimal 1000 kg per jenis.',
            'waste_image.image'                             => 'File harus berupa gambar.',
            'waste_image.mimes'                             => 'Format gambar tidak valid. Gunakan: jpeg, png, jpg, atau heic.',
            'waste_image.max'                               => 'Ukuran gambar maksimal 5 MB.',
        ]);

        // Upload gambar sampah baru (jika dikirim)
        if ($request->hasFile('waste_image')) {
            // Hapus gambar lama jika ada
            if ($schedule->waste_image) {
                Storage::disk('public')->delete($schedule->waste_image);
            }
            $image = $request->file('waste_image');
            $imageName = time() . '_' . $image->getClientOriginalName();
            $validated['waste_image'] = $image->storeAs('uploads/pickup-schedules', $imageName, 'public');
        }

        $schedule->update($validated);

        return response()->json([
            'success' => true,
            'message' => 'Jadwal berhasil diperbarui',
            'data' => $schedule,
        ]);
    }

    /**
     * DELETE /api/pickup-schedules/{id}
     * Batalkan jadwal (set is_scheduled_active = false, status = cancelled, soft delete)
     */
    public function destroy(int $id)
    {
        $user = Auth::user();

        $schedule = PickupSchedule::findOrFail($id);

        // Authorization
        if ($user->role === 'end_user' && $schedule->user_id !== $user->id) {
            return response()->json([
                'success' => false,
                'message' => 'Anda tidak memiliki akses',
            ], 403);
        }

        // Hanya bisa cancel jika pending atau assigned
        if (!$schedule->canBeCancelled()) {
            return response()->json([
                'success' => false,
                'message' => 'Jadwal tidak dapat dibatalkan (status: ' . $schedule->status . ')',
            ], 422);
        }

        $schedule->is_scheduled_active = false;
        $schedule->status = 'cancelled';
        $schedule->cancelled_at = now();
        $schedule->cancellation_reason = $user->role === 'end_user'
            ? 'Dibatalkan oleh user'
            : 'Dibatalkan oleh mitra';
        $schedule->save();
        $schedule->delete(); // Soft delete

        return response()->json([
            'success' => true,
            'message' => 'Jadwal berhasil dibatalkan',
        ]);
    }

    /**
     * POST /api/pickup-schedules/{id}/assign
     * Assign mitra ke jadwal (Admin atau Auto-assign)
     */
    public function assign(Request $request, int $id)
    {
        $validated = $request->validate([
            'mitra_id' => 'required|exists:users,id',
        ]);

        $schedule = PickupSchedule::findOrFail($id);

        if (!$schedule->canBeAssigned()) {
            return response()->json([
                'success' => false,
                'message' => 'Jadwal tidak dapat di-assign (status: ' . $schedule->status . ')',
            ], 422);
        }

        // Verify mitra role
        $mitra = User::findOrFail($validated['mitra_id']);
        if ($mitra->role !== 'mitra') {
            return response()->json([
                'success' => false,
                'message' => 'User bukan mitra',
            ], 422);
        }

        $schedule->assigned_mitra_id = $validated['mitra_id'];
        $schedule->assigned_at = now();
        $schedule->status = 'assigned';
        $schedule->save();

        // TODO: Send notification to mitra
        
        return response()->json([
            'success' => true,
            'message' => 'Mitra berhasil di-assign',
            'data' => $schedule->load('assignedMitra'),
        ]);
    }

    /**
     * POST /api/pickup-schedules/{id}/start
     * Mitra mulai perjalanan ke lokasi pickup
     */
    public function start(int $id)
    {
        $user = Auth::user();
        $schedule = PickupSchedule::findOrFail($id);

        // Authorization: hanya mitra yang di-assign
        if ($schedule->assigned_mitra_id !== $user->id) {
            return response()->json([
                'success' => false,
                'message' => 'Anda tidak memiliki akses',
            ], 403);
        }

        if (!$schedule->canStartPickup()) {
            return response()->json([
                'success' => false,
                'message' => 'Jadwal tidak dapat dimulai (status: ' . $schedule->status . ')',
            ], 422);
        }

        $schedule->status = 'on_the_way';
        $schedule->on_the_way_at = now();
        $schedule->save();

        // TODO: Send notification to user

        return response()->json([
            'success' => true,
            'message' => 'Perjalanan dimulai',
            'data' => $schedule,
        ]);
    }

    /**
     * POST /api/pickup-schedules/{id}/pickup
     * Mitra konfirmasi sampai di lokasi dan pickup sampah
     */
    public function pickup(int $id)
    {
        $user = Auth::user();
        $schedule = PickupSchedule::findOrFail($id);

        // Authorization
        if ($schedule->assigned_mitra_id !== $user->id) {
            return response()->json([
                'success' => false,
                'message' => 'Anda tidak memiliki akses',
            ], 403);
        }

        if (!in_array($schedule->status, ['on_the_way', 'arrived'])) {
            return response()->json([
                'success' => false,
                'message' => 'Status tidak valid',
            ], 422);
        }

        $schedule->status = 'arrived';
        $schedule->arrived_at = now();
        $schedule->save();

        return response()->json([
            'success' => true,
            'message' => 'Sampah berhasil di-pickup',
            'data' => $schedule,
        ]);
    }

    /**
     * POST /api/pickup-schedules/{id}/complete
     * Mitra selesaikan jadwal dengan input berat aktual
     */
    public function complete(Request $request, int $id)
    {
        $user = Auth::user();
        $schedule = PickupSchedule::findOrFail($id);

        // Authorization
        if ($schedule->assigned_mitra_id !== $user->id) {
            return response()->json([
                'success' => false,
                'message' => 'Anda tidak memiliki akses',
            ], 403);
        }

        if (!$schedule->canBeCompleted()) {
            return response()->json([
                'success' => false,
                'message' => 'Jadwal tidak dapat diselesaikan (status: ' . $schedule->status . ')',
            ], 422);
        }

        $validated = $request->validate([
            'actual_weights'          => 'required|array|min:1',
            'actual_weights.*.type'   => 'required|in:Campuran,Organik,Anorganik,B3,Elektronik',
            'actual_weights.*.weight' => 'required|numeric|min:0|max:10000',
            'notes'                   => 'nullable|string|max:1000',
        ], [
            'actual_weights.required'          => 'Data berat aktual wajib diisi.',
            'actual_weights.min'               => 'Minimal satu jenis sampah harus diisi.',
            'actual_weights.*.type.required'   => 'Jenis sampah wajib dipilih.',
            'actual_weights.*.type.in'         => 'Jenis sampah tidak valid. Pilih: Campuran, Organik, Anorganik, B3, atau Elektronik.',
            'actual_weights.*.weight.required' => 'Berat aktual wajib diisi.',
            'actual_weights.*.weight.numeric'  => 'Berat harus berupa angka.',
            'actual_weights.*.weight.max'      => 'Berat aktual terlalu besar (maks 10.000 kg).',
        ]);

        // Calculate total weight
        $totalWeight = array_sum(array_column($validated['actual_weights'], 'weight'));

        $schedule->actual_weights = $validated['actual_weights'];
        $schedule->total_weight = $totalWeight;
        $schedule->notes = isset($validated['notes']) 
            ? ($schedule->notes ? $schedule->notes . "\n\n" . $validated['notes'] : $validated['notes'])
            : $schedule->notes;
        $schedule->status = 'completed';
        $schedule->completed_at = now();
        $schedule->save();

        // TODO: Update user points based on weight
        // TODO: Send notification to user

        return response()->json([
            'success' => true,
            'message' => 'Jadwal berhasil diselesaikan',
            'data' => $schedule,
        ]);
    }

    /**
     * Helper: Mapping hari ke jenis sampah
     */
    private function getWasteTypeForDay(string $day): string
    {
        $schedule = [
            'senin' => 'Organik',
            'selasa' => 'Anorganik',
            'rabu' => 'B3',
            'kamis' => 'Campuran',
            'jumat' => 'Organik',
            'sabtu' => 'Elektronik',
            'minggu' => 'Campuran',
        ];

        return $schedule[$day] ?? 'Campuran';
    }

    /**
     * Helper: Generate estimated_weights (JSON map)
     * 
     * This field contains estimated weight for each waste type
     * to show in mitra's form as reference.
     * 
     * Example: {"Campuran": 5.0, "Organik": 2.5, "Plastik": 1.0}
     */
    private function generateEstimatedWeights(
        bool $isScheduledActive,
        string $wasteTypeScheduled,
        ?float $scheduledWeight,  // ✅ NEW: Add scheduled_weight parameter
        bool $hasAdditionalWaste,
        array $additionalWastes
    ): ?array {
        $weights = [];

        // ✅ For scheduled waste, use scheduled_weight from user input if provided
        if ($isScheduledActive) {
            $weights[$wasteTypeScheduled] = $scheduledWeight;
        }

        // Add estimated weights from additional wastes
        if ($hasAdditionalWaste && !empty($additionalWastes)) {
            foreach ($additionalWastes as $waste) {
                $type = ucfirst($waste['type']);
                $weight = (float) ($waste['estimated_weight'] ?? 0);
                
                // If type already exists (from scheduled), add to existing weight
                if (isset($weights[$type])) {
                    $weights[$type] = ($weights[$type] ?? 0) + $weight;
                } else {
                    $weights[$type] = $weight;
                }
            }
        }

        return empty($weights) ? null : $weights;
    }

    /**
     * Helper: Notifikasi ke mitra terdekat
     */
    private function notifyNearbyMitras(PickupSchedule $schedule)
    {
        // TODO: Implement notification logic
        // 1. Find mitras within radius (5-10km) based on coordinates
        // 2. Send push notification via FCM
        // 3. Create notification record in database
        
        Log::info('Notifying mitras for pickup schedule: ' . $schedule->id);
    }
}
