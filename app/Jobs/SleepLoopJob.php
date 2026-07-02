<?php

namespace App\Jobs;

use Illuminate\Contracts\Queue\Interruptible;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Test rig for Fargate-style shutdown (SIGTERM, 30s grace, SIGKILL): ticks 60
 * times at ten-second intervals, then dispatches a fresh cycle. On SIGTERM the
 * in-flight sleep completes its full duration first, then the loop stops and
 * the remaining ticks are re-dispatched, so the cycle resumes after restart.
 */
class SleepLoopJob implements Interruptible, ShouldQueue
{
    use Queueable;

    /**
     * Unlimited attempts, so a hard SIGKILL mid-run retries instead of failing.
     */
    public int $tries = 0;

    /**
     * Must exceed the 600s loop and stay below the queue's retry_after
     * (DB_QUEUE_RETRY_AFTER=660).
     */
    public int $timeout = 620;

    protected bool $shouldStop = false;

    public function __construct(public int $startAt = 1) {}

    public function handle(): void
    {
        for ($i = $this->startAt; $i <= 60; $i++) {
            $this->log("tick {$i}/60");

            // A handled signal cuts the sleep short, so re-sleep against the
            // wall clock until the full tick has elapsed: the tick always
            // completes even when SIGTERM lands mid-sleep.
            $until = microtime(true) + 10.0;
            while (($left = $until - microtime(true)) > 0) {
                usleep((int) ($left * 1_000_000.0));
            }

            if ($this->shouldStop && $i < 60) {
                $this->log("stopping after tick {$i}/60, re-dispatching remainder");
                self::dispatch($i + 1);

                return;
            }
        }

        $this->log('cycle complete, scheduling next cycle');
        self::dispatch();
    }

    /**
     * Invoked by the queue worker when it receives SIGTERM/SIGQUIT/SIGINT
     * while this job is running.
     */
    #[\Override]
    public function interrupted(int $signal): void
    {
        $this->shouldStop = true;
        $this->log("received signal {$signal}, finishing current sleep first");
    }

    /**
     * Prefix output with a php-fpm style timestamp for docker logs.
     */
    private function log(string $message): void
    {
        echo '['.date('d-M-Y H:i:s').'] [sleep-loop] '.$message."\n";
    }
}
