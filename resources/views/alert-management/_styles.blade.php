<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=IBM+Plex+Mono:wght@500&display=swap" rel="stylesheet">

<style>
:root {
    --am-text: #0f172a; --am-muted: #64748b; --am-border: #e2e8f0; --am-card: #ffffff;
    --am-accent: {{ $config['color'] }}; --am-radius: 12px;
    --am-shadow: 0 1px 3px rgba(0,0,0,.05), 0 1px 2px rgba(0,0,0,.06);
    --am-shadow-lg: 0 4px 6px rgba(0,0,0,.05), 0 10px 15px rgba(0,0,0,.08);
}
.am-wrap * { font-family: 'DM Sans', -apple-system, sans-serif; }
.am-header { display: flex; align-items: center; justify-content: space-between; margin-bottom: 24px; flex-wrap: wrap; gap: 16px; }
.am-title { display: flex; align-items: center; gap: 12px; }
.am-icon { width: 44px; height: 44px; background: var(--am-accent); border-radius: 12px; display: flex; align-items: center; justify-content: center; font-size: 20px; color: #fff; }
.am-title h4 { font-size: 24px; font-weight: 800; color: var(--am-text); margin: 0; letter-spacing: -0.5px; }
.am-title .subtitle { font-size: 13px; color: var(--am-muted); font-weight: 500; margin-top: 2px; }
.am-stats { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 16px; margin-bottom: 20px; }
.am-stat { background: var(--am-card); border: 1px solid var(--am-border); border-radius: var(--am-radius); padding: 18px 20px; box-shadow: var(--am-shadow); }
/* summary cards that filter the list on click (all alert pages) */
.am-stat-link { display: block; text-decoration: none; color: inherit; cursor: pointer; transition: box-shadow .15s, border-color .15s; }
.am-stat-link:hover { box-shadow: 0 4px 12px rgba(0,0,0,.08); color: inherit; }
.am-stat-link.is-active { outline: 2px solid #3b82f6; }
.am-stat .label { font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: .5px; color: var(--am-muted); }
.am-stat .value { font-size: 26px; font-weight: 800; color: var(--am-text); margin-top: 4px; }
.am-table-card { background: var(--am-card); border: 1px solid var(--am-border); border-radius: var(--am-radius); overflow: hidden; box-shadow: var(--am-shadow-lg); }
.am-table-card-header { padding: 18px 24px; border-bottom: 1px solid var(--am-border); background: #f9fafb; display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap; }
.am-table-card-header h5 { font-size: 16px; font-weight: 700; color: var(--am-text); margin: 0; display: flex; align-items: center; gap: 8px; }
.am-table-card-header h5 i { color: var(--am-accent); }
.am-search { height: 38px; border: 1.5px solid var(--am-border); border-radius: 8px; padding: 0 12px; font-size: 13px; min-width: 220px; }
.am-search:focus { outline: none; border-color: var(--am-accent); }
.am-filter { height: 38px; border: 1.5px solid var(--am-border); border-radius: 8px; padding: 0 10px; font-size: 13px; background: #fff; }
.am-filter:focus { outline: none; border-color: var(--am-accent); }
.am-filter-bar { display: flex; flex-wrap: wrap; align-items: center; gap: 10px; padding: 12px 24px; border-bottom: 1px solid var(--am-border); }
.am-filter-label { display: inline-flex; align-items: center; gap: 6px; font-size: 13px; color: var(--am-muted); margin: 0;text-transform: capitalize; }
.am-table { width: 100%; margin: 0; border-collapse: collapse; }
.am-table thead th { background: #f9fafb; color: var(--am-muted); font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: .5px; padding: 14px 16px; border-bottom: 1px solid var(--am-border); white-space: nowrap; }
.am-table tbody td { padding: 14px 16px; color: var(--am-text); font-size: 14px; font-weight: 500; border-bottom: 1px solid #f3f4f6; vertical-align: middle; }
.am-table tbody tr:hover { background: #f9fafb; }
/* Wide table with horizontal scroll instead of squeezed, wrapping cells */
.am-table-card .table-responsive { overflow-x: auto; -webkit-overflow-scrolling: touch; }
.am-table-card .table-responsive::-webkit-scrollbar { height: 10px; }
.am-table-card .table-responsive::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 6px; }
.am-table { min-width: 1500px; }
.am-table tbody td { white-space: nowrap; }
.am-table tbody td .am-ro-remark { white-space: normal; min-width: 220px; }
.am-table tbody td.am-wrap-cell { white-space: normal; min-width: 200px; max-width: 260px; word-break: break-word; }
.am-table tbody td.am-by-cell { white-space: normal; min-width: 150px; max-width: 200px; }
.am-by-cell > div { display: flex; align-items: flex-start; gap: 6px; line-height: 1.3; }
.am-by-cell > div + div { margin-top: 8px; padding-top: 8px; border-top: 1px dashed #e5e7eb; }
.am-by-cell .am-by-tag { flex-shrink: 0; margin-top: 1px; }
.am-actions { flex-wrap: nowrap; }
.am-mono { font-family: 'IBM Plex Mono', monospace !important; font-size: 12px; color: var(--am-muted); }
.am-sub { font-size: 12px; color: var(--am-muted); }
.am-badge { display: inline-flex; align-items: center; padding: 4px 10px; border-radius: 6px; font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: .4px; }
.am-sev-Critical { background: #fee2e2; color: #b91c1c; }
.am-sev-High     { background: #ffedd5; color: #c2410c; }
.am-sev-Medium   { background: #fef9c3; color: #a16207; }
.am-sev-Low      { background: #e0f2fe; color: #0369a1; }
.am-table tbody td.am-empty { padding: 40px 16px; text-align: center; color: var(--am-muted); }
.am-pagination { padding: 14px 24px 0; }
.am-st-Pending      { background: #fef2f2; color: #dc2626; border: 1px solid #fecaca; }
.am-st-Acknowledged { background: #ecfdf5; color: #059669; border: 1px solid #a7f3d0; }
.am-st-Closed       { background: #f1f5f9; color: #475569; border: 1px solid #cbd5e1; }
.am-btn-view { color: #2563eb; border-color: #bfdbfe; }
.am-btn-view:hover { background: #2563eb; color: #fff; border-color: #2563eb; }
.am-remark-item { border: 1px solid var(--am-border); border-left: 3px solid var(--am-accent); border-radius: 8px; padding: 12px 14px; margin-bottom: 10px; }
.am-remark-item:last-child { margin-bottom: 0; }
.am-remark-item p { margin: 0 0 6px; font-size: 14px; color: var(--am-text); white-space: pre-wrap; }
.am-actions { display: flex; gap: 6px; white-space: nowrap; }
.am-btn { border: 1.5px solid var(--am-border); background: #fff; border-radius: 8px; font-size: 12px; font-weight: 700; padding: 6px 10px; display: inline-flex; align-items: center; gap: 4px; cursor: pointer; transition: all .15s; }
.am-btn-ack { color: #059669; border-color: #a7f3d0; }
.am-btn-ack:hover:not(:disabled) { background: #059669; color: #fff; border-color: #059669; }
.am-btn-ack:disabled { opacity: .5; cursor: not-allowed; }
.am-btn-remark { color: var(--am-accent); }
.am-btn-remark:hover { background: var(--am-accent); color: #fff; border-color: var(--am-accent); }
.am-modal .modal-content { border-radius: var(--am-radius); border: none; box-shadow: 0 20px 60px rgba(0,0,0,.3); }
.am-modal textarea { border: 1.5px solid var(--am-border); border-radius: 10px; font-size: 14px; resize: vertical; }
.am-modal textarea:focus { border-color: var(--am-accent); box-shadow: none; }
.am-btn-save { background: var(--am-accent); color: #fff; border: none; border-radius: 8px; font-weight: 700; padding: 8px 18px; }
.am-btn-save:hover { filter: brightness(.92); color: #fff; }
</style>
<style>
.am-header-tools { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; }
.am-readonly { display: inline-flex; align-items: center; gap: 4px; padding: 6px 10px; border-radius: 8px; font-size: 12px; font-weight: 700; background: #f1f5f9; color: var(--am-muted); }
.am-btn-export { display: inline-flex; align-items: center; gap: 6px; height: 38px; padding: 0 14px; border-radius: 8px; border: 1.5px solid #a7f3d0; background: #fff; color: #059669; font-size: 13px; font-weight: 700; text-decoration: none; }
.am-btn-export:hover { background: #059669; border-color: #059669; color: #fff; }
</style>
