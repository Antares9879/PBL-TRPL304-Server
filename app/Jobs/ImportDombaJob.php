<?php

namespace App\Jobs;

use App\Enums\StatusImportJob;
use App\Models\ImportJob;
use App\Services\AuditLogger;
use App\Services\DombaImportService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

class ImportDombaJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 300;

    public int $tries = 1;

    public function __construct(
        public string $jobId,
        public string $filePath
    ) {}

    public function handle(DombaImportService $service): void
    {
        $service->proses($this->jobId, $this->filePath);
    }

    public function failed(Throwable $e): void
    {
        Log::error('ImportDombaJob gagal diproses', [
            'job_id' => $this->jobId,
            'exception' => $e,
        ]);

        $importJob = ImportJob::find($this->jobId);
        if ($importJob !== null) {
            $importJob->status = StatusImportJob::Failed;
            $importJob->detail_gagal = [
                [
                    'baris' => null,
                    'tag_id' => null,
                    'kolom' => null,
                    'alasan' => 'Import gagal diproses. Hubungi admin sistem.',
                ],
            ];
            $importJob->save();
        }

        Storage::disk('local')->delete($this->filePath);

        $format = mb_strtolower(pathinfo($this->filePath, PATHINFO_EXTENSION));
        AuditLogger::log(
            'bulk_import',
            'domba',
            null,
            'failed',
            [
                'job_id' => $this->jobId,
                'format' => $format,
            ],
            actorUserId: $importJob?->user_id
        );
    }
}
