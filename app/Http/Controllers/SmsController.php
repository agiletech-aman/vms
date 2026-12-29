<?php

namespace App\Http\Controllers;

use App\Models\AlertMailRecipient;
use App\Models\AlertMailSetting;
use App\Models\SmsRecipient;
use App\Models\SmsSetting;
use App\Services\Sms\FrsSmsService;
use App\Services\Sms\SmsSender;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * SMS module (Leeway API, credentials in .env):
 *  - Test: send any text (max 160) to a number and see the API request / response
 *  - Recipients: warehouse / regional managers with phone, instant + scheduled FRS SMS
 *  - Schedule: who gets which SMS when, and the data window of each send
 *  - Log: every SMS sent or failed (sms_logs)
 */
class SmsController extends Controller
{
    public function index(Request $request)
    {
        $recipients = SmsRecipient::orderBy('name')->get();
        $now = CarbonImmutable::now(FrsSmsService::TZ);

        // Next 7 days of scheduled FRS SMS, with each send's data window.
        $upcoming = [];
        foreach ($recipients->filter(fn ($r) => $r->wants('frs_report')) as $r) {
            for ($d = 0; $d < 7; $d++) {
                $day = $now->startOfDay()->addDays($d);
                if (!$r->sendsOn($day)) {
                    continue;
                }
                foreach ($r->reportTimes() as $t) {
                    $at = $day->setTimeFromTimeString($t);
                    if ($at->lte($now)) {
                        continue;
                    }
                    [$from, $to] = FrsSmsService::window($r->reportTimes(), $t, $at);
                    $upcoming[] = ['at' => $at, 'r' => $r, 'from' => $from, 'to' => $to];
                }
            }
        }
        usort($upcoming, fn ($a, $b) => $a['at'] <=> $b['at']);

        $logs = DB::table('sms_logs')
            ->leftJoin('sms_recipients', 'sms_recipients.id', '=', 'sms_logs.recipient_id')
            ->when($request->query('kind'), fn ($q, $k) => $q->where('sms_logs.kind', $k))
            ->orderByDesc('sms_logs.id')
            ->select('sms_logs.*', 'sms_recipients.name as recipient_name')
            ->paginate(25, ['*'], 'log_page')->withQueryString();

        $today = DB::table('sms_logs')->where('created_at', '>=', now()->startOfDay())
            ->selectRaw('sum(status = "sent") as sent, sum(status = "failed") as failed')->first();

        $cfg = SmsSetting::senderConfig();

        return view('sms.index', [
            'sender'     => $cfg,
            'recipients' => $recipients,
            'upcoming'   => array_slice($upcoming, 0, 40),
            'logs'       => $logs,
            'today'      => $today,
            'alertsOn'   => \App\Models\SmsSetting::alertsOn(),
            'alertsInfo' => \App\Models\SmsSetting::query()->leftJoin('users', 'users.id', '=', 'sms_settings.alerts_changed_by')
                ->first(['sms_settings.alerts_changed_at', 'users.name']),
            'configured' => !empty($cfg['username']) && !empty($cfg['password']) && !empty($cfg['senderid']),
            'cfg'        => array_intersect_key($cfg, array_flip(['url', 'username', 'senderid', 'peid', 'contentid', 'tm_id', 'template_ids'])),
            'warehouses' => DB::table('warehouses')->orderBy('warehouse')->get(['id', 'warehouse']),
            'regions'    => app(\App\Services\RegionResolverService::class)->regions(),
            'samples'    => [
                'test'         => \App\Services\Sms\SmsSender::detection('Test SMS', 'CWC'),
                'unknown_face' => FrsSmsService::unknownFaceText([['warehouse' => 'SHAMLI', 'camera_label' => 'G1 Gate Cam', 'timestamp' => $now->format('Y-m-d H:i:s')]]),
                'frs_report'   => FrsSmsService::reportText('SHAMLI', $now->setTime(10, 0), $now->setTime(18, 0), 12, 3),
                'camera_alert' => \App\Services\Sms\AlertSmsService::cameraText(new \App\Models\CameraAlert(['type' => 'fire', 'warehouse_name' => 'SHAMLI', 'device_label' => 'G1 Cam 3', 'first_seen_at' => $now])),
                'device_offline' => \App\Services\Sms\AlertSmsService::deviceText([new \App\Models\CameraAlert(['type' => 'nvr', 'warehouse_name' => 'SHAMLI', 'device_label' => 'NVR - CP PLUS'])]),
            ],
            'testResult' => session('sms_test'),
            'settings'   => SmsSetting::current(),
        ]);
    }

