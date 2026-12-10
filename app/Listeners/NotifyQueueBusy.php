<?php

namespace App\Listeners;

use Illuminate\Queue\Events\QueueBusy;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class NotifyQueueBusy
{
    const CACHE_KEY = 'queue_busy_notified';
    const CACHE_TTL = 1800;

    public function handle(QueueBusy $event): void
    {
        if (!config('logging.channels.slack.url')) {
            return;
        }

        try {
            if (Cache::has(self::CACHE_KEY)) {
                Cache::put(self::CACHE_KEY, true, self::CACHE_TTL);
                return;
            }

            Log::channel('slack')->error(":inbox_tray: Ci sono {$event->size} email in coda :inbox_tray:");

            Cache::put(self::CACHE_KEY, true, self::CACHE_TTL);
        } catch (\Exception $e) {
            Log::warning("Queue busy listener exception: " . $e->getCode() . " " . $e->getMessage());
        }
    }
}
