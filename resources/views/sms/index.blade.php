@extends('layout.master')

@section('title', 'SMS')

@section('content')
@php
    use App\Models\AlertMailRecipient as AMR;
    $tab = in_array(request('tab'), ['test', 'recipients', 'schedule', 'settings', 'log'], true) ? request('tab') : 'test';
    $canManage = auth()->user()->can('send_sms');
    $t12 = fn ($t) => \Carbon\Carbon::createFromFormat('H:i', $t)->format('h:i A');
    $types = \App\Models\SmsSetting::TYPES;
    $short = ['fire' => 'Fire', 'smoke' => 'Smoke', 'rodent' => 'Rodent', 'device_offline' => 'Device offline', 'unknown_face' => 'Unknown face'];
    $tpl = fn ($k) => $cfg['contentid'] ?: 'no id set';
@endphp
<style>
    .sms-cards { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 12px; margin-bottom: 18px; }
    .sms-card { background: #fff; border: 1px solid #e8edf3; border-radius: 14px; padding: 14px 16px; }
    .sms-card .v { font-size: 22px; font-weight: 800; line-height: 1.1; } .sms-card .l { font-size: 12px; color: #74788d; font-weight: 600; margin-top: 3px; }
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
.sms-avatar { width: 32px; height: 32px; border-radius: 50%; background: #e0e7ff; color: #3730a3; display: flex; align-items: center; justify-content: center; font-weight: 700; font-size: 13px; flex-shrink: 0; }
</style>

@include('partials.comm-style')
<div class="container-fluid py-3 cm-page" style="--cm-accent:#1f9d63">
    <div class="cm-head sms">
        <div>
            <h4><span class="ic"><i class="ri-message-2-line"></i></span> SMS</h4>
            <p>Test, recipients, sender and logs. What each recipient gets is set on the Schedule page. Leeway API · max 160 characters per SMS.</p>
        </div>
        <span class="cm-state {{ $alertsOn ? 'on' : 'off' }}"><span class="dot"></span> Automatic SMS {{ $alertsOn ? 'ON' : 'OFF' }}</span>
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

    <div class="cm-layout">
    <div class="card am-side mb-0"><div class="nav flex-column am-tabs p-2">
        @foreach (['test' => ['ri-flask-line', 'Test'], 'recipients' => ['ri-user-add-line', 'Recipients'], 'settings' => ['ri-send-plane-line', 'Sender'], 'schedule' => ['ri-eye-line', 'What will go'], 'log' => ['ri-file-list-3-line', 'Logs']] as $k => [$ic, $l])
            <a class="nav-link {{ $tab === $k ? 'active' : '' }}" href="{{ route('sms.index', ['tab' => $k]) }}"><i class="{{ $ic }}"></i><span>{{ $l }}</span>
                @if($k === 'recipients')<span class="badge bg-success-subtle text-success ms-auto">{{ $recipients->count() }}</span>@endif</a>
        @endforeach
    </div></div>
    <div class="card mb-0"><div class="card-body p-3 p-md-4">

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
                            @foreach ($r->phones() as $i => $ph)
                            <div class="form-check"><input class="form-check-input" type="checkbox" name="phones[]" value="{{ $ph }}" id="mp{{ $r->id }}-{{ $i }}">
                                <label class="form-check-label small" for="mp{{ $r->id }}-{{ $i }}">{{ $r->name }} <span class="text-muted">· {{ $ph }}</span></label></div>
                            @endforeach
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
                    @foreach ([['camera_alert', 'Fire / Smoke / Rodent', 'instant'], ['device_offline', 'Device offline', 'instant · many devices = 1 SMS'], ['unknown_face', 'Unknown face', 'instant']] as [$k, $l, $when])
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

    {{-- ── Recipients (same layout as Alert Mail recipients) ───── --}}
    @if ($tab === 'recipients')
    <div class="alert alert-light border small py-2"><i class="ri-information-line"></i> New recipients are added on <a href="{{ route('alert-mails.actual') }}">Schedule → What actually goes</a> (Add row: pick a role or Other).</div>
    <div class="sms-box mb-3 d-none" id="rcpBox">
        <div class="cm-form-head"><span class="ic"><i class="ri-user-add-line"></i></span><div><h6 class="mb-0" id="rcpFormTitle">Add recipients</h6><div class="small text-muted">Who should get the alert SMS</div></div></div>
        <form method="POST" action="{{ route('sms.recipients.store') }}" id="rcpForm" class="cm-form">
            @csrf
            <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Recipient Type</label>
                        <select name="scope" class="form-select" id="rcpScope">
                            @foreach (\App\Models\SmsRecipient::SCOPES as $k => $l)<option value="{{ $k }}" @selected(old('scope', 'warehouse') === $k)>{{ $l }}</option>@endforeach
                        </select>
                        <div class="form-text" id="rcpScopeHelp"
                             data-warehouse="Gets SMS only for the selected warehouses."
                             data-region="Gets SMS for every warehouse in the selected regions."
                             data-all="Gets SMS for every warehouse."></div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Name <span class="text-muted fw-normal">(optional)</span></label>
                        <input type="text" name="name" class="form-control" value="{{ old('name') }}" placeholder="e.g. Shift supervisor">
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-semibold">Mobile number(s) <span class="text-muted fw-normal" id="rcpPhoneOpt">(optional)</span></label>
                        <textarea name="phones" id="rcpPhones" rows="2" class="form-control" placeholder="Leave empty to use the managers' own numbers">{{ old('phones') }}</textarea>
                        <div class="form-text" id="rcpPhoneHelp"
                             data-auto="Leave empty: SMS go to the mobile numbers saved on the manager user accounts of the selected places. Or type numbers (comma / new line) to send to those instead."
                             data-manual="Required for All warehouses. 10 digits each; separate with comma or new line — each number becomes its own entry."></div>
                    </div>
                    <div class="col-12" id="rcpWh">
                        <label class="form-label small fw-semibold">Warehouses</label>
                        <div class="d-flex gap-2 mb-1">
                            <input type="search" class="form-control form-control-sm" placeholder="Filter warehouses" oninput="filterSelect(this,'whSelect')">
                            <button type="button" class="btn btn-sm btn-outline-primary text-nowrap" onclick="selectAllOpts('whSelect', true)"><i class="ri-checkbox-multiple-line"></i> Select all</button>
                            <button type="button" class="btn btn-sm btn-light text-nowrap" onclick="selectAllOpts('whSelect', false)">Clear</button>
                        </div>
                        <select name="warehouse_ids[]" id="whSelect" class="form-select" multiple size="7">
                            @foreach ($warehouses as $w)<option value="{{ $w->id }}" @selected(in_array($w->id, old('warehouse_ids', [])))>{{ $w->warehouse }}</option>@endforeach
                        </select>
                        <div class="form-text"><span id="whCount">0</span> selected · hold Ctrl to pick more than one. "Select all" picks the ones shown by the filter.</div>
                    </div>
                    <div class="col-12 d-none" id="rcpRg">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <label class="form-label small fw-semibold mb-0">Regions</label>
                            <div class="d-flex gap-2">
                                <button type="button" class="btn btn-sm btn-outline-primary" onclick="selectAllOpts('rgSelect', true)"><i class="ri-checkbox-multiple-line"></i> Select all</button>
                                <button type="button" class="btn btn-sm btn-light" onclick="selectAllOpts('rgSelect', false)">Clear</button>
                            </div>
                        </div>
                        <select name="region_names[]" id="rgSelect" class="form-select" multiple size="7">
                            @foreach ($regions as $rg)<option value="{{ $rg['region_name'] }}" @selected(in_array($rg['region_name'], old('region_names', [])))>{{ $rg['region_name'] }}</option>@endforeach
                        </select>
                        <div class="form-text">Hold Ctrl to select more than one.</div>
                    </div>
            </div>
            <div class="d-flex justify-content-end gap-2 border-top pt-3 mt-3">
                <button type="button" class="btn btn-light d-none" id="rcpCancel" onclick="location.href='{{ route('sms.index', ['tab' => 'recipients']) }}'">Cancel</button>
                <button class="btn btn-primary px-5" @disabled(!$canManage)><i class="ri-add-line"></i> <span id="rcpSave">Add</span></button>
            </div>
        </form>
    </div>

    @php
        $rcpRoles = app(\App\Http\Controllers\ScheduleController::class)->recipientRoles()['sms'];
        $roleOf = fn ($r) => $rcpRoles[$r->id] ?? ($r->scope === 'all' ? 'Other' : ($r->scope === 'region' ? 'Regional Manager' : 'Warehouse Manager'));
        $smsData = \App\Http\Controllers\ScheduleController::SMS_DATA;
        $smsSet = \App\Models\SmsSetting::current();
        $roleList = $recipients->map($roleOf)->unique()->sort()->values();
    @endphp
    <style>
    .rf-bar { display:flex; flex-wrap:wrap; align-items:center; gap:8px; padding:10px; background:#f8fafc; border:1px solid #e8edf3; border-radius:10px; }
    .rf-bar .rf-search { width:260px; } .rf-bar select { width:auto; min-width:150px; text-transform:none !important; }
    .rf-bar .rf-bulk { margin-left:auto; display:flex; align-items:center; gap:6px; }
    .rf-role { display:inline-block; font-size:11.5px; font-weight:600; padding:3px 9px; border-radius:20px; background:#eef2ff; color:#3730a3; }
    .am-get { padding-left:12px; position:relative; } .am-get:before { content:""; position:absolute; left:2px; top:7px; width:5px; height:5px; border-radius:50%; background:#34c38f; }
    </style>
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <h6 class="mb-0">Recipients <span class="text-muted fw-normal small">· {{ $recipients->where('active', true)->count() }} / {{ $recipients->count() }} active · changes save instantly</span></h6>
    </div>
    <div class="rf-bar mb-3">
        <div class="input-group input-group-sm rf-search">
            <span class="input-group-text bg-white"><i class="ri-search-line"></i></span>
            <input type="search" class="form-control" id="rcpSearch" placeholder="Search name, mobile, place">
        </div>
        <select class="form-select form-select-sm js-rf" data-f="role">
            <option value="">All roles</option>@foreach ($roleList as $rl)<option value="{{ strtolower($rl) }}">{{ $rl }}</option>@endforeach
        </select>
        <select class="form-select form-select-sm js-rf" data-f="gets">
            <option value="">Gets anything</option>@foreach ($smsData as $k => $l)<option value="{{ $k }}">{{ \Illuminate\Support\Str::before($l, ' (') }}</option>@endforeach<option value="none">Gets nothing</option>
        </select>
        <select class="form-select form-select-sm js-rf" data-f="status">
            <option value="">Active + inactive</option><option value="1">Active</option><option value="0">Inactive</option>
        </select>
        <div class="rf-bulk">
            <span class="small text-muted"><span id="rcpBulkCount">0</span> selected</span>
            <button type="button" class="btn btn-sm btn-outline-success js-rbulk" data-action="activate" disabled><i class="ri-checkbox-circle-line"></i> Activate</button>
            <button type="button" class="btn btn-sm btn-outline-secondary js-rbulk" data-action="deactivate" disabled><i class="ri-forbid-line"></i> Deactivate</button>
            <button type="button" class="btn btn-sm btn-outline-danger js-rbulk" data-action="delete" disabled><i class="ri-delete-bin-line"></i> Delete</button>
        </div>
    </div>
    <form id="rcpBulkForm" action="{{ route('sms.recipients.bulk') }}" method="POST" class="d-none">@csrf<input type="hidden" name="action"></form>
    <div class="table-responsive border rounded">
        <table class="table sms-table align-middle mb-0">
            <thead class="table-light"><tr>
                <th class="ps-3" style="width:1%"><input type="checkbox" class="form-check-input" id="rcpCheckAll" title="Select all"></th>
                <th style="min-width:200px">Recipient</th>
                <th style="min-width:180px">Role / place</th>
                <th style="min-width:300px">What they get</th>
                <th class="text-center">Active</th>
                <th></th>
            </tr></thead>
            <tbody>
            @forelse ($recipients as $r)
                @php $rTypes = $r->types(); @endphp
                <tr class="{{ $r->active ? '' : 'opacity-50' }}" data-search="{{ strtolower($r->name . ' ' . $r->phone . ' ' . $r->scopeText()) }}"
                    data-role="{{ strtolower($roleOf($r)) }}" data-gets="{{ $rTypes ? ' ' . implode(' ', $rTypes) . ' ' : 'none' }}" data-status="{{ $r->active ? 1 : 0 }}">
                    <td class="ps-3"><input type="checkbox" class="form-check-input js-rcheck" value="{{ $r->id }}"></td>
                    <td>
                        <div class="d-flex align-items-center gap-2">
                            <div class="sms-avatar">{{ strtoupper(mb_substr($r->name ?: (string) $r->phone, 0, 1)) }}</div>
                            @php $autoNums = $r->isAuto() ? $r->phones() : null; @endphp
                            <div><div class="fw-semibold small">{{ $r->name }}</div>
                                @if ($autoNums !== null)
                                    <div class="small {{ $autoNums ? 'text-success' : 'text-danger' }}" title="{{ implode(', ', $autoNums) }}"><i class="ri-user-shared-line"></i> Auto · {{ count($autoNums) }} manager number{{ count($autoNums) === 1 ? '' : 's' }}{{ $autoNums ? '' : ' (add mobile on users)' }}</div>
                                @else
                                    <div class="small text-muted">{{ $r->phone }}</div>
                                @endif
                            </div>
                        </div>
                    </td>
                    <td class="small">
                        <span class="rf-role">{{ $roleOf($r) }}</span>
                        <div class="text-muted mt-1">{{ \Illuminate\Support\Str::limit($r->scopeText(), 60) }}</div>
                    </td>
                    <td class="small">
                        @if ($rTypes)
                            <span class="badge bg-success-subtle text-success">Instant</span> <span class="text-muted">as soon as the alert comes</span>
                            @foreach ($rTypes as $t)<div class="am-get">{{ $smsData[$t] ?? $t }} <span class="text-muted">· {{ $smsSet->windowText($t) }}</span></div>@endforeach
                        @else
                            <span class="text-muted">Nothing — set it on Schedule → What actually goes</span>
                        @endif
                    </td>
                    <td class="text-center">
                        <form method="POST" action="{{ route('sms.recipients.update', $r) }}" class="m-0">@csrf<input type="hidden" name="toggle" value="active">
                            <div class="form-check form-switch d-inline-block m-0"><input type="checkbox" class="form-check-input" title="Active" @checked($r->active) @disabled(!$canManage) onchange="this.form.submit()"></div>
                        </form>
                    </td>
                    <td class="text-end pe-3 text-nowrap">
                        <button type="button" class="btn btn-sm btn-light js-edit" title="Edit" @disabled(!$canManage)
                            data-r="{{ json_encode(['name' => $r->name, 'phone' => $r->phone, 'scope' => $r->scope, 'warehouse_ids' => $r->warehouse_ids ?? [], 'region_names' => $r->region_names ?? [], 'types' => $r->types(), 'days' => $r->days(), 'url' => route('sms.recipients.update', $r)]) }}"><i class="ri-edit-line"></i></button>
                        <form method="POST" action="{{ route('sms.recipients.destroy', $r) }}" class="d-inline" onsubmit="return confirm('Remove {{ $r->name }}?')">@csrf @method('DELETE')
                            <button class="btn btn-sm btn-light text-danger" title="Remove" @disabled(!$canManage)><i class="ri-delete-bin-line"></i></button></form>
                    </td>
                </tr>
            @empty
                <tr><td colspan="6" class="text-center text-muted py-5"><i class="ri-user-add-line fs-2 d-block mb-2"></i>No recipients yet. Add them on Schedule → What actually goes (Add row).</td></tr>
            @endforelse
            <tr id="rcpNoMatch" hidden><td colspan="6" class="text-center text-muted py-4">No recipient matches your search.</td></tr>
            </tbody>
        </table>
    </div>
    @endif

    {{-- ── What will go (live, same rows as the Schedule page) ─── --}}
    @if ($tab === 'schedule')
        @unless ($alertsOn)<div class="alert alert-warning py-2 small">Automatic SMS are <b>OFF</b>: nothing below is sent until it is turned ON from the "Automatic SMS" card above.</div>@endunless
        @include('mail-report._actual', ['channel' => 'sms', 'rows' => array_values(array_filter(app(\App\Http\Controllers\ScheduleController::class)->actualRows(), fn ($r) => $r['channel'] === 'sms'))])
    @endif

    {{-- ── Sender: gateway + send hours ───────────────────────── --}}
    @if ($tab === 'settings')
        @php
            $env = (array) config('services.leeway_sms');
            $envOf = ['senderid' => $env['senderid'] ?? '', 'peid' => $env['peid'] ?? '', 'tm_id' => $env['tm_id'] ?? '', 'contentid' => $env['contentid'] ?? '',
                      'template_device' => $env['template_ids']['device'] ?? '', 'template_detection' => $env['template_ids']['detection'] ?? ''];
            $nowOf = ['senderid' => $sender['senderid'] ?? '', 'peid' => $sender['peid'] ?? '', 'tm_id' => $sender['tm_id'] ?? '', 'contentid' => $sender['contentid'] ?? '',
                      'template_device' => $sender['template_ids']['device'] ?? '', 'template_detection' => $sender['template_ids']['detection'] ?? ''];
            $saved = (array) (\App\Models\SmsSetting::first()?->sender ?? []);
        @endphp
        <div class="sms-box">
            <div class="cm-form-head"><span class="ic"><i class="ri-server-line"></i></span><div><h6 class="mb-0">SMS sender</h6><div class="small text-muted">Leeway SMS API · used for every SMS</div></div>
                <span class="badge ms-auto {{ $configured ? 'bg-success-subtle text-success' : 'bg-danger-subtle text-danger' }}">{{ $configured ? 'Configured' : 'Missing' }}</span>
                @if ($canManage)<button type="button" class="btn btn-sm btn-outline-primary ms-2" id="sndEdit"><i class="ri-edit-line"></i> Edit</button>@endif</div>
            <form method="POST" action="{{ route('sms.sender') }}" class="cm-form">
                @csrf
                <div class="row g-3">
                    <div class="col-md-6"><label class="form-label small fw-semibold">Gateway URL</label>
                        <input class="form-control" value="{{ $env['url'] ?? '' }}" readonly></div>
                    <div class="col-md-3"><label class="form-label small fw-semibold">Username</label>
                        <input class="form-control" value="{{ !empty($env['username']) ? 'Set in .env' : 'Missing in .env' }}" readonly></div>
                    <div class="col-md-3"><label class="form-label small fw-semibold">Password</label>
                        <input class="form-control" value="{{ !empty($env['password']) ? '••••••••' : 'Missing in .env' }}" readonly></div>
                    @foreach (\App\Models\SmsSetting::SENDER_FIELDS as $k => $label)
                    <div class="col-md-4"><label class="form-label small fw-semibold">{{ $label }}</label>
                        <input name="{{ $k }}" class="form-control snd-in" maxlength="40" value="{{ old($k, $saved[$k] ?? '') }}" placeholder="{{ $envOf[$k] ?: '-' }}" readonly>
                        <div class="form-text">Now: <code>{{ $nowOf[$k] ?: '-' }}</code>{{ empty($saved[$k]) ? ' (from .env)' : '' }}</div></div>
                    @endforeach
                </div>
                <div class="d-none justify-content-between align-items-center border-top pt-3 mt-3" id="sndSave">
                    <span class="small text-muted">Leave a box empty to use the .env value. Username and password are changed in .env only.</span>
                    <div class="d-flex gap-2">
                        <button type="button" class="btn btn-light" onclick="location.reload()">Cancel</button>
                        <button class="btn btn-primary px-4"><i class="ri-save-line"></i> Save</button>
                    </div>
                </div>
            </form>
            <script>
            document.getElementById('sndEdit')?.addEventListener('click', function () {
                document.querySelectorAll('.snd-in').forEach(i => i.readOnly = false);
                const bar = document.getElementById('sndSave'); bar.classList.remove('d-none'); bar.classList.add('d-flex');
                this.classList.add('d-none');
                document.querySelector('.snd-in')?.focus();
            });
            </script>
        </div>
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
    </div>{{-- /cm-layout --}}
</div>
@endsection

@push('scripts')
<script>
function filterSelect(inp, id) {
    const q = inp.value.toLowerCase();
    [...document.getElementById(id).options].forEach(o => o.hidden = !o.text.toLowerCase().includes(q));
}
function filterBox(inp, id) {
    const q = inp.value.toLowerCase();
    document.querySelectorAll('#' + id + ' .form-check').forEach(el => el.style.display = el.textContent.toLowerCase().includes(q) ? '' : 'none');
}
/** Select / clear every option of a multi-select (only the ones the filter shows). */
function selectAllOpts(id, on) {
    const sel = document.getElementById(id);
    [...sel.options].forEach(o => { if (!o.hidden) o.selected = on; });
    sel.dispatchEvent(new Event('change'));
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
        const help = document.getElementById('rcpScopeHelp');
        const sync = () => {
            document.getElementById('rcpWh').classList.toggle('d-none', scope.value !== 'warehouse');
            document.getElementById('rcpRg').classList.toggle('d-none', scope.value !== 'region');
            help.textContent = help.dataset[scope.value] || '';
            // Warehouse / Regional Manager: number optional (managers' own numbers); All warehouses: required.
            const manual = scope.value === 'all', ph = document.getElementById('rcpPhoneHelp');
            document.getElementById('rcpPhones').required = manual;
            document.getElementById('rcpPhoneOpt').textContent = manual ? '' : '(optional)';
            ph.textContent = manual ? ph.dataset.manual : ph.dataset.auto;
        };
        scope.addEventListener('change', sync); sync();
        const wh = document.getElementById('whSelect'), whCount = document.getElementById('whCount');
        const syncCount = () => whCount.textContent = [...wh.selectedOptions].length;
        wh.addEventListener('change', syncCount); syncCount();

        document.querySelectorAll('.js-edit').forEach(btn => btn.addEventListener('click', () => {
            const r = JSON.parse(btn.dataset.r), f = document.getElementById('rcpForm');
            f.action = r.url;
            f.phones.value = r.phone || ''; f.name.value = r.name || ''; scope.value = r.scope; sync();
            [...f.querySelector('[name="warehouse_ids[]"]').options].forEach(o => o.selected = r.warehouse_ids.includes(+o.value));
            [...f.querySelector('[name="region_names[]"]').options].forEach(o => o.selected = r.region_names.includes(o.value));
            f.querySelectorAll('.rcp-type').forEach(c => c.checked = r.types.includes(c.value));
            f.querySelectorAll('.rcp-day').forEach(c => c.checked = r.days.includes(+c.value));
            document.getElementById('rcpFormTitle').textContent = 'Edit ' + (r.name || r.phone);
            if (r.scope === 'all') document.getElementById('rcpPhoneHelp').textContent = 'One 10-digit number.';
            syncCount();
            document.getElementById('rcpSave').textContent = 'Save changes';
            document.getElementById('rcpCancel').classList.remove('d-none');
            document.getElementById('rcpBox').classList.remove('d-none');
            f.scrollIntoView({ behavior: 'smooth' });
        }));

        // search + bulk select (rows hidden by the search are unselected)
        const rows = [...document.querySelectorAll('tr[data-search]')];
        const checks = () => [...document.querySelectorAll('.js-rcheck')];
        const syncBulk = () => {
            const n = checks().filter(c => c.checked).length;
            document.getElementById('rcpBulkCount').textContent = n;
            document.querySelectorAll('.js-rbulk').forEach(b => b.disabled = !n);
        };
        const rcpFilter = () => {
            const q = document.getElementById('rcpSearch').value.toLowerCase(), f = {}; let shown = 0;
            document.querySelectorAll('.js-rf').forEach(x => f[x.dataset.f] = x.value);
            rows.forEach(tr => {
                const ok = tr.dataset.search.includes(q) && (!f.role || tr.dataset.role === f.role) && (!f.status || tr.dataset.status === f.status)
                    && (!f.gets || (f.gets === 'none' ? tr.dataset.gets === 'none' : tr.dataset.gets.includes(' ' + f.gets + ' ')));
                tr.hidden = !ok; if (!ok) tr.querySelector('.js-rcheck').checked = false; shown += ok;
            });
            document.getElementById('rcpNoMatch').hidden = shown > 0 || !rows.length;
            syncBulk();
        };
        document.getElementById('rcpSearch').addEventListener('input', rcpFilter);
        document.querySelectorAll('.js-rf').forEach(x => x.addEventListener('change', rcpFilter));
        document.getElementById('rcpCheckAll').addEventListener('change', function () {
            rows.forEach(tr => { if (!tr.hidden) tr.querySelector('.js-rcheck').checked = this.checked; }); syncBulk();
        });
        checks().forEach(c => c.addEventListener('change', syncBulk));
        document.querySelectorAll('.js-rbulk').forEach(b => b.addEventListener('click', () => {
            const ids = checks().filter(c => c.checked).map(c => c.value);
            if (!ids.length || !confirm(b.dataset.action[0].toUpperCase() + b.dataset.action.slice(1) + ' ' + ids.length + ' recipient(s)?')) return;
            const f = document.getElementById('rcpBulkForm');
            f.action.value = b.dataset.action;
            f.querySelectorAll('[name="ids[]"]').forEach(i => i.remove());
            ids.forEach(id => f.appendChild(Object.assign(document.createElement('input'), { type: 'hidden', name: 'ids[]', value: id })));
            f.submit();
        }));
    }
})();
</script>
@endpush
