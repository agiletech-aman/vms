<?php

namespace App\Http\Controllers;

use App\Models\AlertMailRecipient;
use App\Models\AlertMailSetting;
use App\Models\SmsRecipient;
use App\Models\SchedulePlan;
use App\Models\SmsSetting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Schedule page (sidebar): the planned messages, edited on the page (schedule_plans).
 * /alert-mails/actual (not in the sidebar): what actually goes now, read live from the
 * Mail and SMS settings. Both use the same view and columns.
 */
class ScheduleController extends Controller
{
    /** Mail instant data => recipient flag. */
    public const MAIL_INSTANT = [
        'camera' => 'Fire / Smoke / Rodent alert (with photo)',
        'gas'    => 'CO2 / PH3 severe & critical alerts',
        'face'   => 'Unknown face (FRS, with photo)',
        'device' => 'NVR / BTS / Workstation offline',
    ];
    /** Mail scheduled data => recipient flag. */
    public const MAIL_REPORTS = [
        'report'     => 'Alert Report (Excel: Fire, Smoke, Rodent, CO2, PH3, Unknown faces)',
        'offline'    => 'Device Offline Report',
        'escalation' => 'Escalation Report (alerts open 24+ hours)',
    ];
    /** SMS data => SMS type. */
    public const SMS_DATA = [
        'fire' => 'Fire alert', 'smoke' => 'Smoke alert', 'rodent' => 'Rodent alert',
        'device_offline' => 'Device offline (NVR / BTS / Workstation / CO2 & PH3 sensor)',
        'unknown_face' => 'Unknown face (FRS)',
    ];

    /** Planned schedule ("what should go"). */
    public function index()
    {
        $rows = SchedulePlan::orderBy('sort')->orderBy('id')->get()->map(fn (SchedulePlan $p) => [
            'id' => $p->id, 'channel' => $p->channel, 'who' => $p->who, 'contact' => (string) $p->contact,
            'role' => (string) $p->role, 'where' => (string) $p->place, 'kind' => $p->kind,
            'when' => (string) $p->when_text, 'time' => (string) $p->time_text,
            'data' => $p->dataLines(), 'period' => (string) $p->period, 'raw' => $p->only(['who', 'contact', 'role', 'place', 'kind', 'when_text', 'time_text', 'data', 'period', 'channel']),
        ])->all();

        // "Who gets it" choices: the roles that exist now (Roles & Permissions), shown by their display name.
        $names = ['superadmin' => 'Super Admin', 'admin' => 'Admin', 'warehouse_officer' => 'Warehouse Manager', 'region_officer' => 'Regional Manager', 'user' => 'User'];
        $roleOptions = \Spatie\Permission\Models\Role::orderBy('name')->pluck('name')
            ->map(fn ($n) => $names[$n] ?? ucwords(str_replace('_', ' ', $n)))->unique()->values()->all();

        return view('mail-report.index', $this->pageData($rows) + ['mode' => 'plan', 'roleOptions' => $roleOptions]);
    }

    /** What actually goes now, from the Mail / SMS settings. */
    public function actual()
    {
        $user = auth()->user();
        $label = fn ($r, $contact) => ($r->name ?: $contact) . ($r->name && $contact ? " ({$contact})" : '');

        return view('mail-report.index', $this->pageData($this->actualRows()) + [
            'mode'      => 'actual',
            'editMail'  => $user->can('manage_alert_recipients'),
            'editSms'   => $user->can('send_sms'),
            'targets'   => [
                'mail' => AlertMailRecipient::where('active', true)->orderBy('name')->orderBy('email')->get()
                    ->map(fn ($r) => ['id' => 'mail:' . $r->id, 'label' => $label($r, $r->email)])->values(),
                'sms'  => SmsRecipient::where('active', true)->orderBy('name')->get()
                    ->map(fn ($r) => ['id' => 'sms:' . $r->id, 'label' => $label($r, $r->isAuto() ? 'auto numbers' : $r->maskedPhone())])->values(),
            ],
            'periods'   => AlertMailRecipient::PERIODS,
            'roles'     => \Spatie\Permission\Models\Role::orderBy('name')->pluck('name')
                ->mapWithKeys(fn ($n) => [$n => self::ROLE_NAMES[$n] ?? ucwords(str_replace('_', ' ', $n))])->all(),
            // Users of each role, for the "Users" pick list (one query for all roles).
            'roleUsers' => DB::table('model_has_roles')->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
                ->join('users', 'users.id', '=', 'model_has_roles.model_id')
                ->where('model_has_roles.model_type', \App\Models\User::class)
                ->orderBy('users.name')->get(['roles.name as role', 'users.id', 'users.name', 'users.email', 'users.mobile'])
                ->groupBy('role')->map(fn ($g) => $g->map(fn ($u) => [
                    'id' => $u->id, 'name' => $u->name, 'email' => (string) $u->email,
                    'mobile' => $u->mobile ? '******' . substr(preg_replace('/\D/', '', $u->mobile), -4) : '',
                ])->values())->all(),
        ]);
    }

