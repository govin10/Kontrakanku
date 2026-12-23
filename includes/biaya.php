<?php
// Logika dipindahkan dari halaman asli agar dapat diuji unit. Perilaku tidak diubah.

/** Input / perbarui biaya bulanan. (asal: admin/biaya.php) */
function simpanBiayaBulanan(array $server, array $post, PDO $db, int $totalPenghuni, callable $sinkron): array
{
    $msg = $msgType = '';
    if ($server['REQUEST_METHOD'] === 'POST' && isset($post['action']) && $post['action'] === 'save_biaya') {
        $bulan   = (int)$post['bulan'];
        $tahun   = (int)$post['tahun'];
        $sewa    = (float)str_replace(['.', ','], ['', '.'], $post['total_sewa']    ?? 0);
        $listrik = (float)str_replace(['.', ','], ['', '.'], $post['total_listrik'] ?? 0);
        $air     = (float)str_replace(['.', ','], ['', '.'], $post['total_air']     ?? 0);
        $wifi    = (float)str_replace(['.', ','], ['', '.'], $post['total_wifi']    ?? 0);
        $lain    = (float)str_replace(['.', ','], ['', '.'], $post['total_lain']    ?? 0);
        $jmlPenghuni = $totalPenghuni > 0 ? $totalPenghuni : 1;

        if ($bulan < 1 || $bulan > 12 || $tahun < 2020) {
            $msg = 'Periode tidak valid.'; $msgType = 'danger';
        } else {
            $totalSemua   = $sewa + $listrik + $air + $wifi + $lain;
            $biayaPerOrang = $jmlPenghuni > 0 ? round($totalSemua / $jmlPenghuni) : 0;

            try {
                // Cek apakah sudah ada
                $cek = $db->prepare("SELECT id FROM biaya_bulanan WHERE bulan=? AND tahun=?");
                $cek->execute([$bulan, $tahun]);
                $existing = $cek->fetch();

                if ($existing) {
                    // Update
                    $db->prepare(
                        "UPDATE biaya_bulanan SET total_sewa=?,total_listrik=?,total_air=?,total_wifi=?,total_lain=?,
                         jumlah_penghuni=?,biaya_per_orang=?,created_by=? WHERE bulan=? AND tahun=?"
                    )->execute([$sewa,$listrik,$air,$wifi,$lain,$jmlPenghuni,$biayaPerOrang,currentUserId(),$bulan,$tahun]);
                    $biayaId = $existing['id'];
                    $msg = 'Biaya berhasil diperbarui!';
                } else {
                    // Insert
                    $ins = $db->prepare(
                        "INSERT INTO biaya_bulanan (bulan,tahun,total_sewa,total_listrik,total_air,total_wifi,total_lain,jumlah_penghuni,biaya_per_orang,created_by)
                         VALUES (?,?,?,?,?,?,?,?,?,?)"
                    );
                    $ins->execute([$bulan,$tahun,$sewa,$listrik,$air,$wifi,$lain,$jmlPenghuni,$biayaPerOrang,currentUserId()]);
                    $biayaId = (int)$db->lastInsertId();
                    $msg = 'Biaya berhasil disimpan!';

                    // Auto-buat record pembayaran untuk semua penghuni aktif
                    $penghuni = $db->query("SELECT id FROM users WHERE role='penghuni' AND status='aktif'")->fetchAll();
                    $insPay   = $db->prepare(
                        "INSERT IGNORE INTO pembayaran (user_id, biaya_id, status) VALUES (?,?,'belum')"
                    );
                    foreach ($penghuni as $p) $insPay->execute([$p['id'], $biayaId]);
                }

                // Jika periode ini semua penghuni sudah lunas, sinkronkan data biaya ke pengeluaran
                $sinkron($db, $biayaId);

                $msgType = 'success';
            } catch (Exception $e) {
                $msg = 'Error: ' . $e->getMessage(); $msgType = 'danger';
            }
        }
    }
    return [$msg, $msgType];
}
