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
.sms-avatar { width: 32px; height: 32px; border-radius: 50%; background: #e0e7ff; color: #3730a3; display: flex; align-items: center; justify-content: center; font-weight: 700; font-size: 13px; flex-shrink: 0; }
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
    <div class="sms-box mb-3">
        <div class="sms-box-head"><i class="ri-user-add-line text-primary"></i> <span id="rcpFormTitle">Add recipients</span></div>
        <form method="POST" action="{{ route('sms.recipients.store') }}" id="rcpForm">
            @csrf
            <div class="row g-4">
                {{-- Left: who --}}
                <div class="col-lg-6">
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Recipient Type</label>
                        <select name="scope" class="form-select" id="rcpScope">
                            @foreach (\App\Models\SmsRecipient::SCOPES as $k => $l)<option value="{{ $k }}" @selected(old('scope', 'warehouse') === $k)>{{ $l }}</option>@endforeach
                        </select>
                        <div class="form-text" id="rcpScopeHelp"
                             data-warehouse="Gets SMS only for the selected warehouses."
                             data-region="Gets SMS for every warehouse in the selected regions."
                             data-all="Gets SMS for every warehouse."></div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Mobile number(s) <span class="text-muted fw-normal" id="rcpPhoneOpt">(optional)</span></label>
                        <textarea name="phones" id="rcpPhones" rows="2" class="form-control" placeholder="Leave empty to use the managers' own numbers">{{ old('phones') }}</textarea>
                        <div class="form-text" id="rcpPhoneHelp"
                             data-auto="Leave empty: SMS go to the mobile numbers saved on the manager user accounts of the selected places. Or type numbers (comma / new line) to send to those instead."
                             data-manual="Required for All warehouses. 10 digits each; separate with comma or new line — each number becomes its own entry."></div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Name <span class="text-muted fw-normal">(optional)</span></label>
                        <input type="text" name="name" class="form-control" value="{{ old('name') }}">
                    </div>
                    <div class="mb-3" id="rcpWh">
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
                    <div class="mb-3 d-none" id="rcpRg">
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
                {{-- Right: what and when --}}
                <div class="col-lg-6">
                    <label class="form-label small fw-semibold">Receives</label>
                    <div class="row row-cols-1 row-cols-sm-2 g-2 mb-3">
                        @foreach ($types as $k => [$label, $instant])
                            <div class="col"><div class="form-check form-switch mb-0">
                                <input class="form-check-input rcp-type" type="checkbox" name="sms_types[]" value="{{ $k }}" id="ty{{ $k }}" @checked(in_array($k, old('sms_types', array_keys($types))))>
                                <label class="form-check-label" for="ty{{ $k }}">{{ $short[$k] }} <span class="text-muted small">· {{ $settings->windowText($k) }}</span></label>
                            </div></div>
                        @endforeach
                    </div>
                    <label class="form-label small fw-semibold">Days</label>
                    <div class="d-flex flex-wrap gap-2 mb-3">
                        @foreach (AMR::DAYS as $n => $d)<div class="form-check form-check-inline me-1"><input class="form-check-input rcp-day" type="checkbox" name="days[]" value="{{ $n }}" id="d{{ $n }}" @checked(in_array($n, array_map('intval', old('days', array_keys(AMR::DAYS)))))><label class="form-check-label small" for="d{{ $n }}">{{ $d }}</label></div>@endforeach
                    </div>
                    <div class="form-text">All SMS go instantly when the alert is raised (within the hours set in the Timings tab).</div>
                </div>
            </div>
            <div class="d-flex justify-content-end gap-2 border-top pt-3 mt-3">
                <button type="button" class="btn btn-light d-none" id="rcpCancel" onclick="location.href='{{ route('sms.index', ['tab' => 'recipients']) }}'">Cancel</button>
                <button class="btn btn-primary px-5" @disabled(!$canManage)><i class="ri-add-line"></i> <span id="rcpSave">Add</span></button>
            </div>
        </form>
    </div>

    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
        <h6 class="mb-0">Recipients <span class="text-muted fw-normal small">· {{ $recipients->where('active', true)->count() }} / {{ $recipients->count() }} active · changes save instantly</span></h6>
        <div class="input-group input-group-sm" style="max-width:240px">
            <span class="input-group-text bg-transparent"><i class="ri-search-line"></i></span>
            <input type="search" class="form-control" id="rcpSearch" placeholder="Search name, mobile, place">
        </div>
    </div>
    <form id="rcpBulkForm" action="{{ route('sms.recipients.bulk') }}" method="POST" class="d-none">@csrf<input type="hidden" name="action"></form>
    <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
        <span class="small text-muted"><span id="rcpBulkCount">0</span> selected</span>
        <button type="button" class="btn btn-sm btn-outline-success js-rbulk" data-action="activate" disabled><i class="ri-checkbox-circle-line"></i> Activate</button>
        <button type="button" class="btn btn-sm btn-outline-secondary js-rbulk" data-action="deactivate" disabled><i class="ri-forbid-line"></i> Deactivate</button>
        <button type="button" class="btn btn-sm btn-outline-danger js-rbulk" data-action="delete" disabled><i class="ri-delete-bin-line"></i> Delete</button>
    </div>
    <div class="table-responsive border rounded">
        <table class="table sms-table align-middle mb-0">
            <thead class="table-light"><tr>
                <th class="ps-3" style="width:1%"><input type="checkbox" class="form-check-input" id="rcpCheckAll" title="Select all"></th>
                <th style="min-width:200px">Recipient</th>
                <th style="min-width:200px">Type</th>
                @foreach ($types as $k => $t)<th class="text-center">{{ $short[$k] }}</th>@endforeach
                <th class="text-center">Active</th>
                <th></th>
            </tr></thead>
            <tbody>
            @forelse ($recipients as $r)
                <tr class="{{ $r->active ? '' : 'opacity-50' }}" data-search="{{ strtolower($r->name . ' ' . $r->phone . ' ' . $r->scopeText()) }}">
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
                        @if ($r->scope === 'all')<span class="badge bg-primary-subtle text-primary">All warehouses</span>
                        @elseif ($r->scope === 'region')<span class="badge bg-info-subtle text-info-emphasis">Regional Manager</span>
                        @else<span class="badge bg-warning-subtle text-warning-emphasis">Warehouse Manager</span>@endif
                        @if ($r->scope !== 'all')<div class="text-muted mt-1">{{ $r->scopeText() }}</div>@endif
                        <div class="text-muted mt-1"><i class="ri-calendar-check-line"></i> {{ count($r->days()) === 7 ? 'Every day' : implode(', ', array_map(fn ($n) => AMR::DAYS[$n], $r->days())) }}</div>
                    </td>
                    @foreach ($types as $k => $t)
                        <td class="text-center">
                            <form method="POST" action="{{ route('sms.recipients.update', $r) }}" class="m-0">@csrf<input type="hidden" name="toggle" value="{{ $k }}">
                                <div class="form-check form-switch d-inline-block m-0"><input type="checkbox" class="form-check-input" title="{{ $t[0] }}" @checked(in_array($k, $r->types(), true)) @disabled(!$canManage) onchange="this.form.submit()"></div>
                            </form>
                        </td>
                    @endforeach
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
                <tr><td colspan="{{ count($types) + 5 }}" class="text-center text-muted py-5"><i class="ri-user-add-line fs-2 d-block mb-2"></i>No recipients yet. Add the first one above.</td></tr>
            @endforelse
            <tr id="rcpNoMatch" hidden><td colspan="{{ count($types) + 5 }}" class="text-center text-muted py-4">No recipient matches your search.</td></tr>
            </tbody>
        </table>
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
        document.getElementById('rcpSearch').addEventListener('input', function () {
            const q = this.value.toLowerCase(); let shown = 0;
            rows.forEach(tr => { const ok = tr.dataset.search.includes(q); tr.hidden = !ok; if (!ok) tr.querySelector('.js-rcheck').checked = false; shown += ok; });
            document.getElementById('rcpNoMatch').hidden = shown > 0 || !rows.length;
            syncBulk();
        });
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
