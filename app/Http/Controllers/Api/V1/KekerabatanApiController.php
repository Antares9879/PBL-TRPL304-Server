<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\ModeRekomendasi;
use App\Http\Controllers\Controller;
use App\Http\Requests\Kekerabatan\CheckKekerabatanRequest;
use App\Http\Requests\Kekerabatan\RecommendKekerabatanRequest;
use App\Http\Resources\KekerabatanCheckResource;
use App\Http\Resources\KekerabatanRecommendationResource;
use App\Models\Domba;
use App\Services\KekerabatanService;
use App\Services\RekomendasiService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

/** Controller tipis (Modul 7): validasi → service → resource lewat ApiResponse. */
class KekerabatanApiController extends Controller
{
    public function check(CheckKekerabatanRequest $request, KekerabatanService $service): JsonResponse
    {
        $a = Domba::query()->findOrFail($request->integer('domba_a'));
        $b = Domba::query()->findOrFail($request->integer('domba_b'));

        $hasil = $service->cek($a, $b);

        return ApiResponse::success(new KekerabatanCheckResource($hasil), [
            'sumber' => $hasil['sumber'],
            'batasan' => config('kekerabatan.batasan'),
        ]);
    }

    public function recommend(RecommendKekerabatanRequest $request, Domba $domba, RekomendasiService $service): JsonResponse
    {
        $mode = $request->mode();
        $profil = $request->profil();

        $hasil = $service->rekomendasi($domba, $mode, $profil, $request->input('cursor'), $request->limit());

        return ApiResponse::success(
            KekerabatanRecommendationResource::collection($hasil['items']),
            [
                'next_cursor' => $hasil['next_cursor'],
                'has_more' => $hasil['has_more'],
                'mode' => $mode->value,
                'profil' => $mode === ModeRekomendasi::Gabungan ? $profil->value : null,
                'sumber' => $hasil['sumber'],
                'total_kandidat' => $hasil['total_kandidat'],
                'batasan' => config('kekerabatan.batasan'),
            ],
        );
    }
}
