<?php

namespace App\Http\Controllers;

use App\Http\Repositories\FailedJobRepository;
use App\Utils\WorkerLog;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;

class MetricsController extends Controller
{
    public function __construct(
        protected FailedJobRepository $failedJobRepository,
        protected WorkerLog $workerLog
    ) {}

    public function index(): \Illuminate\Http\JsonResponse
    {
        try {
            return response()->json([
                'timestamp' => now()->toIso8601ZuluString(),
                'jobs' => [
                    'queued' => Queue::connection('redis')->size(config('queue.connections.redis.queue')),
                    'failed' => $this->failedJobRepository->count(),
                    'last_executed_at' => $this->workerLog->lastExecutedAt()?->toIso8601ZuluString(),
                ],
            ]);
        } catch (\Throwable $e) {
            Log::error("Metrics exception: " . $e->getCode() . " " . $e->getMessage());

            return response()->json(['message' => 'Unable to retrieve metrics'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }
}
