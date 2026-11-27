<?php

namespace Tests\Feature\Domba;

use App\Enums\JenisKelamin;
use App\Enums\StatusDomba;
use App\Enums\StatusImportJob;
use App\Enums\StatusVerifikasi;
use App\Enums\SumberEntri;
use App\Jobs\ImportDombaJob;
use App\Jobs\RecomputeKekerabatanJob;
use App\Jobs\RecomputeSkorPerformaJob;
use App\Models\Domba;
use App\Models\ImportJob;
use App\Models\User;
use App\Queries\DombaImportQuery;
use App\Services\DombaImportService;
use App\Support\DombaImportSchema;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;
use RuntimeException;
use Tests\TestCase;

class ImportDombaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    public function test_template_dapat_diunduh_admin_dan_berisi_sheet_data_serta_panduan(): void
    {
        $admin = User::factory()->admin()->create();

        $response = $this->actingAs($admin)->get('/api/v1/domba/import/template');

        $response->assertStatus(200);
        $this->assertStringContainsString(
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            (string) $response->headers->get('Content-Type')
        );

        $tempPath = tempnam(sys_get_temp_dir(), 'dl_tpl_').'.xlsx';
        file_put_contents($tempPath, $response->getFile()->getContent());

        try {
            $reader = new XlsxReader;
            $reader->open($tempPath);
            $sheets = [];
            foreach ($reader->getSheetIterator() as $sheet) {
                $rows = [];
                foreach ($sheet->getRowIterator() as $row) {
                    $rows[] = $row->toArray();
                }
                $sheets[$sheet->getName()] = $rows;
            }
            $reader->close();

            $this->assertArrayHasKey(DombaImportSchema::SHEET_DATA, $sheets);
            $this->assertArrayHasKey(DombaImportSchema::SHEET_PANDUAN, $sheets);
            $this->assertCount(1, $sheets[DombaImportSchema::SHEET_DATA]);
            $this->assertSame(DombaImportSchema::namaKolom(), $sheets[DombaImportSchema::SHEET_DATA][0]);
        } finally {
            @unlink($tempPath);
        }
    }

    public function test_template_ditolak_untuk_peternak_dan_tanpa_token(): void
    {
        $peternak = User::factory()->peternak()->create();

        $this->getJson('/api/v1/domba/import/template')->assertStatus(401);
        $this->actingAs($peternak)->getJson('/api/v1/domba/import/template')->assertStatus(403);
    }

    public function test_upload_menolak_berbagai_file_tidak_valid_dengan_422(): void
    {
        $admin = User::factory()->admin()->create();

        // 1. Terlalu besar (>10 MB)
        $terlaluBesar = UploadedFile::fake()->create('besar.csv', 10241, 'text/csv');
        $this->actingAs($admin)->postJson('/api/v1/domba/import', ['file' => $terlaluBesar])
            ->assertStatus(422)
            ->assertJsonPath('success', false);

        // 2. Ekstensi salah (.xls / .txt)
        $ekstensiSalah = UploadedFile::fake()->createWithContent('data.xls', 'abc');
        $this->actingAs($admin)->postJson('/api/v1/domba/import', ['file' => $ekstensiSalah])
            ->assertStatus(422)
            ->assertJsonStructure(['errors' => ['file']]);

        // 3. Isi tidak cocok ekstensi (CSV diberi ekstensi .xlsx)
        $palsuXlsx = UploadedFile::fake()->createWithContent('palsu.xlsx', "tag_id,jenis_kelamin,tanggal_lahir\nD-1,jantan,2024-01-01\n");
        $this->actingAs($admin)->postJson('/api/v1/domba/import', ['file' => $palsuXlsx])
            ->assertStatus(422)
            ->assertJsonPath('message', 'File import tidak valid');

        // 4. XLSX tanpa sheet Data
        $xlsxTanpaData = $this->buatUploadXlsx('tanpa-data.xlsx', [
            'Lainnya' => [['tag_id', 'jenis_kelamin', 'tanggal_lahir'], ['D-1', 'jantan', '2024-01-01']],
        ]);
        $this->actingAs($admin)->postJson('/api/v1/domba/import', ['file' => $xlsxTanpaData])
            ->assertStatus(422);

        // 5. Header: kolom wajib hilang, kolom asing, kolom ganda
        $headerSalah = UploadedFile::fake()->createWithContent(
            'header-salah.csv',
            "tag_id,TAG_ID,kandnag\nD-1,D-1,A1\n"
        );
        $respHeader = $this->actingAs($admin)->postJson('/api/v1/domba/import', ['file' => $headerSalah])
            ->assertStatus(422);
        $errorsHeader = $respHeader->json('errors.file');
        $this->assertNotEmpty($errorsHeader);

        // 6. Nol baris data
        $nolBaris = UploadedFile::fake()->createWithContent('kosong.csv', "tag_id,jenis_kelamin,tanggal_lahir\n");
        $this->actingAs($admin)->postJson('/api/v1/domba/import', ['file' => $nolBaris])
            ->assertStatus(422);

        // 7. 5.001 baris data
        $lines = ['tag_id,jenis_kelamin,tanggal_lahir'];
        for ($i = 1; $i <= 5001; $i++) {
            $lines[] = "D-{$i},jantan,2024-01-01";
        }
        $terlaluBanyak = UploadedFile::fake()->createWithContent('banyak.csv', implode("\n", $lines));
        $this->actingAs($admin)->postJson('/api/v1/domba/import', ['file' => $terlaluBanyak])
            ->assertStatus(422);
    }

    public function test_upload_csv_titik_koma_mengembalikan_202_dan_mengantrikan_job(): void
    {
        Queue::fake();

        $admin = User::factory()->admin()->create();
        $csv = "tag_id;jenis_kelamin;tanggal_lahir;status\nD-01;jantan;2024-01-01;breeding_stock\n";
        $file = UploadedFile::fake()->createWithContent('import.csv', $csv);

        $response = $this->actingAs($admin)->postJson('/api/v1/domba/import', ['file' => $file]);

        $response->assertStatus(202)
            ->assertJson([
                'success' => true,
                'data' => [
                    'status' => 'queued',
                    'total_baris' => 1,
                ],
            ]);

        $jobId = $response->json('data.job_id');
        $this->assertDatabaseHas('import_job', [
            'id' => $jobId,
            'status' => StatusImportJob::Queued->value,
            'total_baris' => 1,
            'user_id' => $admin->id,
        ]);

        Queue::assertPushed(ImportDombaJob::class, fn (ImportDombaJob $job) => $job->jobId === $jobId);
    }

    public function test_proses_import_sukses_dengan_tetua_terbalik_dan_tetua_di_db(): void
    {
        Queue::fake();

        $admin = User::factory()->admin()->create();
        $sireDb = Domba::factory()->jantan()->create(['tag_id' => 'SIRE-DB']);

        $xlsx = $this->buatUploadXlsx('silsilah.xlsx', [
            'Data' => [
                ['tag_id', 'nama', 'jenis_kelamin', 'tanggal_lahir', 'status', 'sire_tag_id', 'dam_tag_id', 'is_foundation_stock'],
                // Anak muncul sebelum induknya di file
                ['ANAK-01', 'Anak', 'betina', '15/06/2024', '', 'SIRE-DB', 'DAM-FILE', 'tidak'],
                ['DAM-FILE', 'Induk File', 'betina', '2022-01-10', 'breeding_stock', '', '', 'ya'],
            ],
        ]);

        $path = Storage::disk('local')->putFileAs('import-domba', $xlsx, 'job-1.xlsx');
        $job = ImportJob::create([
            'user_id' => $admin->id,
            'status' => StatusImportJob::Queued,
            'total_baris' => 2,
            'berhasil' => 0,
            'gagal' => 0,
            'detail_gagal' => [],
        ]);

        app(DombaImportService::class)->proses($job->id, $path);

        $job->refresh();
        $this->assertSame(StatusImportJob::Completed, $job->status);
        $this->assertSame(2, $job->berhasil);
        $this->assertSame(0, $job->gagal);

        $damFile = Domba::where('tag_id', 'DAM-FILE')->firstOrFail();
        $anak = Domba::where('tag_id', 'ANAK-01')->firstOrFail();

        $this->assertSame(StatusDomba::BreedingStock, $damFile->status);
        $this->assertTrue($damFile->is_foundation_stock);
        $this->assertSame(StatusDomba::Aktif, $anak->status);
        $this->assertSame($sireDb->id, $anak->sire_id);
        $this->assertSame($damFile->id, $anak->dam_id);
        $this->assertSame(StatusVerifikasi::Terverifikasi, $anak->status_verifikasi);
        $this->assertSame(SumberEntri::Admin, $anak->sumber_entri);

        Storage::disk('local')->assertMissing($path);
        Queue::assertPushed(RecomputeKekerabatanJob::class);
        Queue::assertPushed(RecomputeSkorPerformaJob::class);

        $this->assertDatabaseHas('audit_log', [
            'action' => 'bulk_import',
            'object_table' => 'domba',
            'result' => 'success',
            'actor_user_id' => $admin->id,
        ]);
    }

    public function test_proses_partial_duplikat_db_dan_tanpa_recompute_bila_berhasil_nol(): void
    {
        Queue::fake();

        $admin = User::factory()->admin()->create();
        Domba::factory()->create(['tag_id' => 'D-EXIST']);

        $csv = "tag_id,jenis_kelamin,tanggal_lahir\nD-EXIST,jantan,2024-01-01\nD-BAD,invalid,2024-01-01\n";
        $file = UploadedFile::fake()->createWithContent('gagal-semua.csv', $csv);
        $path = Storage::disk('local')->putFileAs('import-domba', $file, 'job-2.csv');

        $job = ImportJob::create([
            'user_id' => $admin->id,
            'status' => StatusImportJob::Queued,
            'total_baris' => 2,
            'berhasil' => 0,
            'gagal' => 0,
            'detail_gagal' => [],
        ]);

        app(DombaImportService::class)->proses($job->id, $path);

        $job->refresh();
        $this->assertSame(StatusImportJob::Completed, $job->status);
        $this->assertSame(0, $job->berhasil);
        $this->assertSame(2, $job->gagal);
        $this->assertStringNotContainsString('SQLSTATE', json_encode($job->detail_gagal));

        Storage::disk('local')->assertMissing($path);
        Queue::assertNotPushed(RecomputeKekerabatanJob::class);
        Queue::assertNotPushed(RecomputeSkorPerformaJob::class);
    }

    public function test_balapan_unik_jatuh_ke_fallback_per_baris_dan_tidak_membocorkan_sqlstate(): void
    {
        Queue::fake();

        $admin = User::factory()->admin()->create();
        $csv = "tag_id,jenis_kelamin,tanggal_lahir\nRACE-1,jantan,2024-01-01\nSAFE-1,betina,2024-01-02\n";
        $file = UploadedFile::fake()->createWithContent('race.csv', $csv);
        $path = Storage::disk('local')->putFileAs('import-domba', $file, 'job-race.csv');

        $job = ImportJob::create([
            'user_id' => $admin->id,
            'status' => StatusImportJob::Queued,
            'total_baris' => 2,
            'berhasil' => 0,
            'gagal' => 0,
            'detail_gagal' => [],
        ]);

        // Simulasikan proses lain menyisipkan RACE-1 tepat setelah Fase B cek tagSudahAda (sebelum Fase C)
        $queryBalapan = new class extends DombaImportQuery
        {
            public function tagSudahAda(array $tagList): array
            {
                $hasil = parent::tagSudahAda($tagList);

                DB::table('domba')->insert([
                    'tag_id' => 'RACE-1',
                    'jenis_kelamin' => JenisKelamin::Jantan->value,
                    'status' => StatusDomba::Aktif->value,
                    'sumber_entri' => SumberEntri::Admin->value,
                    'status_verifikasi' => StatusVerifikasi::Terverifikasi->value,
                ]);

                return $hasil;
            }
        };

        $this->app->instance(DombaImportQuery::class, $queryBalapan);

        app(DombaImportService::class)->proses($job->id, $path);

        $job->refresh();
        $this->assertSame(StatusImportJob::Completed, $job->status);
        $this->assertSame(1, $job->berhasil);
        $this->assertSame(1, $job->gagal);
        $this->assertDatabaseHas('domba', ['tag_id' => 'SAFE-1']);
        $this->assertSame('tag_id sudah digunakan oleh domba lain', $job->detail_gagal[0]['alasan']);
        $this->assertStringNotContainsString('SQLSTATE', json_encode($job->detail_gagal));
    }

    public function test_failed_job_menandai_failed_tanpa_membocorkan_exception_dan_menghapus_file(): void
    {
        $admin = User::factory()->admin()->create();
        $file = UploadedFile::fake()->createWithContent('fail.csv', "tag_id,jenis_kelamin,tanggal_lahir\nD-1,jantan,2024-01-01\n");
        $path = Storage::disk('local')->putFileAs('import-domba', $file, 'job-fail.csv');

        $job = ImportJob::create([
            'user_id' => $admin->id,
            'status' => StatusImportJob::Processing,
            'total_baris' => 1,
            'berhasil' => 0,
            'gagal' => 0,
            'detail_gagal' => [],
        ]);

        $queuedJob = new ImportDombaJob($job->id, $path);
        $queuedJob->failed(new RuntimeException('SQLSTATE[42S22]: rahasia server'));

        $job->refresh();
        $this->assertSame(StatusImportJob::Failed, $job->status);
        $this->assertSame('Import gagal diproses. Hubungi admin sistem.', $job->detail_gagal[0]['alasan']);
        $this->assertStringNotContainsString('SQLSTATE', json_encode($job->detail_gagal));
        Storage::disk('local')->assertMissing($path);

        $this->assertDatabaseHas('audit_log', [
            'action' => 'bulk_import',
            'result' => 'failed',
            'actor_user_id' => $admin->id,
        ]);
    }

    public function test_error_lebih_dari_1000_dipotong_dengan_item_penutup(): void
    {
        Queue::fake();

        $admin = User::factory()->admin()->create();
        $lines = ['tag_id,jenis_kelamin,tanggal_lahir'];
        for ($i = 1; $i <= 1005; $i++) {
            $lines[] = "D-{$i},tidak_valid,2024-01-01";
        }
        $file = UploadedFile::fake()->createWithContent('banyak-error.csv', implode("\n", $lines));
        $path = Storage::disk('local')->putFileAs('import-domba', $file, 'job-1005.csv');

        $job = ImportJob::create([
            'user_id' => $admin->id,
            'status' => StatusImportJob::Queued,
            'total_baris' => 1005,
            'berhasil' => 0,
            'gagal' => 0,
            'detail_gagal' => [],
        ]);

        app(DombaImportService::class)->proses($job->id, $path);

        $job->refresh();
        $this->assertSame(1005, $job->gagal);
        $this->assertCount(1000, $job->detail_gagal);
        $this->assertSame(
            'Hanya 1.000 error pertama yang ditampilkan (total 1005).',
            $job->detail_gagal[999]['alasan']
        );
    }

    public function test_endpoint_status_dan_errors_beserta_otorisasi_dan_404(): void
    {
        $admin = User::factory()->admin()->create();
        $peternak = User::factory()->peternak()->create();

        $job = ImportJob::create([
            'user_id' => $admin->id,
            'status' => StatusImportJob::Processing,
            'total_baris' => 500,
            'berhasil' => 200,
            'gagal' => 3,
            'detail_gagal' => [
                ['baris' => 5, 'tag_id' => 'RA-1', 'kolom' => 'jenis_kelamin', 'alasan' => 'jenis_kelamin harus jantan atau betina'],
            ],
        ]);

        $this->actingAs($admin)->getJson("/api/v1/domba/import/{$job->id}/status")
            ->assertStatus(200)
            ->assertJson([
                'success' => true,
                'data' => [
                    'job_id' => $job->id,
                    'status' => 'processing',
                    'total_baris' => 500,
                    'berhasil' => 200,
                    'gagal' => 3,
                    'baris_diproses' => 203,
                    'detail_gagal_url' => "/domba/import/{$job->id}/errors",
                ],
            ]);

        $this->actingAs($admin)->getJson("/api/v1/domba/import/{$job->id}/errors")
            ->assertStatus(200)
            ->assertJsonPath('data.gagal', 3)
            ->assertJsonPath('data.errors.0.baris', 5);

        $this->actingAs($peternak)->getJson("/api/v1/domba/import/{$job->id}/status")->assertStatus(403);
        $this->actingAs($peternak)->getJson("/api/v1/domba/import/{$job->id}/errors")->assertStatus(403);

        $uuidTidakAda = '00000000-0000-4000-8000-000000000000';
        $this->actingAs($admin)->getJson("/api/v1/domba/import/{$uuidTidakAda}/status")->assertStatus(404);
        $this->actingAs($admin)->getJson('/api/v1/domba/import/bukan-uuid/status')->assertStatus(404);
    }

    /**
     * @param  array<string, list<list<mixed>>>  $sheets
     */
    private function buatUploadXlsx(string $namaFile, array $sheets): UploadedFile
    {
        $base = tempnam(sys_get_temp_dir(), 'up_xlsx_');
        $path = $base.'.xlsx';
        @unlink($base);

        $writer = new XlsxWriter;
        $writer->openToFile($path);

        $pertama = true;
        foreach ($sheets as $namaSheet => $rows) {
            $sheet = $pertama ? $writer->getCurrentSheet() : $writer->addNewSheetAndMakeItCurrent();
            $sheet->setName($namaSheet);
            $pertama = false;

            foreach ($rows as $rowValues) {
                $writer->addRow(Row::fromValues($rowValues));
            }
        }
        $writer->close();

        $konten = file_get_contents($path);
        @unlink($path);

        return UploadedFile::fake()->createWithContent($namaFile, $konten ?: '');
    }
}
