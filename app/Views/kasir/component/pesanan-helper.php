<?php
/**
 * Helper tampilan bersama untuk antrean pesanan kasir (dipakai dashboard.php & pesanan.php).
 * Menjaga konsistensi angka tab, slot pagination, URL filter, mapping badge status/pembayaran,
 * serta tombol aksi sekunder di seluruh halaman kasir.
 */

if (!defined('KASIR_BATAS_RIWAYAT_HARI')) {
    define('KASIR_BATAS_RIWAYAT_HARI', 14);
}

if (!function_exists('kasir_batas_tanggal_min')) {
    /**
     * Tanggal paling lama (YYYY-MM-DD) yang dapat diakses kasir (14 hari terakhir termasuk hari ini).
     */
    function kasir_batas_tanggal_min(): string
    {
        return date('Y-m-d', strtotime('-' . (KASIR_BATAS_RIWAYAT_HARI - 1) . ' days'));
    }
}

if (!function_exists('kasir_hitung_tab')) {
    /**
     * Hitung jumlah pesanan per tab filter dari hasil PemesananModel::hitungRingkas().
     *
     * @param array<string, mixed> $ringkas
     * @return array{semua:int, menunggu:int, diproses:int, siap:int, selesai:int, batal:int}
     */
    function kasir_hitung_tab(array $ringkas): array
    {
        $perStatus = is_array($ringkas['per_status'] ?? null) ? $ringkas['per_status'] : [];
        $counts = [
            'menunggu' => (int) ($perStatus['menunggu_pembayaran'] ?? 0),
            'diproses' => (int) ($perStatus['diproses'] ?? 0),
            'siap'     => (int) ($perStatus['siap'] ?? 0),
            'selesai'  => (int) ($perStatus['selesai'] ?? 0),
            'batal'    => (int) ($perStatus['batal'] ?? 0),
        ];
        $counts['semua'] = array_sum($counts);
        return $counts;
    }
}

if (!function_exists('kasir_url_antrean')) {
    /**
     * Rakit URL halaman kasir ('kasir' atau 'kasir-pesanan') beserta query filter/cari/pagination.
     */
    function kasir_url_antrean(
        string $rute,
        string $status,
        string $q = '',
        int $hal = 1,
        int $perVal = 10,
        string $tanggal = ''
    ): string {
        $query = [];
        if ($rute === 'kasir-pesanan' && $tanggal !== '' && $tanggal !== date('Y-m-d')) {
            $query['tanggal'] = $tanggal;
        }
        if ($status !== '' && $status !== 'semua') {
            $query['status'] = $status;
        }
        if ($q !== '') {
            $query['q'] = $q;
        }
        if ($perVal !== 10) {
            $query['per'] = $perVal;
        }
        if ($hal > 1) {
            $query['hal'] = $hal;
        }
        return url($rute, $query) . '#antreanSection';
    }
}

if (!function_exists('kasir_slot_paginasi')) {
    /**
     * Daftar slot nomor halaman ringkas dengan elipsis ('...') bila total halaman > 7.
     *
     * @return array<int, int|string>
     */
    function kasir_slot_paginasi(int $halAktif, int $totalHalaman): array
    {
        if ($totalHalaman <= 7) {
            return range(1, max(1, $totalHalaman));
        }

        $candidates = array_unique(array_filter([
            1,
            2,
            $halAktif - 1,
            $halAktif,
            $halAktif + 1,
            $totalHalaman - 1,
            $totalHalaman,
        ], static fn (int $p): bool => $p >= 1 && $p <= $totalHalaman));
        sort($candidates);

        $slots    = [];
        $prevPage = 0;
        foreach ($candidates as $p) {
            if ($prevPage > 0 && ($p - $prevPage) > 1) {
                $slots[] = '...';
            }
            $slots[]  = $p;
            $prevPage = $p;
        }
        return $slots;
    }
}

