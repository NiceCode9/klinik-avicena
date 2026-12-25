@php
    $baris = $baris ?? [];
    $idObat = $baris['obat_id'] ?? '';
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
        <input type="date" name="detail[{{ $index }}][tanggal_kedaluwarsa]"
            class="form-control form-control-sm" value="{{ $baris['tanggal_kedaluwarsa'] ?? '' }}">
    </td>
    <td>
        <input type="number" step="0.001" min="0.001" name="detail[{{ $index }}][jumlah]"
            class="form-control form-control-sm" value="{{ $baris['jumlah'] ?? '' }}">
    </td>
    <td>
        <input type="number" step="0.01" min="0" name="detail[{{ $index }}][harga_beli]"
            class="form-control form-control-sm" value="{{ $baris['harga_beli'] ?? '' }}">
    </td>
    <td class="text-end">
        <button type="button" class="btn btn-sm btn-outline-danger hapus-detail" title="Hapus baris">
            <i class="bi bi-x-lg"></i>
        </button>
    </td>
</tr>
