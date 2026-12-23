<?php
// Logika dipindahkan dari halaman asli agar dapat diuji unit. Perilaku tidak diubah.

/** Proses form registrasi penghuni. (asal: register.php) */
function prosesRegister(array $server, array $post, callable $getDb): array
{
    $error = '';
    if ($server['REQUEST_METHOD'] === 'POST') {
        $nama     = trim($post['nama']          ?? '');
        $email    = trim($post['email']         ?? '');
        $password = trim($post['password']      ?? '');
        $konfirm  = trim($post['konfirm_pass']  ?? '');
        $kamar    = trim($post['nomor_kamar']   ?? '');

        if (empty($nama) || empty($email) || empty($password) || empty($kamar)) {
            $error = 'Semua field wajib diisi.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Format email tidak valid.';
        } elseif (strlen($password) < 6) {
            $error = 'Password minimal 6 karakter.';
        } elseif ($password !== $konfirm) {
            $error = 'Konfirmasi password tidak cocok.';
        } else {
            try {
                $db   = $getDb();
                $check = $db->prepare("SELECT id FROM users WHERE email = ?");
                $check->execute([$email]);
                if ($check->fetch()) {
                    $error = 'Email sudah terdaftar. Gunakan email lain.';
                } else {
                    $hash = password_hash($password, PASSWORD_BCRYPT);
                    $stmt = $db->prepare(
                        "INSERT INTO users (nama, email, password, role, nomor_kamar, status)
                         VALUES (?, ?, ?, 'penghuni', ?, 'aktif')"
                    );
                    $stmt->execute([$nama, $email, $hash, $kamar]);
                    return ['', '/login.php?registered=1'];
                }
            } catch (Exception $e) {
                $error = 'Terjadi kesalahan server.';
            }
        }
    }
    return [$error, null];
}
