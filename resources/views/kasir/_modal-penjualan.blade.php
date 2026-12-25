@izin('apotek.penjualan', 'tambah')
<div class="modal fade" id="modal-penjualan" tabindex="-1" aria-labelledby="modal-penjualan-judul" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <form method="post" action="{{ route('penjualan-umum.store') }}" id="form-modal-penjualan">
            @csrf
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="modal-penjualan-judul">Penjualan Umum</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body">
                    <div class="alert alert-danger d-none" id="modal-penjualan-error">
                        <ul class="mb-0"></ul>
                    </div>
                    @include('apotek.penjualan._form')
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary" id="modal-penjualan-simpan">Simpan</button>
                </div>
            </div>
        </form>
    </div>
</div>

@push('scripts')
    @include('apotek.penjualan._scripts')
    <script>
        (function () {
            var form = document.getElementById('form-modal-penjualan');
            if (!form) {
                return;
            }

            var kotak = document.getElementById('modal-penjualan-error');
            var daftar = kotak.querySelector('ul');
            var tombol = document.getElementById('modal-penjualan-simpan');

            function tampilkanPesan(pesan) {
                daftar.innerHTML = '';
                pesan.forEach(function (item) {
                    var li = document.createElement('li');
                    li.textContent = item;
                    daftar.appendChild(li);
                });
                kotak.classList.remove('d-none');
            }

            form.addEventListener('submit', async function (event) {
                event.preventDefault();
                kotak.classList.add('d-none');
                daftar.innerHTML = '';
                tombol.disabled = true;

                try {
                    var res = await fetch(form.action, {
                        method: 'POST',
                        body: new FormData(form),
                        headers: { Accept: 'application/json' },
                    });
                    var data = await res.json().catch(function () { return {}; });

                    if (res.ok && data.url_bayar) {
                        window.location.href = data.url_bayar;
                        return;
                    }

                    var pesan = [];
                    if (data.errors) {
                        Object.values(data.errors).forEach(function (baris) {
                            pesan.push.apply(pesan, baris);
                        });
                    } else if (data.message) {
                        pesan.push(data.message);
                    }
                    tampilkanPesan(pesan.length > 0 ? pesan : ['Penjualan gagal disimpan. Silakan coba lagi.']);
                } catch (e) {
                    tampilkanPesan(['Penjualan gagal disimpan. Silakan coba lagi.']);
                } finally {
                    tombol.disabled = false;
                }
            });
        })();
    </script>
@endpush
@endizin
