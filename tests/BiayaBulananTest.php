<?php
declare(strict_types=1);

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

/** Unit Test fitur Input Biaya Bulanan. Pola tiap test: Arrange - Act - Assert. */
final class BiayaBulananTest extends TestCase
{
    use DatabaseDouble;
    private const POST = ['REQUEST_METHOD' => 'POST'];
    private const GET  = ['REQUEST_METHOD' => 'GET'];

    protected function setUp(): void
    {
        $_SESSION = [];
        $this->dijalankan = [];
    }

    private function simpan(PDO $db, array $ubah = [], int $penghuni = 2, ?callable $sinkron = null): array
    {
        $form = $ubah + ['action' => 'save_biaya', 'bulan' => '12', 'tahun' => '2026', 'total_sewa' => '1000000',
                         'total_listrik' => '200000', 'total_air' => '100000', 'total_wifi' => '300000', 'total_lain' => '0'];
        return simpanBiayaBulanan(self::POST, $form, $db, $penghuni, $sinkron ?? fn() => []);
    }

    // TC-01
    // IN : Request GET (tidak ada action save_biaya)
    // OUT: Tidak ada pesan; database tidak disentuh
    public function testTc01BukanSimpan(): void
    {
        $hasil = simpanBiayaBulanan(self::GET, [], $this->dbTidakDipakai(), 2, fn() => []);
        $this->assertSame(['', ''], $hasil);
    }

    // TC-02
    // IN : POST bulan = 13
    // OUT: msg = "Periode tidak valid." (danger)
    public function testTc02PeriodeTidakValid(): void
    {
        $hasil = $this->simpan($this->dbTidakDipakai(), ['bulan' => '13']);
        $this->assertSame(['Periode tidak valid.', 'danger'], $hasil);
    }

    // TC-03
    // IN : POST periode yang sudah ada di biaya_bulanan
    // OUT: UPDATE; msg = "Biaya berhasil diperbarui!"; sinkron id 4
    public function testTc03PerbaruiBiaya(): void
    {
        $_SESSION['user_id'] = 1;
        $idSinkron = null;
        $db = $this->mockDb(['SELECT id FROM biaya_bulanan' => ['id' => 4]]);
        $hasil = $this->simpan($db, sinkron: function ($d, $id) use (&$idSinkron) { $idSinkron = $id; });
        $this->assertSame(['Biaya berhasil diperbarui!', 'success'], $hasil);
        $this->assertSame(4, $idSinkron);
        $this->assertSame([], $this->parameterUntuk('INSERT'));
    }

    // TC-04
    // IN : POST periode baru, 2 penghuni aktif, total 1.600.000
    // OUT: INSERT; 800.000 per orang; 2 tagihan dibuat
    public function testTc04BiayaBaru(): void
    {
        $_SESSION['user_id'] = 1;
        $db = $this->mockDb(['SELECT id FROM users' => [['id' => 3], ['id' => 4]]]);
        $hasil = $this->simpan($db);
        $this->assertSame(['Biaya berhasil disimpan!', 'success'], $hasil);
        $this->assertEquals(800000, $this->parameterUntuk('INSERT INTO biaya_bulanan')[0][8]);
        $this->assertSame([[3, 7], [4, 7]], $this->parameterUntuk('INSERT IGNORE INTO pembayaran'));
    }

    // TC-05
    // IN : POST periode baru, 0 penghuni aktif
    // OUT: Pembagi dianggap 1; tidak ada tagihan dibuat
    public function testTc05TanpaPenghuni(): void
    {
        $_SESSION['user_id'] = 1;
        $hasil = $this->simpan($this->mockDb(), penghuni: 0);
        $this->assertSame(['Biaya berhasil disimpan!', 'success'], $hasil);
        $this->assertEquals(1600000, $this->parameterUntuk('INSERT INTO biaya_bulanan')[0][8]);
        $this->assertSame([], $this->parameterUntuk('INSERT IGNORE'));
    }

    // TC-06
    // IN : POST valid; query SELECT melempar Exception
    // OUT: msg = "Error: DB error" (danger)
    public function testTc06DatabaseGagal(): void
    {
        $hasil = $this->simpan($this->mockDb([], 'SELECT id FROM biaya_bulanan'));
        $this->assertSame(['Error: DB error', 'danger'], $hasil);
    }
}
