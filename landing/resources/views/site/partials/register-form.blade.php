{{-- Form daftar pasang baru. Param: $packages, $selected (slug) --}}
@php($rp = fn ($v) => 'Rp'.number_format((float) $v, 0, ',', '.'))
<form action="{{ route('landing.site.register.submit') }}" method="POST" class="form-card" novalidate>
    @csrf
    @if($errors->any())
        <div class="alert alert-error" role="alert">Mohon periksa kembali isian yang ditandai.</div>
    @endif

    @if($packages->isEmpty())
        <div class="empty">Paket sedang diperbarui. Silakan hubungi Admin melalui WhatsApp untuk pendaftaran.</div>
    @else
        <div class="form-grid">
            @foreach([
                ['name', 'Nama lengkap', 'text', true, 'name', 100, null],
                ['whatsapp', 'Nomor WhatsApp', 'tel', true, 'tel', 20, 'Contoh: 0812xxxxxxxx'],
            ] as [$field, $label, $type, $required, $autocomplete, $max, $hint])
                <div class="field @error($field) has-error @enderror">
                    <label for="f-{{ $field }}">{{ $label }} @if($required)<span class="req" aria-hidden="true">*</span>@endif</label>
                    <input id="f-{{ $field }}" name="{{ $field }}" type="{{ $type }}" value="{{ old($field) }}" maxlength="{{ $max }}" autocomplete="{{ $autocomplete }}"
                           @if($required) required aria-required="true" @endif @error($field) aria-invalid="true" aria-describedby="e-{{ $field }}" @enderror
                           @if($type === 'tel') inputmode="tel" @endif>
                    @if($hint)<div class="hint">{{ $hint }}</div>@endif
                    @error($field)<div class="error" id="e-{{ $field }}">{{ $message }}</div>@enderror
                </div>
            @endforeach

            <div class="field full @error('package_slug') has-error @enderror">
                <label for="f-package">Paket internet <span class="req" aria-hidden="true">*</span></label>
                <select id="f-package" name="package_slug" required aria-required="true" @error('package_slug') aria-invalid="true" aria-describedby="e-package" @enderror>
                    <option value="">— Pilih paket —</option>
                    @foreach($packages as $p)
                        <option value="{{ $p['slug'] }}" @selected(old('package_slug', $selected ?? '') === $p['slug'])>
                            {{ $p['name'] }} — {{ $rp($p['monthly_price']) }}/bulan{{ $p['promo'] ? ' (Promo)' : '' }}
                        </option>
                    @endforeach
                </select>
                @error('package_slug')<div class="error" id="e-package">{{ $message }}</div>@enderror
            </div>

            <div class="field full @error('address') has-error @enderror">
                <label for="f-address">Alamat pemasangan <span class="req" aria-hidden="true">*</span></label>
                <textarea id="f-address" name="address" rows="2" maxlength="300" required aria-required="true" autocomplete="street-address"
                          @error('address') aria-invalid="true" aria-describedby="e-address" @enderror>{{ old('address') }}</textarea>
                @error('address')<div class="error" id="e-address">{{ $message }}</div>@enderror
            </div>

            <div class="field @error('location') has-error @enderror">
                <label for="f-location">Lokasi (desa / patokan / link Maps)</label>
                <input id="f-location" name="location" type="text" value="{{ old('location') }}" maxlength="300">
                @error('location')<div class="error">{{ $message }}</div>@enderror
            </div>

            <div class="field @error('notes') has-error @enderror">
                <label for="f-notes">Catatan</label>
                <input id="f-notes" name="notes" type="text" value="{{ old('notes') }}" maxlength="500" placeholder="mis. bisa dihubungi sore hari">
                @error('notes')<div class="error">{{ $message }}</div>@enderror
            </div>

            <div class="hp-field" aria-hidden="true">
                <label for="f-website">Website</label>
                <input id="f-website" name="website" type="text" tabindex="-1" autocomplete="off">
            </div>

            <div class="full">
                <button type="submit" class="btn btn-primary btn-lg btn-block">Kirim Pendaftaran</button>
                <p class="form-note">Data Anda hanya dipakai untuk menghubungi Anda terkait pemasangan. Setelah dikirim, Anda akan terhubung dengan Admin melalui WhatsApp.</p>
            </div>
        </div>
    @endif
</form>
