<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\StatusDomba;
use App\Enums\StatusVerifikasi;
use App\Enums\SumberEntri;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\LaporkanKelahiranRequest;
use App\Http\Requests\Api\V1\StorePerkawinanRequest;
use App\Http\Resources\Api\V1\PerkawinanResource;
use App\Models\Domba;
use App\Models\PerformaDomba;
use App\Models\RiwayatPerkawinan;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PerkawinanController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = RiwayatPerkawinan::query();
        $query->orderBy('id', 'asc');

        $limit = $request->integer('limit', 20);
        $limit = min($limit, 100);

        $perkawinans = $query->cursorPaginate($limit);

        return ApiResponse::paginated($perkawinans, PerkawinanResource::class);
    }

    public function store(StorePerkawinanRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $perkawinan = new RiwayatPerkawinan($validated);
        $perkawinan->dilaporkan_oleh = $request->user()->id;
        $perkawinan->save();

        return ApiResponse::success(new PerkawinanResource($perkawinan), [], 201);
    }

    /**
     * @param  int  $id
     */
    public function laporkanKelahiran(LaporkanKelahiranRequest $request, $id): JsonResponse
    {
        $perkawinan = RiwayatPerkawinan::find($id);

        if (! $perkawinan) {
            return ApiResponse::error('Resource tidak ditemukan', [], 404);
        }

        if ($perkawinan->tanggal_kelahiran) {
            return ApiResponse::error('Kelahiran sudah dilaporkan', [], 400);
        }

        $validated = $request->validated();
        $user = $request->user();

        $anakTercatat = [];

        DB::transaction(function () use ($validated, $perkawinan, $user, &$anakTercatat) {
            $perkawinan->tanggal_kelahiran = $validated['tanggal_kelahiran'];
            $perkawinan->kondisi_induk = $validated['kondisi_induk'];
            $perkawinan->save();

            $sumberEntri = $user->isAdmin() ? SumberEntri::WEB_ADMIN : SumberEntri::APP_PETERNAK;

            // Random tag prefix untuk anak domba baru yang auto-generated tag-nya
            // (Karena ID belum tahu sebelum save, bisa juga pakai UUID sementara atau tag unik lainnya)
            // Sesuai contoh: tag_id bisa null dulu di form request, jadi digenerate
            foreach ($validated['anak'] as $anakData) {
                // Tentukan status
                $status = ($anakData['kondisi'] === 'mati') ? StatusDomba::NON_AKTIF : StatusDomba::BREEDING_STOCK;

                $domba = new Domba;
                $domba->tag_id = 'NEW-'.Str::random(8); // TBD: Real generation logic
                $domba->jenis_kelamin = $anakData['jenis_kelamin'];
                $domba->tanggal_lahir = $validated['tanggal_kelahiran'];
                $domba->sire_id = $perkawinan->sire_id;
                $domba->dam_id = $perkawinan->dam_id;
                $domba->riwayat_perkawinan_id = $perkawinan->id;
                $domba->status = $status;
                $domba->status_verifikasi = StatusVerifikasi::PENDING;
                $domba->sumber_entri = $sumberEntri;
                $domba->save();

                // Ubah tag_id menjadi ID domba agar unik
                $domba->tag_id = 'D-'.$domba->id;
                $domba->save();

                // Catat performa awal jika ada bobot
                if (isset($anakData['bobot_lahir'])) {
                    $performa = new PerformaDomba;
                    $performa->client_uuid = Str::uuid()->toString();
                    $performa->domba_id = $domba->id;
                    $performa->tanggal_catat = $validated['tanggal_kelahiran'];
                    $performa->berat = $anakData['bobot_lahir'];
                    $performa->dicatat_oleh = $user->id;
                    $performa->save();
                }

                $anakTercatat[] = [
                    'id' => $domba->id,
                    'status_verifikasi' => $domba->status_verifikasi->value,
                ];
            }
        });

        return ApiResponse::success([
            'anak_tercatat' => $anakTercatat,
        ], [], 201);
    }
}
