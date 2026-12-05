/**
 * Logic untuk halaman Stok Kasir
 * Menangani toggle dropdown profil kasir, tutup di luar area, dan tombol Escape
 */
document.addEventListener('DOMContentLoaded', () => {
    /* ===================== DROPDOWN PROFIL KASIR & PINTASAN TANGGAL ===================== */
    const dropdownWrapper = document.getElementById('profileDropdownWrapper');
    const dropdownBtn     = document.getElementById('profileDropdownBtn');
    const dateWrapper     = document.getElementById('dateDropdownWrapper');
    const dateFilterBtn   = document.getElementById('dateFilterBtn');

    if (dropdownBtn && dropdownWrapper) {
        dropdownBtn.addEventListener('click', (e) => {
            e.stopPropagation();
            if (dateWrapper) {
                dateWrapper.classList.remove('active');
                if (dateFilterBtn) dateFilterBtn.setAttribute('aria-expanded', 'false');
            }
            const isActive = dropdownWrapper.classList.toggle('active');
            dropdownBtn.setAttribute('aria-expanded', isActive ? 'true' : 'false');
        });

        document.addEventListener('click', (e) => {
            if (!dropdownWrapper.contains(e.target)) {
                dropdownWrapper.classList.remove('active');
                dropdownBtn.setAttribute('aria-expanded', 'false');
            }
        });

        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape' || e.key === 'Esc') {
                dropdownWrapper.classList.remove('active');
                dropdownBtn.setAttribute('aria-expanded', 'false');
            }
        });
    }

    if (dateFilterBtn && dateWrapper) {
        dateFilterBtn.addEventListener('click', (e) => {
            e.stopPropagation();
            if (dropdownWrapper) {
                dropdownWrapper.classList.remove('active');
                if (dropdownBtn) dropdownBtn.setAttribute('aria-expanded', 'false');
            }
            const isDateActive = dateWrapper.classList.toggle('active');
            dateFilterBtn.setAttribute('aria-expanded', isDateActive ? 'true' : 'false');
        });

        document.addEventListener('click', (e) => {
            if (!dateWrapper.contains(e.target)) {
                dateWrapper.classList.remove('active');
                dateFilterBtn.setAttribute('aria-expanded', 'false');
            }
        });

        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape' || e.key === 'Esc') {
                dateWrapper.classList.remove('active');
                dateFilterBtn.setAttribute('aria-expanded', 'false');
            }
        });

        const bulanIndo = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
        let lastIso = '';
        const pad2 = (n) => String(n).padStart(2, '0');
        const toIso = (d) => `${d.getFullYear()}-${pad2(d.getMonth() + 1)}-${pad2(d.getDate())}`;
        const toIndo = (d) => `${pad2(d.getDate())} ${bulanIndo[d.getMonth()]} ${d.getFullYear()}`;

        const tickRealtimeDate = () => {
            const now  = new Date();
            const yest = new Date(now.getFullYear(), now.getMonth(), now.getDate() - 1);
            const tIso = toIso(now);
            const yIso = toIso(yest);
            const hm   = `${pad2(now.getHours())}:${pad2(now.getMinutes())}`;

            if (dateFilterBtn.getAttribute('data-live-date') === '1') {
                const sp = dateFilterBtn.querySelector('span');
                if (sp) sp.textContent = `Hari Ini, ${toIndo(now)} • ${hm}`;
            }
            if (tIso !== lastIso) {
                const presets = dateWrapper.querySelectorAll('.date-preset-item');
                if (presets[0]?.querySelector('small')) presets[0].querySelector('small').textContent = toIndo(now);
                if (presets[1]) {
                    if (presets[1].querySelector('small')) presets[1].querySelector('small').textContent = toIndo(yest);
                    try {
                        const u = new URL(presets[1].href, window.location.origin);
                        u.searchParams.set('tanggal', yIso);
                        presets[1].href = u.pathname + u.search;
                    } catch (err) {}
                }
                const inp = document.getElementById('inputFilterTanggal');
                if (inp) {
                    const minD = new Date(now.getFullYear(), now.getMonth(), now.getDate() - 13);
                    inp.min = toIso(minD);
                    inp.max = tIso;
                    if (lastIso !== '') inp.value = tIso;
                }
                lastIso = tIso;
            }
        };
        tickRealtimeDate();
        setInterval(tickRealtimeDate, 1000);
    }
});
