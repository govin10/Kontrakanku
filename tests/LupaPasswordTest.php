<?php
declare(strict_types=1);

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

/** Unit Test fitur Forgot Password. Pola tiap test: Arrange - Act - Assert. */
final class LupaPasswordTest extends TestCase
{
    use DatabaseDouble;
    private const POST = ['REQUEST_METHOD' => 'POST'];
    private const GET  = ['REQUEST_METHOD' => 'GET'];

    protected function setUp(): void
    {
        $_SESSION = [];
        $this->dijalankan = [];
    }

    private function minta(PDO $db, string $email, callable $kirim): array
    {
        return prosesLupaPassword(self::POST, ['email' => $email], fn() => $db, $kirim);
    }

    private function reset(PDO $db, string $password, string $konfirm): array
    {
        return prosesResetPassword(self::POST, ['password' => $password, 'konfirm_pass' => $konfirm],
                                   $db, true, 'budi@mail.com', 'tok123', '');
    }

    // TC-01
    // IN : Request GET ke lupa_password.php
    // OUT: Tidak ada pesan; email tidak dikirim
    public function testTc01BukanPost(): void
    {
        $db = $this->dbTidakDipakai();
        $hasil = prosesLupaPassword(self::GET, [], fn() => $db, fn() => $this->fail('email tidak boleh dikirim'));
        $this->assertSame('', $hasil['error']);
        $this->assertFalse($hasil['email_sent']);
    }

    // TC-02
    // IN : POST email "abc"
    // OUT: error = "Masukkan alamat email yang valid."
    public function testTc02EmailTidakValid(): void
    {
        $hasil = $this->minta($this->dbTidakDipakai(), 'abc', fn() => true);
        $this->assertSame('Masukkan alamat email yang valid.', $hasil['error']);
    }

    // TC-03
    // IN : POST email tidak terdaftar / nonaktif
    // OUT: Pesan samar; tidak ada token; email tidak dikirim
    public function testTc03EmailTidakTerdaftar(): void
    {
        $hasil = $this->minta($this->mockDb(), 'x@mail.com', fn() => $this->fail('email tidak boleh dikirim'));
        $this->assertStringStartsWith('Jika email terdaftar', $hasil['success']);
        $this->assertSame([], $this->parameterUntuk('INSERT'));
    }

    // TC-04
    // IN : POST email aktif; pengiriman berhasil (true)
    // OUT: email_sent = true; link reset tidak ditampilkan
    public function testTc04EmailTerkirim(): void
    {
        $terkirim = [];
        $db = $this->mockDb(['SELECT' => ['id' => 5, 'nama' => 'Budi']]);
        $hasil = $this->minta($db, 'budi@mail.com', function (...$a) use (&$terkirim) {
            $terkirim[] = $a;
            return true;
        });
        $this->assertTrue($hasil['email_sent']);
        $this->assertSame('', $hasil['reset_link']);
        $this->assertCount(1, $terkirim);
        $this->assertStringContainsString('reset_password.php?token=', $terkirim[0][2]);
    }

    // TC-05
    // IN : POST email aktif; pengiriman gagal
    // OUT: mail_error terisi; link reset ditampilkan sebagai fallback
    public function testTc05EmailGagal(): void
    {
        $db = $this->mockDb(['SELECT' => ['id' => 5, 'nama' => 'Budi']]);
        $hasil = $this->minta($db, 'budi@mail.com', fn() => 'SMTP timeout');
        $this->assertFalse($hasil['email_sent']);
        $this->assertSame('SMTP timeout', $hasil['mail_error']);
        $this->assertStringContainsString('token=', $hasil['reset_link']);
    }

    // TC-06
    // IN : POST email valid; query SELECT melempar Exception
    // OUT: error = "Terjadi kesalahan server: DB error"
    public function testTc06PermintaanGagal(): void
    {
        $hasil = $this->minta($this->mockDb([], 'SELECT'), 'budi@mail.com', fn() => true);
        $this->assertSame('Terjadi kesalahan server: DB error', $hasil['error']);
    }

    // TC-07
    // IN : APP_URL terisi "https://contoh.test/"
    // OUT: Link memakai APP_URL tanpa garis miring ganda
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testTc07AppUrlDiatur(): void
    {
        define('APP_URL', 'https://contoh.test/');
        $db = $this->mockDb(['SELECT' => ['id' => 5, 'nama' => 'Budi']]);
        $hasil = $this->minta($db, 'budi@mail.com', fn() => 'SMTP timeout');
        $this->assertStringStartsWith('https://contoh.test/reset_password.php?token=', $hasil['reset_link']);
    }

