@izin('satusehat.pemetaan', 'lihat')
    <div class="modal fade" id="modal-terminologi" tabindex="-1" aria-labelledby="judul-modal-terminologi" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="judul-modal-terminologi">Cari Terminologi</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body">
                    <input type="search" id="terminologi-cari" class="form-control" autocomplete="off"
                        placeholder="Ketik kode atau nama, minimal 2 huruf">
                    <div id="terminologi-info" class="form-text"></div>
                    <div id="terminologi-hasil" class="list-group mt-2"></div>
                </div>
            </div>
        </div>
    </div>

    @push('scripts')
        <script>
            (function () {
                var modalEl = document.getElementById('modal-terminologi');
                if (!modalEl || typeof bootstrap === 'undefined') {
                    return;
                }

                var modal = bootstrap.Modal.getOrCreateInstance(modalEl);
                var input = document.getElementById('terminologi-cari');
                var hasil = document.getElementById('terminologi-hasil');
                var info = document.getElementById('terminologi-info');
                var url = @json(route('satusehat-terminologi.cari'));
                var targetKode = null;
                var targetDisplay = null;
                var sistem = null;
                var timer = null;
                var controller = null;

                function setInfo(teks) {
                    info.textContent = teks || '';
                }

                function kosongkanHasil() {
                    hasil.textContent = '';
                }

                function pilih(item) {
                    var kode = document.querySelector('input[name="' + targetKode + '"]');
                    var display = targetDisplay
                        ? document.querySelector('input[name="' + targetDisplay + '"]')
                        : null;

                    if (kode) {
                        kode.value = item.kode;
                        kode.dispatchEvent(new Event('input', { bubbles: true }));
                    }
                    if (display) {
                        display.value = item.display || '';
                        display.dispatchEvent(new Event('input', { bubbles: true }));
                    }

                    modal.hide();
                }

                function render(items) {
                    kosongkanHasil();

                    if (!items.length) {
                        setInfo('Tidak ada hasil. Coba kata lain.');
                        return;
                    }

                    setInfo(items.length + ' hasil. Klik untuk memilih.');

                    items.forEach(function (item) {
                        var tombol = document.createElement('button');
                        tombol.type = 'button';
                        tombol.className = 'list-group-item list-group-item-action';
                        tombol.textContent = item.kode + ' — ' + item.display;
                        tombol.addEventListener('click', function () {
                            pilih(item);
                        });
                        hasil.appendChild(tombol);
                    });
                }

                function cari() {
                    var q = input.value.trim();

                    if (q.length < 2) {
                        kosongkanHasil();
                        setInfo('Ketik minimal 2 huruf.');
                        return;
                    }

                    if (controller) {
                        controller.abort();
                    }
                    controller = new AbortController();
                    setInfo('Mencari...');

                    fetch(url + '?sistem=' + encodeURIComponent(sistem) + '&q=' + encodeURIComponent(q), {
                        headers: { 'Accept': 'application/json' },
                        signal: controller.signal,
                    })
                        .then(function (response) {
                            if (!response.ok) {
                                throw new Error('Gagal mencari.');
                            }

                            return response.json();
                        })
                        .then(render)
                        .catch(function (error) {
                            if (error.name !== 'AbortError') {
                                kosongkanHasil();
                                setInfo(error.message);
                            }
                        });
                }

                document.addEventListener('click', function (event) {
                    var tombol = event.target.closest('.pilih-terminologi');
                    if (!tombol) {
                        return;
                    }

                    targetKode = tombol.dataset.kodeName;
                    targetDisplay = tombol.dataset.displayName || null;
                    sistem = tombol.dataset.sistem;
                    input.value = '';
                    kosongkanHasil();
                    setInfo('Ketik kode atau nama, minimal 2 huruf.');
                    modal.show();
                    setTimeout(function () {
                        input.focus();
                    }, 200);
                });

                input.addEventListener('input', function () {
                    clearTimeout(timer);
                    timer = setTimeout(cari, 300);
                });

                input.addEventListener('keydown', function (event) {
                    if (event.key === 'Enter') {
                        event.preventDefault();
                        var pertama = hasil.querySelector('button');
                        if (pertama) {
                            pertama.click();
                        }
                    }
                });
            })();
        </script>
    @endpush
@endizin
