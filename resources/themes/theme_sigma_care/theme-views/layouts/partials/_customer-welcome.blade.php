@if(session()->pull('customer_welcome') && auth('customer')->check())
    @php($welcomeName = trim((string) (auth('customer')->user()->f_name ?? '')))
    <div id="customer-welcome" role="dialog" aria-modal="true" aria-labelledby="customer-welcome-title" dir="rtl"
         style="position:fixed;inset:0;z-index:10050;display:flex;align-items:center;justify-content:center;padding:16px;background:rgba(15,23,42,.55);backdrop-filter:blur(3px);">
        <div style="width:100%;max-width:440px;background:#fff;color:#0f172a;border-radius:20px;overflow:hidden;box-shadow:0 24px 60px rgba(15,23,42,.35);text-align:center;font-family:inherit;">
            <div style="padding:28px 24px 20px;background:linear-gradient(135deg,#1a428a 0%,#2563b8 100%);color:#fff;">
                <div style="width:64px;height:64px;margin:0 auto 14px;border-radius:50%;background:rgba(255,255,255,.18);display:flex;align-items:center;justify-content:center;">
                    <svg width="34" height="34" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5"/></svg>
                </div>
                <h2 id="customer-welcome-title" style="margin:0;font-size:22px;font-weight:700;">أهلاً بك{{ $welcomeName !== '' ? ' يا ' . $welcomeName : '' }} في سيجما كير</h2>
                <p style="margin:8px 0 0;font-size:14px;opacity:.92;">تم إنشاء حسابك بنجاح</p>
            </div>
            <div style="padding:22px 24px 8px;font-size:15px;line-height:1.9;color:#334155;">
                سعداء بانضمامك إلينا. تصفّح المستلزمات والأجهزة الطبية من تجار موثوقين، وتابع طلباتك ومحفظتك من حسابك في أي وقت.
            </div>
            <div style="padding:16px 24px 24px;display:flex;gap:10px;justify-content:center;flex-wrap:wrap;">
                <button type="button" id="customer-welcome-start" style="flex:1 1 140px;border:0;border-radius:12px;padding:12px 18px;background:#1a428a;color:#fff;font-weight:700;font-size:15px;cursor:pointer;">ابدأ التسوق</button>
            </div>
        </div>
    </div>
    <script>
        (function () {
            var box = document.getElementById('customer-welcome');
            if (!box) return;
            function close() { box.remove(); document.removeEventListener('keydown', onKey); }
            function onKey(e) { if (e.key === 'Escape') close(); }
            document.getElementById('customer-welcome-start').addEventListener('click', close);
            box.addEventListener('click', function (e) { if (e.target === box) close(); });
            document.addEventListener('keydown', onKey);
        })();
    </script>
@endif
