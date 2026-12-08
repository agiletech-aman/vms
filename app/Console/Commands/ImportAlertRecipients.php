<?php

namespace App\Console\Commands;

use App\Models\AlertMailRecipient;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

/**
 * Adds every active NMS warehouse's manager e-mail as an alert mail recipient.
 * New e-mails get all groups switched on; existing recipients keep their settings
 * (only an empty name is filled in). Nothing is deleted.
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
            $byEmail[$email][] = trim((string) ($wh['warehouse_name'] ?? ''));
        }

        $added = $named = 0;
        foreach ($byEmail as $email => $names) {
            $name = mb_substr(implode(', ', array_unique(array_filter($names))), 0, 255);
            $existing = AlertMailRecipient::where('email', $email)->first();

            if ($existing) {
                if (!$existing->name && $name) {
                    $named++;
                    $this->option('dry-run') || $existing->update(['name' => $name]);
                }
                continue;
            }

            $added++;
            $this->line("+ {$email} ({$name})");
            $this->option('dry-run') || AlertMailRecipient::create([
                'name' => $name, 'email' => $email,
                'gas' => true, 'camera' => true, 'face' => true, 'active' => true,
            ]);
        }

        $prefix = $this->option('dry-run') ? '[dry run] would add' : 'Added';
        $this->info("{$prefix} {$added} recipient(s); filled name on {$named}; "
            . (count($byEmail) - $added) . ' already present; skipped ' . $skipped . ' inactive/no-email warehouse(s)');

        return self::SUCCESS;
    }
}
