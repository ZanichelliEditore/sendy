<?php

namespace App\Utils;

use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

class WorkerLog
{
    const TAIL_BYTES = 65536;
    const TIMESTAMP_FORMAT = 'Y-m-d H:i:s';
    const TIMESTAMP_LENGTH = 19;
    const EXECUTED_STATES = ['DONE', 'FAIL'];

    private string $path;

    public function __construct(?string $path = null)
    {
        $this->path = $path ?? storage_path('logs/worker.txt');
    }

    public function lastExecutedAt(): ?Carbon
    {
        $tail = $this->tail();
        if ($tail === null) {
            return null;
        }

        foreach (array_reverse(explode("\n", $tail)) as $line) {
            $line = trim($line);
            $timestamp = substr($line, 0, self::TIMESTAMP_LENGTH);

            if (Str::endsWith($line, self::EXECUTED_STATES) && Carbon::canBeCreatedFromFormat($timestamp, self::TIMESTAMP_FORMAT)) {
                return Carbon::createFromFormat(self::TIMESTAMP_FORMAT, $timestamp);
            }
        }

        return null;
    }

    private function tail(): ?string
    {
        if (!is_file($this->path) || !is_readable($this->path)) {
            return null;
        }

        $size = filesize($this->path);
        if (!$size) {
            return null;
        }

        $file = fopen($this->path, 'rb');
        fseek($file, max(0, $size - self::TAIL_BYTES));
        $content = stream_get_contents($file);
        fclose($file);

        if ($content === false) {
            return null;
        }

        return $content;
    }
}
