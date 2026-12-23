<?php
declare(strict_types=1);

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

/** Unit Test fitur Manajemen Notifikasi. Pola tiap test: Arrange - Act - Assert. */
final class NotifikasiTest extends TestCase
{
    use DatabaseDouble;
    private const POST = ['REQUEST_METHOD' => 'POST'];
    private const GET  = ['REQUEST_METHOD' => 'GET'];

    protected function setUp(): void
    {
        $_SESSION = [];
        $this->dijalankan = [];
    }

    private function kirim(PDO $db, array $form): array
    {
        return prosesNotifikasiAdmin(self::POST, $form, $db);
    }

    private function custom(array $ubah = []): array
    {
        return $ubah + ['action' => 'send_custom', 'judul' => 'Info', 'pesan' => 'Air mati'];
    }

    // TC-01
    // IN : Request GET (halaman notifikasi admin)
    // OUT: Tidak ada pesan; database tidak disentuh
    public function testTc01BukanPost(): void
    {
        $this->assertSame(['', ''], prosesNotifikasiAdmin(self::GET, [], $this->dbTidakDipakai()));
    }

    // TC-02
    // IN : reminder_belum_bayar, biaya bulan ini belum ada
    // OUT: msg = "Biaya bulan ini belum diinput..." (warning)
    public function testTc02PengingatTanpaBiaya(): void
    {
        [$msg, $tipe] = $this->kirim($this->mockDb(), ['action' => 'reminder_belum_bayar']);
        $this->assertStringStartsWith('Biaya bulan ini belum diinput', $msg);
        $this->assertSame('warning', $tipe);
    }

    // TC-03
    // IN : reminder_belum_bayar, tidak ada yang menunggak
    // OUT: msg = "Semua penghuni sudah membayar bulan ini!"
    public function testTc03PengingatSemuaLunas(): void
    {
        $db = $this->mockDb(['FROM biaya_bulanan' => ['id' => 4, 'biaya_per_orang' => 800000], 'FROM users' => []]);
        $hasil = $this->kirim($db, ['action' => 'reminder_belum_bayar']);
        $this->assertSame(['Semua penghuni sudah membayar bulan ini!', 'success'], $hasil);
        $this->assertSame([], $this->parameterUntuk('INSERT'));
    }

    // TC-04
    // IN : reminder_belum_bayar, 2 penghuni menunggak
    // OUT: 2 notifikasi; msg "...dikirim ke 2 penghuni!"
    public function testTc04PengingatTerkirim(): void
    {
        $db = $this->mockDb(['FROM biaya_bulanan' => ['id' => 4, 'biaya_per_orang' => 800000],
                             'FROM users' => [['id' => 3], ['id' => 5]]]);
        $hasil = $this->kirim($db, ['action' => 'reminder_belum_bayar']);
        $this->assertSame(['Pengingat berhasil dikirim ke 2 penghuni!', 'success'], $hasil);
        $this->assertStringContainsString('Rp 800.000', $this->parameterUntuk('INSERT')[0][2]);
    }

    // TC-05
    // IN : send_custom, judul kosong
    // OUT: msg = "Judul dan pesan wajib diisi." (danger)
    public function testTc05CustomKosong(): void
    {
        $hasil = $this->kirim($this->dbTidakDipakai(), $this->custom(['judul' => '']));
        $this->assertSame(['Judul dan pesan wajib diisi.', 'danger'], $hasil);
    }

    // TC-06
    // IN : send_custom, target = all, 2 penghuni aktif
    // OUT: 2 notifikasi; msg "...ke semua penghuni aktif!"
    public function testTc06CustomSemua(): void
    {
        $db = $this->mockDb(['FROM users' => [['id' => 3], ['id' => 5]]]);
        $hasil = $this->kirim($db, $this->custom(['target' => 'all']));
        $this->assertSame(['Notifikasi berhasil dikirim ke semua penghuni aktif!', 'success'], $hasil);
        $this->assertCount(2, $this->parameterUntuk('INSERT'));
    }

    // TC-07
    // IN : send_custom, target = [3, 5]
    // OUT: 2 notifikasi; msg "...ke 2 penghuni!"
    public function testTc07CustomTertentu(): void
    {
        $hasil = $this->kirim($this->mockDb(), $this->custom(['target' => ['3', '5']]));
        $this->assertSame(['Notifikasi berhasil dikirim ke 2 penghuni!', 'success'], $hasil);
        $this->assertSame([[3, 'Info', 'Air mati'], [5, 'Info', 'Air mati']], $this->parameterUntuk('INSERT'));
    }

    // TC-08
    // IN : send_custom "Penghuni Tertentu" tanpa centang (field target tidak terkirim)
    // OUT: Perilaku saat ini: terkirim ke SEMUA penghuni aktif (temuan bug)
    public function testTc08CustomTanpaTarget(): void
    {
        $db = $this->mockDb(['FROM users' => [['id' => 3], ['id' => 5]]]);
        $hasil = $this->kirim($db, $this->custom(['_target_type' => 'specific']));
        $this->assertSame(['Notifikasi berhasil dikirim ke semua penghuni aktif!', 'success'], $hasil);
    }

    // TC-09
    // IN : Penghuni: GET ?mark_all=1
    // OUT: UPDATE semua milik user; redirect /notifikasi.php
    public function testTc09TandaiSemuaDibaca(): void
    {
        $this->assertSame('/notifikasi.php', tandaiNotifikasiDibaca(['mark_all' => '1'], $this->mockDb(), 3));
        $this->assertSame([[3]], $this->parameterUntuk('UPDATE notifikasi'));
    }

    // TC-10
    // IN : Penghuni: GET ?read=12
    // OUT: UPDATE id 12 milik user; redirect /notifikasi.php
    public function testTc10TandaiSatuDibaca(): void
    {
        $this->assertSame('/notifikasi.php', tandaiNotifikasiDibaca(['read' => '12'], $this->mockDb(), 3));
        $this->assertSame([[12, 3]], $this->parameterUntuk('UPDATE notifikasi'));
    }

    // TC-11
    // IN : Penghuni: buka halaman tanpa parameter
    // OUT: null; database tidak disentuh
    public function testTc11TanpaAksiBaca(): void
    {
        $this->assertNull(tandaiNotifikasiDibaca([], $this->dbTidakDipakai(), 3));
    }
}
