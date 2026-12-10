@extends('layout.master')

@section('title', 'Alert Mail Schedule')

@section('content')
@php
    $people = [
        'WM' => ['Warehouse Manager', '#34c38f'],
        'RM' => ['Regional Manager',  '#f1b44c'],
        'RO' => ['Regional Office',   '#50a5f1'],
        'CO' => ['Corporate Office',  '#f46a6a'],
    ];

    $modules = [
        [
            'name' => 'Device & Sensor Connectivity', 'icon' => 'ri-wifi-off-line', 'color' => '#74788d',
            'levels' => [['Device / sensor offline', '#74788d']],
            'dashboard' => 'Real time',
            'mail' => 'Instantly when a device or sensor goes offline + daily summary at 10:00 AM & 3:00 PM',
            'to' => ['WM'],
            'escalate' => 'To RM if open after 24 hours',
            'why' => 'WM knows right away when a device or sensor drops, and gets a daily list of everything still offline.',
        ],
        [
            'name' => 'Phosphine (PH3)', 'icon' => 'ri-flask-line', 'color' => '#6f42c1',
            'levels' => [['Severe 0.3 – 0.75 ppm', '#f1b44c'], ['Critical 0.75+ ppm', '#f46a6a']],
            'dashboard' => 'Every 5 minutes',
            'mail' => 'One combined mail at 10:00 AM & 3:00 PM (2 mails / day)',
            'to' => ['WM'],
            'escalate' => 'To RM if open after 24 hours',
            'why' => 'All severe and critical readings in one mail, instead of a mail every 5 minutes.',
        ],
        [
            'name' => 'Carbon Dioxide (CO2)', 'icon' => 'ri-cloud-line', 'color' => '#50a5f1',
            'levels' => [['Severe 800 – 1700 ppm', '#f1b44c'], ['Critical 1700+ ppm', '#f46a6a']],
            'dashboard' => 'Every 5 minutes',
            'mail' => 'One combined mail at 10:00 AM & 3:00 PM (2 mails / day)',
            'to' => ['WM'],
            'escalate' => 'To RM if open after 24 hours',
            'why' => 'All severe and critical readings in one mail. Ranges raised from 601 – 1500 / 1500+.',
        ],
        [
            'name' => 'Rodent', 'icon' => 'ri-bug-line', 'color' => '#f1b44c',
            'levels' => [['Rodent instance', '#f1b44c']],
            'dashboard' => 'Instant',
            'mail' => 'Instantly, 1 mail per detection',
            'to' => ['WM'],
            'escalate' => 'To RM if open after 24 hours',
            'why' => 'Rodents damage stock, so the WM is told right away and closes it from the dashboard.',
        ],
        [
            'name' => 'Fire & Smoke', 'icon' => 'ri-fire-line', 'color' => '#f46a6a',
            'levels' => [['Fire & smoke instance', '#f46a6a']],
            'dashboard' => 'Instant',
            'mail' => 'Instantly, 1 mail per detection',
            'to' => ['WM'],
            'escalate' => 'To RM if open after 30 minutes',
            'why' => 'Most urgent: WM is told right away; escalated to the RM after just 30 minutes if still open.',
            'urgent' => true,
        ],
    ];
@endphp

