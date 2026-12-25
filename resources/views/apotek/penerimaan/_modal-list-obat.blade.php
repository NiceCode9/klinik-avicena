<div class="modal fade" id="modal-list-obat" tabindex="-1" aria-labelledby="modal-list-obat-judul" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="modal-list-obat-judul">List Obat</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                <div class="d-flex justify-content-between align-items-start gap-3 mb-2">
                    <div>
                        <label class="form-label mb-1" for="list-per-page">Show</label>
                        <select id="list-per-page" class="form-select form-select-sm" style="width: 120px">
                            <option value="10" selected>10</option>
                            <option value="25">25</option>
                            <option value="50">50</option>
                            <option value="100">100</option>
                        </select>
                        <div class="form-text">entries</div>
                    </div>
                    <div class="input-group" style="max-width: 320px">
                        <input type="text" id="list-cari" class="form-control" placeholder="Cari..">
                        <button type="button" class="btn btn-dark" id="list-tombol-cari" title="Cari">
                            <i class="bi bi-search"></i>
                        </button>
                    </div>
                </div>

                <div class="table-responsive">
                    <table class="table table-sm align-middle">
                        <thead>
                            <tr>
                                <th>Obat</th>
                                <th>Jenis</th>
                                <th>Zat Aktif</th>
                                <th>Komposisi</th>
                                <th>Stok</th>
                                <th style="width:80px">Action</th>
                            </tr>
                        </thead>
                        <tbody id="daftar-list-obat">
                            <tr>
                                <td colspan="6" class="text-center text-muted">Memuat daftar obat...</td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div id="info-list-obat" class="small">Showing 0 to 0 of 0 entries</div>
                    <nav aria-label="Halaman daftar obat">
                        <ul class="pagination pagination-sm mb-0" id="halaman-list-obat"></ul>
                    </nav>
                </div>
            </div>
        </div>
    </div>
</div>
