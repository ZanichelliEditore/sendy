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

    private function lastDoneAt(string ...$lines): ?string
    {
        file_put_contents($this->logPath, implode("\n", $lines) . "\n");

        return (new WorkerLog($this->logPath))->lastDoneAt()?->toIso8601ZuluString();
    }

    public function testShouldReturnTimestampOfLastDoneLine()
    {
        $result = $this->lastDoneAt(
            '  2026-12-03 12:00:00 App\Jobs\EmailSender ........ 1s DONE',
            '  2026-12-03 12:05:00 App\Jobs\EmailSender ........ 2s DONE',
        );

        $this->assertSame('2026-12-03T12:05:00Z', $result);
    }

    public function testShouldIgnoreFailAndReleasedLinesAfterLastDoneLine()
    {
        $result = $this->lastDoneAt(
            '  2026-12-03 12:00:00 App\Jobs\EmailSender ........ 1s DONE',
            '  2026-12-03 12:01:00 App\Jobs\EmailSender ........ 1s FAIL',
            '  2026-12-03 12:02:00 App\Jobs\EmailSender ........ 1s RELEASED',
        );

        $this->assertSame('2026-12-03T12:00:00Z', $result);
    }

    public function testShouldIgnoreRunningLinesAndUnrelatedOutput()
    {
        $result = $this->lastDoneAt(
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
        $this->assertNull((new WorkerLog($this->logPath . '.missing'))->lastDoneAt());
    }

    public function testShouldReturnNullWhenFileIsEmpty()
    {
        file_put_contents($this->logPath, '');

        $this->assertNull((new WorkerLog($this->logPath))->lastDoneAt());
    }

    public function testShouldReturnNullWhenFileHasNoDoneLine()
    {
        $result = $this->lastDoneAt('  2026-12-03 12:00:00 App\Jobs\EmailSender ........ 1s FAIL');

        $this->assertNull($result);
    }

    public function testShouldSkipDoneLineWithoutValidTimestamp()
    {
        $result = $this->lastDoneAt(
            '  2026-12-03 12:00:00 App\Jobs\EmailSender ........ 1s DONE',
            'something went wrong, we are DONE',
        );

        $this->assertSame('2026-12-03T12:00:00Z', $result);
    }
}
