<div class="card mb-3">
    <div class="card-header">Rincian Batch</div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>Obat</th>
                        <th>No. Bets</th>
                        <th>Kedaluwarsa</th>
                        <th class="text-end">Stok Sistem</th>
                        <th class="text-end">Stok Fisik</th>
                        <th class="text-end">Selisih</th>
                        <th>Keterangan</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($opname->opnameDetail as $detail)
                        <tr>
                            <td>{{ $detail->stokBatch?->obat?->nama ?? '-' }}</td>
                            <td>{{ $detail->stokBatch?->nomor_bets ?? '-' }}</td>
                            <td>{{ $detail->stokBatch?->tanggal_kedaluwarsa?->format('d-m-Y') ?? '-' }}</td>
                            <td class="text-end">{{ number_format($detail->stok_sistem, 2, ',', '.') }}</td>
                            <td class="text-end">{{ number_format($detail->stok_fisik, 2, ',', '.') }}</td>
                            <td class="text-end">{{ number_format($detail->selisih, 2, ',', '.') }}</td>
                            <td>{{ $detail->keterangan ?? '-' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
</div>
