<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\StatusDomba;
use App\Enums\StatusVerifikasi;
use App\Enums\SumberEntri;
use App\Http\Controllers\Controller;
use App\Http\Requests\Domba\BulkVerifyDombaRequest;
use App\Http\Requests\Domba\DeactivateDombaRequest;
use App\Http\Requests\Domba\StoreDombaRequest;
use App\Http\Requests\Domba\UpdateDombaRequest;
use App\Http\Requests\Domba\VerifyDombaRequest;
use App\Http\Resources\DombaResource;
use App\Jobs\RecomputeKekerabatanJob;
use App\Models\Domba;
use App\Services\AuditLogger;
use App\Support\ApiResponse;
use App\Support\AturanUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DombaController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = Domba::query();

        // Filters
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }
        if ($request->filled('status_verifikasi')) {
            $query->where('status_verifikasi', $request->status_verifikasi);
        }
        if ($request->filled('jenis_kelamin')) {
            $query->where('jenis_kelamin', $request->jenis_kelamin);
        }
        if ($request->filled('ras')) {
            $query->where('ras', $request->ras);
        }
        if ($request->filled('search')) {
            $search = '%'.AturanUser::escapeLike($request->search).'%';
            $query->where(function ($q) use ($search) {
                $q->where('tag_id', 'like', $search)
                    ->orWhere('nama', 'like', $search);
            });
        }

        // Sort by ID ascending explicitly for cursor pagination consistency
        $query->orderBy('id', 'asc');

        $limit = $request->integer('limit', 20);
        $limit = min($limit, 100);

        $dombas = $query->cursorPaginate($limit);

        return ApiResponse::paginated($dombas, DombaResource::class);
    }

    /**
     * @param  int  $id
     */
    public function show($id): JsonResponse
    {
        $domba = Domba::find($id);

        if (! $domba) {
            return ApiResponse::error('Resource tidak ditemukan', [], 404);
        }

        return ApiResponse::success(new DombaResource($domba));
    }

    public function store(StoreDombaRequest $request, AuditLogger $auditLogger): JsonResponse
    {
        $validated = $request->validated();
        $isAdmin = $request->user()->isAdmin();

        if (! $isAdmin && (array_key_exists('sire_id', $validated)
            || array_key_exists('dam_id', $validated)
            || array_key_exists('is_foundation_stock', $validated))) {
            throw ValidationException::withMessages([
                'sire_id' => ['Tetua domba hanya dapat ditetapkan oleh admin.'],
            ]);
        }

        $sireId = $validated['sire_id'] ?? null;
        $damId = $validated['dam_id'] ?? null;
        $isFoundation = (bool) ($validated['is_foundation_stock'] ?? false);

        if ($isFoundation && ($sireId !== null || $damId !== null)) {
            throw ValidationException::withMessages([
                'is_foundation_stock' => ['Foundation stock tidak boleh memiliki induk.'],
            ]);
        }

        $domba = new Domba($validated);
        $domba->sire_id = $sireId;
        $domba->dam_id = $damId;
        $domba->is_foundation_stock = $isFoundation;
        // Set default implicit values
        $domba->status = StatusDomba::Aktif;
        $domba->status_verifikasi = StatusVerifikasi::Pending;
        $domba->sumber_entri = $request->user()->isAdmin() ? SumberEntri::Admin : SumberEntri::Peternak;

        $domba->save();

        $auditLogger->logModelChange(
            $request->user(),
            'create',
            'domba',
            $domba->id,
            null,
            $domba->toArray()
        );

        return ApiResponse::success(new DombaResource($domba), [], 201);
    }

    /**
     * @param  int  $id
     */
    public function update(UpdateDombaRequest $request, $id, AuditLogger $auditLogger): JsonResponse
    {
        $domba = Domba::find($id);

        if (! $domba) {
            return ApiResponse::error('Resource tidak ditemukan', [], 404);
        }

        $validated = $request->validated();
        if ($validated === []) {
            return ApiResponse::error('Tidak ada data valid untuk diperbarui', [], 422);
        }

        $oldData = $domba->toArray();
        $galatInduk = [];
        if ($domba->sumber_entri === SumberEntri::KelahiranTercatat) {
            foreach (['sire_id', 'dam_id'] as $kolom) {
                if (array_key_exists($kolom, $validated) && $validated[$kolom] !== $oldData[$kolom]) {
                    $galatInduk[$kolom] = ['Tetua domba kelahiran tercatat tidak dapat diubah.'];
                }
            }
            if ($galatInduk !== []) {
                throw ValidationException::withMessages($galatInduk);
            }
        }

        $domba->fill($validated);

        if (isset($validated['status'])) {
            $domba->status = $validated['status'];
        }
        foreach (['sire_id', 'dam_id', 'is_foundation_stock'] as $kolom) {
            if (array_key_exists($kolom, $validated)) {
                $domba->{$kolom} = $validated[$kolom];
            }
        }

        foreach (['sire_id', 'dam_id'] as $kolom) {
            $indukId = $domba->{$kolom};
            if ($indukId !== null && $this->silsilahMencakupDomba((int) $indukId, (int) $domba->getKey())) {
                $galatInduk[$kolom] = ['Tetua tidak boleh menjadi keturunan dari domba ini.'];
            }
        }
        if ($galatInduk !== []) {
            throw ValidationException::withMessages($galatInduk);
        }

        if ($domba->sire_id !== null || $domba->dam_id !== null) {
            if ($domba->is_foundation_stock) {
                throw ValidationException::withMessages([
                    'is_foundation_stock' => ['Foundation stock tidak boleh memiliki induk.'],
                ]);
            }
            $domba->is_foundation_stock = false;
        }

        $domba->save();

        if ($domba->wasChanged(['sire_id', 'dam_id', 'is_foundation_stock'])) {
            dispatch(RecomputeKekerabatanJob::penuh());
        }

        $auditLogger->logModelChange(
            $request->user(),
            'update',
            'domba',
            $domba->id,
            $oldData,
            $domba->toArray()
        );

        return ApiResponse::success(new DombaResource($domba));
    }

    /**
     * @param  int  $id
     */
    public function verify(VerifyDombaRequest $request, $id, AuditLogger $auditLogger): JsonResponse
    {
        $validated = $request->validated();

        return DB::transaction(function () use ($request, $id, $auditLogger, $validated): JsonResponse {
            $domba = Domba::query()->lockForUpdate()->find($id);

            if (! $domba) {
                return ApiResponse::error('Resource tidak ditemukan', [], 404);
            }

            if ($domba->status_verifikasi === StatusVerifikasi::Terverifikasi) {
                return ApiResponse::error('Domba sudah diverifikasi', [], 409);
            }

            $oldData = $domba->toArray();
            $effectiveSireId = array_key_exists('sire_id', $validated) ? $validated['sire_id'] : $domba->sire_id;
            $effectiveDamId = array_key_exists('dam_id', $validated) ? $validated['dam_id'] : $domba->dam_id;
            $effectiveFoundation = array_key_exists('is_foundation_stock', $validated)
                ? (bool) $validated['is_foundation_stock']
                : $domba->is_foundation_stock;

            if ($effectiveFoundation && ($effectiveSireId !== null || $effectiveDamId !== null)) {
                throw ValidationException::withMessages([
                    'is_foundation_stock' => ['Foundation stock tidak boleh memiliki induk.'],
                ]);
            }

            $anakKelahiran = $domba->sumber_entri === SumberEntri::KelahiranTercatat;

            if ($anakKelahiran) {
                // Tetua & flag foundation anak kelahiran berasal dari riwayat perkawinan; verifikasi hanya mengubah status.
                $galat = [];
                foreach (['sire_id', 'dam_id'] as $kolom) {
                    if (($validated[$kolom] ?? null) !== null && (int) $validated[$kolom] !== (int) $domba->{$kolom}) {
                        $galat[$kolom] = ['Tetua anak kelahiran_tercatat tidak dapat diubah lewat verifikasi (diambil dari riwayat perkawinan).'];
                    }
                }
                if (! empty($validated['is_foundation_stock'])) {
                    $galat['is_foundation_stock'] = ['Anak kelahiran_tercatat memiliki tetua tercatat dan tidak dapat dijadikan foundation stock.'];
                }
                if ($domba->tag_id === null && empty($validated['tag_id'])) {
                    $galat['tag_id'] = ['tag_id wajib diisi saat memverifikasi anak kelahiran.'];
                }
                if ($galat !== []) {
                    throw ValidationException::withMessages($galat);
                }
            }

            // Cek tag_id jika berubah  (kode yang sudah ada, tidak diubah)
            if (isset($validated['tag_id']) && $validated['tag_id'] !== $domba->tag_id) {
                $exists = Domba::where('tag_id', $validated['tag_id'])->exists();
                if ($exists) {
                    return ApiResponse::error('tag_id sudah digunakan', [], 409);
                }
                $domba->tag_id = $validated['tag_id'];
            }

            if (! $anakKelahiran) {
                if (array_key_exists('is_foundation_stock', $validated)) {
                    $domba->is_foundation_stock = (bool) $validated['is_foundation_stock'];
                }

                if ($domba->is_foundation_stock) {
                    $domba->sire_id = null;
                    $domba->dam_id = null;
                } else {
                    // NULL atau field yang tidak dikirim tidak boleh menghapus tetua yang sudah tersimpan.
                    if (array_key_exists('sire_id', $validated) && $validated['sire_id'] !== null) {
                        $domba->sire_id = $validated['sire_id'];
                    }
                    if (array_key_exists('dam_id', $validated) && $validated['dam_id'] !== null) {
                        $domba->dam_id = $validated['dam_id'];
                    }
                }
            }
            $domba->status_verifikasi = StatusVerifikasi::Terverifikasi;

            $domba->save();

            // tetua ikut berubah → keturunan yang sudah ada ikut terdampak → penuh; selain itu cukup inkremental
            dispatch($domba->wasChanged(['sire_id', 'dam_id', 'is_foundation_stock']) ? RecomputeKekerabatanJob::penuh() : RecomputeKekerabatanJob::inkremental($domba->id));

            $auditLogger->logModelChange(
                $request->user(),
                'verify',
                'domba',
                $domba->id,
                $oldData,
                $domba->toArray()
            );

            return ApiResponse::success(new DombaResource($domba));
        });
    }

    public function bulkVerify(BulkVerifyDombaRequest $request, AuditLogger $auditLogger): JsonResponse
    {
        $validated = $request->validated();
        $ids = $validated['ids'] ?? [];

        $berhasil = [];
        $gagal = [];

        DB::transaction(function () use ($ids, $request, $auditLogger, &$berhasil, &$gagal): void {
            foreach ($ids as $id) {
                try {
                    DB::transaction(function () use ($id, $request, $auditLogger, &$berhasil): void {
                        $domba = Domba::query()->lockForUpdate()->findOrFail($id);
                        $oldData = $domba->toArray();

                        $domba->status_verifikasi = StatusVerifikasi::Terverifikasi;
                        if ($domba->sire_id !== null || $domba->dam_id !== null) {
                            $domba->is_foundation_stock = false;
                        }
                        $domba->save();

                        dispatch(RecomputeKekerabatanJob::inkremental($domba->id));

                        $auditLogger->logModelChange(
                            $request->user(),
                            'verify',
                            'domba',
                            $domba->id,
                            $oldData,
                            $domba->toArray()
                        );

                        $berhasil[] = $id;
                    });
                } catch (\Throwable $exception) {
                    report($exception);
                    $gagal[] = [
                        'id' => $id,
                        'alasan' => 'Gagal memverifikasi domba. Hubungi admin sistem.',
                    ];
                }
            }
        });

        return ApiResponse::success([
            'berhasil' => $berhasil,
            'gagal' => $gagal,
        ]);
    }

    private function silsilahMencakupDomba(int $mulaiId, int $dombaId): bool
    {
        $dikunjungi = [];
        $menunggu = [$mulaiId];

        while ($menunggu !== []) {
            $id = array_pop($menunggu);

            if ($id === $dombaId) {
                return true;
            }
            if (isset($dikunjungi[$id])) {
                continue;
            }
            $dikunjungi[$id] = true;

            $tetua = Domba::query()->find($id, ['id', 'sire_id', 'dam_id']);
            if ($tetua === null) {
                continue;
            }
            if ($tetua->sire_id !== null) {
                $menunggu[] = (int) $tetua->sire_id;
            }
            if ($tetua->dam_id !== null) {
                $menunggu[] = (int) $tetua->dam_id;
            }
        }

        return false;
    }

    /**
     * @param  int  $id
     */
    public function deactivate(DeactivateDombaRequest $request, $id, AuditLogger $auditLogger): JsonResponse
    {
        $domba = Domba::find($id);

        if (! $domba) {
            return ApiResponse::error('Resource tidak ditemukan', [], 404);
        }

        $validated = $request->validated();

        $oldData = $domba->toArray();
        $domba->status = StatusDomba::NonAktif;
        $domba->save();

        dispatch(RecomputeKekerabatanJob::inkremental($domba->id));   // menghapus pasangannya dari cache

        $auditLogger->logModelChange(
            $request->user(),
            'deactivate',
            'domba',
            $domba->id,
            $oldData,
            ['status' => StatusDomba::NonAktif->value, 'alasan' => $validated['alasan'] ?? null]
        );

        return ApiResponse::success(new DombaResource($domba));
    }
}
