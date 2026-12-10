<?php
/**
 * View: Pengaturan Owner (?page=owner-pengaturan)
 * Menggabungkan sub-tab:
 *  1. Profil Akun  — kelola profil Owner yang sedang login
 *  2. Kelola Akun  — CRUD akun Kasir & Owner via /api/admin/pengguna.php
 *
 * Variabel dari OwnerPengaturanController::index():
 *   $user, $accounts, $activeTab, $belumBayarCnt
 */
$ownerUser     = is_array($user ?? null) ? $user : [];
$ownerId       = (int) ($ownerUser['id'] ?? 0);
$namaOwner     = trim((string) ($ownerUser['nama'] ?? 'Owner')) ?: 'Owner';
$usernameOwner = trim((string) ($ownerUser['username'] ?? ''));
$inisial       = strtoupper(substr($namaOwner, 0, 1));
$daftarAkun    = is_array($accounts ?? null) ? $accounts : [];
$tabAktif      = ($activeTab ?? 'profil') === 'kelola-akun' ? 'kelola-akun' : 'profil';
$belumBayarCnt = (int) ($belumBayarCnt ?? 0);
$fallbackImg   = asset('images/logo.png');
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pengaturan Owner - QuickBrew</title>
    <link rel="icon" type="image/png" href="<?= e($fallbackImg) ?>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= e(asset('css/css-kasir/dashboard.css') . '?v=' . (int) @filemtime(APP_ROOT . '/public/assets/css/css-kasir/dashboard.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('css/css-owner/dashboard.css') . '?v=' . (int) @filemtime(APP_ROOT . '/public/assets/css/css-owner/dashboard.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('css/css-owner/pengaturan.css') . '?v=' . (int) @filemtime(APP_ROOT . '/public/assets/css/css-owner/pengaturan.css')) ?>">
