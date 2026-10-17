<?php

namespace App\Jobs;

use App\Enums\StatusDomba;
use App\Enums\StatusImportJob;
use App\Enums\StatusVerifikasi;
use App\Enums\SumberEntri;
use App\Models\Domba;
use App\Models\ImportJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

class ImportDombaCsvJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * Create a new job instance.
     */
    public function __construct(
        public string $jobId,
        public string $filePath
    ) {}

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        $importJob = ImportJob::find($this->jobId);

        if (! $importJob || $importJob->status !== StatusImportJob::Processing) {
            return;
        }

        try {
            $path = Storage::path($this->filePath);

            if (! file_exists($path)) {
                throw new \Exception('File CSV tidak ditemukan.');
            }

            $handle = fopen($path, 'r');
            $header = fgetcsv($handle); // Skip header

            $total = 0;
            $berhasil = 0;
            $gagal = 0;
            $errors = [];

            while (($row = fgetcsv($handle)) !== false) {
                // Expected format: tag_id, nama, jenis_kelamin, tanggal_lahir, ras, kandang
                $total++;

                try {
                    if (count($row) < 3) {
                        throw new \Exception('Kolom tidak lengkap');
                    }

                    $tagId = $row[0];
                    if (Domba::where('tag_id', $tagId)->exists()) {
                        throw new \Exception("tag_id '$tagId' sudah terdaftar");
                    }

                    $domba = new Domba;
                    $domba->tag_id = $tagId;
                    $domba->nama = $row[1] ?? null;
                    $domba->jenis_kelamin = $row[2] ?? 'betina';
                    $domba->tanggal_lahir = ! empty($row[3]) ? date('Y-m-d', strtotime($row[3])) : null;
                    $domba->ras = $row[4] ?? null;
                    $domba->kandang = $row[5] ?? null;

                    $domba->status = StatusDomba::BreedingStock;
                    $domba->status_verifikasi = StatusVerifikasi::Terverifikasi; // Import by admin auto verified
                    $domba->sumber_entri = SumberEntri::Admin;

                    $domba->save();

                    $berhasil++;
                } catch (Throwable $e) {
                    $gagal++;
                    $errors[] = [
                        'baris' => $total + 1,
                        'tag_id' => $row[0] ?? 'N/A',
                        'alasan' => $e->getMessage(),
                    ];
                }
            }
            fclose($handle);

            $importJob->status = StatusImportJob::Completed;
            $importJob->total_baris = $total;
            $importJob->berhasil = $berhasil;
            $importJob->gagal = $gagal;
            $importJob->detail_gagal = $errors;
            $importJob->save();

            dispatch(RecomputeKekerabatanJob::penuh());
            dispatch(new RecomputeSkorPerformaJob);

            Storage::delete($this->filePath);

        } catch (Throwable $e) {
            Log::error('ImportDombaCsvJob error: '.$e->getMessage());

            if ($importJob) {
                $importJob->status = StatusImportJob::Failed;
                $importJob->detail_gagal = [
                    ['baris' => 0, 'alasan' => 'Fatal error: '.$e->getMessage()],
                ];
                $importJob->save();
            }
        }
    }
}
