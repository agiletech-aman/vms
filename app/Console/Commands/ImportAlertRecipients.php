<?php

namespace App\Console\Commands;

use App\Models\AlertMailRecipient;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Adds every active NMS warehouse's manager e-mail as an alert mail recipient.
 * New e-mails become "Warehouse Manager" recipients limited to their own
 * warehouses (matched to the local warehouses table by NMS id or name), with all
 * groups switched on. A warehouse with no local match is skipped with a warning,
 * and a manager none of whose warehouses match is not added, so a manager never
 * receives every warehouse's data. Existing recipients keep their settings (only
 * an empty name is filled in). Nothing is deleted.
 */
class ImportAlertRecipients extends Command
{
    protected $signature = 'alerts:import-recipients {--dry-run : Only show what would be added}';
    protected $description = 'Import active NMS warehouse manager e-mails as alert mail recipients';

    public function handle(): int
    {
        $url = rtrim(config('external-apis.nms_api_base', 'https://nms.cwcnewcctv.in/api/nms/v1'), '/') . '/warehouses';

        try {
            $response = Http::acceptJson()->connectTimeout(5)->timeout(60)->get($url);
        } catch (\Throwable $e) {
            $this->error('NMS API error: ' . $e->getMessage());
            return self::FAILURE;
        }
        if (!$response->successful()) {
            $this->error('NMS API failed with HTTP ' . $response->status());
            return self::FAILURE;
        }

        // One recipient per e-mail; a manager of several warehouses gets their names joined.
        $byEmail = [];
        $skipped = 0;
        foreach ($response->json('data') ?? [] as $wh) {
            $email = strtolower(trim((string) ($wh['manager_email'] ?? '')));
            if (empty($wh['is_active']) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $skipped++;
                continue;
            }
            $byEmail[$email][] = $wh;
        }

        $added = $named = $unmatched = 0;
        foreach ($byEmail as $email => $warehouses) {
            $names = array_map(fn ($wh) => trim((string) ($wh['warehouse_name'] ?? '')), $warehouses);
            $name = mb_substr(implode(', ', array_unique(array_filter($names))), 0, 255);
            $existing = AlertMailRecipient::where('email', $email)->first();

            if ($existing) {
                if (!$existing->name && $name) {
                    $named++;
                    $this->option('dry-run') || $existing->update(['name' => $name]);
                }
                continue;
            }

            $ids = [];
            foreach ($warehouses as $wh) {
                $id = $this->localWarehouseId($wh);
                if ($id === null) {
                    $label = trim((string) ($wh['warehouse_name'] ?? '')) ?: ('NMS #' . ($wh['id'] ?? '?'));
                    Log::warning('Alert recipient import: warehouse not found locally, skipped', ['email' => $email, 'warehouse' => $label]);
                    $this->warn("  ! {$email}: warehouse \"{$label}\" not found locally, skipped");
                    continue;
                }
                $ids[] = $id;
            }
            if ($ids === []) {
                $unmatched++;
                continue;
            }

            $added++;
            $this->line("+ {$email} ({$name})");
            $this->option('dry-run') || AlertMailRecipient::create([
                'name' => $name, 'email' => $email,
                'scope' => AlertMailRecipient::SCOPE_WAREHOUSE, 'warehouse_ids' => array_values(array_unique($ids)),
                'gas' => true, 'camera' => true, 'face' => true, 'active' => true,
            ]);
        }

        $prefix = $this->option('dry-run') ? '[dry run] would add' : 'Added';
        $this->info("{$prefix} {$added} recipient(s); filled name on {$named}; "
            . (count($byEmail) - $added - $unmatched) . ' already present; ' . $unmatched . ' not added (no warehouse found locally); skipped '
            . $skipped . ' inactive/no-email warehouse(s)');

        return self::SUCCESS;
    }

    /** The local `warehouses` id for an NMS warehouse: by NMS id when that column exists, else by name. */
    private function localWarehouseId(array $wh): ?int
    {
        if (!empty($wh['id']) && Schema::hasColumn('warehouses', 'nms_id')) {
            $id = DB::table('warehouses')->where('nms_id', $wh['id'])->value('id');
            if ($id) {
                return (int) $id;
            }
        }

        $name = strtolower(trim((string) ($wh['warehouse_name'] ?? '')));
        if ($name === '') {
            return null;
        }
        $id = DB::table('warehouses')->whereRaw('LOWER(TRIM(warehouse)) = ?', [$name])->value('id');

        return $id ? (int) $id : null;
    }
}
