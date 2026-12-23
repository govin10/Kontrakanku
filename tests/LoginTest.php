<?php
declare(strict_types=1);

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

/** Unit Test fitur Login. Pola tiap test: Arrange - Act - Assert. */
final class LoginTest extends TestCase
{
    use DatabaseDouble;
    private const POST = ['REQUEST_METHOD' => 'POST'];
    private const GET  = ['REQUEST_METHOD' => 'GET'];

    protected function setUp(): void
    {
        $_SESSION = [];
        $this->dijalankan = [];
    }

    private function akun(string $role, string $status = 'aktif'): array
    {
        return ['id' => 5, 'nama' => 'Budi', 'email' => 'budi@mail.com', 'role' => $role, 'status' => $status,
                'nomor_kamar' => 'A1', 'password' => password_hash('rahasia1', PASSWORD_BCRYPT)];
    }

    private function login(PDO $db, string $email, string $password, array &$session): array
    {
        return prosesLogin(self::POST, ['email' => $email, 'password' => $password], fn() => $db, $session);
    }

    // TC-01
    // IN : Request GET (halaman login dibuka)
    // OUT: Tidak ada pesan, tidak redirect, database tidak disentuh
    public function testTc01BukanPost(): void
    {
        $session = [];
        $db = $this->dbTidakDipakai();
        $hasil = prosesLogin(self::GET, [], fn() => $db, $session);
        $this->assertSame(['', null], $hasil);
    }

    // TC-02
    // IN : POST email dan password kosong
    // OUT: error = "Email dan password wajib diisi."
    public function testTc02FieldKosong(): void
    {
        // Arrange
        $db = $this->dbTidakDipakai();
        $session = [];
        // Act
        $hasil = $this->login($db, '', '', $session);
        // Assert
        $this->assertSame(['Email dan password wajib diisi.', null], $hasil);
    }

    // TC-03
    // IN : POST email tidak ada di tabel users
    // OUT: error = "Email atau password salah."
    public function testTc03EmailTidakTerdaftar(): void
    {
        // Arrange
        $db = $this->mockDb();
        $session = [];
        // Act
        $hasil = $this->login($db, 'budi@mail.com', 'rahasia1', $session);
        // Assert
        $this->assertSame(['Email atau password salah.', null], $hasil);
        $this->assertSame([], $session);
    }

    // TC-04
    // IN : POST email terdaftar, password salah
    // OUT: error = "Email atau password salah."; sesi kosong
    public function testTc04PasswordSalah(): void
    {
        // Arrange
        $db = $this->mockDb(['SELECT' => $this->akun('penghuni')]);
        $session = [];
        // Act
        $hasil = $this->login($db, 'budi@mail.com', 'keliru', $session);
        // Assert
        $this->assertSame(['Email atau password salah.', null], $hasil);
        $this->assertSame([], $session);
    }

    // TC-05
    // IN : POST kredensial benar, status akun nonaktif
    // OUT: error = "Akun Anda telah dinonaktifkan. Hubungi admin."
    public function testTc05AkunNonaktif(): void
    {
        // Arrange
        $db = $this->mockDb(['SELECT' => $this->akun('penghuni', 'nonaktif')]);
        $session = [];
        // Act
        $hasil = $this->login($db, 'budi@mail.com', 'rahasia1', $session);
        // Assert
        $this->assertSame(['Akun Anda telah dinonaktifkan. Hubungi admin.', null], $hasil);
        $this->assertSame([], $session);
    }

    // TC-06
    // IN : POST kredensial benar, role admin
    // OUT: Sesi terisi; redirect /admin/dashboard.php
    public function testTc06AdminBerhasil(): void
    {
        // Arrange
        $db = $this->mockDb(['SELECT' => $this->akun('admin')]);
        $session = [];
        // Act
        $hasil = $this->login($db, 'budi@mail.com', 'rahasia1', $session);
        // Assert
        $this->assertSame(['', '/admin/dashboard.php'], $hasil);
        $this->assertSame(5, $session['user_id']);
        $this->assertSame('admin', $session['role']);
    }

    // TC-07
    // IN : POST kredensial benar, role penghuni
    // OUT: Sesi terisi; redirect /dashboard.php
    public function testTc07PenghuniBerhasil(): void
    {
        // Arrange
        $db = $this->mockDb(['SELECT' => $this->akun('penghuni')]);
        $session = [];
        // Act
        $hasil = $this->login($db, 'budi@mail.com', 'rahasia1', $session);
        // Assert
        $this->assertSame(['', '/dashboard.php'], $hasil);
        $this->assertSame('A1', $session['kamar']);
    }

    // TC-08
    // IN : POST valid, query SELECT melempar Exception
    // OUT: error = "Terjadi kesalahan server."
    public function testTc08DatabaseGagal(): void
    {
        // Arrange
        $db = $this->mockDb([], 'SELECT');
        $session = [];
        // Act
        $hasil = $this->login($db, 'budi@mail.com', 'rahasia1', $session);
        // Assert
        $this->assertSame(['Terjadi kesalahan server.', null], $hasil);
    }
}
