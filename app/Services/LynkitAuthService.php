<?php
// app/Services/LynkitAuthService.php
namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class LynkitAuthService
{
    private const TOKEN_TTL_MIN = 50;  // actual token TTL ke hisaab se adjust karna
    private const COOLDOWN_MIN  = 10;  // fail ke baad itni der API dobara call nahi hogi

    public function getToken(): ?string
    {
        $uid = auth()->id();
        $tokenKey = 'lynkit_token_' . $uid;
        $failKey  = 'lynkit_login_failed_' . $uid;

        if ($token = Cache::get($tokenKey)) {
            return $token;
        }

        // Pichhli attempt fail hui thi: dobara try nahi, warna Lynkit account lock hota hai
        if (Cache::has($failKey)) {
            session()->flash('lynkit_error', 'Lynkit login abhi blocked hai, kuch minute baad try karo.');
            return null;
        }

        $pwd = session('lynkit_pwd') ? decrypt(session('lynkit_pwd')) : null;
        if (!$pwd) {
            Log::warning('lynkit: no lynkit_pwd in session', ['user' => $uid]);
            return null;
        }

        try {
            $resp = Http::timeout(15)->post('https://cwc.lynkid.io/api/users/login', [
                'email'    => auth()->user()->email,
                'password' => $pwd,
            ]);
        } catch (\Throwable $e) {
            Log::warning('lynkit: login request exception', ['msg' => $e->getMessage()]);
            return null; // network error: cooldown nahi lagaya, kyunki account lock ka risk nahi
        }

        $json  = $resp->json() ?? [];
        $token = $json['token'] ?? $json['data']['token'] ?? null;

        // Lynkit HTTP 200 ke andar bhi error bhejta hai, isliye body check zaroori hai
        if (!$resp->successful() || !empty($json['error']) || !$token) {
            Log::warning('lynkit: login failed', [
                'http'        => $resp->status(),
                'statusCode'  => $json['statusCode'] ?? null,
                'message'     => $json['message'] ?? null,
            ]);
            session()->flash('lynkit_error', 'Lynkit: ' . ($json['message'] ?? 'login failed'));
            Cache::put($failKey, true, now()->addMinutes(self::COOLDOWN_MIN));
            return null;
        }

        Cache::put($tokenKey, $token, now()->addMinutes(self::TOKEN_TTL_MIN));
        return $token;
    }
}
