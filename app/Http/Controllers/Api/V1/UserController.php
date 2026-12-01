<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\RoleUser;
use App\Enums\StatusUser;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

class UserController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = User::query();

        // Filter role
        if ($request->filled('role')) {
            $query->where('role', $request->role);
        }

        // Filter status
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        // Search name / nama / email
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('nama', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%");
            });
        }

        $query->orderBy('id', 'asc');

        $limit = $request->integer('limit', 20);
        $limit = min(max($limit, 1), 100);

        $users = $query->cursorPaginate($limit);

        // Calculate jumlah_entri per user from performa_domba
        $userIds = $users->pluck('id')->toArray();
        $entriCounts = DB::table('performa_domba')
            ->whereIn('dicatat_oleh', $userIds)
            ->groupBy('dicatat_oleh')
            ->select('dicatat_oleh', DB::raw('count(*) as total'))
            ->pluck('total', 'dicatat_oleh')
            ->toArray();

        $data = $users->map(function ($user) use ($entriCounts) {
            $roleVal = $user->role instanceof RoleUser ? $user->role->value : ($user->role ?? 'peternak');
            $statusVal = $user->status instanceof StatusUser ? $user->status->value : ($user->status ?? 'aktif');

            return [
                'id' => $user->id,
                'nama' => $user->nama,
                'name' => $user->nama, // compatibility alias
                'email' => $user->email,
                'role' => $roleVal,
                'status' => $statusVal,
                'is_active' => $statusVal === 'aktif', // compatibility alias
                'kandang_tugas' => $user->kandang_tugas,
                'jumlah_entri' => (int) ($entriCounts[$user->id] ?? 0),
                'created_at' => $user->created_at?->toIso8601String(),
            ];
        });

        $meta = [
            'next_cursor' => $users->nextCursor()?->encode(),
            'has_more' => $users->hasMorePages(),
        ];

        return ApiResponse::success($data, $meta);
    }

    public function store(Request $request): JsonResponse
    {
        // Support both 'nama' and 'name'
        if ($request->filled('name') && ! $request->filled('nama')) {
            $request->merge(['nama' => $request->input('name')]);
        }
        if ($request->filled('nama') && ! $request->filled('name')) {
            $request->merge(['name' => $request->input('nama')]);
        }

        $validated = $request->validate([
            'nama' => 'required|string|max:150',
            'email' => 'required|string|email|max:150|unique:users,email',
            'password' => 'required|string|min:6',
            'role' => ['required', Rule::in(['admin', 'peternak'])],
            'kandang_tugas' => 'nullable|string|max:255',
            'status' => ['nullable', Rule::in(['aktif', 'non_aktif'])],
        ]);

        $user = new User([
            'nama' => $validated['nama'],
            'email' => $validated['email'],
            'password' => Hash::make($validated['password']),
            'kandang_tugas' => $validated['kandang_tugas'] ?? null,
        ]);

        $user->role = $validated['role'];
        $user->status = $validated['status'] ?? 'aktif';
        $user->save();

        $roleVal = $user->role instanceof RoleUser ? $user->role->value : $user->role;
        $statusVal = $user->status instanceof StatusUser ? $user->status->value : $user->status;

        return ApiResponse::success([
            'id' => $user->id,
            'nama' => $user->nama,
            'name' => $user->nama,
            'email' => $user->email,
            'role' => $roleVal,
            'status' => $statusVal,
            'is_active' => $statusVal === 'aktif',
            'kandang_tugas' => $user->kandang_tugas,
            'jumlah_entri' => 0,
            'created_at' => $user->created_at?->toIso8601String(),
        ], [], 201);
    }

    /**
     * @param  int  $id
     */
    public function update(Request $request, $id): JsonResponse
    {
        $user = User::find($id);

        if (! $user) {
            return ApiResponse::error('Pengguna tidak ditemukan', [], 404);
        }

        // Support both 'nama' and 'name'
        if ($request->filled('name') && ! $request->filled('nama')) {
            $request->merge(['nama' => $request->input('name')]);
        }

        // Support 'is_active' boolean mapping to 'status'
        if ($request->has('is_active') && ! $request->filled('status')) {
            $request->merge(['status' => $request->boolean('is_active') ? 'aktif' : 'non_aktif']);
        }

        $validated = $request->validate([
            'nama' => 'sometimes|string|max:150',
            'email' => ['sometimes', 'email', 'max:150', Rule::unique('users', 'email')->ignore($user->id)],
            'password' => 'nullable|string|min:6',
            'role' => ['sometimes', Rule::in(['admin', 'peternak'])],
            'kandang_tugas' => 'nullable|string|max:255',
            'status' => ['sometimes', Rule::in(['aktif', 'non_aktif'])],
        ]);

        if (isset($validated['nama'])) {
            $user->nama = $validated['nama'];
        }
        if (isset($validated['email'])) {
            $user->email = $validated['email'];
        }
        if (! empty($validated['password'])) {
            $user->password = Hash::make($validated['password']);
        }
        if (isset($validated['role'])) {
            $user->role = $validated['role'];
        }
        if (array_key_exists('kandang_tugas', $validated)) {
            $user->kandang_tugas = $validated['kandang_tugas'];
        }
        if (isset($validated['status'])) {
            $user->status = $validated['status'];
        }

        $user->save();

        $roleVal = $user->role instanceof RoleUser ? $user->role->value : $user->role;
        $statusVal = $user->status instanceof StatusUser ? $user->status->value : $user->status;

        return ApiResponse::success([
            'id' => $user->id,
            'nama' => $user->nama,
            'name' => $user->nama,
            'email' => $user->email,
            'role' => $roleVal,
            'status' => $statusVal,
            'is_active' => $statusVal === 'aktif',
            'kandang_tugas' => $user->kandang_tugas,
            'jumlah_entri' => (int) DB::table('performa_domba')->where('dicatat_oleh', $user->id)->count(),
            'updated_at' => $user->updated_at?->toIso8601String(),
        ]);
    }
}
