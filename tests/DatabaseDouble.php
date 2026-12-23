<?php
declare(strict_types=1);

/**
 * Test Double database yang dipakai bersama.
 *  - STUB : PDOStatement, hanya memberi jawaban tetap untuk fetch()/fetchAll()/fetchColumn().
 *  - MOCK : PDO, menjawab prepare()/query() dan dapat diverifikasi dengan expects().
 * Setiap execute() dicatat di $this->dijalankan agar parameter query bisa diperiksa.
 */
trait DatabaseDouble
{
    /** @var array<int, array{0:string,1:array}> */
    private array $dijalankan = [];

    /**
     * @param array<string,mixed> $jawaban potongan SQL => data jawaban
     * @param string|null $gagalPada potongan SQL yang melempar Exception
     */
    private function mockDb(array $jawaban = [], ?string $gagalPada = null): PDO
    {
        $buat = function (string $sql) use ($jawaban, $gagalPada): PDOStatement {
            if ($gagalPada !== null && str_contains($sql, $gagalPada)) {
                throw new Exception('DB error');
            }
            $data = null;
            foreach ($jawaban as $potongan => $isi) {
                if (str_contains($sql, $potongan)) {
                    $data = $isi;
                    break;
                }
            }
            $stmt = $this->createStub(PDOStatement::class);
            $stmt->method('execute')->willReturnCallback(function (?array $p = null) use ($sql) {
                $this->dijalankan[] = [$sql, $p ?? []];
                return true;
            });
            $stmt->method('fetch')->willReturn($data ?? false);
            $stmt->method('fetchAll')->willReturn(is_array($data) ? $data : []);
            $stmt->method('fetchColumn')->willReturn($data);
            return $stmt;
        };

        $db = $this->createMock(PDO::class);
        $db->method('prepare')->willReturnCallback($buat);
        $db->method('query')->willReturnCallback($buat);
        $db->method('lastInsertId')->willReturn('7');
        return $db;
    }

    /** Parameter execute() untuk query yang memuat potongan SQL tertentu. */
    private function parameterUntuk(string $potongan): array
    {
        return array_values(array_map(
            fn($q) => $q[1],
            array_filter($this->dijalankan, fn($q) => str_contains($q[0], $potongan))
        ));
    }

    /** MOCK PDO yang tidak boleh disentuh sama sekali (validasi gagal lebih dulu). */
    private function dbTidakDipakai(): PDO
    {
        $db = $this->createMock(PDO::class);
        $db->expects($this->never())->method('prepare');
        $db->expects($this->never())->method('query');
        return $db;
    }
}
