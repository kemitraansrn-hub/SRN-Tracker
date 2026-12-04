<form method="POST" action="{{ route('growth-specialist.followup.pulihkan.store') }}" onsubmit="return confirm('Pulihkan ' + @js($mitra->nama) + ' dari Red Zone? Mitra ini bisa di-follow up lagi mulai FU 1. Histori lama tetap tersimpan.');">
    @csrf
    <input type="hidden" name="mitra_id" value="{{ $mitra->id }}">
    <input type="hidden" name="tahap" value="{{ $tahap }}">
    <button type="submit" class="btn btn-primary" style="width:auto; font-size:11.5px; padding:5px 10px;">Pulihkan</button>
</form>
