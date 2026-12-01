<?php

namespace App\Services;

use App\Enums\StatusImportJob;
use App\Enums\StatusVerifikasi;
use App\Enums\SumberEntri;
use App\Exceptions\ImportFileInvalidException;
use App\Jobs\ImportDombaJob;
use App\Jobs\RecomputeKekerabatanJob;
use App\Jobs\RecomputeSkorPerformaJob;
use App\Models\ImportJob;
use App\Models\User;
use App\Queries\DombaImportQuery;
use App\Support\AturanImportDomba;
use App\Support\DombaImportSchema;
use App\Support\PembacaBerkasImport;
use App\Support\PerencanaImportDomba;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;
use ZipArchive;

/**
 * Orkestrasi validasi upload, penjadwalan job, dan pemrosesan impor data domba (XLSX/CSV).
 */
class DombaImportService
{
    public function __construct(
        private readonly PembacaBerkasImport $pembaca,
        private readonly DombaImportQuery $query
    ) {}

    /**
     * Validasi sinkron berkas unggahan secara streaming dan kembalikan jumlah baris data.
     *
     * @throws ImportFileInvalidException
     */
    public function validasiUpload(UploadedFile $file): int
    {
        $path = $file->getRealPath() ?: $file->getPathname();
        $ekstensi = mb_strtolower($file->getClientOriginalExtension());

        $this->validasiMagicBytesDanArsip($path, $ekstensi);

        $totalBaris = 0;
        $adaHeader = false;

        try {
            foreach ($this->pembaca->bacaBaris($path, $ekstensi) as $nomorBaris => $sel) {
                if ($nomorBaris === 1) {
                    $adaHeader = true;
                    $hasilHeader = AturanImportDomba::validasiHeader($sel);
                    if (! $hasilHeader['ok']) {
                        throw new ImportFileInvalidException($hasilHeader['galat']);
                    }

                    continue;
                }

                $totalBaris++;
                if ($totalBaris > DombaImportSchema::MAKS_BARIS) {
                    throw new ImportFileInvalidException([
                        'Jumlah baris data melebihi batas maksimal '.number_format(DombaImportSchema::MAKS_BARIS, 0, ',', '.').' baris.',
                    ]);
                }
            }
        } catch (ImportFileInvalidException $e) {
            throw $e;
        } catch (RuntimeException $e) {
            throw new ImportFileInvalidException([$e->getMessage()]);
        }

        if (! $adaHeader) {
            throw new ImportFileInvalidException(['Header file import tidak ditemukan.']);
        }

        if ($totalBaris === 0) {
            throw new ImportFileInvalidException(['File import tidak memiliki baris data.']);
        }

        return $totalBaris;
    }

    /**
     * Buat catatan ImportJob berstatus queued, simpan berkas, dan antrikan ImportDombaJob.
     */
    public function mulai(UploadedFile $file, User $user, int $totalBaris): ImportJob
    {
        $job = ImportJob::create([
            'user_id' => $user->id,
            'status' => StatusImportJob::Queued,
            'total_baris' => $totalBaris,
            'berhasil' => 0,
            'gagal' => 0,
            'detail_gagal' => [],
        ]);

        $ekstensi = mb_strtolower($file->getClientOriginalExtension());
        $path = Storage::disk('local')->putFileAs('import-domba', $file, "{$job->id}.{$ekstensi}");

        if ($path === false) {
            $job->delete();
            throw new RuntimeException('Gagal menyimpan file import.');
        }

        ImportDombaJob::dispatch($job->id, $path);

        return $job;
    }

