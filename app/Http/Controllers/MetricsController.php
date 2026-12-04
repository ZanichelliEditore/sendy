<?php

namespace App\Http\Controllers;

use App\Http\Repositories\FailedJobRepository;
use App\Utils\WorkerLog;
use Illuminate\Support\Facades\Queue;

class MetricsController extends Controller
{
    public function __construct(
        protected FailedJobRepository $failedJobRepository,
        protected WorkerLog $workerLog
    ) {}

    public function index(): \Illuminate\Http\JsonResponse
    {
        return response()->json([
            'timestamp' => now()->toIso8601ZuluString(),
            'jobs' => [
                'queued' => Queue::connection('redis')->size(config('queue.connections.redis.queue')),
                'failed' => $this->failedJobRepository->count(),
                'last_executed_at' => $this->workerLog->lastDoneAt()?->toIso8601ZuluString(),
            ],
        ]);
    }
}