    /** Role display names (Roles & Permissions). */
    public const ROLE_NAMES = ['superadmin' => 'Super Admin', 'admin' => 'Admin', 'warehouse_officer' => 'Warehouse Manager', 'region_officer' => 'Regional Manager', 'user' => 'User'];

    /**
     * Actual page: a row = what a recipient gets (instant or scheduled); saved on the recipient.
     * Edit: "target" = the existing recipient. Add: "who" = role:<name> (every user of that role,
     * by their own e-mail / mobile) or "other" (name + e-mail / phone typed here).
     */
    public function saveActual(Request $request)
    {
        if (!$request->filled('target')) {
            return $this->addActual($request);
        }
        [$channel, $r, $kind] = $this->actualTarget($request);
        $error = $this->applyItems($channel, $r, $kind, $request);

        return $error ? back()->with('error', $error) : back()->with('success', 'Saved: ' . ($r->name ?: ($r->email ?? 'recipient')) . '.');
    }

    private function addActual(Request $request)
    {
        $request->validate([
            'who'     => ['required', 'regex:/^(role:[\w\- ]+|other)$/'],
            'channel' => 'required|in:mail,sms',
            'kind'    => 'required|in:Instant,Scheduled',
            'name'    => 'nullable|string|max:255',
            'email'   => 'nullable|email|max:255',
            'phone'   => 'nullable|string|max:20',
            'user_ids'   => 'nullable|array',
            'user_ids.*' => 'integer',
        ]);
        $channel = $request->input('channel');
        abort_unless(auth()->user()->can($channel === 'mail' ? 'manage_alert_recipients' : 'send_sms'), 403);
        $kind = $channel === 'sms' ? 'Instant' : $request->input('kind');

        $people = [];   // [name, email, mobile, scope, warehouse_ids, region_names]
        if ($request->input('who') === 'other') {
            $phone = substr(preg_replace('/\D/', '', (string) $request->input('phone')), -10);
            if ($channel === 'mail' && !$request->filled('email')) {
                return back()->withInput()->with('error', 'Enter the e-mail.');
            }
            if ($channel === 'sms' && !preg_match('/^[6-9]\d{9}$/', $phone)) {
                return back()->withInput()->with('error', 'Enter a valid 10 digit mobile number.');
            }
            $people[] = [$request->input('name'), strtolower((string) $request->input('email')), $phone, AlertMailRecipient::SCOPE_ALL, null, null];
        } else {
            $role = substr($request->input('who'), 5);
            abort_unless(\Spatie\Permission\Models\Role::where('name', $role)->exists(), 422);
            $regions = DB::table('regions')->pluck('name', 'id');
            $ids = array_map('intval', (array) $request->input('user_ids', []));
            if ($ids === []) {
                return back()->withInput()->with('error', 'Select at least one user.');
            }
            foreach (\App\Models\User::role($role)->whereIn('id', $ids)->get(['id', 'name', 'email', 'mobile', 'warehouse_id', 'region_id']) as $u) {
                $scope = match (true) {
                    $role === 'warehouse_officer' && $u->warehouse_id => AlertMailRecipient::SCOPE_WAREHOUSE,
                    $role === 'region_officer' && isset($regions[$u->region_id]) => AlertMailRecipient::SCOPE_REGION,
                    default => AlertMailRecipient::SCOPE_ALL,
                };
                $people[] = [$u->name, strtolower((string) $u->email), substr(preg_replace('/\D/', '', (string) $u->mobile), -10), $scope,
                    $scope === AlertMailRecipient::SCOPE_WAREHOUSE ? [(int) $u->warehouse_id] : null,
                    $scope === AlertMailRecipient::SCOPE_REGION ? [$regions[$u->region_id]] : null];
            }
        }

        $done = 0;
        $skipped = 0;
        foreach ($people as [$name, $email, $phone, $scope, $whIds, $regionNames]) {
            $place = ['scope' => $scope, 'warehouse_ids' => $whIds, 'region_names' => $regionNames];
            if ($channel === 'mail') {
                if (!filter_var($email, FILTER_VALIDATE_EMAIL)) { $skipped++; continue; }
                $r = AlertMailRecipient::where('email', $email)->first()
                    ?? AlertMailRecipient::create(['email' => $email, 'name' => $name ?: null, 'active' => true]
                        + array_fill_keys(array_keys(self::MAIL_INSTANT + self::MAIL_REPORTS), false) + $place);
            } else {
                if (!preg_match('/^[6-9]\d{9}$/', $phone)) { $skipped++; continue; }
                $r = SmsRecipient::where('phone', $phone)->first()
                    ?? SmsRecipient::create(['phone' => $phone, 'name' => $name ?: $phone, 'active' => true, 'sms_types' => []] + $place);
            }
            $error = $this->applyItems($channel, $r, $kind, $request);
            if ($error) {
                return back()->withInput()->with('error', $error);
            }
            $done++;
        }

        if ($done === 0) {
            return back()->withInput()->with('error', 'No one to send to: no user of this role has a valid ' . ($channel === 'mail' ? 'e-mail.' : 'mobile number.'));
        }

        return back()->with('success', "Saved for {$done} recipient(s)." . ($skipped ? " {$skipped} skipped (no " . ($channel === 'mail' ? 'e-mail' : 'mobile') . ').' : ''));
    }

