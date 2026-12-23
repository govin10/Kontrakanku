<?php
declare(strict_types=1);

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

/** Unit Test fitur Update Status Pembayaran. Pola tiap test: Arrange - Act - Assert. */
final class StatusPembayaranTest extends TestCase
{
    use DatabaseDouble;
    private const POST = ['REQUEST_METHOD' => 'POST'];
    private const GET  = ['REQUEST_METHOD' => 'GET'];

    protected function setUp(): void
    {
        $_SESSION = [];
        $this->dijalankan = [];
    }

    private function ubah(PDO $db, array $ubah, string $aksiSinkron = 'none'): ?string
    {
        $_SESSION['user_id'] = 1;
        $form = $ubah + ['action' => 'update_status', 'user_id' => '3', 'biaya_id' => '4', 'status' => 'lunas',
                         'tanggal_bayar' => '2026-12-20', 'keterangan' => 'tunai',
                         'filter_bulan' => '12', 'filter_tahun' => '2026'];
        return updateStatusPembayaran(self::POST, $form, $db, fn() => ['action' => $aksiSinkron, 'count' => 4]);
    }

    private function semua(PDO $db, string $biayaId): ?string
    {
        $_SESSION['user_id'] = 1;
        $form = ['action' => 'mark_all_lunas', 'biaya_id' => $biayaId, 'filter_bulan' => '12', 'filter_tahun' => '2026'];
        return tandaiSemuaLunas(self::POST, $form, $db, fn() => ['action' => 'inserted', 'count' => 4]);
    }

    // TC-01
    // IN : Request GET ke update status
    // OUT: null; database tidak disentuh
    public function testTc01BukanUpdate(): void
    {
        $this->assertNull(updateStatusPembayaran(self::GET, [], $this->dbTidakDipakai(), fn() => []));
    }

    // TC-02
    // IN : POST update_status, user_id = 0
    // OUT: Tidak ada query; redirect &updated=1
    public function testTc02IdTidakValid(): void
    {
        $url = $this->ubah($this->dbTidakDipakai(), ['user_id' => '0']);
        $this->assertSame('pembayaran.php?bulan=12&tahun=2026&updated=1', $url);
    }

    // TC-03
    // IN : POST status lunas; sinkron = inserted
    // OUT: Simpan lunas + tanggal; redirect &all_lunas=1&auto_count=4
    public function testTc03LunasSemuaSelesai(): void
    {
        $url = $this->ubah($this->mockDb(), [], 'inserted');
        $this->assertSame('pembayaran.php?bulan=12&tahun=2026&all_lunas=1&auto_count=4', $url);
        $this->assertSame([3, 4, 'lunas', '2026-12-20', 'tunai', 1], $this->parameterUntuk('INSERT INTO pembayaran')[0]);
    }

    // TC-04
    // IN : POST status belum; sinkron = removed
    // OUT: tanggal = null; redirect &auto_removed=1
    public function testTc04KembaliBelum(): void
    {
        $url = $this->ubah($this->mockDb(), ['status' => 'belum', 'keterangan' => ''], 'removed');
        $this->assertSame('pembayaran.php?bulan=12&tahun=2026&auto_removed=1', $url);
        $this->assertSame([3, 4, 'belum', null, null, 1], $this->parameterUntuk('INSERT INTO pembayaran')[0]);
    }

    // TC-05
    // IN : POST status lunas tanpa tanggal; sinkron = none
    // OUT: Tanggal = hari ini; redirect &updated=1
    public function testTc05LunasSebagian(): void
    {
        $url = $this->ubah($this->mockDb(), ['tanggal_bayar' => '']);
        $this->assertSame('pembayaran.php?bulan=12&tahun=2026&updated=1', $url);
        $this->assertSame(date('Y-m-d'), $this->parameterUntuk('INSERT INTO pembayaran')[0][3]);
    }

    // TC-06
    // IN : Request GET ke tandai semua lunas
    // OUT: null; database tidak disentuh
    public function testTc06BukanTandaiSemua(): void
    {
        $this->assertNull(tandaiSemuaLunas(self::GET, [], $this->dbTidakDipakai(), fn() => []));
    }

    // TC-07
    // IN : POST mark_all_lunas, biaya_id = 0
    // OUT: null; database tidak disentuh
    public function testTc07BiayaTidakValid(): void
    {
        $this->assertNull($this->semua($this->dbTidakDipakai(), '0'));
    }

    // TC-08
    // IN : POST mark_all_lunas, 2 penghuni aktif
    // OUT: 2 baris pembayaran; redirect &all_lunas=1&auto_count=4
    public function testTc08TandaiSemua(): void
    {
        $db = $this->mockDb(['SELECT id FROM users' => [['id' => 3], ['id' => 5]]]);
        $this->assertSame('pembayaran.php?bulan=12&tahun=2026&all_lunas=1&auto_count=4', $this->semua($db, '4'));
        $this->assertSame([[3, 4, 1], [5, 4, 1]], $this->parameterUntuk('INSERT INTO pembayaran'));
    }
}
