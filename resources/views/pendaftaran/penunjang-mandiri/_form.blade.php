@php
    $labTerpilih = (array) old('pemeriksaan_lab_ids', []);
    $radTerpilih = (array) old('radiologi_ids', []);
    $kunciError = collect($errors->keys());
    $labTerbuka = $labTerpilih !== [] || old('dokter_lab_id')
        || $kunciError->contains(fn ($k) => str_starts_with($k, 'pemeriksaan_lab_ids') || $k === 'dokter_lab_id');
    $radTerbuka = $radTerpilih !== [] || old('dokter_radiologi_id')
        || $kunciError->contains(fn ($k) => str_starts_with($k, 'radiologi_ids') || $k === 'dokter_radiologi_id');
@endphp

<style>
    #accordion-penunjang .penunjang-chevron { transition: transform .2s; }
    #accordion-penunjang [aria-expanded="false"] .penunjang-chevron { transform: rotate(-90deg); }
</style>

<div id="accordion-penunjang">
    <div class="card mb-3">
        <h6 class="card-header p-0">
            <button type="button" class="btn w-100 text-start px-3 py-2 fw-semibold"
                data-bs-toggle="collapse" data-bs-target="#collapse-lab"
                aria-expanded="{{ $labTerbuka ? 'true' : 'false' }}" aria-controls="collapse-lab">
                Pemeriksaan Lab
                <span class="badge text-bg-primary {{ count($labTerpilih) === 0 ? 'd-none' : '' }}" data-jumlah="pemeriksaan_lab_ids">{{ count($labTerpilih) }} dipilih</span>
                <i class="bi bi-chevron-down float-end penunjang-chevron"></i>
            </button>
        </h6>
        <div id="collapse-lab" class="collapse {{ $labTerbuka ? 'show' : '' }}" data-bs-parent="#accordion-penunjang">
            <div class="card-body">
                <div class="mb-3" style="max-width:420px">
                    <label class="form-label" for="dokter_lab_id">Dokter Lab</label>
                    <select name="dokter_lab_id" id="dokter_lab_id" class="form-select">
                        <option value="">-- pilih dokter lab --</option>
                        @foreach ($dokterLabList as $dokter)
                            <option value="{{ $dokter->id }}" @selected((string) old('dokter_lab_id') === (string) $dokter->id)>{{ $dokter->nama }}</option>
                        @endforeach
                    </select>
                </div>
                @forelse ($pemeriksaanLab as $p)
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="pemeriksaan_lab_ids[]" value="{{ $p->id }}" id="lab_{{ $p->id }}"
                            @checked(in_array((string) $p->id, $labTerpilih))>
                        <label class="form-check-label" for="lab_{{ $p->id }}">{{ $p->kode }} - {{ $p->nama }} (Rp {{ number_format($p->tarif, 0, ',', '.') }})</label>
                    </div>
                @empty
                    <p class="text-muted mb-0">Belum ada pemeriksaan lab aktif.</p>
                @endforelse
            </div>
        </div>
    </div>

    <div class="card mb-3">
        <h6 class="card-header p-0">
            <button type="button" class="btn w-100 text-start px-3 py-2 fw-semibold"
                data-bs-toggle="collapse" data-bs-target="#collapse-radiologi"
                aria-expanded="{{ $radTerbuka ? 'true' : 'false' }}" aria-controls="collapse-radiologi">
                Pemeriksaan Radiologi
                <span class="badge text-bg-primary {{ count($radTerpilih) === 0 ? 'd-none' : '' }}" data-jumlah="radiologi_ids">{{ count($radTerpilih) }} dipilih</span>
                <i class="bi bi-chevron-down float-end penunjang-chevron"></i>
            </button>
        </h6>
        <div id="collapse-radiologi" class="collapse {{ $radTerbuka ? 'show' : '' }}" data-bs-parent="#accordion-penunjang">
            <div class="card-body">
                <div class="mb-3" style="max-width:420px">
                    <label class="form-label" for="dokter_radiologi_id">Dokter Radiologi</label>
                    <select name="dokter_radiologi_id" id="dokter_radiologi_id" class="form-select">
                        <option value="">-- pilih dokter radiologi --</option>
                        @foreach ($dokterRadiologiList as $dokter)
                            <option value="{{ $dokter->id }}" @selected((string) old('dokter_radiologi_id') === (string) $dokter->id)>{{ $dokter->nama }}</option>
                        @endforeach
                    </select>
                </div>
                @forelse ($pemeriksaanRadiologi as $p)
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="radiologi_ids[]" value="{{ $p->id }}" id="rad_{{ $p->id }}"
                            @checked(in_array((string) $p->id, $radTerpilih))>
                        <label class="form-check-label" for="rad_{{ $p->id }}">{{ $p->kode }} - {{ $p->nama }} (Rp {{ number_format($p->harga_umum, 0, ',', '.') }})</label>
                    </div>
                @empty
                    <p class="text-muted mb-0">Belum ada pemeriksaan radiologi aktif.</p>
                @endforelse
            </div>
        </div>
    </div>
</div>

<div class="d-flex gap-2">
    <button type="submit" class="btn btn-primary">Simpan</button>
    <a href="{{ route('penunjang-mandiri.index') }}" class="btn btn-secondary">Batal</a>
</div>

@push('scripts')
<script>
    (function () {
        function perbaruiBadge(nama) {
            const badge = document.querySelector('[data-jumlah="' + nama + '"]');
            if (!badge) return;
            const jumlah = document.querySelectorAll('input[name="' + nama + '[]"]:checked').length;
            badge.textContent = jumlah + ' dipilih';
            badge.classList.toggle('d-none', jumlah === 0);
        }

        function semua() {
            perbaruiBadge('pemeriksaan_lab_ids');
            perbaruiBadge('radiologi_ids');
        }

        document.querySelectorAll('input[name="pemeriksaan_lab_ids[]"], input[name="radiologi_ids[]"]')
            .forEach(function (el) { el.addEventListener('change', semua); });

        semua();
    })();
</script>
@endpush