    /** Puts the chosen data (and schedule) on one recipient. @return string|null error */
    private function applyItems(string $channel, $r, string $kind, Request $request): ?string
    {
        $items = (array) $request->input('items', []);
        if ($channel === 'sms') {
            $types = array_values(array_intersect(array_keys(self::SMS_DATA), $items));
            if ($types === []) {
                return 'Select at least one data item.';
            }
            $r->update(['sms_types' => $types, 'sms_instant' => true]);

            return null;
        }
        $set = $kind === 'Instant' ? self::MAIL_INSTANT : self::MAIL_REPORTS;
        $flags = array_intersect(array_keys($set), $items);
        if ($flags === []) {
            return 'Select at least one data item.';
        }
        $values = array_map(fn ($k) => in_array($k, $flags, true), array_combine(array_keys($set), array_keys($set)));
        if ($kind === 'Scheduled') {
            $schedule = AlertMailController::scheduleFrom($request);
            if (is_string($schedule)) {
                return $schedule;
            }
            $values = $schedule + $values;
        }
        $r->update($values);

        return null;
    }

    /** Actual page: removes a row = that recipient stops getting it. */
    public function clearActual(Request $request)
    {
        [$channel, $r, $kind] = $this->actualTarget($request);
        $keys = $channel === 'sms' ? null : array_keys($kind === 'Instant' ? self::MAIL_INSTANT : self::MAIL_REPORTS);
        $r->update($channel === 'sms' ? ['sms_types' => []] : array_fill_keys($keys, false));

        return back()->with('success', 'Removed: ' . ($r->name ?: ($r->email ?? 'recipient')) . ' no longer gets it.');
    }

    /** @return array{0: string, 1: AlertMailRecipient|SmsRecipient, 2: string} */
    private function actualTarget(Request $request): array
    {
        $request->validate(['target' => ['required', 'regex:/^(mail|sms):\d+$/'], 'kind' => 'required|in:Instant,Scheduled']);
        [$channel, $id] = explode(':', $request->input('target'));
        abort_unless(auth()->user()->can($channel === 'mail' ? 'manage_alert_recipients' : 'send_sms'), 403);
        $r = $channel === 'mail' ? AlertMailRecipient::findOrFail($id) : SmsRecipient::findOrFail($id);

        return [$channel, $r, $channel === 'sms' ? 'Instant' : $request->input('kind')];
    }

    public function store(Request $request)
    {
        SchedulePlan::create($this->validated($request) + ['sort' => (int) SchedulePlan::max('sort') + 1]);

        return back()->with('success', 'Schedule row added.');
    }

