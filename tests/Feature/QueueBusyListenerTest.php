<?php

namespace Tests\Feature;

use Tests\TestCase;
use Illuminate\Support\Carbon;
use Illuminate\Console\Scheduling\Schedule;
use App\Listeners\NotifyQueueBusy;
use Illuminate\Queue\Events\QueueBusy;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class QueueBusyListenerTest extends TestCase
{
    private function queueBusy(int $size = 501): QueueBusy
    {
        return new QueueBusy('redis', '{emails}', $size);
    }

    public function testShouldSendSlackMessageWithQueueSizeOnFirstQueueBusyEvent()
    {
        Log::shouldReceive('channel->error')->once()->with(\Mockery::pattern('/501 email in coda/'));

        event($this->queueBusy(501));

        $this->assertTrue(Cache::has(NotifyQueueBusy::CACHE_KEY));
    }

    public function testShouldNotSendAnotherSlackMessageWhileQueueStaysBusy()
    {
        Log::shouldReceive('channel->error')->once();

        event($this->queueBusy());
        event($this->queueBusy());
    }

    public function testShouldSendSlackMessageAgainAfterNotificationFlagExpires()
    {
        Log::shouldReceive('channel->error')->twice();

        event($this->queueBusy());
        Cache::forget(NotifyQueueBusy::CACHE_KEY);
        event($this->queueBusy());
    }

    public function testShouldSendSlackMessageAgainAfterOneCheckBelowThreshold()
    {
        Log::shouldReceive('channel->error')->twice();

        Carbon::setTestNow('2026-12-10 10:00:00');
        event($this->queueBusy());

        Carbon::setTestNow('2026-12-10 10:15:00');
        event($this->queueBusy());

        Carbon::setTestNow('2026-12-10 10:45:00');
        event($this->queueBusy());
    }

    public function testShouldRetrySlackMessageOnNextEventWhenSlackCallFails()
    {
        Log::shouldReceive('channel->error')->twice()->andThrow(new \Exception('Slack unavailable'));
        Log::shouldReceive('warning')->twice()->with(\Mockery::pattern('/Slack unavailable/'));

        event($this->queueBusy());

        $this->assertFalse(Cache::has(NotifyQueueBusy::CACHE_KEY));

        event($this->queueBusy());
    }

    public function testShouldNotSendSlackMessageWhenSlackUrlIsNotConfigured()
    {
        config(['logging.channels.slack.url' => null]);

        Log::shouldReceive('channel')->never();

        event($this->queueBusy());

        $this->assertFalse(Cache::has(NotifyQueueBusy::CACHE_KEY));
    }

    public function testShouldScheduleQueueMonitorEveryFifteenMinutesWithMaxFiveHundred()
    {
        $events = collect(app(Schedule::class)->events())
            ->filter(fn($event) => str_contains($event->command, 'queue:monitor'));

        $this->assertCount(1, $events);
        $this->assertStringContainsString("'redis:{emails}' --max=500", $events->first()->command);
        $this->assertSame('*/15 * * * *', $events->first()->expression);
    }
}
