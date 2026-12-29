{{-- Shared look of the Communication pages (Mail, SMS, Schedule). --}}
@once
<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<style>
.cm-page, .cm-page .card, .cm-page .btn, .cm-page .form-control, .cm-page .form-select, .cm-page table { font-family: 'DM Sans', -apple-system, sans-serif; }
.cm-head { border-radius: 14px; padding: 20px 24px; margin-bottom: 18px; color: #fff; display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap;
    box-shadow: 0 8px 22px rgba(15,23,42,.12); }
.cm-head.mail { background: linear-gradient(135deg, #3b4fd8 0%, #556ee6 55%, #7c8cf0 100%); }
.cm-head.sms  { background: linear-gradient(135deg, #0f9d6b 0%, #34c38f 60%, #5fd6a8 100%); }
.cm-head h4 { color: #fff; margin: 0 0 4px; font-weight: 800; display: flex; align-items: center; gap: 10px; }
.cm-head h4 .ic { width: 38px; height: 38px; border-radius: 10px; background: rgba(255,255,255,.18); display: grid; place-items: center; font-size: 20px; }
.cm-head p { margin: 0; opacity: .9; font-size: 13.5px; }
.cm-state { display: inline-flex; align-items: center; gap: 8px; background: #fff; border-radius: 50px; padding: 7px 16px; font-weight: 700; font-size: 13px; box-shadow: 0 4px 12px rgba(0,0,0,.12); }
.cm-state .dot { width: 9px; height: 9px; border-radius: 50%; }
.cm-state.on { color: #1f9d63; } .cm-state.on .dot { background: #1f9d63; box-shadow: 0 0 0 4px rgba(31,157,99,.15); }
.cm-state.off { color: #d63939; } .cm-state.off .dot { background: #d63939; box-shadow: 0 0 0 4px rgba(214,57,57,.15); }
.cm-kpis { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 12px; margin-bottom: 18px; }
.cm-kpi { background: #fff; border: 1px solid #e8edf3; border-radius: 14px; padding: 14px 16px; display: flex; align-items: center; gap: 12px; height: 100%; }
.cm-kpi .ic { width: 44px; height: 44px; border-radius: 12px; display: grid; place-items: center; font-size: 21px; flex-shrink: 0; }
.cm-kpi .n { font-size: 22px; font-weight: 800; line-height: 1.1; color: #0f172a; }
.cm-kpi .l { font-size: 12px; color: #74788d; font-weight: 600; margin-top: 3px; }
.cm-pills { display: flex; flex-wrap: wrap; gap: 6px; background: #fff; border: 1px solid #e8edf3; border-radius: 14px; padding: 6px; margin-bottom: 16px; }
.cm-pills .nav-link { border: 0 !important; border-radius: 10px !important; color: #475569; font-weight: 700; font-size: 13.5px; padding: 9px 16px; display: inline-flex; align-items: center; gap: 7px; }
.cm-pills .nav-link:hover { background: #f4f6fb; color: #0f172a; }
.cm-pills .nav-link.active { background: var(--cm-accent, #556ee6) !important; color: #fff !important; box-shadow: 0 4px 10px rgba(15,23,42,.12); }
.cm-page .am-side .nav-link { border-radius: 10px; font-weight: 700; padding: 10px 12px; }
.cm-page .am-side .nav-link.active { background: #556ee6 !important; color: #fff !important; box-shadow: 0 4px 10px rgba(85,110,230,.25); }
.cm-page .am-side .nav-link.active .badge { background: rgba(255,255,255,.25) !important; color: #fff !important; }
.cm-page .card { border: 1px solid #e8edf3; border-radius: 14px; box-shadow: none; }
.cm-page .am-block, .cm-page .sms-box { border: 1px solid #e8edf3; border-radius: 12px; background: #fff; }
</style>
<style>
.cm-layout { display: grid; grid-template-columns: 210px minmax(0, 1fr); gap: 16px; align-items: start; }
@media (max-width: 991.98px) { .cm-layout { grid-template-columns: 1fr; } }
.cm-page .am-side { position: sticky; top: 80px; }
.cm-page .am-side .nav-link { display: flex; align-items: center; gap: 10px; color: #495057; margin-bottom: 2px; }
.cm-page .am-side .nav-link i { font-size: 18px; }
.cm-page .am-side .nav-link:hover:not(.active) { background: #f4f6fb; }
.cm-form-head { display: flex; align-items: center; gap: 12px; margin-bottom: 18px; padding-bottom: 14px; border-bottom: 1px solid #eef1f5; }
.cm-form-head .ic { width: 40px; height: 40px; border-radius: 11px; display: grid; place-items: center; font-size: 20px; background: rgba(85,110,230,.12); color: #556ee6; }
.sms .cm-form-head .ic, .cm-page[style*="1f9d63"] .cm-form-head .ic { background: rgba(31,157,99,.12); color: #1f9d63; }
.cm-form .form-label { color: #334155; margin-bottom: 6px; }
.cm-form .form-control, .cm-form .form-select { border-radius: 10px; border-color: #dfe5ee; padding: 9px 12px; }
.cm-form .form-control:focus, .cm-form .form-select:focus { border-color: #556ee6; box-shadow: 0 0 0 3px rgba(85,110,230,.12); }
.cm-form select[multiple] { padding: 6px; }
.cm-form .form-text { font-size: 12px; }
.cm-form .btn-primary { border-radius: 10px; font-weight: 700; padding: 9px 28px; }
</style>
@endonce