    public function update(Request $request, SchedulePlan $plan)
    {
        $plan->update($this->validated($request));

        return back()->with('success', 'Schedule row updated.');
    }

    public function destroy(SchedulePlan $plan)
    {
        $plan->delete();

        return back()->with('success', 'Schedule row deleted.');
    }

    /** Fills the plan with what actually goes now (only when the plan is empty). */
    public function copyActual()
    {
        if (SchedulePlan::exists()) {
            return back()->with('error', 'The plan already has rows.');
        }
        foreach ($this->actualRows() as $i => $r) {
            SchedulePlan::create([
                'who' => $r['who'], 'contact' => $r['contact'], 'role' => $r['role'], 'place' => $r['where'],
                'kind' => $r['kind'], 'when_text' => $r['when'], 'time_text' => $r['time'],
                'data' => implode("\n", $r['data']), 'period' => $r['period'], 'channel' => $r['channel'], 'sort' => $i + 1,
            ]);
        }

        return back()->with('success', 'Plan filled from what actually goes now.');
    }

    private function validated(Request $request): array
    {
        $kind = $request->input('kind');
        $data = $request->validate([
            'who'       => 'required|string|max:150',
            'kind'      => 'required|in:' . implode(',', SchedulePlan::KINDS),
            'when_text' => 'nullable|string|max:150',
            'time_text' => 'nullable|string|max:150',
            'items'     => 'required|array|min:1',
            'items.*'   => [\Illuminate\Validation\Rule::in(array_keys(SchedulePlan::DATA[$kind] ?? []))],
            'period'    => ['nullable', \Illuminate\Validation\Rule::in(SchedulePlan::REPORT_PERIODS)],
            'channel'   => 'required|in:' . implode(',', array_keys(SchedulePlan::CHANNELS)),
            'custom_from' => 'nullable|required_if:period,Custom|date_format:H:i',
            'custom_to'   => 'nullable|required_if:period,Custom|date_format:H:i',
        ], ['items.required' => 'Select at least one data item.', 'custom_from.required_if' => 'Choose the custom From time.', 'custom_to.required_if' => 'Choose the custom To time.']);

        // Custom: "Custom: 08:00 AM to 06:00 PM"
        if (($data['period'] ?? null) === 'Custom') {
            $f = fn ($t) => \Carbon\Carbon::createFromFormat('H:i', $t)->format('h:i A');
            $data['period'] = 'Custom: ' . $f($data['custom_from']) . ' to ' . $f($data['custom_to']);
        }
        unset($data['custom_from'], $data['custom_to']);

        // Which data decides the data period.
        $data['data']   = implode("\n", $data['items']);
        $data['period'] = SchedulePlan::periodFor($kind, $data['items'], $data['period'] ?? null);
        unset($data['items']);
        if ($kind === 'Instant') { // sent as the alert comes: no day / time
            $data['when_text'] = 'As soon as the alert comes';
            $data['time_text'] = null;
        }

        return $data;
    }

    private function pageData(array $rows): array
    {
        $c = collect($rows);
        return [
            'rows'  => $rows,
            'stats' => [
                'mail'      => $c->whereIn('channel', ['mail', 'both'])->count(),
                'sms'       => $c->whereIn('channel', ['sms', 'both'])->count(),
                'scheduled' => $c->where('kind', 'Scheduled')->count(),
                'instant'   => $c->where('kind', 'Instant')->count(),
            ],
            'status' => [
                'mail' => (bool) (($m = AlertMailSetting::current())->enabled && $m->isConfigured()),
                'sms'  => SmsSetting::alertsOn(),
            ],
        ];
    }

