@izin('satusehat.pemetaan', 'lihat')
    <div class="modal fade" id="modal-terminologi" tabindex="-1" aria-labelledby="judul-modal-terminologi" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="judul-modal-terminologi">Cari Terminologi</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body">
                    <div id="terminologi-info" class="form-text mb-2">Centang satu baris untuk memilih.</div>
                    <table class="table table-sm table-hover align-middle w-100" id="terminologi-tabel">
                        <thead class="table-light"></thead>
                        <tbody></tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    @push('scripts')
        <script>
            (function () {
                var modalEl = document.getElementById('modal-terminologi');
                var tabelEl = document.getElementById('terminologi-tabel');
                if (!modalEl || !tabelEl) {
                    return;
                }

                var url = @json(route('satusehat-terminologi.cari'));
                var targetKode = null;
                var targetDisplay = null;
                var sistemAktif = null;
                var modal = null;
                var tabel = null;

                var KOLOM = {
                    loinc: ['id', 'kategori', 'nama_pemeriksaan', 'permintaan_hasil', 'spesimen', 'tipe_hasil', 'satuan', 'metode_analisis', 'code', 'display', 'component', 'property', 'timing', 'system', 'scale', 'method', 'unit_of_measure', 'code_of_system', 'version_first_released', 'version_last_released'],
                    snomed: ['id', 'concept_id', 'term', 'prop'],
                };

                function escapeHtml(teks) {
                    return String(teks)
                        .replace(/&/g, '&amp;')
                        .replace(/</g, '&lt;')
                        .replace(/>/g, '&gt;')
                        .replace(/"/g, '&quot;');
                }

                function isiField(nama, nilai) {
                    if (!nama) {
                        return;
                    }

                    document.querySelectorAll('input[name="' + nama + '"]').forEach(function (el) {
                        el.value = nilai || '';
                        el.dispatchEvent(new Event('input', { bubbles: true }));
                    });
                }

                function pilih(kode, display) {
                    isiField(targetKode, kode);
                    isiField(targetDisplay, display);

                    if (modal) {
                        modal.hide();
                    }
                }

                function judulKolom(kolom) {
                    return kolom.replace(/_/g, ' ').replace(/\b\w/g, function (huruf) {
                        return huruf.toUpperCase();
                    });
                }

                function kolomUntuk(sistem) {
                    return KOLOM[sistem === 'specimen' ? 'snomed' : sistem];
                }

                function definisiKolom(sistem) {
                    var kolom = [{
                        data: 'id',
                        name: 'id',
                        orderable: false,
                        searchable: false,
                        className: 'text-center',
                        width: '40px',
                        render: function (data, type, row) {
                            var kode = sistem === 'loinc' ? row.code : row.concept_id;
                            var display = sistem === 'loinc'
                                ? (row.nama_pemeriksaan || row.display || '')
                                : (row.term || '');
                            var el = document.createElement('input');
                            el.type = 'checkbox';
                            el.className = 'form-check-input pilih-item';
                            el.dataset.kode = kode;
                            el.dataset.display = display;
                            el.setAttribute('aria-label', 'Pilih ' + kode);
                            return el;
                        },
                    }];

                    kolomUntuk(sistem).forEach(function (nama) {
                        kolom.push({
                            data: nama,
                            title: judulKolom(nama),
                            render: function (data) {
                                if (data === null || data === '') {
                                    return '<span class="text-muted">-</span>';
                                }
                                return escapeHtml(data);
                            },
                        });
                    });

                    return kolom;
                }

                function bangunKepala(sistem) {
                    var thead = tabelEl.querySelector('thead');
                    thead.textContent = '';
                    var tr = document.createElement('tr');
                    var kolomKepala = [''].concat(kolomUntuk(sistem));

                    kolomKepala.forEach(function (nama) {
                        var th = document.createElement('th');
                        th.textContent = nama === '' ? '' : judulKolom(nama);
                        tr.appendChild(th);
                    });

                    thead.appendChild(tr);
                }

                function muatTabel(sistem) {
                    if (typeof window.DataTable === 'undefined') {
                        document.getElementById('terminologi-info').textContent =
                            'Komponen tabel belum termuat. Muat ulang halaman.';
                        return;
                    }

                    if (tabel) {
                        tabel.destroy();
                        tabel = null;
                    }

                    bangunKepala(sistem);

                    tabel = new window.DataTable(tabelEl, {
                        serverSide: true,
                        processing: true,
                        ajax: {
                            url: url,
                            data: function (d) {
                                d.sistem = sistem;
                                return d;
                            },
                        },
                        columns: definisiKolom(sistem),
                        pageLength: 10,
                        lengthMenu: [10, 25, 50, 100],
                        scrollX: true,
                        order: [],
                        language: {
                            processing: '<span class="spinner-border spinner-border-sm" role="status"></span> Memuat data...',
                            search: 'Cari:',
                            lengthMenu: 'Tampilkan _MENU_ data',
                            info: 'Menampilkan _START_ sampai _END_ dari _TOTAL_ data',
                            infoEmpty: 'Tidak ada data',
                            zeroRecords: 'Tidak ada data yang cocok',
                            paginate: { first: 'Awal', last: 'Akhir', previous: 'Sebelumnya', next: 'Berikutnya' },
                        },
                    });
                }

                tabelEl.addEventListener('change', function (event) {
                    var centang = event.target.closest('.pilih-item');
                    if (!centang) {
                        return;
                    }

                    tabelEl.querySelectorAll('.pilih-item').forEach(function (el) {
                        if (el !== centang) {
                            el.checked = false;
                        }
                    });

                    if (centang.checked) {
                        pilih(centang.dataset.kode, centang.dataset.display);
                    }
                });

                document.addEventListener('click', function (event) {
                    var tombolHapus = event.target.closest('.hapus-terminologi');
                    if (tombolHapus) {
                        isiField(tombolHapus.dataset.kodeName, '');
                        isiField(tombolHapus.dataset.displayName, '');
                        return;
                    }

                    var tombol = event.target.closest('.pilih-terminologi');
                    if (!tombol) {
                        return;
                    }

                    if (typeof bootstrap === 'undefined') {
                        return;
                    }

                    if (!modal) {
                        modal = bootstrap.Modal.getOrCreateInstance(modalEl);
                    }

                    targetKode = tombol.dataset.kodeName;
                    targetDisplay = tombol.dataset.displayName || null;

                    var sistem = tombol.dataset.sistem;
                    if (sistem !== sistemAktif || !tabel) {
                        sistemAktif = sistem;
                        muatTabel(sistem);
                    } else {
                        tabel.ajax.reload(null, false);
                    }

                    modal.show();
                });
            })();
        </script>
    @endpush
@endizin
