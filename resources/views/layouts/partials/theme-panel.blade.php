{{-- Panel "Atur tampilan": dibuka dari tombol mengambang di sisi kanan layar. Perubahan langsung terlihat dan tersimpan
     per akun; lebar menu samping per perangkat (localStorage). JS: public/assets/js/theme.js --}}
@inject('themes', 'App\Services\Appearance\ThemeService')
@php
  $settings = $themes->for(auth()->user());
  $customAccent = ! isset($themes::ACCENTS[$settings['accent']]);

  // gambar kecil tata letak: lebar menu, posisi bar atas (null = tidak ada), kiri & kanan isi, bergaris
  $sketch = function (int $menu, ?int $bar, int $left, int $right, bool $outlined = false) {
      $block = $outlined ? 'c' : 'a';
      $rect = fn ($x, $y, $w, $h, $class) => "<rect x=\"$x\" y=\"$y\" width=\"$w\" height=\"$h\" rx=\"2\" class=\"$class\"/>";
      $svg = '';
      if ($menu) {
          $svg .= $outlined ? '' : $rect(0, 0, $menu, 66, 'a');
          $line = $menu > 20 ? 16 : 7;
          foreach ([9, 24, 34, 44, 54] as $y) {
              $svg .= $rect(($menu - $line) / 2, $y, $line, 2.5, 'b');
          }
      }
      $width = $right - $left;
      if ($bar !== null) {
          $svg .= $rect($left, $bar, $width, 9, $block).$rect($left + 3, $bar + 2.5, 4, 4, 'b').$rect($right - 7, $bar + 2.5, 4, 4, 'b');
      }
      $y = $bar === null ? 6 : $bar + 14;
      $third = round($width * .3);
      $svg .= $rect($left, $y, $third, 16, $block).$rect($left + $third + 5, $y, $width - $third - 5, 16, $block)
          .$rect($left, $y + 21, $width, max(8, 61 - $y - 21), $block);

      return '<svg viewBox="0 0 104 66" aria-hidden="true">'.$svg.'</svg>';
  };
  $icon = fn (string $name) => '<i class="bx '.$name.'" aria-hidden="true"></i>';

  $groups = [
      'mode' => ['Mode', ['light' => $icon('bx-sun'), 'dark' => $icon('bx-moon'), 'system' => $icon('bx-desktop')]],
      'card' => ['Gaya kartu', ['shadow' => $sketch(28, 5, 34, 99), 'border' => $sketch(28, 5, 34, 99, true)]],
      'menu' => ['Lebar menu samping', ['wide' => $sketch(28, 5, 34, 99), 'collapsed' => $sketch(14, 5, 20, 99)]],
      'navbar' => ['Bar atas', ['sticky' => $sketch(28, 5, 34, 99), 'static' => $sketch(28, -4, 34, 99), 'hidden' => $sketch(28, null, 34, 99)]],
      'width' => ['Lebar isi halaman', ['compact' => $sketch(0, 5, 20, 84), 'wide' => $sketch(0, 5, 5, 99)]],
  ];
  $labels = $themes::OPTIONS + ['menu' => ['wide' => 'Lebar', 'collapsed' => 'Ciut']];
@endphp
<button type="button" class="theme-fab d-print-none" data-theme-open aria-haspopup="dialog" aria-controls="theme-panel" aria-label="Atur tampilan" title="Atur tampilan"><i class="bx bx-cog" aria-hidden="true"></i></button>
<dialog class="theme-panel" id="theme-panel" aria-labelledby="theme-title" data-url="{{ route('theme.update') }}"
        data-current="{{ json_encode(['settings' => $settings, 'attributes' => $themes->attributes($settings)]) }}"
        data-css="{{ asset('assets/css/theme.css') }}?v={{ @filemtime(public_path('assets/css/theme.css')) }}">
  <div class="theme-panel-head">
    <div>
      <h2 id="theme-title" tabindex="-1" autofocus>Atur tampilan</h2>
      <span id="theme-status" role="status">Pilihan langsung tersimpan di akun Anda</span>
    </div>
    <button type="button" id="theme-reset" title="Kembali ke bawaan" aria-label="Kembali ke bawaan"><i class="bx bx-reset" aria-hidden="true"></i></button>
    <button type="button" id="theme-close" title="Tutup" aria-label="Tutup"><i class="bx bx-x" aria-hidden="true"></i></button>
  </div>
  <div class="theme-panel-body">
    <fieldset>
      <legend>Warna utama</legend>
      <div class="theme-accents">
        @foreach($themes::ACCENTS as $hex => $name)
          <label title="{{ $name }}"><input type="radio" name="accent" value="{{ $hex }}" @checked($settings['accent'] === $hex)><span><b style="background: {{ $hex }}"></b></span><span class="visually-hidden">{{ $name }}</span></label>
        @endforeach
        <label title="Pilih warna sendiri" @class(['is-custom' => $customAccent])><input type="color" id="theme-accent" value="{{ $settings['accent'] }}" aria-label="Pilih warna sendiri"><span><i class="bx bx-palette" aria-hidden="true"></i></span></label>
      </div>
    </fieldset>
    @foreach($groups as $key => [$legend, $choices])
      <fieldset @class(['theme-wide-only' => in_array($key, ['menu', 'width'], true)])>
        <legend>{{ $legend }}</legend>
        <div class="theme-choices">
          @foreach($choices as $value => $picture)
            <label><input type="radio" name="{{ $key }}" value="{{ $value }}" @checked(($settings[$key] ?? 'wide') === $value)><span>{!! $picture !!}</span>{{ $labels[$key][$value] }}</label>
          @endforeach
        </div>
      </fieldset>
    @endforeach
    <label class="theme-switch form-check form-switch"><span>Menu samping gelap</span><input class="form-check-input" type="checkbox" role="switch" name="sidebar" @checked($settings['sidebar'] === 'dark')></label>
  </div>
</dialog>