    /** Test section: one SMS, shows the request (password hidden) and the raw API answer. */
    public function test(Request $request, SmsSender $sms)
    {
        $data = $request->validate([
            'phone'   => ['required', 'regex:/^[6-9]\d{9}$/'],
            'message' => 'required|string|max:' . SmsSender::MAX,
            'kind'    => ['nullable', Rule::in(['test', 'unknown_face', 'frs_report', 'camera_alert', 'device_offline'])],
        ], ['phone.regex' => 'Enter a valid 10-digit mobile number.', 'message.max' => 'SMS can be at most 160 characters.']);

        $result = $sms->send($data['phone'], $data['message'], $data['kind'] ?? 'test');

        return redirect()->route('sms.index', ['tab' => 'test'])
            ->with('sms_test', $result + ['phone' => $data['phone'], 'message' => $data['message']])
            ->with($result['ok'] ? 'success' : 'error', $result['ok'] ? 'Test SMS sent.' : 'Test SMS failed — see the API response below.');
    }

    /** Manual send to several numbers (existing feature, kept). */
    public function send(Request $request, SmsSender $sms)
    {
        $data = $request->validate([
            'phones'   => 'required|array|min:1',
            'phones.*' => ['required', 'regex:/^[6-9]\d{9}$/'],
            'message'  => 'required|string|max:' . SmsSender::MAX,
        ], ['phones.required' => 'Select at least one recipient.', 'phones.*.regex' => 'Each number must be a valid 10-digit mobile number.']);

        $phones = array_values(array_unique($data['phones']));
        $ok = 0;
        foreach ($phones as $phone) {
            $ok += $sms->send($phone, $data['message'], 'manual')['ok'] ? 1 : 0;
        }

        return redirect()->route('sms.index', ['tab' => 'test'])
            ->with($ok === count($phones) ? 'success' : 'error', "{$ok} of " . count($phones) . ' SMS sent.');
    }

    /** Adds one entry per mobile number (several at once, like Alert Mail e-mails). */
    public function storeRecipient(Request $request)
    {
        $data = $this->recipientData($request);
        // Warehouse / Regional Manager with no number typed: one entry that uses the managers' own numbers.
        if ($this->autoAllowed($request, $data)) {
            $r = SmsRecipient::create(['phone' => null, 'name' => $data['name'] ?: SmsRecipient::SCOPES[$data['scope']] . 's (auto)'] + $data);
            $n = count($r->phones());

            return redirect()->route('sms.index', ['tab' => 'recipients'])
                ->with('success', "Recipient added. SMS go to {$n} manager number(s) from user accounts." . ($n ? '' : ' Add mobile numbers on those users.'));
        }
        $phones = $this->phones($request);
        foreach ($phones as $phone) {
            SmsRecipient::create(['phone' => $phone, 'name' => $data['name'] ?: $phone] + $data);
        }

        return redirect()->route('sms.index', ['tab' => 'recipients'])
            ->with('success', count($phones) === 1 ? 'Recipient added.' : count($phones) . ' recipients added.');
    }

    /** No number typed and the type is Warehouse / Regional Manager. */
    private function autoAllowed(Request $request, array $data): bool
    {
        return trim((string) $request->input('phones', $request->input('phone', ''))) === ''
            && $data['scope'] !== \App\Models\AlertMailRecipient::SCOPE_ALL;
    }

