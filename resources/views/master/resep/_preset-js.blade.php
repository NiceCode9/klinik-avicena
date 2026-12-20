<script>
    document.addEventListener('change', (e) => {
        const sel = e.target.closest?.('.preset-signa');
        if (!sel) {
            return;
        }

        const opsi = sel.selectedOptions[0];
        if (!opsi || !opsi.dataset.frekuensi) {
            return;
        }

        const wadah = sel.closest('[data-preset-scope]') || sel.closest('.item-card') || sel.closest('.modal-body');
        if (!wadah) {
            return;
        }

        const isi = (field, nilai) => {
            if (nilai === undefined || nilai === '') {
                return;
            }
            const el = wadah.querySelector('[data-field="' + field + '"]');
            if (el) {
                el.value = nilai;
            }
        };

        isi('frekuensi', opsi.dataset.frekuensi);
        isi('periode', opsi.dataset.periode);
        isi('satuan_periode', opsi.dataset.satuanPeriode);
        isi('kode_rute', opsi.dataset.kodeRute);
        isi('lama_hari', opsi.dataset.lamaHari);
        wadah.dispatchEvent(new Event('input', { bubbles: true }));
        sel.value = '';
    });
</script>
