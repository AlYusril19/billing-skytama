<ul class="contact-list">
    @if($company['address'])
        <li><span class="quick-icon">@include('landing::site.partials.icon', ['name' => 'pin'])</span><div><strong>Alamat kantor</strong><span>{{ $company['address'] }}</span></div></li>
    @endif
    @if($adminWhatsApp)
        <li><span class="quick-icon">@include('landing::site.partials.icon', ['name' => 'chat'])</span><div><strong>WhatsApp Admin</strong><a href="{{ $adminWhatsApp }}" target="_blank" rel="noopener">{{ $settings->get('whatsapp_admin') ?: $company['phone'] }}</a></div></li>
    @endif
    @if($company['email'])
        <li><span class="quick-icon">@include('landing::site.partials.icon', ['name' => 'mail'])</span><div><strong>Email</strong><a href="mailto:{{ $company['email'] }}">{{ $company['email'] }}</a></div></li>
    @endif
    <li><span class="quick-icon">@include('landing::site.partials.icon', ['name' => 'clock'])</span><div><strong>Jam layanan</strong><span>Kantor {{ $settings->get('office_hours') }} · Gangguan {{ $settings->get('support_hours') }}</span></div></li>
</ul>
