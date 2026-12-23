<?php
// Logika dipindahkan dari halaman asli agar dapat diuji unit. Perilaku tidak diubah.

/** Kirim pengingat iuran atau pesan custom. (asal: admin/notifikasi.php) */
function prosesNotifikasiAdmin(array $server, array $post, PDO $db): array
{
    $msg = $msgType = '';
    if ($server['REQUEST_METHOD'] === 'POST') {
        $action = $post['action'] ?? '';

        // Kirim pengingat ke semua yang belum bayar bulan ini
        if ($action === 'reminder_belum_bayar') {
            $bulan = (int)date('n');
            $tahun = (int)date('Y');

            $stmtBiaya = $db->prepare("SELECT id, biaya_per_orang FROM biaya_bulanan WHERE bulan=? AND tahun=? LIMIT 1");
            $stmtBiaya->execute([$bulan, $tahun]);
            $biaya = $stmtBiaya->fetch();

            if (!$biaya) {
                $msg = 'Biaya bulan ini belum diinput. Input dulu sebelum kirim pengingat.';
                $msgType = 'warning';
            } else {
                $stmtBelum = $db->prepare(
                    "SELECT u.id FROM users u
                     LEFT JOIN pembayaran p ON p.user_id=u.id AND p.biaya_id=?
                     WHERE u.role='penghuni' AND u.status='aktif'
                     AND (p.status IS NULL OR p.status='belum')"
                );
                $stmtBelum->execute([$biaya['id']]);
                $belumBayar = $stmtBelum->fetchAll();

                if (empty($belumBayar)) {
                    $msg = 'Semua penghuni sudah membayar bulan ini!';
                    $msgType = 'success';
                } else {
                    $insNotif = $db->prepare(
                        "INSERT INTO notifikasi (user_id, judul, pesan) VALUES (?,?,?)"
                    );
                    $judul = "🔔 Pengingat Iuran " . namaBulan($bulan) . " $tahun";
                    $pesan = "Halo! Ini adalah pengingat bahwa iuran kontrakan bulan " . namaBulan($bulan) . " $tahun sebesar " . formatRupiah($biaya['biaya_per_orang']) . " belum dibayarkan.\n\nMohon segera lakukan pembayaran. Terima kasih!";
                    foreach ($belumBayar as $u) {
                        $insNotif->execute([$u['id'], $judul, $pesan]);
                    }
                    $msg = 'Pengingat berhasil dikirim ke ' . count($belumBayar) . ' penghuni!';
                    $msgType = 'success';
                }
            }
        }

        // Kirim notifikasi custom
        if ($action === 'send_custom') {
            $judul     = trim($post['judul'] ?? '');
            $pesan     = trim($post['pesan'] ?? '');
            $targetIds = $post['target'] ?? 'all';

            if (empty($judul) || empty($pesan)) {
                $msg = 'Judul dan pesan wajib diisi.'; $msgType = 'danger';
            } else {
                $insNotif = $db->prepare("INSERT INTO notifikasi (user_id, judul, pesan) VALUES (?,?,?)");

                if ($targetIds === 'all') {
                    $penghuni = $db->query(
                        "SELECT id FROM users WHERE role='penghuni' AND status='aktif'"
                    )->fetchAll();
                    foreach ($penghuni as $u) $insNotif->execute([$u['id'], $judul, $pesan]);
                    $msg = 'Notifikasi berhasil dikirim ke semua penghuni aktif!';
                } else {
                    $ids = array_filter(array_map('intval', (array)$targetIds));
                    foreach ($ids as $uid) $insNotif->execute([$uid, $judul, $pesan]);
                    $msg = 'Notifikasi berhasil dikirim ke ' . count($ids) . ' penghuni!';
                }
                $msgType = 'success';
            }
        }
    }
    return [$msg, $msgType];
}

/** Tandai notifikasi dibaca. Mengembalikan tujuan redirect atau null. (asal: notifikasi.php) */
function tandaiNotifikasiDibaca(array $get, PDO $db, int $userId): ?string
{
    if (isset($get['mark_all'])) {
        $db->prepare("UPDATE notifikasi SET is_read = 1 WHERE user_id = ?")->execute([$userId]);
        return '/notifikasi.php';
    }
    if (isset($get['read'])) {
        $db->prepare("UPDATE notifikasi SET is_read = 1 WHERE id = ? AND user_id = ?")->execute([(int)$get['read'], $userId]);
        return '/notifikasi.php';
    }
    return null;
}
