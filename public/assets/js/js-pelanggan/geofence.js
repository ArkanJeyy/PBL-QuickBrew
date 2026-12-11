(function () {
  'use strict';

  function galatLokasi(judul, pesan) {
    var error = new Error(pesan);
    error.judul = judul;
    return error;
  }

  function ambilKoordinat(labelUlang) {
    labelUlang = labelUlang || 'Cek Ulang Lokasi';
    return new Promise(function (resolve, reject) {
      if (window.isSecureContext === false) {
        reject(galatLokasi('Akses lokasi diblokir', 'Buka QuickBrew melalui alamat HTTPS untuk memeriksa lokasi.'));
        return;
      }
      if (!navigator.geolocation) {
        reject(galatLokasi('Lokasi tidak didukung', 'Gunakan browser yang mendukung pemeriksaan lokasi.'));
        return;
      }

      navigator.geolocation.getCurrentPosition(function (posisi) {
        resolve({ latitude: posisi.coords.latitude, longitude: posisi.coords.longitude });
      }, function (error) {
        if (error.code === 1) {
          reject(galatLokasi('Izin lokasi diperlukan', 'Buka pengaturan situs di browser, izinkan akses lokasi, lalu pilih ' + labelUlang + '.'));
        } else if (error.code === 3) {
          reject(galatLokasi('Waktu pencarian habis', 'GPS belum mendapat posisi Anda. Coba pindah ke tempat yang lebih terbuka, lalu cek ulang.'));
        } else {
          reject(galatLokasi('Lokasi belum ditemukan', 'Pastikan layanan lokasi di perangkat aktif, lalu pilih ' + labelUlang + '.'));
        }
      }, { enableHighAccuracy: true, timeout: 15000, maximumAge: 0 });
    });
  }

  function verifikasi(url, koordinat) {
    return fetch(url, {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
      body: JSON.stringify(koordinat)
    }).then(function (response) {
      return response.json().then(function (hasil) {
        return { status: response.status, ok: response.ok, hasil: hasil };
      });
    });
  }

  window.QuickBrewGeofence = { ambilKoordinat: ambilKoordinat, verifikasi: verifikasi };

  var gate = document.querySelector('[data-geofence]');
  if (!gate) return;

  var status = gate.querySelector('[data-geofence-status]');
  var judul = gate.querySelector('[data-geofence-title]');
  var pesan = gate.querySelector('[data-geofence-message]');
  var ulang = gate.querySelector('[data-geofence-retry]');
  var pengukuran = gate.querySelector('[data-geofence-metrics]');
  var jarak = gate.querySelector('[data-geofence-distance]');
  var radius = gate.querySelector('[data-geofence-radius]');
  var formatMeter = new Intl.NumberFormat('id-ID', { maximumFractionDigits: 2 });
  var mengecek = false;

  function tampilkan(keadaan, teksJudul, teksPesan) {
    status.hidden = false;
    status.dataset.state = keadaan;
    judul.textContent = teksJudul;
    pesan.textContent = teksPesan;
    pengukuran.hidden = true;
  }

  function gagal(teksJudul, teksPesan) {
    tampilkan('error', teksJudul, teksPesan);
    mengecek = false;
    ulang.hidden = false;
    ulang.disabled = false;
  }

  function tanganiHasil(response) {
    var hasil = response.hasil;
    var data = (hasil && hasil.data) || {};
    if (response.ok && hasil && hasil.success === true && data.verified === true) {
      var redirect = typeof data.redirect === 'string' && data.redirect ? data.redirect : gate.dataset.geofenceRedirect;
      var tujuan = new URL(redirect, window.location.href);
      if (tujuan.origin === window.location.origin) {
        tampilkan('success', 'Lokasi terverifikasi', 'Anda akan diarahkan ke halaman pemesanan.');
        ulang.hidden = true;
        window.location.replace(tujuan.href);
        return;
      }
    }

    if (response.status === 403 && data.kode === 'diluar_radius') {
      gagal('Anda di luar radius pemesanan', 'Dekati lokasi kafe, lalu pilih Cek Ulang Lokasi.');
      if (Number.isFinite(data.jarak_meter) && Number.isFinite(data.radius_meter)) {
        jarak.textContent = formatMeter.format(data.jarak_meter) + ' m';
        radius.textContent = formatMeter.format(data.radius_meter) + ' m';
        pengukuran.hidden = false;
      }
      return;
    }

    if (response.status === 429) {
      gagal('Terlalu banyak percobaan', 'Tunggu sebentar sebelum mengecek lokasi kembali.');
      return;
    }

    gagal('Lokasi belum terverifikasi', (hasil && hasil.message) || 'Pemeriksaan belum berhasil. Silakan cek ulang lokasi.');
  }

  function cekLokasi() {
    if (mengecek) return;
    mengecek = true;
    ulang.disabled = true;
    tampilkan('loading', 'Mengecek lokasi Anda', 'Izinkan akses lokasi jika browser menampilkannya.');
    ambilKoordinat().then(function (koordinat) {
      tampilkan('loading', 'Memverifikasi lokasi', 'Kami sedang mengecek jarak Anda dari kafe.');
      return verifikasi(gate.dataset.geofenceUrl, koordinat).then(tanganiHasil).catch(function () {
        gagal('Pemeriksaan gagal', 'Server belum dapat memeriksa lokasi. Periksa koneksi internet, lalu cek ulang.');
      });
    }, function (error) {
      gagal(error.judul, error.message);
    });
  }

  ulang.addEventListener('click', cekLokasi);
  cekLokasi();
})();
