<tr class="baris-parameter">
    <td>
        <input type="hidden" name="parameter[{{ $index }}][id]" value="{{ $baris['id'] ?? '' }}">
        <input type="hidden" name="parameter[{{ $index }}][bidang]" value="{{ $baris['bidang'] ?? '' }}">
        <input type="hidden" name="parameter[{{ $index }}][nilai_rujukan_min_perempuan]" value="{{ $baris['nilai_rujukan_min_perempuan'] ?? '' }}">
        <input type="hidden" name="parameter[{{ $index }}][nilai_rujukan_max_perempuan]" value="{{ $baris['nilai_rujukan_max_perempuan'] ?? '' }}">
        <input type="text" name="parameter[{{ $index }}][nama_parameter]" maxlength="150"
            class="form-control form-control-sm" value="{{ $baris['nama_parameter'] ?? '' }}">
    </td>
    <td>
        <div class="input-group input-group-sm">
            <input type="text" name="parameter[{{ $index }}][kode_loinc]" maxlength="20" disabled
                class="form-control form-control-sm" value="{{ $baris['kode_loinc'] ?? '' }}">
            <input type="hidden" name="parameter[{{ $index }}][kode_loinc]"
                value="{{ $baris['kode_loinc'] ?? '' }}">
            @include('satusehat.terminologi._tombol', [
                'sistem' => 'loinc',
                'kodeName' => "parameter[$index][kode_loinc]",
                'displayName' => "parameter[$index][nama_loinc]",
            ])
        </div>
    </td>
    <td>
        <input type="text" name="parameter[{{ $index }}][nama_loinc]" maxlength="255" disabled
            class="form-control form-control-sm" value="{{ $baris['nama_loinc'] ?? '' }}">
        <input type="hidden" name="parameter[{{ $index }}][nama_loinc]"
            value="{{ $baris['nama_loinc'] ?? '' }}">
    </td>
    <td>
        <input type="text" name="parameter[{{ $index }}][satuan]" maxlength="50"
            class="form-control form-control-sm" value="{{ $baris['satuan'] ?? '' }}">
    </td>
    <td>
        <input type="text" name="parameter[{{ $index }}][satuan_ucum]" maxlength="30"
            class="form-control form-control-sm" value="{{ $baris['satuan_ucum'] ?? '' }}">
    </td>
    <td>
        <select name="parameter[{{ $index }}][jenis_nilai]" class="form-select form-select-sm">
            <option value="numerik" @selected(($baris['jenis_nilai'] ?? 'numerik') === 'numerik')>Numerik</option>
            <option value="kualitatif" @selected(($baris['jenis_nilai'] ?? '') === 'kualitatif')>Kualitatif</option>
        </select>
    </td>
    <td>
        <input type="number" step="0.001" name="parameter[{{ $index }}][nilai_rujukan_min]"
            class="form-control form-control-sm" value="{{ $baris['nilai_rujukan_min'] ?? '' }}">
    </td>
    <td>
        <input type="number" step="0.001" name="parameter[{{ $index }}][nilai_rujukan_max]"
            class="form-control form-control-sm" value="{{ $baris['nilai_rujukan_max'] ?? '' }}">
    </td>
    <td>
        <input type="text" name="parameter[{{ $index }}][keterangan_rujukan]" maxlength="255"
            class="form-control form-control-sm" placeholder="mis. Negatif / &lt; 200"
            value="{{ $baris['keterangan_rujukan'] ?? '' }}">
    </td>
    <td class="text-end">
        <div class="btn-group btn-group-sm">
            <button type="button" class="btn btn-outline-secondary geser-naik" title="Geser ke atas">
                <i class="bi bi-arrow-up"></i>
            </button>
            <button type="button" class="btn btn-outline-secondary geser-turun" title="Geser ke bawah">
                <i class="bi bi-arrow-down"></i>
            </button>
            <button type="button" class="btn btn-danger hapus-parameter">Hapus</button>
        </div>
    </td>
</tr>
