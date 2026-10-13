<?php

namespace Tests\Feature;

use App\Enums\RoleUser;
use App\Enums\StatusDomba;
use App\Enums\StatusImportJob;
use App\Enums\StatusUser;
use App\Enums\StatusVerifikasi;
use App\Enums\SumberEntri;
use App\Jobs\ImportDombaCsvJob;
use App\Models\Domba;
use App\Models\ImportJob;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ImportDombaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    public function test_admin_can_upload_csv_to_import_domba()
    {
        Queue::fake();

        $admin = User::factory()->create(['role' => RoleUser::Admin, 'status' => StatusUser::Aktif]);

        $csvContent = "tag_id,nama,jenis_kelamin,tanggal_lahir,ras,kandang\n";
        $csvContent .= "D-IMP-01,Domba 1,jantan,2025-01-01,Garut,A1\n";

        $file = UploadedFile::fake()->createWithContent('data.csv', $csvContent);

        $response = $this->actingAs($admin)->postJson('/api/v1/domba/import', [
            'file' => $file,
        ]);

        $response->assertStatus(202)
            ->assertJsonStructure(['success', 'data' => ['job_id', 'status']]);

        $jobId = $response->json('data.job_id');

        $this->assertDatabaseHas('import_job', [
            'id' => $jobId,
            'status' => StatusImportJob::Processing->value,
            'user_id' => $admin->id,
        ]);

        Queue::assertPushed(ImportDombaCsvJob::class, function ($job) use ($jobId) {
            return $job->jobId === $jobId;
        });
    }

    public function test_import_job_processes_csv_correctly()
    {
        $admin = User::factory()->create(['role' => RoleUser::Admin, 'status' => StatusUser::Aktif]);

        $csvContent = "tag_id,nama,jenis_kelamin,tanggal_lahir,ras,kandang\n";
        $csvContent .= "D-IMP-01,Domba 1,jantan,2025-01-01,Garut,A1\n";
        $csvContent .= "D-IMP-02,Domba 2,betina,2025-02-01,Dorper,A2\n";

        $file = UploadedFile::fake()->createWithContent('import.csv', $csvContent);
        $path = $file->store('imports/domba');

        $job = ImportJob::create([
            'user_id' => $admin->id,
            'status' => StatusImportJob::Processing,
            'total_baris' => 0,
            'berhasil' => 0,
            'gagal' => 0,
            'detail_gagal' => [],
        ]);

        $importJob = new ImportDombaCsvJob($job->id, $path);
        $importJob->handle();

        $job->refresh();

        $this->assertEquals(StatusImportJob::Completed, $job->status);
        $this->assertEquals(2, $job->total_baris);
        $this->assertEquals(2, $job->berhasil);
        $this->assertEquals(0, $job->gagal);

        $this->assertDatabaseHas('domba', [
            'tag_id' => 'D-IMP-01',
            'nama' => 'Domba 1',
            'jenis_kelamin' => 'jantan',
        ]);

        $this->assertDatabaseHas('domba', [
            'tag_id' => 'D-IMP-02',
            'nama' => 'Domba 2',
            'jenis_kelamin' => 'betina',
        ]);
    }

    public function test_import_job_handles_errors_and_duplicates()
    {
        $admin = User::factory()->create(['role' => RoleUser::Admin, 'status' => StatusUser::Aktif]);

        // Buat domba yang sudah ada
        $domba = new Domba;
        $domba->tag_id = 'D-EXIST';
        $domba->jenis_kelamin = 'betina';
        $domba->status = StatusDomba::BreedingStock;
        $domba->status_verifikasi = StatusVerifikasi::Terverifikasi;
        $domba->sumber_entri = SumberEntri::Admin;
        $domba->save();

        $csvContent = "tag_id,nama,jenis_kelamin,tanggal_lahir,ras,kandang\n";
        $csvContent .= "D-EXIST,Domba 1,jantan,2025-01-01,Garut,A1\n"; // Duplicate
        $csvContent .= "D-NEW,Domba 2,betina,2025-02-01,Dorper,A2\n"; // Valid
        $csvContent .= "INVALID_ROW\n"; // Invalid

        $file = UploadedFile::fake()->createWithContent('import2.csv', $csvContent);
        $path = $file->store('imports/domba');

        $job = ImportJob::create([
            'user_id' => $admin->id,
            'status' => StatusImportJob::Processing,
            'total_baris' => 0,
            'berhasil' => 0,
            'gagal' => 0,
            'detail_gagal' => [],
        ]);

        $importJob = new ImportDombaCsvJob($job->id, $path);
        $importJob->handle();

        $job->refresh();

        $this->assertEquals(StatusImportJob::Completed, $job->status);
        $this->assertEquals(3, $job->total_baris);
        $this->assertEquals(1, $job->berhasil);
        $this->assertEquals(2, $job->gagal);

        $this->assertDatabaseHas('domba', [
            'tag_id' => 'D-NEW',
        ]);

        $this->assertCount(2, $job->detail_gagal);
    }

    public function test_can_check_import_status_and_errors()
    {
        $admin = User::factory()->create(['role' => RoleUser::Admin, 'status' => StatusUser::Aktif]);

        $job = ImportJob::create([
            'user_id' => $admin->id,
            'status' => StatusImportJob::Completed,
            'total_baris' => 10,
            'berhasil' => 8,
            'gagal' => 2,
            'detail_gagal' => [
                ['baris' => 2, 'alasan' => 'Error 1'],
                ['baris' => 5, 'alasan' => 'Error 2'],
            ],
        ]);

        $responseStatus = $this->actingAs($admin)->getJson("/api/v1/domba/import/{$job->id}/status");

        $responseStatus->assertStatus(200)
            ->assertJson([
                'success' => true,
                'data' => [
                    'job_id' => $job->id,
                    'status' => 'completed',
                    'total_baris' => 10,
                    'berhasil' => 8,
                    'gagal' => 2,
                ],
            ]);

        $responseErrors = $this->actingAs($admin)->getJson("/api/v1/domba/import/{$job->id}/errors");

        $responseErrors->assertStatus(200)
            ->assertJson([
                'success' => true,
                'data' => [
                    'job_id' => $job->id,
                    'gagal' => 2,
                    'errors' => [
                        ['baris' => 2, 'alasan' => 'Error 1'],
                        ['baris' => 5, 'alasan' => 'Error 2'],
                    ],
                ],
            ]);
    }
}
