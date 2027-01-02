<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\URL;

/**
 * Direct dashboard link for warehouse officers and region officers.
 * POST /api/dashboard-link with the X-API-Key header + email (no password) returns a signed, one-time link;
 * opening it logs the user in and opens Alert Management (Fire, or the optional "type"),
 * scoped to their warehouse or region.
 */
class DashboardLinkController extends Controller
{
    private const ROLES = ['warehouse_officer', 'region_officer'];
    private const VALID_MINUTES = 5;
    /** Alert Management pages the link can open; the first is the default. */
    private const ALERT_TYPES = ['fire', 'smoke', 'rodent', 'co2', 'ph3'];

    public function create(Request $request): JsonResponse
    {
        $key = trim((string) config('services.dashboard_link.key'));
        if ($key === '') {
            return response()->json(['status' => false, 'message' => 'Dashboard link API key is not configured on this server.'], 503);
        }
        if (!hash_equals($key, (string) $request->header('X-API-Key'))) {
            return response()->json(['status' => false, 'message' => 'Invalid API key.'], 401);
        }

        $data = $request->validate([
            'email' => ['required', 'string', 'email'],
            'type'  => ['nullable', 'string', \Illuminate\Validation\Rule::in(self::ALERT_TYPES)],
        ]);
        $type = $data['type'] ?? self::ALERT_TYPES[0];

        $user = User::where('email', $data['email'])->first();
        if (!$user) {
            return response()->json(['status' => false, 'message' => 'No user found with this email.'], 404);
        }
        if (!$user->hasAnyRole(self::ROLES)) {
            return response()->json(['status' => false, 'message' => 'Only warehouse and regional managers can use this link.'], 403);
        }

        $token = Str::random(48);
        $expires = now()->addMinutes(self::VALID_MINUTES);
        Cache::put('dashboard-link:' . $token, ['user' => $user->id, 'type' => $type], $expires);

        return response()->json([
            'status'     => true,
            'role'       => $user->hasRole('warehouse_officer') ? 'warehouse_officer' : 'region_officer',
            'link'       => URL::temporarySignedRoute('dashboard.link', $expires, ['token' => $token]),
            'expires_at' => $expires->toIso8601String(),
        ]);
    }

    public function open(Request $request, string $token)
    {
        $entry = Cache::pull('dashboard-link:' . $token);   // pull = one-time use
        $user = $entry ? User::find($entry['user']) : null;

        if (!$user || !$user->hasAnyRole(self::ROLES)) {
            return redirect('/login')->withErrors(['email' => 'This link has expired or was already used. Please log in.']);
        }

        Auth::login($user);
        $request->session()->regenerate();
        // No password here, so Gate / Smart Lock (Lynkit) links need a normal login;
        // drop any password left in this browser by a previously logged-in user.
        session()->forget('lynkit_pwd');

        // Same warehouse / region session as a normal login, then Alert Management, which shows
        // a Warehouse Manager their warehouse and a Regional Manager their region.
        app(AuthenticatedSessionController::class)->redirectAfterLogin($user);

        return redirect()->route('alert.management', $entry['type'] ?? self::ALERT_TYPES[0]);
    }
}
