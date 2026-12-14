<?php

namespace App\Http\Controllers;

use App\Services\LynkitAuthService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class LynkitRedirectController extends Controller
{
    private const GATE_LOGIN      = 'https://www.cwc.lynkid.io/login';
    private const SMARTLOCK_LOGIN = 'https://cwc.lynktrac.io/login';

    public function __construct(protected LynkitAuthService $lynkit) {}

    protected function resolveCwcCode(): ?string
    {
        $lynkId = session('wo_lynk_id');
        if (!$lynkId) return null;

        return DB::table('warehouse_id_maps')
            ->where('lynk_id', $lynkId)
            ->value('cwc_code');
    }

    public function gate(Request $request)
    {
        $action        = '/checkpoints/' . $request->query('checkpointType', 'gateIn');
        $warehouseCode = $request->query('warehouse_code') ?: $this->resolveCwcCode();
        if (!$warehouseCode) {
            return back()->with('error', 'Warehouse code not found for this user.');
        }

        $token = $this->lynkit->getToken();

        // Token nahi bana (password galat / lock / API error): Lynkit ke login page par bhejo
        if (!$token) {
            Log::warning('lynkit: token failed, redirecting to Lynkit login page (gate)', ['user' => auth()->id()]);
            return redirect()->away(self::GATE_LOGIN . '?' . http_build_query([
                'action'         => $action,
                'warehouse_code' => $warehouseCode,
                'sidebar'        => 'true',
            ]));
        }

        return redirect()->away(self::GATE_LOGIN . '?' . http_build_query([
            'action'         => $action,
            'warehouse_code' => $warehouseCode,
            'token'          => $token,
            'timestamp'      => now()->timestamp * 1000,
            'sidebar'        => 'true',
        ]));
    }

    public function smartlock(Request $request)
    {
        $warehouseCode = $request->query('warehouse_code') ?: $this->resolveCwcCode();
        if (!$warehouseCode) {
            return back()->with('error', 'Warehouse code not found for this user.');
        }

        $token = $this->lynkit->getToken();

        if (!$token) {
            Log::warning('lynkit: token failed, redirecting to Lynkit login page (smartlock)', ['user' => auth()->id()]);
            return redirect()->away(self::SMARTLOCK_LOGIN);
        }

        return redirect()->away('https://cwc.lynktrac.io/dashboard/all-devices?' . http_build_query([
            'warehouse_code' => $warehouseCode,
            'token'          => $token,
            'lockStatus'     => $request->query('lockStatus', 'locked'),
        ]));
    }
}
