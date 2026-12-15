<?php
require_once APP_ROOT . '/app/Services/KedaluwarsaService.php';
/**
 * Controller Dashboard Owner / Admin QuickBrew.
 * Role yang diizinkan: 'admin' (setara dengan Owner di sistem QuickBrew).
 * Mengambil analitik penjualan dari LaporanModel dan antrean pesanan langsung dari PostgreSQL.
 */
class OwnerController
{
    /**
     * Cek apakah permintaan berasal dari fetch/AJAX JSON.
     */
    private function isAjaxRequest(): bool
    {
        $xhr    = strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest';
        $accept = strtolower((string) ($_SERVER['HTTP_ACCEPT'] ?? ''));
        return $xhr || str_contains($accept, 'application/json') || (($_GET['ajax'] ?? '') === '1');
    }

    /**
     * Kirim respons JSON dengan header standar anti-cache.
     */
    private function kirimJson(int $kode, array $payload): void
    {
        if (!headers_sent()) {
            http_response_code($kode);
            header('Content-Type: application/json; charset=utf-8');
            header('Cache-Control: no-store');
        }
        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /**
     * Validasi & normalisasi rentang tanggal [dari, sampai] berformat YYYY-MM-DD.
     *
     * @return array{dari:string, sampai:string}
     */
    private function normalisasiRentangTanggal(?string $rawDari, ?string $rawSampai): array
    {
        $hariIni = date('Y-m-d');
        $cekTgl  = static function (?string $val) use ($hariIni): ?string {
            $s = trim((string) ($val ?? ''));
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $s)) {
                return null;
            }
            [$y, $m, $d] = array_map('intval', explode('-', $s));
            if (!checkdate($m, $d, $y)) {
                return null;
            }
            return $s > $hariIni ? $hariIni : $s;
        };

        $dari   = $cekTgl($rawDari) ?? $hariIni;
        $sampai = $cekTgl($rawSampai) ?? $dari;

        if ($dari > $sampai) {
            [$dari, $sampai] = [$sampai, $dari];
        }

        // Hormati batas maksimal rentang hari LaporanModel (366 hari)
        try {
            $dtDari   = new DateTimeImmutable($dari);
            $dtSampai = new DateTimeImmutable($sampai);
            $selisih  = (int) $dtDari->diff($dtSampai)->days + 1;
            if ($selisih > LaporanModel::MAKS_HARI) {
                $dari = $dtSampai->modify('-' . (LaporanModel::MAKS_HARI - 1) . ' days')->format('Y-m-d');
            }
        } catch (Throwable) {
            return ['dari' => $hariIni, 'sampai' => $hariIni];
        }

