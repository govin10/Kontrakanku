<?php
// Logika dipindahkan dari halaman asli agar dapat diuji unit. Perilaku tidak diubah.

/** Tambah / hapus pengeluaran oleh admin. (asal: admin/pengeluaran.php) */
function kelolaPengeluaranAdmin(array $server, array $post, PDO $db): array
{
    $msg = $msgType = '';
    if ($server['REQUEST_METHOD'] === 'POST') {
        $action = $post['action'] ?? '';

        if ($action === 'add') {
            $namaItem   = trim($post['nama_item']  ?? '');
            $jumlah     = (float)($post['jumlah']  ?? 0);
            $keterangan = trim($post['keterangan'] ?? '');
            $tanggal    = $post['tanggal'] ?? date('Y-m-d');

            if (empty($namaItem) || $jumlah <= 0) {
                $msg = 'Nama item dan jumlah wajib diisi.'; $msgType = 'danger';
            } else {
                $db->prepare(
                    "INSERT INTO pengeluaran (nama_item, jumlah, keterangan, tanggal, input_by) VALUES (?,?,?,?,?)"
                )->execute([$namaItem, $jumlah, $keterangan ?: null, $tanggal, currentUserId()]);
                $msg = 'Pengeluaran berhasil ditambahkan!'; $msgType = 'success';
            }
        }

        if ($action === 'delete' && isset($post['id'])) {
            $db->prepare("DELETE FROM pengeluaran WHERE id=?")->execute([(int)$post['id']]);
            $msg = 'Pengeluaran berhasil dihapus.'; $msgType = 'success';
        }
    }
    return [$msg, $msgType];
}

/** Tambah pengeluaran oleh penghuni. (asal: pengeluaran.php) */
function tambahPengeluaranPenghuni(array $server, array $post, PDO $db, int $userId): array
{
    $msg = $msgType = '';
    if ($server['REQUEST_METHOD'] === 'POST' && isset($post['action']) && $post['action'] === 'add_pengeluaran') {
        $namaItem   = trim($post['nama_item']  ?? '');
        $jumlah     = (float)($post['jumlah']  ?? 0);
        $keterangan = trim($post['keterangan'] ?? '');
        $tanggal    = $post['tanggal'] ?? date('Y-m-d');
        if (empty($namaItem) || $jumlah <= 0) {
            $msg = 'Nama item dan jumlah wajib diisi dengan benar.';
            $msgType = 'danger';
        } else {
            $stmt = $db->prepare(
                "INSERT INTO pengeluaran (nama_item, jumlah, keterangan, tanggal, input_by) VALUES (?,?,?,?,?)"
            );
            $stmt->execute([$namaItem, $jumlah, $keterangan ?: null, $tanggal, $userId]);
            $msg = 'Pengeluaran berhasil ditambahkan!';
            $msgType = 'success';
        }
    }
    return [$msg, $msgType];
}
