<?php

namespace App\Http\Controllers;

use App\Models\AlertMailRecipient;
use App\Models\AlertMailSetting;
use App\Services\AlertMail\AlertMailService;
use Illuminate\Http\Request;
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

    public function storeRecipients(Request $request)
    {
        $request->validate([
            'emails' => 'required|string',
            'name'   => 'nullable|string|max:255',
        ]);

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
                $flags + ['name' => $request->name ?: null, 'active' => true],
            );
        }

        return back()->with('success', count($emails) . ' recipient(s) saved.');
    }

    public function updateRecipient(Request $request, AlertMailRecipient $recipient)
    {
        $data = ['active' => $request->boolean('active')];
        foreach (array_keys(AlertMailRecipient::GROUPS) as $g) {
            $data[$g] = $request->boolean($g);
        }
        $recipient->update($data);

        return back()->with('success', "{$recipient->email} updated.");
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
}
