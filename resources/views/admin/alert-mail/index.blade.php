@extends('layout.master')

@section('title', 'Alert Mail')

@section('content')
@php
    $isOn         = $settings->enabled && $settings->isConfigured();
    $defaultTimes = $settings->reportTimes();
    // View page: every send time in use, with the active recipients that get mail then.
    $timeline = [];
    foreach ($recipients->where('active', true) as $rcp) {
        if (!$rcp->reportSheets() && !$rcp->offline && !$rcp->escalation) {
            continue;
        }
        foreach ($rcp->reportTimes() as $t) {
            $timeline[$t][] = $rcp;
        }
    }
    ksort($timeline);
    $activeCount  = $recipients->where('active', true)->count();
    $typeIcons    = [
        'NVR'         => 'ri-hard-drive-2-line',
        'Embedded PC' => 'ri-cpu-line',
        'BTS'         => 'ri-base-station-line',
        'Workstation' => 'ri-computer-line',
        'CO2 Sensor'  => 'ri-cloud-windy-line',
        'PH3 Sensor'  => 'ri-flask-line',
    ];
@endphp

<style>
    .bg-primary-subtle { background: rgba(var(--bs-primary-rgb), .12) !important; }
    .bg-success-subtle { background: rgba(var(--bs-success-rgb), .12) !important; }
    .bg-warning-subtle { background: rgba(var(--bs-warning-rgb), .15) !important; }
    .bg-info-subtle    { background: rgba(var(--bs-info-rgb), .14) !important; }
    .am-stat { border: 1px solid rgba(0,0,0,.06); border-radius: 12px; padding: 14px 16px; background: #fff; height: 100%; }
    .am-stat .ic { width: 42px; height: 42px; border-radius: 10px; display: grid; place-items: center; font-size: 20px; flex-shrink: 0; }
    .am-stat .val { font-size: 20px; font-weight: 700; line-height: 1.1; }
    .am-stat .lbl { font-size: 12px; color: #6c757d; }
    .am-pill { display: inline-flex; align-items: center; gap: 8px; padding: 6px 14px; border-radius: 50px; font-weight: 600; font-size: 13px; }
    .am-pill .dot { width: 8px; height: 8px; border-radius: 50%; background: currentColor; }
    .am-pill.on { background: #e8f7ee; color: #198754; }
    .am-pill.on .dot { box-shadow: 0 0 0 0 rgba(25,135,84,.6); animation: am-pulse 1.8s infinite; }
    .am-pill.off { background: #f1f3f5; color: #6c757d; }
    @keyframes am-pulse { 0% { box-shadow: 0 0 0 0 rgba(25,135,84,.5); } 70% { box-shadow: 0 0 0 8px rgba(25,135,84,0); } 100% { box-shadow: 0 0 0 0 rgba(25,135,84,0); } }
    .am-tabs .nav-link { font-weight: 600; color: #6c757d; border: 0; border-bottom: 2px solid transparent; padding: 10px 18px; }
    .am-tabs .nav-link.active { color: var(--bs-primary); border-bottom-color: var(--bs-primary); background: transparent; }
    .am-tabs .nav-link .badge { font-weight: 600; }
    .am-block { border: 1px solid rgba(0,0,0,.08); border-radius: 12px; padding: 18px; height: 100%; }
    .am-block-head { display: flex; align-items: flex-start; gap: 12px; margin-bottom: 14px; }
    .am-block-head .ic { width: 38px; height: 38px; border-radius: 10px; display: grid; place-items: center; font-size: 18px; flex-shrink: 0; }
    .am-chips { display: flex; flex-wrap: wrap; gap: 8px; min-height: 38px; }
    .am-chip { display: inline-flex; align-items: center; border: 1px solid #dee2e6; border-radius: 50px; padding: 2px 4px 2px 10px; background: #f8f9fa; }
    .am-chip input { border: 0; background: transparent; width: 104px; font-weight: 600; font-size: 14px; padding: 4px 0; outline: none; }
    .am-chip button { border: 0; background: transparent; color: #adb5bd; width: 26px; height: 26px; border-radius: 50%; display: grid; place-items: center; }
    .am-chip button:hover { background: #f8d7da; color: #dc3545; }
    .am-add-chip { border: 1px dashed #adb5bd; border-radius: 50px; background: transparent; color: #495057; padding: 5px 14px; font-size: 13px; font-weight: 600; }
    .am-add-chip:hover { border-color: var(--bs-primary); color: var(--bs-primary); }
    .am-empty-chip { color: #adb5bd; font-size: 13px; align-self: center; }
    .am-type { position: relative; display: block; cursor: pointer; margin: 0; }
    .am-type input { position: absolute; opacity: 0; }
    .am-type .box { border: 1.5px solid #dee2e6; border-radius: 10px; padding: 12px; display: flex; align-items: center; gap: 10px; transition: .15s; user-select: none; }
    .am-type .box i.main { font-size: 20px; color: #adb5bd; }
    .am-type .box .tick { margin-left: auto; font-size: 18px; color: transparent; }
    .am-type input:checked + .box { border-color: var(--bs-primary); background: rgba(var(--bs-primary-rgb), .06); }
    .am-type input:checked + .box i.main, .am-type input:checked + .box .tick { color: var(--bs-primary); }
    .am-type input:focus-visible + .box { outline: 2px solid var(--bs-primary); outline-offset: 2px; }
    .am-table th { font-size: 12px; text-transform: uppercase; letter-spacing: .03em; color: #6c757d; font-weight: 600; white-space: nowrap; }
    .am-table td .form-switch { display: flex; justify-content: center; padding-left: 0; margin: 0; }
    .am-table td .form-switch .form-check-input { margin-left: 0; cursor: pointer; }
    .am-avatar { width: 34px; height: 34px; border-radius: 50%; display: grid; place-items: center; font-weight: 700; font-size: 13px; background: rgba(var(--bs-primary-rgb), .12); color: var(--bs-primary); flex-shrink: 0; }
    tr.am-inactive td { opacity: .55; }
    .am-layout { display: grid; grid-template-columns: 210px minmax(0, 1fr); gap: 16px; align-items: start; }
    @media (max-width: 991.98px) { .am-layout { grid-template-columns: 1fr; } }
    .am-side { position: sticky; top: 80px; }
    .am-side .nav-link { display: flex; align-items: center; gap: 10px; text-align: left; border: 0; border-radius: 8px; padding: 10px 12px; margin-bottom: 2px; color: #495057; font-weight: 600; }
    .am-side .nav-link i { font-size: 18px; }
    .am-side .nav-link:hover { background: #f4f5f7; }
    .am-side .nav-link.active { background: rgba(var(--bs-primary-rgb), .1); color: var(--bs-primary); border: 0; }
    .am-dot { width: 8px; height: 8px; border-radius: 50%; display: inline-block; }
    .am-sticky-save { position: sticky; bottom: 0; background: #fff; border-top: 1px solid rgba(0,0,0,.08); margin: 18px -20px -20px; padding: 12px 20px; border-radius: 0 0 .5rem .5rem; z-index: 2; }
</style>

{{-- Header --}}
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h4 class="mb-1">Alert Mail</h4>
        <div class="text-muted small">Who gets alert e-mails, when they go out and which account sends them. All times are IST.</div>
    </div>
    <span class="am-pill {{ $isOn ? 'on' : 'off' }}" title="{{ $isOn ? 'Mails are being sent' : ($settings->isConfigured() ? 'Turn on in Sender tab' : 'Set up SMTP in Sender tab') }}">
        <span class="dot"></span> {{ $isOn ? 'Sending ON' : 'Sending OFF' }}
    </span>
</div>

@if (!$isOn)
    <div class="alert alert-warning d-flex align-items-center gap-2 py-2">
        <i class="ri-error-warning-line fs-5"></i>
        <div class="flex-grow-1">
            {{ $settings->isConfigured() ? 'Sending is turned off. No alert mail will go out.' : 'SMTP sender is not set up yet. No alert mail will go out.' }}
        </div>
        <button type="button" class="btn btn-sm btn-warning" data-am-goto="sender">Open Sender</button>
    </div>
@endif

@foreach (['success' => ['success', 'ri-checkbox-circle-line'], 'error' => ['danger', 'ri-close-circle-line']] as $key => [$cls, $icon])
    @if (session($key))
        <div class="alert alert-{{ $cls }} alert-dismissible fade show d-flex align-items-center gap-2 py-2">
            <i class="{{ $icon }} fs-5"></i><div>{{ session($key) }}</div>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif
@endforeach
@if ($errors->any())
    <div class="alert alert-danger alert-dismissible fade show py-2">
        <i class="ri-close-circle-line"></i> {{ implode(' ', $errors->all()) }}
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
@endif

{{-- Summary --}}
<div class="row g-3 mb-3">
    @foreach ([
        ['ri-group-line', 'primary', $activeCount . ' / ' . $recipients->count(), 'Active recipients'],
        ['ri-time-line', 'success', count($timeline), 'Send times in use'],
        ['ri-calendar-schedule-line', 'warning', $recipients->filter->hasOwnSchedule()->count(), 'Own schedules'],
        ['ri-user-star-line', 'info', $recipients->reject->seesAll()->count(), 'Warehouse / regional managers'],
    ] as [$icon, $color, $val, $label])
        <div class="col-6 col-xl-3">
            <div class="am-stat d-flex align-items-center gap-3">
                <div class="ic bg-{{ $color }}-subtle text-{{ $color }}"><i class="{{ $icon }}"></i></div>
                <div><div class="val">{{ $val }}</div><div class="lbl">{{ $label }}</div></div>
            </div>
        </div>
    @endforeach
</div>

<div class="am-layout">
    {{-- Mini sidebar: the right side shows the active page --}}
    <div class="card am-side mb-0">
        <div class="nav flex-column am-tabs p-2" role="tablist">
            <button class="nav-link active" data-bs-toggle="tab" data-bs-target="#tab-recipients" type="button" data-tab="recipients">
                <i class="ri-group-line"></i><span>Recipients</span>
                <span class="badge bg-primary-subtle text-primary ms-auto">{{ $recipients->count() }}</span>
            </button>
            <button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-sender" type="button" data-tab="sender">
                <i class="ri-mail-settings-line"></i><span>Sender</span>
                <span class="am-dot ms-auto {{ $isOn ? 'bg-success' : 'bg-secondary' }}" title="{{ $isOn ? 'Sending ON' : 'Sending OFF' }}"></span>
            </button>
            <button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-view" type="button" data-tab="view">
                <i class="ri-eye-line"></i><span>View</span>
            </button>
        </div>
    </div>

<div class="card mb-0 am-main">
    <div class="card-body tab-content p-3 p-md-4">

        {{-- ============ RECIPIENTS ============ --}}
        <div class="tab-pane fade show active" id="tab-recipients">
            <div class="row g-4">
                <div class="col-12">
                    <div class="am-block">
                        <h6 class="mb-3"><i class="ri-user-add-line text-primary"></i> Add recipients</h6>
                        <form action="{{ route('alert-mail.recipients.store') }}" method="POST">
                            @csrf
                            <div class="row g-4">
                            {{-- Left: who --}}
                            <div class="col-lg-6">
                            <div class="mb-3">
                                <label class="form-label small fw-semibold">Recipient Type</label>
                                <select name="scope" class="form-select js-scope">
                                    @foreach ($scopes as $key => $label)
                                        <option value="{{ $key }}" @selected(old('scope', 'all') === $key)>{{ $label }}</option>
                                    @endforeach
                                </select>
                                <div class="form-text js-scope-help" data-all="Gets every warehouse's data." data-warehouse="No e-mail needed: each selected warehouse's manager (manager e-mail from NMS) is added and gets only that warehouse's data." data-region="No e-mail needed: each selected region's manager (manager e-mail from NMS, same as the Regional Manager login) is added and gets the data of every warehouse in that region."></div>
                            </div>
                            <div class="mb-3 js-email-box">
                                <label class="form-label small fw-semibold">E-mail(s)</label>
                                <textarea name="emails" rows="3" class="form-control" placeholder="a@x.com, b@x.com" required>{{ old('emails') }}</textarea>
                                <div class="form-text">Several at once: separate with comma or new line. An e-mail already in the list is added again as a separate entry, with its own schedule.</div>
                            </div>
                            <div class="mb-3 js-email-box">
                                <label class="form-label small fw-semibold">Name <span class="text-muted fw-normal">(optional)</span></label>
                                <input type="text" name="name" class="form-control" value="{{ old('name') }}">
                            </div>
                            <div class="mb-3 js-warehouse-box">
                                <label class="form-label small fw-semibold">Warehouses</label>
                                <div class="form-check mb-1">
                                    <input class="form-check-input js-all-wh" type="checkbox" name="all_warehouses" value="1" id="allWh" @checked(old('all_warehouses'))>
                                    <label class="form-check-label small" for="allWh">All warehouses</label>
                                </div>
                                <input type="search" class="form-control form-control-sm mb-1 js-wh-filter" placeholder="Filter warehouses">
                                <select name="warehouse_ids[]" class="form-select js-wh-select" multiple size="7">
                                    @foreach ($warehouses as $wh)
                                        <option value="{{ $wh->id }}" @selected(in_array($wh->id, old('warehouse_ids', [])))>{{ $wh->warehouse }}{{ $wh->location ? ' · ' . $wh->location : '' }}</option>
                                    @endforeach
                                </select>
                                <div class="form-text">Hold Ctrl to select more than one.</div>
                                @error('warehouse_ids')<div class="text-danger small">{{ $message }}</div>@enderror
                            </div>
                            <div class="mb-3 js-region-box">
                                <label class="form-label small fw-semibold">Regions</label>
                                <div class="form-check mb-1">
                                    <input class="form-check-input js-all-rg" type="checkbox" name="all_regions" value="1" id="allRg" @checked(old('all_regions'))>
                                    <label class="form-check-label small" for="allRg">All regions</label>
                                </div>
                                <select name="region_names[]" class="form-select js-rg-select" multiple size="7">
                                    @foreach ($regions as $rg)
                                        <option value="{{ $rg['region_name'] }}" @selected(in_array($rg['region_name'], old('region_names', [])))>{{ $rg['region_name'] }}{{ $rg['manager_email'] ? ' · ' . $rg['manager_email'] : ' · no manager e-mail' }}</option>
                                    @endforeach
                                </select>
                                <div class="form-text">Hold Ctrl to select more than one.</div>
                                @error('region_names')<div class="text-danger small">{{ $message }}</div>@enderror
                            </div>
                            </div>
                            {{-- Right: what and when --}}
                            <div class="col-lg-6">
                            <label class="form-label small fw-semibold">Receives</label>
                            <div class="row row-cols-1 row-cols-sm-2 g-2 mb-3">
                                @foreach ($groups as $key => $label)
                                    <div class="col"><div class="form-check form-switch mb-0">
                                        <input class="form-check-input" type="checkbox" name="{{ $key }}" value="1" id="new_{{ $key }}" checked>
                                        <label class="form-check-label" for="new_{{ $key }}">{{ $label }}</label>
                                    </div></div>
                                @endforeach
                            </div>
                            <label class="form-label small fw-semibold">Days</label>
                            <div class="d-flex flex-wrap gap-2 mb-2">
                                @foreach (\App\Models\AlertMailRecipient::DAYS as $num => $day)
                                    <div class="form-check form-check-inline me-1">
                                        <input class="form-check-input" type="checkbox" name="days[]" value="{{ $num }}" id="newDay{{ $num }}" @checked(in_array($num, array_map('intval', old('days', array_keys(\App\Models\AlertMailRecipient::DAYS)))))>
                                        <label class="form-check-label small" for="newDay{{ $num }}">{{ $day }}</label>
                                    </div>
                                @endforeach
                            </div>
                            <div class="mb-3">
                                <label class="form-label small fw-semibold">Send times</label>
                                <input type="text" name="send_times" class="form-control" value="{{ old('send_times') }}" placeholder="Default: {{ implode(', ', $defaultTimes) ?: 'none' }}">
                                <div class="form-text">24 hour HH:MM, comma separated, e.g. 09:30, 17:00. Blank = default. At each time the recipient gets the mails switched on above.</div>
                            </div>
                            <div class="mb-3">
                                <label class="form-label small fw-semibold">Data of last (days)</label>
                                <input type="number" name="report_days" min="1" max="365" class="form-control" value="{{ old('report_days') }}" placeholder="Blank = since previous send time">
                                <div class="form-text">How many days of alerts the alert report carries, up to the send time. E.g. 7 = last 7 days.</div>
                            </div>
                            </div>
                            </div>
                            <div class="d-flex justify-content-end border-top pt-3 mt-1">
                                <button type="submit" class="btn btn-primary px-5"><i class="ri-add-line"></i> Add</button>
                            </div>
                        </form>
                    </div>
                </div>

            </div>
        
        </div>

        {{-- ============ SENDER ============ --}}
        <div class="tab-pane fade" id="tab-sender">
            <div class="row g-4">
                <div class="col-xl-7">
                    <form action="{{ route('alert-mail.settings') }}" method="POST">
                        @csrf
                        <div class="am-block mb-3 d-flex align-items-center justify-content-between">
                            <div>
                                <div class="fw-semibold">Send alert e-mails</div>
                                <div class="small text-muted">Master switch for every alert mail and report.</div>
                            </div>
                            <div class="form-check form-switch fs-4 mb-0">
                                <input class="form-check-input" type="checkbox" name="enabled" value="1" id="enabled" @checked(old('enabled', $settings->enabled))>
                            </div>
                        </div>
                        <div class="row g-3">
                            <div class="col-md-8">
                                <label class="form-label small fw-semibold">SMTP Host</label>
                                <input type="text" name="host" class="form-control" placeholder="smtp.gmail.com" value="{{ old('host', $settings->host) }}" required>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small fw-semibold">Port</label>
                                <input type="number" name="port" id="smtpPort" class="form-control" value="{{ old('port', $settings->port) }}" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small fw-semibold">Encryption</label>
                                <select name="encryption" id="smtpEnc" class="form-select">
                                    @foreach (['tls' => 'TLS (587)', 'ssl' => 'SSL (465)', '' => 'None'] as $v => $l)
                                        <option value="{{ $v }}" @selected(old('encryption', $settings->encryption ?? '') === $v)>{{ $l }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small fw-semibold">Username</label>
                                <input type="text" name="username" class="form-control" value="{{ old('username', $settings->username) }}" autocomplete="off">
                            </div>
                            <div class="col-12">
                                <label class="form-label small fw-semibold">Password / App password</label>
                                <div class="input-group">
                                    <input type="password" name="password" id="smtpPass" class="form-control" autocomplete="new-password"
                                           placeholder="{{ $settings->exists && $settings->password ? '•••••••• saved — leave blank to keep' : '' }}">
                                    <button type="button" class="btn btn-outline-secondary" id="togglePass" title="Show / hide"><i class="ri-eye-line"></i></button>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small fw-semibold">From Address</label>
                                <input type="email" name="from_address" class="form-control" value="{{ old('from_address', $settings->from_address) }}" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small fw-semibold">From Name</label>
                                <input type="text" name="from_name" class="form-control" placeholder="{{ config('app.name') }}" value="{{ old('from_name', $settings->from_name) }}">
                            </div>
                        </div>
                        <button type="submit" class="btn btn-success mt-3"><i class="ri-save-line"></i> Save Sender</button>
                    </form>
                </div>

                <div class="col-xl-5">
                    <div class="am-block mb-3">
                        <h6 class="mb-1"><i class="ri-alarm-warning-line text-danger"></i> Instant alert mails</h6>
                        <div class="small text-muted mb-3">Switch each instant alert mail on or off. Reports are not affected.</div>
                        <form action="{{ route('alert-mail.instant') }}" method="POST">
                            @csrf
                            @foreach (\App\Models\AlertMailSetting::INSTANT_MAILS as $key => $label)
                                <div class="d-flex align-items-center justify-content-between py-1 border-bottom">
                                    <label class="small fw-semibold mb-0" for="instant_{{ $key }}">{{ $label }}</label>
                                    <div class="form-check form-switch mb-0">
                                        <input class="form-check-input" type="checkbox" name="{{ $key }}" value="1" id="instant_{{ $key }}"
                                               onchange="this.form.submit()" @checked($settings->instantEnabled($key))>
                                    </div>
                                </div>
                            @endforeach
                        </form>
                    </div>
                    <div class="am-block">
                        <h6 class="mb-1"><i class="ri-mail-check-line text-primary"></i> Send a test mail</h6>
                        <div class="small text-muted mb-3">Uses the saved settings. Save first if you changed anything.</div>
                        <form action="{{ route('alert-mail.test') }}" method="POST">
                            @csrf
                            <div class="input-group">
                                <input type="email" name="test_email" class="form-control" placeholder="you@example.com" value="{{ old('test_email') }}" required>
                                <button type="submit" class="btn btn-primary"><i class="ri-send-plane-line"></i> Send</button>
                            </div>
                        </form>
                        <hr>
                        <div class="small text-muted">
                            <div class="fw-semibold text-body mb-1">Gmail tip</div>
                            Host <code>smtp.gmail.com</code>, port <code>587</code>, TLS, and an <b>App password</b> (not your normal password).
                        </div>
                    </div>
                </div>
            </div>
        </div>

        {{-- ============ VIEW ============ --}}
        <div class="tab-pane fade" id="tab-view">
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                        <h6 class="mb-0">Recipients <span class="text-muted fw-normal small">· changes save instantly</span></h6>
                        <div class="input-group input-group-sm" style="max-width: 240px;">
                            <span class="input-group-text bg-transparent"><i class="ri-search-line"></i></span>
                            <input type="search" class="form-control" id="recipientSearch" placeholder="Search e-mail or name">
                        </div>
                    </div>
                    <form id="bulkForm" action="{{ route('alert-mail.recipients.bulk') }}" method="POST" class="d-none">@csrf<input type="hidden" name="action"></form>
                    <div class="d-flex flex-wrap align-items-center gap-2 mb-2 js-bulk-bar">
                        <span class="small text-muted"><span class="js-bulk-count">0</span> selected</span>
                        <button type="button" class="btn btn-sm btn-outline-success js-bulk" data-action="activate" disabled><i class="ri-checkbox-circle-line"></i> Activate</button>
                        <button type="button" class="btn btn-sm btn-outline-secondary js-bulk" data-action="deactivate" disabled><i class="ri-forbid-line"></i> Deactivate</button>
                        <button type="button" class="btn btn-sm btn-outline-danger js-bulk" data-action="delete" disabled><i class="ri-delete-bin-line"></i> Delete</button>
                    </div>
                    <div class="table-responsive border rounded">
                        <table class="table am-table align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th class="ps-3" style="width:1%"><input type="checkbox" class="form-check-input js-check-all" title="Select all"></th>
                                    <th style="min-width:220px">Recipient</th>
                                    <th>Type</th>
                                    @foreach ($groups as $label)
                                        <th class="text-center">{{ $label }}</th>
                                    @endforeach
                                    <th class="text-center">Active</th>
                                    <th></th>
                                </tr>
                            </thead>
                            <tbody>
                            @forelse ($recipients as $r)
                                <tr class="{{ $r->active ? '' : 'am-inactive' }}" data-search="{{ strtolower($r->email . ' ' . $r->name) }}">
                                    <td class="ps-3"><input type="checkbox" class="form-check-input js-check" value="{{ $r->id }}"></td>
                                    <td>
                                        <form id="r{{ $r->id }}" action="{{ route('alert-mail.recipients.update', $r) }}" method="POST">@csrf</form>
                                        <div class="d-flex align-items-center gap-2">
                                            <div class="am-avatar">{{ strtoupper(substr($r->name ?: $r->email, 0, 1)) }}</div>
                                            <div class="text-break">
                                                <div class="fw-semibold small">{{ $r->name ?: $r->email }}</div>
                                                @if ($r->name)<div class="small text-muted">{{ $r->email }}</div>@endif
                                            </div>
                                        </div>
                                    </td>
                                    <td class="small">
                                        @if ($r->seesAll())
                                            <span class="badge bg-primary-subtle text-primary">All Data</span>
                                        @elseif ($r->scope === 'region')
                                            <span class="badge bg-info-subtle text-info-emphasis">Regional Manager</span>
                                            <div class="text-muted mt-1">{{ $r->region_names ? implode(', ', $r->region_names) : 'No region — gets no mail' }}</div>
                                        @else
                                            @php $whNames = $r->warehouseNames(); @endphp
                                            <span class="badge bg-warning-subtle text-warning-emphasis">Warehouse Manager</span>
                                            <div class="text-muted mt-1">{{ $whNames ? implode(', ', $whNames) : 'No warehouse — gets no mail' }}</div>
                                        @endif
                                        <button type="button" class="btn btn-link btn-sm p-0 js-edit-scope"
                                                data-action="{{ route('alert-mail.recipients.update', $r) }}"
                                                data-email="{{ $r->email }}" data-scope="{{ $r->scope ?? 'all' }}"
                                                data-warehouses='@json($r->warehouse_ids ?? [])'
                                                data-regions='@json($r->region_names ?? [])'>Edit</button>
                                        <div class="mt-1 text-muted">
                                            <i class="ri-calendar-schedule-line"></i>
                                            {{ $r->scheduleSummary() }}
                                            @unless ($r->hasOwnSchedule())<span class="fst-italic">(default)</span>@endunless
                                        </div>
                                        <button type="button" class="btn btn-link btn-sm p-0 js-edit-schedule"
                                                data-action="{{ route('alert-mail.recipients.update', $r) }}"
                                                data-email="{{ $r->email }}"
                                                data-days='@json($r->days())'
                                                data-times="{{ implode(', ', $r->report_times ?? []) }}"
                                                data-report-days="{{ $r->report_days }}">Schedule</button>
                                    </td>
                                    @foreach ($groups as $key => $label)
                                        <td class="text-center">
                                            <div class="form-check form-switch">
                                                <input form="r{{ $r->id }}" type="checkbox" class="form-check-input" name="{{ $key }}" value="1" @checked($r->$key) onchange="this.form.submit()" title="{{ $label }}">
                                            </div>
                                        </td>
                                    @endforeach
                                    <td class="text-center">
                                        <div class="form-check form-switch">
                                            <input form="r{{ $r->id }}" type="checkbox" class="form-check-input" name="active" value="1" @checked($r->active) onchange="this.form.submit()" title="Active">
                                        </div>
                                    </td>
                                    <td class="text-end pe-3">
                                        <form action="{{ route('alert-mail.recipients.destroy', $r) }}" method="POST" onsubmit="return confirm('Remove {{ $r->email }}?')">
                                            @csrf @method('DELETE')
                                            <button class="btn btn-sm btn-light text-danger" title="Remove"><i class="ri-delete-bin-line"></i></button>
                                        </form>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="{{ count($groups) + 5 }}" class="text-center text-muted py-5">
                                    <i class="ri-mail-add-line fs-2 d-block mb-2"></i>No recipients yet. Add the first one under Recipients.
                                </td></tr>
                            @endforelse
                            <tr id="noMatch" hidden><td colspan="{{ count($groups) + 5 }}" class="text-center text-muted py-4">No recipient matches your search.</td></tr>
                            </tbody>
                        </table>
                    </div>

            <hr class="my-4">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <div>
                    <h6 class="mb-1"><i class="ri-eye-line text-primary"></i> Who gets what, when</h6>
                    <div class="small text-muted">Active recipients by send time (IST). Fire / Smoke / Rodent and Unknown Face mails also go out instantly.</div>
                </div>
                <div class="d-flex gap-2">
                    <button type="submit" form="sendReportNow" class="btn btn-sm btn-outline-success" onclick="return confirm('Send the alert report to all recipients now?')"><i class="ri-send-plane-line"></i> Send report now</button>
                    <button type="submit" form="sendOfflineNow" class="btn btn-sm btn-outline-warning" onclick="return confirm('Send the device offline report now?')"><i class="ri-send-plane-line"></i> Send offline now</button>
                    <button type="submit" form="sendEscalationNow" class="btn btn-sm btn-outline-danger" onclick="return confirm('Send the escalation report (alerts open 24+ hours) now?')"><i class="ri-send-plane-line"></i> Send escalation now</button>
                </div>
            </div>
            <form id="sendReportNow" action="{{ route('alert-mail.send-now') }}" method="POST" class="d-none">@csrf<input type="hidden" name="type" value="report"></form>
            <form id="sendOfflineNow" action="{{ route('alert-mail.send-now') }}" method="POST" class="d-none">@csrf<input type="hidden" name="type" value="offline"></form>
            <form id="sendEscalationNow" action="{{ route('alert-mail.send-now') }}" method="POST" class="d-none">@csrf<input type="hidden" name="type" value="escalation"></form>

            @forelse ($timeline as $time => $list)
                <div class="am-block mb-3" style="height:auto">
                    <div class="d-flex align-items-center gap-2 mb-2">
                        <span class="badge bg-primary fs-6">{{ \Carbon\Carbon::createFromFormat('H:i', $time)->format('h:i A') }}</span>
                        <span class="small text-muted">{{ count($list) }} recipient(s)</span>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-sm am-table align-middle mb-0">
                            <thead><tr><th>Recipient</th><th>Type</th><th>Days</th><th>Data</th><th>Gets</th></tr></thead>
                            <tbody>
                            @foreach ($list as $rcp)
                                @php $d = $rcp->days(); @endphp
                                <tr>
                                    <td class="small"><b>{{ $rcp->name ?: $rcp->email }}</b>@if ($rcp->name)<div class="text-muted">{{ $rcp->email }}</div>@endif</td>
                                    <td class="small">{{ $rcp->seesAll() ? 'All Data' : ($rcp->scope === 'region' ? 'Regional Manager' : 'Warehouse Manager') }}</td>
                                    <td class="small">{{ count($d) === 7 ? 'Every day' : implode(', ', array_map(fn ($n) => \App\Models\AlertMailRecipient::DAYS[$n], $d)) }}</td>
                                    <td class="small">{{ ucfirst($rcp->periodText()) }}</td>
                                    <td class="small">
                                        @foreach ($rcp->reportSheets() as $sheet)<span class="badge bg-success-subtle text-success me-1">{{ $sheet }}</span>@endforeach
                                        @if ($rcp->offline)<span class="badge bg-warning-subtle text-warning-emphasis">Device Offline</span>@endif
                                        @if ($rcp->escalation)<span class="badge bg-danger-subtle text-danger">Escalation</span>@endif
                                    </td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @empty
                <div class="text-center text-muted py-5"><i class="ri-calendar-close-line fs-2 d-block mb-2"></i>No active recipient gets scheduled mail yet.</div>
            @endforelse
        </div>
    </div>
</div>
</div>

{{-- Edit recipient type --}}
<div class="modal fade" id="scopeModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" class="modal-content" id="scopeForm">
            @csrf
            <div class="modal-header">
                <h6 class="modal-title">Recipient Type · <span class="text-muted" id="scopeEmail"></span></h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Recipient Type</label>
                    <select name="scope" class="form-select js-scope">
                        @foreach ($scopes as $key => $label)
                            <option value="{{ $key }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="js-warehouse-box">
                    <label class="form-label small fw-semibold">Warehouses</label>
                    <input type="search" class="form-control form-control-sm mb-1 js-wh-filter" placeholder="Filter warehouses">
                    <select name="warehouse_ids[]" class="form-select js-wh-select" multiple size="9">
                        @foreach ($warehouses as $wh)
                            <option value="{{ $wh->id }}">{{ $wh->warehouse }}{{ $wh->location ? ' · ' . $wh->location : '' }}</option>
                        @endforeach
                    </select>
                    <div class="form-text">Hold Ctrl to select more than one.</div>
                </div>
                <div class="js-region-box">
                    <label class="form-label small fw-semibold">Regions</label>
                    <select name="region_names[]" class="form-select js-rg-select" multiple size="9">
                        @foreach ($regions as $rg)
                            <option value="{{ $rg['region_name'] }}">{{ $rg['region_name'] }}</option>
                        @endforeach
                    </select>
                    <div class="form-text">Hold Ctrl to select more than one.</div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary">Save</button>
            </div>
        </form>
    </div>
</div>

{{-- Per-recipient schedule --}}
<div class="modal fade" id="scheduleModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form method="POST" id="recipientScheduleForm" class="modal-content">
            @csrf
            <input type="hidden" name="schedule" value="1">
            <div class="modal-header">
                <h6 class="modal-title">Schedule · <span class="text-muted" id="scheduleEmail"></span></h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <label class="form-label small fw-semibold">Days</label>
                <div class="d-flex flex-wrap gap-3 mb-3">
                    @foreach (\App\Models\AlertMailRecipient::DAYS as $num => $day)
                        <div class="form-check">
                            <input class="form-check-input js-day" type="checkbox" name="days[]" value="{{ $num }}" id="day{{ $num }}">
                            <label class="form-check-label small" for="day{{ $num }}">{{ $day }}</label>
                        </div>
                    @endforeach
                </div>
                <div>
                    <label class="form-label small fw-semibold">Send times</label>
                    <input type="text" name="send_times" class="form-control" placeholder="Default: {{ implode(', ', $defaultTimes) ?: 'none' }}">
                    <div class="form-text">24 hour HH:MM, comma separated. Blank = default.</div>
                </div>
                <div class="mt-3">
                    <label class="form-label small fw-semibold">Data of last (days)</label>
                    <input type="number" name="report_days" min="1" max="365" class="form-control" placeholder="Blank = since previous send time">
                    <div class="form-text">How many days of alerts the alert report carries, up to the send time.</div>
                </div>
                <div class="small text-muted mt-3"><i class="ri-information-line"></i> What is sent follows the switches in the table: CO2/PH3, Fire/Smoke/Rodent and Unknown Face pick the report sheets; Device Offline turns the offline report on; Escalation Report sends alerts still open 24 hours after they started. Days and times apply to the alert report and the offline report; instant alerts still go out as they happen.</div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary">Save</button>
            </div>
        </form>
    </div>
</div>

@endsection

@push('scripts')
<script>
(function () {
    // Warehouse list only for "Warehouse Manager"; a hidden list is disabled so it is not submitted.
    function syncScope(form) {
        var scope = form.querySelector('.js-scope');
        var box = form.querySelector('.js-warehouse-box');
        var rbox = form.querySelector('.js-region-box');
        if (!scope || !box) return;
        var show = scope.value === 'warehouse';
        var showRg = scope.value === 'region';
        box.classList.toggle('d-none', !show);
        var all = form.querySelector('.js-all-wh');
        box.querySelector('.js-wh-select').disabled = !show || (all && all.checked);
        if (all) all.disabled = !show;
        if (rbox) {
            rbox.classList.toggle('d-none', !showRg);
            var allRg = form.querySelector('.js-all-rg');
            rbox.querySelector('.js-rg-select').disabled = !showRg || (allRg && allRg.checked);
            if (allRg) allRg.disabled = !showRg;
        }
        // Add form: a manager's e-mail comes from NMS, so no e-mail box.
        form.querySelectorAll('.js-email-box').forEach(function (el) {
            el.classList.toggle('d-none', show || showRg);
            el.querySelectorAll('textarea, input').forEach(function (i) { i.disabled = show || showRg; });
        });
        var help = form.querySelector('.js-scope-help');
        if (help) help.textContent = help.dataset[show ? 'warehouse' : (showRg ? 'region' : 'all')];
    }
    document.querySelectorAll('.js-scope').forEach(function (sel) {
        syncScope(sel.form);
        sel.addEventListener('change', function () { syncScope(sel.form); });
    });
    document.querySelectorAll('.js-all-wh, .js-all-rg').forEach(function (cb) {
        cb.addEventListener('change', function () { syncScope(cb.form); });
    });
    document.querySelectorAll('.js-wh-filter').forEach(function (input) {
        input.addEventListener('input', function () {
            var q = input.value.trim().toLowerCase();
            input.parentNode.querySelectorAll('.js-wh-select option').forEach(function (o) {
                o.hidden = q !== '' && !o.selected && o.textContent.toLowerCase().indexOf(q) === -1;
            });
        });
    });

    var schedModal = document.getElementById('scheduleModal');
    var schedForm = document.getElementById('recipientScheduleForm');
    document.querySelectorAll('.js-edit-schedule').forEach(function (btn) {
        btn.addEventListener('click', function () {
            schedForm.action = btn.dataset.action;
            document.getElementById('scheduleEmail').textContent = btn.dataset.email;
            var days = JSON.parse(btn.dataset.days || '[]').map(String);
            schedForm.querySelectorAll('.js-day').forEach(function (cb) { cb.checked = days.indexOf(cb.value) !== -1; });
            schedForm.querySelector('[name="send_times"]').value = btn.dataset.times || '';
            schedForm.querySelector('[name="report_days"]').value = btn.dataset.reportDays || '';
            bootstrap.Modal.getOrCreateInstance(schedModal).show();
        });
    });

    var modalEl = document.getElementById('scopeModal');
    var form = document.getElementById('scopeForm');
    document.querySelectorAll('.js-edit-scope').forEach(function (btn) {
        btn.addEventListener('click', function () {
            form.action = btn.dataset.action;
            document.getElementById('scopeEmail').textContent = btn.dataset.email;
            form.querySelector('.js-scope').value = btn.dataset.scope || 'all';
            var chosen = JSON.parse(btn.dataset.warehouses || '[]').map(String);
            form.querySelectorAll('.js-wh-select option').forEach(function (o) {
                o.selected = chosen.indexOf(o.value) !== -1;
                o.hidden = false;
            });
            var regions = JSON.parse(btn.dataset.regions || '[]');
            form.querySelectorAll('.js-rg-select option').forEach(function (o) {
                o.selected = regions.indexOf(o.value) !== -1;
            });
            form.querySelector('.js-wh-filter').value = '';
            syncScope(form);
            bootstrap.Modal.getOrCreateInstance(modalEl).show();
        });
    });
})();
</script>
<script>
(function () {
    // ----- tabs: remember the last one, so a save returns to the same tab
    var KEY = 'alertMailTab';
    function showTab(name) {
        var btn = document.querySelector('.am-tabs [data-tab="' + name + '"]');
        if (btn) bootstrap.Tab.getOrCreateInstance(btn).show();
    }
    document.querySelectorAll('.am-tabs [data-tab]').forEach(function (b) {
        b.addEventListener('shown.bs.tab', function () { localStorage.setItem(KEY, b.dataset.tab); });
    });
    var start = location.hash.replace('#', '') || localStorage.getItem(KEY);
    if (start === 'schedule') start = 'recipients'; // Schedule is now part of Recipients
    if (start) showTab(start);
    document.querySelectorAll('[data-am-goto]').forEach(function (b) {
        b.addEventListener('click', function () { showTab(b.dataset.amGoto); });
    });

    // ----- recipients search
    var search = document.getElementById('recipientSearch');
    search && search.addEventListener('input', function () {
        var q = search.value.trim().toLowerCase(), shown = 0;
        document.querySelectorAll('tr[data-search]').forEach(function (tr) {
            var ok = tr.dataset.search.indexOf(q) !== -1;
            tr.hidden = !ok; if (ok) shown++;
        });
        document.getElementById('noMatch').hidden = shown > 0 || !document.querySelector('tr[data-search]');
        // Rows hidden by the search are unselected, so a bulk action only touches what is shown.
        document.querySelectorAll('tr[data-search][hidden] .js-check').forEach(function (cb) { cb.checked = false; });
        syncBulk();
    });

    // ----- bulk select: activate / deactivate / delete
    var checkAll = document.querySelector('.js-check-all');
    function visibleChecks() {
        return Array.prototype.filter.call(document.querySelectorAll('.js-check'), function (cb) { return !cb.closest('tr').hidden; });
    }
    function syncBulk() {
        var boxes = visibleChecks(), n = boxes.filter(function (cb) { return cb.checked; }).length;
        document.querySelector('.js-bulk-count').textContent = document.querySelectorAll('.js-check:checked').length;
        document.querySelectorAll('.js-bulk').forEach(function (b) { b.disabled = !document.querySelector('.js-check:checked'); });
        if (checkAll) {
            checkAll.checked = boxes.length > 0 && n === boxes.length;
            checkAll.indeterminate = n > 0 && n < boxes.length;
        }
    }
    checkAll && checkAll.addEventListener('change', function () {
        visibleChecks().forEach(function (cb) { cb.checked = checkAll.checked; });
        syncBulk();
    });
    document.querySelectorAll('.js-check').forEach(function (cb) { cb.addEventListener('change', syncBulk); });
    document.querySelectorAll('.js-bulk').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var ids = Array.prototype.map.call(document.querySelectorAll('.js-check:checked'), function (cb) { return cb.value; });
            if (!ids.length) return;
            var act = btn.dataset.action;
            if (!confirm(act.charAt(0).toUpperCase() + act.slice(1) + ' ' + ids.length + ' recipient(s)?' + (act === 'delete' ? ' This cannot be undone.' : ''))) return;
            var f = document.getElementById('bulkForm');
            f.querySelector('[name="action"]').value = act;
            f.querySelectorAll('input[name="ids[]"]').forEach(function (i) { i.remove(); });
            ids.forEach(function (id) {
                var i = document.createElement('input');
                i.type = 'hidden'; i.name = 'ids[]'; i.value = id;
                f.appendChild(i);
            });
            f.submit();
        });
    });
    syncBulk();

    // ----- sender
    document.getElementById('togglePass').addEventListener('click', function () {
        var p = document.getElementById('smtpPass'), show = p.type === 'password';
        p.type = show ? 'text' : 'password';
        this.innerHTML = show ? '<i class="ri-eye-off-line"></i>' : '<i class="ri-eye-line"></i>';
    });
    document.getElementById('smtpEnc').addEventListener('change', function () {
        var port = document.getElementById('smtpPort');
        if (this.value === 'tls') port.value = 587;
        if (this.value === 'ssl') port.value = 465;
    });
})();
</script>
@endpush