if (!function_exists('kasir_map_baris_pesanan')) {
    /**
     * Petakan satu baris dari PemesananModel::daftarAntreanPaginasi() menjadi atribut tampilan
     * badge status, badge pembayaran, metode, dan aksi sekunder yang konsisten.
     *
     * @param array<string, mixed> $row
     * @return array{
     *   id:int,
     *   nomor:string,
     *   no_meja:string,
     *   nama_pelanggan:string,
     *   jumlah_item:int,
     *   ringkasan_item:string,
     *   total_harga:int,
     *   status:string,
     *   metode:string,
     *   metode_label:string,
     *   is_qris:bool,
     *   status_bayar:string,
     *   is_paid:bool,
     *   data_filter:string,
     *   badge_status_class:string,
     *   badge_status_text:string,
     *   badge_bayar_class:string,
     *   badge_bayar_text:string,
     *   aksi_kode:?string,
     *   aksi_label:?string
     * }
     */
    function kasir_map_baris_pesanan(array $row): array
    {
        $pid         = (int) ($row['id'] ?? 0);
        $nomor       = (string) ($row['nomor'] ?? '');
        $noMeja      = (string) ($row['no_meja'] ?? '-');
        $namaPel     = (string) ($row['nama_pelanggan'] ?? '');
        $jumlahItem  = (int) ($row['jumlah_item'] ?? 0);
        $ringkasan   = (string) ($row['ringkasan_item'] ?? '');
        $totalHarga  = (int) ($row['total_harga'] ?? 0);
        $status      = (string) ($row['status_pemesanan'] ?? 'menunggu_pembayaran');
        $metode      = strtolower((string) ($row['metode_pembayaran'] ?? 'tunai'));
        $statusBayar = (string) ($row['status_pembayaran'] ?? 'pending');
        $isPaid      = $statusBayar === 'paid' || in_array($status, ['dibayar', 'diproses', 'siap', 'selesai'], true);

        if ($status === 'menunggu_pembayaran') {
            $dataFilter       = 'menunggu';
            $badgeStatusClass = 'badge-menunggu';
            $badgeStatusText  = 'Menunggu';
        } elseif ($status === 'dibayar' || $status === 'diproses') {
            $dataFilter       = 'diproses';
            $badgeStatusClass = 'badge-diproses';
            $badgeStatusText  = 'Diproses';
        } elseif ($status === 'siap') {
            $dataFilter       = 'siap';
            $badgeStatusClass = 'badge-siap';
            $badgeStatusText  = 'Siap';
        } elseif ($status === 'selesai') {
            $dataFilter       = 'selesai';
            $badgeStatusClass = 'badge-selesai';
            $badgeStatusText  = 'Selesai';
        } else {
            $dataFilter       = 'batal';
            $badgeStatusClass = 'badge-batal';
            $badgeStatusText  = 'Batal';
        }

        if ($isPaid) {
            $badgeBayarClass = 'badge-lunas';
            $badgeBayarText  = 'Lunas';
        } elseif ($statusBayar === 'expire') {
            $badgeBayarClass = 'badge-batal';
            $badgeBayarText  = 'Kedaluwarsa';
        } elseif (in_array($statusBayar, ['cancel', 'deny', 'failure'], true)) {
            $badgeBayarClass = 'badge-batal';
            $badgeBayarText  = 'Batal';
        } else {
            $badgeBayarClass = 'badge-belum-bayar';
            $badgeBayarText  = 'Belum Bayar';
        }

        $aksiKode  = null;
        $aksiLabel = null;
        if ($status === 'menunggu_pembayaran' && $metode === 'tunai') {
            $aksiKode  = 'bayar_tunai';
            $aksiLabel = 'Bayar';
        } elseif ($status === 'menunggu_pembayaran' && $metode === 'qris') {
            $aksiKode  = 'cek_qris';
            $aksiLabel = 'Cek QRIS';
        } elseif ($status === 'diproses') {
            $aksiKode  = 'siap';
            $aksiLabel = 'Siap Antar';
        } elseif ($status === 'siap') {
            $aksiKode  = 'selesai';
            $aksiLabel = 'Selesai';
        } elseif ($status === 'selesai') {
            $aksiKode  = 'cetak_struk';
            $aksiLabel = 'Cetak Struk';
        }

        return [
            'id'                 => $pid,
            'nomor'              => $nomor,
            'no_meja'            => $noMeja,
            'nama_pelanggan'     => $namaPel,
            'jumlah_item'        => $jumlahItem,
            'ringkasan_item'     => $ringkasan,
            'total_harga'        => $totalHarga,
            'status'             => $status,
            'metode'             => $metode,
            'metode_label'       => $metode === 'qris' ? 'QRIS' : 'Tunai',
            'is_qris'            => $metode === 'qris',
            'status_bayar'       => $statusBayar,
            'is_paid'            => $isPaid,
            'data_filter'        => $dataFilter,
            'badge_status_class' => $badgeStatusClass,
            'badge_status_text'  => $badgeStatusText,
            'badge_bayar_class'  => $badgeBayarClass,
            'badge_bayar_text'   => $badgeBayarText,
            'aksi_kode'          => $aksiKode,
            'aksi_label'         => $aksiLabel,
        ];
    }
}

if (!function_exists('kasir_render_aksi_sekunder')) {
    /**
     * Cetak tombol aksi kedua (Bayar / Cek QRIS / Siap Antar / Selesai / Cetak Struk) bila tersedia.
     *
     * @param array<string, mixed> $mapped Hasil kasir_map_baris_pesanan()
     */
    function kasir_render_aksi_sekunder(array $mapped): void
    {
        $pid       = (int) ($mapped['id'] ?? 0);
        $nomor     = (string) ($mapped['nomor'] ?? '');
        $aksiKode  = $mapped['aksi_kode'] ?? null;
        $aksiLabel = (string) ($mapped['aksi_label'] ?? '');

        if ($aksiKode === null || $aksiLabel === '') {
            return;
        }

        if ($aksiKode === 'cetak_struk') {
            echo '<button type="button" class="btn-action-outline btn-print-order" data-order-id="' . $pid . '">'
                . e($aksiLabel) . '</button>';
            return;
        }

        echo '<button type="button" class="btn-action-outline btn-open-modal"'
            . ' data-order-id="' . $pid . '"'
            . ' data-order-nomor="' . e($nomor) . '"'
            . ' data-aksi="' . e((string) $aksiKode) . '">'
            . e($aksiLabel) . '</button>';
    }
}
