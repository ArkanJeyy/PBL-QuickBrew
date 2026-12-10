(function () {
  'use strict';

  var kartu = document.querySelector('[data-lokasi-kafe]');
  if (!kartu) return;

  var form = kartu.querySelector('[data-lokasi-form]');
  var fields = form.querySelector('fieldset');
  var nama = form.elements.nama_lokasi;
  var latitude = form.elements.latitude;
  var longitude = form.elements.longitude;
  var radius = form.elements.radius_meter;
  var aksi = kartu.querySelector('[data-lokasi-aksi]');
  var gps = kartu.querySelector('[data-lokasi-perangkat]');
  var badge = kartu.querySelector('[data-lokasi-terkunci]');
  var status = kartu.querySelector('[data-lokasi-status]');
  var ulang = kartu.querySelector('[data-lokasi-ulang]');
  var api = kartu.dataset.lokasiKafe;
  var gpsHelper = window.QuickBrewGeofence;

  function pesan(teks, keadaan) {
    status.textContent = teks;
    status.dataset.keadaan = keadaan || '';
    status.hidden = !teks;
  }

  function aturSibuk(sibuk) {
    fields.disabled = sibuk;
    form.setAttribute('aria-busy', String(sibuk));
  }

  function lokasiValid(data) {
    return data && typeof data.nama_lokasi === 'string' &&
      Number.isFinite(data.latitude) && Number.isFinite(data.longitude) &&
      Number.isFinite(data.radius_meter) && typeof data.locked_by_env === 'boolean';
  }

  function tampilkanLokasi(data, pesanBerhasil) {
    nama.value = data.nama_lokasi;
    latitude.value = data.latitude;
    longitude.value = data.longitude;
    radius.value = data.radius_meter;

    var terkunci = data.locked_by_env;
    [nama, latitude, longitude, radius].forEach(function (input) {
      input.readOnly = terkunci;
    });
    badge.hidden = !terkunci;
    aksi.hidden = terkunci;
    form.hidden = false;
    if (terkunci) {
      pesan('Lokasi mengikuti konfigurasi server dan hanya dapat dilihat.');
    } else {
      pesan(pesanBerhasil, 'sukses');
    }
  }

  function permintaan(opsi) {
    return fetch(api, opsi).then(function (response) {
      return response.json().catch(function () { return null; }).then(function (hasil) {
        return { status: response.status, ok: response.ok, hasil: hasil || {} };
      });
    });
  }

  function pesanAkses(kode) {
    if (kode === 401) return 'Sesi Anda berakhir. Masuk kembali untuk membuka pengaturan lokasi.';
    return 'Anda tidak memiliki akses ke pengaturan lokasi kafe.';
  }

  function muatLokasi() {
    form.hidden = true;
    badge.hidden = true;
    ulang.hidden = true;
    aturSibuk(true);
    pesan('Memuat pengaturan lokasi…');

    return permintaan({
      credentials: 'same-origin',
      cache: 'no-store',
      headers: { Accept: 'application/json' }
    }).then(function (respons) {
      if (respons.status === 401 || respons.status === 403) {
        pesan(pesanAkses(respons.status), 'galat');
        return;
      }
      if (!respons.ok || respons.hasil.success !== true || !lokasiValid(respons.hasil.data)) {
        throw new Error();
      }
      tampilkanLokasi(respons.hasil.data, '');
    }).catch(function () {
      pesan('Pengaturan lokasi belum bisa dimuat. Coba lagi.', 'galat');
      ulang.hidden = false;
    }).finally(function () {
      aturSibuk(false);
    });
  }

  ulang.addEventListener('click', muatLokasi);

  gps.addEventListener('click', function () {
    if (fields.disabled || aksi.hidden) return;
    if (!gpsHelper) {
      pesan('Lokasi perangkat belum bisa diambil. Masukkan koordinat secara manual.', 'galat');
      return;
    }
    aturSibuk(true);
    pesan('Mengambil lokasi perangkat…');
    gpsHelper.ambilKoordinat(gps.textContent.trim()).then(function (koordinat) {
      latitude.value = koordinat.latitude;
      longitude.value = koordinat.longitude;
      pesan('Koordinat perangkat sudah diisi. Pilih Simpan untuk menerapkan perubahan.', 'sukses');
    }).catch(function (error) {
      pesan(error.judul + '. ' + error.message, 'galat');
    }).finally(function () {
      aturSibuk(false);
    });
  });

  form.addEventListener('submit', function (event) {
    event.preventDefault();
    if (fields.disabled || form.hidden || aksi.hidden || !form.reportValidity()) return;

    var namaLokasi = nama.value.trim();
    if (!namaLokasi) {
      pesan('Isi nama lokasi kafe.', 'galat');
      nama.focus();
      return;
    }

    var perubahan = {
      nama_lokasi: namaLokasi,
      latitude: latitude.valueAsNumber,
      longitude: longitude.valueAsNumber,
      radius_meter: radius.valueAsNumber
    };
    aturSibuk(true);
    pesan('Menyimpan pengaturan lokasi…');

    permintaan({
      method: 'PUT',
      credentials: 'same-origin',
      headers: {
        Accept: 'application/json',
        'Content-Type': 'application/json',
        'X-CSRF-Token': kartu.dataset.csrfToken
      },
      body: JSON.stringify(perubahan)
    }).then(function (respons) {
      var hasil = respons.hasil;
      if (respons.status === 403 && hasil.data && hasil.data.locked_by_env === true) {
        return muatLokasi();
      }
      if (respons.status === 401 || respons.status === 403) {
        form.hidden = true;
        pesan(pesanAkses(respons.status), 'galat');
        return;
      }
      if (respons.status === 422) {
        pesan(hasil.message || 'Periksa kembali nama, koordinat, dan radius kafe.', 'galat');
        return;
      }
      if (!respons.ok || hasil.success !== true || !lokasiValid(hasil.data)) {
        throw new Error();
      }
      tampilkanLokasi(hasil.data, 'Pengaturan lokasi berhasil disimpan.');
    }).catch(function () {
      pesan('Pengaturan lokasi gagal disimpan. Coba lagi.', 'galat');
    }).finally(function () {
      aturSibuk(false);
    });
  });

  muatLokasi();
})();