    /**
     * Jalankan pemrosesan impor di background worker (Fase A baca, Fase B validasi, Fase C insert).
     */
    public function proses(string $jobId, string $filePath): void
    {
        $terpengaruh = ImportJob::where('id', $jobId)
            ->where('status', StatusImportJob::Queued)
            ->update(['status' => StatusImportJob::Processing]);

        if ($terpengaruh === 0) {
            return;
        }

        $importJob = ImportJob::findOrFail($jobId);
        $ekstensi = mb_strtolower(pathinfo($filePath, PATHINFO_EXTENSION));

        try {
            $fullPath = Storage::disk('local')->path($filePath);

            // Fase A — Baca seluruh baris data ke memori (maks 5.000 baris).
            $barisMentah = [];
            $petaHeader = [];
            $semuaTag = [];
            $semuaTagTetua = [];

            foreach ($this->pembaca->bacaBaris($fullPath, $ekstensi) as $nomorBaris => $sel) {
                if ($nomorBaris === 1) {
                    $hasilHeader = AturanImportDomba::validasiHeader($sel);
                    if (! $hasilHeader['ok']) {
                        throw new RuntimeException('Header tidak valid saat pemrosesan job.');
                    }
                    $petaHeader = $hasilHeader['peta'];

                    continue;
                }

                $dataBaris = AturanImportDomba::petakanBaris($sel, $petaHeader);
                $barisMentah[] = [
                    'baris' => $nomorBaris,
                    'data' => $dataBaris,
                ];

                $tag = trim(AturanImportDomba::keString($dataBaris['tag_id'] ?? null));
                if ($tag !== '') {
                    $semuaTag[] = $tag;
                }
                foreach (['sire_tag_id', 'dam_tag_id'] as $kolomTetua) {
                    $tagTetua = trim(AturanImportDomba::keString($dataBaris[$kolomTetua] ?? null));
                    if ($tagTetua !== '') {
                        $semuaTagTetua[] = $tagTetua;
                    }
                }
            }

            // Fase B — Validasi murni seluruh file.
            $tagAda = $this->query->tagSudahAda($semuaTag);
            $tetuaDb = $this->query->tetuaDariTag($semuaTagTetua);
            $rencana = PerencanaImportDomba::rencanakan($barisMentah, $tagAda, $tetuaDb);

            $detailGagal = $rencana['ditolak'];
            $totalGagal = count($detailGagal);
            $totalBerhasil = 0;

            $importJob->gagal = $totalGagal;
            $importJob->detail_gagal = $this->potongError($detailGagal, $totalGagal);
            $importJob->save();

            // Fase C — Insert per level naik, per chunk 100 baris, satu transaksi per chunk.
            $petaTagId = [];
            $tagGagalFaseC = [];

            $perLevel = [];
            foreach ($rencana['diterima'] as $item) {
                $perLevel[$item['level']][] = $item;
            }
            ksort($perLevel);

            foreach ($perLevel as $itemsLevel) {
                foreach (array_chunk($itemsLevel, DombaImportSchema::UKURAN_CHUNK) as $chunk) {
                    $kandidatChunk = [];

                    foreach ($chunk as $item) {
                        $alasanTetuaGagal = $this->cekTetuaGagalFaseC($item, $tagGagalFaseC);
                        if ($alasanTetuaGagal !== null) {
                            [$kolomTetua, $tagTetua] = $alasanTetuaGagal;
                            $detailGagal[] = [
                                'baris' => $item['baris'],
                                'tag_id' => $item['data']['tag_id'],
                                'kolom' => $kolomTetua,
                                'alasan' => "tetua '{$tagTetua}' gagal disimpan",
                            ];
                            $totalGagal++;
                            $tagGagalFaseC[mb_strtolower($item['data']['tag_id'])] = true;

                            continue;
                        }

                        $kandidatChunk[] = $item;
                    }

                    if ($kandidatChunk !== []) {
                        $payloads = [];
                        foreach ($kandidatChunk as $item) {
                            $payloads[] = $this->bangunPayloadInsert($item, $tetuaDb, $petaTagId);
                        }

                        try {
                            DB::transaction(function () use ($payloads): void {
                                $this->query->insertBatch($payloads);
                            });

                            $totalBerhasil += count($kandidatChunk);
                            $tagBaru = array_map(static fn (array $item): string => $item['data']['tag_id'], $kandidatChunk);
                            $petaTagId = array_replace($petaTagId, $this->query->petaTagKeId($tagBaru));
                        } catch (UniqueConstraintViolationException) {
                            // Balapan unik: fallback baris per baris agar baris lain di chunk tetap masuk.
                            foreach ($kandidatChunk as $indeks => $item) {
                                $tagLower = mb_strtolower($item['data']['tag_id']);
                                try {
                                    $idBaru = DB::transaction(fn (): int => $this->query->insertSatuBaris($payloads[$indeks]));
                                    $totalBerhasil++;
                                    $petaTagId[$tagLower] = $idBaru;
                                } catch (UniqueConstraintViolationException) {
                                    $detailGagal[] = [
                                        'baris' => $item['baris'],
                                        'tag_id' => $item['data']['tag_id'],
                                        'kolom' => 'tag_id',
                                        'alasan' => 'tag_id sudah digunakan oleh domba lain',
                                    ];
                                    $totalGagal++;
                                    $tagGagalFaseC[$tagLower] = true;
                                } catch (Throwable $e) {
                                    Log::warning('Gagal menyimpan baris saat fallback import domba', [
                                        'job_id' => $jobId,
                                        'baris' => $item['baris'],
                                        'exception' => $e,
                                    ]);
                                    $detailGagal[] = [
                                        'baris' => $item['baris'],
                                        'tag_id' => $item['data']['tag_id'],
                                        'kolom' => null,
                                        'alasan' => 'Gagal menyimpan baris',
                                    ];
                                    $totalGagal++;
                                    $tagGagalFaseC[$tagLower] = true;
                                }
                            }
                        }
                    }

                    $importJob->berhasil = $totalBerhasil;
                    $importJob->gagal = $totalGagal;
                    $importJob->detail_gagal = $this->potongError($detailGagal, $totalGagal);
                    $importJob->save();
                }
            }

            // Akhir
            $importJob->status = StatusImportJob::Completed;
            $importJob->total_baris = count($barisMentah);
            $importJob->berhasil = $totalBerhasil;
            $importJob->gagal = $totalGagal;
            $importJob->detail_gagal = $this->potongError($detailGagal, $totalGagal);
            $importJob->save();

            if ($totalBerhasil > 0) {
                dispatch(RecomputeKekerabatanJob::penuh());
                dispatch(new RecomputeSkorPerformaJob);
            }

            AuditLogger::log(
                'bulk_import',
                'domba',
                null,
                'success',
                [
                    'job_id' => $importJob->id,
                    'format' => $ekstensi,
                    'total_baris' => $importJob->total_baris,
                    'berhasil' => $totalBerhasil,
                    'gagal' => $totalGagal,
                ],
                actorUserId: $importJob->user_id
            );
        } finally {
            Storage::disk('local')->delete($filePath);
        }
    }

