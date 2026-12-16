<?php
/**
 * Komponen bersama Modal Konfirmasi Pembayaran Tunai (2 kolom + kalkulator kembalian).
 * Dipakai oleh dashboard.php dan pesanan.php agar tampilan & form POST tetap konsisten.
 *
 * Variabel yang diharapkan dari view pemanggil:
 * - $tunaiFormAction (string): URL target POST form
 * - $statusFilter    (string)
 * - $cari            (string)
 * - $halAktif        (int)
 * - $perHalaman      (int)
 * - $returnTanggal   (string, opsional)
 */
$tunaiFormAction = isset($tunaiFormAction) ? (string) $tunaiFormAction : url('kasir');
$returnTanggal   = isset($returnTanggal) ? (string) $returnTanggal : '';
?>
    <!-- ==================== MODAL KONFIRMASI PEMBAYARAN TUNAI (POST + CSRF) ==================== -->
    <div class="modal-overlay" id="tunaiVerifyModal" role="dialog" aria-modal="true" aria-labelledby="tunaiVerifyModalTitle">
        <div class="verify-modal-box">
            <div class="verify-modal-header">
                <div>
                    <h3 class="verify-modal-title" id="tunaiVerifyModalTitle">Konfirmasi Pembayaran Tunai</h3>
                    <p class="verify-modal-subtitle">Periksa ulang total sebelum konfirmasi.</p>
                </div>
                <button type="button" class="verify-modal-close" id="btnCloseTunaiModal" aria-label="Tutup">&times;</button>
            </div>

            <div class="verify-modal-grid">
                <!-- Kolom Kiri: Info Pesanan & Daftar Menu dari API -->
                <div class="verify-col-left">
                    <div class="verify-order-title">ID Pesanan <span id="tvOrderId">-</span></div>
                    <div class="verify-info-list">
                        <div class="verify-info-line" id="tvCustomer">-</div>
                        <div class="verify-info-line">Nomor Meja: <span id="tvMeja">-</span></div>
                        <div class="verify-info-line">Nama / Jumlah Item: <span id="tvItemSummary">-</span></div>
                        <div class="verify-info-line">Metode Pembayaran: <strong>Tunai</strong></div>
                    </div>

                    <div class="verify-badge-rows">
                        <div class="verify-badge-row">
                            <span>Status Pembayaran</span>
                            <span class="badge-pill badge-belum-bayar" id="tvBadgeBayar">Belum Bayar</span>
                        </div>
                        <div class="verify-badge-row">
                            <span>Status Pesanan</span>
                            <span class="badge-pill badge-menunggu" id="tvBadgeStatus">Menunggu Pembayaran</span>
                        </div>
                    </div>

                    <div class="verify-info-line verify-duration">Waktu Pesanan: <span id="tvDurasi">-</span></div>

                    <div class="verify-divider"></div>

                    <div class="verify-items-wrap" id="tvItemsList"></div>
                </div>

                <!-- Kolom Kanan: Ringkasan Pembayaran, Kalkulator Kembalian, & Form POST -->
                <form class="verify-col-right" id="tunaiVerifyForm" method="POST" action="<?= e($tunaiFormAction) ?>">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="aksi" value="bayar_tunai">
                    <input type="hidden" name="pesanan_id" id="tunaiPesananId" value="">
                    <input type="hidden" name="uang_diterima" id="tunaiUangDiterimaHidden" value="">
                    <input type="hidden" name="return_status" value="<?= e($statusFilter) ?>">
                    <input type="hidden" name="return_q" value="<?= e($cari) ?>">
                    <input type="hidden" name="return_hal" value="<?= (int) $halAktif ?>">
                    <input type="hidden" name="return_per" value="<?= (int) $perHalaman ?>">
                    <?php if ($returnTanggal !== ''): ?>
                        <input type="hidden" name="return_tanggal" value="<?= e($returnTanggal) ?>">
                    <?php endif; ?>

                    <h4 class="verify-section-heading">Ringkasan Pembayaran</h4>
                    <div class="verify-note-line">Catatan: <span id="tvCatatan">Tidak ada</span></div>

                    <div class="verify-summary-rows">
                        <div class="verify-summary-row">
                            <span>Subtotal</span>
                            <span id="tvSubtotal">Rp 0</span>
                        </div>
                        <div class="verify-summary-row">
                            <span>Pajak (10%)</span>
                            <span id="tvPajak">Rp 0</span>
                        </div>
                    </div>

                    <div class="verify-divider"></div>

                    <div class="verify-total-row">
                        <span>Total Pembayaran</span>
                        <span id="tvTotal">Rp 0</span>
                    </div>

                    <!-- Input Uang Diterima (kalkulator kembalian klien + disimpan ke sesi kasir) -->
                    <div class="cash-input-group">
                        <div class="cash-input-row">
                            <label for="inputUangDiterima" class="cash-input-label">Uang Diterima</label>
                            <div class="cash-field-wrap">
                                <span class="cash-prefix">Rp</span>
                                <input type="text" id="inputUangDiterima" class="cash-field-input" value="0" inputmode="numeric" autocomplete="off">
                            </div>
                        </div>
                        <div class="cash-quick-chips">
                            <button type="button" class="cash-chip" data-nominal="pas">Uang Pas</button>
                            <button type="button" class="cash-chip" data-nominal="30000">Rp 30.000</button>
                            <button type="button" class="cash-chip" data-nominal="50000">Rp 50.000</button>
                            <button type="button" class="cash-chip" data-nominal="100000">Rp 100.000</button>
                        </div>
                        <div class="cash-error-msg" id="cashErrorMsg" style="display: none;">Nominal uang diterima kurang dari total pembayaran.</div>
                    </div>

                    <div class="verify-kembalian-row">
                        <span>Kembalian</span>
                        <strong id="tvKembalian">Rp 0</strong>
                    </div>

                    <div class="verify-modal-actions">
                        <button type="submit" class="btn-verify-primary" id="btnSubmitTunaiSuccess">Konfirmasi Pembayaran</button>
                        <button type="button" class="btn-verify-outline" id="btnCancelTunaiModal">Batal</button>
                        <button type="button" class="btn-verify-danger" id="btnCancelOrderFromTunai">Batalkan Pesanan</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
