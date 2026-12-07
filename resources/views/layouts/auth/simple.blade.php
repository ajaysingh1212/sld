<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>@include('partials.head')</head>
<body class="sld-app">
    <div class="sld-auth">
        <section class="auth-story"><a class="sld-brand" href="{{ route('home') }}"><span class="brand-symbol">s<span>l</span>d<span class="brand-dot">.</span></span><span class="brand-copy">DEVICE MANAGEMENT<span>CONNECTED. IN CONTROL.</span></span></a><div class="auth-story-content"><span class="auth-kicker">THE CONNECTED BUSINESS WORKSPACE</span><h1>Every device.<br>Every transaction.<br><span>One clear picture.</span></h1><p>Bring your sales, purchases, stock and people together in a workspace that puts you in control.</p><div class="auth-feature"><x-sld-icon name="shield" /><div><strong>The right access for every role</strong><small>A secure workspace for your entire distribution network.</small></div></div><div class="auth-feature"><x-sld-icon name="box" /><div><strong>Keep your stock in sight</strong><small>Track posted purchases, sales and device movements.</small></div></div></div><div class="auth-story-footer">BUILT FOR COMPANY · CNF · DISTRIBUTOR · DEALER</div><div class="auth-orbit orbit-one"></div><div class="auth-orbit orbit-two"></div></section>
        <section class="auth-form-side"><div class="auth-mobile-brand"><x-app-logo-icon style="width:42px;height:42px" /></div><div class="auth-form-card"><span class="eyebrow">WELCOME TO SLD</span>{{ $slot }}<div class="auth-secure"><x-sld-icon name="shield" /> Secure access. Complete accountability.</div></div><footer>© {{ now()->year }} SLD Device Management</footer></section>
    </div>
    @fluxScripts
</body>
</html>
