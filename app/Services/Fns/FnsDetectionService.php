<?php

namespace App\Services\Fns;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class FnsDetectionService
{
    private function url(string $type = ''): string
    {
        $path = config("external-apis.fns.detections_ai_path_by_type.$type")
            ?: config('external-apis.fns.detections_ai_path', '/api/fns/detections/ai');

        return rtrim(config('external-apis.fns.base_url'), '/') . $path;
    }

    /**
     * Straight passthrough to the live API's own pagination/filtering.
     * Returns the raw decoded response: ['success','message','data','pagination'].
     */
    public function fetchPage(
        string $type,
        int $page = 1,
        ?string $warehouseCode = null,
        ?string $fromDate = null,
        ?string $toDate = null,
        ?int $perPage = null
    ): array {
        $params = ['detection_type' => $type, 'page' => $page];
        if ($perPage)       $params['per_page'] = $perPage;
        if ($warehouseCode) $params['warehouse_code'] = $warehouseCode;
        if ($fromDate)      $params['from_date'] = $fromDate;
        if ($toDate)        $params['to_date'] = $toDate;

        $timeout = config('external-apis.timeout_default', 20);

        try {
            $response = Http::timeout($timeout)->withoutVerifying()->get($this->url($type), $params);

            if (!$response->successful()) {
                Log::error('FNS detections API failed', ['params' => $params, 'status' => $response->status()]);
                return ['data' => [], 'pagination' => ['total' => 0, 'last_page' => 1], 'failed' => true];
            }

            $json = $response->json();

            if (!is_array($json)) {
                Log::error('FNS detections API returned non-JSON body', [
                    'params' => $params,
                    'status' => $response->status(),
                    'bytes'  => strlen($response->body()),
                    'head'   => mb_substr($response->body(), 0, 300),
                ]);
                return ['data' => [], 'pagination' => ['total' => 0, 'last_page' => 1], 'failed' => true];
            }

            return $json;

        } catch (\Exception $e) {
            Log::error('FNS detections API error', ['params' => $params, 'message' => $e->getMessage()]);
            return ['data' => [], 'pagination' => ['total' => 0, 'last_page' => 1], 'failed' => true];
        }
    }

    /**
     * Fetch several pages concurrently.
     * Returns [page => rows[]] for pages that succeeded; failed pages are left out
     * so the caller can retry them.
     */
    /**
     * Decode an API body without the image payloads.
     * snapshot_base64 is removed from the raw JSON text *before* decoding, so the
     * images never become PHP strings; then rows are cut down to $keep.
     */
    public static function decodeSlim(string $body, array $keep): ?array
    {
        // Possessive [^"]*+ so multi-MB images can't hit the PCRE backtrack limit.
        $stripped = preg_replace('/"snapshot_base64"\s*:\s*"[^"]*+"/', '"snapshot_base64":null', $body);
        if ($stripped !== null) $body = $stripped;
        unset($stripped);
        $json = json_decode($body, true);
        unset($body);
        if (!is_array($json)) return null;

        $keepKeys = array_flip($keep);
        $json['data'] = array_map(fn($r) => array_intersect_key((array) $r, $keepKeys), $json['data'] ?? []);
        return $json;
    }

    /**
     * Export path: one page, images stripped before decoding.
     */
    // The API validates per_page <= 50 (anything higher returns a 302 redirect, not JSON).
    public const EXPORT_PER_PAGE = 50;

    public function fetchPageSlim(string $type, int $page, ?string $warehouseCode, ?string $fromDate, ?string $toDate, array $keep): array
    {
        $params = ['detection_type' => $type, 'page' => $page, 'per_page' => self::EXPORT_PER_PAGE];
        if ($warehouseCode) $params['warehouse_code'] = $warehouseCode;
        if ($fromDate)      $params['from_date'] = $fromDate;
        if ($toDate)        $params['to_date'] = $toDate;

        try {
            $response = Http::timeout(120)->acceptJson()
                ->withoutVerifying()->get($this->url($type), $params);

            if ($response->successful()) {
                $json = self::decodeSlim($response->body(), $keep);
                if ($json !== null) return $json;
            }
            Log::error('FNS detections API failed (slim)', ['params' => $params, 'status' => $response->status()]);
        } catch (\Exception $e) {
            Log::error('FNS detections API error (slim)', ['params' => $params, 'message' => $e->getMessage()]);
        }
        return ['data' => [], 'pagination' => ['total' => 0, 'last_page' => 1], 'failed' => true];
    }

    public function fetchPagesConcurrently(
        string $type,
        array $pages,
        ?string $warehouseCode = null,
        ?string $fromDate = null,
        ?string $toDate = null,
        array $keep = []
    ): array {
        $url     = $this->url($type);
        $timeout = config('external-apis.timeout_default', 20);

        $base = ['detection_type' => $type, 'per_page' => self::EXPORT_PER_PAGE];
        if ($warehouseCode) $base['warehouse_code'] = $warehouseCode;
        if ($fromDate)      $base['from_date'] = $fromDate;
        if ($toDate)        $base['to_date'] = $toDate;

        $responses = Http::pool(function ($pool) use ($pages, $url, $timeout, $base) {
            foreach ($pages as $p) {
                $pool->as((string) $p)->timeout(120)->acceptJson()->withoutVerifying()->get($url, $base + ['page' => $p]);
            }
        });

        $out = [];
        foreach (array_keys($responses) as $p) {
            $response = $responses[$p];
            unset($responses[$p]); // free each response as soon as we're done with it

            if (!$response instanceof \Illuminate\Http\Client\Response || !$response->successful()) {
                Log::warning('FNS detections page failed (concurrent)', [
                    'page'  => $p,
                    'error' => $response instanceof \Throwable ? $response->getMessage() : ($response?->status()),
                ]);
                continue;
            }

            // Read the raw body once and never call ->json(), which would cache a full decoded copy.
            $json = self::decodeSlim((string) $response->toPsrResponse()->getBody(), $keep);
            unset($response);

            if ($json === null) {
                Log::warning('FNS detections page returned non-JSON (concurrent)', ['page' => $p]);
                continue;
            }
            $out[(int) $p] = $json['data'];
            unset($json);
        }

        return $out;
    }
}