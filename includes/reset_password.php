<?php
// Logika dipindahkan dari halaman asli agar dapat diuji unit. Perilaku tidak diubah.

/** Memvalidasi token reset password. (asal: reset_password.php) */
function cekTokenReset(?PDO $db, string $token): array
{
    $valid = false;
    $email = $error = '';
    if (empty($token)) {
        $error = 'Token tidak valid atau tidak ditemukan.';
    } else {
        try {
            $stmt = $db->prepare("SELECT * FROM password_resets WHERE token = ? AND expires_at > NOW() LIMIT 1");
            $stmt->execute([$token]);
            $reset = $stmt->fetch();

            if ($reset) {
                $valid = true;
                $email = $reset['email'];
            } else {
                $error = 'Link reset tidak valid atau sudah kadaluarsa. Silakan minta link baru.';
            }
        } catch (Exception $e) {
            $error = 'Terjadi kesalahan server.';
        }
    }
    return [$valid, $email, $error];
}

/** Menyimpan password baru. (asal: reset_password.php) */
function prosesResetPassword(array $server, array $post, ?PDO $db, bool $valid, string $email, string $token, string $error): array
{
    $success = '';
    if ($server['REQUEST_METHOD'] === 'POST' && $valid) {
        $password = trim($post['password']      ?? '');
        $konfirm  = trim($post['konfirm_pass']  ?? '');

        if (empty($password) || strlen($password) < 6) {
            $error = 'Password minimal 6 karakter.';
        } elseif ($password !== $konfirm) {
            $error = 'Konfirmasi password tidak cocok.';
        } else {
            try {
                $hash = password_hash($password, PASSWORD_BCRYPT);

                // Update password user
                $upd = $db->prepare("UPDATE users SET password = ? WHERE email = ?");
                $upd->execute([$hash, $email]);

                // Hapus token yang sudah dipakai
                $db->prepare("DELETE FROM password_resets WHERE token = ?")->execute([$token]);

                $success = 'Password berhasil direset! Silakan login dengan password baru.';
                $valid   = false; // Sembunyikan form
            } catch (Exception $e) {
                $error = 'Terjadi kesalahan server. Coba lagi.';
            }
        }
    }
    return [$error, $success, $valid];
}
