<?php
// Logika dipindahkan dari halaman asli agar dapat diuji unit. Perilaku tidak diubah.

/** Membuat token reset dan mengirim email. (asal: lupa_password.php) */
function prosesLupaPassword(array $server, array $post, callable $getDb, callable $kirimEmail): array
{
    $error = $success = $mail_error = $reset_link = '';
    $email_sent = false;
    if ($server['REQUEST_METHOD'] === 'POST') {
        $email = trim($post['email'] ?? '');

        if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Masukkan alamat email yang valid.';
        } else {
            try {
                $db   = $getDb();
                $stmt = $db->prepare("SELECT id, nama FROM users WHERE email = ? AND status = 'aktif' LIMIT 1");
                $stmt->execute([$email]);
                $user = $stmt->fetch();

                if ($user) {
                    // Hapus token lama untuk email ini
                    $db->prepare("DELETE FROM password_resets WHERE email = ?")->execute([$email]);

                    // Buat token baru (valid 1 jam)
                    $token = bin2hex(random_bytes(32));

                    $ins = $db->prepare("INSERT INTO password_resets (email, token, expires_at) VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 1 HOUR))");
                    $ins->execute([$email, $token]);

                    // Buat link reset lengkap menggunakan domain hosting (APP_URL)
                    $appBaseUrl      = defined('APP_URL') && !empty(APP_URL) ? rtrim(APP_URL, '/') : 'https://kontrakanku.42web.io';
                    $reset_link_full = $appBaseUrl . '/reset_password.php?token=' . $token;

                    // Kirim email via PHPMailer
                    $mailResult = $kirimEmail($email, $user['nama'], $reset_link_full);

                    if ($mailResult === true) {
                        $email_sent = true;
                        $success = 'Email reset password telah dikirim ke <strong>' . htmlspecialchars($email) . '</strong>. Periksa kotak masuk (dan folder Spam) Anda.';
                    } else {
                        // Email gagal → tampilkan link sebagai fallback
                        $mail_error = $mailResult;
                        $reset_link = $reset_link_full;
                        $success = 'Link reset berhasil dibuat untuk <strong>' . htmlspecialchars($user['nama']) . '</strong>, namun pengiriman email gagal. Gunakan link di bawah ini.';
                    }
                } else {
                    // Pesan samar agar tidak bocorkan data
                    $success = 'Jika email terdaftar dan aktif, instruksi reset akan dikirim ke email tersebut.';
                }
            } catch (Exception $e) {
                $error = 'Terjadi kesalahan server: ' . $e->getMessage();
            }
        }
    }
    return compact('error', 'success', 'email_sent', 'mail_error', 'reset_link');
}
