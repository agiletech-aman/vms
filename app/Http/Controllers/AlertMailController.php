<?php

namespace App\Http\Controllers;

use App\Models\AlertMailRecipient;
use App\Models\AlertMailSetting;
use App\Services\AlertMail\AlertMailService;
use App\Services\WarehouseResolverService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Alert Mail module: sender SMTP account + recipients, all stored in the database. */
class AlertMailController extends Controller
{
    public function index()
    {
        return view('admin.alert-mail.index', [
            'settings'   => AlertMailSetting::current(),
            'recipients' => AlertMailRecipient::orderBy('email')->get(),
            'groups'     => AlertMailRecipient::RECEIVES,
            'offlineTypes' => AlertMailSetting::OFFLINE_TYPES,
            'scopes'     => AlertMailRecipient::SCOPES,
            'warehouses' => DB::table('warehouses')->orderBy('warehouse')->get(['id', 'warehouse', 'location']),
            'regions'    => app(\App\Services\RegionResolverService::class)->regions(),
        ]);
    }

    /**
     * "Who gets what, when": every mail the system sends, worked out live from the
     * recipients, their days / times / data period and the instant toggles:
     * scheduled reports (with the exact data window of each upcoming send),
     * instant mails, and a recipient-wise matrix.
     */
    public function whoGetsWhat(Request $request)
    {
        $tz = 'Asia/Kolkata';
        $now = \Carbon\CarbonImmutable::now($tz);
        $settings = AlertMailSetting::current();
        $sendingOn = $settings->enabled && $settings->isConfigured();
        $recipients = AlertMailRecipient::where('active', true)->orderBy('name')->orderBy('email')->get();
        $report = app(\App\Services\AlertMail\AlertReportService::class);
        $scheduled = $this->scheduledCommands();

        // ── Scheduled reports ──────────────────────────────────────────────
        $catalog = [
            'report' => [
                'title' => 'Alert Report', 'icon' => 'ri-file-excel-2-line', 'color' => 'success',
                'what'  => 'Excel, one sheet per type: ' . implode(', ', array_merge(...array_values(AlertMailRecipient::REPORT_SHEETS))) . '. Remarks, status and who closed each alert.',
                'data'  => 'Per recipient: its own data period (see below)',
                'has'   => fn (AlertMailRecipient $r) => $r->reportSheets() !== [],
            ],
            'offline' => [
                'title' => 'Device Offline Report', 'icon' => 'ri-wifi-off-line', 'color' => 'warning',
                'what'  => 'Excel of devices offline at send time: ' . implode(', ', AlertMailSetting::OFFLINE_TYPES) . ' (NVR sheet also lists the offline cameras behind each NVR).',
                'data'  => 'Live status at the moment of sending',
                'has'   => fn (AlertMailRecipient $r) => (bool) $r->offline,
            ],
            'escalation' => [
                'title' => 'Escalation Report', 'icon' => 'ri-alarm-warning-line', 'color' => 'danger',
                'what'  => 'Alerts still open for more than 24 hours, all types.',
                'data'  => 'Everything open 24+ hours at send time',
                'has'   => fn (AlertMailRecipient $r) => (bool) $r->escalation,
            ],
        ];
        foreach ($catalog as $key => &$c) {
            $list = $recipients->filter($c['has']);
            $c['recipients'] = $list;
            $c['times'] = $list->flatMap(fn ($r) => $r->reportTimes())->unique()->sort()->values()->all();
        }
        unset($c);

        // ── Upcoming sends (next 7 days) with the exact data window ────────
        $slots = [];
        for ($d = 0; $d < 7; $d++) {
            $day = $now->startOfDay()->addDays($d);
            foreach ($recipients as $r) {
                if (!$r->sendsOn($day)) {
                    continue;
                }
                foreach ($r->reportTimes() as $t) {
                    $at = $day->setTimeFromTimeString($t);
                    if ($at->lt($now)) {
                        continue;
                    }
                    $kinds = array_keys(array_filter($catalog, fn ($c) => ($c['has'])($r)));
                    if ($kinds === []) {
                        continue;
                    }
                    $window = null;
                    if (in_array('report', $kinds, true)) {
                        [$from, $to] = $report->window($r->reportTimes(), $t, $at);
                        [$from, $to] = $r->reportWindow($from, $to);
                        $window = [$from, $to];
                    }
                    $slots[$at->format('Y-m-d H:i')]['at'] = $at;
                    $slots[$at->format('Y-m-d H:i')]['items'][] = ['r' => $r, 'kinds' => $kinds, 'window' => $window];
                }
            }
        }
        ksort($slots);
        $slots = array_slice($slots, 0, 30, true);

        // ── Instant mails ──────────────────────────────────────────────────
        $instantGroup = ['fire' => 'camera', 'smoke' => 'camera', 'rodent' => 'camera', 'gas' => 'gas', 'face' => 'face',
                         'nvr' => 'device', 'bts' => 'device', 'workstation' => 'device'];
        $instantMeta = [
            'fire'   => ['When a fire detection creates a new alert', 'alerts:sync-camera', 'Within 1 minute of detection'],
            'smoke'  => ['When a smoke detection creates a new alert', 'alerts:sync-camera', 'Within 1 minute of detection'],
            'rodent' => ['When a rodent detection creates a new alert', 'alerts:sync-camera', 'Within 1 minute of detection'],
            'gas'    => ['Digest of all open severe / critical CO2 & PH3 alerts', 'alerts:mail-gas', 'Every 5 minutes until closed'],
            'face'   => ['When FRS reports a new unknown person', 'alerts:mail-unknown-face', 'Within 1 minute'],
            'nvr'    => ['When an NVR goes offline', 'alerts:mail-device-offline', 'Within 1 minute (again if it drops after coming back)'],
            'bts'    => ['When a BTS goes offline', 'alerts:mail-device-offline', 'Within 1 minute (again if it drops after coming back)'],
            'workstation' => ['When a Workstation goes offline', 'alerts:mail-device-offline', 'Within 1 minute (again if it drops after coming back)'],
        ];
        $instant = [];
        foreach (AlertMailSetting::INSTANT_MAILS as $key => $label) {
            [$trigger, $command, $timing] = $instantMeta[$key] ?? ['-', null, '-'];
            $group = $instantGroup[$key] ?? $key;
            $instant[$key] = [
                'label'      => $label,
                'on'         => $settings->instantEnabled($key),
                'trigger'    => $trigger,
                'timing'     => $timing,
                'command'    => $command,
                'scheduled'  => $command === null || in_array($command, $scheduled, true),
                'group'      => AlertMailRecipient::GROUPS[$group] ?? $group,
                'recipients' => $recipients->filter(fn ($r) => (bool) $r->{$group}),
            ];
        }

        // ── Stats ──────────────────────────────────────────────────────────
        $todayEnd = $now->endOfDay();
        $stats = [
            'recipients' => $recipients->count(),
            'today'      => collect($slots)->filter(fn ($s) => $s['at']->lte($todayEnd))->sum(fn ($s) => count($s['items'])),
            'next'       => ($first = collect($slots)->first()) ? $first['at'] : null,
            'instantOn'  => collect($instant)->where('on', true)->count() . ' / ' . count($instant),
        ];
        $nextFor = [];
        foreach ($slots as $s) {
            foreach ($s['items'] as $i) {
                $nextFor[$i['r']->id] ??= $s['at'];
            }
        }

        return view('admin.alert-mail.who', compact('catalog', 'slots', 'instant', 'stats', 'recipients', 'nextFor', 'sendingOn', 'now', 'scheduled') + $this->navData());
    }

