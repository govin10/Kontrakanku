<?php
declare(strict_types=1);

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

/** Unit Test fitur Register. Pola tiap test: Arrange - Act - Assert. */
final class RegisterTest extends TestCase
{
    use DatabaseDouble;
    private const POST = ['REQUEST_METHOD' => 'POST'];
    private const GET  = ['REQUEST_METHOD' => 'GET'];

    protected function setUp(): void
    {
        $_SESSION = [];
        $this->dijalankan = [];
    }

    private function daftar(PDO $db, array $ubah = []): array
    {
        $form = $ubah + ['nama' => 'Sari', 'email' => 'sari@mail.com', 'password' => 'rahasia1',
                         'konfirm_pass' => 'rahasia1', 'nomor_kamar' => 'B2'];
        return prosesRegister(self::POST, $form, fn() => $db);
    }

    // TC-01
    // IN : Request GET (halaman registrasi dibuka)
    // OUT: Tidak ada pesan, tidak redirect, database tidak disentuh
    public function testTc01BukanPost(): void
    {
        $db = $this->dbTidakDipakai();
        $this->assertSame(['', null], prosesRegister(self::GET, [], fn() => $db));
    }

    // TC-02
    // IN : POST nama kosong
    // OUT: error = "Semua field wajib diisi."
    public function testTc02FieldKosong(): void
    {
        $hasil = $this->daftar($this->dbTidakDipakai(), ['nama' => '']);
        $this->assertSame(['Semua field wajib diisi.', null], $hasil);
    }

    // TC-03
    // IN : POST email "sari-mail"
    // OUT: error = "Format email tidak valid."
    public function testTc03EmailTidakValid(): void
    {
        $hasil = $this->daftar($this->dbTidakDipakai(), ['email' => 'sari-mail']);
        $this->assertSame(['Format email tidak valid.', null], $hasil);
    }

    // TC-04
    // IN : POST password 5 karakter
    // OUT: error = "Password minimal 6 karakter."
    public function testTc04PasswordPendek(): void
    {
        $hasil = $this->daftar($this->dbTidakDipakai(), ['password' => '12345']);
        $this->assertSame(['Password minimal 6 karakter.', null], $hasil);
    }

    // TC-05
    // IN : POST konfirmasi password berbeda
    // OUT: error = "Konfirmasi password tidak cocok."
    public function testTc05KonfirmasiBeda(): void
    {
        $hasil = $this->daftar($this->dbTidakDipakai(), ['konfirm_pass' => 'berbeda1']);
        $this->assertSame(['Konfirmasi password tidak cocok.', null], $hasil);
    }

    // TC-06
    // IN : POST email yang sudah terdaftar
    // OUT: error = "Email sudah terdaftar..."; tidak ada INSERT
    public function testTc06EmailSudahAda(): void
    {
        $db = $this->mockDb(['SELECT' => ['id' => 9]]);
        $hasil = $this->daftar($db);
        $this->assertSame(['Email sudah terdaftar. Gunakan email lain.', null], $hasil);
        $this->assertSame([], $this->parameterUntuk('INSERT'));
    }

    // TC-07
    // IN : POST semua field valid, email baru
    // OUT: INSERT dengan password ter-hash; redirect /login.php?registered=1
    public function testTc07Berhasil(): void
    {
        $db = $this->mockDb();
        $hasil = $this->daftar($db);
        $this->assertSame(['', '/login.php?registered=1'], $hasil);
        [$nama, $email, $hash, $kamar] = $this->parameterUntuk('INSERT')[0];
        $this->assertSame(['Sari', 'sari@mail.com', 'B2'], [$nama, $email, $kamar]);
        $this->assertTrue(password_verify('rahasia1', $hash));
    }

    // TC-08
    // IN : POST valid, query INSERT melempar Exception
    // OUT: error = "Terjadi kesalahan server."
    public function testTc08DatabaseGagal(): void
    {
        $hasil = $this->daftar($this->mockDb([], 'INSERT'));
        $this->assertSame(['Terjadi kesalahan server.', null], $hasil);
    }
}
