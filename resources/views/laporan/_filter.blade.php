<form method="get" class="row g-2 align-items-end mb-3">
    <div class="col-sm-6 col-md-3">
        <label for="dari" class="form-label">Dari</label>
        <input type="date" name="dari" id="dari" class="form-control" value="{{ $dari->toDateString() }}">
    </div>
    <div class="col-sm-6 col-md-3">
        <label for="sampai" class="form-label">Sampai</label>
        <input type="date" name="sampai" id="sampai" class="form-control" value="{{ $sampai->toDateString() }}">
    </div>
    @isset($shiftList)
        <div class="col-sm-8 col-md-4">
            <label for="shift_id" class="form-label">Shift</label>
            <select name="shift_id" id="shift_id" class="form-select">
                <option value="">Semua shift</option>
                @foreach ($shiftList as $shift)
                    <option value="{{ $shift->id }}" @selected((string) ($shiftId ?? '') === (string) $shift->id)>
                        {{ $shift->pengguna?->nama ?? '-' }} - {{ $shift->dibuka_pada?->format('d-m-Y H:i') }}
                    </option>
                @endforeach
            </select>
        </div>
    @endisset
    <div class="col-auto">
        <button type="submit" class="btn btn-primary">Tampilkan</button>
    </div>
</form>