    /** artisan commands registered in the Laravel scheduler (app/Console/Kernel.php). */
    private function scheduledCommands(): array
    {
        try {
            $schedule = new \Illuminate\Console\Scheduling\Schedule();
            $kernel = app(\Illuminate\Contracts\Console\Kernel::class);
            (new \ReflectionMethod($kernel, 'schedule'))->invoke($kernel, $schedule);

            return collect($schedule->events())
                ->map(fn ($e) => preg_match('/artisan[\'"]?\s+[\'"]?([\w:-]+)/', (string) $e->command, $m) ? $m[1] : null)
                ->filter()->values()->all();
        } catch (\Throwable) {
            return [];
        }
    }

    private function navData(): array
    {
        $settings = AlertMailSetting::current();

        return [
            'recipientCount' => AlertMailRecipient::count(),
            'isOn'           => $settings->enabled && $settings->isConfigured(),
        ];
    }

    /** Log of every alert mail sent or failed, newest first, with filters. */
    public function logs(Request $request)
    {
        $filters = $request->validate([
            'type'   => ['nullable', Rule::in(array_keys(\App\Models\AlertMailLog::TYPES))],
            'status' => ['nullable', Rule::in(['sent', 'failed'])],
            'email'  => 'nullable|string|max:255',
            'from'   => 'nullable|date',
            'to'     => 'nullable|date',
        ]);
        $tz = 'Asia/Kolkata';
        $utc = fn ($d, $end) => \Carbon\Carbon::parse($d, $tz)->{$end ? 'endOfDay' : 'startOfDay'}()->utc();

        $query = \App\Models\AlertMailLog::query()
            ->when($filters['type'] ?? null, fn ($q, $v) => $q->where('type', $v))
            ->when($filters['status'] ?? null, fn ($q, $v) => $q->where('status', $v))
            ->when($filters['email'] ?? null, fn ($q, $v) => $q->where('recipients', 'like', '%' . addcslashes($v, '%_\\') . '%'))
            ->when($filters['from'] ?? null, fn ($q, $v) => $q->where('created_at', '>=', $utc($v, false)))
            ->when($filters['to'] ?? null, fn ($q, $v) => $q->where('created_at', '<=', $utc($v, true)));

        $today = \App\Models\AlertMailLog::where('created_at', '>=', now($tz)->startOfDay()->utc());
        $stats = [
            'today'  => (clone $today)->where('status', 'sent')->count(),
            'failed' => (clone $today)->where('status', 'failed')->count(),
            'people' => (clone $today)->where('status', 'sent')->sum('recipient_count'),
        ];

        return view('admin.alert-mail.logs', [
            'logs'    => $query->orderByDesc('id')->paginate(50)->withQueryString(),
            'filters' => $filters,
            'stats'   => $stats,
            'types'   => \App\Models\AlertMailLog::TYPES,
        ] + $this->navData());
    }

