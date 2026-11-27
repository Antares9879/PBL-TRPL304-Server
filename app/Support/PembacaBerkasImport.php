<?php

namespace App\Support;

use Generator;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Exception\OpenSpoutException;
use OpenSpout\Common\Helper\EncodingHelper;
use OpenSpout\Reader\CSV\Options as CsvOptions;
use OpenSpout\Reader\CSV\Reader as CsvReader;
use OpenSpout\Reader\XLSX\Options as XlsxOptions;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use RuntimeException;

/**
 * Pembungkus OpenSpout untuk membaca berkas XLSX (sheet Data) dan CSV secara streaming.
 */
final class PembacaBerkasImport
{
    /**
     * Stream baris spreadsheet sebagai pasangan [nomor_baris_1_based => array_sel].
     * Baris 1 selalu dikembalikan (header). Untuk baris >= 2, baris kosong dilewati
     * dan pembacaan berhenti bila ditemukan >= 100 baris kosong berturut-turut.
     *
     * @return Generator<int, array<int, mixed>>
     *
     * @throws RuntimeException bila berkas gagal dibuka atau sheet Data tidak ditemukan
     */
    public function bacaBaris(string $path, string $ekstensi): Generator
    {
        $ekstensiLower = mb_strtolower($ekstensi);

        if ($ekstensiLower === 'xlsx') {
            yield from $this->bacaXlsx($path);

            return;
        }

        if ($ekstensiLower === 'csv') {
            yield from $this->bacaCsv($path);

            return;
        }

        throw new RuntimeException('Format berkas tidak didukung.');
    }

    /**
     * @return Generator<int, array<int, mixed>>
     */
    private function bacaXlsx(string $path): Generator
    {
        $options = new XlsxOptions;
        $options->SHOULD_PRESERVE_EMPTY_ROWS = true;

        $reader = new XlsxReader($options);

        try {
            $reader->open($path);
        } catch (OpenSpoutException $e) {
            throw new RuntimeException('File XLSX tidak dapat dibaca.', 0, $e);
        }

        try {
            $sheetDitemukan = null;
            $targetSheet = mb_strtolower(DombaImportSchema::SHEET_DATA);

            foreach ($reader->getSheetIterator() as $sheet) {
                if (mb_strtolower(trim($sheet->getName())) === $targetSheet) {
                    $sheetDitemukan = $sheet;
                    break;
                }
            }

            if ($sheetDitemukan === null) {
                throw new RuntimeException('Sheet Data tidak ditemukan pada file XLSX.');
            }

            yield from $this->iterasiBaris($sheetDitemukan->getRowIterator());
        } finally {
            $reader->close();
        }
    }

    /**
     * @return Generator<int, array<int, mixed>>
     */
    private function bacaCsv(string $path): Generator
    {
        [$delimiter, $encoding] = $this->deteksiCsv($path);

        $options = new CsvOptions;
        $options->SHOULD_PRESERVE_EMPTY_ROWS = true;
        $options->FIELD_DELIMITER = $delimiter;
        $options->ENCODING = $encoding;

        $reader = new CsvReader($options);

        try {
            $reader->open($path);
        } catch (OpenSpoutException $e) {
            throw new RuntimeException('File CSV tidak dapat dibaca.', 0, $e);
        }

        try {
            foreach ($reader->getSheetIterator() as $sheet) {
                yield from $this->iterasiBaris($sheet->getRowIterator());
                break;
            }
        } finally {
            $reader->close();
        }
    }

    /**
     * @param  iterable<int, Row>  $rowIterator
     * @return Generator<int, array<int, mixed>>
     */
    private function iterasiBaris(iterable $rowIterator): Generator
    {
        $kosongBerturut = 0;

        foreach ($rowIterator as $nomorBaris => $row) {
            $sel = $row->toArray();

            if ($nomorBaris === 1) {
                yield 1 => $sel;

                continue;
            }

            if (AturanImportDomba::barisKosong($sel)) {
                $kosongBerturut++;
                if ($kosongBerturut >= DombaImportSchema::MAKS_BARIS_KOSONG_BERTURUT) {
                    break;
                }

                continue;
            }

            $kosongBerturut = 0;
            yield (int) $nomorBaris => $sel;
        }
    }

    /**
     * Deteksi delimiter (',' atau ';') dan encoding ('UTF-8' atau 'Windows-1252') secara streaming.
     *
     * @return array{0: string, 1: string}
     */
    private function deteksiCsv(string $path): array
    {
        $handle = @fopen($path, 'rb');
        if ($handle === false) {
            throw new RuntimeException('File CSV tidak dapat dibuka.');
        }

        $barisPertama = null;
        $validUtf8 = true;

        try {
            while (($line = fgets($handle)) !== false) {
                if ($barisPertama === null && trim($line, "\xEF\xBB\xBF\r\n \t") !== '') {
                    $barisPertama = $line;
                }

                if ($validUtf8 && ! mb_check_encoding($line, 'UTF-8')) {
                    $validUtf8 = false;
                }
            }
        } finally {
            fclose($handle);
        }

        $delimiter = ',';
        if ($barisPertama !== null) {
            $jumlahTitikKoma = substr_count($barisPertama, ';');
            $jumlahKoma = substr_count($barisPertama, ',');
            if ($jumlahTitikKoma > $jumlahKoma) {
                $delimiter = ';';
            }
        }

        $encoding = $validUtf8 ? EncodingHelper::ENCODING_UTF8 : 'Windows-1252';

        return [$delimiter, $encoding];
    }
}
