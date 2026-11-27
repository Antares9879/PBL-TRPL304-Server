<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Domba\ImportDombaRequest;
use App\Http\Resources\ImportJobResource;
use App\Models\ImportJob;
use App\Services\DombaImportService;
use App\Services\DombaImportTemplateService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class DombaImportApiController extends Controller
{
    public function __construct(
        private readonly DombaImportService $importService,
        private readonly DombaImportTemplateService $templateService
    ) {}

    public function template(): BinaryFileResponse
    {
        $path = $this->templateService->buatTemplateSementara();

        return response()->download(
            $path,
            'template-import-domba.xlsx',
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']
        )->deleteFileAfterSend(true);
    }

    public function store(ImportDombaRequest $request): JsonResponse
    {
        $file = $request->file('file');
        $totalBaris = $this->importService->validasiUpload($file);
        $job = $this->importService->mulai($file, $request->user(), $totalBaris);

        return ApiResponse::success([
            'job_id' => $job->id,
            'status' => $job->status->value,
            'total_baris' => $job->total_baris,
        ], [], 202);
    }

    public function status(ImportJob $job): JsonResponse
    {
        Gate::authorize('view', $job);

        return ApiResponse::success(new ImportJobResource($job));
    }

    public function errors(ImportJob $job): JsonResponse
    {
        Gate::authorize('view', $job);

        return ApiResponse::success([
            'job_id' => $job->id,
            'gagal' => $job->gagal,
            'errors' => $job->detail_gagal ?? [],
        ]);
    }
}
