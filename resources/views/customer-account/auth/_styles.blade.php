@once
<style>
/* Sigma customer sign-in and sign-up: one card, one switch, one set of fields. */
.sa-page{min-height:calc(100vh - 220px);display:grid;place-items:start center;padding:32px 14px 56px;background:#f4f7fb}
.sa{--sa-ink:#172942;--sa-blue:#1a428a;--sa-blue-dark:#14356f;--sa-tint:#edf2fb;--sa-line:#c5d3e6;--sa-muted:#52627a;--sa-ok:#0e8f7e;--sa-bad:#c0392b;
  position:relative;overflow:hidden;width:100%;max-width:440px;margin-inline:auto;padding:26px 24px 22px;background:#fff;border:1px solid #dce4f0;border-radius:22px;
  box-shadow:0 26px 60px -36px rgba(23,41,66,.5);color:var(--sa-ink);font-family:Care,sans-serif;text-align:right}
.sa::before{content:"";position:absolute;top:-34px;left:-34px;width:120px;height:120px;pointer-events:none;opacity:.06;
  background:url("data:image/svg+xml;utf8,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'><path d='M50 4 90 27v46L50 96 10 73V27z' fill='none' stroke='%231a428a' stroke-width='8' stroke-linejoin='round'/><path d='M50 26 71 38v24L50 74 29 62V38z' fill='%231a428a'/></svg>") center/contain no-repeat}
.sa *{box-sizing:border-box}
.sa-brand{display:flex;justify-content:center;margin-bottom:18px}
.sa-brand img{height:38px;width:auto;max-width:180px;object-fit:contain}
.sa-switch{display:grid;grid-template-columns:1fr 1fr;gap:4px;padding:4px;margin-bottom:22px;background:var(--sa-tint);border-radius:14px}
.sa-tab{display:block;min-height:42px;padding:9px 8px;border:0;border-radius:11px;background:transparent;color:var(--sa-muted);font:inherit;font-size:14.5px;font-weight:700;text-align:center;text-decoration:none;cursor:pointer;transition:background .18s,color .18s,box-shadow .18s}
.sa-tab:hover{color:var(--sa-blue)}
.sa-tab.is-active{background:#fff;color:var(--sa-blue);box-shadow:0 2px 8px -2px rgba(23,41,66,.22);cursor:default}
.sa-tab:focus-visible,.sa-submit:focus-visible,.sa-link:focus-visible{outline:3px solid rgba(26,66,138,.35);outline-offset:2px}
.sa-title{margin:0 0 4px;font-size:24px;font-weight:800;line-height:1.4;color:var(--sa-ink)}
.sa-sub{margin:0 0 20px;color:var(--sa-muted);font-size:14px}
.sa-note{display:flex;align-items:center;gap:8px;margin:0 0 16px;padding:9px 12px;border-radius:12px;background:var(--sa-tint);color:var(--sa-blue);font-size:13.5px;font-weight:700}
.sa-form{display:grid;grid-template-columns:minmax(0,1fr);gap:15px}
.sa-field label{display:block;margin-bottom:6px;font-size:13.5px;font-weight:700;color:var(--sa-ink)}
.sa-control{display:flex;align-items:center;gap:0;min-height:52px;padding-inline:14px 8px;background:#fff;border:1.5px solid var(--sa-line);border-radius:14px;transition:border-color .15s,box-shadow .15s}
.sa-control:focus-within{border-color:var(--sa-blue);box-shadow:0 0 0 4px rgba(26,66,138,.13)}
.sa-control.is-ok{border-color:var(--sa-ok)}
.sa-control.is-bad{border-color:var(--sa-bad)}
.sa-control>i{flex:0 0 auto;margin-inline-end:10px;color:var(--sa-blue);font-size:18px;line-height:1}
.sa-control input{flex:1 1 0;width:0;min-width:0;height:48px;padding:0;border:0;outline:0;background:transparent;color:var(--sa-ink);font:inherit;font-size:15px;box-shadow:none}
.sa-control input::placeholder{color:#8a97aa}
.sa-cc{flex:0 0 auto;margin-inline-end:10px;padding:5px 9px;border-radius:8px;background:var(--sa-tint);color:var(--sa-blue);font-size:13px;font-weight:800;direction:ltr}
.sa-eye,.sa-tick{flex:0 0 auto;display:grid;place-items:center;width:38px;height:38px;border:0;border-radius:10px;background:transparent;color:var(--sa-muted);font-size:18px}
.sa-eye{cursor:pointer}.sa-eye:hover{background:var(--sa-tint);color:var(--sa-blue)}
.sa-tick{color:var(--sa-ok);visibility:hidden}.sa-control.is-ok .sa-tick{visibility:visible}
.sa-hint{display:block;margin-top:6px;min-height:18px;color:var(--sa-muted);font-size:12.5px}
.sa-hint.is-bad{color:var(--sa-bad)}
.sa-meter{display:grid;grid-template-columns:repeat(4,1fr);gap:5px;margin-top:8px}
.sa-meter span{height:4px;border-radius:4px;background:#e3eaf4;transition:background .2s}
.sa-meter[data-level="1"] span:nth-child(-n+1){background:var(--sa-bad)}
.sa-meter[data-level="2"] span:nth-child(-n+2){background:#d98b1f}
.sa-meter[data-level="3"] span:nth-child(-n+3){background:#5aa05a}
.sa-meter[data-level="4"] span{background:var(--sa-ok)}
.sa-row{display:flex;align-items:center;justify-content:space-between;gap:12px;font-size:13.5px}
.sa-check{display:flex;align-items:center;gap:8px;margin:0;color:var(--sa-ink);cursor:pointer}
.sa-check input{width:18px;height:18px;margin:0;accent-color:var(--sa-blue)}
.sa-terms{align-items:flex-start;padding:11px 12px;border:1px solid #dce6f4;border-radius:12px;background:#f8fbff;line-height:1.7;font-size:13.5px}
.sa-terms input{margin-top:3px;flex:0 0 18px}
.sa a.sa-link,.sa .sa-link{color:var(--sa-blue)!important;font-weight:700;text-decoration:underline;text-underline-offset:3px}
.sa-link:hover{color:var(--sa-blue-dark)}
.sa-submit{width:100%;min-height:54px;margin-top:2px;border:0;border-radius:14px;background:var(--sa-blue);color:#fff;font:inherit;font-size:16px;font-weight:800;cursor:pointer;box-shadow:0 14px 26px -16px rgba(26,66,138,.9);transition:background .15s,transform .1s}
.sa-submit:hover{background:var(--sa-blue-dark)}.sa-submit:active{transform:translateY(1px)}
.sa-submit:disabled{opacity:.65;cursor:progress}
.sa-alert{margin:0;padding:10px 12px;border-radius:12px;background:#fdecea;color:#8a2218;font-size:13.5px}
.sa-alert.d-none{display:none}
.sa-status{margin:0;min-height:0;color:var(--sa-muted);font-size:13px}
.sa-social{display:grid;gap:10px;margin-top:6px}
.sa-social a{display:flex;align-items:center;justify-content:center;gap:10px;min-height:48px;border:1.5px solid var(--sa-line);border-radius:14px;color:var(--sa-ink);font-weight:700;text-decoration:none}
.sa-social a:hover{border-color:var(--sa-blue);background:var(--sa-tint)}
.sa-social img{width:20px;height:20px}
.sa-or{display:flex;align-items:center;gap:10px;margin:4px 0 0;color:var(--sa-muted);font-size:13px}
.sa-or::before,.sa-or::after{content:"";flex:1;height:1px;background:#e3eaf4}
.sa-modal .modal-content{border:0;border-radius:22px;background:transparent;box-shadow:none}
.sa-modal .modal-dialog{max-width:460px}
.sa-modal .sa{margin:0}
.sa-close{position:absolute;top:10px;inset-inline-start:10px;z-index:2;width:36px;height:36px;border:0;border-radius:10px;background:transparent;color:var(--sa-muted);font-size:22px;line-height:1;cursor:pointer}
.sa-close:hover{background:var(--sa-tint);color:var(--sa-ink)}
@media(max-width:991px){.sa-page{padding-bottom:104px}}
@media(max-width:420px){.sa{padding:22px 16px 18px;border-radius:18px}.sa-title{font-size:22px}}
@media(prefers-reduced-motion:reduce){.sa *{transition:none!important}}
</style>
@endonce
