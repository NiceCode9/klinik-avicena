@php
    $barisLama = old('detail', []);
    $barisLama = is_array($barisLama) && $barisLama !== [] ? $barisLama : [[]];
@endphp

<script>
    (function () {
        var tabel = document.querySelector('#tabel-detail tbody');
        var template = document.getElementById('template-detail');
        var urlObat = @json(route('penerimaan.cari-obat'));
        var urlPasien = @json(route('penjualan-umum.cari-pasien'));
        var berikutnya = {{ max(array_keys($barisLama)) + 1 }};

        function pasangPencarian(input, url, wadahHasil, hidden, formatLabel) {
            var timer = null;

            input.addEventListener('input', function () {
                if (hidden) {
                    hidden.value = '';
                }
                clearTimeout(timer);
                var q = input.value.trim();
                if (q.length < 2) {
                    wadahHasil.innerHTML = '';
                    return;
                }
                timer = setTimeout(async function () {
                    var res = await fetch(url + '?q=' + encodeURIComponent(q), {
                        headers: { Accept: 'application/json' },
                    });
                    if (!res.ok) return;
                    var data = await res.json();
                    wadahHasil.innerHTML = '';
                    data.forEach(function (item) {
                        var tombol = document.createElement('button');
                        tombol.type = 'button';
                        tombol.className = 'list-group-item list-group-item-action py-1 small';
                        tombol.textContent = formatLabel(item);
                        tombol.addEventListener('click', function () {
                            if (hidden) {
                                hidden.value = item.id;
                            }
                            input.value = formatLabel(item);
                            wadahHasil.innerHTML = '';
                        });
                        wadahHasil.appendChild(tombol);
                    });
                }, 300);
            });

            input.addEventListener('blur', function () {
                setTimeout(function () { wadahHasil.innerHTML = ''; }, 150);
            });
        }

        function siapkanBaris(scope) {
            scope.querySelectorAll('.cari-obat').forEach(function (input) {
                pasangPencarian(
                    input,
                    urlObat,
                    input.closest('td').querySelector('.hasil-obat'),
                    input.closest('td').querySelector('.obat-id'),
                    function (item) {
                        return item.kode + ' - ' + item.nama
                            + (item.satuan ? ' (' + item.satuan.nama + ')' : '');
                    },
                );
            });
        }

        if (tabel) {
            siapkanBaris(tabel);
        }

        pasangPencarian(
            document.getElementById('pasien_cari'),
            urlPasien,
            document.querySelector('.hasil-pasien'),
            document.getElementById('pasien_id'),
            function (item) {
                return item.no_rekam_medis + ' - ' + item.nama_lengkap;
            },
        );

        document.getElementById('tambah-detail').addEventListener('click', function () {
            var baris = template.content.cloneNode(true);
            baris.querySelectorAll('input, select').forEach(function (input) {
                input.name = input.name.replace('__INDEX__', berikutnya);
            });
            siapkanBaris(baris);
            tabel.appendChild(baris);
            berikutnya++;
        });

        tabel.addEventListener('click', function (event) {
            var tombol = event.target.closest('.hapus-detail');
            if (tombol) {
                tombol.closest('tr').remove();
            }
        });
    })();
</script>
