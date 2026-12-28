    <table>
        <thead>
            <tr>
                <th>Tanggal</th><th>Sumber</th><th>Golongan</th><th>No. Dokumen</th><th>Pasien/Pembeli</th>
                <th>Obat/Komponen</th><th class="num">Jumlah</th><th class="num">Harga Satuan</th>
                <th class="num">Pendapatan</th><th class="num">HPP</th><th class="num">Laba</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($kelompok as $baris)
                <tr>
                    <td>{{ $baris['tanggal'] }}</td>
                    <td>{{ $labelSumber[$baris['sumber']] ?? $baris['sumber'] }}</td>
                    <td>{{ $baris['golongan'] ?? '' }}</td>
                    <td>{{ $baris['no_dokumen'] }}</td>
                    <td>{{ $baris['pasien_pembeli'] }}</td>
                    <td>{{ $baris['obat'] }}</td>
                    <td class="num">{{ $fmtQty($baris['jumlah']) }}</td>
                    <td class="num">{{ $baris['harga_satuan'] === null ? '' : $fmt($baris['harga_satuan']) }}</td>
                    <td class="num">{{ $fmt($baris['pendapatan']) }}</td>
                    <td class="num">{{ $fmt($baris['hpp']) }}</td>
                    <td class="num">{{ $fmt($baris['laba']) }}</td>
                </tr>
            @empty
                <tr><td colspan="11">{{ $pesanKosong }}</td></tr>
            @endforelse
            @if ($kelompok->isNotEmpty())
                <tr class="tutup">
                    <td>{{ $labelSubtotal }}</td>
                    <td colspan="7"></td>
                    <td class="num">{{ $fmt($kelompok->reduce(fn ($t, $b) => bcadd($t, $b['pendapatan'], 6), '0.000000')) }}</td>
                    <td class="num">{{ $fmt($kelompok->reduce(fn ($t, $b) => bcadd($t, $b['hpp'], 6), '0.000000')) }}</td>
                    <td class="num">{{ $fmt($kelompok->reduce(fn ($t, $b) => bcadd($t, $b['laba'], 6), '0.000000')) }}</td>
                </tr>
            @endif
        </tbody>
    </table>
