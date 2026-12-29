<div class="modal fade" id="{{ $idModal }}" tabindex="-1" aria-labelledby="{{ $idModal }}-judul" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <form method="post" action="{{ $aksiForm ?? route('rujukan-lab.store') }}">
            @csrf
            <input type="hidden" name="pemeriksaan_id" value="{{ $pemeriksaan->id }}">
            <input type="hidden" name="asal" value="erm">
            <input type="hidden" name="modal" value="{{ $idModal }}">

            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="{{ $idModal }}-judul">{{ $judul }}</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>

                <div class="modal-body">
                    <p class="mb-1">
                        Pasien: <strong>{{ $pemeriksaan->kunjungan?->pasien?->nama_lengkap ?? '-' }}</strong>
                        ({{ $pemeriksaan->kunjungan?->pasien?->no_rekam_medis ?? '-' }})
                    </p>
                    <p class="mb-1">Dokter: {{ $pemeriksaan->dokter?->nama ?? '-' }}</p>
                    <p class="mb-3">Tanggal: {{ now()->format('d-m-Y H:i') }}</p>

                    <div class="mb-3">
                        <label class="form-label">Pemeriksaan {{ $label }}</label>
                        @forelse ($daftar as $lab)
                            <div class="form-check">
                                <input type="checkbox" class="form-check-input" name="{{ $inputName ?? 'pemeriksaan_lab_ids[]' }}"
                                    id="{{ $idModal }}-{{ $lab->id }}" value="{{ $lab->id }}"
                                    @checked(in_array($lab->id, (array) old($inputPath ?? 'pemeriksaan_lab_ids', [])))>
                                <label class="form-check-label" for="{{ $idModal }}-{{ $lab->id }}">
                                    {{ $lab->nama }} ({{ $lab->kode }})
                                </label>
                            </div>
                        @empty
                            <p class="text-muted mb-0">Belum ada pemeriksaan {{ strtolower($label) }}.</p>
                        @endforelse
                    </div>

                    <div class="mb-3">
                        <label class="form-label" for="{{ $idModal }}-catatan">Catatan Dokter</label>
                        <textarea name="catatan" id="{{ $idModal }}-catatan" class="form-control" rows="3" maxlength="1000">{{ old('catatan') }}</textarea>
                    </div>
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary">Kirim Rujukan</button>
                </div>
            </div>
        </form>
    </div>
</div>
