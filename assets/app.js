/* Logika antarmuka Sistem Pencatatan Laundry.
 * PENTING: Tidak ada API key maupun URL OmniRoute di file ini.
 * Seluruh panggilan API dan AI melewati endpoint PHP lokal di folder api/.
 */
(function () {
  'use strict';

  var state = {
    petugas: null,
    pelanggan: [],
    sumberKategori: 'manual'
  };

  var LABEL_KATEGORI = {
    biasa: 'Biasa',
    noda: 'Noda',
    rawan_luntur: 'Rawan Luntur'
  };

  var LABEL_STATUS = {
    diterima: 'Diterima',
    dicuci: 'Dicuci',
    disetrika: 'Disetrika',
    siap: 'Siap',
    diambil: 'Diambil',
    batal: 'Batal'
  };

  function el(id) {
    return document.getElementById(id);
  }

  function escapeHtml(val) {
    return String(val === null || val === undefined ? '' : val)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#39;');
  }

  function formatNota(id) {
    var s = String(id);
    while (s.length < 4) s = '0' + s;
    return '#LN-' + s;
  }

  function formatWaktu(dt) {
    if (!dt) return '-';
    var parts = String(dt).replace('T', ' ').slice(0, 16);
    return parts;
  }

  var toastTimer = null;
  function showToast(pesan, isError) {
    var t = el('toast');
    t.textContent = pesan;
    t.className = isError ? 'toast is-error' : 'toast';
    t.hidden = false;
    if (toastTimer) clearTimeout(toastTimer);
    toastTimer = setTimeout(function () {
      t.hidden = true;
    }, 3500);
  }

  function setAlert(id, pesan, tipe) {
    var box = el(id);
    if (!pesan) {
      box.hidden = true;
      box.textContent = '';
      box.className = 'alert';
      return;
    }
    box.className = 'alert alert-' + (tipe || 'info');
    box.textContent = pesan;
    box.hidden = false;
  }

  function apiFetch(url, options) {
    var opts = Object.assign({
      credentials: 'same-origin',
      headers: {}
    }, options || {});

    if (opts.body && typeof opts.body !== 'string') {
      opts.headers['Content-Type'] = 'application/json';
      opts.body = JSON.stringify(opts.body);
    }

    return fetch(url, opts).then(function (res) {
      return res.text().then(function (text) {
        var data = {};
        try {
          data = text ? JSON.parse(text) : {};
        } catch (e) {
          data = { error: { code: 'RESPONS_BUKAN_JSON', message: 'Respons server tidak valid.' } };
        }
        return { ok: res.ok, status: res.status, data: data };
      });
    }).then(function (result) {
      if (result.status === 401 && url.indexOf('api/login.php') === -1 && url.indexOf('api/me.php') === -1) {
        tampilkanLogin('Sesi Anda telah berakhir. Silakan masuk kembali.');
      }
      return result;
    });
  }

  function getErrorMessage(data, fallback) {
    if (data && data.error && data.error.message) {
      return data.error.message;
    }
    return fallback || 'Terjadi kesalahan. Silakan coba lagi.';
  }

  function tampilkanLogin(pesanError) {
    state.petugas = null;
    el('view-app').hidden = true;
    el('view-login').hidden = false;
    setAlert('login-alert', pesanError || '', 'error');
  }

  function tampilkanApp(petugas) {
    state.petugas = petugas;
    el('petugas-label').textContent = petugas.nama_lengkap + ' (@' + petugas.username + ')';
    el('view-login').hidden = true;
    el('view-app').hidden = false;
    setAlert('login-alert', '', '');
    muatPelanggan('');
    muatDaftarKerja();
  }

  function pindahTab(namaTab) {
    var buttons = document.querySelectorAll('.tabs .tab');
    var panels = document.querySelectorAll('.tab-panel');
    buttons.forEach(function (btn) {
      var aktif = btn.getAttribute('data-tab') === namaTab;
      btn.classList.toggle('active', aktif);
      btn.setAttribute('aria-selected', aktif ? 'true' : 'false');
    });
    panels.forEach(function (panel) {
      var aktif = panel.id === 'panel-' + namaTab;
      panel.hidden = !aktif;
      panel.classList.toggle('active', aktif);
    });

    if (namaTab === 'kerja') {
      muatDaftarKerja();
    } else if (namaTab === 'pesanan-baru') {
      isiDropdownPelanggan(el('cari-pelanggan-pilih').value);
    } else if (namaTab === 'pelanggan') {
      muatPelanggan(el('input-cari-pelanggan').value.trim());
    }
  }

  function setSumberKategori(sumber) {
    state.sumberKategori = sumber === 'ai' ? 'ai' : 'manual';
    var badge = el('badge-sumber');
    if (state.sumberKategori === 'ai') {
      badge.className = 'badge badge-ai';
      badge.textContent = 'AI';
    } else {
      badge.className = 'badge badge-manual';
      badge.textContent = 'Manual';
    }
  }

  // -------------------------------------------------------------------------
  // DAFTAR KERJA (PESANAN)
  // -------------------------------------------------------------------------
  function muatDaftarKerja() {
    var semua = el('toggle-semua').checked;
    var paket = el('filter-paket').value;
    var params = [];
    if (semua) params.push('semua=1');
    if (paket) params.push('paket=' + encodeURIComponent(paket));
    var url = 'api/pesanan.php' + (params.length ? '?' + params.join('&') : '');

    apiFetch(url).then(function (res) {
      if (!res.ok) {
        if (res.status !== 401) {
          showToast(getErrorMessage(res.data, 'Gagal memuat daftar kerja.'), true);
        }
        return;
      }

      var r = res.data.ringkasan || {};
      el('stat-aktif').textContent = String(r.aktif || 0);
      el('stat-kilat').textContent = String(r.kilat_aktif || 0);
      el('stat-siap').textContent = String(r.siap_ambil || 0);
      el('stat-selesai').textContent = String(r.selesai_atau_batal || 0);

      renderTabelKerja(res.data.items || []);
    }).catch(function () {
      showToast('Tidak dapat menghubungi server.', true);
    });
  }

  function buildOptions(mapObj, selectedVal) {
    return Object.keys(mapObj).map(function (key) {
      var sel = key === selectedVal ? ' selected' : '';
      return '<option value="' + escapeHtml(key) + '"' + sel + '>' + escapeHtml(mapObj[key]) + '</option>';
    }).join('');
  }

  function renderTabelKerja(items) {
    var tbody = el('tbody-kerja');
    if (!items.length) {
      tbody.innerHTML = '<tr><td colspan="6" class="empty">Tidak ada pesanan yang cocok dengan filter saat ini.</td></tr>';
      return;
    }

    tbody.innerHTML = items.map(function (ps) {
      var selesai = ps.status === 'diambil' || ps.status === 'batal';
      var rowClass = selesai ? 'row-selesai' : (ps.paket === 'kilat' ? 'row-kilat' : '');
      var paketBadge = ps.paket === 'kilat'
        ? '<span class="badge badge-kilat">Kilat</span>'
        : '<span class="badge badge-reguler">Reguler</span>';
      var sumberBadge = ps.sumber_kategori === 'ai'
        ? '<span class="badge badge-ai">AI</span>'
        : '<span class="badge badge-manual">Manual</span>';
      var catatanHtml = ps.catatan
        ? '<div>' + escapeHtml(ps.catatan) + '</div>'
        : '<div class="muted">-</div>';
      var saranHtml = ps.saran_penanganan
        ? '<div class="saran-text">Saran: ' + escapeHtml(ps.saran_penanganan) + '</div>'
        : '';

      return '<tr class="' + rowClass + '">' +
        '<td><div class="cell-title">' + escapeHtml(formatNota(ps.id)) + '</div>' +
          '<div class="cell-sub">' + escapeHtml(formatWaktu(ps.waktu_masuk)) + '</div></td>' +
        '<td><div class="cell-title">' + escapeHtml(ps.nama_pelanggan) + '</div>' +
          '<div class="cell-sub">' + escapeHtml(ps.no_hp) + '</div>' +
          '<div class="cell-sub">' + escapeHtml(ps.alamat) + '</div></td>' +
        '<td>' + paketBadge + '<div class="cell-sub">' + escapeHtml(ps.berat_kg) + ' kg</div></td>' +
        '<td>' + catatanHtml + saranHtml + '</td>' +
        '<td><div class="action-stack">' +
          '<select class="compact-select" data-action="ubah-kategori" data-id="' + ps.id + '" aria-label="Kategori pesanan ' + ps.id + '">' +
            buildOptions(LABEL_KATEGORI, ps.kategori) +
          '</select>' +
          '<div>' + sumberBadge + '</div>' +
        '</div></td>' +
        '<td><select class="compact-select" data-action="ubah-status" data-id="' + ps.id + '" aria-label="Status pesanan ' + ps.id + '">' +
          buildOptions(LABEL_STATUS, ps.status) +
        '</select></td>' +
      '</tr>';
    }).join('');
  }

  function updatePesanan(id, payload, pesanSukses) {
    apiFetch('api/pesanan.php?id=' + encodeURIComponent(id), {
      method: 'PATCH',
      body: payload
    }).then(function (res) {
      if (!res.ok) {
        showToast(getErrorMessage(res.data, 'Gagal memperbarui pesanan.'), true);
        muatDaftarKerja();
        return;
      }
      showToast(pesanSukses, false);
      muatDaftarKerja();
      muatPelanggan(el('input-cari-pelanggan').value.trim());
    }).catch(function () {
      showToast('Koneksi gagal saat memperbarui pesanan.', true);
      muatDaftarKerja();
    });
  }

  // -------------------------------------------------------------------------
  // PELANGGAN & RIWAYAT
  // -------------------------------------------------------------------------
  function muatPelanggan(query) {
    var url = 'api/pelanggan.php' + (query ? '?q=' + encodeURIComponent(query) : '');
    apiFetch(url).then(function (res) {
      if (!res.ok) {
        if (res.status !== 401) {
          showToast(getErrorMessage(res.data, 'Gagal memuat pelanggan.'), true);
        }
        return;
      }
      if (!query) {
        state.pelanggan = res.data.items || [];
        isiDropdownPelanggan(el('cari-pelanggan-pilih').value);
      }
      renderTabelPelanggan(res.data.items || []);
    }).catch(function () {
      showToast('Tidak dapat memuat data pelanggan.', true);
    });
  }

  function renderTabelPelanggan(items) {
    var tbody = el('tbody-pelanggan');
    if (!items.length) {
      tbody.innerHTML = '<tr><td colspan="4" class="empty">Data pelanggan tidak ditemukan.</td></tr>';
      return;
    }

    tbody.innerHTML = items.map(function (pl) {
      return '<tr>' +
        '<td><div class="cell-title">' + escapeHtml(pl.nama) + '</div>' +
          '<div class="cell-sub">' + escapeHtml(pl.alamat) + '</div></td>' +
        '<td><code>' + escapeHtml(pl.no_hp) + '</code></td>' +
        '<td>' + escapeHtml(pl.total_pesanan) + '</td>' +
        '<td><div class="action-stack">' +
          '<button type="button" class="btn btn-secondary btn-sm" data-action="riwayat" data-id="' + pl.id + '">Riwayat</button>' +
          '<button type="button" class="btn btn-primary btn-sm" data-action="pilih-pesan" data-id="' + pl.id + '">Pesan</button>' +
        '</div></td>' +
      '</tr>';
    }).join('');
  }

  function isiDropdownPelanggan(filterText, selectedId) {
    var select = el('ps-pelanggan');
    var current = selectedId ? String(selectedId) : select.value;
    var q = String(filterText || '').trim().toLowerCase();

    var filtered = state.pelanggan.filter(function (pl) {
      if (!q) return true;
      return String(pl.nama).toLowerCase().indexOf(q) !== -1 ||
             String(pl.no_hp).toLowerCase().indexOf(q) !== -1;
    });

    var opts = '<option value="">-- Pilih pelanggan --</option>' +
      filtered.map(function (pl) {
        var sel = String(pl.id) === current ? ' selected' : '';
        return '<option value="' + pl.id + '"' + sel + '>' +
          escapeHtml(pl.nama + ' — ' + pl.no_hp) + '</option>';
      }).join('');
    select.innerHTML = opts;
    tampilkanInfoPelangganTerpilih();
  }

  function tampilkanInfoPelangganTerpilih() {
    var id = el('ps-pelanggan').value;
    var info = el('info-pelanggan-terpilih');
    if (!id) {
      info.textContent = '';
      return;
    }
    var found = state.pelanggan.find(function (pl) {
      return String(pl.id) === String(id);
    });
    if (found) {
      info.textContent = 'Alamat antar: ' + found.alamat + ' | HP: ' + found.no_hp;
    } else {
      info.textContent = '';
    }
  }

  function bukaModalRiwayat(pelangganId) {
    el('tbody-riwayat').innerHTML = '<tr><td colspan="5" class="empty">Memuat riwayat...</td></tr>';
    el('judul-riwayat').textContent = 'Riwayat Pelanggan';
    el('subjudul-riwayat').textContent = '';
    el('modal-riwayat').hidden = false;

    apiFetch('api/pelanggan_detail.php?id=' + encodeURIComponent(pelangganId)).then(function (res) {
      if (!res.ok) {
        el('tbody-riwayat').innerHTML = '<tr><td colspan="5" class="empty">' +
          escapeHtml(getErrorMessage(res.data, 'Gagal memuat riwayat.')) + '</td></tr>';
        return;
      }

      var pl = res.data.pelanggan;
      el('judul-riwayat').textContent = 'Riwayat: ' + pl.nama;
      el('subjudul-riwayat').textContent = 'No. HP: ' + pl.no_hp + ' | Alamat: ' + pl.alamat;

      var riwayat = res.data.riwayat || [];
      if (!riwayat.length) {
        el('tbody-riwayat').innerHTML = '<tr><td colspan="5" class="empty">Pelanggan ini belum memiliki pesanan.</td></tr>';
        return;
      }

      el('tbody-riwayat').innerHTML = riwayat.map(function (rw) {
        var statusClass = rw.status === 'diambil'
          ? 'badge-status-diambil'
          : (rw.status === 'batal' ? 'badge-status-batal' : 'badge-status');
        return '<tr>' +
          '<td><div class="cell-title">' + escapeHtml(formatNota(rw.id)) + '</div>' +
            '<div class="cell-sub">' + escapeHtml(formatWaktu(rw.waktu_masuk)) + '</div></td>' +
          '<td><span class="badge badge-' + escapeHtml(rw.paket) + '">' + escapeHtml(rw.paket) + '</span></td>' +
          '<td>' + escapeHtml(rw.berat_kg) + ' kg</td>' +
          '<td><span class="badge badge-' + escapeHtml(rw.kategori) + '">' + escapeHtml(LABEL_KATEGORI[rw.kategori] || rw.kategori) + '</span>' +
            '<div class="cell-sub">' + escapeHtml(rw.catatan || '-') + '</div></td>' +
          '<td><span class="badge ' + statusClass + '">' + escapeHtml(LABEL_STATUS[rw.status] || rw.status) + '</span></td>' +
        '</tr>';
      }).join('');
    }).catch(function () {
      el('tbody-riwayat').innerHTML = '<tr><td colspan="5" class="empty">Koneksi gagal saat memuat riwayat.</td></tr>';
    });
  }

  function tutupModalRiwayat() {
    el('modal-riwayat').hidden = true;
  }

  // -------------------------------------------------------------------------
  // EVENT LISTENERS
  // -------------------------------------------------------------------------
  el('form-login').addEventListener('submit', function (e) {
    e.preventDefault();
    var username = el('login-username').value.trim();
    var password = el('login-password').value;
    if (!username || !password) {
      setAlert('login-alert', 'Nama pengguna dan kata sandi wajib diisi.', 'error');
      return;
    }

    var btn = el('btn-login');
    btn.disabled = true;
    btn.textContent = 'Memeriksa...';

    apiFetch('api/login.php', {
      method: 'POST',
      body: { username: username, password: password }
    }).then(function (res) {
      if (!res.ok) {
        setAlert('login-alert', getErrorMessage(res.data, 'Login gagal.'), 'error');
        return;
      }
      el('login-password').value = '';
      tampilkanApp(res.data.petugas);
    }).catch(function () {
      setAlert('login-alert', 'Tidak dapat menghubungi server.', 'error');
    }).finally(function () {
      btn.disabled = false;
      btn.textContent = 'Masuk';
    });
  });

  el('btn-logout').addEventListener('click', function () {
    apiFetch('api/logout.php', { method: 'POST' }).then(function () {
      tampilkanLogin('');
      showToast('Berhasil keluar.', false);
    }).catch(function () {
      tampilkanLogin('');
    });
  });

  document.querySelectorAll('.tabs .tab').forEach(function (btn) {
    btn.addEventListener('click', function () {
      pindahTab(btn.getAttribute('data-tab'));
    });
  });

  el('filter-paket').addEventListener('change', muatDaftarKerja);
  el('toggle-semua').addEventListener('change', muatDaftarKerja);
  el('btn-refresh-kerja').addEventListener('click', muatDaftarKerja);

  el('tbody-kerja').addEventListener('change', function (e) {
    var target = e.target;
    var action = target.getAttribute('data-action');
    var id = target.getAttribute('data-id');
    if (!action || !id) return;

    if (action === 'ubah-kategori') {
      updatePesanan(id, { kategori: target.value }, 'Kategori pesanan ' + formatNota(id) + ' diubah manual.');
    } else if (action === 'ubah-status') {
      var st = target.value;
      if (st === 'batal' && !window.confirm('Tandai pesanan ' + formatNota(id) + ' sebagai batal?')) {
        muatDaftarKerja();
        return;
      }
      updatePesanan(id, { status: st }, 'Status pesanan ' + formatNota(id) + ' diperbarui ke ' + (LABEL_STATUS[st] || st) + '.');
    }
  });

  el('cari-pelanggan-pilih').addEventListener('input', function () {
    isiDropdownPelanggan(this.value);
  });
  el('ps-pelanggan').addEventListener('change', tampilkanInfoPelangganTerpilih);
  el('btn-ke-pelanggan').addEventListener('click', function () {
    pindahTab('pelanggan');
    el('pl-nama').focus();
  });

  // Jika petugas mengganti kategori sendiri setelah AI -> otomatis tanda Manual
  el('ps-kategori').addEventListener('change', function () {
    setSumberKategori('manual');
  });

  el('btn-ai').addEventListener('click', function () {
    var catatan = el('ps-catatan').value.trim();
    if (!catatan) {
      setAlert('ai-feedback', 'Isi catatan cucian dulu sebelum menekan Analisis Catatan (AI).', 'warn');
      el('ps-catatan').focus();
      return;
    }

    var btn = el('btn-ai');
    btn.disabled = true;
    btn.textContent = 'Menganalisis...';
    el('ai-status-text').textContent = 'Menghubungi layanan AI melalui server...';
    setAlert('ai-feedback', '', '');

    apiFetch('api/ai_analisis.php', {
      method: 'POST',
      body: { catatan: catatan }
    }).then(function (res) {
      if (!res.ok || !res.data.ai_berhasil) {
        var msg = getErrorMessage(
          res.data,
          'AI sedang gangguan atau lambat. Silakan pilih kategori secara manual dan simpan pesanan.'
        );
        setAlert('ai-feedback', msg, 'warn');
        el('ai-status-text').textContent = 'Fallback aktif: silakan pilih kategori sendiri.';
        setSumberKategori('manual');
        el('ps-kategori').focus();
        return;
      }

      el('ps-kategori').value = res.data.kategori;
      el('ps-saran').value = res.data.saran_penanganan || '';
      setSumberKategori('ai');

      var info = 'Saran AI diterapkan: kategori "' + (LABEL_KATEGORI[res.data.kategori] || res.data.kategori) +
        '". Silakan periksa atau ganti manual jika kurang sesuai.';
      if (res.data.filter_janji_diterapkan) {
        info += ' (Kalimat janji berlebihan disaring oleh server.)';
      }
      setAlert('ai-feedback', info, 'success');
      el('ai-status-text').textContent = 'Berhasil dianalisis. Mengubah dropdown akan menandainya sebagai Manual.';
    }).catch(function () {
      setAlert(
        'ai-feedback',
        'AI tidak dapat dihubungi. Pesanan tetap bisa disimpan dengan memilih kategori secara manual.',
        'warn'
      );
      el('ai-status-text').textContent = 'Fallback aktif: silakan pilih kategori sendiri.';
      setSumberKategori('manual');
      el('ps-kategori').focus();
    }).finally(function () {
      btn.disabled = false;
      btn.textContent = 'Analisis Catatan (AI)';
    });
  });

  el('form-pesanan').addEventListener('submit', function (e) {
    e.preventDefault();
    setAlert('pesanan-alert', '', '');

    var pelangganId = el('ps-pelanggan').value;
    var beratKg = el('ps-berat').value;
    var paket = el('ps-paket').value;
    var catatan = el('ps-catatan').value.trim();
    var kategori = el('ps-kategori').value;
    var saran = el('ps-saran').value.trim();

    if (!pelangganId || !beratKg || Number(beratKg) <= 0) {
      setAlert('pesanan-alert', 'Pilih pelanggan dan isi berat cucian lebih dari 0 kg.', 'error');
      return;
    }

    var btn = el('btn-simpan-pesanan');
    btn.disabled = true;

    apiFetch('api/pesanan.php', {
      method: 'POST',
      body: {
        pelanggan_id: Number(pelangganId),
        berat_kg: Number(beratKg),
        paket: paket,
        catatan: catatan,
        kategori: kategori,
        saran_penanganan: saran,
        sumber_kategori: state.sumberKategori
      }
    }).then(function (res) {
      if (!res.ok) {
        setAlert('pesanan-alert', getErrorMessage(res.data, 'Gagal menyimpan pesanan.'), 'error');
        return;
      }
      el('form-pesanan').reset();
      el('cari-pelanggan-pilih').value = '';
      setSumberKategori('manual');
      setAlert('ai-feedback', '', '');
      el('ai-status-text').textContent = 'AI hanya memberi saran; Anda tetap bisa mengubah kategorinya.';
      isiDropdownPelanggan('');
      showToast('Pesanan ' + formatNota(res.data.id) + ' tersimpan!', false);
      muatPelanggan(el('input-cari-pelanggan').value.trim());
      pindahTab('kerja');
    }).catch(function () {
      setAlert('pesanan-alert', 'Koneksi gagal saat menyimpan pesanan.', 'error');
    }).finally(function () {
      btn.disabled = false;
    });
  });

  el('btn-reset-pesanan').addEventListener('click', function () {
    setSumberKategori('manual');
    setAlert('ai-feedback', '', '');
    setAlert('pesanan-alert', '', '');
    el('info-pelanggan-terpilih').textContent = '';
    el('ai-status-text').textContent = 'AI hanya memberi saran; Anda tetap bisa mengubah kategorinya.';
  });

  el('form-pelanggan').addEventListener('submit', function (e) {
    e.preventDefault();
    setAlert('pelanggan-alert', '', '');

    var nama = el('pl-nama').value.trim();
    var noHp = el('pl-hp').value.trim();
    var alamat = el('pl-alamat').value.trim();

    if (!nama || !noHp || !alamat) {
      setAlert('pelanggan-alert', 'Nama, nomor HP, dan alamat wajib diisi semua.', 'error');
      return;
    }

    var btn = el('btn-simpan-pelanggan');
    btn.disabled = true;

    apiFetch('api/pelanggan.php', {
      method: 'POST',
      body: { nama: nama, no_hp: noHp, alamat: alamat }
    }).then(function (res) {
      if (!res.ok) {
        setAlert('pelanggan-alert', getErrorMessage(res.data, 'Gagal menyimpan pelanggan.'), 'error');
        return;
      }
      el('form-pelanggan').reset();
      el('input-cari-pelanggan').value = '';
      setAlert('pelanggan-alert', 'Pelanggan "' + res.data.nama + '" berhasil ditambahkan.', 'success');
      showToast('Pelanggan baru tersimpan.', false);
      muatPelanggan('');
    }).catch(function () {
      setAlert('pelanggan-alert', 'Koneksi gagal saat menyimpan pelanggan.', 'error');
    }).finally(function () {
      btn.disabled = false;
    });
  });

  el('form-cari-pelanggan').addEventListener('submit', function (e) {
    e.preventDefault();
    muatPelanggan(el('input-cari-pelanggan').value.trim());
  });

  el('input-cari-pelanggan').addEventListener('input', function () {
    if (this.value.trim() === '') {
      muatPelanggan('');
    }
  });

  el('tbody-pelanggan').addEventListener('click', function (e) {
    var btn = e.target.closest('button[data-action]');
    if (!btn) return;
    var action = btn.getAttribute('data-action');
    var id = btn.getAttribute('data-id');
    if (action === 'riwayat') {
      bukaModalRiwayat(id);
    } else if (action === 'pilih-pesan') {
      pindahTab('pesanan-baru');
      el('cari-pelanggan-pilih').value = '';
      isiDropdownPelanggan('', id);
      el('ps-berat').focus();
    }
  });

  el('btn-tutup-modal').addEventListener('click', tutupModalRiwayat);
  el('modal-backdrop').addEventListener('click', tutupModalRiwayat);
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape' && !el('modal-riwayat').hidden) {
      tutupModalRiwayat();
    }
  });

  // Cek sesi saat halaman dibuka pertama kali
  apiFetch('api/me.php').then(function (res) {
    if (res.ok && res.data && res.data.petugas) {
      tampilkanApp(res.data.petugas);
    } else {
      tampilkanLogin('');
    }
  }).catch(function () {
    tampilkanLogin('');
  });
})();
