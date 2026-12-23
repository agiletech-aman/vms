<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

/**
 * Issues a Sanctum API token for a user (the project already uses auth:sanctum for its API).
 * The token sees exactly the warehouses that user sees in Alert Management.
 *
 *   php artisan api:token someone@example.com
 *   php artisan api:token someone@example.com --name=erp --revoke   (revoke that user's tokens with this name first)
 */
class CreateApiToken extends Command
{
    protected $signature = 'api:token {email} {--name=warehouse-api} {--revoke : delete this user\'s existing tokens with the same name first}';
    protected $description = 'Create a Sanctum bearer token for the warehouse APIs';

    public function handle(): int
    {
        $user = User::where('email', $this->argument('email'))->first();
        if (!$user) {
            $this->error('No user with that e-mail.');
            return self::FAILURE;
        }
        if ($this->option('revoke')) {
            $user->tokens()->where('name', $this->option('name'))->delete();
        }

        $token = $user->createToken($this->option('name'))->plainTextToken;
        $this->info("Token for {$user->name} (" . $user->getRoleNames()->implode(', ') . '):');
        $this->line($token);
        $this->comment('Shown only once. Send it as: Authorization: Bearer <token>');

        return self::SUCCESS;
    }
}
