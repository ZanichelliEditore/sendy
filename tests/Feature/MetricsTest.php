<?php

namespace Tests\Feature;

use Mockery;
use Mockery\MockInterface;
use Tests\TestCase;
use Illuminate\Support\Carbon;
use App\Utils\WorkerLog;
use App\Http\Repositories\FailedJobRepository;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;

class MetricsTest extends TestCase
{
    private string $logPath;
    private MockInterface $queue;

    protected function setUp(): void
    {
        parent::setUp();

        $this->logPath = tempnam(sys_get_temp_dir(), 'worker');
        $this->app->instance(WorkerLog::class, new WorkerLog($this->logPath));

        $this->queue = Mockery::mock();
        $this->queue->shouldReceive('size')->with('{emails}')->andReturn(42)->byDefault();
        Queue::shouldReceive('connection')->with('redis')->andReturn($this->queue);

        $this->app->instance(
            FailedJobRepository::class,
            Mockery::mock(FailedJobRepository::class)->shouldReceive('count')->andReturn(3)->getMock()
        );
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        if (file_exists($this->logPath)) {
            unlink($this->logPath);
        }

        parent::tearDown();
    }

    public function testShouldReturnMetricsWithoutToken()
    {
        $response = $this->getJson('/api/v1/metrics');

        $response->assertStatus(200);
    }

    public function testShouldReturnQueuedAndFailedJobsCount()
    {
        $response = $this->getJson('/api/v1/metrics');

        $response->assertJsonStructure(['timestamp', 'jobs' => ['queued', 'failed', 'last_executed_at']]);
        $response->assertJsonPath('jobs.queued', 42);
        $response->assertJsonPath('jobs.failed', 3);
    }

    public function testShouldReturnNullLastExecutedAtWhenLogHasNoDoneOrFailLine()
    {
        file_put_contents($this->logPath, "  2026-12-03 12:00:00 App\Jobs\EmailSender ........ RUNNING\n");

        $response = $this->getJson('/api/v1/metrics');

        $response->assertJsonPath('jobs.last_executed_at', null);
    }

    public function testShouldReturnLastDoneOrFailLineAsIsoZuluLastExecutedAt()
    {
        file_put_contents($this->logPath, implode("\n", [
            '  2026-12-03 11:59:58 App\Jobs\EmailSender ........ RUNNING',
            '  2026-12-03 11:59:59 App\Jobs\EmailSender ..... 1s DONE',
            '  2026-12-03 12:00:00 App\Jobs\EmailSender ........ RUNNING',
            '  2026-12-03 12:00:02 App\Jobs\EmailSender ..... 2s DONE',
            '  2026-12-03 12:00:03 App\Jobs\EmailSender ........ RUNNING',
            '  2026-12-03 12:00:05 App\Jobs\EmailSender ..... 2s FAIL',
            '',
        ]));

        $response = $this->getJson('/api/v1/metrics');

        $response->assertJsonPath('jobs.last_executed_at', '2026-12-03T12:00:05Z');
    }

    public function testShouldReturnCurrentTimeAsIsoZuluTimestamp()
    {
        Carbon::setTestNow('2026-12-04 10:30:15');

        $response = $this->getJson('/api/v1/metrics');

        $response->assertJsonPath('timestamp', '2026-12-04T10:30:15Z');
    }

    public function testShouldReturnInternalServerErrorWhenRedisIsDown()
    {
        $this->queue->shouldReceive('size')->andThrow(new \Exception('Connection refused'));
        Log::shouldReceive('error')->once()->with(\Mockery::pattern('/Connection refused/'));

        $response = $this->getJson('/api/v1/metrics');

        $response->assertStatus(500);
        $response->assertExactJson(['message' => 'Unable to retrieve metrics']);
    }
}
