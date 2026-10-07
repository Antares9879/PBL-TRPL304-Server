<?php

namespace Database\Factories;

use App\Enums\JenisKelamin;
use App\Enums\StatusDomba;
use App\Enums\StatusVerifikasi;
use App\Enums\SumberEntri;
use App\Models\Domba;
use App\Models\RiwayatPerkawinan;
use Illuminate\Database\Eloquent\Factories\Factory;
use LogicException;

/**
 * Default: domba DEWASA (3–6 tahun), terverifikasi, status 'aktif', tanpa tetua tercatat
 * (sire_id/dam_id NULL, bukan foundation). Rentang umur ini disengaja agar tetap konsisten
 * dengan RiwayatPerkawinanFactory dan PerformaDombaFactory tanpa konfigurasi tambahan.
 *
 * Factory tidak memvalidasi jenis kelamin tetua pada anakDari() agar test validasi
 * (sire betina, dll.) tetap bisa dibuat. Factory juga mem-bypass $fillable (perilaku bawaan Laravel).
 *
 * @extends Factory<Domba>
 */
class DombaFactory extends Factory
{
    public function definition(): array
    {
        return [
            'tag_id'                => self::tagBaru(),
            'nama'                  => fake()->optional(0.3)->firstName(),
            'jenis_kelamin'         => fake()->randomElement(JenisKelamin::cases()),
            'tanggal_lahir'         => fake()->dateTimeBetween('-6 years', '-3 years')->format('Y-m-d'),
            'ras'                   => fake()->randomElement(['Garut', 'Dorper', 'Texel', 'Cross']),
            'kandang'               => 'Kandang ' . fake()->randomElement(['A', 'B', 'C', 'D', 'E', 'F']),
            'status'                => StatusDomba::Aktif,
            'sumber_entri'          => SumberEntri::Admin,
            'status_verifikasi'     => StatusVerifikasi::Terverifikasi,
            'is_foundation_stock'   => false,
            'sire_id'               => null,
            'dam_id'                => null,
            'riwayat_perkawinan_id' => null,
        ];
    }

    public function jantan(): static
    {
        return $this->state(fn () => ['jenis_kelamin' => JenisKelamin::Jantan]);
    }

    public function betina(): static
    {
        return $this->state(fn () => ['jenis_kelamin' => JenisKelamin::Betina]);
    }

    /** Anak domba (1–6 bulan), belum dewasa. */
    public function muda(): static
    {
        return $this->state(fn () => [
            'tanggal_lahir' => fake()->dateTimeBetween('-6 months', '-1 month')->format('Y-m-d'),
        ]);
    }

    public function breedingStock(): static
    {
        return $this->state(fn () => ['status' => StatusDomba::BreedingStock]);
    }

    public function nonAktif(): static
    {
        return $this->state(fn () => ['status' => StatusDomba::NonAktif]);
    }

    /** Ternak dari luar: sire/dam NULL SECARA SENGAJA (berbeda dari data hilang → F=0, kepercayaan tinggi). */
    public function foundation(): static
    {
        return $this->state(fn () => [
            'is_foundation_stock'   => true,
            'sire_id'               => null,
            'dam_id'                => null,
            'riwayat_perkawinan_id' => null,
        ]);
    }

    /** Entri peternak yang belum diverifikasi: tanpa tag_id dan tanpa tetua (peternak tidak boleh mengirim sire/dam). */
    public function pending(): static
    {
        return $this->state(fn () => [
            'status_verifikasi'     => StatusVerifikasi::Pending,
            'sumber_entri'          => SumberEntri::Peternak,
            'tag_id'                => null,
            'status'                => StatusDomba::Aktif,
            'is_foundation_stock'   => false,
            'sire_id'               => null,
            'dam_id'                => null,
            'riwayat_perkawinan_id' => null,
        ]);
    }

    /** Menjadikan terverifikasi (melengkapi tag_id bila masih kosong, seperti alur verifikasi admin). */
    public function terverifikasi(): static
    {
        return $this->state(fn (array $atribut) => [
            'status_verifikasi' => StatusVerifikasi::Terverifikasi,
            'tag_id'            => $atribut['tag_id'] ?? self::tagBaru(),
        ]);
    }

    /** Menetapkan tetua. Menerima model atau id; menonaktifkan flag foundation agar tidak kontradiktif. */
    public function anakDari(Domba|int|null $sire, Domba|int|null $dam): static
    {
        return $this->state(fn () => [
            'sire_id'             => $sire instanceof Domba ? $sire->getKey() : $sire,
            'dam_id'              => $dam instanceof Domba ? $dam->getKey() : $dam,
            'is_foundation_stock' => false,
        ]);
    }

    /**
     * Anak yang dibuat sistem saat kelahiran dilaporkan (Modul 4): tetua & tanggal lahir
     * diambil dari riwayat, sumber_entri = kelahiran_tercatat, status pending, tanpa tag_id.
     * Sambung ->terverifikasi() bila perlu.
     */
    public function dariKelahiran(RiwayatPerkawinan $riwayat): static
    {
        if ($riwayat->tanggal_kelahiran === null) {
            throw new LogicException('Riwayat perkawinan belum punya tanggal_kelahiran; buat dengan RiwayatPerkawinan::factory()->sudahMelahirkan().');
        }

        return $this->state(fn () => [
            'sumber_entri'          => SumberEntri::KelahiranTercatat,
            'status_verifikasi'     => StatusVerifikasi::Pending,
            'tag_id'                => null,
            'status'                => StatusDomba::Aktif,
            'is_foundation_stock'   => false,
            'riwayat_perkawinan_id' => $riwayat->getKey(),
            'sire_id'               => $riwayat->sire_id,
            'dam_id'                => $riwayat->dam_id,
            'tanggal_lahir'         => $riwayat->tanggal_kelahiran->format('Y-m-d'),
        ]);
    }

    /** Prefix TST- agar tidak bentrok dengan tag DMB-xxxxx milik data simulasi bila factory dipakai di DB dev. */
    private static function tagBaru(): string
    {
        return fake()->unique()->numerify('TST-#####');
    }
}
