<?php

namespace App\Http\Controllers;

use App\Models\AlertMailRecipient;
use App\Models\AlertMailSetting;
use App\Services\AlertMail\AlertMailService;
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
            'groups'     => AlertMailRecipient::GROUPS,
            'offlineTypes' => AlertMailSetting::OFFLINE_TYPES,
            'scopes'     => AlertMailRecipient::SCOPES,
            'warehouses' => DB::table('warehouses')->orderBy('warehouse')->get(['id', 'warehouse', 'location']),
        ]);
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

    public function storeRecipients(Request $request)
    {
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

        $flags = [];
        foreach (array_keys(AlertMailRecipient::GROUPS) as $g) {
            $flags[$g] = $request->boolean($g);
        }

        foreach ($emails as $email) {
            AlertMailRecipient::updateOrCreate(
                ['email' => $email],
                $flags + self::scopeData($request) + ['name' => $request->name ?: null, 'active' => true],
            );
        }

        return back()->with('success', count($emails) . ' recipient(s) saved.');
    }

    public function updateRecipient(Request $request, AlertMailRecipient $recipient)
    {
        // The edit dialog sends the recipient type; the switches in the table send the groups.
        if ($request->has('scope')) {
            $request->validate(self::scopeRules());
            $recipient->update(self::scopeData($request));

            return back()->with('success', "{$recipient->email} updated.");
        }

        $data = ['active' => $request->boolean('active')];
        foreach (array_keys(AlertMailRecipient::GROUPS) as $g) {
            $data[$g] = $request->boolean($g);
        }
        $recipient->update($data);

        return back()->with('success', "{$recipient->email} updated.");
    }

    private static function scopeRules(): array
    {
        return [
            'scope'           => ['required', Rule::in(array_keys(AlertMailRecipient::SCOPES))],
            'warehouse_ids'   => 'required_if:scope,' . AlertMailRecipient::SCOPE_WAREHOUSE . '|array|min:1',
            'warehouse_ids.*' => 'integer|distinct|exists:warehouses,id',
        ];
    }

    /** scope=all always stores no warehouses. */
    private static function scopeData(Request $request): array
    {
        $warehouse = $request->input('scope') === AlertMailRecipient::SCOPE_WAREHOUSE;

        return [
            'scope'         => $warehouse ? AlertMailRecipient::SCOPE_WAREHOUSE : AlertMailRecipient::SCOPE_ALL,
            'warehouse_ids' => $warehouse ? array_values(array_map('intval', $request->input('warehouse_ids', []))) : null,
        ];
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
        $request->validate(['type' => ['required', Rule::in(['report', 'offline'])]]);

        try {
            $counts = $request->type === 'report' ? $mail->sendAlertReport() : $mail->sendOfflineReport();
        } catch (\Throwable $e) {
            return back()->with('error', 'Send failed: ' . $e->getMessage());
        }

        return $counts === []
            ? back()->with('error', 'Not sent: check that sending is ON, SMTP, recipients and (for offline) device types.')
            : back()->with('success', ($request->type === 'report' ? 'Alert report' : 'Device offline report') . ' sent.');
    }
}
