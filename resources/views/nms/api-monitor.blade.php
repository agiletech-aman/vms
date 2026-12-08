@extends('layout.master')
@section('title', 'API Data Monitor')
@section('content')

@php
/*
 |--------------------------------------------------------------------------
 | Server-side API check — runs ONLY when this page is requested with ?probe=1
 |--------------------------------------------------------------------------
 | • The page's JavaScript requests it in the background, so the page opens instantly.
 | • ONE SHARED CHECK: the result is cached for 60 s (15 s for "Check now") and a lock
 |   makes sure only one check runs at a time — any number of viewers cause at most one
 |   round of API calls per minute.
 | • HISTORY: every real check is stored for 24 h (uptime %, timeline, response-time trend).
 | • ID MATCHING: warehouses from FRS / Sack / Gas are joined to NMS warehouses through
 |   the warehouse_id_maps table.
 | • Secrets (Lynkit key) never leave the server. Ajeevi is intentionally NOT monitored.
 */
$amProbe = null;
if (request()->boolean('probe')) {
    $AMC     = \Illuminate\Support\Facades\Cache::class;
    $CK      = 'api_monitor_probe_v2';
    $HK      = 'api_monitor_history_v2';
    $maxAge  = request()->boolean('fresh') ? 15 : 60;
    $isFresh = fn ($c) => is_array($c) && isset($c['ts']) && (time() - $c['ts']) < $maxAge;

    $cached  = $AMC::get($CK);
    $needRun = !$isFresh($cached);
    $lock    = null;

    if ($needRun) {
        try {
            $lock = $AMC::lock('api_monitor_probe_lock', 180);
            $lock->block(100);                                   /* wait if another viewer is already checking */
        } catch (\Illuminate\Contracts\Cache\LockTimeoutException $e) {
            $lock = null; $needRun = !$cached;                   /* a check is still running: show the last result */
        } catch (\Throwable $e) {
            $lock = null;                                        /* cache store without locks: just run */
        }
        if ($needRun) { $cached = $AMC::get($CK); $needRun = !$isFresh($cached); }
    }

    if ($needRun) {
        try {
            @set_time_limit(180);
            $AM_TIMEOUT = 20;
            $cfg   = fn ($k, $d = null) => config('external-apis.' . $k, $d) ?: $d;
            $nms   = rtrim($nmsBase ?? 'https://nms.cwcnewcctv.in/api/nms/v1', '/');
            $frs   = rtrim($cfg('frs_base', 'https://frsbag.cwcnewiot.in/frs'), '/');
            if (!preg_match('#/frs$#', $frs)) $frs .= '/frs';
            $fnsUrl   = rtrim($cfg('fns.base_url', 'https://co2ph3master.agiletech.net.in'), '/') . $cfg('fns.detections_ai_path', '/api/fns/detections02/ai');
            $gasUrl   = $cfg('master_alerts', 'https://co2ph3master.agiletech.net.in/api/master-alerts');
            $today    = now('Asia/Kolkata')->toDateString();
            $lynkBase = rtrim((string) $cfg('lynkit.base_url', ''), '/');
            $lynkKey  = (string) $cfg('lynkit.secret_key', env('LYNKIT_SECRET_KEY', ''));
            $lynkId   = null;
            try { $lynkId = \Illuminate\Support\Facades\DB::table('warehouse_id_maps')->whereNotNull('lynk_id')->value('lynk_id'); } catch (\Throwable $e) {}

            $P = [];
            $add = function ($key, $group, $name, $used, $url, $query = [], $opt = []) use (&$P, $AM_TIMEOUT) {
                if (!$url) return;
                $P[$key] = array_merge(['key' => $key, 'group' => $group, 'name' => $name, 'used' => $used, 'url' => $url,
                    'query' => $query, 'method' => 'GET', 'body' => null, 'headers' => [], 'aux' => false, 'timeout' => $AM_TIMEOUT], $opt);
            };

            /* NMS */
            $add('nms_summary',    'nms', 'Summary',        'Dashboard',                 $nms . '/summary');
            $add('nms_regions',    'nms', 'Regions',        'NMS pages, Dashboard',      $nms . '/regions');
            $add('nms_warehouses', 'nms', 'Warehouses',     'NMS, FRS, Sack, Dashboard', $nms . '/warehouses');
            $add('nms_devices',    'nms', 'Devices',        'NMS pages',                 $nms . '/devices');
            $add('nms_cameras',    'nms', 'Cameras',        'NMS pages',                 $nms . '/cameras');
            $add('nms_offline',    'nms', 'Offline alerts', 'NMS pages',                 $nms . '/alerts/offline');
            $add('nms_stats',      'nms', 'Stats by type',  'Dashboard',                 $nms . '/stats/by-type');
            $add('nms_map',        'nms', 'Map pins',       'NMS map, Dashboard',        $nms . '/map');

            /* CCTV */
            $add('cctv_summary',   'cctv', 'Camera summary',        'Dashboard',    $cfg('camera_summary'));
            $add('cctv_region',    'cctv', 'Cameras by region',     'Dashboard',    $cfg('camera_by_region'));
            $add('cctv_warehouse', 'cctv', 'Cameras by warehouse',  'Camera pages', $cfg('camera_by_warehouse'));
            $add('cctv_dysf',      'cctv', 'Dysfunctional cameras', 'Camera pages', $cfg('camera_dysfunctional'));

            /* FRS */
            $add('frs_logs',       'frs', 'Detection logs',       'FRS page',    $frs . '/detection_logs', ['limit' => 1]);
            $add('frs_unknown',    'frs', 'Unknown person count', 'Dashboard',   $cfg('frs_unknown'));
            $add('frs_regions',    'frs', 'Master regions',       'FRS filters', $frs . '/master_regions');
            $add('frs_warehouses', 'frs', 'Master warehouses',    'FRS filters', $frs . '/master_warehouses');
            $add('frs_bulk',       'frs', 'Latest 10,000 detections (warehouse table)', '', $frs . '/detection_logs', ['limit' => 10000], ['aux' => true, 'timeout' => 60]);

            /* Sack */
            $add('sack_region',    'sack', 'Region sack count',     'Sack page, filters',    $cfg('sack_region_count'));
            $add('sack_count',     'sack', 'All-region sack count', 'Dashboard',             $cfg('sack_count'));
            $add('sack_data',      'sack', 'Sack transactions',     'Sack page (warehouse)', $cfg('sack_data'), ['limit' => 1, 'from_date' => $today, 'to_date' => $today]);

            /* Gas */
            $add('gas_today',      'gas', 'Gas readings (master-alerts)', 'Gas page',         $gasUrl, ['pageNumber' => 1, 'pageSize' => 1, 'fromDate' => $today, 'toDate' => $today]);
            $add('gas_summary',    'gas', 'CO₂ / PH₃ summary',            'Dashboard',        $cfg('co2_summary'));
            $add('gas_states',     'gas', 'States list',                  'Gas page filters', $cfg('master_alert_states', $gasUrl . '/states'));
            $add('gas_severe',     'gas', 'Severe today',   '', $gasUrl, ['pageNumber' => 1, 'pageSize' => 1, 'fromDate' => $today, 'toDate' => $today, 'alertType' => 'severe'],   ['aux' => true]);
            $add('gas_critical',   'gas', 'Critical today', '', $gasUrl, ['pageNumber' => 1, 'pageSize' => 1, 'fromDate' => $today, 'toDate' => $today, 'alertType' => 'critical'], ['aux' => true]);
            foreach ([1, 2, 3, 4] as $pg) {
                $add('gas_sample_' . $pg, 'gas', 'Sample page ' . $pg, '', $gasUrl, ['pageNumber' => $pg, 'pageSize' => 500, 'fromDate' => $today, 'toDate' => $today], ['aux' => true]);
            }

            /* Fire / Smoke / Rodent */
            $add('fns_dashboard', 'fns', 'Fire/Smoke/Rodent summary', 'Dashboard', $cfg('alert_dashboard'));
            foreach (['fire' => 'Fire detections', 'smoke' => 'Smoke detections', 'rodent' => 'Rodent detections'] as $t => $label) {
                $add('fns_' . $t, 'fns', $label, ucfirst($t) . ' page', $fnsUrl, ['detection_type' => $t, 'page' => 1, 'per_page' => 1]);
            }

            /* Lynkit */
            $lynkHeaders = ['secret_key' => $lynkKey, 'Content-Type' => 'application/json'];
            $lynkBody    = ['start_date' => $today, 'end_date' => $today, 'warehouse_id' => $lynkId ?: 'all'];
            $add('lynk_gate', 'lynkit', 'Gate & weighbridge activity', 'Warehouse detail page',
                'https://cwcunified.lynkit.in/api/warehouses/gate-wb-activity-series', [], ['method' => 'POST', 'body' => $lynkBody, 'headers' => $lynkHeaders]);
            $add('lynk_lock', 'lynkit', 'Smart lock activity (beta server)', 'Warehouse detail page',
                'https://betacwcuniversal.lynkit.in/api/warehouses/smart-lock-activity-series', [], ['method' => 'POST', 'body' => $lynkBody, 'headers' => $lynkHeaders]);
            if ($lynkBase && !in_array($lynkBase, ['https://cwcunified.lynkit.in', 'https://betacwcuniversal.lynkit.in'], true)) {
                $allBody = ['start_date' => $today, 'end_date' => $today, 'warehouse_id' => 'all'];
                $add('lynk_gate_svc', 'lynkit', 'Gate & weighbridge (LYNKIT_BASE_URL)', 'Lynkit service',
                    $lynkBase . '/api/warehouses/gate-wb-activity-series', [], ['method' => 'POST', 'body' => $allBody, 'headers' => $lynkHeaders]);
                $add('lynk_lock_svc', 'lynkit', 'Smart lock (LYNKIT_BASE_URL)', 'Lynkit service',
                    $lynkBase . '/api/warehouses/smart-lock-activity-series', [], ['method' => 'POST', 'body' => $allBody, 'headers' => $lynkHeaders]);
            }

            $build = function ($req, $p, $timeout) {
                $r = $req->connectTimeout(6)->timeout($timeout)->withoutVerifying()->acceptJson();
                if ($p['headers']) $r = $r->withHeaders($p['headers']);
                return $p['method'] === 'POST' ? $r->post($p['url'], $p['body'] ?? []) : $r->get($p['url'], $p['query']);
            };

            /* frsbag returns random HTTP 500s under concurrent load (verified) → its calls go one at a time */
            $SERIAL_HOSTS = ['frsbag.cwcnewiot.in'];
            $rounds = [0 => []]; $serialIdx = [];
            foreach ($P as $k => $p) {
                $h = parse_url($p['url'], PHP_URL_HOST);
                if (in_array($h, $SERIAL_HOSTS, true)) { $serialIdx[$h] = ($serialIdx[$h] ?? -1) + 1; $rounds[$serialIdx[$h]][] = $k; }
                else $rounds[0][] = $k;
            }
            ksort($rounds);
            $responses = [];
            foreach ($rounds as $keys) {
                $res = \Illuminate\Support\Facades\Http::pool(fn ($pool) => array_map(fn ($k) => $build($pool->as($k), $P[$k], $P[$k]['timeout']), $keys));
                foreach ($keys as $k) $responses[$k] = $res[$k] ?? null;
            }

            /* One retry, alone, for server errors / dropped connections → "down" vs "unstable" */
            $firstFail = []; $retries = 0;
            foreach ($responses as $k => $r) {
                $bad = $r instanceof \Throwable || $r === null || ($r instanceof \Illuminate\Http\Client\Response && $r->serverError());
                if (!$bad || $retries >= 10) continue;
                $retries++;
                $firstFail[$k] = $r instanceof \Illuminate\Http\Client\Response ? 'error ' . $r->status()
                    : (stripos($r ? $r->getMessage() : '', 'timed out') !== false ? 'timeout' : 'connection failed');
                usleep(300000);
                $retryTimeout = $P[$k]['timeout'] > $AM_TIMEOUT ? $P[$k]['timeout'] : 12;   /* big downloads keep their long timeout */
                try { $responses[$k] = $build(\Illuminate\Support\Facades\Http::withOptions([]), $P[$k], $retryTimeout); }
                catch (\Throwable $e) { $responses[$k] = $e; }
            }

            $isList = fn ($a) => is_array($a) && ($a === [] || array_keys($a) === range(0, count($a) - 1));
            $rowsOf = function ($j) use ($isList) {
                if ($isList($j)) return $j;
                if (!is_array($j)) return [];
                foreach (['data', 'logs', 'items', 'results', 'value', 'rows', 'records'] as $k) {
                    if (isset($j[$k]) && $isList($j[$k])) return $j[$k];
                    if (isset($j[$k]) && is_array($j[$k])) foreach (['data', 'items', 'rows'] as $k2) {
                        if (isset($j[$k][$k2]) && $isList($j[$k][$k2])) return $j[$k][$k2];
                    }
                }
                return [];
            };
            $TS_KEYS = ['timestamp', 'recordTime', 'regDate', 'latestReadingTime', 'created_at', 'createdAt', 'detected_at',
                'detection_time', 'detectedAt', 'alertDateTime', 'last_action_at', 'DateTime_of_action', 'transaction_time',
                'updated_at', 'polled_at', 'datetime', 'date_time'];
            $newestIn = function (array $rows) use ($TS_KEYS) {
                $best = null; $bestT = 0;
                foreach (array_slice($rows, 0, 3000) as $row) {
                    if (!is_array($row)) continue;
                    foreach ($TS_KEYS as $k) {
                        if (!empty($row[$k]) && is_string($row[$k]) && ($t = strtotime($row[$k])) && $t > $bestT) { $bestT = $t; $best = $row[$k]; }
                    }
                }
                return $best;
            };

            $KEEP = ['nms_warehouses', 'sack_region', 'frs_bulk', 'gas_sample_1', 'gas_sample_2', 'gas_sample_3', 'gas_sample_4'];
            $out = []; $json = [];
            foreach ($P as $k => $p) {
                $r = $responses[$k] ?? null;
                $row = ['key' => $k, 'group' => $p['group'], 'name' => $p['name'], 'used' => $p['used'], 'aux' => $p['aux'],
                    'method' => $p['method'], 'url' => preg_replace('#^https?://#', '', $p['url']),
                    'ok' => false, 'status' => null, 'ms' => null, 'bytes' => null, 'records' => null, 'latest' => null, 'error' => null];
                if ($r instanceof \Illuminate\Http\Client\Response) {
                    $row['status'] = $r->status();
                    $st = $r->transferStats ?? null;
                    if ($st) $row['ms'] = (int) round($st->getTransferTime() * 1000);
                    $body = $r->body();
                    $row['bytes'] = strlen($body);
                    $j = json_decode($body, true);
                    unset($body);
                    if (!$r->successful()) {
                        $row['error'] = 'Server replied with error ' . $r->status();
                    } elseif (!is_array($j)) {
                        $row['error'] = 'Reply is not data (HTML / text / empty)';
                    } elseif (($j['success'] ?? null) === false || ($j['error'] ?? null) === true || ($j['failed'] ?? null) === true) {
                        $msg = is_string($j['message'] ?? null) ? $j['message'] : (is_string($j['error'] ?? null) ? $j['error'] : '');
                        $row['error'] = 'API reported an error' . ($msg ? ': ' . mb_substr($msg, 0, 140) : '');
                    } else {
                        $row['ok'] = true;
                        $rows = $rowsOf($j);
                        $total = $j['totalCount'] ?? $j['totalRecords'] ?? $j['total'] ?? ($j['pagination']['total'] ?? null) ?? ($j['meta']['total'] ?? null);
                        $row['records'] = is_numeric($total) ? (int) $total : ($rows || $isList($j) ? count($rows) : null);
                        $row['latest']  = $newestIn($rows);
                        if (in_array($k, $KEEP, true)) $json[$k] = $rows;
                    }
                    unset($j, $rows);
                } elseif ($r instanceof \Throwable) {
                    $m = $r->getMessage();
                    if (stripos($m, 'timed out') !== false || stripos($m, 'timeout') !== false) { $row['error'] = "No reply within {$p['timeout']} s"; $row['ms'] = $p['timeout'] * 1000; }
                    elseif (stripos($m, 'resolve') !== false) $row['error'] = 'Host name could not be resolved (DNS)';
                    elseif (stripos($m, 'refused') !== false) $row['error'] = 'Connection refused';
                    elseif (stripos($m, 'SSL') !== false)     $row['error'] = 'SSL / certificate error';
                    else $row['error'] = 'Connection failed';
                } else {
                    $row['error'] = 'No response';
                }
                if (isset($firstFail[$k])) {
                    $row['retried'] = true; $row['firstError'] = $firstFail[$k];
                    if (!$row['ok']) $row['error'] .= ' (also failed on retry)';
                }
                $out[] = $row;
            }
            unset($responses);

            $newer = fn ($a, $b) => !$a ? $b : (!$b ? $a : (strtotime($b) > strtotime($a) ? $b : $a));

            /* NMS warehouse list */
            $nmsList = [];
            foreach ($json['nms_warehouses'] ?? [] as $w) {
                if (!is_array($w)) continue;
                $nmsList[] = ['id' => $w['warehouse_id'] ?? $w['id'] ?? null, 'name' => (string) ($w['warehouse_name'] ?? $w['name'] ?? ''),
                    'region' => (string) ($w['region_name'] ?? ''), 'on' => (int) ($w['online_cameras'] ?? 0), 'total' => (int) ($w['total_cameras'] ?? 0)];
            }

            /* FRS: newest detection per FRS warehouse id */
            $frsAgg = [];
            foreach ($json['frs_bulk'] ?? [] as $l) {
                if (!is_array($l)) continue;
                $name = trim((string) ($l['warehouse'] ?? ''));
                $id   = $l['warehouse_id'] ?? null;
                if ($id === null && $name === '') continue;
                $key  = $id !== null ? 'i' . $id : 'n' . mb_strtolower($name);
                $frsAgg[$key] ??= ['id' => $id, 'name' => $name, 'region' => (string) ($l['region'] ?? ''), 'ts' => null, 'count' => 0];
                $frsAgg[$key]['count']++;
                $frsAgg[$key]['ts'] = $newer($frsAgg[$key]['ts'], $l['timestamp'] ?? $l['created_at'] ?? null);
            }
            $frsLogCount = count($json['frs_bulk'] ?? []);
            unset($json['frs_bulk']);

            /* Sack: newest bag movement per sack/FRS warehouse id */
            $sackAgg = [];
            foreach ($json['sack_region'] ?? [] as $reg) {
                if (!is_array($reg) || in_array(trim((string) ($reg['region'] ?? '')), ['', 'Default_Region', 'gh'], true)) continue;
                foreach ($reg['warehouses'] ?? [] as $w) {
                    $id = $w['warehouse_id'] ?? null; $name = (string) ($w['warehouse_name'] ?? '');
                    $key = $id !== null ? 'i' . $id : 'n' . mb_strtolower($name);
                    $sackAgg[$key] ??= ['id' => $id, 'name' => $name, 'region' => strtoupper(trim((string) $reg['region'])), 'ts' => null, 'inB' => 0, 'outB' => 0];
                    $sackAgg[$key]['inB']  += (int) ($w['total_in_bags'] ?? 0);
                    $sackAgg[$key]['outB'] += (int) ($w['total_out_bags'] ?? 0);
                    $sackAgg[$key]['ts']    = $newer($sackAgg[$key]['ts'], $w['last_action_at'] ?? null);
                }
            }

            /* Gas: newest reading per location today (sampled) */
            $gasLocs = []; $gasSampled = 0;
            foreach ([1, 2, 3, 4] as $pg) {
                foreach ($json['gas_sample_' . $pg] ?? [] as $a) {
                    if (!is_array($a)) continue;
                    $gasSampled++;
                    $name = trim((string) ($a['locationName'] ?? $a['location'] ?? ''));
                    $id   = $a['locationId'] ?? $a['location_id'] ?? $a['locationID'] ?? null;
                    if ($name === '' && $id === null) continue;
                    $key = $id !== null ? 'i' . $id : 'n' . mb_strtolower($name);
                    $gasLocs[$key] ??= ['id' => $id, 'name' => $name, 'region' => (string) ($a['state'] ?? $a['city'] ?? ''), 'ts' => null, 'count' => 0];
                    $gasLocs[$key]['count']++;
                    $gasLocs[$key]['ts'] = $newer($gasLocs[$key]['ts'], $a['recordTime'] ?? $a['regDate'] ?? $a['latestReadingTime'] ?? null);
                }
            }
            unset($json);

            /* ID map from warehouse_id_maps — column names detected, not assumed */
            $idMap = ['cols' => null, 'rows' => [], 'error' => null];
            try {
                $cols  = \Illuminate\Support\Facades\Schema::getColumnListing('warehouse_id_maps');
                $idCols = array_values(array_filter($cols, fn ($c) => !preg_match('/name|code|_at$/i', $c)));
                $pick  = function (array $res) use ($idCols) { foreach ($res as $re) foreach ($idCols as $c) if (preg_match($re, $c)) return $c; return null; };
                $cN = in_array('nms_id', $cols, true) ? 'nms_id' : $pick(['/^nms/i']);
                $cF = $pick(['/^frs_?wh_?id$/i', '/^frs_?warehouse_?id$/i', '/^frs.*(wh|warehouse)/i', '/^frs_?id$/i']);
                $cL = in_array('location_id', $cols, true) ? 'location_id' : $pick(['/^(iot_)?loc(ation)?_?id$/i']);
                $cW = in_array('warehouse_name', $cols, true) ? 'warehouse_name' : null;
                if ($cN) {
                    $sel = array_values(array_unique(array_filter([$cN, $cF, $cL, $cW])));
                    foreach (\Illuminate\Support\Facades\DB::table('warehouse_id_maps')->whereNotNull($cN)->get($sel) as $m) {
                        $idMap['rows'][] = ['nms' => $m->$cN, 'frs' => $cF ? $m->$cF : null, 'loc' => $cL ? $m->$cL : null, 'name' => $cW ? $m->$cW : null];
                    }
                    $idMap['cols'] = ['nms' => $cN, 'frs' => $cF, 'loc' => $cL, 'name' => $cW];
                } else {
                    $idMap['error'] = 'warehouse_id_maps has no NMS id column';
                }
            } catch (\Throwable $e) {
                $idMap['error'] = 'warehouse_id_maps could not be read';
            }

            $result = [
                'ts'          => time(),
                'at'          => now()->toIso8601String(),
                'timeout'     => $AM_TIMEOUT,
                'probes'      => $out,
                'nmsList'     => $nmsList,
                'frsAgg'      => array_values($frsAgg),
                'frsLogCount' => $frsLogCount,
                'sackAgg'     => array_values($sackAgg),
                'gasLocs'     => array_values($gasLocs),
                'gasSampled'  => $gasSampled,
                'idMap'       => $idMap,
                'lynkReal'    => (bool) $lynkId,
                'lynkKeySet'  => $lynkKey !== '',
            ];
            $AMC::put($CK, $result, 3600);

            /* History: one compact entry per real check, kept 24 h */
            $hist = $AMC::get($HK, []);
            if (!is_array($hist)) $hist = [];
            $entry = ['t' => $result['ts'], 'r' => []];
            foreach ($out as $p) {
                if (!$p['aux']) $entry['r'][$p['key']] = [$p['ok'] ? (!empty($p['retried']) ? 2 : 1) : 0, $p['ms']];
            }
            $hist[] = $entry;
            $hist = array_values(array_filter($hist, fn ($e) => ($e['t'] ?? 0) > time() - 86400));
            if (count($hist) > 1500) $hist = array_slice($hist, -1500);
            $AMC::put($HK, $hist, 172800);

            $cached = $result;
        } catch (\Throwable $e) {
            $amProbe = ['fatal' => 'Server-side check failed: ' . mb_substr($e->getMessage(), 0, 200)];
        }
    }
    if ($lock) { try { $lock->release(); } catch (\Throwable $e) {} }

    if ($amProbe === null) {
        if (!is_array($cached)) {
            $amProbe = ['fatal' => 'No check result is available yet — please try again in a minute.'];
        } else {
            $amProbe = $cached;
            $amProbe['cacheAge'] = max(0, time() - $cached['ts']);

            /* History summary for the browser */
            $hist = $AMC::get($HK, []);
            if (!is_array($hist)) $hist = [];
            $groupOf = [];
            foreach ($cached['probes'] as $p) $groupOf[$p['key']] = $p['group'];
            $perKey = []; $groupUp = []; $timeline = [];
            foreach ($hist as $i => $e) {
                $gLv = [];
                foreach (($e['r'] ?? []) as $k => $v) {
                    [$s, $ms] = $v;
                    if (!isset($perKey[$k])) $perKey[$k] = ['checks' => 0, 'ok' => 0, 'unstable' => 0, 'fail' => 0, 'msSum' => 0, 'msN' => 0, 'series' => [], 'lastFail' => null];
                    $perKey[$k]['checks']++;
                    if ($s === 1) $perKey[$k]['ok']++; elseif ($s === 2) $perKey[$k]['unstable']++; else { $perKey[$k]['fail']++; $perKey[$k]['lastFail'] = $e['t']; }
                    if ($s !== 0 && $ms !== null) { $perKey[$k]['msSum'] += $ms; $perKey[$k]['msN']++; }
                    $perKey[$k]['series'][] = [$e['t'], $s, $ms];
                    $g = $groupOf[$k] ?? null;
                    if ($g) $gLv[$g] = max($gLv[$g] ?? 0, $s === 0 ? 2 : ($s === 2 ? 1 : 0));
                }
                foreach ($gLv as $g => $lv) {
                    $groupUp[$g] ??= ['checks' => 0, 'allOk' => 0, 'anyFail' => 0];
                    $groupUp[$g]['checks']++;
                    if ($lv === 0) $groupUp[$g]['allOk']++;
                    if ($lv === 2) $groupUp[$g]['anyFail']++;
                }
                $timeline[] = ['t' => $e['t'], 'g' => $gLv];
            }
            foreach ($perKey as $k => $v) {
                $perKey[$k]['avgMs'] = $v['msN'] ? (int) round($v['msSum'] / $v['msN']) : null;
                $perKey[$k]['series'] = array_slice($v['series'], -40);
                unset($perKey[$k]['msSum'], $perKey[$k]['msN']);
            }
            $amProbe['history'] = [
                'checks'   => count($hist),
                'since'    => $hist[0]['t'] ?? null,
                'perKey'   => $perKey,
                'groupUp'  => $groupUp,
                'timeline' => array_slice($timeline, -48),
            ];
        }
    }
}
@endphp

