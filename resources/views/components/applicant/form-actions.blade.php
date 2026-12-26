{{-- Tombol bawah formulir: lanjut paling menonjol, simpan saja di sebelahnya, kembali sebagai tautan. --}}
@props(['next', 'back', 'backUrl', 'save' => true])

<div class="ap-actions">
    <button type="submit" name="nav_action" value="next" class="go">{{ $next }}<x-applicant.icon name="arrow" :stroke="3" /></button>
    @if ($save)
        <button type="submit" name="nav_action" value="save" class="keep">Simpan saja dulu</button>
    @endif
    <a href="{{ $backUrl }}" class="prev"><x-applicant.icon name="back" :stroke="2.5" />{{ $back }}</a>
</div>