    /** Activate / deactivate / delete the selected recipients. */
    public function bulkRecipients(Request $request)
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(['activate', 'deactivate', 'delete'])],
            'ids'    => 'required|array|max:1000',
            'ids.*'  => 'integer',
        ]);
        $q = SmsRecipient::whereIn('id', $data['ids']);
        $n = $data['action'] === 'delete' ? $q->delete() : $q->update(['active' => $data['action'] === 'activate']);

        return redirect()->route('sms.index', ['tab' => 'recipients'])->with('success', "{$n} recipient(s) " . ($data['action'] === 'delete' ? 'removed.' : $data['action'] . 'd.'));
    }

    /** @return string[] 10-digit numbers from the "phones" field (comma / space / new line separated) */
    private function phones(Request $request, bool $single = false): array
    {
        $raw = preg_split('/[\s,;]+/', (string) $request->input('phones', $request->input('phone', '')), -1, PREG_SPLIT_NO_EMPTY);
        $phones = array_values(array_unique(array_map(fn ($p) => substr(preg_replace('/\D/', '', $p), -10), $raw)));
        $bad = array_filter($phones, fn ($p) => !preg_match('/^[6-9]\d{9}$/', $p));
        if ($phones === [] || $bad || ($single && count($phones) !== 1)) {
            throw \Illuminate\Validation\ValidationException::withMessages(['phones' => $single
                ? 'Enter one valid 10-digit mobile number.'
                : 'Enter valid 10-digit mobile numbers' . ($bad ? ' (wrong: ' . implode(', ', $bad) . ')' : '') . '.']);
        }

        return $phones;
    }

    public function updateRecipient(Request $request, SmsRecipient $recipient)
    {
        if ($request->has('toggle')) {
            $field = $request->validate(['toggle' => ['required', Rule::in(array_merge(['active'], array_keys(SmsSetting::TYPES)))]])['toggle'];
            if ($field === 'active') {
                $recipient->update(['active' => !$recipient->active]);
            } else {
                $types = $recipient->types();
                $types = in_array($field, $types, true) ? array_values(array_diff($types, [$field])) : array_merge($types, [$field]);
                $recipient->update(['sms_types' => $types]);
            }

            return back()->with('success', 'Updated.');
        }
        $data = $this->recipientData($request);
        $phone = $this->autoAllowed($request, $data) ? null : $this->phones($request, true)[0];
        $recipient->update(['phone' => $phone, 'name' => $data['name'] ?: ($phone ?? SmsRecipient::SCOPES[$data['scope']] . 's (auto)')] + $data);

        return redirect()->route('sms.index', ['tab' => 'recipients'])->with('success', 'Recipient updated.');
    }

    /** Settings tab: send hours per instant SMS type. */
    public function saveSettings(Request $request)
    {
        $instant = array_keys(array_filter(SmsSetting::TYPES, fn ($t) => $t[1]));
        $rules = [];
        foreach ($instant as $t) {
            $rules["windows.$t.0"] = 'required|date_format:H:i';
            $rules["windows.$t.1"] = 'required|date_format:H:i';
        }
        $data = $request->validate($rules, ['*.date_format' => 'Enter times as HH:MM.']);
        $setting = SmsSetting::first() ?? new SmsSetting();
        $setting->windows = array_map(fn ($w) => [$w[0], $w[1]], array_intersect_key($data['windows'], array_flip($instant)));
        $setting->save();

        return redirect()->route('sms.index', ['tab' => 'settings'])->with('success', 'SMS timings saved.');
    }

    /** Sender tab: Sender ID, PE ID, TM ID and DLT template ids (blank = the .env value). */
    public function saveSender(Request $request)
    {
        $rules = array_fill_keys(array_keys(SmsSetting::SENDER_FIELDS), ['nullable', 'string', 'max:40', 'regex:/^[A-Za-z0-9_\-]*$/']);
        $data = $request->validate($rules, ['*.regex' => 'Only letters, digits, - and _ are allowed.']);
        $setting = SmsSetting::first() ?? new SmsSetting(['windows' => []]);
        $setting->sender = array_filter(array_map(fn ($v) => trim((string) $v), $data), fn ($v) => $v !== '');
        $setting->save();

        return redirect()->route('sms.index', ['tab' => 'settings'])->with('success', 'Sender details saved.');
    }

    /** Automatic SMS on / off (replaces SMS_ALERTS_ENABLED in .env). */
    public function toggleAlerts(Request $request)
    {
        $on = $request->boolean('enabled');
        $setting = SmsSetting::first() ?? new SmsSetting(['windows' => []]);
        $setting->forceFill(['alerts_enabled' => $on, 'alerts_changed_by' => auth()->id(), 'alerts_changed_at' => now()])->save();

        return back()->with('success', 'Automatic SMS turned ' . ($on ? 'ON.' : 'OFF.'));
    }

    public function destroyRecipient(SmsRecipient $recipient)
    {
        $recipient->delete();

        return back()->with('success', 'Recipient removed.');
    }

    /** Sends the FRS summary to one recipient now (its normal window up to now). */
    public function sendReportNow(SmsRecipient $recipient, FrsSmsService $frs)
    {
        $sent = $frs->sendReports(now(FrsSmsService::TZ)->format('H:i'), [$recipient->id]);

        return back()->with($sent ? 'success' : 'error', $sent ? 'FRS summary SMS sent.' : 'SMS failed — see the SMS log.');
    }

    public function clear()
    {
        DB::table('sms_logs')->where('kind', 'manual')->orWhere('kind', 'test')->delete();

        return redirect()->route('sms.index', ['tab' => 'log'])->with('success', 'Test / manual SMS history cleared.');
    }

    private function recipientData(Request $request): array
    {
        $data = $request->validate([
            'name'            => 'nullable|string|max:255',
            'scope'           => ['required', Rule::in(array_keys(SmsRecipient::SCOPES))],
            'warehouse_ids'   => 'required_if:scope,warehouse|array',
            'warehouse_ids.*' => 'integer|exists:warehouses,id',
            'region_names'    => 'required_if:scope,region|array',
            'region_names.*'  => 'string|max:100',
            'days'            => 'nullable|array',
            'days.*'          => 'integer|between:1,7',
            'sms_types'       => 'nullable|array',
            'sms_types.*'     => [Rule::in(array_keys(SmsSetting::TYPES))],
        ], [
            'warehouse_ids.required_if' => 'Select at least one warehouse.',
            'region_names.required_if'  => 'Select at least one region.',
        ]);
        $days = array_values(array_unique(array_map('intval', $data['days'] ?? [])));

        $out = [
            'name'          => trim((string) ($data['name'] ?? '')),
            'scope'         => $data['scope'],
            'warehouse_ids' => $data['scope'] === AlertMailRecipient::SCOPE_WAREHOUSE ? array_map('intval', $data['warehouse_ids'] ?? []) : null,
            'region_names'  => $data['scope'] === AlertMailRecipient::SCOPE_REGION ? array_values($data['region_names'] ?? []) : null,
            'sms_types'     => array_values(array_unique($data['sms_types'] ?? [])),
            // kept in sync for older code paths: any instant type / the FRS summary
            'sms_instant'   => (bool) array_intersect($data['sms_types'] ?? [], ['fire', 'smoke', 'rodent', 'device_offline', 'unknown_face']),
            'sms_report'    => false,
            'days'          => count($days) === 7 || $days === [] ? null : $days,
            'active'        => true,
        ];
        // What / when is set on the Schedule page: the recipient form no longer sends it, so keep it.
        if (!$request->has('sms_types')) {
            unset($out['sms_types'], $out['sms_instant']);
        }
        if (!$request->has('days')) {
            unset($out['days']);
        }

        return $out;
    }
}