@if($amProbe !== null)
<script type="application/json" id="probeData">{!! json_encode($amProbe, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE) !!}</script>
@endif

<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&family=IBM+Plex+Mono:wght@400;600;700&display=swap" rel="stylesheet">

<style>
.am{--bg:#f0f2f8;--text:#0f172a;--sub:#475569;--muted:#94a3b8;--border:#e2e8f0;
--green:#059669;--green-l:#ecfdf5;--green-b:#a7f3d0;
--amber:#b45309;--amber-l:#fffbeb;--amber-b:#fde68a;
--red:#dc2626;--red-l:#fef2f2;--red-b:#fecaca;
--grey:#64748b;--grey-l:#f1f5f9;--grey-b:#e2e8f0;
--blue:#2563eb;--r:12px;background:var(--bg);padding-bottom:48px}
.am *{box-sizing:border-box;margin:0;padding:0;font-family:'Inter',-apple-system,sans-serif}

.am-hero{background:linear-gradient(135deg,#0c1445,#1e3a8a);border-radius:16px;padding:22px 26px;margin-bottom:18px;color:#fff;display:flex;align-items:center;gap:16px;flex-wrap:wrap}
.am-hero-title{font-size:22px;font-weight:900;letter-spacing:-.4px}
.am-verdict{font-size:14px;font-weight:600;margin-top:6px;color:rgba(255,255,255,.85)}
.am-hero-right{margin-left:auto;display:flex;align-items:center;gap:12px;flex-wrap:wrap}
.am-hero-meta{font-size:11px;color:rgba(255,255,255,.5);text-align:right;line-height:1.7}
.am-hero-meta b{color:rgba(255,255,255,.85);font-weight:600}
.am-refresh{display:inline-flex;align-items:center;gap:6px;padding:9px 16px;background:#fff;color:#1e3a8a;border:none;border-radius:8px;font-size:12px;font-weight:800;cursor:pointer}
.am-refresh:disabled{opacity:.6;cursor:wait}
.spin{animation:spin .7s linear infinite;display:inline-block}
@keyframes spin{to{transform:rotate(360deg)}}

.am-h{font-size:13px;font-weight:800;color:var(--text);margin:0 0 4px;display:flex;align-items:center;gap:8px}
.am-hs{font-size:12px;color:var(--sub);margin-bottom:12px}
.am-sec{margin-bottom:24px}

.am-sources{display:grid;grid-template-columns:repeat(auto-fill,minmax(270px,1fr));gap:14px}
.am-src{background:#fff;border:1.5px solid var(--border);border-radius:var(--r);padding:16px 18px;box-shadow:0 2px 8px rgba(0,0,0,.04);display:flex;flex-direction:column;gap:9px}
.am-src.s-ok{border-top:4px solid #22c55e}.am-src.s-warn{border-top:4px solid #f59e0b}.am-src.s-err{border-top:4px solid #ef4444}.am-src.s-load{border-top:4px solid var(--border)}
.am-src-top{display:flex;align-items:center;gap:10px}
.am-src-ico{width:36px;height:36px;border-radius:9px;display:flex;align-items:center;justify-content:center;font-size:17px;flex-shrink:0}
.am-src-name{font-size:14px;font-weight:800;color:var(--text)}
.am-src-what{font-size:11px;color:var(--muted);margin-top:1px}
.am-src-state{font-size:15px;font-weight:800}
.am-src-why{font-size:12px;color:var(--sub);line-height:1.5}
.am-src-facts{display:grid;grid-template-columns:repeat(3,1fr);gap:8px;border-top:1px solid #f1f5f9;padding-top:10px;margin-top:auto}
.am-fact-v{font-family:'IBM Plex Mono',monospace;font-size:14px;font-weight:700;color:var(--text)}
.am-fact-l{font-size:9.5px;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:var(--muted);margin-top:2px}
.c-ok{color:var(--green)}.c-warn{color:var(--amber)}.c-err{color:var(--red)}.c-load{color:var(--muted)}
.am-tl-wrap{font-size:9.5px;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:var(--muted)}
.am-tl{display:flex;gap:2px;height:14px;margin-top:4px}
.am-tl i{flex:1;border-radius:2px;min-width:3px;max-width:10px}
.tl-0{background:#22c55e}.tl-1{background:#f59e0b}.tl-2{background:#ef4444}.tl-x{background:#e2e8f0}

.am-att{background:#fff;border:1.5px solid var(--border);border-radius:var(--r);overflow:hidden}
.am-att-item{display:flex;gap:12px;align-items:flex-start;padding:12px 18px;border-bottom:1px solid #f1f5f9;font-size:13px;color:var(--text);line-height:1.5}
.am-att-item:last-child{border-bottom:none}
.am-att-item>i{font-size:17px;flex-shrink:0;margin-top:1px}
.am-att-item small{display:block;color:var(--sub);font-size:11.5px}
.am-att-item a{color:var(--blue);font-weight:700;cursor:pointer;text-decoration:none;font-size:11.5px}

.am-controls{display:flex;align-items:center;gap:10px;flex-wrap:wrap;margin-bottom:10px}
.am-input{padding:8px 12px;border:1.5px solid var(--border);border-radius:8px;font-size:13px;background:#fff;color:var(--text);outline:none}
.am-input:focus{border-color:var(--blue)}
.am-check{display:inline-flex;align-items:center;gap:6px;font-size:12px;font-weight:600;color:var(--sub);cursor:pointer;user-select:none}
.am-check input{accent-color:var(--blue)}
.am-btn{margin-left:auto;display:inline-flex;align-items:center;gap:6px;padding:8px 14px;background:#fff;color:#334155;border:1.5px solid var(--border);border-radius:8px;font-size:12px;font-weight:700;cursor:pointer}
.am-btn:hover{background:#f8fafc}
.am-tbl-card{background:#fff;border:1.5px solid var(--border);border-radius:var(--r);overflow:hidden}
.am-tbl-wrap{max-height:560px;overflow:auto}
.am-tbl{width:100%;border-collapse:collapse}
.am-tbl thead th{background:#f8fafc;color:var(--sub);font-size:10px;font-weight:800;text-transform:uppercase;letter-spacing:.06em;padding:10px 14px;border-bottom:1.5px solid var(--border);text-align:left;white-space:nowrap;position:sticky;top:0;z-index:2}
.am-tbl thead th small{display:block;text-transform:none;letter-spacing:0;font-weight:600;color:var(--muted);font-size:10px}
.am-tbl tbody td{padding:9px 14px;font-size:12.5px;border-bottom:1px solid #f1f5f9;color:var(--text);vertical-align:middle}
.am-tbl tbody tr:hover td{background:#fafbfc}
.am-tbl tr.grp td{background:#f8fafc;font-size:11px;font-weight:800;color:var(--sub);text-transform:uppercase;letter-spacing:.05em;padding:7px 14px;position:sticky;top:37px;z-index:1}
.am-tbl-foot{padding:9px 14px;font-size:11.5px;color:var(--muted);border-top:1.5px solid var(--border);background:#f8fafc;line-height:1.6}
.am-url{font-family:'IBM Plex Mono',monospace;font-size:10.5px;color:var(--muted);word-break:break-all}
.chip{display:inline-flex;align-items:center;gap:5px;padding:3px 9px;border-radius:10px;font-size:11.5px;font-weight:700;border:1.5px solid;white-space:nowrap}
.k-ok  {background:var(--green-l);color:var(--green);border-color:var(--green-b)}
.k-warn{background:var(--amber-l);color:var(--amber);border-color:var(--amber-b)}
.k-err {background:var(--red-l);color:var(--red);border-color:var(--red-b)}
.k-none{background:var(--grey-l);color:var(--grey);border-color:var(--grey-b)}
.rt{display:flex;align-items:center;gap:8px;min-width:140px}
.rt-bar{flex:1;height:6px;background:#f1f5f9;border-radius:3px;overflow:hidden;min-width:50px}
.rt-bar div{height:100%;border-radius:3px}
.rt-v{font-family:'IBM Plex Mono',monospace;font-size:12px;font-weight:700;white-space:nowrap;min-width:52px;text-align:right}
.h24{display:flex;align-items:center;gap:10px;white-space:nowrap}
.h24-t{font-family:'IBM Plex Mono',monospace;font-size:11.5px;line-height:1.4}
.am-legend{display:flex;gap:14px;flex-wrap:wrap;font-size:11.5px;color:var(--sub);margin-bottom:10px;align-items:center}
.am-empty{text-align:center;padding:28px;color:var(--muted);font-size:12.5px;font-weight:600}
.am-loader{display:flex;align-items:center;justify-content:center;padding:28px;gap:8px;color:var(--muted);font-size:12.5px;font-weight:600}
.am-spin{width:16px;height:16px;border:2.5px solid var(--border);border-top-color:var(--blue);border-radius:50%;animation:spin .7s linear infinite}
.am-wh-link{color:var(--text);text-decoration:none}
</style>

<div class="am">

<div class="am-hero">
    <div>
        <div class="am-hero-title"><i class="ri-pulse-line" style="margin-right:8px"></i>API Data Monitor</div>
        <div class="am-verdict" id="verdict">Checking data sources…</div>
    </div>
    <div class="am-hero-right">
        <div class="am-hero-meta">
            Results from: <b id="lastChecked">—</b><br>
            <span id="nextRefresh"></span>
        </div>
        <button class="am-refresh" id="refreshBtn" onclick="runChecks(true)"><i class="ri-refresh-line" id="refreshIco"></i> Check now</button>
    </div>
</div>

<div class="am-sec">
    <div class="am-h"><i class="ri-plug-line"></i> 1. Are the data sources working?</div>
    <div class="am-hs">One card per system. "Working" = every API of that system answered and new data is arriving. The bar at the bottom shows the last checks (green OK, amber unstable/slow, red failed).</div>
    <div class="am-sources" id="sources"></div>
</div>

<div class="am-sec">
    <div class="am-h"><i class="ri-alarm-warning-line"></i> 2. What needs attention</div>
    <div class="am-hs">Problems found now and over the last 24 hours, most serious first.</div>
    <div class="am-att" id="attention"><div class="am-loader"><div class="am-spin"></div> Checking…</div></div>
</div>

<div class="am-sec" id="apiSec">
    <div class="am-h"><i class="ri-timer-flash-line"></i> 3. Every API — response time</div>
    <div class="am-hs">Each API the application uses, called from the server exactly as the pages call it. "Last 24 h" shows how often it worked, its average speed and the trend (red dots = failed checks).</div>
    <div class="am-legend">
        <span><span class="chip k-ok">Fast</span> under 2 s</span>
        <span><span class="chip k-warn">Slow / Unstable</span> 2 – 5 s, or failed once then worked</span>
        <span><span class="chip k-err">Very slow / Failed</span> over 5 s or no answer</span>
    </div>
    <div class="am-controls">
        <label class="am-check"><input type="checkbox" id="apiOnlyBad" onchange="renderApiTable()"> Only show APIs with problems</label>
        <button class="am-btn" onclick="exportApiCsv()"><i class="ri-download-2-line"></i> Export CSV</button>
    </div>
    <div class="am-tbl-card">
        <div class="am-tbl-wrap">
            <table class="am-tbl">
                <thead><tr>
                    <th>Status</th>
                    <th>API</th>
                    <th>Used by</th>
                    <th>HTTP</th>
                    <th>Response time<small>this check</small></th>
                    <th>Last 24 h<small>worked · average · trend</small></th>
                    <th>Data returned</th>
                </tr></thead>
                <tbody id="apiBody"><tr><td colspan="7"><div class="am-loader"><div class="am-spin"></div> Calling every API from the server — the first check can take up to ~40 s…</div></td></tr></tbody>
            </table>
        </div>
        <div class="am-tbl-foot" id="apiFoot"></div>
    </div>
</div>

<div class="am-sec" id="whSec">
    <div class="am-h"><i class="ri-building-4-line"></i> 4. Status of each warehouse</div>
    <div class="am-hs">One row per warehouse. Each column shows when that system last sent data for it. Systems are linked to NMS warehouses by ID (warehouse_id_maps), then by name.</div>
    <div class="am-legend">
        <span><span class="chip k-ok">Green</span> today / all OK</span>
        <span><span class="chip k-warn">Amber</span> 1–3 days old / some cameras offline</span>
        <span><span class="chip k-err">Red</span> over 3 days old / all cameras offline</span>
        <span><span class="chip k-none">Grey</span> no data seen — system may not be installed there</span>
    </div>
    <div class="am-controls">
        <input type="text" class="am-input" id="q" placeholder="Search warehouse…" style="width:220px" oninput="debouncedRender()">
        <select class="am-input" id="regionSel" onchange="renderTable()"><option value="">All regions</option></select>
        <select class="am-input" id="colSel" onchange="renderTable()">
            <option value="">Any problem</option>
            <option value="cams">Camera problems</option>
            <option value="frs">Face recognition problems</option>
            <option value="sack">Bag counting problems</option>
        </select>
        <label class="am-check"><input type="checkbox" id="onlyProblems" checked onchange="renderTable()"> Only show warehouses with problems</label>
        <button class="am-btn" onclick="exportCsv()"><i class="ri-download-2-line"></i> Export CSV</button>
    </div>
    <div class="am-tbl-card">
        <div class="am-tbl-wrap">
            <table class="am-tbl">
                <thead><tr>
                    <th>Warehouse</th>
                    <th>Region</th>
                    <th>Cameras<small>NMS · online / total</small></th>
                    <th>Face recognition<small>FRS · last detection</small></th>
                    <th>Bag counting<small>Sack · last bag movement</small></th>
                    <th>Gas sensors<small>CO₂ / PH₃ · last reading today</small></th>
                    <th>Overall</th>
                </tr></thead>
                <tbody id="whBody"><tr><td colspan="7"><div class="am-loader"><div class="am-spin"></div> Loading warehouses…</div></td></tr></tbody>
            </table>
        </div>
        <div class="am-tbl-foot" id="whFoot"></div>
    </div>
</div>

</div>

<script>
const GAS_PAGE         = '{{ route("gas.alerts.index") }}';
const PROBE_TIMEOUT_MS = 150000;
const AUTO_MS          = 5 * 60 * 1000;
const DAY = 24, STALE_HRS = 72;
const FAST_MS = 2000, SLOW_MS = 5000;

const fN  = n => new Intl.NumberFormat('en-IN').format(Math.round(n || 0));
const g   = id => document.getElementById(id);
const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const sec = ms => ms == null ? '—' : (ms / 1000).toFixed(ms < 10000 ? 2 : 1) + ' s';
const fmtBytes = b => b == null ? '' : b < 1024 ? b + ' B' : b < 1048576 ? (b / 1024).toFixed(0) + ' KB' : (b / 1048576).toFixed(1) + ' MB';
const pct = (a, b) => b ? Math.round(a / b * 1000) / 10 : null;

const GROUPS = [
    { id:'nms',    name:'NMS',                   what:'Camera & network status',               icon:'ri-router-line',         color:'#3b82f6', bg:'#eff6ff' },
    { id:'cctv',   name:'CCTV Camera API',       what:'Camera summary, by region / warehouse', icon:'ri-camera-line',         color:'#0891b2', bg:'#ecfeff' },
    { id:'frs',    name:'Face Recognition',      what:'FRS detection logs',                    icon:'ri-shield-user-line',    color:'#7c3aed', bg:'#f5f3ff' },
    { id:'sack',   name:'Bag Counting',          what:'Sack IN / OUT movements',               icon:'ri-shopping-bag-3-line', color:'#d97706', bg:'#fffbeb' },
    { id:'gas',    name:'Gas Sensors',           what:'CO₂ / PH₃ readings & alerts',           icon:'ri-cloud-windy-line',    color:'#059669', bg:'#ecfdf5' },
    { id:'fns',    name:'Fire · Smoke · Rodent', what:'AI detections (FNS)',                   icon:'ri-fire-line',           color:'#dc2626', bg:'#fef2f2' },
    { id:'lynkit', name:'Lynkit',                what:'Gate, weighbridge & smart lock',        icon:'ri-lock-2-line',         color:'#475569', bg:'#f1f5f9' },
];

let src = { probe: { loading:true } };
let warehouses = [], matchStats = null;
let running = false, nextRunAt = 0;

/* ───────── Load the shared server-side check (same page, ?probe=1) ───────── */
async function loadProbe(fresh) {
    const u = new URL(location.href);
    u.searchParams.set('probe', '1');
    if (fresh) u.searchParams.set('fresh', '1');
    const ctrl = new AbortController();
    const timer = setTimeout(() => ctrl.abort(), PROBE_TIMEOUT_MS);
    try {
        const r = await fetch(u.toString(), { credentials:'same-origin', signal: ctrl.signal, headers:{ 'Accept':'text/html' } });
        if (!r.ok) throw new Error(`the monitor page returned error ${r.status}`);
        const doc = new DOMParser().parseFromString(await r.text(), 'text/html');
        const el = doc.getElementById('probeData');
        if (!el) throw new Error('no check results came back (session may have expired — reload the page)');
        const d = JSON.parse(el.textContent);
        if (d.fatal) throw new Error(d.fatal);
        return d;
    } catch (e) {
        if (e.name === 'AbortError') throw new Error('the server-side check took longer than ' + PROBE_TIMEOUT_MS / 1000 + ' s');
        throw e;
    } finally { clearTimeout(timer); }
}

/* ───────── Time helpers ───────── */
const hrsSince = ts => ts ? (Date.now() - new Date(ts).getTime()) / 36e5 : NaN;
function ageText(ts) {
    const h = hrsSince(ts);
    if (isNaN(h)) return 'No data';
    if (h < 0)    return 'Just now';
    if (h < 1)    return Math.max(1, Math.round(h * 60)) + ' min ago';
    if (h < DAY)  return Math.round(h) + ' h ago';
    const d = Math.floor(h / DAY);
    return d === 1 ? '1 day ago' : d + ' days ago';
}
function ageLevel(ts) { const h = hrsSince(ts); return isNaN(h) ? -1 : h <= DAY ? 0 : h <= STALE_HRS ? 1 : 2; }
const fmtTs  = ts => { const d = new Date(ts); return ts && !isNaN(d) ? d.toLocaleString('en-IN',{day:'2-digit',month:'short',year:'numeric',hour:'2-digit',minute:'2-digit'}) : ''; };
const fmtUnix = t => new Date(t * 1000).toLocaleTimeString('en-IN', { hour:'2-digit', minute:'2-digit' });
const newest = (a, b) => !a ? b : !b ? a : (new Date(b) > new Date(a) ? b : a);
const LV_CLS = { '-1':'k-none', 0:'k-ok', 1:'k-warn', 2:'k-err' };

/* ───────── Probe accessors ───────── */
const probeReady  = () => !src.probe.loading || !!src.probe.data;
const probeOk     = () => !!src.probe.data;
const D           = () => src.probe.data;
const probes      = () => probeOk() ? D().probes : [];
const probe       = key => probes().find(p => p.key === key);
const groupProbes = id => probes().filter(p => p.group === id && !p.aux);
const unstable    = p => p.ok && p.retried;
const speedLv     = p => !p.ok ? 2 : Math.max(p.retried ? 1 : 0, p.ms == null ? 0 : p.ms <= FAST_MS ? 0 : p.ms <= SLOW_MS ? 1 : 2);
const H           = () => D()?.history || null;
const hKey        = key => H()?.perKey?.[key] || null;
const gasOk       = () => probes().some(p => p.key.startsWith('gas_sample_') && p.ok);
const dataOk      = key => probe(key)?.ok;

/* ───────── Name helpers ───────── */
const norm = s => (s || '').toLowerCase().replace(/[^a-z0-9\s]/g, ' ').replace(/\s+/g, ' ').trim();
const STOP = new Set(['warehouse','central','cwc','godown','region','regional','office','complex','unit','new','old','road','cfs','icd']);
const tokens = s => norm(s).split(' ').filter(x => x.length > 3 && !STOP.has(x));
const sig    = s => tokens(s).sort((a, b) => b.length - a.length)[0];
/* true when two names plausibly describe the same place (used to double-check ID matches) */
function namesAgree(a, b) {
    const na = norm(a), nb = norm(b);
    if (!na || !nb || na === nb || na.includes(nb) || nb.includes(na)) return true;
    const tb = new Set(tokens(b));
    return tokens(a).some(t => tb.has(t));
}

/* ───────── One row per NMS warehouse, joined by ID first ───────── */
function buildWarehouses() {
    warehouses = []; matchStats = null;
    if (!probeOk()) return;
    const d = D();
    const rows = new Map(), byNmsId = new Map(), byName = new Map(), orphans = new Map();
    (d.nmsList || []).forEach(w => {
        const key = 'nms:' + (w.id ?? norm(w.name));
        if (rows.has(key)) return;
        const r = { key, nmsId:w.id, name:w.name, region:w.region || '—', inNms:true, cams:{ on:w.on, total:w.total }, frs:null, sack:null, gas:null };
        rows.set(key, r);
        if (w.id != null) byNmsId.set(String(w.id), r);
        byName.set(norm(w.name), r);
    });

    const frsToNms = new Map(), locToNms = new Map(), mapName = new Map();
    (d.idMap?.rows || []).forEach(m => {
        if (m.nms == null) return;
        const n = String(m.nms);
        if (m.frs != null && m.frs !== '') frsToNms.set(String(m.frs), n);
        if (m.loc != null && m.loc !== '') locToNms.set(String(m.loc), n);
        if (m.name) mapName.set(norm(m.name), n);
    });

    matchStats = { frs:{ id:0, name:0, similar:0, none:0, idRejected:0 }, sack:{ id:0, name:0, similar:0, none:0, idRejected:0 }, gas:{ id:0, name:0, similar:0, none:0, idRejected:0 } };

    const attach = (items, field, idToNms) => {
        const st = matchStats[field];
        items.forEach(v => {
            let r = null, how = null;
            /* 1. by ID through warehouse_id_maps — only accepted if the names also agree */
            if (v.id != null && idToNms.has(String(v.id))) {
                const cand = byNmsId.get(idToNms.get(String(v.id)));
                if (cand && namesAgree(cand.name, v.name)) { r = cand; how = 'id'; }
                else if (cand) st.idRejected++;
            }
            /* 2. by exact name (NMS name, or the name stored in warehouse_id_maps) */
            if (!r) {
                const k = norm(v.name);
                r = byName.get(k) || (mapName.has(k) ? byNmsId.get(mapName.get(k)) : null) || null;
                if (r) how = 'name';
            }
            /* 3. by a distinctive word in the name */
            if (!r) {
                const s = sig(v.name);
                if (s) for (const x of rows.values()) {
                    if (x.inNms && !x[field] && (' ' + norm(x.name) + ' ').includes(' ' + s + ' ')) { r = x; how = 'similar'; break; }
                }
            }
            if (r) {
                st[how]++;
                if (!r[field] || new Date(v.ts) > new Date(r[field].ts)) r[field] = { ...v, how };
                return;
            }
            st.none++;
            if (field === 'gas') return;
            const ok = norm(v.name) || field + ':' + v.id;
            let o = orphans.get(ok);
            if (!o) { o = { key:'x:' + ok, name:v.name || ('#' + v.id), region:v.region || '—', inNms:false, cams:null, frs:null, sack:null, gas:null }; orphans.set(ok, o); rows.set(o.key, o); }
            o[field] = { ...v, how:null };
        });
    };
    if (dataOk('frs_bulk'))    attach(d.frsAgg  || [], 'frs',  frsToNms);
    if (dataOk('sack_region')) attach(d.sackAgg || [], 'sack', frsToNms);   /* sack uses the same FRS warehouse ids */
    if (gasOk())               attach(d.gasLocs || [], 'gas',  locToNms);

    warehouses = [...rows.values()].map(w => {
        w.lv = {
            cams: !w.cams || !w.cams.total ? -1 : w.cams.on === 0 ? 2 : w.cams.on < w.cams.total ? 1 : 0,
            frs:  w.frs  ? ageLevel(w.frs.ts)  : -1,
            sack: w.sack ? ageLevel(w.sack.ts) : -1,
            gas:  w.gas  ? 0 : -1,
        };
        w.worst = Math.max(w.lv.cams, w.lv.frs, w.lv.sack, w.lv.gas);
        return w;
    });
}

/* ───────── Small visuals ───────── */
function sparkline(series) {
    if (!series || series.length < 2) return '';
    const W = 90, Hh = 22, n = series.length;
    const max = Math.max(1, ...series.map(x => x[2] || 0));
    const pts = series.map((x, i) => [i / (n - 1) * W, x[2] == null ? Hh - 2 : Hh - 2 - (x[2] / max) * (Hh - 6)]);
    const path = pts.map((p, i) => (i ? 'L' : 'M') + p[0].toFixed(1) + ' ' + p[1].toFixed(1)).join(' ');
    const dots = series.map((x, i) => x[1] === 0 ? `<circle cx="${pts[i][0].toFixed(1)}" cy="3" r="2.3" fill="#ef4444"/>`
        : x[1] === 2 ? `<circle cx="${pts[i][0].toFixed(1)}" cy="3" r="2.3" fill="#f59e0b"/>` : '').join('');
    return `<svg width="${W}" height="${Hh}" viewBox="0 0 ${W} ${Hh}" style="display:block;overflow:visible"><path d="${path}" fill="none" stroke="#94a3b8" stroke-width="1.3"/>${dots}</svg>`;
}
function timelineFor(groupId) {
    const tl = H()?.timeline || [];
    if (!tl.length) return '';
    const cells = tl.map(e => {
        const lv = e.g[groupId];
        const label = lv == null ? 'not checked' : ['all OK', 'unstable / slow', 'failed'][lv];
        return `<i class="tl-${lv ?? 'x'}" title="${fmtUnix(e.t)} — ${label}"></i>`;
    }).join('');
    return `<div class="am-tl-wrap">Last ${tl.length} check${tl.length > 1 ? 's' : ''}<div class="am-tl">${cells}</div></div>`;
}
function groupUptime(id) {
    const u = H()?.groupUp?.[id];
    return u && u.checks ? { pct: pct(u.checks - u.anyFail, u.checks), checks: u.checks, fails: u.anyFail } : null;
}

/* ───────── 1. Source cards ───────── */
const ST = {
    load: '<span class="c-load"><i class="ri-loader-4-line spin"></i> Checking…</span>',
    ok:   t => `<span class="c-ok"><i class="ri-checkbox-circle-fill"></i> ${t || 'Working'}</span>`,
    warn: t => `<span class="c-warn"><i class="ri-error-warning-fill"></i> ${t}</span>`,
    err:  t => `<span class="c-err"><i class="ri-close-circle-fill"></i> ${t || 'Not responding'}</span>`,
};

function cardFor(gr) {
    if (!probeReady()) return { cls:'load', state:ST.load, why:'Waiting for the server check…', facts:[] };
    if (!probeOk())    return { cls:'err', state:ST.err('Unknown'), why:'The server-side check did not complete.', facts:[] };

    const ps = groupProbes(gr.id), failed = ps.filter(p => !p.ok), flaky = ps.filter(unstable);
    const slowest = ps.reduce((m, p) => p.ms != null && (!m || p.ms > m.ms) ? p : m, null);
    const facts = baseFacts(gr.id, ps, failed, slowest);
    if (ps.length && failed.length === ps.length) return { cls:'err', state:ST.err(), why:`Could not get data: ${esc(failed[0].error)}.`, facts };

    let cls = 'ok', state = ST.ok(), why = '';
    if (failed.length) { cls = 'warn'; state = ST.warn(`Partly working — ${failed.length} of ${ps.length} APIs failing`); }
    const d = D();

    if (gr.id === 'nms') {
        const list = d.nmsList || [];
        const on = list.reduce((a, w) => a + w.on, 0), tot = list.reduce((a, w) => a + w.total, 0);
        const p = tot ? Math.round(on / tot * 100) : 0;
        const allDown = list.filter(w => w.total > 0 && !w.on).length;
        why = list.length ? `${fN(on)} of ${fN(tot)} cameras online (${p}%).${allDown ? ` <b class="c-err">${fN(allDown)}</b> warehouse(s) have every camera offline.` : ''}` : '';
        if (!failed.length && list.length && p < 90) { cls = 'warn'; state = ST.warn('Working — many cameras offline'); }
    } else if (gr.id === 'frs' || gr.id === 'sack') {
        const okData = dataOk(gr.id === 'frs' ? 'frs_bulk' : 'sack_region');
        const items = (gr.id === 'frs' ? d.frsAgg : d.sackAgg) || [];
        const latestTs = items.reduce((a, v) => newest(a, v.ts), null);
        const today = items.filter(v => ageLevel(v.ts) === 0).length;
        const label = gr.id === 'frs' ? 'detection' : 'bag movement';
        if (!okData) why = 'The warehouse-level data could not be downloaded this time. ';
        else if (!items.length) why = `No ${label} records came back.`;
        else why = `Latest ${label} ${ageText(latestTs)}. ${fN(today)} of ${fN(items.length)} warehouses sent data today.`;
        if (!failed.length && okData && (!items.length || ageLevel(latestTs) !== 0)) { cls = 'warn'; state = ST.warn('Answering, but no new data today'); }
    } else if (gr.id === 'gas') {
        const t = probe('gas_today'), sv = probe('gas_severe'), cr = probe('gas_critical');
        const latestTs = (d.gasLocs || []).reduce((a, l) => newest(a, l.ts), null);
        const n = t?.ok ? t.records : null;
        why = n == null ? 'Could not count today\'s readings.'
            : n === 0 ? '<b class="c-warn">No readings received today.</b>'
            : `${fN(n)} readings today from ${fN((d.gasLocs || []).length)}+ locations${latestTs ? ', latest ' + ageText(latestTs) : ''}.`;
        if (sv?.ok || cr?.ok) why += ` Today: <b class="c-err">${fN(cr?.records)}</b> critical, <b class="c-warn">${fN(sv?.records)}</b> severe.`;
        if (!failed.length && n === 0) { cls = 'warn'; state = ST.warn('Answering, but no readings today'); }
    } else if (gr.id === 'fns') {
        const parts = ['fire', 'smoke', 'rodent'].map(t => { const p = probe('fns_' + t); return p?.ok ? `${t} ${p.latest ? ageText(p.latest) : '—'}` : null; }).filter(Boolean);
        why = parts.length ? `Latest detection — ${parts.join(' · ')}.` : '';
    } else if (gr.id === 'lynkit') {
        why = !d.lynkKeySet ? '<b class="c-warn">LYNKIT secret key is not configured on the server.</b>'
            : d.lynkReal ? 'Tested with a real warehouse linked to Lynkit, for today.' : 'No warehouse has a lynk_id — tested with warehouse_id = all.';
    } else if (gr.id === 'cctv') {
        why = failed.length ? '' : `All ${ps.length} camera APIs answered.`;
    }

    if (failed.length) why = `Failing: ${failed.map(p => `<b>${esc(p.name)}</b> (${esc(p.error)})`).join(', ')}. ` + why;
    if (!failed.length && cls === 'ok' && flaky.length) { cls = 'warn'; state = ST.warn('Working, but unstable'); }
    if (flaky.length) why = `Unstable: ${flaky.map(p => `<b>${esc(p.name)}</b>`).join(', ')} failed the first time and worked on retry. ` + why;
    if (!failed.length && cls === 'ok' && slowest && slowest.ms > SLOW_MS) { cls = 'warn'; state = ST.warn('Working, but slow'); }
    const up = groupUptime(gr.id);
    if (cls === 'ok' && up && up.checks >= 5 && up.pct < 95) { cls = 'warn'; state = ST.warn('Working now, but failed often today'); }

    return { cls, state, why, facts };
}

function baseFacts(groupId, ps, failed, slowest) {
    if (!ps.length) return [];
    const cl = ms => ms == null ? '' : ms <= FAST_MS ? 'c-ok' : ms <= SLOW_MS ? 'c-warn' : 'c-err';
    const up = groupUptime(groupId);
    const upCls = !up ? '' : up.pct >= 99 ? 'c-ok' : up.pct >= 95 ? 'c-warn' : 'c-err';
    return [
        [`<span class="${failed.length ? 'c-err' : 'c-ok'}">${ps.length - failed.length}</span><span style="font-size:11px;color:var(--muted)">/${ps.length}</span>`, 'APIs OK now'],
        [`<span class="${cl(slowest?.ms)}">${sec(slowest?.ms)}</span>`, 'Slowest reply'],
        [up ? `<span class="${upCls}" title="${up.fails} failed out of ${up.checks} checks">${up.pct}%</span>` : '—', 'Worked (24 h)'],
    ];
}

function renderSources() {
    g('sources').innerHTML = GROUPS.map(gr => {
        const c = cardFor(gr);
        return `<div class="am-src s-${c.cls}">
            <div class="am-src-top">
                <div class="am-src-ico" style="background:${gr.bg};color:${gr.color}"><i class="${gr.icon}"></i></div>
                <div><div class="am-src-name">${gr.name}</div><div class="am-src-what">${gr.what}</div></div>
            </div>
            <div class="am-src-state">${c.state}</div>
            <div class="am-src-why">${c.why || ''}</div>
            ${c.facts.length ? `<div class="am-src-facts">${c.facts.map(([v, l]) => `<div><div class="am-fact-v">${v}</div><div class="am-fact-l">${l}</div></div>`).join('')}</div>` : ''}
            ${probeOk() ? timelineFor(gr.id) : ''}
        </div>`;
    }).join('');
}

/* ───────── 2. Attention ───────── */
function renderAttention() {
    const items = [];
    const push = (sev, ico, text, sub, action) => items.push({ sev, ico, text, sub, action });
    const gName = id => GROUPS.find(x => x.id === id)?.name;

    if (probeReady() && !probeOk()) push(4, 'ri-close-circle-fill c-err', '<b>The server-side API check could not run.</b>', esc(src.probe.error));

    GROUPS.forEach(gr => {
        const ps = groupProbes(gr.id), failed = ps.filter(p => !p.ok);
        if (failed.length) push(failed.length === ps.length ? 4 : 3, 'ri-close-circle-fill c-err',
            `<b>${gr.name}</b>: ${failed.length === ps.length ? 'all' : failed.length + ' of ' + ps.length} API${failed.length > 1 ? 's are' : ' is'} not working.`,
            failed.map(p => `${esc(p.name)} — ${esc(p.error)}`).join(' · ') + `. Pages affected: ${esc([...new Set(failed.map(p => p.used).filter(Boolean))].join(', '))}.`,
            `<a onclick="jump('apiSec')">See API table ↓</a>`);
        const up = groupUptime(gr.id);
        if (up && up.checks >= 5 && up.pct < 95 && !failed.length) push(2, 'ri-history-line c-warn',
            `<b>${gr.name}</b> works now, but <b>failed in ${up.fails} of ${up.checks} checks</b> in the last 24 h (${up.pct}% working).`,
            'An intermittent problem — users will sometimes see errors or empty data on its pages.');
    });

    const flaky = probes().filter(p => !p.aux && unstable(p));
    if (flaky.length) push(2, 'ri-refresh-line c-warn', `<b>${flaky.length}</b> API${flaky.length > 1 ? 's are' : ' is'} <b>unstable</b> — failed the first time, worked on retry.`,
        flaky.map(p => `${esc(p.name)} (${gName(p.group)}, ${esc(p.firstError)})`).join(' · ')
        + '. Usually the server is overloaded — e.g. the FRS server returns error 500 when it gets several requests at the same time.',
        `<a onclick="g('apiOnlyBad').checked=true;renderApiTable();jump('apiSec')">Show them ↓</a>`);

    const slow = probes().filter(p => !p.aux && p.ok && p.ms > SLOW_MS).sort((a, b) => b.ms - a.ms);
    if (slow.length) push(2, 'ri-timer-line c-warn', `<b>${slow.length}</b> API${slow.length > 1 ? 's are' : ' is'} very slow (over ${SLOW_MS / 1000} s).`,
        slow.slice(0, 6).map(p => `${esc(p.name)} (${gName(p.group)}) ${sec(p.ms)}`).join(' · ') + (slow.length > 6 ? ' …' : '') + '. Pages using them will load slowly.',
        `<a onclick="g('apiOnlyBad').checked=true;renderApiTable();jump('apiSec')">Show slow APIs ↓</a>`);

    const slower = probes().filter(p => {
        if (p.aux || !p.ok || p.ms <= FAST_MS) return false;
        const prev = (hKey(p.key)?.series || []).slice(0, -1).filter(x => x[1] !== 0 && x[2] != null);
        if (prev.length < 3) return false;
        p._usual = prev.reduce((a, x) => a + x[2], 0) / prev.length;
        return p.ms > p._usual * 2;
    });
    if (slower.length) push(1, 'ri-line-chart-line c-warn', `<b>${slower.length}</b> API${slower.length > 1 ? 's are' : ' is'} more than twice as slow as usual.`,
        slower.map(p => `${esc(p.name)}: ${sec(p.ms)} (usually ${sec(p._usual)})`).join(' · '));

    const count = (col, lv) => warehouses.filter(w => w.lv[col] === lv).length;
    const add = (col, sev, lv, text, sub) => { const n = count(col, lv); if (n) push(sev, sev >= 2 ? 'ri-error-warning-fill c-err' : 'ri-time-fill c-warn', text(n), sub, `<a onclick="showProblems('${col}')">Show these warehouses ↓</a>`); };
    const pl = (n, a, b) => n > 1 ? a : b;
    if (probeOk() && (D().nmsList || []).length) {
        add('cams', 2, 2, n => `<b>${fN(n)}</b> warehouse${pl(n, 's have', ' has')} <b>all cameras offline</b>.`, 'No video is reaching NMS from these sites — check power / network / NVR.');
        add('cams', 1, 1, n => `<b>${fN(n)}</b> warehouse${pl(n, 's have', ' has')} some cameras offline.`, 'Partially working — a few cameras are down.');
    }
    if (dataOk('frs_bulk')) {
        add('frs', 2, 2, n => `<b>${fN(n)}</b> warehouse${pl(n, 's have', ' has')} sent <b>no face-recognition data for over 3 days</b>.`, 'The FRS camera or its software at these sites has probably stopped.');
        add('frs', 1, 1, n => `<b>${fN(n)}</b> warehouse${pl(n, 's', '')}: face recognition quiet for 1–3 days.`, 'Could be a holiday / closed site, or the start of a fault.');
    }
    if (dataOk('sack_region')) {
        add('sack', 2, 2, n => `<b>${fN(n)}</b> warehouse${pl(n, 's have', ' has')} recorded <b>no bag movement for over 3 days</b>.`, 'Either no stock moved, or the bag counting camera stopped reporting.');
        add('sack', 1, 1, n => `<b>${fN(n)}</b> warehouse${pl(n, 's', '')}: no bag movement for 1–3 days.`, 'Often normal (no trucks), but worth a look if it continues.');
    }
    if (probeOk()) {
        const cr = probe('gas_critical'), sv = probe('gas_severe');
        if (cr?.ok && cr.records > 0) push(2, 'ri-alarm-warning-fill c-err', `Gas sensors raised <b>${fN(cr.records)} critical</b>${sv?.ok ? ` and <b>${fN(sv.records)} severe</b>` : ''} readings today.`,
            'These are actual CO₂ / PH₃ alerts from the warehouses, not an API fault.', `<a href="${GAS_PAGE}">Open Gas page →</a>`);
        const t = probe('gas_today');
        if (t?.ok && t.records === 0) push(3, 'ri-error-warning-fill c-err', '<b>Gas sensors have sent no readings today.</b>', 'The gas API answers, but no sensor data has arrived since midnight.');
        if (!D().lynkKeySet) push(2, 'ri-key-2-line c-warn', '<b>Lynkit secret key is not configured</b> on the server.', 'Gate, weighbridge and smart-lock tiles will fail.');
        if (D().idMap?.error) push(1, 'ri-links-line c-warn', `Warehouse ID matching is off: ${esc(D().idMap.error)}.`, 'Warehouses are being matched by name only.');
        else if (D().idMap?.cols && !D().idMap.cols.frs) push(0, 'ri-information-fill', 'No FRS warehouse-id column was found in warehouse_id_maps.', 'FRS and Bag Counting are matched by name only.');
    }
    const unlinked = warehouses.filter(w => !w.inNms).length;
    if (unlinked && probeOk()) push(0, 'ri-information-fill', `<b>${fN(unlinked)}</b> FRS / Bag Counting warehouse${pl(unlinked, 's', '')} could not be linked to any NMS warehouse.`,
        'They appear as extra rows marked "not in NMS". Adding them to warehouse_id_maps will link them.');

    items.sort((a, b) => b.sev - a.sev);
    if (!items.length) {
        g('attention').innerHTML = !running
            ? `<div class="am-att-item"><i class="ri-checkbox-circle-fill c-ok"></i><div><b>Everything looks good.</b><small>Every API answered quickly and every warehouse sent data recently.</small></div></div>`
            : `<div class="am-loader"><div class="am-spin"></div> Checking…</div>`;
        return;
    }
    g('attention').innerHTML = items.map(i => `<div class="am-att-item"><i class="${i.ico}"></i><div>${i.text}<small>${i.sub || ''}</small>${i.action || ''}</div></div>`).join('');
}

/* ───────── 3. API table ───────── */
function renderApiTable() {
    if (!probeReady()) return;
    if (!probeOk()) {
        g('apiBody').innerHTML = `<tr><td colspan="7"><div class="am-empty" style="color:var(--red)"><i class="ri-close-circle-line" style="font-size:22px;display:block;margin-bottom:6px"></i>${esc(src.probe.error)}</div></td></tr>`;
        g('apiFoot').textContent = '';
        return;
    }
    const onlyBad = g('apiOnlyBad').checked;
    const all = probes().filter(p => !p.aux);
    const maxMs = Math.max(SLOW_MS, ...all.map(p => p.ms || 0));
    let html = '';
    GROUPS.forEach(gr => {
        let ps = all.filter(p => p.group === gr.id);
        if (onlyBad) ps = ps.filter(p => { const h = hKey(p.key); return speedLv(p) > 0 || (h && h.fail > 0); });
        if (!ps.length) return;
        html += `<tr class="grp"><td colspan="7"><i class="${gr.icon}" style="color:${gr.color}"></i> ${gr.name}</td></tr>`;
        ps.forEach(p => {
            const lv = speedLv(p);
            const chip = !p.ok ? '<span class="chip k-err"><i class="ri-close-circle-fill"></i> Failed</span>'
                : unstable(p) ? `<span class="chip k-warn" title="Failed the first time (${esc(p.firstError)}), worked when retried"><i class="ri-refresh-line"></i> Unstable</span>`
                : lv === 0 ? '<span class="chip k-ok"><i class="ri-checkbox-circle-fill"></i> OK</span>'
                : lv === 1 ? '<span class="chip k-warn"><i class="ri-timer-line"></i> Slow</span>'
                : '<span class="chip k-err"><i class="ri-timer-line"></i> Very slow</span>';
            const color = lv === 0 ? '#22c55e' : lv === 1 ? '#f59e0b' : '#ef4444';

            const h = hKey(p.key);
            let h24 = '<span style="color:var(--muted);font-size:11.5px">first check</span>';
            if (h && h.checks) {
                const up = pct(h.ok + h.unstable, h.checks);
                const upCls = up >= 99 ? 'c-ok' : up >= 95 ? 'c-warn' : 'c-err';
                const failTxt = h.fail ? ` · <span class="c-err">${h.fail} failed</span>` : '';
                h24 = `<div class="h24"><div class="h24-t" title="${h.ok} OK · ${h.unstable} unstable · ${h.fail} failed${h.lastFail ? ' · last failure ' + fmtUnix(h.lastFail) : ''}"><b class="${upCls}">${up}%</b> <span style="color:var(--muted)">of ${h.checks}</span><br>avg ${sec(h.avgMs)}${failTxt}</div>${sparkline(h.series)}</div>`;
            }
            const dataTxt = !p.ok ? `<span class="c-err" style="font-weight:600">${esc(p.error)}</span>`
                : ([p.records != null ? `${fN(p.records)} records` : null, p.latest ? `newest ${ageText(p.latest)}` : null, fmtBytes(p.bytes)].filter(Boolean).join(' · ') || '—')
                  + (unstable(p) ? `<div class="c-warn" style="font-weight:600;font-size:11px">First try failed (${esc(p.firstError)}) — worked on retry</div>` : '');
            html += `<tr>
                <td>${chip}</td>
                <td><div style="font-weight:700">${esc(p.name)}</div><div class="am-url">${p.method} ${esc(p.url)}</div></td>
                <td style="color:var(--sub);font-size:12px">${esc(p.used || '—')}</td>
                <td style="font-family:'IBM Plex Mono',monospace;font-weight:700;color:${p.status && p.status < 400 ? 'var(--green)' : 'var(--red)'}">${p.status ?? '—'}</td>
                <td><div class="rt"><div class="rt-bar"><div style="width:${p.ms != null ? Math.max(2, p.ms / maxMs * 100) : 0}%;background:${color}"></div></div><span class="rt-v" style="color:${color}">${sec(p.ms)}</span></div></td>
                <td>${h24}</td>
                <td style="font-size:12px;color:var(--sub)" title="${esc(fmtTs(p.latest))}">${dataTxt}</td>
            </tr>`;
        });
    });
    g('apiBody').innerHTML = html || `<tr><td colspan="7"><div class="am-empty"><i class="ri-checkbox-circle-line c-ok" style="font-size:22px;display:block;margin-bottom:6px"></i>No API has had a problem in the last 24 hours.</div></td></tr>`;
    const ok = all.filter(p => p.ok).length, okMs = all.filter(p => p.ok && p.ms != null).map(p => p.ms);
    const avg = okMs.length ? okMs.reduce((a, b) => a + b, 0) / okMs.length : null;
    const hh = H();
    g('apiFoot').innerHTML = `${ok} of ${all.length} APIs working · average reply ${sec(avg)} · each API given up to ${D().timeout} s · measured from the server at ${new Date(D().at).toLocaleTimeString('en-IN')}`
        + (hh?.checks ? `<br>History: ${fN(hh.checks)} check${hh.checks > 1 ? 's' : ''} since ${new Date(hh.since * 1000).toLocaleString('en-IN', { day:'2-digit', month:'short', hour:'2-digit', minute:'2-digit' })} (a check is recorded whenever someone has this page open, at most once a minute)` : '');
}

/* ───────── 4. Warehouse table ───────── */
const HOW = { id:'matched by ID (warehouse_id_maps)', name:'matched by name', similar:'matched by similar name' };
function cellCams(w) {
    if (!probeOk())    return '<span class="chip k-none">…</span>';
    if (!dataOk('nms_warehouses')) return '<span class="chip k-none">Unavailable</span>';
    if (!w.cams)       return '<span class="chip k-none">Not in NMS</span>';
    if (!w.cams.total) return '<span class="chip k-none">No cameras</span>';
    return `<span class="chip ${LV_CLS[w.lv.cams]}">${fN(w.cams.on)} / ${fN(w.cams.total)} online</span>`;
}
function cellAge(w, col) {
    if (!probeOk()) return '<span class="chip k-none">…</span>';
    const ok = col === 'gas' ? gasOk() : dataOk(col === 'frs' ? 'frs_bulk' : 'sack_region');
    if (!ok) return '<span class="chip k-none">Unavailable</span>';
    const v = w[col];
    if (!v) return `<span class="chip k-none">${col === 'gas' ? 'Not seen today' : 'No data'}</span>`;
    const extra = col === 'sack' ? ` · IN ${fN(v.inB)} / OUT ${fN(v.outB)}` : col === 'gas' ? ` · ${fN(v.count)} readings in sample` : ` · ${fN(v.count)} detections in window`;
    const how = v.how ? ` · ${HOW[v.how]}${v.how !== 'id' && norm(v.name) !== norm(w.name) ? ` "${v.name}"` : ''}` : '';
    const mark = v.how === 'similar' ? ' <span title="Matched by similar name — add this warehouse to warehouse_id_maps to link it by ID" style="opacity:.6">≈</span>' : '';
    return `<span class="chip ${LV_CLS[w.lv[col]]}" title="${esc(fmtTs(v.ts) + extra + how)}">${ageText(v.ts)}${mark}</span>`;
}
function overall(w) {
    if (w.worst === 2) return '<span class="chip k-err"><i class="ri-error-warning-fill"></i> Problem</span>';
    if (w.worst === 1) return '<span class="chip k-warn"><i class="ri-time-fill"></i> Check</span>';
    if (w.worst === 0) return '<span class="chip k-ok"><i class="ri-checkbox-circle-fill"></i> OK</span>';
    return '<span class="chip k-none">No data</span>';
}
function filteredRows() {
    const q = norm(g('q').value), reg = g('regionSel').value, col = g('colSel').value, only = g('onlyProblems').checked;
    const lvOf = w => col ? w.lv[col] : w.worst;
    return warehouses.filter(w => (!q || norm(w.name).includes(q)) && (!reg || w.region === reg) && (!only || lvOf(w) >= 1))
        .sort((a, b) => lvOf(b) - lvOf(a) || (a.region || '').localeCompare(b.region || '') || a.name.localeCompare(b.name));
}
function renderTable() {
    if (!probeReady()) return;
    if (!probeOk()) { g('whBody').innerHTML = `<tr><td colspan="7"><div class="am-empty">Warehouse data is not available — the server check failed.</div></td></tr>`; g('whFoot').textContent = ''; return; }
    const rows = filteredRows();
    g('whBody').innerHTML = rows.length ? rows.map(w => `<tr>
        <td style="font-weight:700">${w.inNms && w.nmsId != null ? `<a class="am-wh-link" href="/nms/warehouses/${encodeURIComponent(w.nmsId)}" title="Open warehouse detail">${esc(w.name)}</a>` : esc(w.name)}${w.inNms ? '' : ' <span style="font-size:10px;color:var(--muted);font-weight:600">(not in NMS)</span>'}</td>
        <td style="color:var(--sub)">${esc(w.region)}</td>
        <td>${cellCams(w)}</td><td>${cellAge(w, 'frs')}</td><td>${cellAge(w, 'sack')}</td><td>${cellAge(w, 'gas')}</td>
        <td>${overall(w)}</td>
    </tr>`).join('') : `<tr><td colspan="7"><div class="am-empty">${g('onlyProblems').checked ? '<i class="ri-checkbox-circle-line c-ok" style="font-size:22px;display:block;margin-bottom:6px"></i>No warehouses with problems for this selection.' : 'No warehouses match.'}</div></td></tr>`;

    const p = warehouses.filter(w => w.worst === 2).length, c = warehouses.filter(w => w.worst === 1).length;
    let foot = `Showing ${fN(rows.length)} of ${fN(warehouses.length)} warehouses · ${fN(p)} with a problem · ${fN(c)} to check · hover a chip for the exact time and how it was matched`;
    if (matchStats) {
        const m = (label, s) => `${label}: ${fN(s.id)} by ID · ${fN(s.name)} by name · ${fN(s.similar)} by similar name · ${fN(s.none)} not linked${s.idRejected ? ` · ${fN(s.idRejected)} ID matches rejected (names disagree)` : ''}`;
        foot += `<br>Linking — ${m('FRS', matchStats.frs)}<br>Linking — ${m('Bag counting', matchStats.sack)}<br>Linking — ${m('Gas', matchStats.gas)}`;
        const cols = D().idMap?.cols;
        if (cols) foot += `<br>warehouse_id_maps columns used: NMS = ${esc(cols.nms)}, FRS/Sack = ${esc(cols.frs || 'none found')}, Gas = ${esc(cols.loc || 'none found')}`;
    }
    if (gasOk()) foot += ` · gas based on ${fN(D().gasSampled)} readings sampled today`;
    g('whFoot').innerHTML = foot;
}
function fillRegions() {
    const sel = g('regionSel'), cur = sel.value;
    const regions = [...new Set(warehouses.map(w => w.region).filter(r => r && r !== '—'))].sort();
    sel.innerHTML = '<option value="">All regions</option>' + regions.map(r => `<option ${r === cur ? 'selected' : ''}>${esc(r)}</option>`).join('');
}
function jump(id) { g(id).scrollIntoView({ behavior:'smooth', block:'start' }); }
function showProblems(col) {
    g('colSel').value = col; g('onlyProblems').checked = true; g('q').value = ''; g('regionSel').value = '';
    renderTable(); jump('whSec');
}

function renderVerdict() {
    const el = g('verdict');
    if (!probeReady()) { el.textContent = 'Checking every API — the first check can take up to ~40 seconds…'; return; }
    if (!probeOk())    { el.textContent = '⚠ Server-side API check failed: ' + src.probe.error; return; }
    const all = probes().filter(p => !p.aux);
    const downGroups = GROUPS.filter(gr => groupProbes(gr.id).some(p => !p.ok)).map(gr => gr.name);
    const slow = all.filter(p => p.ok && p.ms > SLOW_MS).length;
    const prob = warehouses.filter(w => w.worst === 2).length, chk = warehouses.filter(w => w.worst === 1).length;
    const parts = [downGroups.length ? `⚠ Problems with ${downGroups.join(', ')}.` : `✓ All ${all.length} APIs are answering.`];
    if (slow) parts.push(`${slow} slow.`);
    parts.push(prob || chk ? `${fN(prob)} warehouse${prob === 1 ? '' : 's'} with a problem, ${fN(chk)} to check.` : 'No warehouse problems found.');
    el.textContent = parts.join(' ');
}

function renderFreshness() {
    if (!probeOk()) return;
    const age = Math.round((D().cacheAge || 0) + (Date.now() - (src.probe.loadedAt || Date.now())) / 1000);
    const at = new Date(Date.now() - age * 1000).toLocaleTimeString('en-IN', { hour:'2-digit', minute:'2-digit', second:'2-digit' });
    g('lastChecked').textContent = age < 5 ? `${at} (just checked)` : `${at} (${age} s ago, shared)`;
}

function renderAll() { buildWarehouses(); renderSources(); renderAttention(); renderApiTable(); fillRegions(); renderTable(); renderVerdict(); renderFreshness(); }

/* ───────── Run ───────── */
async function runChecks(fresh = false) {
    if (running) return;
    running = true;
    g('refreshBtn').disabled = true; g('refreshIco').classList.add('spin');
    src.probe = { ...src.probe, loading:true };
    try {
        const data = await loadProbe(fresh);
        src.probe = { loading:false, ok:true, data, loadedAt: Date.now() };
    } catch (e) {
        console.warn('[API Monitor]', e);
        src.probe = { loading:false, ok:false, error:e.message || String(e), data:null };
    }
    running = false;
    renderAll();
    g('refreshBtn').disabled = false; g('refreshIco').classList.remove('spin');
    nextRunAt = Date.now() + AUTO_MS;
}

/* ───────── CSV ───────── */
function downloadCsv(rows, name) {
    const cell = v => { const s = String(v ?? ''); return /[",\n]/.test(s) ? '"' + s.replace(/"/g, '""') + '"' : s; };
    const blob = new Blob(['﻿' + rows.map(r => r.map(cell).join(',')).join('\r\n')], { type:'text/csv;charset=utf-8' });
    const a = document.createElement('a');
    a.href = URL.createObjectURL(blob); a.download = `${name}-${new Date().toISOString().slice(0, 10)}.csv`;
    document.body.appendChild(a); a.click(); a.remove();
    setTimeout(() => URL.revokeObjectURL(a.href), 1000);
}
function exportCsv() {
    const lvTxt = l => ({ '-1':'No data', 0:'OK', 1:'Check', 2:'Problem' })[l];
    const out = [['Warehouse','Region','In NMS','Cameras online','Cameras total','Camera status','FRS last detection','FRS status','FRS linked by','Bag last movement','Bag status','Bag linked by','Gas last reading today','Overall']];
    filteredRows().forEach(w => out.push([w.name, w.region, w.inNms ? 'Yes' : 'No', w.cams?.on ?? '', w.cams?.total ?? '', lvTxt(w.lv.cams),
        fmtTs(w.frs?.ts), lvTxt(w.lv.frs), w.frs?.how || '', fmtTs(w.sack?.ts), lvTxt(w.lv.sack), w.sack?.how || '', fmtTs(w.gas?.ts), lvTxt(w.worst)]));
    downloadCsv(out, 'warehouse-data-status');
}
function exportApiCsv() {
    const out = [['System','API','Method','URL','Used by','Status now','HTTP','Response ms','Checks 24h','Worked % 24h','Failed 24h','Avg ms 24h','Records','Newest data','Error']];
    probes().filter(p => !p.aux).forEach(p => {
        const h = hKey(p.key);
        out.push([GROUPS.find(x => x.id === p.group)?.name, p.name, p.method, p.url, p.used,
            !p.ok ? 'Failed' : unstable(p) ? 'Unstable' : ['OK','Slow','Very slow'][speedLv(p)],
            p.status ?? '', p.ms ?? '', h?.checks ?? '', h ? pct(h.ok + h.unstable, h.checks) : '', h?.fail ?? '', h?.avgMs ?? '',
            p.records ?? '', p.latest || '', p.error || '']);
    });
    downloadCsv(out, 'api-response-times');
}

/* ───────── Auto-refresh every 5 min (paused while tab hidden) ───────── */
let rt; function debouncedRender() { clearTimeout(rt); rt = setTimeout(renderTable, 150); }
setInterval(() => {
    const el = g('nextRefresh');
    if (running || !nextRunAt) { el.textContent = running ? 'Checking…' : ''; return; }
    const left = Math.max(0, nextRunAt - Date.now());
    if (!left && !document.hidden) { runChecks(false); return; }
    el.innerHTML = `Auto-refresh in <b>${Math.floor(left / 60000)}:${String(Math.floor(left % 60000 / 1000)).padStart(2, '0')}</b>`;
    renderFreshness();
}, 1000);

renderSources();
runChecks(false);
</script>
@endsection