    public function saveSettings(Request $request)
    {
        $data = $request->validate([
            'host'         => 'required|string|max:255',
            'port'         => 'required|integer|min:1|max:65535',
            'encryption'   => ['nullable', Rule::in(['tls', 'ssl'])],
            'username'     => 'nullable|string|max:255',
            'password'     => 'nullable|string|max:255',
            'from_address' => 'required|email|max:255',
            'from_name'    => 'nullable|string|max:255',
        ]);
        $data['enabled'] = $request->boolean('enabled');

        // A blank password keeps the saved one.
        if (($data['password'] ?? '') === '') {
            unset($data['password']);
        }

        $settings = AlertMailSetting::first() ?? new AlertMailSetting();
        $settings->fill($data)->save();

        return back()->with('success', 'Sender settings saved.');
    }

    /** Times (IST) the alert report and the device offline report go out, and offline device types. */
    public function saveSchedule(Request $request)
    {
        $request->validate([
            'report_times'    => 'nullable|array',
            'report_times.*'  => ['nullable', 'regex:/^([01]?\d|2[0-3]):[0-5]\d$/'],
            'offline_times'   => 'nullable|array',
            'offline_times.*' => ['nullable', 'regex:/^([01]?\d|2[0-3]):[0-5]\d$/'],
            'offline_types'   => 'nullable|array',
            'offline_types.*' => Rule::in(AlertMailSetting::OFFLINE_TYPES),
        ], ['*.regex' => 'Times must be HH:MM.']);

        $settings = AlertMailSetting::first() ?? new AlertMailSetting(['port' => 587, 'encryption' => 'tls']);
        $settings->fill([
            'report_times'  => AlertMailSetting::normalizeTimes($request->input('report_times', [])),
            'offline_times' => AlertMailSetting::normalizeTimes($request->input('offline_times', [])),
            'offline_types' => array_values(array_intersect(AlertMailSetting::OFFLINE_TYPES, $request->input('offline_types', []))),
        ])->save();

        return back()->with('success', 'Mail schedule saved.');
    }

    /** On/off switches for the instant alert mails (fire, smoke, rodent, gas digest, unknown face). */
    public function saveInstant(Request $request)
    {
        $keys = array_keys(AlertMailSetting::INSTANT_MAILS);
        $on = array_values(array_filter($keys, fn ($k) => $request->boolean($k)));

        $settings = AlertMailSetting::first() ?? new AlertMailSetting(['port' => 587, 'encryption' => 'tls']);
        $settings->fill(['instant_mails' => $on])->save();

        return back()->with('success', 'Instant alert mails saved.');
    }

