@izin('satusehat.pemetaan', 'lihat')
    <button type="button" class="btn btn-outline-secondary btn-sm pilih-terminologi"
        data-sistem="{{ $sistem }}"
        data-kode-name="{{ $kodeName }}"
        data-display-name="{{ $displayName }}"
        title="Cari {{ strtoupper($sistem) }}">
        Cari
    </button>
    <button type="button" class="btn btn-outline-danger btn-sm hapus-terminologi"
        data-kode-name="{{ $kodeName }}"
        data-display-name="{{ $displayName }}"
        title="Kosongkan {{ strtoupper($sistem) }}">
        &times;
    </button>
@endizin
