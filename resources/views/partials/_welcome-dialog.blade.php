{{-- Welcome dialog after registration. Colours are forced so theme / dark-mode text rules cannot repaint it. --}}
<div id="sigma-welcome" class="sw-overlay" role="dialog" aria-modal="true" aria-labelledby="sigma-welcome-title" dir="rtl">
    <div class="sw-box">
        <div class="sw-head">
            <div class="sw-icon"><svg width="34" height="34" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5"/></svg></div>
            <h2 id="sigma-welcome-title">{{ $welcomeTitle }}</h2>
            <p>{{ $welcomeSubtitle }}</p>
        </div>
        <p class="sw-body">{{ $welcomeBody }}</p>
        @if(!empty($welcomeSteps))
            <ul class="sw-steps">
                @foreach($welcomeSteps as $step)<li><span aria-hidden="true">✓</span>{{ $step }}</li>@endforeach
            </ul>
        @endif
        <div class="sw-actions">@if(!empty($welcomeButtonUrl))<a href="{{ $welcomeButtonUrl }}" class="sw-primary">{{ $welcomeButton }}</a>@if(!empty($welcomeLater))<button type="button" id="sigma-welcome-start" class="sw-later">{{ $welcomeLater }}</button>@endif @else<button type="button" id="sigma-welcome-start" class="sw-primary">{{ $welcomeButton }}</button>@endif</div>
    </div>
</div>
<style>
#sigma-welcome.sw-overlay{position:fixed;inset:0;z-index:10050;display:flex;align-items:center;justify-content:center;padding:16px;background:rgba(15,23,42,.55);backdrop-filter:blur(3px)}
#sigma-welcome .sw-box{width:100%;max-width:460px;background:#fff!important;color:#0f172a!important;border-radius:22px;overflow:hidden;box-shadow:0 24px 60px rgba(15,23,42,.35);text-align:center;font-family:inherit;animation:sw-in .25s ease-out}
#sigma-welcome .sw-head{padding:28px 24px 22px;background:linear-gradient(135deg,#173556 0%,#1a428a 55%,#2563b8 100%)!important;color:#fff!important}
#sigma-welcome .sw-icon{width:64px;height:64px;margin:0 auto 14px;border-radius:50%;background:rgba(255,255,255,.18);display:flex;align-items:center;justify-content:center}
#sigma-welcome .sw-head h2{margin:0!important;font-size:22px!important;font-weight:800!important;line-height:1.5;color:#fff!important}
#sigma-welcome .sw-head p{margin:8px 0 0!important;font-size:14px;color:#dbe7fb!important}
#sigma-welcome .sw-body{margin:0!important;padding:22px 24px 6px;font-size:15px;line-height:1.9;color:#334155!important;background:#fff!important}
#sigma-welcome .sw-steps{list-style:none;margin:10px 24px 0;padding:0;display:grid;gap:8px;text-align:start}
#sigma-welcome .sw-steps li{display:flex;gap:10px;align-items:flex-start;padding:10px 12px;border-radius:12px;background:#f1f6fd!important;color:#172942!important;font-size:14px;line-height:1.7}
#sigma-welcome .sw-steps li span{color:#16a34a!important;font-weight:800}
#sigma-welcome .sw-actions{padding:18px 24px 24px;display:flex;flex-wrap:wrap;gap:10px;justify-content:center;background:#fff!important}
#sigma-welcome .sw-primary{flex:1 1 160px;max-width:300px;border:0;border-radius:12px;padding:13px 18px;background:#1a428a!important;color:#fff!important;font-weight:800;font-size:15px;cursor:pointer;text-decoration:none!important;box-shadow:0 12px 24px -14px rgba(26,66,138,.9)}
#sigma-welcome .sw-later{flex:0 1 110px;border:1px solid #d5deeb;border-radius:12px;padding:12px 16px;background:#fff!important;color:#475569!important;font-weight:700;font-size:14px;cursor:pointer}
#sigma-welcome .sw-primary:focus-visible,#sigma-welcome .sw-later:focus-visible{outline:3px solid #8db2e8;outline-offset:2px}
@keyframes sw-in{from{opacity:0;transform:translateY(10px) scale(.98)}to{opacity:1;transform:none}}
@media(prefers-reduced-motion:reduce){#sigma-welcome .sw-box{animation:none}}
</style>
<script>
    (function () {
        var box = document.getElementById('sigma-welcome');
        if (!box) return;
        function close() { box.remove(); document.removeEventListener('keydown', onKey); }
        function onKey(e) { if (e.key === 'Escape') close(); }
        var start = document.getElementById('sigma-welcome-start');
        if (start) start.addEventListener('click', close);
        box.addEventListener('click', function (e) { if (e.target === box) close(); });
        document.addEventListener('keydown', onKey);
        var first = box.querySelector('.sw-primary');
        if (first) first.focus();
    })();
</script>
