@extends('layout.master')

@section('title', 'SMS')

@section('content')
@php
    use App\Models\AlertMailRecipient as AMR;
    $tab = in_array(request('tab'), ['test', 'recipients', 'schedule', 'settings', 'log'], true) ? request('tab') : 'test';
    $canManage = auth()->user()->can('send_sms');
    $t12 = fn ($t) => \Carbon\Carbon::createFromFormat('H:i', $t)->format('h:i A');
    $types = \App\Models\SmsSetting::TYPES;
    $short = ['fire' => 'Fire', 'smoke' => 'Smoke', 'rodent' => 'Rodent', 'device_offline' => 'Device offline', 'unknown_face' => 'Unknown face', 'frs_report' => 'FRS summary'];
    $tpl = fn ($k) => $cfg['contentid'] ?: 'no id set';
@endphp
<style>
    .sms-cards { display: grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); gap: 12px; margin-bottom: 16px; }
    .sms-card { background: #fff; border: 1px solid #e5e7eb; border-radius: 12px; padding: 12px 14px; }
    .sms-card .v { font-size: 18px; font-weight: 700; } .sms-card .l { font-size: 12px; color: #64748b; }
    .sms-count { font-size: 12px; } .sms-count.over { color: #dc2626; font-weight: 700; }
    .sms-preview { background: #f1f5f9; border-radius: 12px 12px 12px 2px; padding: 10px 12px; font-size: 13px; max-width: 420px; white-space: pre-wrap; }
    .sms-kv { font-size: 12.5px; } .sms-kv td:first-child { color: #64748b; white-space: nowrap; padding-right: 12px; }
    pre.sms-raw { white-space: pre-wrap; word-break: break-all; background: #0f172a; color: #e2e8f0; border-radius: 8px; padding: 10px; font-size: 12px; max-height: 260px; overflow: auto; }
    .sms-tabs .nav-link { font-weight: 600; font-size: 13.5px; }
    .sms-pill { font-size: 11px; font-weight: 600; padding: 2px 8px; border-radius: 20px; }
    .sms-table { font-size: 12.5px; } .sms-table th { font-size: 11px; text-transform: uppercase; color: #64748b; white-space: nowrap; }
    .sms-scope-box { max-height: 180px; overflow: auto; border: 1px solid #e5e7eb; border-radius: 8px; padding: 6px 10px; }
.sms-box { border: 1px solid #e5e7eb; border-radius: 12px; padding: 14px 16px; background: #fff; }
.sms-box-head { font-weight: 700; font-size: 14px; margin-bottom: 10px; display: flex; align-items: center; gap: 6px; }
.sms-kv-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(200px, 1fr)); gap: 8px 16px; }
.sms-kv-grid > div { display: flex; flex-direction: column; font-size: 12.5px; padding: 6px 10px; background: #f8fafc; border-radius: 8px; }
.sms-kv-grid span { color: #64748b; font-size: 11px; }
.sms-kv-grid b { font-weight: 600; color: #0f172a; }
.sms-fmt-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 12px; }
.sms-fmt-grid .sms-preview { margin: 0; font-size: 12.5px; max-width: none; }
</style>

<div class="container-fluid py-3">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
            <h4 class="mb-1"><i class="ri-message-2-line"></i> SMS</h4>
            <div class="text-muted small">FRS and unknown face SMS to warehouse / regional managers · Leeway API · max 160 characters per SMS</div>
        </div>
    </div>

    @if(session('success'))<div class="alert alert-success py-2">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="alert alert-warning py-2">{{ session('error') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger py-2"><ul class="mb-0">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif

    <div class="sms-cards">
        <div class="sms-card"><div class="v {{ $configured ? 'text-success' : 'text-danger' }}">{{ $configured ? 'Configured' : 'Missing' }}</div><div class="l">API credentials (.env)</div></div>
        <div class="sms-card">
            <div class="d-flex align-items-center justify-content-between gap-2">
                <div class="v {{ $alertsOn ? 'text-success' : 'text-secondary' }}">{{ $alertsOn ? 'ON' : 'OFF' }}</div>
                @can('send_sms')
                <form method="POST" action="{{ route('sms.alerts.toggle') }}" class="m-0"
                      onsubmit="return confirm(@json($alertsOn ? 'Turn OFF automatic SMS? No alert SMS will be sent until it is turned on again.' : 'Turn ON automatic SMS? Alert SMS will start going to all active recipients.'))">
                    @csrf
                    <input type="hidden" name="enabled" value="{{ $alertsOn ? 0 : 1 }}">
                    <button class="btn btn-sm {{ $alertsOn ? 'btn-outline-danger' : 'btn-success' }}">{{ $alertsOn ? 'Turn OFF' : 'Turn ON' }}</button>
                </form>
                @endcan
            </div>
            <div class="l">Automatic SMS
                @if($alertsInfo?->alerts_changed_at)<br><span class="small">by {{ $alertsInfo->name ?? 'Unknown' }}, {{ \Carbon\Carbon::parse($alertsInfo->alerts_changed_at)->timezone('Asia/Kolkata')->format('d M h:i A') }}</span>@endif
            </div>
        </div>
        <div class="sms-card"><div class="v">{{ $recipients->where('active', true)->count() }}</div><div class="l">Active recipients</div></div>
        <div class="sms-card"><div class="v text-success">{{ (int) ($today->sent ?? 0) }}</div><div class="l">Sent today</div></div>
        <div class="sms-card"><div class="v {{ ($today->failed ?? 0) ? 'text-danger' : '' }}">{{ (int) ($today->failed ?? 0) }}</div><div class="l">Failed today</div></div>
    </div>

    <div class="card"><div class="card-body">
    <ul class="nav nav-tabs sms-tabs mb-3">
        @foreach (['test' => ['ri-flask-line', 'Test & Send'], 'recipients' => ['ri-contacts-line', 'Recipients'], 'schedule' => ['ri-calendar-schedule-line', 'Schedule'], 'settings' => ['ri-time-line', 'Timings'], 'log' => ['ri-file-list-3-line', 'SMS Log']] as $k => [$ic, $l])
            <li class="nav-item"><a class="nav-link {{ $tab === $k ? 'active' : '' }}" href="{{ route('sms.index', ['tab' => $k]) }}"><i class="{{ $ic }}"></i> {{ $l }}</a></li>
        @endforeach
    </ul>

    {{-- ── Test & Send ─────────────────────────────────────────── --}}
    @if ($tab === 'test')
    <div class="row g-3 align-items-start">
        {{-- Left: send forms --}}
        <div class="col-xl-5 col-lg-6">
            <div class="sms-box mb-3">
                <div class="sms-box-head"><i class="ri-flask-line"></i> API test <span class="text-muted small fw-normal ms-1">· one real SMS, shows the API answer</span></div>
                <form method="POST" action="{{ route('sms.test') }}">
                    @csrf
                    <div class="row g-2 mb-2">
                        <div class="col-sm-5"><label class="form-label small fw-semibold mb-1">Mobile number</label>
                            <input type="text" name="phone" class="form-control" maxlength="10" placeholder="10-digit mobile" value="{{ old('phone', $testResult['phone'] ?? '') }}" required></div>
                        <div class="col-sm-7"><label class="form-label small fw-semibold mb-1">SMS type <span class="text-muted fw-normal">(fills a sample)</span></label>
                            <select name="kind" class="form-select" id="smsKind">
                                <option value="test" data-text="{{ $samples['test'] }}">Test</option>
                                <option value="camera_alert" data-text="{{ $samples['camera_alert'] }}">Fire / Smoke / Rodent</option>
                                <option value="device_offline" data-text="{{ $samples['device_offline'] }}">Device offline</option>
                                <option value="unknown_face" data-text="{{ $samples['unknown_face'] }}">Unknown face</option>
                                <option value="frs_report" data-text="{{ $samples['frs_report'] }}">FRS summary</option>
                            </select></div>
                    </div>
                    <label class="form-label small fw-semibold mb-1">Message</label>
                    <textarea name="message" id="smsMsg" rows="3" class="form-control" maxlength="160" required>{{ old('message', $testResult['message'] ?? '') }}</textarea>
                    <div class="d-flex justify-content-between align-items-center mt-1 mb-2">
                        <span class="small text-muted">Must match the approved template exactly</span><span class="sms-count" id="smsCount">0 / 160</span>
                    </div>
                    <button class="btn btn-primary btn-sm" @disabled(!$configured)><i class="ri-send-plane-line"></i> Send test SMS</button>
                </form>

                @if ($testResult)
                    <div class="mt-3 p-2 border rounded {{ $testResult['ok'] ? 'border-success' : 'border-danger' }}">
                        <div class="fw-semibold small mb-1">{{ $testResult['ok'] ? '✅ Sent' : '❌ Failed' }} · HTTP {{ $testResult['http_status'] ?? '—' }}</div>
                        <div class="small text-muted">API response</div>
                        <pre class="sms-raw">{{ $testResult['response'] ?: '(empty)' }}</pre>
                        @if ($testResult['request'])
                            <details><summary class="small text-muted">Request sent (password hidden)</summary>
                                <pre class="sms-raw">{{ json_encode($testResult['request'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}</pre></details>
                        @endif
                    </div>
                @endif
            </div>

            <div class="sms-box">
                <div class="sms-box-head"><i class="ri-group-line"></i> Send to several numbers</div>
                <form method="POST" action="{{ route('sms.send') }}">
                    @csrf
                    <div class="sms-scope-box mb-2">
                        @forelse ($recipients->where('active', true) as $r)
                            <div class="form-check"><input class="form-check-input" type="checkbox" name="phones[]" value="{{ $r->phone }}" id="mp{{ $r->id }}">
                                <label class="form-check-label small" for="mp{{ $r->id }}">{{ $r->name }} <span class="text-muted">· {{ $r->phone }}</span></label></div>
                        @empty
                            <div class="small text-muted">No active recipients yet — add them in the Recipients tab.</div>
                        @endforelse
                    </div>
                    <textarea name="message" rows="2" class="form-control mb-2" maxlength="160" placeholder="Message (max 160)" required></textarea>
                    <button class="btn btn-outline-primary btn-sm" @disabled(!$configured || $recipients->isEmpty())><i class="ri-send-plane-line"></i> Send</button>
                </form>
            </div>
        </div>

        {{-- Right: settings + formats --}}
        <div class="col-xl-7 col-lg-6">
            <div class="sms-box mb-3">
                <div class="sms-box-head"><i class="ri-settings-3-line"></i> Settings in use</div>
                <div class="sms-kv-grid">
                    <div><span>API URL</span><b class="text-break">{{ $cfg['url'] }}</b></div>
                    <div><span>Username</span><b>{{ $cfg['username'] ?: '—' }}</b></div>
                    <div><span>Password</span><b>{{ $configured ? '******** (set)' : '—' }}</b></div>
                    <div><span>Sender ID</span><b>{{ $cfg['senderid'] ?: '—' }}</b></div>
                    <div><span>PE ID (Entity)</span><b>{{ $cfg['peid'] ?: '—' }}</b></div>
                    <div><span>TM ID</span><b>{{ $cfg['tm_id'] ?: '—' }}</b></div>
                    <div><span>Template · Detection (fire / smoke / rodent / face / FRS)</span><b>{{ $cfg['template_ids']['detection'] ?? '—' }}</b></div>
                    <div><span>Template · Device offline</span><b>{{ $cfg['template_ids']['device'] ?? '—' }}</b></div>
                </div>
            </div>

            <div class="sms-box">
                <div class="sms-box-head"><i class="ri-chat-3-line"></i> Message formats <span class="text-muted small fw-normal ms-1">· long names are shortened, an SMS never passes 160</span></div>
                <div class="sms-fmt-grid">
                    @foreach ([['camera_alert', 'Fire / Smoke / Rodent', 'instant'], ['device_offline', 'Device offline', 'instant · many devices = 1 SMS'], ['unknown_face', 'Unknown face', 'instant'], ['frs_report', 'FRS summary', 'scheduled']] as [$k, $l, $when])
                        <div>
                            <div class="d-flex justify-content-between small mb-1"><span class="fw-semibold">{{ $l }}</span><span class="text-muted">{{ $when }} · {{ mb_strlen($samples[$k]) }} ch</span></div>
                            <div class="sms-preview">{{ $samples[$k] }}</div>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    </div>
    @endif

    {{-- ── Recipients ──────────────────────────────────────────── --}}
    @if ($tab === 'recipients')
    <div class="row g-4">
        <div class="col-xl-4">
            <h6 id="rcpFormTitle">Add recipient</h6>
            <form method="POST" action="{{ route('sms.recipients.store') }}" id="rcpForm">
                @csrf
                <input type="hidden" name="_method" value="POST" id="rcpMethod">
                <div class="mb-2"><label class="form-label fw-semibold">Name</label><input type="text" name="name" class="form-control" value="{{ old('name') }}" required></div>
                <div class="mb-2"><label class="form-label fw-semibold">Mobile</label><input type="text" name="phone" class="form-control" maxlength="10" value="{{ old('phone') }}" required></div>
                <div class="mb-2"><label class="form-label fw-semibold">Type</label>
                    <select name="scope" class="form-select" id="rcpScope">
                        @foreach (\App\Models\SmsRecipient::SCOPES as $k => $l)<option value="{{ $k }}" @selected(old('scope', 'warehouse') === $k)>{{ $l }}</option>@endforeach
                    </select></div>
                <div class="mb-2" id="rcpWh"><label class="form-label fw-semibold">Warehouses</label>
                    <input type="search" class="form-control form-control-sm mb-1" placeholder="Search…" oninput="filterBox(this,'whBox')">
                    <div class="sms-scope-box" id="whBox">
                        @foreach ($warehouses as $w)
                            <div class="form-check"><input class="form-check-input" type="checkbox" name="warehouse_ids[]" value="{{ $w->id }}" id="wh{{ $w->id }}" @checked(in_array($w->id, old('warehouse_ids', [])))><label class="form-check-label small" for="wh{{ $w->id }}">{{ $w->warehouse }}</label></div>
                        @endforeach
                    </div></div>
                <div class="mb-2 d-none" id="rcpRg"><label class="form-label fw-semibold">Regions</label>
                    <div class="sms-scope-box">
                        @foreach ($regions as $rg)
                            <div class="form-check"><input class="form-check-input" type="checkbox" name="region_names[]" value="{{ $rg['region_name'] }}" id="rg{{ $loop->index }}" @checked(in_array($rg['region_name'], old('region_names', [])))><label class="form-check-label small" for="rg{{ $loop->index }}">{{ $rg['region_name'] }}</label></div>
                        @endforeach
                    </div></div>
                <div class="mb-2">
                    <label class="form-label fw-semibold">SMS to send</label>
                    @foreach ($types as $k => [$label, $instant])
                        <div class="form-check"><input class="form-check-input rcp-type" type="checkbox" name="sms_types[]" value="{{ $k }}" id="ty{{ $k }}" @checked(in_array($k, old('sms_types', array_keys($types))))>
                            <label class="form-check-label small" for="ty{{ $k }}">{{ $label }} <span class="text-muted">· {{ $instant ? $settings->windowText($k) : 'at the times below' }}</span></label></div>
                    @endforeach
                </div>
                <div class="mb-2"><label class="form-label fw-semibold">Send times (IST)</label>
                    <div class="d-flex flex-wrap gap-2" id="rcpTimes">
                        @foreach (old('times', \App\Models\SmsRecipient::DEFAULT_TIMES) as $t)<input type="time" name="times[]" class="form-control form-control-sm" style="width:120px" value="{{ $t }}">@endforeach
                        <button type="button" class="btn btn-sm btn-light" onclick="addTime()">+ time</button>
                    </div>
                    <div class="small text-muted mt-1">Each SMS covers the time since the previous send time.</div></div>
                <div class="mb-3"><label class="form-label fw-semibold">Days</label>
                    <div class="d-flex flex-wrap gap-2">
                        @foreach (AMR::DAYS as $n => $d)<div class="form-check form-check-inline m-0"><input class="form-check-input rcp-day" type="checkbox" name="days[]" value="{{ $n }}" id="d{{ $n }}" checked><label class="form-check-label small" for="d{{ $n }}">{{ $d }}</label></div>@endforeach
                    </div></div>
                <button class="btn btn-primary" @disabled(!$canManage)><i class="ri-save-line"></i> <span id="rcpSave">Add recipient</span></button>
                <button type="button" class="btn btn-light d-none" id="rcpCancel" onclick="location.href='{{ route('sms.index', ['tab' => 'recipients']) }}'">Cancel</button>
            </form>
        </div>
        <div class="col-xl-8">
            <div class="table-responsive">
                <table class="table table-sm sms-table align-middle">
                    <thead><tr><th>Name</th><th>Mobile</th><th>Gets data of</th><th>SMS (click to switch)</th><th>Summary times / days</th><th>Active</th><th></th></tr></thead>
                    <tbody>
                    @forelse ($recipients as $r)
                        <tr class="{{ $r->active ? '' : 'opacity-50' }}">
                            <td class="fw-semibold">{{ $r->name }}<div class="text-muted small">{{ \App\Models\SmsRecipient::SCOPES[$r->scope] ?? $r->scope }}</div></td>
                            <td>{{ $r->phone }}</td>
                            <td class="small">{{ $r->scopeText() }}</td>
                            <td style="min-width:220px">
                                @foreach ($types as $k => $t)
                                    <form method="POST" action="{{ route('sms.recipients.update', $r) }}" class="d-inline">@csrf<input type="hidden" name="toggle" value="{{ $k }}">
                                        <button class="btn btn-sm p-0 border-0 mb-1" @disabled(!$canManage) title="{{ $t[0] }}"><span class="sms-pill {{ in_array($k, $r->types(), true) ? 'bg-success text-white' : 'bg-light text-muted border' }}">{{ $short[$k] }}</span></button></form>
                                @endforeach
                            </td>
                            <td class="small">{{ implode(', ', array_map($t12, $r->reportTimes())) }}<div class="text-muted">{{ count($r->days()) === 7 ? 'Every day' : implode(', ', array_map(fn ($n) => AMR::DAYS[$n], $r->days())) }}</div></td>
                            <td><form method="POST" action="{{ route('sms.recipients.update', $r) }}">@csrf<input type="hidden" name="toggle" value="active">
                                <button class="btn btn-sm p-0 border-0" @disabled(!$canManage) title="Click to switch"><span class="sms-pill {{ $r->active ? 'bg-success text-white' : 'bg-light text-muted border' }}">{{ $r->active ? 'ON' : 'OFF' }}</span></button></form></td>
                            <td class="text-nowrap">
                                <button type="button" class="btn btn-sm btn-light js-edit" title="Edit" @disabled(!$canManage)
                                    data-r="{{ json_encode(['id' => $r->id, 'name' => $r->name, 'phone' => $r->phone, 'scope' => $r->scope, 'warehouse_ids' => $r->warehouse_ids ?? [], 'region_names' => $r->region_names ?? [], 'types' => $r->types(), 'times' => $r->reportTimes(), 'days' => $r->days(), 'url' => route('sms.recipients.update', $r)]) }}"><i class="ri-edit-line"></i></button>
                                <form method="POST" action="{{ route('sms.recipients.report-now', $r) }}" class="d-inline" onsubmit="return confirm('Send the FRS summary SMS to {{ $r->name }} now?')">@csrf
                                    <button class="btn btn-sm btn-light" title="Send FRS summary now" @disabled(!$canManage || !$configured)><i class="ri-send-plane-line"></i></button></form>
                                <form method="POST" action="{{ route('sms.recipients.destroy', $r) }}" class="d-inline" onsubmit="return confirm('Remove {{ $r->name }}?')">@csrf @method('DELETE')
                                    <button class="btn btn-sm btn-light text-danger" title="Remove" @disabled(!$canManage)><i class="ri-delete-bin-line"></i></button></form>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="text-center text-muted py-4">No recipients yet. Add warehouse / regional managers on the left.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    @endif

    {{-- ── Schedule ───────────────────────────────────────────── --}}
    @if ($tab === 'schedule')
        @unless ($alertsOn)<div class="alert alert-warning py-2 small">Automatic SMS are <b>OFF</b>. Turn it ON from the "Automatic SMS" card above after a test SMS works; until then nothing below is sent.</div>@endunless
        <h6>Instant SMS</h6>
        <div class="table-responsive mb-3">
            <table class="table table-sm sms-table align-middle">
                <thead><tr><th>SMS</th><th>Sent</th><th>Hours (IST)</th><th>To</th></tr></thead>
                <tbody>
                @foreach ($types as $k => [$label, $instant])
                    @continue(!$instant)
                    @php $to = $recipients->filter(fn ($r) => $r->wants($k)); @endphp
                    <tr>
                        <td class="fw-semibold">{{ $label }}</td>
                        <td class="small">{{ $k === 'device_offline' ? 'When a device goes offline (one SMS listing all devices of that minute)' : ($k === 'unknown_face' ? 'When FRS finds a new unknown face (checked every minute)' : 'When a new ' . strtolower($short[$k]) . ' alert is raised') }}</td>
                        <td class="small text-nowrap">{{ $settings->windowText($k) }}</td>
                        <td class="small">{{ $to->count() }} · <span class="text-muted">{{ $to->pluck('name')->take(4)->implode(', ') }}{{ $to->count() > 4 ? '…' : '' }}</span></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        <div class="small text-muted mb-3">Each person gets SMS only for their own warehouses / region. Change hours in <a href="{{ route('sms.index', ['tab' => 'settings']) }}">Timings</a>, and who gets what in <a href="{{ route('sms.index', ['tab' => 'recipients']) }}">Recipients</a>.</div>
        <h6>FRS summary — next scheduled SMS (7 days)</h6>
        <div class="table-responsive">
            <table class="table table-sm sms-table align-middle">
                <thead><tr><th>When</th><th>To</th><th>Data of</th><th>Covers</th></tr></thead>
                <tbody>
                @forelse ($upcoming as $u)
                    <tr>
                        <td class="text-nowrap fw-semibold">{{ $u['at']->isToday() ? 'Today' : ($u['at']->isTomorrow() ? 'Tomorrow' : $u['at']->format('D d M')) }}, {{ $u['at']->format('h:i A') }}</td>
                        <td>{{ $u['r']->name }} <span class="text-muted">· {{ $u['r']->phone }}</span></td>
                        <td class="small">{{ $u['r']->scopeText() }}</td>
                        <td class="small">{{ $u['from']->format('d M h:i A') }} → {{ $u['to']->format('d M h:i A') }}</td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="text-center text-muted py-4">No scheduled SMS. Add a recipient with "Scheduled" on.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    @endif

    {{-- ── Timings ─────────────────────────────────────────────── --}}
    @if ($tab === 'settings')
        <h6>Send hours for instant SMS (IST)</h6>
        <p class="small text-muted">An instant SMS goes out only inside its hours; alerts outside them are not sent later. The window may run overnight (07:00 PM to 09:00 AM). Same time in both boxes = all day. The FRS summary uses each recipient's own times (Recipients tab).</p>
        <form method="POST" action="{{ route('sms.settings') }}" style="max-width:640px">
            @csrf
            <table class="table table-sm align-middle">
                <thead><tr><th>SMS</th><th>From</th><th>To</th><th>Now</th></tr></thead>
                <tbody>
                @foreach ($types as $k => [$label, $instant])
                    @continue(!$instant)
                    @php [$wf, $wt] = $settings->window($k); @endphp
                    <tr>
                        <td class="small fw-semibold">{{ $label }}</td>
                        <td><input type="time" name="windows[{{ $k }}][0]" value="{{ old("windows.$k.0", $wf) }}" class="form-control form-control-sm" required></td>
                        <td><input type="time" name="windows[{{ $k }}][1]" value="{{ old("windows.$k.1", $wt) }}" class="form-control form-control-sm" required></td>
                        <td class="small text-nowrap">{{ $settings->windowText($k) }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            <button class="btn btn-primary" @disabled(!$canManage)><i class="ri-save-line"></i> Save timings</button>
        </form>
    @endif

    {{-- ── Log ─────────────────────────────────────────────────── --}}
    @if ($tab === 'log')
        <div class="d-flex flex-wrap justify-content-between gap-2 mb-2">
            <form method="GET" class="d-flex gap-2"><input type="hidden" name="tab" value="log">
                <select name="kind" class="form-select form-select-sm" onchange="this.form.submit()" style="width:auto">
                    <option value="">All SMS</option>
                    @foreach (['camera_alert' => 'Fire / Smoke / Rodent', 'device_offline' => 'Device offline', 'unknown_face' => 'Unknown face', 'frs_report' => 'FRS summary', 'test' => 'Test', 'manual' => 'Manual'] as $k => $l)<option value="{{ $k }}" @selected(request('kind') === $k)>{{ $l }}</option>@endforeach
                </select></form>
            @can('clear_sms_history')
                <form method="POST" action="{{ route('sms.clear') }}" onsubmit="return confirm('Clear test and manual SMS history?')">@csrf<button class="btn btn-sm btn-outline-danger">Clear test / manual</button></form>
            @endcan
        </div>
        <div class="table-responsive">
            <table class="table table-sm sms-table align-middle">
                <thead><tr><th>Time</th><th>Type</th><th>To</th><th>Message</th><th>Status</th><th>API response</th></tr></thead>
                <tbody>
                @forelse ($logs as $l)
                    <tr>
                        <td class="text-nowrap">{{ \Carbon\Carbon::parse($l->created_at)->timezone('Asia/Kolkata')->format('d M h:i:s A') }}</td>
                        <td>{{ ['camera_alert' => 'Fire / Smoke / Rodent', 'device_offline' => 'Device offline', 'unknown_face' => 'Unknown face', 'frs_report' => 'FRS summary', 'test' => 'Test', 'manual' => 'Manual'][$l->kind] ?? $l->kind }}</td>
                        <td class="text-nowrap">{{ $l->recipient_name ?? '' }} <span class="text-muted">{{ $l->phone }}</span></td>
                        <td class="small">{{ $l->message }} <span class="text-muted">({{ mb_strlen($l->message) }})</span></td>
                        <td><span class="badge bg-{{ $l->status === 'sent' ? 'success' : 'danger' }}">{{ ucfirst($l->status) }}</span>@if ($l->http_status)<div class="small text-muted">HTTP {{ $l->http_status }}</div>@endif</td>
                        <td class="small text-muted" style="max-width:280px;word-break:break-all">{{ $l->response }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-center text-muted py-4">No SMS yet.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        {{ $logs->links('pagination::bootstrap-5') }}
    @endif
    </div></div>
</div>
@endsection

@push('scripts')
<script>
function filterBox(inp, id) {
    const q = inp.value.toLowerCase();
    document.querySelectorAll('#' + id + ' .form-check').forEach(el => el.style.display = el.textContent.toLowerCase().includes(q) ? '' : 'none');
}
function addTime(value) {
    const box = document.getElementById('rcpTimes');
    if (box.querySelectorAll('input').length >= 6) return;
    const i = Object.assign(document.createElement('input'), { type: 'time', name: 'times[]', className: 'form-control form-control-sm', value: value || '' });
    i.style.width = '120px';
    box.insertBefore(i, box.lastElementChild);
}
(function () {
    const msg = document.getElementById('smsMsg');
    if (msg) {
        const cnt = document.getElementById('smsCount');
        const upd = () => { cnt.textContent = msg.value.length + ' / 160'; cnt.classList.toggle('over', msg.value.length > 160); };
        msg.addEventListener('input', upd); upd();
        document.getElementById('smsKind').addEventListener('change', function () {
            const t = this.selectedOptions[0].dataset.text; if (t) { msg.value = t; upd(); }
        });
    }
    const scope = document.getElementById('rcpScope');
    if (scope) {
        const sync = () => {
            document.getElementById('rcpWh').classList.toggle('d-none', scope.value !== 'warehouse');
            document.getElementById('rcpRg').classList.toggle('d-none', scope.value !== 'region');
        };
        scope.addEventListener('change', sync); sync();

        document.querySelectorAll('.js-edit').forEach(btn => btn.addEventListener('click', () => {
            const r = JSON.parse(btn.dataset.r), f = document.getElementById('rcpForm');
            f.action = r.url; document.getElementById('rcpMethod').value = 'POST';
            f.name.value = r.name; f.phone.value = r.phone; scope.value = r.scope; sync();
            f.querySelectorAll('[name="warehouse_ids[]"]').forEach(c => c.checked = r.warehouse_ids.includes(+c.value));
            f.querySelectorAll('[name="region_names[]"]').forEach(c => c.checked = r.region_names.includes(c.value));
            f.querySelectorAll('.rcp-type').forEach(c => c.checked = r.types.includes(c.value));
            document.querySelectorAll('#rcpTimes input').forEach(i => i.remove());
            r.times.forEach(t => addTime(t));
            f.querySelectorAll('.rcp-day').forEach(c => c.checked = r.days.includes(+c.value));
            document.getElementById('rcpFormTitle').textContent = 'Edit ' + r.name;
            document.getElementById('rcpSave').textContent = 'Save changes';
            document.getElementById('rcpCancel').classList.remove('d-none');
            f.scrollIntoView({ behavior: 'smooth' });
        }));
    }
})();
</script>
@endpush