    private function validasiMagicBytesDanArsip(string $path, string $ekstensi): void
    {
        $handle = @fopen($path, 'rb');
        if ($handle === false) {
            throw new ImportFileInvalidException(['File import tidak dapat dibaca.']);
        }

        try {
            $awal = fread($handle, 4);
            if ($awal === false || $awal === '') {
                throw new ImportFileInvalidException(['File import kosong.']);
            }

            if ($ekstensi === 'xlsx') {
                if ($awal !== "PK\x03\x04") {
                    throw new ImportFileInvalidException(['Isi file tidak sesuai dengan format XLSX.']);
                }
            } elseif ($ekstensi === 'csv') {
                if (str_starts_with($awal, 'PK')) {
                    throw new ImportFileInvalidException(['Isi file tidak sesuai dengan format CSV.']);
                }
                if (str_contains($awal, "\x00")) {
                    throw new ImportFileInvalidException(['File CSV mengandung karakter biner tidak valid.']);
                }
                while (! feof($handle)) {
                    $chunk = fread($handle, 8192);
                    if ($chunk !== false && str_contains($chunk, "\x00")) {
                        throw new ImportFileInvalidException(['File CSV mengandung karakter biner tidak valid.']);
                    }
                }
            }
        } finally {
            fclose($handle);
        }

        if ($ekstensi === 'xlsx') {
            $zip = new ZipArchive;
            if ($zip->open($path) !== true) {
                throw new ImportFileInvalidException(['File XLSX bukan arsip yang valid.']);
            }

            try {
                if ($zip->numFiles > DombaImportSchema::MAKS_XLSX_ENTRI) {
                    throw new ImportFileInvalidException(['Arsip XLSX melebihi batas jumlah entri yang diizinkan.']);
                }

                $totalBytes = 0;
                for ($i = 0; $i < $zip->numFiles; $i++) {
                    $stat = $zip->statIndex($i);
                    if ($stat === false) {
                        throw new ImportFileInvalidException(['Metadata arsip XLSX tidak valid.']);
                    }
                    $totalBytes += (int) $stat['size'];
                    if ($totalBytes > DombaImportSchema::MAKS_XLSX_UNCOMPRESSED_BYTES) {
                        throw new ImportFileInvalidException(['Ukuran arsip XLSX setelah diekstrak melebihi batas 100 MB.']);
                    }
                }
            } finally {
                $zip->close();
            }
        }
    }