<style>
    .am-head { background: linear-gradient(135deg, #556ee6 0%, #34c38f 100%); color: #fff; border-radius: 14px; padding: 22px 24px; margin-bottom: 20px; }
    .am-head h4 { color: #fff; margin: 0 0 4px; }
    .am-head p { margin: 0; opacity: .9; font-size: 14px; }

    .am-section { font-size: 15px; font-weight: 700; margin: 6px 0 12px; display: flex; align-items: center; gap: 8px; }
    .am-section i { color: #556ee6; }

    .am-person { display: flex; align-items: center; gap: 10px; background: #fff; border: 1px solid rgba(0,0,0,.07); border-radius: 12px; padding: 12px 14px; height: 100%; }
    .am-avatar { width: 38px; height: 38px; border-radius: 50%; display: grid; place-items: center; color: #fff; font-weight: 700; font-size: 13px; flex-shrink: 0; }
    .am-person .nm { font-weight: 700; font-size: 14px; }
    .am-person .ds { font-size: 12px; color: #74788d; }

    .am-card { background: #fff; border: 1px solid rgba(0,0,0,.07); border-radius: 14px; height: 100%; overflow: hidden; transition: box-shadow .15s, transform .15s; }
    .am-card:hover { box-shadow: 0 6px 18px rgba(0,0,0,.08); transform: translateY(-2px); }
    .am-card .top { display: flex; align-items: center; gap: 12px; padding: 16px 16px 12px; border-top: 4px solid; }
    .am-card .ic { width: 44px; height: 44px; border-radius: 12px; display: grid; place-items: center; font-size: 22px; }
    .am-card .ttl { font-weight: 700; font-size: 15px; }
    .am-tag { display: inline-block; font-size: 11.5px; font-weight: 600; border-radius: 50px; padding: 2px 9px; margin: 3px 4px 0 0; }
    .am-card .body { padding: 0 16px 16px; }
    .am-row { display: flex; align-items: center; gap: 10px; padding: 8px 0; border-top: 1px dashed rgba(0,0,0,.08); font-size: 13px; }
    .am-row i { font-size: 17px; color: #74788d; width: 20px; text-align: center; }
    .am-row .k { color: #74788d; width: 70px; flex-shrink: 0; }
    .am-row .v { font-weight: 600; }
    .am-why { background: #f8f9fa; border-radius: 8px; padding: 8px 10px; font-size: 12.5px; color: #495057; margin-top: 6px; }

    .am-flow { display: flex; flex-wrap: wrap; align-items: stretch; gap: 0; }
    .am-step { flex: 1 1 180px; background: #fff; border: 1px solid rgba(0,0,0,.07); border-radius: 12px; padding: 14px; text-align: center; }
    .am-step .t { font-weight: 700; font-size: 14px; margin-top: 6px; }
    .am-step .s { font-size: 12.5px; color: #74788d; }
    .am-arrow { display: grid; place-items: center; font-size: 22px; color: #adb5bd; padding: 0 6px; }
    .am-report { display: flex; align-items: center; gap: 12px; background: #fff; border: 1px solid rgba(0,0,0,.07); border-radius: 12px; padding: 14px; height: 100%; }
    .am-report .ic { width: 42px; height: 42px; border-radius: 10px; display: grid; place-items: center; font-size: 20px; background: #f3f6ff; color: #556ee6; }
    @media (max-width: 767px) { .am-arrow { width: 100%; transform: rotate(90deg); padding: 4px 0; } }
</style>

{{-- Header --}}
<div class="am-head">
    <h4><i class="ri-mail-send-line"></i> Alert Mail Schedule</h4>
    <p>Which alert e-mails go out, when, how many, and who receives them.</p>
</div>

{{-- Who gets mails --}}
<div class="am-section"><i class="ri-team-line"></i> Who receives mails</div>
<div class="row g-3 mb-4">
    @foreach ([
        ['WM', 'Instant: offline, fire, smoke, rodent · Daily: 10 AM & 3 PM · closes alerts within 24 h'],
        ['RM', 'Open alerts after 24 h · Fire & Smoke after 30 min'],
        ['RO', 'Weekly compiled report'],
        ['CO', 'Fortnightly compiled report'],
    ] as [$code, $desc])
        <div class="col-6 col-xl-3">
            <div class="am-person">
                <div class="am-avatar" style="background: {{ $people[$code][1] }}">{{ $code }}</div>
                <div><div class="nm">{{ $people[$code][0] }}</div><div class="ds">{{ $desc }}</div></div>
            </div>
        </div>
    @endforeach
</div>

{{-- Module cards --}}
<div class="am-section"><i class="ri-mail-line"></i> Mails by module</div>
<div class="row g-3 mb-4">
    @foreach ($modules as $m)
        <div class="col-md-6 col-xl-4">
            <div class="am-card">
                <div class="top" style="border-top-color: {{ $m['color'] }}">
                    <div class="ic" style="background: {{ $m['color'] }}1a; color: {{ $m['color'] }}"><i class="{{ $m['icon'] }}"></i></div>
                    <div>
                        <div class="ttl">{{ $m['name'] }}</div>
                        @foreach ($m['levels'] as [$label, $c])
                            <span class="am-tag" style="background: {{ $c }}1f; color: {{ $c }}">{{ $label }}</span>
                        @endforeach
                    </div>
                </div>
                <div class="body">
                    <div class="am-row"><i class="ri-dashboard-line"></i><span class="k">Dashboard</span><span class="v">{{ $m['dashboard'] }}</span></div>
                    <div class="am-row"><i class="ri-mail-line"></i><span class="k">Mail</span><span class="v">{{ $m['mail'] }}</span></div>
                    <div class="am-row"><i class="ri-arrow-up-circle-line"></i><span class="k">Not closed</span>
                        <span class="v {{ !empty($m['urgent']) ? 'text-danger' : '' }}">{{ $m['escalate'] }}</span></div>
                    <div class="am-row"><i class="ri-user-received-2-line"></i><span class="k">Sent to</span>
                        <span class="v">
                            @foreach ($m['to'] as $t)
                                <span class="am-tag" style="background: {{ $people[$t][1] }}; color:#fff">{{ $t }}</span> {{ $people[$t][0] }}
                            @endforeach
                        </span>
                    </div>
                    <div class="am-why"><i class="ri-information-line"></i> {{ $m['why'] }}</div>
                </div>
            </div>
        </div>
    @endforeach
</div>

{{-- If not closed --}}
<div class="am-section"><i class="ri-arrow-up-circle-line"></i> If an alert is not closed</div>
<div class="am-flow mb-4">
    <div class="am-step">
        <i class="ri-notification-3-line fs-3 text-danger"></i>
        <div class="t">Alert raised</div>
        <div class="s">Shows on the dashboard; instant mail to WM for offline, fire, smoke &amp; rodent</div>
    </div>
    <div class="am-arrow"><i class="ri-arrow-right-line"></i></div>
    <div class="am-step">
        <i class="ri-user-star-line fs-3 text-success"></i>
        <div class="t">Warehouse Manager</div>
        <div class="s">Closes the alert within 24 hours</div>
    </div>
    <div class="am-arrow"><i class="ri-arrow-right-line"></i></div>
    <div class="am-step">
        <i class="ri-user-shared-line fs-3 text-warning"></i>
        <div class="t">Regional Manager</div>
        <div class="s">Gets a mail if still open after <b>24 hours</b><br>Fire &amp; Smoke: after <b>30 minutes</b></div>
    </div>
</div>

{{-- Summary reports --}}
<div class="am-section"><i class="ri-file-chart-line"></i> Summary reports</div>
<div class="row g-3">
    <div class="col-md-6">
        <div class="am-report">
            <div class="ic"><i class="ri-calendar-line"></i></div>
            <div><div class="fw-bold">Weekly report → Regional Office</div><div class="small text-muted">All alerts of the week and how they were closed.</div></div>
        </div>
    </div>
    <div class="col-md-6">
        <div class="am-report">
            <div class="ic"><i class="ri-calendar-2-line"></i></div>
            <div><div class="fw-bold">Fortnightly report → Corporate Office</div><div class="small text-muted">All alerts of the period and how they were closed.</div></div>
        </div>
    </div>
</div>
@endsection