    // TC-08
    // IN : APP_URL terdefinisi tetapi kosong
    // OUT: Link memakai domain bawaan
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testTc08AppUrlKosong(): void
    {
        define('APP_URL', '');
        $db = $this->mockDb(['SELECT' => ['id' => 5, 'nama' => 'Budi']]);
        $hasil = $this->minta($db, 'budi@mail.com', fn() => 'SMTP timeout');
        $this->assertStringStartsWith('https://kontrakanku.42web.io/reset_password.php?token=', $hasil['reset_link']);
    }

    // TC-09
    // IN : Buka reset_password.php tanpa token
    // OUT: valid = false; error = "Token tidak valid atau tidak ditemukan."
    public function testTc09TokenKosong(): void
    {
        $hasil = cekTokenReset($this->dbTidakDipakai(), '');
        $this->assertSame([false, '', 'Token tidak valid atau tidak ditemukan.'], $hasil);
    }

    // TC-10
    // IN : Token ada dan belum kedaluwarsa
    // OUT: valid = true; email diambil dari token
    public function testTc10TokenSah(): void
    {
        $db = $this->mockDb(['password_resets' => ['email' => 'budi@mail.com']]);
        $this->assertSame([true, 'budi@mail.com', ''], cekTokenReset($db, 'tok123'));
    }

    // TC-11
    // IN : Token tidak ada / kedaluwarsa
    // OUT: valid = false; error = "Link reset tidak valid..."
    public function testTc11TokenKedaluwarsa(): void
    {
        [$valid, , $error] = cekTokenReset($this->mockDb(), 'lama');
        $this->assertFalse($valid);
        $this->assertStringStartsWith('Link reset tidak valid', $error);
    }

    // TC-12
    // IN : Query token melempar Exception
    // OUT: error = "Terjadi kesalahan server."
    public function testTc12CekTokenGagal(): void
    {
        $hasil = cekTokenReset($this->mockDb([], 'SELECT'), 'tok123');
        $this->assertSame([false, '', 'Terjadi kesalahan server.'], $hasil);
    }

    // TC-13
    // IN : POST password baru, tetapi valid = false
    // OUT: Password tidak diubah
    public function testTc13ResetTanpaTokenSah(): void
    {
        $hasil = prosesResetPassword(self::POST, [], $this->dbTidakDipakai(), false, '', '', 'lama');
        $this->assertSame(['lama', '', false], $hasil);
    }

    // TC-14
    // IN : POST password baru 3 karakter
    // OUT: error = "Password minimal 6 karakter."
    public function testTc14PasswordBaruPendek(): void
    {
        $hasil = $this->reset($this->dbTidakDipakai(), '123', '123');
        $this->assertSame(['Password minimal 6 karakter.', '', true], $hasil);
    }

    // TC-15
    // IN : POST konfirmasi tidak sama
    // OUT: error = "Konfirmasi password tidak cocok."
    public function testTc15KonfirmasiBaruBeda(): void
    {
        $hasil = $this->reset($this->dbTidakDipakai(), 'baru123', 'beda123');
        $this->assertSame(['Konfirmasi password tidak cocok.', '', true], $hasil);
    }

    // TC-16
    // IN : POST password baru valid, token sah
    // OUT: Password di-update, token dihapus, form disembunyikan
    public function testTc16ResetBerhasil(): void
    {
        $hasil = $this->reset($this->mockDb(), 'baru123', 'baru123');
        $this->assertSame(['', 'Password berhasil direset! Silakan login dengan password baru.', false], $hasil);
        $this->assertTrue(password_verify('baru123', $this->parameterUntuk('UPDATE users')[0][0]));
        $this->assertSame([['tok123']], $this->parameterUntuk('DELETE FROM password_resets'));
    }

    // TC-17
    // IN : POST valid; query UPDATE melempar Exception
    // OUT: error = "Terjadi kesalahan server. Coba lagi."
    public function testTc17ResetGagal(): void
    {
        $hasil = $this->reset($this->mockDb([], 'UPDATE'), 'baru123', 'baru123');
        $this->assertSame(['Terjadi kesalahan server. Coba lagi.', '', true], $hasil);
    }
}
