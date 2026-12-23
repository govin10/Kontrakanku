<?php
// Logika dipindahkan dari halaman asli agar dapat diuji unit. Perilaku tidak diubah.

/** Proses form login. (asal: login.php) */
function prosesLogin(array $server, array $post, callable $getDb, array &$session): array
{
    $error = '';
    if ($server['REQUEST_METHOD'] === 'POST') {
        $email    = trim($post['email']    ?? '');
        $password = trim($post['password'] ?? '');

        if (empty($email) || empty($password)) {
            $error = 'Email dan password wajib diisi.';
        } else {
            try {
                $db   = $getDb();
                $stmt = $db->prepare("SELECT * FROM users WHERE email = ? LIMIT 1");
                $stmt->execute([$email]);
                $user = $stmt->fetch();

                if ($user && password_verify($password, $user['password'])) {
                    if ($user['status'] === 'nonaktif') {
                        $error = 'Akun Anda telah dinonaktifkan. Hubungi admin.';
                    } else {
                        $session['user_id'] = $user['id'];
                        $session['nama']    = $user['nama'];
                        $session['email']   = $user['email'];
                        $session['role']    = $user['role'];
                        $session['status']  = $user['status'];
                        $session['kamar']   = $user['nomor_kamar'];

                        if ($user['role'] === 'admin') return ['', '/admin/dashboard.php'];
                        else return ['', '/dashboard.php'];
                    }
                } else {
                    $error = 'Email atau password salah.';
                }
            } catch (Exception $e) {
                $error = 'Terjadi kesalahan server.';
            }
        }
    }
    return [$error, null];
}
