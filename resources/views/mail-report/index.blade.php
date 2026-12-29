@extends('layout.master')

@section('title', 'Schedule')

@section('content')
@php
    $canMail = auth()->user()->can('view_alert_mail');
    $canSms  = auth()->user()->can('view_sms');
    $isPlan  = $mode === 'plan';
    $canPlan = $isPlan && auth()->user()->can('manage_schedule_plan');
    $canAct  = !$isPlan && (($editMail ?? false) || ($editSms ?? false)); // actual page: rows saved on the real recipients
    $canEdit = $canPlan || $canAct;
@endphp
<style>
    .sc { font-family: 'DM Sans', -apple-system, sans-serif; }
    .sc-head { background: linear-gradient(135deg, #556ee6 0%, #34c38f 100%); color: #fff; border-radius: 14px; padding: 20px 24px; margin-bottom: 18px;
        display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap; }
    .sc-head h4 { color: #fff; margin: 0 0 4px; font-weight: 700; }
    .sc-head p { margin: 0; opacity: .9; font-size: 14px; }
    .sc-edit .btn { background: #fff; color: #3b4fd8; font-weight: 700; border: 0; border-radius: 10px; padding: 8px 16px; box-shadow: 0 4px 12px rgba(0,0,0,.12); }
    .sc-dates { display: grid; grid-template-columns: repeat(7, 1fr); gap: 4px; }
    .sc-dates label { margin: 0; cursor: pointer; } .sc-dates input { display: none; }
    .sc-dates span { display: block; text-align: center; font-size: 12px; font-weight: 600; padding: 5px 0; border: 1px solid #e3e8ef; border-radius: 6px; }
    .sc-dates input:checked + span { background: #2563eb; border-color: #2563eb; color: #fff; }
    .sc-editbar:not(.d-none) { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; } .sc-editbar form { margin: 0; }
    tr.sc-click { cursor: pointer; } tr.sc-click:hover td { background: #f5f8ff; }
    .sc-edit .dropdown-item { font-weight: 600; padding: 9px 16px; }
    .sc-edit .dropdown-item i { width: 20px; }

    .sc-kpis { display: grid; grid-template-columns: repeat(auto-fit, minmax(190px, 1fr)); gap: 12px; margin-bottom: 18px; }
    .sc-kpi { background: #fff; border: 1px solid #e8edf3; border-radius: 14px; padding: 14px 16px; display: flex; align-items: center; gap: 12px; }
    .sc-kpi .ic { width: 42px; height: 42px; border-radius: 12px; display: grid; place-items: center; font-size: 21px; }
    .sc-kpi .n { font-size: 22px; font-weight: 800; line-height: 1; }
    .sc-kpi .l { font-size: 12px; color: #74788d; font-weight: 600; margin-top: 4px; }
    .sc-on { font-size: 11px; font-weight: 700; border-radius: 20px; padding: 2px 8px; }
    .sc-on.y { background: #e7f8f0; color: #1f9d63; } .sc-on.n { background: #fdecec; color: #d63939; }

    .sc-bar { background: #fff; border: 1px solid #e8edf3; border-radius: 14px; padding: 10px 12px; display: flex; gap: 8px; flex-wrap: wrap; align-items: center; margin-bottom: 12px; }
    .sc-chip { border: 1.5px solid #e3e8ef; background: #fff; border-radius: 20px; padding: 5px 14px; font-size: 13px; font-weight: 600; color: #475569; cursor: pointer; }
    .sc-chip.active { background: #556ee6; border-color: #556ee6; color: #fff; }
    .sc-search { margin-left: auto; height: 36px; border: 1.5px solid #e3e8ef; border-radius: 10px; padding: 0 12px; font-size: 13px; min-width: 220px; }

    .sc-table { background: #fff; border: 1px solid #e8edf3; border-radius: 14px; overflow-x: auto; margin-bottom: 24px; }
    .sc-table table { margin: 0; font-size: 13px; }
    .sc-table th { font-size: 11px; text-transform: uppercase; letter-spacing: .4px; color: #74788d; background: #f8fafc; padding: 12px 14px; white-space: nowrap; border-bottom: 1px solid #e8edf3; }
    .sc-table th i { margin-right: 4px; color: #556ee6; }
    .sc-table td { padding: 12px 14px; vertical-align: top; border-color: #f1f4f8; }
    .sc-who b { display: block; font-size: 14px; color: #0f172a; }
    .sc-who small { color: #74788d; display: block; }
    .sc-role { display: inline-block; margin-top: 4px; font-size: 11px; font-weight: 700; border-radius: 6px; padding: 1px 7px; background: #eef2ff; color: #4338ca; }
    .sc-kind { display: inline-block; font-size: 11px; font-weight: 700; border-radius: 6px; padding: 2px 8px; margin-bottom: 4px; }
    .sc-kind.Instant { background: #fff4e5; color: #c2410c; } .sc-kind.Scheduled { background: #e0f2fe; color: #0369a1; }
    .sc-time { font-weight: 700; color: #0f172a; }
    .sc-data { min-width: 280px; }
    .sc-who { min-width: 200px; }
    .sc-data div { padding-left: 14px; position: relative; margin-bottom: 2px; white-space: normal; word-break: normal; }
    .sc-data div.sc-period { padding-left: 0; }
    .sc-data div.sc-period:before { display: none; }
    .sc-data div:before { content: ''; position: absolute; left: 2px; top: 7px; width: 6px; height: 6px; border-radius: 50%; background: #34c38f; }
    .sc-period { font-size: 12px; color: #74788d; margin-top: 4px; }
    .sc-ch { display: inline-flex; align-items: center; gap: 5px; font-weight: 700; font-size: 12px; border-radius: 20px; padding: 4px 10px; white-space: nowrap; }
    .sc-ch.mail { background: #eef1fd; color: #3b4fd8; } .sc-ch.sms { background: #e7f8f0; color: #1f9d63; }
    .sc-empty { padding: 36px; text-align: center; color: #74788d; }

    .am-section { font-size: 15px; font-weight: 700; margin: 6px 0 12px; display: flex; align-items: center; gap: 8px; }
    .am-section i { color: #556ee6; }
    .am-flow { display: flex; flex-wrap: wrap; align-items: stretch; gap: 0; }
    .am-step { flex: 1 1 180px; background: #fff; border: 1px solid rgba(0,0,0,.07); border-radius: 12px; padding: 14px; text-align: center; }
    .am-step .t { font-weight: 700; font-size: 14px; margin-top: 6px; }
    .am-step .s { font-size: 12.5px; color: #74788d; }
    .am-arrow { display: grid; place-items: center; font-size: 22px; color: #adb5bd; padding: 0 6px; }
    @media (max-width: 767px) { .am-arrow { width: 100%; transform: rotate(90deg); padding: 4px 0; } .sc-search { margin-left: 0; width: 100%; } }
</style>

<div class="sc">
<div class="sc-head">
    <div>
        <h4><i class="ri-calendar-schedule-line"></i> {{ $isPlan ? 'Schedule' : 'Schedule · What actually goes' }}</h4>
        <p>{{ $isPlan ? 'Planned: who should get which message, when, at what time, which data, and by Mail or SMS.' : 'Live from the Mail and SMS settings: what goes out right now.' }}</p>
    </div>
    @if($canEdit)
    <div class="d-flex gap-2 sc-edit">
        <button type="button" class="btn" id="scEditToggle"><i class="ri-edit-2-line me-1"></i> <span>Edit</span></button>
    </div>
    @endif
</div>

<div class="sc-kpis">
    <div class="sc-kpi"><div class="ic" style="background:#eef1fd;color:#3b4fd8"><i class="ri-mail-line"></i></div>
        <div><div class="n">{{ $stats['mail'] }}</div><div class="l">Mail recipients <span class="sc-on {{ $status['mail'] ? 'y' : 'n' }}">{{ $status['mail'] ? 'ON' : 'OFF' }}</span></div></div></div>
    <div class="sc-kpi"><div class="ic" style="background:#e7f8f0;color:#1f9d63"><i class="ri-message-2-line"></i></div>
        <div><div class="n">{{ $stats['sms'] }}</div><div class="l">SMS recipients <span class="sc-on {{ $status['sms'] ? 'y' : 'n' }}">{{ $status['sms'] ? 'ON' : 'OFF' }}</span></div></div></div>
    <div class="sc-kpi"><div class="ic" style="background:#fff4e5;color:#c2410c"><i class="ri-flashlight-line"></i></div>
        <div><div class="n">{{ $stats['instant'] }}</div><div class="l">Instant (as alert comes)</div></div></div>
    <div class="sc-kpi"><div class="ic" style="background:#e0f2fe;color:#0369a1"><i class="ri-time-line"></i></div>
        <div><div class="n">{{ $stats['scheduled'] }}</div><div class="l">Scheduled reports</div></div></div>
</div>

@if(session('success'))<div class="alert alert-success py-2">{{ session('success') }}</div>@endif
@if(session('error'))<div class="alert alert-danger py-2">{{ session('error') }}</div>@endif
@if($errors->any())<div class="alert alert-danger py-2">{{ $errors->first() }}</div>@endif

@if($canEdit)
<div class="sc-editbar d-none mb-3" id="scEditBar">
    <button type="button" class="btn btn-primary btn-sm" onclick="{{ $canPlan ? 'scOpen()' : 'waOpen()' }}"><i class="ri-add-line"></i> Add row</button>
    @if($canAct)
    <form method="POST" action="{{ route('alert-mails.actual.apply-plan') }}" class="d-inline"
          onsubmit="return confirm('Apply every Schedule row to the real Mail / SMS recipients?\n\nUsers of each role become recipients and get that data added. Real mails / SMS will go as per these settings.')">@csrf
        <button class="btn btn-outline-primary btn-sm"><i class="ri-download-2-line"></i> Apply from Schedule</button>
    </form>
    @endif
    @if($canPlan && !$rows)
    <form method="POST" action="{{ route('schedule-plan.copy') }}" class="d-inline">@csrf
        <button class="btn btn-outline-secondary btn-sm"><i class="ri-file-copy-line"></i> Fill from what actually goes</button>
    </form>
    @endif
    @if($canAct)
    <form method="POST" action="{{ route('alert-mails.actual.clear-many') }}" class="d-inline-flex gap-2 m-0" id="scBulkForm"
          onsubmit="return confirm('Remove the selected rows? Those recipients stop getting that data.')">@csrf
        <span id="scBulkInputs" class="d-none"></span>
        <button type="button" class="btn btn-outline-secondary btn-sm" id="scSelAll" onclick="scSelectAll()"><i class="ri-checkbox-multiple-line"></i> <span>Select all</span></button>
        <button class="btn btn-outline-danger btn-sm" id="scBulkBtn" disabled><i class="ri-delete-bin-line"></i> Remove selected (<span id="scBulkN">0</span>)</button>
    </form>
    @endif
    <span class="text-muted small ms-2">Click a row to change it.</span>
</div>
@endif

<div class="sc-bar">
    <span class="sc-chip active" data-f="all">All</span>
    <span class="sc-chip" data-f="mail"><i class="ri-mail-line"></i> Mail</span>
    <span class="sc-chip" data-f="sms"><i class="ri-message-2-line"></i> SMS</span>
    <span class="sc-chip" data-f="Instant">Instant</span>
    <span class="sc-chip" data-f="Scheduled">Scheduled</span>
    <input type="search" class="sc-search" id="scSearch" placeholder="Search name, warehouse, data...">
</div>

<div class="sc-table table-responsive">
    <table class="table table-hover">
        <thead><tr>
            <th><i class="ri-user-line"></i>Who gets it</th>
            <th><i class="ri-calendar-line"></i>When</th>
            <th><i class="ri-time-line"></i>What time</th>
            <th><i class="ri-file-list-3-line"></i>Which data</th>
            <th><i class="ri-send-plane-line"></i>By</th>
            @if($canAct)<th class="sc-ed d-none" style="width:1%"><input type="checkbox" class="form-check-input" id="scCheckAll" title="Select all"></th>@endif
            @if($canEdit)<th class="sc-ed d-none"></th>@endif
        </tr></thead>
        <tbody id="scRows">
        @forelse($rows as $r)
            <tr data-ch="{{ $r['channel'] }}" data-kind="{{ $r['kind'] }}"
                @if($canPlan) class="sc-click" title="Click to edit" onclick='if (!event.target.closest("button, form, a")) scOpen({{ $r['id'] }}, @json($r['raw']))'
                @elseif($canAct && !empty($r['edit'])) class="sc-click" title="Click to edit" onclick='if (!event.target.closest("button, form, a")) waOpen(@json($r['edit']))' @endif>
                @if($canAct)<td class="sc-ed d-none">@if(!empty($r['edit']) && (($r['channel'] === 'mail' && $editMail) || ($r['channel'] === 'sms' && $editSms)))<input type="checkbox" class="form-check-input sc-pick" value="{{ $r['edit']['target'] }}|{{ $r['edit']['kind'] }}">@endif</td>@endif
                <td class="sc-who">
                    <b>{{ $r['who'] }}</b>@if($r['contact'] !== '')<small>{{ $r['contact'] }}</small>@endif
                    @if($r['role'] !== '')<span class="sc-role">{{ $r['role'] }}</span>@endif
                    @if($r['where'] !== '')<small class="mt-1">{{ $r['where'] }}</small>@endif
                </td>
                <td><span class="sc-kind {{ $r['kind'] }}">{{ $r['kind'] }}</span><div>{{ $r['when'] }}</div></td>
                <td class="sc-time">{{ $r['time'] !== '' ? $r['time'] : ($r['kind'] === 'Instant' ? 'Any time' : '—') }}</td>
                <td class="sc-data">@foreach($r['data'] as $d)<div>{{ $d }}</div>@endforeach<div class="sc-period ps-0">Data: {{ $r['period'] }}</div></td>
                <td>
                    @if(in_array($r['channel'], ['mail', 'both'], true))<span class="sc-ch mail mb-1"><i class="ri-mail-line"></i>Mail</span>@endif
                    @if(in_array($r['channel'], ['sms', 'both'], true))<span class="sc-ch sms"><i class="ri-message-2-line"></i>SMS</span>@endif
                </td>
                @if($canAct)
                <td class="sc-ed d-none text-nowrap">
                    @if(($r['channel'] === 'mail' && $editMail) || ($r['channel'] === 'sms' && $editSms))
                    <button type="button" class="btn btn-sm btn-light" title="Edit" onclick='waOpen(@json($r['edit']))'><i class="ri-pencil-line"></i></button>
                    <form method="POST" action="{{ route('alert-mails.actual.clear') }}" class="d-inline" onsubmit="return confirm('Stop sending this to {{ addslashes($r['who']) }}?')">@csrf
                        <input type="hidden" name="target" value="{{ $r['edit']['target'] }}"><input type="hidden" name="kind" value="{{ $r['edit']['kind'] }}">
                        <button class="btn btn-sm btn-light text-danger" title="Delete"><i class="ri-delete-bin-line"></i></button></form>
                    @endif
                </td>
                @endif
                @if($canPlan)
                <td class="sc-ed d-none text-nowrap">
                    <button type="button" class="btn btn-sm btn-light" title="Edit" onclick='scOpen({{ $r['id'] }}, @json($r['raw']))'><i class="ri-pencil-line"></i></button>
                    <form method="POST" action="{{ route('schedule-plan.destroy', $r['id']) }}" class="d-inline" onsubmit="return confirm('Delete this row?')">@csrf @method('DELETE')
                        <button class="btn btn-sm btn-light text-danger" title="Delete"><i class="ri-delete-bin-line"></i></button></form>
                </td>
                @endif
            </tr>
        @empty
            <tr><td colspan="7" class="sc-empty"><i class="ri-inbox-line fs-2 d-block"></i>
                @if($isPlan) Nothing planned yet.@if($canPlan) Click <b>Edit</b>, then <b>Add row</b> or <b>Fill from what actually goes</b>.@endif
                @else Nothing goes out yet.@if($canAct) Click <b>Edit</b>, then <b>Add row</b>.@endif @endif</td></tr>
        @endforelse
        <tr id="scNone" class="d-none"><td colspan="7" class="sc-empty">Nothing matches this filter.</td></tr>
        </tbody>
    </table>
</div>



</div>

@if($canPlan)
<div class="modal fade" id="scModal" tabindex="-1">
  <div class="modal-dialog modal-lg modal-dialog-centered">
    <form method="POST" class="modal-content" id="scForm" data-store="{{ route('schedule-plan.store') }}" data-update="{{ url('/alert-mails/plan') }}">
      @csrf
      <div class="modal-header"><h5 class="modal-title" id="scModalTitle">Add row</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body">
        <div class="row g-3">
          <div class="col-md-8"><label class="form-label fw-semibold">Who gets it *</label><select name="who" class="form-select" required>
                <option value="">Select role</option>
                @foreach($roleOptions ?? [] as $ro)<option value="{{ $ro }}">{{ $ro }}</option>@endforeach
            </select></div>
          <div class="col-md-4"><label class="form-label fw-semibold">Type *</label>
            <select name="kind" class="form-select" id="scKind">@foreach(\App\Models\SchedulePlan::KINDS as $k)<option>{{ $k }}</option>@endforeach</select></div>
          <input type="hidden" name="when_text"><input type="hidden" name="time_text">
          <div class="col-md-6 sc-sched"><label class="form-label fw-semibold">When</label>
            <select class="form-select" id="scWhenMode">
              <option value="daily">Every day</option><option value="week">Selected week days</option><option value="month">Selected dates of the month</option>
            </select>
            <div class="d-flex flex-wrap gap-2 pt-2 d-none" id="scWeek">
              @foreach(['Mon','Tue','Wed','Thu','Fri','Sat','Sun'] as $d)
              <label class="form-check form-check-inline me-1 mb-0"><input class="form-check-input sc-wd" type="checkbox" value="{{ $d }}"> <span class="small">{{ $d }}</span></label>
              @endforeach
            </div>
            <div class="pt-2 d-none" id="scMonth">
              <div class="sc-dates">@for($i = 1; $i <= 31; $i++)<label><input type="checkbox" class="sc-md" value="{{ $i }}"><span>{{ $i }}</span></label>@endfor</div>
            </div></div>
          <div class="col-md-6 sc-sched"><label class="form-label fw-semibold">What time</label>
            <div id="scTimes"></div>
            <button type="button" class="btn btn-sm btn-outline-primary mt-1" onclick="scAddTime()"><i class="ri-add-line"></i> Add time</button></div>
          <div class="col-md-8"><label class="form-label fw-semibold">Which data *</label>
            @foreach(\App\Models\SchedulePlan::DATA as $kind => $items)
            <div class="sc-items border rounded p-2" data-kind="{{ $kind }}">
                @foreach($items as $item => $fixed)
                <label class="d-flex align-items-start gap-2 py-1 mb-0" style="cursor:pointer">
                    <input type="checkbox" class="form-check-input mt-1 sc-item" name="items[]" value="{{ $item }}" data-fixed="{{ $fixed }}">
                    <span>{{ $item }}@if($fixed !== 'That alert only')<small class="text-muted d-block">{{ $fixed ?? 'Period: you choose' }}</small>@endif</span>
                </label>
                @endforeach
            </div>
            @endforeach
          </div>
          <div class="col-md-4">
            <label class="form-label fw-semibold">Data period</label>
            <select name="period" class="form-select mb-1 d-none" id="scPeriod">@foreach(\App\Models\SchedulePlan::REPORT_PERIODS as $p)<option>{{ $p }}</option>@endforeach</select>
            <div class="row g-2 mb-1 d-none" id="scCustom">
                <div class="col-6"><label class="small text-muted mb-0">From</label><input type="time" name="custom_from" class="form-control form-control-sm"></div>
                <div class="col-6"><label class="small text-muted mb-0">To</label><input type="time" name="custom_to" class="form-control form-control-sm"></div>
            </div>
            <div class="form-control-plaintext small text-muted pt-0 mb-3" id="scPeriodText">Select data first</div>
            <label class="form-label fw-semibold">By *</label>
            <select name="channel" class="form-select">@foreach(\App\Models\SchedulePlan::CHANNELS as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select>
          </div>
        </div>
      </div>
      <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary"><i class="ri-save-line"></i> Save</button></div>
    </form>
  </div>
</div>
@endif

@if($canAct)
@php
    $waData = [
        'mail' => ['Instant' => \App\Http\Controllers\ScheduleController::MAIL_INSTANT, 'Scheduled' => \App\Http\Controllers\ScheduleController::MAIL_REPORTS],
        'sms'  => ['Instant' => \App\Http\Controllers\ScheduleController::SMS_DATA],
    ];
@endphp
<div class="modal fade" id="waModal" tabindex="-1">
  <div class="modal-dialog modal-lg modal-dialog-centered">
    <form method="POST" action="{{ route('alert-mails.actual.save') }}" class="modal-content" id="waForm">
      @csrf
      <div class="modal-header"><h5 class="modal-title" id="waTitle">Add row</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body">
        <div class="row g-3">
          <div class="col-md-4"><label class="form-label fw-semibold">By *</label>
            <select class="form-select" id="waBy" name="channel">
              @if($editMail)<option value="mail">Mail</option>@endif
              @if($editSms)<option value="sms">SMS</option>@endif
            </select></div>
          <div class="col-md-8"><label class="form-label fw-semibold">Who gets it *</label>
            <input type="hidden" name="target" id="waTarget">
            <select name="who" class="form-select" id="waWho" required>
              <option value="">Select role</option>
              @foreach($roles as $rk => $rl)<option value="role:{{ $rk }}">{{ $rl }}</option>@endforeach
              <option value="other">Other (type name, e-mail, phone)</option>
            </select>
            <div class="form-control bg-light d-none" id="waWhoFixed"></div>
            <div class="form-text" id="waWhoHint">Role: goes to every user of that role, on the e-mail / mobile saved on their account.</div></div>
          <div class="col-12 d-none" id="waUsersBox">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-1">
              <label class="form-label fw-semibold mb-0">Users * <span class="text-muted fw-normal small" id="waUsersCount"></span></label>
              <div class="d-flex gap-2">
                <input type="search" class="form-control form-control-sm" id="waUsersFilter" placeholder="Search user" style="max-width:180px">
                <button type="button" class="btn btn-sm btn-outline-primary text-nowrap" onclick="waUsersAll(true)">Select all</button>
                <button type="button" class="btn btn-sm btn-light" onclick="waUsersAll(false)">Clear</button>
              </div>
            </div>
            <div class="border rounded p-2" id="waUsers" style="max-height:200px;overflow:auto"></div>
          </div>
          <div class="col-md-4 wa-other"><label class="form-label fw-semibold">Name</label><input name="name" class="form-control" placeholder="e.g. Shift supervisor"></div>
          <div class="col-md-4 wa-other wa-other-mail"><label class="form-label fw-semibold">E-mail *</label><input type="email" name="email" class="form-control" placeholder="name@example.com"></div>
          <div class="col-md-4 wa-other wa-other-sms"><label class="form-label fw-semibold">Phone *</label><input name="phone" class="form-control" placeholder="10 digit mobile" maxlength="14"></div>
          <div class="col-md-4"><label class="form-label fw-semibold">Type *</label>
            <select name="kind" class="form-select" id="waKind"><option>Instant</option><option>Scheduled</option></select></div>
          <div class="col-md-8 wa-sched"><label class="form-label fw-semibold">When (days) *</label>
            <div class="d-flex flex-wrap gap-2 pt-1">
              @foreach(\App\Models\AlertMailRecipient::DAYS as $n => $d)
              <label class="form-check form-check-inline me-1 mb-0"><input class="form-check-input wa-day" type="checkbox" name="days[]" value="{{ $n }}"> <span class="small">{{ $d }}</span></label>
              @endforeach
            </div>
            <input name="month_dates" class="form-control form-control-sm mt-2" id="waMonth" placeholder="Or dates of the month, e.g. 7, 14, 21, 28 (replaces the days)">
            </div>
          <div class="col-md-6 wa-sched"><label class="form-label fw-semibold">What time</label>
            <input name="send_times" class="form-control" placeholder="09:30, 17:00 (blank = default)">
            <div class="form-text">24 hour HH:MM, comma separated.</div></div>
          <div class="col-md-6 wa-sched wa-period">
            <label class="form-label fw-semibold">Data period <span class="text-muted fw-normal small">(Alert Report)</span></label>
            <select name="report_period" class="form-select" id="waPeriod">@foreach($periods as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select>
            <div class="row g-2 mt-1 d-none" id="waCustom">
              <div class="col-6"><input type="time" name="report_from" class="form-control form-control-sm"></div>
              <div class="col-6"><input type="time" name="report_to" class="form-control form-control-sm"></div>
            </div></div>
          <div class="col-12"><label class="form-label fw-semibold">Which data *</label>
            @foreach($waData as $ch => $kinds)
              @foreach($kinds as $kind => $items)
              <div class="wa-items border rounded p-2" data-ch="{{ $ch }}" data-kind="{{ $kind }}">
                @foreach($items as $key => $label)
                <label class="d-flex align-items-start gap-2 py-1 mb-0" style="cursor:pointer">
                  <input type="checkbox" class="form-check-input mt-1 wa-item" name="items[]" value="{{ $key }}"> <span>{{ $label }}</span>
                </label>
                @endforeach
              </div>
              @endforeach
            @endforeach
            <div class="form-text" id="waSmsNote">SMS go instantly, inside the send hours set on the SMS page (Sender).</div>
          </div>
        </div>
      </div>
      <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary"><i class="ri-save-line"></i> Save</button></div>
    </form>
  </div>
</div>
@endif

<script>
@if($canAct)
const WA_TARGETS = @json($targets);
const WA_USERS = @json($roleUsers);
function waUsersCount() {
    const all = document.querySelectorAll('#waUsers .wa-user'), on = document.querySelectorAll('#waUsers .wa-user:checked');
    document.getElementById('waUsersCount').textContent = `· ${on.length} / ${all.length} selected`;
}
function waUsersAll(on) {
    document.querySelectorAll('#waUsers label').forEach(l => { if (!l.classList.contains('d-none')) l.querySelector('input').checked = on; });
    waUsersCount();
}
function waUsers() {
    const v = document.getElementById('waWho').value, edit = !!document.getElementById('waTarget').value;
    const role = !edit && v.startsWith('role:') ? v.slice(5) : null, by = document.getElementById('waBy').value;
    document.getElementById('waUsersBox').classList.toggle('d-none', !role);
    const box = document.getElementById('waUsers');
    box.innerHTML = '';
    (role ? (WA_USERS[role] || []) : []).forEach(u => {
        const contact = by === 'sms' ? (u.mobile || 'no mobile') : (u.email || 'no e-mail');
        const l = document.createElement('label');
        l.className = 'd-flex align-items-center gap-2 py-1 mb-0'; l.style.cursor = 'pointer';
        l.innerHTML = `<input type="checkbox" class="form-check-input wa-user" name="user_ids[]" checked><span></span><span class="small text-muted ms-auto"></span>`;
        l.querySelector('input').value = u.id;
        l.children[1].textContent = u.name; l.children[2].textContent = contact;
        box.appendChild(l);
    });
    if (role && !box.children.length) box.innerHTML = '<div class="small text-muted">No users in this role.</div>';
    document.getElementById('waUsersFilter').value = '';
    waUsersCount();
}
document.addEventListener('change', e => { if (e.target.classList && e.target.classList.contains('wa-user')) waUsersCount(); });
function waSync() {
    const by = document.getElementById('waBy').value, kindSel = document.getElementById('waKind');
    if (by === 'sms') kindSel.value = 'Instant';
    [...kindSel.options].forEach(o => o.disabled = by === 'sms' && o.value === 'Scheduled');
    const kind = kindSel.value;
    document.querySelectorAll('.wa-sched').forEach(e => e.classList.toggle('d-none', kind !== 'Scheduled'));
    document.querySelectorAll('.wa-sched input, .wa-sched select').forEach(e => e.disabled = kind !== 'Scheduled');
    document.querySelectorAll('.wa-items').forEach(box => {
        const on = box.dataset.ch === by && box.dataset.kind === kind;
        box.classList.toggle('d-none', !on);
        box.querySelectorAll('.wa-item').forEach(c => { c.disabled = !on; if (!on) c.checked = false; });
    });
    document.getElementById('waSmsNote').classList.toggle('d-none', by !== 'sms');
    document.getElementById('waCustom').classList.toggle('d-none', document.getElementById('waPeriod').value !== 'custom');
}
function waWho() {
    const edit = !!document.getElementById('waTarget').value, by = document.getElementById('waBy').value;
    const other = !edit && document.getElementById('waWho').value === 'other';
    document.getElementById('waWho').classList.toggle('d-none', edit);
    document.getElementById('waWho').disabled = edit;
    document.getElementById('waWhoFixed').classList.toggle('d-none', !edit);
    document.getElementById('waWhoHint').classList.toggle('d-none', edit);
    document.querySelectorAll('.wa-other').forEach(e => e.classList.toggle('d-none', !other));
    document.querySelectorAll('.wa-other input').forEach(e => { e.disabled = !other; e.required = false; });
    if (other) document.querySelector(by === 'sms' ? '.wa-other-sms input' : '.wa-other-mail input').required = true;
}
function waOpen(e) {
    const f = document.getElementById('waForm');
    f.reset();
    document.getElementById('waTitle').textContent = e ? 'Edit row' : 'Add row';
    const by = e ? e.target.split(':')[0] : document.getElementById('waBy').value;
    document.getElementById('waBy').value = by;
    document.getElementById('waBy').disabled = !!e;
    document.getElementById('waTarget').value = e ? e.target : '';
    const t = e ? (WA_TARGETS[by] || []).find(x => x.id === e.target) : null;
    document.getElementById('waWhoFixed').textContent = e && e.label ? e.label : (t ? t.label : '');
    waWho(); waUsers();
    document.getElementById('waKind').value = e ? e.kind : 'Instant';
    waSync();
    f.querySelectorAll('.wa-day').forEach(c => c.checked = e && e.days ? e.days.includes(+c.value) : true);
    if (e) {
        f.querySelectorAll('.wa-item').forEach(c => c.checked = (e.items || []).includes(c.value));
        if (e.kind === 'Scheduled') {
            f.elements.send_times.value = e.times || '';
            f.elements.month_dates.value = (e.month_dates || []).join(', ');
            f.elements.report_period.value = e.period || '';
            f.elements.report_from.value = e.from || ''; f.elements.report_to.value = e.to || '';
        }
    }
    waSync();
    if (e) f.querySelectorAll('.wa-item').forEach(c => { if (!c.disabled) c.checked = (e.items || []).includes(c.value); });
    bootstrap.Modal.getOrCreateInstance(document.getElementById('waModal')).show();
}
document.getElementById('waBy').addEventListener('change', function () { waWho(); waSync(); });
document.getElementById('waWho').addEventListener('change', () => { waWho(); waUsers(); });
document.getElementById('waBy').addEventListener('change', waUsers);
document.getElementById('waUsersFilter').addEventListener('input', function () {
    const q = this.value.trim().toLowerCase();
    document.querySelectorAll('#waUsers label').forEach(l => l.classList.toggle('d-none', q && !l.textContent.toLowerCase().includes(q)));
});
document.getElementById('waKind').addEventListener('change', waSync);
document.getElementById('waPeriod').addEventListener('change', waSync);
document.getElementById('waForm').addEventListener('submit', function (ev) {
    if (!document.getElementById('waUsersBox').classList.contains('d-none') && !this.querySelector('.wa-user:checked')) { ev.preventDefault(); alert('Select at least one user.'); return; }
    if (!this.querySelector('.wa-item:checked')) { ev.preventDefault(); alert('Select at least one data item.'); }
});
function scSelectAll() {
    const boxes = [...document.querySelectorAll('#scRows tr:not(.d-none) .sc-pick')];
    const on = boxes.some(c => !c.checked);
    boxes.forEach(c => c.checked = on);
    const all = document.getElementById('scCheckAll'); if (all) all.checked = on;
    scBulk();
}
function scBulk() {
    const picked = [...document.querySelectorAll('.sc-pick:checked')];
    document.getElementById('scBulkN').textContent = picked.length;
    document.getElementById('scBulkBtn').disabled = !picked.length;
    const vis = [...document.querySelectorAll('#scRows tr:not(.d-none) .sc-pick')];
    document.querySelector('#scSelAll span').textContent = vis.length && vis.every(c => c.checked) ? 'Clear selection' : 'Select all';
    const box = document.getElementById('scBulkInputs'); box.innerHTML = '';
    picked.forEach(c => { const i = document.createElement('input'); i.type = 'hidden'; i.name = 'rows[]'; i.value = c.value; box.appendChild(i); });
}
document.addEventListener('change', e => {
    if (e.target.id === 'scCheckAll') document.querySelectorAll('#scRows tr:not(.d-none) .sc-pick').forEach(c => c.checked = e.target.checked);
    if (e.target.id === 'scCheckAll' || (e.target.classList && e.target.classList.contains('sc-pick'))) scBulk();
});
// ticking a box must not open the row's edit modal
document.addEventListener('click', e => { if (e.target.classList && e.target.classList.contains('sc-pick')) e.stopPropagation(); }, true);
@endif
@if($canEdit)
(function () {
    const t = document.getElementById('scEditToggle');
    let on = {{ $errors->any() || session('success') || session('error') ? 'true' : 'false' }};
    const set = () => {
        document.getElementById('scEditBar').classList.toggle('d-none', !on);
        document.querySelectorAll('.sc-ed').forEach(e => e.classList.toggle('d-none', !on));
        if (!on) { document.querySelectorAll('.sc-pick, #scCheckAll').forEach(c => c.checked = false); if (typeof scBulk === 'function') scBulk(); }
        t.querySelector('span').textContent = on ? 'Done' : 'Edit';
    };
    t.addEventListener('click', () => { on = !on; set(); });
    set();
})();
@endif
@if($canPlan)
const scOrd = n => n + ((n % 100 >= 11 && n % 100 <= 13) ? 'th' : ({1: 'st', 2: 'nd', 3: 'rd'}[n % 10] || 'th'));
function scAddTime(v) {
    const row = document.createElement('div');
    row.className = 'd-flex gap-2 mb-1';
    row.innerHTML = '<input type="time" class="form-control sc-t"><button type="button" class="btn btn-light text-danger" title="Remove"><i class="ri-close-line"></i></button>';
    row.querySelector('input').value = v || '';
    row.querySelector('button').onclick = () => row.remove();
    document.getElementById('scTimes').appendChild(row);
}
function scWhenUi() {
    const m = document.getElementById('scWhenMode').value;
    document.getElementById('scWeek').classList.toggle('d-none', m !== 'week');
    document.getElementById('scMonth').classList.toggle('d-none', m !== 'month');
}
// pickers -> the stored text ("Mon, Wed" / "7th, 14th of every month" / "10:00 AM, 03:00 PM")
function scCompose() {
    const f = document.getElementById('scForm'), m = document.getElementById('scWhenMode').value;
    let when = 'Every day';
    if (m === 'week') when = [...f.querySelectorAll('.sc-wd:checked')].map(c => c.value).join(', ');
    if (m === 'month') { const d = [...f.querySelectorAll('.sc-md:checked')].map(c => scOrd(+c.value)); when = d.length ? d.join(', ') + ' of every month' : ''; }
    const times = [...f.querySelectorAll('.sc-t')].map(i => i.value).filter(Boolean).sort().map(t => {
        let [h, mi] = t.split(':').map(Number); const ap = h >= 12 ? 'PM' : 'AM'; h = h % 12 || 12;
        return String(h).padStart(2, '0') + ':' + String(mi).padStart(2, '0') + ' ' + ap;
    });
    f.elements.when_text.value = when;
    f.elements.time_text.value = [...new Set(times)].join(', ');
}
// stored text -> pickers
function scParse(when, time) {
    const f = document.getElementById('scForm'), w = String(when || '');
    f.querySelectorAll('.sc-wd, .sc-md').forEach(c => c.checked = false);
    let mode = 'daily';
    if (/month/i.test(w)) { mode = 'month'; (w.match(/\d+/g) || []).forEach(n => { const c = f.querySelector('.sc-md[value="' + (+n) + '"]'); if (c) c.checked = true; }); }
    else if (/\b(mon|tue|wed|thu|fri|sat|sun)/i.test(w) && !/every day/i.test(w)) { mode = 'week'; f.querySelectorAll('.sc-wd').forEach(c => c.checked = new RegExp('\\b' + c.value, 'i').test(w)); }
    document.getElementById('scWhenMode').value = mode;
    scWhenUi();
    document.getElementById('scTimes').innerHTML = '';
    (String(time || '').match(/\d{1,2}:\d{2}\s*(AM|PM)?/gi) || []).forEach(t => {
        const m = t.match(/(\d{1,2}):(\d{2})\s*(AM|PM)?/i); let h = +m[1]; const ap = (m[3] || '').toUpperCase();
        if (ap === 'PM' && h < 12) h += 12; if (ap === 'AM' && h === 12) h = 0;
        scAddTime(String(h).padStart(2, '0') + ':' + m[2]);
    });
    if (!document.querySelector('#scTimes .sc-t')) scAddTime('10:00');
}
document.addEventListener('DOMContentLoaded', () => {
    document.getElementById('scWhenMode').addEventListener('change', scWhenUi);
    document.getElementById('scForm').addEventListener('submit', function (ev) {
        if (document.getElementById('scKind').value === 'Instant') { this.elements.when_text.value = ''; this.elements.time_text.value = ''; return; }
        scCompose();
        if (!this.elements.when_text.value) { ev.preventDefault(); alert('Select at least one day / date.'); }
        else if (!this.elements.time_text.value) { ev.preventDefault(); alert('Add at least one time.'); }
    });
});
function scOpen(id, d) {
    const f = document.getElementById('scForm');
    f.reset();
    f.action = id ? f.dataset.update + '/' + id : f.dataset.store;
    document.getElementById('scModalTitle').textContent = id ? 'Edit row' : 'Add row';
    f.querySelectorAll('.sc-item').forEach(c => c.checked = false);
    if (d) {
        const lines = String(d.data || '').split(/\r?\n/);
        f.querySelectorAll('.sc-item').forEach(c => c.checked = lines.includes(c.value));
        const p = document.getElementById('scPeriod');
        const per = String(d.period || '');
        const m = per.match(/Custom: (\d\d):(\d\d) (AM|PM) to (\d\d):(\d\d) (AM|PM)/);
        const h24 = (h, mi, ap) => String((+h % 12) + (ap === 'PM' ? 12 : 0)).padStart(2, '0') + ':' + mi;
        if (m) {
            p.value = 'Custom';
            f.elements.custom_from.value = h24(m[1], m[2], m[3]);
            f.elements.custom_to.value = h24(m[4], m[5], m[6]);
        } else {
            const hit = [...p.options].find(o => o.value !== 'Custom' && per.includes(o.value));
            if (hit) p.value = hit.value;
        }
    }
    if (d) Object.entries(d).filter(([k]) => !['data', 'period'].includes(k)).forEach(([k, v]) => {
        const el = f.elements[k];
        if (!el) return;
        // an older value that is not a role any more stays selectable
        if (el.tagName === 'SELECT' && v && ![...el.options].some(o => o.value === v)) el.add(new Option(v, v));
        el.value = v ?? '';
    });
    scParse(d ? d.when_text : '', d ? d.time_text : '');
    scKind();
    bootstrap.Modal.getOrCreateInstance(document.getElementById('scModal')).show();
}
// Instant: goes as soon as the alert comes, so no When / What time.
function scKind() {
    const kind = document.getElementById('scKind').value;
    document.querySelectorAll('.sc-sched').forEach(e => e.classList.toggle('d-none', kind === 'Instant'));
    // only this type's data; the other type's ticks are cleared
    document.querySelectorAll('.sc-items').forEach(box => {
        const on = box.dataset.kind === kind;
        box.classList.toggle('d-none', !on);
        box.querySelectorAll('.sc-item').forEach(c => { c.disabled = !on; if (!on) c.checked = false; });
    });
    scPeriod();
}
// Which data decides the data period: fixed for most, a choice for the Alert Report.
function scPeriod() {
    const ticked = [...document.querySelectorAll('.sc-item:checked')];
    const choose = ticked.some(c => !c.dataset.fixed);
    const sel = document.getElementById('scPeriod');
    sel.classList.toggle('d-none', !choose); sel.disabled = !choose;
    const custom = choose && sel.value === 'Custom';
    document.getElementById('scCustom').classList.toggle('d-none', !custom);
    document.querySelectorAll('#scCustom input').forEach(i => { i.disabled = !custom; i.required = custom; });
    const fixed = [...new Set(ticked.filter(c => c.dataset.fixed).map(c => c.dataset.fixed))];
    document.getElementById('scPeriodText').textContent = ticked.length ? (fixed.join(' · ') || '') : 'Select data first';
}
document.getElementById('scKind').addEventListener('change', scKind);
document.querySelectorAll('.sc-item').forEach(c => c.addEventListener('change', scPeriod));
document.getElementById('scPeriod').addEventListener('change', scPeriod);
@endif
(function () {
    let f = 'all';
    const rows = [...document.querySelectorAll('#scRows tr[data-ch]')];
    const q = document.getElementById('scSearch');
    function apply() {
        const t = q.value.trim().toLowerCase(); let shown = 0;
        rows.forEach(r => {
            const ok = (f === 'all' || r.dataset.ch === f || r.dataset.kind === f) && (!t || r.textContent.toLowerCase().includes(t));
            r.classList.toggle('d-none', !ok); shown += ok ? 1 : 0;
        });
        document.getElementById('scNone').classList.toggle('d-none', shown > 0 || rows.length === 0);
    }
    document.querySelectorAll('.sc-chip').forEach(c => c.addEventListener('click', () => {
        document.querySelectorAll('.sc-chip').forEach(x => x.classList.remove('active'));
        c.classList.add('active'); f = c.dataset.f; apply();
    }));
    q.addEventListener('input', apply);
})();
</script>
@endsection
