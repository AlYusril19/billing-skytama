{{-- Saklar boolean. Param: $name, $label, $checked, $help --}}
<div class="mb-3">
    <div class="form-check form-switch">
        <input type="hidden" name="{{ $name }}" value="0">
        <input class="form-check-input" type="checkbox" role="switch" id="{{ $name }}" name="{{ $name }}" value="1"
               @checked(old($name, $checked ?? false))>
        <label class="form-check-label" for="{{ $name }}">{{ $label }}</label>
    </div>
    @if(! empty($help))<div class="form-text">{{ $help }}</div>@endif
</div>
