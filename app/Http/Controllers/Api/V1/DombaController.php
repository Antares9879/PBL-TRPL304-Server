<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\StatusDomba;
use App\Enums\StatusImportJob;
use App\Enums\StatusVerifikasi;
use App\Enums\SumberEntri;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\BulkVerifyDombaRequest;
use App\Http\Requests\Api\V1\DeactivateDombaRequest;
use App\Http\Requests\Api\V1\ImportDombaRequest;
use App\Http\Requests\Api\V1\PedigreeDombaRequest;
use App\Http\Requests\Api\V1\StoreDombaRequest;
use App\Http\Requests\Api\V1\UpdateDombaRequest;
use App\Http\Requests\Api\V1\VerifyDombaRequest;
use App\Http\Resources\Api\V1\DombaResource;
use App\Jobs\ImportDombaCsvJob;
use App\Models\Domba;
use App\Models\ImportJob;
use App\Queries\PedigreeQuery;
use App\Services\AuditLogger;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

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
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('tag_id', 'like', "%{$search}%")
                    ->orWhere('nama', 'like', "%{$search}%");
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

        $domba = new Domba($validated);
        // Set default implicit values
        $domba->status = StatusDomba::BreedingStock; // Asumsi dari draft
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

        $oldData = $domba->toArray();
        $domba->fill($validated);

        if (isset($validated['sire_id'])) {
            $domba->sire_id = $validated['sire_id'];
        }
        if (array_key_exists('dam_id', $validated)) {
            $domba->dam_id = $validated['dam_id'];
        }

        $domba->save();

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
        $domba = Domba::find($id);

        if (! $domba) {
            return ApiResponse::error('Resource tidak ditemukan', [], 404);
        }

        $validated = $request->validated();

        $oldData = $domba->toArray();

        // Cek tag_id jika berubah
        if (isset($validated['tag_id']) && $validated['tag_id'] !== $domba->tag_id) {
            $exists = Domba::where('tag_id', $validated['tag_id'])->exists();
            if ($exists) {
                return ApiResponse::error('tag_id sudah digunakan', [], 409);
            }
            $domba->tag_id = $validated['tag_id'];
        }

        $domba->sire_id = $validated['sire_id'] ?? null;
        $domba->dam_id = $validated['dam_id'] ?? null;
        $domba->is_foundation_stock = $validated['is_foundation_stock'] ?? false;
        $domba->status_verifikasi = StatusVerifikasi::Terverifikasi;

        $domba->save();

        $auditLogger->logModelChange(
            $request->user(),
            'verify',
            'domba',
            $domba->id,
            $oldData,
            $domba->toArray()
        );

        return ApiResponse::success(new DombaResource($domba));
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
                        $domba->is_foundation_stock = empty($domba->sire_id) && empty($domba->dam_id);
                        $domba->save();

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
                    $gagal[] = [
                        'id' => $id,
                        'alasan' => $exception->getMessage(),
                    ];
                }
            }
        });

        return ApiResponse::success([
            'berhasil' => $berhasil,
            'gagal' => $gagal,
        ]);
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

    /**
     * @param  int  $id
     */
    public function pedigree(PedigreeDombaRequest $request, $id, PedigreeQuery $pedigreeQuery): JsonResponse
    {
        $domba = Domba::find($id);

        if (! $domba) {
            return ApiResponse::error('Resource tidak ditemukan', [], 404);
        }

        $validated = $request->validated();
        $arah = $validated['arah'] ?? 'leluhur';
        $kedalaman = (int) ($validated['kedalaman'] ?? 4);

        $tree = $pedigreeQuery->getPedigree($id, $arah, $kedalaman);

        if (! $tree) {
            return ApiResponse::error('Gagal memuat silsilah', [], 500);
        }

        // Add kelengkapan_data indicator based on contract (simplified logic here)
        $tree['kelengkapan_data'] = 'sebagian';

        return ApiResponse::success($tree);
    }

    public function import(ImportDombaRequest $request): JsonResponse
    {
        $file = $request->file('file');
        $path = $file->store('imports/domba');

        $job = new ImportJob;
        $job->user_id = $request->user()->id;
        $job->status = StatusImportJob::Processing;
        $job->total_baris = 0;
        $job->berhasil = 0;
        $job->gagal = 0;
        $job->detail_gagal = [];
        $job->save();

        ImportDombaCsvJob::dispatch($job->id, $path);

        return ApiResponse::success([
            'job_id' => $job->id,
            'status' => $job->status->value,
        ], [], 202);
    }

    /**
     * @param  string  $jobId
     */
    public function importStatus($jobId): JsonResponse
    {
        $job = ImportJob::find($jobId);

        if (! $job) {
            return ApiResponse::error('Job tidak ditemukan', [], 404);
        }

        return ApiResponse::success([
            'job_id' => $job->id,
            'status' => $job->status->value,
            'total_baris' => $job->total_baris,
            'berhasil' => $job->berhasil,
            'gagal' => $job->gagal,
        ]);
    }

    /**
     * @param  string  $jobId
     */
    public function importErrors($jobId): JsonResponse
    {
        $job = ImportJob::find($jobId);

        if (! $job) {
            return ApiResponse::error('Job tidak ditemukan', [], 404);
        }

        return ApiResponse::success([
            'job_id' => $job->id,
            'gagal' => $job->gagal,
            'errors' => $job->detail_gagal,
        ]);
    }
}
