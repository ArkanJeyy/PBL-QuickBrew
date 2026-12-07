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
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"></path>
            <polyline points="3.27 6.96 12 12.01 20.73 6.96"></polyline>
            <line x1="12" y1="22.08" x2="12" y2="12"></line>
        </svg>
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
