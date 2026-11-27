<?php

namespace App\Services;

use App\Support\DombaImportSchema;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Color;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Entity\SheetView;
use OpenSpout\Writer\XLSX\Writer;

/**
 * Menghasilkan berkas template XLSX impor data domba secara runtime dari DombaImportSchema.
 */
final class DombaImportTemplateService
{
    /**
     * Buat berkas template XLSX sementara dan kembalikan path-nya.
     * Pemanggil bertanggung jawab menghapus berkas setelah terkirim (mis. deleteFileAfterSend).
     */
    public function buatTemplateSementara(): string
    {
        $base = tempnam(sys_get_temp_dir(), 'tpl_domba_');
        $path = $base.'.xlsx';
        @unlink($base);

        $writer = new Writer;
        $writer->openToFile($path);

        $this->isiSheetData($writer);
        $this->isiSheetPanduan($writer);

        $writer->close();

        return $path;
    }

    private function isiSheetData(Writer $writer): void
    {
        $sheetData = $writer->getCurrentSheet();
        $sheetData->setName(DombaImportSchema::SHEET_DATA);
        $sheetData->setSheetView((new SheetView)->setFreezeRow(2));

        $headerStyle = (new Style)
            ->setFontBold()
            ->setFontColor(Color::BLACK)
            ->setBackgroundColor('FFE2E8F0');

        $kolom = DombaImportSchema::kolom();
        $namaKolom = [];
        foreach ($kolom as $indeks => $def) {
            $namaKolom[] = $def['nama'];
            $sheetData->setColumnWidth($def['lebar_kolom'], $indeks + 1);
        }

        $writer->addRow(Row::fromValues($namaKolom, $headerStyle));
    }

    private function isiSheetPanduan(Writer $writer): void
    {
        $sheetPanduan = $writer->addNewSheetAndMakeItCurrent();
        $sheetPanduan->setName(DombaImportSchema::SHEET_PANDUAN);

        $sheetPanduan->setColumnWidth(22.0, 1);
        $sheetPanduan->setColumnWidth(14.0, 2);
        $sheetPanduan->setColumnWidth(28.0, 3);
        $sheetPanduan->setColumnWidth(36.0, 4);
        $sheetPanduan->setColumnWidth(20.0, 5);
        $sheetPanduan->setColumnWidth(55.0, 6);
        $sheetPanduan->setColumnWidth(16.0, 7);
        $sheetPanduan->setColumnWidth(16.0, 8);
        $sheetPanduan->setColumnWidth(16.0, 9);
        $sheetPanduan->setColumnWidth(22.0, 10);

        $judulStyle = (new Style)->setFontBold()->setFontSize(13);
        $headerTabelStyle = (new Style)
            ->setFontBold()
            ->setBackgroundColor('FFE2E8F0');

        // 1. Tabel kolom
        $writer->addRow(Row::fromValues(['1. Definisi Kolom'], $judulStyle));
        $writer->addRow(Row::fromValues(['Kolom', 'Wajib', 'Format', 'Nilai yang diterima', 'Contoh', 'Catatan'], $headerTabelStyle));

        foreach (DombaImportSchema::kolom() as $def) {
            $writer->addRow(Row::fromValues([
                $def['nama'],
                $def['wajib'] ? 'Ya' : 'Tidak',
                $def['format'],
                $def['nilai_diterima'],
                $def['contoh'],
                $def['catatan'],
            ]));
        }

        $writer->addRow(Row::fromValues([]));

        // 2. Aturan umum
        $writer->addRow(Row::fromValues(['2. Aturan Umum'], $judulStyle));
        $aturan = [
            'Ukuran file maksimal 10 MB dan maksimal 5.000 baris data (baris kosong total tidak dihitung).',
            'Jangan ubah nama kolom header atau nama sheet "Data".',
            'Urutan kolom bebas, tetapi disarankan mengikuti urutan pada template.',
            'tag_id harus unik (tidak peka huruf besar/kecil). Duplikat dalam file atau tag_id yang sudah ada di sistem akan ditolak.',
            'Impor hanya menambah data baru, tidak menimpa atau mengubah data domba yang sudah ada.',
            'Urutan baris bebas: tetua (sire_tag_id / dam_tag_id) boleh berada di baris mana pun pada file yang sama atau sudah ada di sistem.',
            'Kolom tetua (sire_tag_id, dam_tag_id) diisi dengan tag_id tetua (bukan ID angka database).',
            'Semantik silsilah: baris tanpa tetua dan tanpa is_foundation_stock=ya tersimpan sebagai silsilah belum diketahui (kepercayaan data Modul 7 rendah), berbeda dari foundation stock (is_foundation_stock=ya) yang sengaja tanpa tetua.',
            'Baris yang gagal divalidasi akan dilaporkan per baris dan tidak menggagalkan baris lain yang valid.',
        ];
        foreach ($aturan as $teks) {
            $writer->addRow(Row::fromValues([$teks]));
        }

        $writer->addRow(Row::fromValues([]));

        // 3. Contoh pengisian (hanya di sheet Panduan)
        $writer->addRow(Row::fromValues(['3. Contoh Pengisian (Hanya Referensi — Jangan Salin ke Sheet Data Kecuali Data Asli)'], $judulStyle));
        $writer->addRow(Row::fromValues(DombaImportSchema::namaKolom(), $headerTabelStyle));

        $contohBaris = [
            // Foundation stock jantan
            ['D-FND-01', 'Pejantan Unggul', 'jantan', '2022-03-15', 'Garut', 'Kandang A', 'breeding_stock', '', '', 'ya'],
            // Foundation stock betina
            ['D-FND-02', 'Induk Utama', 'betina', '2022-06-20', 'Dorper', 'Kandang A', 'breeding_stock', '', '', 'ya'],
            // Anak dengan kedua tetua
            ['D-ANK-01', 'Anak Pertama', 'betina', '2024-08-10', 'Cross', 'Kandang B', 'aktif', 'D-FND-01', 'D-FND-02', 'tidak'],
            // Entri tanpa silsilah (bukan foundation)
            ['D-UNK-01', 'Domba Beli Pasar', 'jantan', '2023-11-01', 'Lokal', 'Kandang C', 'aktif', '', '', 'tidak'],
        ];

        foreach ($contohBaris as $baris) {
            $writer->addRow(Row::fromValues($baris));
        }
    }
}