    public function storeRecipients(Request $request)
    {
        if ($request->input('scope') === AlertMailRecipient::SCOPE_WAREHOUSE) {
            return $this->storeWarehouseManagers($request);
        }
        if ($request->input('scope') === AlertMailRecipient::SCOPE_REGION) {
            return $this->storeRegionalManagers($request);
        }

        $request->validate([
            'emails' => 'required|string',
            'name'   => 'nullable|string|max:255',
        ] + self::scopeRules());

        // Several addresses may be pasted at once, separated by comma, semicolon, space or new line.
        $emails = array_unique(array_filter(array_map('trim', preg_split('/[\s,;]+/', strtolower($request->emails)))));
        $invalid = array_filter($emails, fn ($e) => !filter_var($e, FILTER_VALIDATE_EMAIL));
        if ($invalid) {
            return back()->withInput()->withErrors(['emails' => 'Invalid e-mail: ' . implode(', ', $invalid)]);
        }

        $flags = AlertMailRecipient::flagsFrom($request);
        // Days / times from the add form (sent only by the form; other callers keep the default).
        if ($request->has('send_times')) {
            $schedule = self::scheduleFrom($request);
            if (is_string($schedule)) {
                return back()->withInput()->with('error', $schedule);
            }
            $flags += $schedule;
        }

        // Always a new row: the same e-mail may be added again with another schedule or data.
        foreach ($emails as $email) {
            AlertMailRecipient::create(
                ['email' => $email] + $flags + self::scopeData($request) + ['name' => $request->name ?: null, 'active' => true],
            );
        }

        return back()->with('success', count($emails) . ' recipient(s) added.');
    }

    /**
     * "Warehouse Manager": no e-mail is typed. Each chosen warehouse's manager
     * e-mail (warehouse_id_maps.manager_email) becomes a recipient limited to
     * that warehouse; a manager of several chosen warehouses gets them all.
     * Someone already set to "All Data" is left as is.
     */
    private function storeWarehouseManagers(Request $request)
    {
        $request->validate([
            'all_warehouses'  => 'nullable|boolean',
            'warehouse_ids'   => 'required_unless:all_warehouses,1|array',
            'warehouse_ids.*' => 'integer|distinct|exists:warehouses,id',
        ], ['warehouse_ids.required_unless' => 'Select at least one warehouse.']);

        $warehouses = DB::table('warehouses')
            ->when(!$request->boolean('all_warehouses'), fn ($q) => $q->whereIn('id', $request->input('warehouse_ids', [])))
            ->get(['id', 'warehouse']);

        $resolver = app(WarehouseResolverService::class);
        $byEmail = [];
        $missing = [];
        foreach ($warehouses as $wh) {
            $email = strtolower(trim((string) ($resolver->idsForLocalWarehouse((int) $wh->id)['manager_email'] ?? '')));
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $missing[] = $wh->warehouse;
                continue;
            }
            $byEmail[$email]['ids'][] = (int) $wh->id;
            $byEmail[$email]['names'][] = $wh->warehouse;
        }

        $flags = AlertMailRecipient::flagsFrom($request);
        // Days / times from the add form (sent only by the form; other callers keep the default).
        if ($request->has('send_times')) {
            $schedule = self::scheduleFrom($request);
            if (is_string($schedule)) {
                return back()->withInput()->with('error', $schedule);
            }
            $flags += $schedule;
        }

        // Always new rows (one per manager, holding all their chosen warehouses), so the same
        // manager can be added again with another schedule or data.
        $saved = 0;
        foreach ($byEmail as $email => $info) {
            AlertMailRecipient::create($flags + [
                'email'         => $email,
                'name'          => mb_substr(implode(', ', array_unique($info['names'])), 0, 255),
                'scope'         => AlertMailRecipient::SCOPE_WAREHOUSE,
                'warehouse_ids' => array_values(array_unique($info['ids'])),
                'active'        => true,
            ]);
            $saved++;
        }

        $message = "{$saved} warehouse manager(s) added.";
        if ($missing) {
            $shown = array_slice($missing, 0, 10);
            $message .= ' No manager e-mail for ' . count($missing) . ' warehouse(s): ' . implode(', ', $shown)
                . (count($missing) > 10 ? ', …' : '') . '.';
        }

