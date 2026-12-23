<?php
// Logika dipindahkan dari halaman asli agar dapat diuji unit. Perilaku tidak diubah.

/** Ubah status satu penghuni. Mengembalikan URL redirect atau null. (asal: admin/pembayaran.php) */
function updateStatusPembayaran(array $server, array $post, PDO $db, callable $sinkron): ?string
{
    if ($server['REQUEST_METHOD'] === 'POST' && ($post['action'] ?? '') === 'update_status') {
        $userId   = (int)$post['user_id'];
        $biayaId  = (int)$post['biaya_id'];
        $status   = ($post['status'] ?? '') === 'lunas' ? 'lunas' : 'belum';
        $tglBayar = ($status === 'lunas') ? (trim($post['tanggal_bayar'] ?? '') ?: date('Y-m-d')) : null;
        $ket      = trim($post['keterangan'] ?? '');
        $fBulan   = (int)($post['filter_bulan'] ?? date('n'));
        $fTahun   = (int)($post['filter_tahun'] ?? date('Y'));

        if ($userId > 0 && $biayaId > 0) {
            // Selalu gunakan UPSERT — jauh lebih aman & andal
            $db->prepare(
                "INSERT INTO pembayaran (user_id, biaya_id, status, tanggal_bayar, keterangan, updated_by)
                 VALUES (?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE
                    status        = VALUES(status),
                    tanggal_bayar = VALUES(tanggal_bayar),
                    keterangan    = VALUES(keterangan),
                    updated_by    = VALUES(updated_by)"
            )->execute([$userId, $biayaId, $status, $tglBayar, $ket ?: null, currentUserId()]);

            // Cek & sinkronkan otomatis ke pengeluaran jika semua penghuni aktif telah lunas
            $sync = $sinkron($db, $biayaId);
            if ($sync['action'] === 'inserted') {
                return "pembayaran.php?bulan={$fBulan}&tahun={$fTahun}&all_lunas=1&auto_count={$sync['count']}";

            } elseif ($sync['action'] === 'removed') {
                return "pembayaran.php?bulan={$fBulan}&tahun={$fTahun}&auto_removed=1";

            }
        }

        // PRG: redirect agar refresh browser tidak re-submit & penghuni langsung lihat update
        return "pembayaran.php?bulan={$fBulan}&tahun={$fTahun}&updated=1";

    }
    return null;
}

/** Tandai semua penghuni aktif lunas. Mengembalikan URL redirect atau null. (asal: admin/pembayaran.php) */
function tandaiSemuaLunas(array $server, array $post, PDO $db, callable $sinkron): ?string
{
    if ($server['REQUEST_METHOD'] === 'POST' && ($post['action'] ?? '') === 'mark_all_lunas') {
        $biayaId = (int)$post['biaya_id'];
        $fBulan  = (int)($post['filter_bulan'] ?? date('n'));
        $fTahun  = (int)($post['filter_tahun'] ?? date('Y'));

        if ($biayaId > 0) {
            $penghuni = $db->query("SELECT id FROM users WHERE role='penghuni' AND status='aktif'")->fetchAll();
            $ins = $db->prepare(
                "INSERT INTO pembayaran (user_id, biaya_id, status, tanggal_bayar, updated_by)
                 VALUES (?, ?, 'lunas', CURDATE(), ?)
                 ON DUPLICATE KEY UPDATE
                    status        = 'lunas',
                    tanggal_bayar = COALESCE(tanggal_bayar, CURDATE()),
                    updated_by    = VALUES(updated_by)"
            );
            foreach ($penghuni as $p) {
                $ins->execute([$p['id'], $biayaId, currentUserId()]);
            }

            $sync = $sinkron($db, $biayaId);
            return "pembayaran.php?bulan={$fBulan}&tahun={$fTahun}&all_lunas=1&auto_count={$sync['count']}";

        }
    }
    return null;
}