</head>
<body class="owner-body">

    <?php $halamanOwner = 'owner-pengaturan'; require __DIR__ . '/sidebar.php'; ?>

    <!-- ==================== MAIN CONTENT ==================== -->
    <main class="kasir-main owner-main"
          id="ownerPengaturanRoot"
          data-page-url="<?= e(url('owner-pengaturan')) ?>"
          data-update-profil-url="<?= e(url('owner-pengaturan', ['action' => 'update-profil'])) ?>"
          data-pengguna-api="<?= e(BASE_URL . '/api/admin/pengguna.php') ?>"
          data-current-user-id="<?= $ownerId ?>"
          data-active-tab="<?= e($tabAktif) ?>"
          data-csrf-token="<?= e(csrf_token()) ?>">

        <!-- Top Utility Bar -->
        <header class="owner-topbar">
            <div class="owner-topbar-left">
                <button type="button" class="owner-mobile-menu-btn" id="btnOwnerSidebarToggle" aria-label="Buka menu navigasi">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                        <line x1="3" y1="6" x2="21" y2="6"></line>
                        <line x1="3" y1="12" x2="21" y2="12"></line>
                        <line x1="3" y1="18" x2="21" y2="18"></line>
                    </svg>
                </button>
            </div>

            <div class="header-top-row">
                <button type="button"
                        class="btn-icon-bell"
                        id="btnOwnerBell"
                        data-pending-count="<?= $belumBayarCnt ?>"
                        title="<?= $belumBayarCnt > 0 ? e($belumBayarCnt . ' pesanan belum dibayar hari ini') : 'Tidak ada pesanan menunggu pembayaran' ?>">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"></path>
                        <path d="M13.73 21a2 2 0 0 1-3.46 0"></path>
                    </svg>
                    <span class="bell-badge" id="ownerBellBadge"<?= $belumBayarCnt > 0 ? '' : ' style="display:none;"' ?>></span>
                </button>

                <div class="profile-dropdown-wrapper" id="profileDropdownWrapper">
                    <button type="button" class="profile-card" id="profileDropdownBtn" aria-expanded="false" title="Menu Profil Owner">
                        <div class="profile-avatar" id="topbarAvatarInitial"><?= e($inisial) ?></div>
                        <div class="profile-info">
                            <span class="profile-name" id="topbarOwnerName"><?= e($namaOwner) ?></span>
                            <span class="profile-role">Owner</span>
                        </div>
                        <svg class="chevron-icon" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="#8C7E74" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                            <polyline points="6 9 12 15 18 9"></polyline>
                        </svg>
                    </button>

                    <div class="profile-dropdown-menu" id="profileDropdownMenu">
                        <a href="<?= e(url('owner-pengaturan')) ?>" class="dropdown-item">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path>
                                <circle cx="12" cy="7" r="4"></circle>
                            </svg>
                            <span>Profil Akun</span>
                        </a>
                        <form action="<?= e(url('logout')) ?>" method="POST" style="margin: 0; width: 100%;">
                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                            <button type="submit" class="dropdown-item logout-item">
                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                    <line x1="19" y1="12" x2="5" y2="12"></line>
                                    <polyline points="12 19 5 12 12 5"></polyline>
                                </svg>
                                <span>Keluar</span>
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        </header>

        <div class="owner-content-wrap">
            <div class="pengaturan-header">
                <h1 class="owner-page-title">Pengaturan</h1>
                <p class="owner-page-sub">Atur informasi akun, kafe, dan preferensi sistem.</p>
            </div>

            <div id="apiToastContainer" aria-live="polite"></div>

            <div class="pengaturan-layout">
                <!-- Sub-Navigasi Kiri (sesuai Figma) -->
                <aside class="pengaturan-subnav-card" aria-label="Menu Pengaturan">
                    <button type="button"
                            class="subnav-btn<?= $tabAktif === 'profil' ? ' active' : '' ?>"
                            data-tab-target="profil"
                            aria-pressed="<?= $tabAktif === 'profil' ? 'true' : 'false' ?>">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="m3 9 9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"></path>
                            <polyline points="9 22 9 12 15 12 15 22"></polyline>
                        </svg>
                        <span>Profil Akun</span>
                    </button>
                    <button type="button"
                            class="subnav-btn<?= $tabAktif === 'kelola-akun' ? ' active' : '' ?>"
                            data-tab-target="kelola-akun"
                            aria-pressed="<?= $tabAktif === 'kelola-akun' ? 'true' : 'false' ?>">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path>
                            <circle cx="9" cy="7" r="4"></circle>
                            <path d="M23 21v-2a4 4 0 0 0-3-3.87"></path>
                            <path d="M16 3.13a4 4 0 0 1 0 7.75"></path>
                        </svg>
                        <span>Kelola Akun</span>
                    </button>
                </aside>

                <!-- Konten Kanan -->
                <section class="pengaturan-panel-card">
                    <!-- ==================== TAB 1: PROFIL AKUN ==================== -->
                    <div id="panelProfilAkun" class="pengaturan-tab-panel<?= $tabAktif === 'profil' ? ' active' : '' ?>">
                        <div class="panel-head">
                            <div>
                                <h2 class="panel-title">Profil Akun</h2>
                                <p class="panel-subtitle">Kelola profil Owner. Hanya Owner dapat mengelola akun Kasir.</p>
                            </div>
                        </div>

                        <div class="profil-avatar-row">
                            <div class="profil-avatar-circle" id="profilAvatarPreview">
                                <span id="profilAvatarInitial"><?= e($inisial) ?></span>
                                <img id="profilAvatarImg" src="" alt="Foto Profil Owner" style="display:none;">
                            </div>
                            <div class="profil-avatar-actions">
                                <input type="file" id="inputFotoProfil" accept="image/jpeg,image/png,image/webp" hidden>
                                <button type="button" class="btn-ubah-foto" id="btnUbahFoto">Ubah Foto</button>
                                <span class="foto-hint" id="fotoHintText"></span>
                            </div>
                        </div>

                        <form id="formProfilOwner" class="profil-form" novalidate>
                            <div class="form-grid-2">
                                <div class="form-field">
                                    <label for="profilNama">Nama Lengkap</label>
                                    <input type="text"
                                           id="profilNama"
                                           name="nama"
                                           class="form-input"
                                           value="<?= e($namaOwner) ?>"
                                           minlength="2"
                                           maxlength="100"
                                           required>
                                </div>
                                <div class="form-field">
                                    <label for="profilUsername">Username</label>
                                    <input type="text"
                                           id="profilUsername"
                                           name="username"
                                           class="form-input"
                                           value="<?= e($usernameOwner) ?>"
                                           minlength="3"
                                           maxlength="50"
                                           pattern="[a-zA-Z0-9_.\-]+"
                                           required>
                                </div>
                            </div>

                            <div class="form-field">
                                <label for="profilPeran">Peran</label>
                                <input type="text"
                                       id="profilPeran"
                                       class="form-input form-input-readonly"
                                       value="Owner"
                                       readonly>
                            </div>

                            <div class="form-divider"></div>

                            <div class="form-grid-2">
                                <div class="form-field">
                                    <label for="profilPassword">Password Baru <span class="label-opt">(opsional)</span></label>
                                    <input type="password"
                                           id="profilPassword"
                                           name="password"
                                           class="form-input"
                                           placeholder="Minimal 8 karakter"
                                           autocomplete="new-password">
                                </div>
                                <div class="form-field">
                                    <label for="profilPasswordConfirm">Konfirmasi Password Baru</label>
                                    <input type="password"
                                           id="profilPasswordConfirm"
                                           name="password_confirm"
                                           class="form-input"
                                           placeholder="Ulangi password baru"
                                           autocomplete="new-password">
                                </div>
                            </div>

                            <div class="form-actions">
                                <button type="submit" class="btn-owner-primary" id="btnSimpanProfil">Simpan Perubahan</button>
                            </div>
                        </form>
                    </div>

                    <!-- ==================== TAB 2: KELOLA AKUN ==================== -->
                    <div id="panelKelolaAkun" class="pengaturan-tab-panel<?= $tabAktif === 'kelola-akun' ? ' active' : '' ?>">
                        <div class="panel-head panel-head-row">
                            <div>
                                <h2 class="panel-title">Kelola Akun</h2>
                                <p class="panel-subtitle">Tambah, ubah, atau hapus akun Kasir dan Owner.</p>
                            </div>
                            <button type="button" class="btn-owner-primary" id="btnTambahAkun">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <line x1="12" y1="5" x2="12" y2="19"></line>
                                    <line x1="5" y1="12" x2="19" y2="12"></line>
                                </svg>
                                <span>Tambah Akun</span>
                            </button>
                        </div>

                        <div class="akun-toolbar">
                            <div class="akun-search-wrap">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#8C7E74" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <circle cx="11" cy="11" r="8"></circle>
                                    <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
                                </svg>
                                <input type="search" id="searchAkunInput" placeholder="Cari nama atau username..." aria-label="Cari akun">
                            </div>
                            <div class="akun-filter-pills" role="group" aria-label="Filter peran akun">
                                <button type="button" class="filter-pill active" data-role-filter="all">Semua</button>
                                <button type="button" class="filter-pill" data-role-filter="admin">Owner</button>
                                <button type="button" class="filter-pill" data-role-filter="kasir">Kasir</button>
                            </div>
                        </div>

                        <div class="akun-table-wrap">
                            <table class="akun-table">
                                <thead>
                                    <tr>
                                        <th>Nama</th>
                                        <th>Username</th>
                                        <th>Peran</th>
                                        <th class="th-actions">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody id="kelolaAkunTableBody">
                                    <?php if (empty($daftarAkun)): ?>
                                        <tr>
                                            <td colspan="4" class="akun-empty-cell">Belum ada akun terdaftar.</td>
                                        </tr>
                                    <?php else: ?>
                                        <?php foreach ($daftarAkun as $ak): ?>
                                            <?php
                                            $akId    = (int) ($ak['id'] ?? 0);
                                            $akNama  = (string) ($ak['nama'] ?? '');
                                            $akUser  = (string) ($ak['username'] ?? '');
                                            $akRole  = (string) ($ak['role'] ?? 'kasir');
                                            $isSelf  = $akId === $ownerId;
                                            $akInit  = strtoupper(substr($akNama !== '' ? $akNama : 'U', 0, 1));
                                            ?>
                                            <tr>
                                                <td>
                                                    <div class="akun-user-cell">
                                                        <span class="akun-mini-avatar"><?= e($akInit) ?></span>
                                                        <div>
                                                            <div class="akun-name"><?= e($akNama) ?><?= $isSelf ? ' <span class="self-tag">(Anda)</span>' : '' ?></div>
                                                        </div>
                                                    </div>
                                                </td>
                                                <td><span class="akun-username">@<?= e($akUser) ?></span></td>
                                                <td>
                                                    <span class="role-badge <?= $akRole === 'admin' ? 'role-owner' : 'role-kasir' ?>">
                                                        <?= $akRole === 'admin' ? 'Owner' : 'Kasir' ?>
                                                    </span>
                                                </td>
                                                <td class="td-actions">
                                                    <button type="button" class="btn-row-action btn-edit-akun" data-id="<?= $akId ?>">Edit</button>
                                                    <button type="button"
                                                            class="btn-row-action btn-delete-akun"
                                                            data-id="<?= $akId ?>"
                                                            <?= $isSelf ? 'disabled title="Tidak dapat menghapus akun yang sedang login"' : '' ?>>
                                                        Hapus
                                                    </button>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </section>
            </div>
        </div>
    </main>

    <!-- ==================== MODAL TAMBAH / EDIT AKUN ==================== -->
    <div class="owner-modal-backdrop" id="modalAkun" hidden aria-hidden="true">
        <div class="owner-modal-card" role="dialog" aria-modal="true" aria-labelledby="modalAkunTitle">
            <div class="owner-modal-header">
                <div>
                    <h3 id="modalAkunTitle">Tambah Akun</h3>
                    <p id="modalAkunSub">Buat akun staf baru untuk akses Kasir atau Owner.</p>
                </div>
                <button type="button" class="btn-modal-close" id="btnCloseModalAkun" aria-label="Tutup modal">&times;</button>
            </div>

            <form id="formModalAkun" class="modal-akun-form" novalidate>
                <input type="hidden" id="modalAkunId" value="">

                <div class="form-field">
                    <label for="modalAkunNama">Nama Lengkap</label>
                    <input type="text" id="modalAkunNama" class="form-input" placeholder="Contoh: Jihan Amanda" minlength="2" maxlength="100" required>
                </div>

                <div class="form-grid-2">
                    <div class="form-field">
                        <label for="modalAkunUsername">Username</label>
                        <input type="text" id="modalAkunUsername" class="form-input" placeholder="Contoh: kasir2" minlength="3" maxlength="50" required>
                    </div>
                    <div class="form-field">
                        <label for="modalAkunRole">Peran</label>
                        <select id="modalAkunRole" class="form-input">
                            <option value="kasir">Kasir</option>
                            <option value="admin">Owner</option>
                        </select>
                    </div>
                </div>

                <div class="form-field">
                    <label for="modalAkunPassword" id="labelModalAkunPassword">Password</label>
                    <input type="password" id="modalAkunPassword" class="form-input" placeholder="Minimal 8 karakter" autocomplete="new-password">
                </div>

                <div class="owner-modal-footer">
                    <button type="button" class="btn-owner-secondary" id="btnBatalModalAkun">Batal</button>
                    <button type="submit" class="btn-owner-primary" id="btnSimpanModalAkun">Simpan Akun</button>
                </div>
            </form>
        </div>
    </div>

    <!-- ==================== MODAL KONFIRMASI HAPUS AKUN ==================== -->
    <div class="owner-modal-backdrop" id="modalHapusAkun" hidden aria-hidden="true">
        <div class="owner-modal-card owner-modal-sm" role="dialog" aria-modal="true" aria-labelledby="modalHapusTitle">
            <div class="owner-modal-header">
                <div>
                    <h3 id="modalHapusTitle">Hapus Akun?</h3>
                    <p id="modalHapusDesc">Akun yang dihapus tidak dapat login kembali.</p>
                </div>
                <button type="button" class="btn-modal-close" id="btnCloseModalHapus" aria-label="Tutup modal">&times;</button>
            </div>
            <div class="owner-modal-footer">
                <button type="button" class="btn-owner-secondary" id="btnBatalHapusAkun">Batal</button>
                <button type="button" class="btn-owner-danger" id="btnKonfirmasiHapusAkun">Ya, Hapus</button>
            </div>
        </div>
    </div>

    <script>
        window.__INITIAL_OWNER_ACCOUNTS__ = <?= json_encode($daftarAkun, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
    </script>
    <script src="<?= e(asset('js/js-owner/pengaturan.js') . '?v=' . (int) @filemtime(APP_ROOT . '/public/assets/js/js-owner/pengaturan.js')) ?>"></script>
</body>
</html>
