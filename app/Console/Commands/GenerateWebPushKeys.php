<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Minishlink\WebPush\VAPID;

/**
 * Prints a new VAPID key pair for browser push. Paste it into .env yourself;
 * the command never writes files. Replacing the keys signs everyone out of
 * push: each browser must turn notifications on again.
 */
final class GenerateWebPushKeys extends Command
{
    protected $signature = 'webpush:keys';

    protected $description = 'Generate a VAPID key pair for browser push notifications (prints to the terminal only)';

    public function handle(): int
    {
        $keys = VAPID::createVapidKeys();
        $this->line('VAPID_PUBLIC_KEY='.$keys['publicKey']);
        $this->line('VAPID_PRIVATE_KEY='.$keys['privateKey']);
        $this->newLine();
        $this->comment('Add these to .env (keep the private key secret). Existing browser subscriptions stop working if you replace the keys.');

        return self::SUCCESS;
    }
}
