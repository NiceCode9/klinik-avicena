@izin('lab.spesimen', 'tambah')
<div class="modal fade" id="modal-spesimen" tabindex="-1" aria-labelledby="modal-spesimen-judul" aria-hidden="true"
    data-auto-open="{{ $errors->any() ? old('permintaan_id') : '' }}">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <form method="post" action="{{ route('spesimen.store') }}" id="form-modal-spesimen">
            @csrf
            <input type="hidden" name="permintaan_id" id="modal-spesimen-permintaan-id" value="{{ old('permintaan_id') }}">
            <input type="hidden" name="asal" value="antrean">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="modal-spesimen-judul">Catat Pengambilan Spesimen</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body">
                    @if ($errors->any())
                        <div class="alert alert-danger">
                            <ul class="mb-0">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
                        </div>
                    @endif
                    <p class="mb-3">
                        Permintaan Lab: <strong id="modal-spesimen-no">-</strong><br>
                        Pasien: <strong id="modal-spesimen-pasien">-</strong>
                    </p>
                    @include('lab.spesimen._fields')
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary">Simpan</button>
                </div>
            </div>
        </form>
    </div>
</div>

@include('satusehat.terminologi._modal')

@push('scripts')
<script>
    (function () {
        const modalEl = document.getElementById('modal-spesimen');
        if (!modalEl) return;

        const form = modalEl.querySelector('form');
        const inputId = document.getElementById('modal-spesimen-permintaan-id');
        const noEl = document.getElementById('modal-spesimen-no');
        const pasienEl = document.getElementById('modal-spesimen-pasien');
        const kodeEls = form.querySelectorAll('input[name="kode_spesimen"]');
        const namaEls = form.querySelectorAll('input[name="nama_spesimen"]');
        const statusEl = form.querySelector('select[name="status"]');
        const catatanEl = form.querySelector('textarea[name="catatan"]');

        function tampilkanInfo(btn) {
            noEl.textContent = btn.dataset.noPermintaan || '-';
            pasienEl.textContent = btn.dataset.pasien || '-';
        }

        function kosongkanForm() {
            kodeEls.forEach(el => { el.value = ''; });
            namaEls.forEach(el => { el.value = ''; });
            if (statusEl) statusEl.value = 'diambil';
            if (catatanEl) catatanEl.value = '';
        }

        modalEl.addEventListener('show.bs.modal', function (event) {
            const btn = event.relatedTarget;
            if (!btn || !btn.dataset.permintaanId) return;
            kosongkanForm();
            inputId.value = btn.dataset.permintaanId;
            tampilkanInfo(btn);
        });

        const autoOpenId = modalEl.dataset.autoOpen;
        if (autoOpenId) {
            const btn = document.querySelector('.btn-buka-spesimen[data-permintaan-id="' + autoOpenId + '"]');
            if (btn) {
                tampilkanInfo(btn);
                bootstrap.Modal.getOrCreateInstance(modalEl).show();
            }
        }
    })();
</script>
@endpush
@endizin
