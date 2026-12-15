<?php
$submenuStokAktif = $submenuStokAktif ?? false;
$pilihanStok = [
    'stok-jadi'      => 'Stok Jadi',
    'bahan-baku'     => 'Bahan Baku',
    'riwayat-mutasi' => 'Riwayat Mutasi',
    'stok-opname'   => 'Form Stok Opname',
    'resep-menu'    => 'Resep Menu & Add-on',
];
?>
<details class="sidebar-stok"<?= $submenuStokAktif ? ' open' : '' ?>>
    <summary class="nav-link<?= $submenuStokAktif ? ' active' : '' ?>">
        <?php require __DIR__ . '/component/icon-stok.php'; ?>
        <span>Stok</span>
        <svg class="sidebar-stok-chevron" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="m6 9 6 6 6-6"></path>
        </svg>
    </summary>
    <ul class="sidebar-stok-pilihan">
        <?php foreach ($pilihanStok as $bagian => $label): ?>
            <?php $tujuanStok = ($submenuStokAktif ? '' : url('kasir-stok')) . '#tampilan-' . $bagian; ?>
            <li>
                <a href="<?= e($tujuanStok) ?>" data-stok-link="<?= e($bagian) ?>"<?= $submenuStokAktif && $bagian === 'stok-jadi' ? ' aria-current="location"' : '' ?>><?= e($label) ?></a>
            </li>
        <?php endforeach; ?>
    </ul>
</details>
