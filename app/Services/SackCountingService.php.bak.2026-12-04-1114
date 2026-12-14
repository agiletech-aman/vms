<?php
// ═══════════════════════════════════════════════════════════════
// FILE: app/Services/SackCountingService.php
// ═══════════════════════════════════════════════════════════════

namespace App\Services;

use Illuminate\Support\Facades\Http;

class SackCountingService
{
    public function fetch(array $filters = [])
    {
        $url = config('external-apis.sack_data');

        return Http::connectTimeout(10)
            ->timeout(config('external-apis.timeout_sack', 90))
            ->get($url, array_filter($filters))
            ->json();
    }
}
