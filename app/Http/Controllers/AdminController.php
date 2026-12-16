<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use App\Services\DashboardService;
use App\Services\WarehouseResolverService;

class AdminController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    public function Dashboard()
    {
        $user = auth()->user();

        if ($user->hasRole('warehouse_officer')) {
            // NMS warehouse id (users.warehouse_id is the local table id, not the NMS one)
            $warehouseId = app(WarehouseResolverService::class)->ensureSession($user);

            if ($warehouseId) {
                return redirect()->route('nms.pages.warehouse.detail', $warehouseId);
            }
        }

        return view('admin.dashboard');
    }

    public function destroy(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        return redirect('/login')->with('success', 'You have been logged out successfully.');
    }
}