    public function actualRows(): array
    {
        $sms  = SmsSetting::current();
        $mailRecipients = AlertMailRecipient::where('active', true)->orderBy('name')->orderBy('email')->get();
        $smsRecipients  = SmsRecipient::where('active', true)->orderBy('name')->get();

        // One lookup for every warehouse name the recipients use (no query per recipient).
        $whIds = $mailRecipients->concat($smsRecipients)->flatMap(fn ($r) => (array) ($r->warehouse_ids ?? []))->unique()->values();
        $whNames = $whIds->isEmpty() ? collect() : DB::table('warehouses')->whereIn('id', $whIds)->pluck('warehouse', 'id');
        $place = function ($r) use ($whNames) {
            if ($r->scope === AlertMailRecipient::SCOPE_REGION) {
                return ['Regional Manager', 'Region: ' . (implode(', ', $r->region_names ?? []) ?: '-')];
            }
            if ($r->scope === AlertMailRecipient::SCOPE_WAREHOUSE) {
                $n = collect($r->warehouse_ids ?? [])->map(fn ($id) => $whNames[$id] ?? null)->filter()->values();
                return ['Warehouse Manager', 'Warehouse: ' . ($n->count() > 3 ? $n->take(3)->implode(', ') . ' +' . ($n->count() - 3) . ' more' : ($n->implode(', ') ?: '-'))];
            }
            return ['All data', 'All warehouses'];
        };
        $days = function (array $d) {
            return count($d) === 7 ? 'Every day' : implode(', ', array_map(fn ($x) => AlertMailRecipient::DAYS[$x], $d));
        };
        $hm = fn ($t) => \Carbon\Carbon::createFromFormat('H:i', $t)->format('h:i A');

        $rows = [];

        // ── Mail ──
        $instantWhat = self::MAIL_INSTANT;
        foreach ($mailRecipients as $r) {
            [$role, $where] = $place($r);
            $instant = array_values(array_filter($instantWhat, fn ($k) => (bool) $r->$k, ARRAY_FILTER_USE_KEY));
            if ($instant) {
                $rows[] = [
                    'channel' => 'mail', 'who' => $r->name ?: $r->email, 'contact' => $r->email, 'role' => $role, 'where' => $where,
                    'kind' => 'Instant', 'when' => 'As soon as the alert comes', 'time' => 'Within 1 minute, any time',
                    'data' => $instant, 'period' => 'That alert only',
                    'edit' => ['target' => 'mail:' . $r->id, 'kind' => 'Instant', 'items' => array_keys(array_filter($instantWhat, fn ($k) => (bool) $r->$k, ARRAY_FILTER_USE_KEY))],
                ];
            }
            $reports = array_values(array_filter([
                $r->report ? 'Alert Report (Excel: ' . implode(', ', $r->reportSheets()) . ')' : null,
                $r->offline ? 'Device Offline Report (' . implode(', ', AlertMailSetting::OFFLINE_TYPES) . ')' : null,
                $r->escalation ? 'Escalation Report (alerts open 24+ hours)' : null,
            ]));
            if ($reports) {
                $rows[] = [
                    'channel' => 'mail', 'who' => $r->name ?: $r->email, 'contact' => $r->email, 'role' => $role, 'where' => $where,
                    'kind' => 'Scheduled', 'when' => $days($r->days()), 'time' => implode(', ', array_map($hm, $r->reportTimes())) ?: '-',
                    'data' => $reports, 'period' => $r->report ? ucfirst($r->periodText()) : 'Live status at send time',
                    'edit' => ['target' => 'mail:' . $r->id, 'kind' => 'Scheduled',
                        'items' => array_keys(array_filter(self::MAIL_REPORTS, fn ($k) => (bool) $r->$k, ARRAY_FILTER_USE_KEY)),
                        'days' => $r->days(), 'times' => implode(', ', $r->report_times ?? []),
                        'period' => (string) $r->report_period, 'from' => $r->report_from, 'to' => $r->report_to],
                ];
            }
        }

        // ── SMS ──
        $smsWhat = self::SMS_DATA;
        foreach ($smsRecipients as $r) {
            [$role, $where] = $place($r);
            $types = $r->types();
            if (!$types) {
                continue;
            }
            $windows = collect($types)->map(fn ($t) => $sms->windowText($t))->unique();
            $rows[] = [
                'channel' => 'sms', 'who' => $r->name ?: 'SMS recipient',
                'contact' => $r->isAuto() ? 'Auto: manager mobile numbers' : $r->maskedPhone(),
                'role' => $role, 'where' => $where,
                'kind' => 'Instant', 'when' => 'As soon as the alert comes',
                'time' => $windows->count() === 1 ? $windows->first()
                    : collect($types)->map(fn ($t) => ($smsWhat[$t] ?? $t) . ': ' . $sms->windowText($t))->implode(' · '),
                'data' => array_values(array_map(fn ($t) => $smsWhat[$t] ?? $t, $types)), 'period' => 'That alert only',
                'edit' => ['target' => 'sms:' . $r->id, 'kind' => 'Instant', 'items' => $types],
            ];
        }

        return $rows;
    }
}
