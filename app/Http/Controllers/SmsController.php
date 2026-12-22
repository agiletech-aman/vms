<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * SMS module — sends via Leeway API; history kept in session only.
 */
class SmsController extends Controller
{
    private function contacts(): array
    {
        return [
            ['name' => 'Ramesh Kumar',  'phone' => '9876543210', 'role' => 'Warehouse Officer'],
            ['name' => 'Suresh Yadav',  'phone' => '9812345678', 'role' => 'Regional Manager'],
            ['name' => 'Anita Sharma',  'phone' => '9898989898', 'role' => 'Security Supervisor'],
            ['name' => 'Vikram Singh',  'phone' => '9765432109', 'role' => 'Corporate Office'],
        ];
    }

    private function templates(): array
    {
        return [
            'gas'    => 'ALERT: Gas leakage detected at your warehouse. Please take immediate action.',
            'camera' => 'ALERT: Camera offline at your warehouse. Kindly check the CCTV system.',
            'sensor' => 'ALERT: Sensor threshold breached. Please verify on the dashboard.',
            'custom' => '',
        ];
    }

    public function index(Request $request)
    {
        return view('sms.index', [
            'contacts'  => $this->contacts(),
            'templates' => $this->templates(),
            'history'   => array_reverse($request->session()->get('sms_history', [])),
        ]);
    }

    public function send(Request $request)
    {
        $data = $request->validate([
            'phones'   => 'required|array|min:1',
            'phones.*' => ['required', 'regex:/^[6-9]\d{9}$/'],
            'message'  => 'required|string|max:160',
        ], [
            'phones.required' => 'Select at least one recipient.',
            'phones.*.regex'  => 'Each number must be a valid 10-digit mobile number.',
        ]);

        $history = $request->session()->get('sms_history', []);
        $ok = 0;
        foreach (array_unique($data['phones']) as $phone) {
            [$sent, $response] = $this->sendViaLeeway($phone, $data['message']);
            $ok += $sent ? 1 : 0;
            $history[] = [
                'phone'    => $phone,
                'message'  => $data['message'],
                'status'   => $sent ? 'Sent' : 'Failed',
                'response' => $response,
                'sent_at'  => now()->format('d M Y, h:i A'),
            ];
        }
        $request->session()->put('sms_history', $history);

        $total = count(array_unique($data['phones']));
        return redirect()->route('sms.index')
            ->with($ok === $total ? 'success' : 'error', "$ok of $total SMS sent.");
    }

    /**
     * Calls the Leeway transactional SMS API. Returns [bool success, string response].
     */
    private function sendViaLeeway(string $phone, string $message): array
    {
        $cfg = config('services.leeway_sms');

        try {
            $res = Http::timeout(15)->get($cfg['url'], [
                'username'  => $cfg['username'],
                'password'  => $cfg['password'],
                'mobile'    => $phone,
                'message'   => $message,
                'senderid'  => $cfg['senderid'],
                'peid'      => $cfg['peid'],
                'contentid' => $cfg['contentid'],
                'tm_id'     => $cfg['tm_id'],
            ]);

            $body = trim($res->body());
            Log::info('Leeway SMS', ['mobile' => $phone, 'status' => $res->status(), 'body' => $body]);

            // Treat HTTP 2xx without an obvious error keyword as success.
            $failed = $res->failed() || preg_match('/error|invalid|fail/i', $body);
            return [!$failed, mb_strimwidth($body, 0, 200, '...')];
        } catch (\Throwable $e) {
            Log::error('Leeway SMS exception', ['mobile' => $phone, 'error' => $e->getMessage()]);
            return [false, $e->getMessage()];
        }
    }

    public function clear(Request $request)
    {
        $request->session()->forget('sms_history');
        return redirect()->route('sms.index')->with('success', 'SMS history cleared.');
    }
}
