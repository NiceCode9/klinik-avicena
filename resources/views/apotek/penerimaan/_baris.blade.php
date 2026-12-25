@php
    $baris = $baris ?? [];
    $idObat = $baris['obat_id'] ?? '';
    $modeEd = $baris['ed_mode'] ?? 'spesifik';
@endphp

<tr>
    <td>
        <input type="hidden" name="detail[{{ $index }}][obat_id]" value="{{ $idObat }}" class="obat-id">
        <div class="input-group input-group-sm">
            <input type="text" class="form-control cari-obat" readonly
                aria-label="Obat terpilih" placeholder="Klik tombol cari untuk memilih obat"
                value="{{ $obatTerpilih[$idObat] ?? '' }}">
            <button type="button" class="btn btn-dark buka-list-obat" title="Cari obat">
                <i class="bi bi-search"></i> Cari
            </button>
        </div>
    </td>
    <td>
        <input type="text" name="detail[{{ $index }}][nomor_bets]" maxlength="50"
            class="form-control form-control-sm" value="{{ $baris['nomor_bets'] ?? '' }}">
    </td>
    <td>
        <select name="detail[{{ $index }}][ed_mode]" class="form-select form-select-sm ed-mode" aria-label="Mode kedaluwarsa">
            <option value="spesifik" @selected($modeEd === 'spesifik')>Tanggal Spesifik</option>
            <option value="bulan_tahun" @selected($modeEd === 'bulan_tahun')>Bulan–Tahun</option>
            <option value="kosong" @selected($modeEd === 'kosong')>Tanpa ED (+5 th)</option>
        </select>
        <input type="date" name="detail[{{ $index }}][tanggal_kedaluwarsa]"
            class="form-control form-control-sm mt-1 ed-spesifik" value="{{ $baris['tanggal_kedaluwarsa'] ?? '' }}"
            @if ($modeEd !== 'spesifik') style="display:none" @endif>
        <div class="d-flex gap-1 mt-1 ed-bulanan" @if ($modeEd !== 'bulan_tahun') style="display:none" @endif>
            <input type="number" name="detail[{{ $index }}][ed_bulan]" min="1" max="12" placeholder="Bulan"
                class="form-control form-control-sm" value="{{ $baris['ed_bulan'] ?? '' }}">
            <input type="number" name="detail[{{ $index }}][ed_tahun]" min="2020" max="2099" placeholder="Tahun"
                class="form-control form-control-sm" value="{{ $baris['ed_tahun'] ?? '' }}">
        </div>
    </td>
    <td>
        <input type="number" step="0.001" min="0.001" name="detail[{{ $index }}][jumlah]"
            class="form-control form-control-sm" value="{{ $baris['jumlah'] ?? '' }}">
    </td>
    <td>
        <input type="number" step="0.01" min="0" name="detail[{{ $index }}][harga_beli]"
            class="form-control form-control-sm" value="{{ $baris['harga_beli'] ?? '' }}">
    </td>
    <td>
        <select name="detail[{{ $index }}][diskon_mode]" class="form-select form-select-sm" aria-label="Mode diskon">
            <option value="" @selected(($baris['diskon_mode'] ?? '') === '')>Tanpa Diskon</option>
            <option value="persen" @selected(($baris['diskon_mode'] ?? '') === 'persen')>%</option>
            <option value="rupiah" @selected(($baris['diskon_mode'] ?? '') === 'rupiah')>Rupiah</option>
        </select>
        <input type="number" step="0.01" min="0" name="detail[{{ $index }}][diskon_value]" placeholder="Nilai"
            class="form-control form-control-sm mt-1" value="{{ $baris['diskon_value'] ?? '' }}">
    </td>
    <td class="text-end">
        <button type="button" class="btn btn-sm btn-outline-danger hapus-detail" title="Hapus baris">
            <i class="bi bi-x-lg"></i>
        </button>
    </td>
</tr>