        return back()->with($saved ? 'success' : 'error', $message);
    }

    /**
     * "Regional Manager": no e-mail is typed. Each chosen region's manager e-mail
     * (NMS regions API, the same one the Regional Manager login uses) becomes a
     * recipient that gets every warehouse of that region. Someone already set to
     * "All Data" is left as is.
     */
    private function storeRegionalManagers(Request $request)
    {
        $request->validate([
            'all_regions'    => 'nullable|boolean',
            'region_names'   => 'required_unless:all_regions,1|array',
            'region_names.*' => 'string|distinct',
        ], ['region_names.required_unless' => 'Select at least one region.']);

        $chosen = array_map('strtoupper', $request->input('region_names', []));
        $regions = array_filter(
            app(\App\Services\RegionResolverService::class)->regions(),
            fn ($r) => $request->boolean('all_regions') || in_array(strtoupper($r['region_name']), $chosen, true),
        );

        $byEmail = [];
        $missing = [];
        foreach ($regions as $r) {
            if (!filter_var($r['manager_email'], FILTER_VALIDATE_EMAIL)) {
                $missing[] = $r['region_name'];
                continue;
            }
            $byEmail[$r['manager_email']][] = $r['region_name'];
        }

        $flags = AlertMailRecipient::flagsFrom($request);
        // Days / times from the add form (sent only by the form; other callers keep the default).
        if ($request->has('send_times')) {
            $schedule = self::scheduleFrom($request);
            if (is_string($schedule)) {
                return back()->withInput()->with('error', $schedule);
            }
            $flags += $schedule;
        }

        // Always new rows, so the same manager can be added again with another schedule or data.
        $saved = 0;
        foreach ($byEmail as $email => $names) {
            AlertMailRecipient::create($flags + [
                'email'         => $email,
                'name'          => mb_substr(implode(', ', $names), 0, 255),
                'scope'         => AlertMailRecipient::SCOPE_REGION,
                'warehouse_ids' => null,
                'region_names'  => array_values(array_unique($names)),
                'active'        => true,
            ]);
            $saved++;
        }

        $message = "{$saved} regional manager(s) added.";
        if ($missing) {
            $message .= ' No manager e-mail in NMS for ' . count($missing) . ' region(s): ' . implode(', ', $missing) . '.';
        }

        return back()->with($saved ? 'success' : 'error', $message);
    }

    public function updateRecipient(Request $request, AlertMailRecipient $recipient)
    {
        // The schedule dialog: own days and times; a blank field means "use the default".
        if ($request->has('schedule')) {
            $schedule = self::scheduleFrom($request);
            if (is_string($schedule)) {
                return back()->with('error', $schedule);
            }
            $recipient->update($schedule);

            return back()->with('success', "{$recipient->email} schedule saved: {$recipient->scheduleSummary()}.");
        }

        // The edit dialog sends the recipient type; the switches in the table send the groups.
        if ($request->has('scope')) {
            $request->validate(self::scopeRules());
            $recipient->update(self::scopeData($request));

            return back()->with('success', "{$recipient->email} updated.");
        }

        // The list's Active switch only; what they get is set on the Schedule page.
        $data = ['active' => $request->boolean('active')];
        $recipient->update($data);

        return back()->with('success', "{$recipient->email} updated.");
    }

    /**
     * Own days and times from the add form or the schedule dialog.
     * All days ticked / blank times are stored as null = the default schedule.
     * @return array{days: ?array, report_times: ?array, offline_times: null, report_days: null, report_period: ?string, report_from: ?string, report_to: ?string}|string the values, or an error message
     */
    public static function scheduleFrom(Request $request): array|string
    {
        $raw = array_values(array_unique(array_filter(array_map('trim', preg_split('/[\s,;]+/', (string) $request->input('send_times'))))));
        if (count($raw) !== count(array_filter($raw, fn ($t) => AlertMailSetting::normalizeTimes([$t]) !== []))) {
            return 'Times must be HH:MM (24 hour), separated by comma, e.g. 09:30, 17:00.';
        }
        $times = AlertMailSetting::normalizeTimes($raw);

        $period = (string) $request->input('report_period', '');
        if (!isset(AlertMailRecipient::PERIODS[$period]) && !preg_match('/^([1-9]\d{0,2})d$/', $period)) {
            return 'Choose a valid time period.';
        }
        $from = $to = null;
        if ($period === 'custom') {
            $from = AlertMailSetting::normalizeTimes([(string) $request->input('report_from')])[0] ?? null;
            $to   = AlertMailSetting::normalizeTimes([(string) $request->input('report_to')])[0] ?? null;
            if (!$from || !$to || $from === $to) {
                return 'For a custom time period enter different From and To times (HH:MM).';
            }
        }

        // Dates of the month (sent only by the Schedule page): replace the week days.
        $raw = $request->input('month_dates', []);
        $raw = is_array($raw) ? $raw : preg_split('/[^0-9]+/', (string) $raw, -1, PREG_SPLIT_NO_EMPTY);
        $monthDates = array_values(array_unique(array_filter(array_map('intval', $raw), fn ($d) => $d >= 1 && $d <= 31)));
        sort($monthDates);

        $days = array_values(array_unique(array_intersect(
            array_keys(AlertMailRecipient::DAYS),
            array_map('intval', (array) $request->input('days', [])),
        )));
        if ($monthDates) {
            $days = array_keys(AlertMailRecipient::DAYS);
        }
        if ($days === []) {
            return 'Select at least one day.';
        }
        sort($days);

        return [
            'days'          => count($days) === count(AlertMailRecipient::DAYS) ? null : $days,
            'month_dates'   => $monthDates ?: null,
            'report_times'  => $times ?: null, // one set of times for both reports
            'offline_times' => null,
            'report_days'   => null, // replaced by report_period
            'report_period' => $period === '' ? null : $period,
            'report_from'   => $from,
            'report_to'     => $to,
        ];
    }

    private static function scopeRules(): array
    {
        return [
            'scope'           => ['required', Rule::in(array_keys(AlertMailRecipient::SCOPES))],
            'warehouse_ids'   => 'required_if:scope,' . AlertMailRecipient::SCOPE_WAREHOUSE . '|array|min:1',
            'warehouse_ids.*' => 'integer|distinct|exists:warehouses,id',
            'region_names'    => 'required_if:scope,' . AlertMailRecipient::SCOPE_REGION . '|array|min:1',
            'region_names.*'  => 'string|distinct',
        ];
    }

    /** scope=all stores no warehouses or regions; each scope keeps only its own list. */
    private static function scopeData(Request $request): array
    {
        $scope = $request->input('scope');
        $warehouse = $scope === AlertMailRecipient::SCOPE_WAREHOUSE;
        $region = $scope === AlertMailRecipient::SCOPE_REGION;

        return [
            'scope'         => $warehouse || $region ? $scope : AlertMailRecipient::SCOPE_ALL,
            'warehouse_ids' => $warehouse ? array_values(array_map('intval', $request->input('warehouse_ids', []))) : null,
            'region_names'  => $region ? array_values($request->input('region_names', [])) : null,
        ];
    }

    /** Activate, deactivate or delete several recipients at once. */
    public function bulkRecipients(Request $request)
    {
        $request->validate([
            'action' => ['required', Rule::in(['activate', 'deactivate', 'delete'])],
            'ids'    => 'required|array|min:1',
            'ids.*'  => 'integer',
        ], ['ids.required' => 'Select at least one recipient.']);

        $query = AlertMailRecipient::whereIn('id', $request->ids);
        $n = match ($request->action) {
            'activate'   => $query->update(['active' => true]),
            'deactivate' => $query->update(['active' => false]),
            'delete'     => $query->delete(),
        };
        $done = ['activate' => 'activated', 'deactivate' => 'deactivated', 'delete' => 'removed'][$request->action];

        return back()->with('success', "{$n} recipient(s) {$done}.");
    }

    public function destroyRecipient(AlertMailRecipient $recipient)
    {
        $recipient->delete();

        return back()->with('success', "{$recipient->email} removed.");
    }

    public function test(Request $request, AlertMailService $mail)
    {
        $request->validate(['test_email' => 'required|email']);

        try {
            $mail->sendTest($request->test_email);
        } catch (\Throwable $e) {
            return back()->withInput()->with('error', 'Test mail failed: ' . $e->getMessage());
        }

        return back()->with('success', "Test mail sent to {$request->test_email}.");
    }

    /** Sends the alert report or device offline report right now (to the saved recipients). */
    public function sendNow(Request $request, AlertMailService $mail)
    {
        $request->validate(['type' => ['required', Rule::in(['report', 'offline', 'escalation'])]]);

        try {
            $counts = match ($request->type) {
                'report'     => $mail->sendAlertReport(),
                'offline'    => $mail->sendOfflineReport(),
                'escalation' => $mail->sendEscalationReport(),
            };
        } catch (\Throwable $e) {
            return back()->with('error', 'Send failed: ' . $e->getMessage());
        }

        return $counts === []
            ? back()->with('error', $request->type === 'escalation'
                ? 'Not sent: no alert has been open for 24 hours, or check that sending is ON, SMTP and recipients.'
                : 'Not sent: check that sending is ON, SMTP, recipients and (for offline) device types.')
            : back()->with('success', ['report' => 'Alert report', 'offline' => 'Device offline report', 'escalation' => 'Escalation report'][$request->type] . ' sent.');
    }
}
