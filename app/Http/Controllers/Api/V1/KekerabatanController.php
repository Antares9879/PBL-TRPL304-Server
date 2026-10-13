<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\StatusDomba;
use App\Http\Controllers\Controller;
use App\Models\Domba;
use App\Services\KekerabatanService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class KekerabatanController extends Controller
{
    public function check(Request $request, KekerabatanService $service): JsonResponse
    {
        $request->validate([
            'domba_a' => 'required|integer|exists:domba,id',
            'domba_b' => 'required|integer|exists:domba,id',
        ]);

        $dombaA = Domba::find($request->domba_a);
        $dombaB = Domba::find($request->domba_b);

        if ($dombaA->jenis_kelamin === $dombaB->jenis_kelamin) {
            return ApiResponse::error('Jenis kelamin tidak boleh sama', [], 400);
        }

        // Kalkulasi F (koefisien inbreeding)
        $sireId = $dombaA->jenis_kelamin === 'jantan' ? $dombaA->id : $dombaB->id;
        $damId = $dombaA->jenis_kelamin === 'betina' ? $dombaA->id : $dombaB->id;

        $nilaiF = $service->hitungInbreeding($sireId, $damId);

        $labelRisiko = 'aman';
        if ($nilaiF > 0.0625) {
            $labelRisiko = 'berisiko';
        } elseif ($nilaiF > 0.0) {
            $labelRisiko = 'waspada';
        }

        $data = [
            'nilai_f' => round($nilaiF, 4),
            'label_risiko' => $labelRisiko,
            'tingkat_kepercayaan_data' => 'tinggi', // Simplified
        ];

        return ApiResponse::success($data);
    }

    public function recommend(Request $request, $dombaId, KekerabatanService $service): JsonResponse
    {
        $domba = Domba::find($dombaId);

        if (! $domba) {
            return ApiResponse::error('Resource tidak ditemukan', [], 404);
        }

        $request->validate([
            'mode' => 'nullable|in:kekerabatan,gabungan',
            'profil' => 'nullable|in:konservatif,seimbang,fokus_mutu',
            'limit' => 'nullable|integer|min:1|max:100',
        ]);

        $mode = $request->query('mode', 'kekerabatan');
        $profil = $request->query('profil', 'seimbang');
        $limit = $request->query('limit', 10);

        // Bobot default untuk gabungan
        $w1 = 0.5; // Kekerabatan (Inbreeding penalty)
        $w2 = 0.5; // Mutu (Skor performa)

        if ($profil === 'konservatif') {
            $w1 = 0.7;
            $w2 = 0.3;
        } elseif ($profil === 'fokus_mutu') {
            $w1 = 0.3;
            $w2 = 0.7;
        }

        // Dapatkan kandidat (lawan jenis, breeding stock)
        $lawanJenis = $domba->jenis_kelamin === 'jantan' ? 'betina' : 'jantan';
        $kandidats = Domba::where('jenis_kelamin', $lawanJenis)
            ->where('status', StatusDomba::BreedingStock)
            ->get();

        // Load skor performa
        $skorMap = DB::table('skor_performa')
            ->whereIn('domba_id', clone $kandidats->pluck('id')->push($domba->id))
            ->pluck('skor_performa', 'domba_id');
        $statusDataMap = DB::table('skor_performa')
            ->whereIn('domba_id', clone $kandidats->pluck('id')->push($domba->id))
            ->pluck('status_data', 'domba_id');

        $hasil = [];
        $skorDombaIni = $skorMap[$domba->id] ?? 0.0;

        foreach ($kandidats as $kandidat) {
            $sireId = $domba->jenis_kelamin === 'jantan' ? $domba->id : $kandidat->id;
            $damId = $domba->jenis_kelamin === 'betina' ? $domba->id : $kandidat->id;

            $f = $service->hitungInbreeding($sireId, $damId);

            $labelRisiko = 'aman';
            if ($f > 0.0625) {
                $labelRisiko = 'berisiko';
            } elseif ($f > 0.0) {
                $labelRisiko = 'waspada';
            }

            // Base response
            $item = [
                'domba_id' => $kandidat->id,
                'tag_id' => $kandidat->tag_id,
                'nilai_f' => round($f, 4),
                'label_risiko' => $labelRisiko,
            ];

            if ($mode === 'gabungan') {
                $skorKandidat = $skorMap[$kandidat->id] ?? 0.0;
                $statusData = $statusDataMap[$kandidat->id] ?? 'tidak_cukup';

                $skorPasangan = ($skorDombaIni + $skorKandidat) / 2;
                $indeksGabungan = ($w1 * (1 - $f)) + ($w2 * $skorPasangan);

                $item['skor_performa'] = round($skorPasangan, 4);
                $item['status_data_performa'] = $statusData;
                $item['indeks_gabungan'] = round($indeksGabungan, 4);
            }

            $hasil[] = $item;
        }

        // Sorting
        usort($hasil, function ($a, $b) use ($mode) {
            if ($mode === 'gabungan') {
                return $b['indeks_gabungan'] <=> $a['indeks_gabungan']; // Descending
            }

            return $a['nilai_f'] <=> $b['nilai_f']; // Ascending (F terkecil)
        });

        // Limit
        $hasil = array_slice($hasil, 0, $limit);

        return ApiResponse::success($hasil, [
            'next_cursor' => null,
            'has_more' => false,
        ]);
    }
}