        return ['dari' => $dari, 'sampai' => $sampai];
    }

    /**
     * Hitung total pesanan & pesanan menunggu pembayaran pada periode [dari, sampai].
     *
     * @return array{total_pesanan:int, belum_bayar:int}
     */
    private function ambilRingkasanPesananPeriode(string $dariTs, string $sampaiExclTs): array
    {
        $stmt = db()->prepare("
            SELECT COUNT(*)::int AS total_pesanan,
                   COUNT(*) FILTER (WHERE status_pemesanan = 'menunggu_pembayaran')::int AS belum_bayar
              FROM pemesanan
             WHERE waktu_pemesanan >= :dari_ts
               AND waktu_pemesanan < :sampai_excl_ts
        ");
        $stmt->execute([
            ':dari_ts'        => $dariTs,
            ':sampai_excl_ts' => $sampaiExclTs,
        ]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

        return [
            'total_pesanan' => (int) ($row['total_pesanan'] ?? 0),
            'belum_bayar'   => (int) ($row['belum_bayar'] ?? 0),
        ];
    }

    /**
     * Ambil daftar pesanan masuk pada periode [dari, sampai] untuk panel kanan Dashboard Owner.
     *
     * @return array<int, array<string, mixed>>
     */
    private function ambilPesananMasukPeriode(string $dariTs, string $sampaiExclTs, int $limit = 15): array
    {
        $stmt = db()->prepare("
            SELECT p.id,
                   m.no_meja,
                   p.nama_pelanggan,
                   p.email_pelanggan,
                   p.total_harga,
                   p.status_pemesanan,
                   p.waktu_pemesanan,
                   COALESCE(b.metode_pembayaran, 'tunai') AS metode_pembayaran,
                   COALESCE(b.status_pembayaran, 'pending') AS status_pembayaran,
                   COALESCE(agg.ringkasan_item, '') AS ringkasan_item,
                   COALESCE(agg.jumlah_item, 0)::int AS jumlah_item,
                   GREATEST(0, FLOOR(EXTRACT(EPOCH FROM (CURRENT_TIMESTAMP - p.waktu_pemesanan)) / 60))::int AS menit_sejak_dipesan
              FROM pemesanan p
              JOIN meja m ON m.id = p.meja_id
              LEFT JOIN pembayaran b ON b.pemesanan_id = p.id
              LEFT JOIN (
                   SELECT d.pemesanan_id,
                          STRING_AGG(mn.nama_menu, ', ' ORDER BY d.id) AS ringkasan_item,
                          SUM(d.jumlah)::int AS jumlah_item
                     FROM detail_pemesanan d
                     JOIN menu mn ON mn.id = d.menu_id
                    GROUP BY d.pemesanan_id
              ) agg ON agg.pemesanan_id = p.id
             WHERE p.waktu_pemesanan >= :dari_ts
               AND p.waktu_pemesanan < :sampai_excl_ts
             ORDER BY p.waktu_pemesanan DESC, p.id DESC
             LIMIT :limit
        ");
        $stmt->bindValue(':dari_ts', $dariTs, PDO::PARAM_STR);
        $stmt->bindValue(':sampai_excl_ts', $sampaiExclTs, PDO::PARAM_STR);
        $stmt->bindValue(':limit', max(1, min(50, $limit)), PDO::PARAM_INT);
        $stmt->execute();

        return array_map(static function (array $r): array {
            $id = (int) $r['id'];
            return [
                'id'                  => $id,
                'nomor'               => PemesananModel::displayNumber($id),
                'no_meja'             => (string) $r['no_meja'],
                'nama_pelanggan'      => (string) ($r['nama_pelanggan'] ?? ''),
                'email_pelanggan'     => (string) ($r['email_pelanggan'] ?? ''),
                'ringkasan_item'      => (string) ($r['ringkasan_item'] ?? ''),
                'jumlah_item'         => (int) ($r['jumlah_item'] ?? 0),
                'total_harga'         => (int) ($r['total_harga'] ?? 0),
                'metode_pembayaran'   => (string) ($r['metode_pembayaran'] ?? 'tunai'),
                'status_pembayaran'   => (string) ($r['status_pembayaran'] ?? 'pending'),
                'status_pemesanan'    => (string) ($r['status_pemesanan'] ?? 'menunggu_pembayaran'),
                'waktu_pemesanan'     => (string) ($r['waktu_pemesanan'] ?? ''),
                'menit_sejak_dipesan' => (int) ($r['menit_sejak_dipesan'] ?? 0),
            ];
        }, $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    /**
     * Potong data 24 jam ke jendela jam operasional (minimal 08.00-16.00, melebar otomatis bila ada transaksi di luar jam tersebut).
     *
     * @param  array<int, array{jam:int, label:string, jumlah_transaksi:int, total_pendapatan:int}> $semuaJam
     * @return array<int, array{jam:int, label:string, jumlah:int, pendapatan:int}>
     */
    private function siapkanSerialPerJam(array $semuaJam): array
    {
        $minJam = 8;
        $maxJam = 16;
        foreach ($semuaJam as $row) {
            $j = (int) ($row['jam'] ?? 0);
            if ((int) ($row['jumlah_transaksi'] ?? 0) > 0) {
                $minJam = min($minJam, $j);
                $maxJam = max($maxJam, $j);
            }
        }

        $hasil = [];
        foreach ($semuaJam as $row) {
            $j = (int) ($row['jam'] ?? 0);
            if ($j < $minJam || $j > $maxJam) {
                continue;
            }
            $hasil[] = [
                'jam'        => $j,
                'label'      => sprintf('%02d.00', $j),
                'jumlah'     => (int) ($row['jumlah_transaksi'] ?? 0),
                'pendapatan' => (int) ($row['total_pendapatan'] ?? 0),
            ];
        }
        return $hasil;
    }

    /**
     * Bangun seluruh snapshot data Dashboard Owner dari PostgreSQL untuk periode [dari, sampai].
     *
     * @return array<string, mixed>
     */
    private function buildOwnerSnapshot(string $dari, string $sampai): array
    {
        $dariTs       = $dari . ' 00:00:00';
        $sampaiExclTs = (new DateTimeImmutable($sampai))->modify('+1 day')->format('Y-m-d') . ' 00:00:00';

        $ringkasanLaporan = LaporanModel::ringkasanPeriode($dari, $sampai);
        $ringkasanPesanan = $this->ambilRingkasanPesananPeriode($dariTs, $sampaiExclTs);
        $perJamMentah     = LaporanModel::perJam($dari, $sampai);
        $perKategoriRaw   = LaporanModel::perKategori($dari, $sampai);
        $terlarisRaw      = LaporanModel::menuTerlaris($dari, $sampai, 10);
        $pesananMasuk     = $this->ambilPesananMasukPeriode($dariTs, $sampaiExclTs, 15);

        // Gabungkan info visual menu (foto, deskripsi, harga, status tersedia/habis) dari MenuModel
        $menuById = [];
        foreach (MenuModel::allForAdmin() as $m) {
            $menuById[(int) $m['id']] = $m;
        }

        $menuTerlaris = array_map(static function (array $row) use ($menuById): array {
            $mid  = (int) ($row['menu_id'] ?? 0);
            $meta = $menuById[$mid] ?? null;
            $stok = $meta !== null ? (int) ($meta['stock'] ?? 0) : 0;
            $img  = $meta !== null ? (string) ($meta['image'] ?? 'images/logo.png') : 'images/logo.png';

            return [
                'menu_id'         => $mid,
                'nama_menu'       => (string) ($row['nama_menu'] ?? ''),
                'kategori'        => (string) ($row['kategori'] ?? ''),
                'total_terjual'   => (int) ($row['total_terjual'] ?? 0),
                'pendapatan_menu' => (int) ($row['pendapatan_menu'] ?? 0),
                'peringkat'       => (int) ($row['peringkat'] ?? 0),
                'harga'           => $meta !== null ? (int) ($meta['price'] ?? 0) : 0,
                'deskripsi'       => $meta !== null ? (string) ($meta['description'] ?? '') : '',
                'gambar'          => $img,
                'gambar_url'      => asset($img),
                'stok'            => $stok,
                'tersedia'        => $meta !== null && ($meta['status'] ?? '') === 'available',
            ];
        }, $terlarisRaw);

        // Hitung persentase item lunas per kategori (untuk Donut chart & legenda)
        $totalItemLunas = 0;
        foreach ($perKategoriRaw as $k) {
            $totalItemLunas += (int) ($k['item_terjual'] ?? 0);
        }
        $itemPerKategori = array_map(static function (array $k) use ($totalItemLunas): array {
            $jml = (int) ($k['item_terjual'] ?? 0);
            return [
                'nama_kategori' => (string) ($k['kategori'] ?? ''),
                'jumlah_item'   => $jml,
                'persen'        => $totalItemLunas > 0 ? (int) round(($jml / $totalItemLunas) * 100) : 0,
            ];
        }, $perKategoriRaw);

        $totalPendapatan = (int) ($ringkasanLaporan['total_pendapatan'] ?? 0);
        $rataRataNilai   = (int) round((float) ($ringkasanLaporan['rata_rata_nilai'] ?? 0));

        return [
            'periode' => [
                'dari'   => $dari,
                'sampai' => $sampai,
            ],
            'kpi' => [
                'total_pesanan'          => $ringkasanPesanan['total_pesanan'],
                'total_pendapatan'       => $totalPendapatan,
                'belum_bayar'            => $ringkasanPesanan['belum_bayar'],
                'pendapatan_per_pesanan' => $rataRataNilai,
                'transaksi_lunas'        => (int) ($ringkasanLaporan['jumlah_transaksi'] ?? 0),
            ],
            'per_jam'           => $this->siapkanSerialPerJam($perJamMentah),
            'item_per_kategori' => $itemPerKategori,
            'total_item_lunas'  => $totalItemLunas,
            'menu_terlaris'     => $menuTerlaris,
            'pesanan_masuk'     => $pesananMasuk,
        ];
    }

    /**
     * Halaman utama Dashboard Owner (?page=owner) serta endpoint snapshot JSON (?page=owner&ajax=1).
     */
    public function index(): void
    {
        $isAjax = $this->isAjaxRequest();
        $staf   = $isAjax ? wajib_role_api(['admin'], false) : wajib_staf(['admin']);
        if (empty($staf)) {
            return;
        }

        if (!$isAjax) {
            KedaluwarsaService::jalankanBerkala();
        }

        $rentang  = $this->normalisasiRentangTanggal($_GET['dari'] ?? null, $_GET['sampai'] ?? null);
        $snapshot = $this->buildOwnerSnapshot($rentang['dari'], $rentang['sampai']);

        if ($isAjax) {
            $this->kirimJson(200, [
                'success'  => true,
                'snapshot' => $snapshot,
            ]);
            return;
        }

        view('owner/dashboard', [
            'user'     => $staf,
            'snapshot' => $snapshot,
            'dari'     => $rentang['dari'],
            'sampai'   => $rentang['sampai'],
        ]);
    }
}
