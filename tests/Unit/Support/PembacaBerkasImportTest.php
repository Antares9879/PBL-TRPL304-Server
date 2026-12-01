<?php

namespace Tests\Unit\Support;

use App\Services\DombaImportTemplateService;
use App\Support\DombaImportSchema;
use App\Support\PembacaBerkasImport;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\CSV\Options as CsvWriterOptions;
use OpenSpout\Writer\CSV\Writer as CsvWriter;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/** Menguji PembacaBerkasImport dengan file sementara yang dibuat lewat OpenSpout Writer. */
class PembacaBerkasImportTest extends TestCase
{
    /** @var list<string> */
    private array $fileSementara = [];

    protected function tearDown(): void
    {
        foreach ($this->fileSementara as $file) {
            if (is_file($file)) {
                @unlink($file);
            }
        }

        parent::tearDown();
    }

    public function test_baca_xlsx_dua_sheet_hanya_membaca_sheet_data_dan_berhenti_di_100_baris_kosong(): void
    {
        $path = $this->buatTempPath('xlsx');

        $writer = new XlsxWriter;
        $writer->openToFile($path);

        $sheet1 = $writer->getCurrentSheet();
        $sheet1->setName('Panduan');
        $writer->addRow(Row::fromValues(['Ini panduan, bukan data']));

        $sheet2 = $writer->addNewSheetAndMakeItCurrent();
        $sheet2->setName('Data');
        $writer->addRow(Row::fromValues(['tag_id', 'jenis_kelamin', 'tanggal_lahir']));
        $writer->addRow(Row::fromValues(['D-01', 'jantan', '2024-01-01']));
        for ($i = 0; $i < 105; $i++) {
            $writer->addRow(Row::fromValues(['', '', '']));
        }
        $writer->addRow(Row::fromValues(['D-TERLEWAT', 'betina', '2024-01-02']));
        $writer->close();

        $pembaca = new PembacaBerkasImport;
        $baris = iterator_to_array($pembaca->bacaBaris($path, 'xlsx'));

        $this->assertSame([
            1 => ['tag_id', 'jenis_kelamin', 'tanggal_lahir'],
            2 => ['D-01', 'jantan', '2024-01-01'],
        ], $baris);
    }

    public function test_baca_xlsx_tanpa_sheet_data_melempar_exception(): void
    {
        $path = $this->buatTempPath('xlsx');

        $writer = new XlsxWriter;
        $writer->openToFile($path);
        $writer->getCurrentSheet()->setName('SheetLain');
        $writer->addRow(Row::fromValues(['tag_id']));
        $writer->close();

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Sheet Data tidak ditemukan');

        $pembaca = new PembacaBerkasImport;
        iterator_to_array($pembaca->bacaBaris($path, 'xlsx'));
    }

    public function test_baca_csv_koma_titik_koma_bom_dan_windows_1252(): void
    {
        // 1. CSV koma + BOM
        $pathKoma = $this->buatTempPath('csv');
        $writer = new CsvWriter;
        $writer->openToFile($pathKoma);
        $writer->addRow(Row::fromValues(['tag_id', 'jenis_kelamin', 'tanggal_lahir']));
        $writer->addRow(Row::fromValues(['D-01', 'jantan', '2024-01-01']));
        $writer->close();

        $pembaca = new PembacaBerkasImport;
        $hasilKoma = iterator_to_array($pembaca->bacaBaris($pathKoma, 'csv'));
        $this->assertCount(2, $hasilKoma);
        $this->assertSame('D-01', $hasilKoma[2][0]);

        // 2. CSV titik koma (;)
        $pathTitikKoma = $this->buatTempPath('csv');
        $opt = new CsvWriterOptions;
        $opt->FIELD_DELIMITER = ';';
        $writer2 = new CsvWriter($opt);
        $writer2->openToFile($pathTitikKoma);
        $writer2->addRow(Row::fromValues(['tag_id', 'jenis_kelamin', 'tanggal_lahir']));
        $writer2->addRow(Row::fromValues(['D-02', 'betina', '2024-02-02']));
        $writer2->close();

        $hasilTitikKoma = iterator_to_array($pembaca->bacaBaris($pathTitikKoma, 'csv'));
        $this->assertSame(['D-02', 'betina', '2024-02-02'], $hasilTitikKoma[2]);

        // 3. CSV Windows-1252 (byte 0xE9 = 'é' bukan UTF-8 valid)
        $pathWin = $this->buatTempPath('csv');
        $kontenWin = "tag_id;nama;jenis_kelamin;tanggal_lahir\r\nD-03;Domba \xE9lite;jantan;2024-03-03\r\n";
        file_put_contents($pathWin, $kontenWin);

        $hasilWin = iterator_to_array($pembaca->bacaBaris($pathWin, 'csv'));
        $this->assertSame('Domba élite', $hasilWin[2][1]);
    }

    public function test_template_service_menghasilkan_xlsx_dengan_sheet_data_dan_panduan(): void
    {
        $service = new DombaImportTemplateService;
        $path = $service->buatTemplateSementara();
        $this->fileSementara[] = $path;

        $this->assertFileExists($path);

        $pembaca = new PembacaBerkasImport;
        $barisData = iterator_to_array($pembaca->bacaBaris($path, 'xlsx'));

        $this->assertCount(1, $barisData);
        $this->assertSame(DombaImportSchema::namaKolom(), $barisData[1]);
    }

    private function buatTempPath(string $ext): string
    {
        $base = tempnam(sys_get_temp_dir(), 'imp_test_');
        $path = $base.'.'.$ext;
        @unlink($base);
        $this->fileSementara[] = $path;

        return $path;
    }
}
