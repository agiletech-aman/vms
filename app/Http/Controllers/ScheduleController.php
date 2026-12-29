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

        return view('mail-report.index', $this->pageData($this->groupedRows()) + [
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
        $targets = $this->actualTargets($request);
        try {
            DB::transaction(function () use ($targets, $request) {
                foreach ($targets as [$channel, $r, $kind]) {
                    if ($error = $this->applyItems($channel, $r, $kind, $request)) {
                        throw new \RuntimeException($error);
                    }
                }
            });
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Saved for ' . count($targets) . ' recipient(s).');
    }

    private function addActual(Request $request)
    {
        [$done, $skipped, $error] = $this->addCore($request);
        if ($error) {
            return back()->withInput()->with('error', $error);
        }
        $channel = $request->input('channel');

        return back()->with('success', "Saved for {$done} recipient(s)." . ($skipped ? " {$skipped} skipped (no " . ($channel === 'mail' ? 'e-mail' : 'mobile') . ').' : ''));
    }

    /** @return array{0: int, 1: int, 2: ?string} done, skipped, error */
    private function addCore(Request $request, bool $merge = false): array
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
                return [0, 0, 'Enter the e-mail.'];
            }
            if ($channel === 'sms' && !preg_match('/^[6-9]\d{9}$/', $phone)) {
                return [0, 0, 'Enter a valid 10 digit mobile number.'];
            }
            $people[] = [$request->input('name'), strtolower((string) $request->input('email')), $phone, AlertMailRecipient::SCOPE_ALL, null, null];
        } else {
            $role = substr($request->input('who'), 5);
            abort_unless(\Spatie\Permission\Models\Role::where('name', $role)->exists(), 422);
            $regions = DB::table('regions')->pluck('name', 'id');
            $ids = array_map('intval', (array) $request->input('user_ids', []));
            if ($ids === []) {
                return [0, 0, 'Select at least one user.'];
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
            $error = $this->applyItems($channel, $r, $kind, $request, $merge);
            if ($error) {
                return [$done, $skipped, $error];
            }
            $done++;
        }

        if ($done === 0) {
            return [0, $skipped, 'No one to send to: no user of this role has a valid ' . ($channel === 'mail' ? 'e-mail.' : 'mobile number.')];
        }

        return [$done, $skipped, null];
    }

    /**
     * Actual page: "Apply from Schedule". Every plan row is put on the real recipients:
     * all users of its role (by their own e-mail / mobile), data added to what they already get.
     * Rows that cannot be expressed in the Mail / SMS settings are listed back, not guessed.
     */
    public function applyPlan()
    {
        $user = auth()->user();
        $roleByName = [];
        foreach (\Spatie\Permission\Models\Role::pluck('name') as $n) {
            $roleByName[strtolower(self::ROLE_NAMES[$n] ?? ucwords(str_replace('_', ' ', $n)))] = $n;
            $roleByName[strtolower($n)] = $n;
        }
        $done = 0;
        $notes = [];
        DB::transaction(function () use ($user, $roleByName, &$done, &$notes) {
            foreach (SchedulePlan::orderBy('sort')->orderBy('id')->get() as $p) {
                $label = "{$p->who} ({$p->kind}" . ($p->when_text ? ", {$p->when_text}" : '') . ')';
                $role = $roleByName[strtolower(trim($p->who))] ?? null;
                if (!$role) {
                    $notes[] = "{$label}: no role with this name";
                    continue;
                }
                $monthDates = [];
                if (stripos((string) $p->when_text, 'month') !== false) {
                    preg_match_all('/\d{1,2}/', (string) $p->when_text, $mm);
                    $monthDates = array_values(array_filter(array_map('intval', $mm[0]), fn ($d) => $d >= 1 && $d <= 31));
                }
                $days = $monthDates ? array_keys(AlertMailRecipient::DAYS) : $this->planDays((string) $p->when_text);
                if ($p->kind === 'Scheduled' && $days === null) {
                    $notes[] = "{$label}: could not read the days";
                    continue;
                }
                $times = $this->planTimes((string) $p->time_text);
                [$period, $from, $to] = $this->planPeriod((string) $p->period);
                $userIds = \App\Models\User::role($role)->pluck('id')->all();

                foreach ($p->channel === 'both' ? ['mail', 'sms'] : [$p->channel] as $ch) {
                    if (!$user->can($ch === 'mail' ? 'manage_alert_recipients' : 'send_sms')) {
                        $notes[] = "{$label} by " . strtoupper($ch) . ': no permission';
                        continue;
                    }
                    if ($ch === 'sms' && $p->kind === 'Scheduled') {
                        $notes[] = "{$label}: SMS has no scheduled reports";
                        continue;
                    }
                    $items = $this->planItems($ch, $p->kind, $p->dataLines());
                    if ($items === []) {
                        $notes[] = "{$label} by " . strtoupper($ch) . ': none of its data can go by ' . strtoupper($ch);
                        continue;
                    }
                    $req = new Request([
                        'who' => 'role:' . $role, 'channel' => $ch, 'kind' => $p->kind, 'items' => $items, 'user_ids' => $userIds,
                        'days' => $days ?? array_keys(AlertMailRecipient::DAYS), 'month_dates' => $monthDates, 'send_times' => implode(', ', $times),
                        'report_period' => $period, 'report_from' => $from, 'report_to' => $to,
                    ]);
                    [$n, , $error] = $userIds ? $this->addCore($req, true) : [0, 0, 'no users in this role'];
                    if ($error) {
                        $notes[] = "{$label} by " . strtoupper($ch) . ": {$error}";
                    }
                    $done += $n;
                }
            }
        });

        $msg = "Applied from Schedule: {$done} recipient update(s).";
        if ($notes) {
            $msg .= ' Not applied: ' . count($notes) . ' row(s).';
        }

        return back()->with($done ? 'success' : 'error', $msg);
    }

    /** @return int[]|null week days; [] = every day; null = cannot be set (monthly dates) */
    private function planDays(string $when): ?array
    {
        $w = strtolower($when);
        if ($w === '' || str_contains($w, 'every day') || str_contains($w, 'daily') || str_contains($w, 'night')) {
            return array_keys(AlertMailRecipient::DAYS);
        }
        $days = [];
        foreach (AlertMailRecipient::DAYS as $n => $d) {
            if (preg_match('/\b' . strtolower($d) . '(\b|[a-z]*day\b)/', $w)) {
                $days[] = $n;
            }
        }

        return $days ?: null;
    }

    /** "10:00 AM, 03:00 PM" -> ["10:00", "15:00"] */
    private function planTimes(string $text): array
    {
        preg_match_all('/(\d{1,2}):(\d{2})\s*(AM|PM)?/i', $text, $m, PREG_SET_ORDER);
        $out = [];
        foreach ($m as [, $h, $i, $ap]) {
            $h = (int) $h;
            $ap = strtoupper($ap ?? '');
            if ($ap === 'PM' && $h < 12) { $h += 12; }
            if ($ap === 'AM' && $h === 12) { $h = 0; }
            $out[] = sprintf('%02d:%s', $h, $i);
        }

        return array_values(array_unique($out));
    }

    /** Plan period text -> [report_period, from, to] */
    private function planPeriod(string $text): array
    {
        $t = strtolower($text);
        if (preg_match('/custom: (\d{1,2}:\d{2}\s*[ap]m) to (\d{1,2}:\d{2}\s*[ap]m)/i', $text, $m)) {
            return ['custom', $this->planTimes($m[1])[0] ?? null, $this->planTimes($m[2])[0] ?? null];
        }
        if (preg_match('/last (\d+) days/', $t, $m)) {
            return [$m[1] === '30' ? '30d' : ($m[1] === '7' ? '7d' : $m[1] . 'd'), null, null];
        }
        foreach (['last 24 hours' => '24h', 'today' => 'today', 'yesterday' => 'yesterday'] as $k => $v) {
            if (str_contains($t, $k)) {
                return [$v, null, null];
            }
        }

        return ['', null, null];
    }

    /** Plan data lines -> recipient flags / SMS types for this channel. */
    private function planItems(string $ch, string $kind, array $lines): array
    {
        $map = $ch === 'sms'
            ? ['fire alert' => 'fire', 'smoke alert' => 'smoke', 'rodent alert' => 'rodent', 'unknown face' => 'unknown_face', 'device offline (' => 'device_offline']
            : ($kind === 'Instant'
                ? ['fire alert' => 'camera', 'smoke alert' => 'camera', 'rodent alert' => 'camera', 'unknown face' => 'face', 'co2 / ph3' => 'gas', 'device offline (' => 'device']
                : ['alert report' => 'report', 'device offline report' => 'offline', 'escalation report' => 'escalation']);
        $items = [];
        foreach ($lines as $l) {
            foreach ($map as $needle => $key) {
                if (str_starts_with(strtolower($l), $needle)) {
                    $items[] = $key;
                }
            }
        }

        return array_values(array_unique($items));
    }

    /** Puts the chosen data (and schedule) on one recipient. @return string|null error */
    private function applyItems(string $channel, $r, string $kind, Request $request, bool $merge = false): ?string
    {
        $items = (array) $request->input('items', []);
        if ($channel === 'sms') {
            $types = array_values(array_intersect(array_keys(self::SMS_DATA), $items));
            if ($types === []) {
                return 'Select at least one data item.';
            }
            if ($merge) {
                $types = array_values(array_unique(array_merge($r->sms_types ?? [], $types)));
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
        if ($merge) {
            $values = array_filter($values); // add to what the recipient already gets
        }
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
        $targets = $this->actualTargets($request);
        DB::transaction(function () use ($targets) {
            foreach ($targets as [$channel, $r, $kind]) {
                $this->clearOne($channel, $r, $kind);
            }
        });

        return back()->with('success', 'Removed: ' . count($targets) . ' recipient(s) no longer get it.');
    }

    /** Actual page: removes the selected rows ("target|kind" each). */
    public function clearActualMany(Request $request)
    {
        $request->validate(['rows' => 'required|array|max:5000', 'rows.*' => ['string', 'regex:/^(mail|sms):\d+(,(mail|sms):\d+)*\|(Instant|Scheduled)$/']]);
        $rows = array_unique($request->input('rows'));
        DB::transaction(function () use ($rows) {
            foreach ($rows as $row) {
                [$target, $kind] = explode('|', $row);
                foreach ($this->actualTargets(new Request(['target' => $target, 'kind' => $kind])) as [$channel, $r, $k]) {
                    $this->clearOne($channel, $r, $k);
                }
            }
        });

        return back()->with('success', 'Removed ' . count($rows) . ' row(s).');
    }

    private function clearOne(string $channel, $r, string $kind): void
    {
        $keys = array_keys($kind === 'Instant' ? self::MAIL_INSTANT : self::MAIL_REPORTS);
        $r->update($channel === 'sms' ? ['sms_types' => []] : array_fill_keys($keys, false));
    }

    /** @return array{0: string, 1: AlertMailRecipient|SmsRecipient, 2: string} */
    /** "mail:1,mail:2" (a grouped row) -> one [channel, recipient, kind] per recipient */
    private function actualTargets(Request $request): array
    {
        $request->validate(['target' => ['required', 'regex:/^(mail|sms):\d+(,(mail|sms):\d+)*$/'], 'kind' => 'required|in:Instant,Scheduled']);
        $out = [];
        foreach (array_unique(explode(',', $request->input('target'))) as $t) {
            $out[] = $this->actualTarget(new Request(['target' => $t, 'kind' => $request->input('kind')]));
        }

        return $out;
    }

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
        foreach ($this->groupedRows() as $i => $r) {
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
                    'kind' => 'Scheduled', 'when' => $r->daysText(), 'time' => implode(', ', array_map($hm, $r->reportTimes())) ?: '-',
                    'data' => $reports, 'period' => $r->report ? ucfirst($r->periodText()) : 'Live status at send time',
                    'edit' => ['target' => 'mail:' . $r->id, 'kind' => 'Scheduled',
                        'items' => array_keys(array_filter(self::MAIL_REPORTS, fn ($k) => (bool) $r->$k, ARRAY_FILTER_USE_KEY)),
                        'days' => $r->days(), 'month_dates' => $r->monthDates(), 'times' => implode(', ', $r->report_times ?? []),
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

    /**
     * Actual page: like the Schedule page, one row per role and setting (not per person).
     * Rows with the same role, type, days, time, data and period are one row; the people
     * behind it are only listed on the Mail / SMS recipient pages.
     */
    public function groupedRows(): array
    {
        $rows = $this->actualRows();
        $roleOf = $this->recipientRoles();
        $groups = [];
        foreach ($rows as $r) {
            [$ch, $id] = explode(':', $r['edit']['target']);
            $role = $roleOf[$ch][(int) $id] ?? ($r['role'] === 'All data' ? 'Other' : $r['role']);
            $key = implode('|', [$r['channel'], $role, $r['kind'], $r['when'], $r['time'], implode(';', $r['data']), $r['period']]);
            $g = &$groups[$key];
            if (!isset($g)) {
                $g = $r + ['n' => 0, 'targets' => [], 'places' => []];
                $g['who'] = $role;
                $g['role'] = '';
            }
            $g['n']++;
            $g['targets'][] = $r['edit']['target'];
            $g['places'][$r['where']] = true;
            unset($g);
        }

        return array_values(array_map(function ($g) {
            $places = array_keys($g['places']);
            $g['contact'] = $g['n'] . ' recipient' . ($g['n'] === 1 ? '' : 's');
            $g['where'] = count($places) === 1 ? $places[0] : (in_array('All warehouses', $places, true) && count($places) === 1 ? 'All warehouses' : 'Own warehouse / region (' . count($places) . ' places)');
            $g['edit']['target'] = implode(',', $g['targets']);
            $g['edit']['label'] = $g['who'] . ' · ' . $g['contact'];
            unset($g['n'], $g['targets'], $g['places']);

            return $g;
        }, $groups));
    }

    /** Role name of each recipient, from the user account with the same e-mail / mobile (two queries). */
    public function recipientRoles(): array
    {
        $users = DB::table('users')->join('model_has_roles', function ($j) {
            $j->on('model_has_roles.model_id', '=', 'users.id')->where('model_has_roles.model_type', \App\Models\User::class);
        })->join('roles', 'roles.id', '=', 'model_has_roles.role_id')->get(['users.email', 'users.mobile', 'roles.name']);
        $label = fn ($n) => self::ROLE_NAMES[$n] ?? ucwords(str_replace('_', ' ', $n));
        $byEmail = $byMobile = [];
        foreach ($users as $u) {
            if ($u->email) { $byEmail[strtolower($u->email)] ??= $label($u->name); }
            $m = substr(preg_replace('/\D/', '', (string) $u->mobile), -10);
            if ($m !== '') { $byMobile[$m] ??= $label($u->name); }
        }
        $out = ['mail' => [], 'sms' => []];
        foreach (AlertMailRecipient::where('active', true)->get(['id', 'email']) as $r) {
            if (isset($byEmail[strtolower($r->email)])) { $out['mail'][$r->id] = $byEmail[strtolower($r->email)]; }
        }
        foreach (SmsRecipient::where('active', true)->get(['id', 'phone', 'scope']) as $r) {
            $m = substr(preg_replace('/\D/', '', (string) $r->phone), -10);
            if ($m !== '' && isset($byMobile[$m])) { $out['sms'][$r->id] = $byMobile[$m]; }
        }

        return $out;
    }
}