    /**
     * @param  array<string, mixed>  $item
     * @param  array<string, true>  $tagGagalFaseC
     * @return ?array{0: string, 1: string}
     */
    private function cekTetuaGagalFaseC(array $item, array $tagGagalFaseC): ?array
    {
        if ($item['sire_tag_lower'] !== null && isset($tagGagalFaseC[$item['sire_tag_lower']])) {
            return ['sire_tag_id', (string) $item['data']['sire_tag_id']];
        }

        if ($item['dam_tag_lower'] !== null && isset($tagGagalFaseC[$item['dam_tag_lower']])) {
            return ['dam_tag_id', (string) $item['data']['dam_tag_id']];
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $item
     * @param  array<string, array{id: int, jenis_kelamin: string}>  $tetuaDb
     * @param  array<string, int>  $petaTagId
     * @return array<string, mixed>
     */
    private function bangunPayloadInsert(array $item, array $tetuaDb, array $petaTagId): array
    {
        $data = $item['data'];
        $sireId = null;
        $damId = null;

        if ($item['sire_tag_lower'] !== null) {
            $sireId = $petaTagId[$item['sire_tag_lower']] ?? $tetuaDb[$item['sire_tag_lower']]['id'] ?? null;
        }
        if ($item['dam_tag_lower'] !== null) {
            $damId = $petaTagId[$item['dam_tag_lower']] ?? $tetuaDb[$item['dam_tag_lower']]['id'] ?? null;
        }

        return [
            'tag_id' => $data['tag_id'],
            'nama' => $data['nama'],
            'jenis_kelamin' => $data['jenis_kelamin'],
            'tanggal_lahir' => $data['tanggal_lahir'],
            'ras' => $data['ras'],
            'kandang' => $data['kandang'],
            'status' => $data['status'],
            'sumber_entri' => SumberEntri::Admin->value,
            'status_verifikasi' => StatusVerifikasi::Terverifikasi->value,
            'is_foundation_stock' => $data['is_foundation_stock'] ? 1 : 0,
            'sire_id' => $sireId,
            'dam_id' => $damId,
            'riwayat_perkawinan_id' => null,
        ];
    }

    /**
     * @param  list<array{baris: ?int, tag_id: ?string, kolom: ?string, alasan: string}>  $errors
     * @return list<array{baris: ?int, tag_id: ?string, kolom: ?string, alasan: string}>
     */
    private function potongError(array $errors, int $totalGagal): array
    {
        $maks = DombaImportSchema::MAKS_ERROR_TERSIMPAN;
        if (count($errors) <= $maks) {
            return $errors;
        }

        $terpotong = array_slice($errors, 0, $maks - 1);
        $terpotong[] = [
            'baris' => null,
            'tag_id' => null,
            'kolom' => null,
            'alasan' => 'Hanya '.number_format($maks, 0, ',', '.')." error pertama yang ditampilkan (total {$totalGagal}).",
        ];

        return $terpotong;
    }
}
