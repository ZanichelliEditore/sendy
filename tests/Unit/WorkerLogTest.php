<?php

namespace Tests\Unit;

use Tests\TestCase;
use App\Utils\WorkerLog;

class WorkerLogTest extends TestCase
{
    private string $logPath;

    protected function setUp(): void
    {
        parent::setUp();

        $this->logPath = tempnam(sys_get_temp_dir(), 'worker');
    }

    protected function tearDown(): void
    {
        if (file_exists($this->logPath)) {
            unlink($this->logPath);
        }

        parent::tearDown();
    }

    private function lastExecutedAt(string ...$lines): ?string
    {
        file_put_contents($this->logPath, implode("\n", $lines) . "\n");

        return (new WorkerLog($this->logPath))->lastExecutedAt()?->toIso8601ZuluString();
    }

    public function testShouldReturnTimestampOfLastDoneLine()
    {
        $result = $this->lastExecutedAt(
            '  2026-12-03 12:00:00 App\Jobs\EmailSender ........ 1s DONE',
            '  2026-12-03 12:05:00 App\Jobs\EmailSender ........ 2s DONE',
        );

        $this->assertSame('2026-12-03T12:05:00Z', $result);
    }

    public function testShouldReturnTimestampOfLastFailLine()
    {
        $result = $this->lastExecutedAt(
            '  2026-12-03 12:00:00 App\Jobs\EmailSender ........ 1s DONE',
            '  2026-12-03 12:01:00 App\Jobs\EmailSender ........ 1s FAIL',
        );

        $this->assertSame('2026-12-03T12:01:00Z', $result);
    }

    public function testShouldIgnoreRunningLinesAndUnrelatedOutput()
    {
        $result = $this->lastExecutedAt(
            '  2026-12-03 12:00:00 App\Jobs\EmailSender ........ 1s DONE',
            '  2026-12-03 12:01:00 App\Jobs\EmailSender ........ RUNNING',
            '  2026-12-03 12:02:00 Worker STOPPED (max jobs reached) ........ ',
            '#0 /var/www/vendor/laravel/framework/src/Foo.php(10): bar()',
            'PHP Warning: something went wrong',
        );

        $this->assertSame('2026-12-03T12:00:00Z', $result);
    }

    public function testShouldReturnNullWhenFileIsMissing()
    {
        $this->assertNull((new WorkerLog($this->logPath . '.missing'))->lastExecutedAt());
    }

    public function testShouldReturnNullWhenFileIsEmpty()
    {
        file_put_contents($this->logPath, '');

        $this->assertNull((new WorkerLog($this->logPath))->lastExecutedAt());
    }

    public function testShouldReturnNullWhenFileHasNoDoneOrFailLine()
    {
        $result = $this->lastExecutedAt('  2026-12-03 12:00:00 App\Jobs\EmailSender ........ RUNNING');

        $this->assertNull($result);
    }

    public function testShouldSkipDoneOrFailLineWithoutValidTimestamp()
    {
        $result = $this->lastExecutedAt(
            '  2026-12-03 12:00:00 App\Jobs\EmailSender ........ 1s DONE',
            'something went wrong, we are DONE',
            'something went wrong, we will FAIL',
        );

        $this->assertSame('2026-12-03T12:00:00Z', $result);
    }
}
