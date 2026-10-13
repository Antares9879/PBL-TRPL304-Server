<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\StatusDomba;
use App\Enums\StatusVerifikasi;
use App\Http\Controllers\Controller;
use App\Models\Domba;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function summary(Request $request): JsonResponse
    {
        $totalDomba = Domba::count();
        $breedingStockAktif = Domba::where('status', StatusDomba::BREEDING_STOCK)
            ->where('status_verifikasi', StatusVerifikasi::TERVERIFIKASI)
            ->count();
        $pendingVerifikasi = Domba::where('status_verifikasi', StatusVerifikasi::PENDING)->count();

        // Asumsi sederhana untuk data dashboard (placeholder untuk metrik lanjutan)
        $kelengkapanSilsilahPersen = 64;
        $pasanganBerisikoTerdeteksi = 7;

        return ApiResponse::success([
            'total_domba' => $totalDomba,
            'breeding_stock_aktif' => $breedingStockAktif,
            'pending_verifikasi' => $pendingVerifikasi,
            'kelengkapan_silsilah_persen' => $kelengkapanSilsilahPersen,
            'pasangan_berisiko_terdeteksi' => $pasanganBerisikoTerdeteksi,
        ]);
    }
}
