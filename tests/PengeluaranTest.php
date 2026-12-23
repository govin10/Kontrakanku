<?php
declare(strict_types=1);

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

/** Unit Test fitur Kelola Pengeluaran Bersama. Pola tiap test: Arrange - Act - Assert. */
final class PengeluaranTest extends TestCase
{
    use DatabaseDouble;
    private const POST = ['REQUEST_METHOD' => 'POST'];
    private const GET  = ['REQUEST_METHOD' => 'GET'];

    protected function setUp(): void
    {
        $_SESSION = [];
        $this->dijalankan = [];
    }

    private function admin(PDO $db, array $form): array
    {
        $_SESSION['user_id'] = 1;
        return kelolaPengeluaranAdmin(self::POST, $form, $db);
    }

    private function item(string $action, array $ubah = []): array
    {
        return $ubah + ['action' => $action, 'nama_item' => 'Galon', 'jumlah' => '20000',
                        'keterangan' => '', 'tanggal' => '2026-12-20'];
    }

    // TC-01
    // IN : Admin: request GET
    // OUT: Tidak ada pesan; database tidak disentuh
    public function testTc01AdminBukanPost(): void
    {
        $this->assertSame(['', ''], kelolaPengeluaranAdmin(self::GET, [], $this->dbTidakDipakai()));
    }

    // TC-02
    // IN : Admin: add, nama kosong
    // OUT: msg = "Nama item dan jumlah wajib diisi." (danger)
    public function testTc02AdminTambahKosong(): void
    {
        $hasil = $this->admin($this->dbTidakDipakai(), $this->item('add', ['nama_item' => '']));
        $this->assertSame(['Nama item dan jumlah wajib diisi.', 'danger'], $hasil);
    }

    // TC-03
    // IN : Admin: add, data valid
    // OUT: INSERT; msg = "Pengeluaran berhasil ditambahkan!"
    public function testTc03AdminTambah(): void
    {
        $hasil = $this->admin($this->mockDb(), $this->item('add'));
        $this->assertSame(['Pengeluaran berhasil ditambahkan!', 'success'], $hasil);
        $this->assertSame([['Galon', 20000.0, null, '2026-12-20', 1]], $this->parameterUntuk('INSERT'));
    }

    // TC-04
    // IN : Admin: delete, id = 8
    // OUT: DELETE id 8; msg = "Pengeluaran berhasil dihapus."
    public function testTc04AdminHapus(): void
    {
        $hasil = $this->admin($this->mockDb(), ['action' => 'delete', 'id' => '8']);
        $this->assertSame(['Pengeluaran berhasil dihapus.', 'success'], $hasil);
        $this->assertSame([[8]], $this->parameterUntuk('DELETE'));
    }

    // TC-05
    // IN : Admin: delete tanpa id
    // OUT: Tidak ada query; tidak ada pesan
    public function testTc05AdminHapusTanpaId(): void
    {
        $this->assertSame(['', ''], $this->admin($this->dbTidakDipakai(), ['action' => 'delete']));
    }

    // TC-06
    // IN : Penghuni: request GET
    // OUT: Tidak ada pesan; database tidak disentuh
    public function testTc06PenghuniBukanTambah(): void
    {
        $this->assertSame(['', ''], tambahPengeluaranPenghuni(self::GET, [], $this->dbTidakDipakai(), 3));
    }

    // TC-07
    // IN : Penghuni: add_pengeluaran, jumlah = 0
    // OUT: msg = "...wajib diisi dengan benar." (danger)
    public function testTc07PenghuniJumlahNol(): void
    {
        $form = $this->item('add_pengeluaran', ['jumlah' => '0']);
        $hasil = tambahPengeluaranPenghuni(self::POST, $form, $this->dbTidakDipakai(), 3);
        $this->assertSame(['Nama item dan jumlah wajib diisi dengan benar.', 'danger'], $hasil);
    }

    // TC-08
    // IN : Penghuni: add_pengeluaran, data valid
    // OUT: INSERT dengan input_by = id penghuni
    public function testTc08PenghuniTambah(): void
    {
        $hasil = tambahPengeluaranPenghuni(self::POST, $this->item('add_pengeluaran'), $this->mockDb(), 3);
        $this->assertSame(['Pengeluaran berhasil ditambahkan!', 'success'], $hasil);
        $this->assertSame(3, $this->parameterUntuk('INSERT')[0][4]);
    }
}
