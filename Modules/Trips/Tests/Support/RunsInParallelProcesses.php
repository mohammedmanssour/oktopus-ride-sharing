<?php

namespace Modules\Trips\Tests\Support;

use Closure;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Runs the same work in real parallel processes, each with its own database connection, so Postgres decides
 * a race. Use it with DatabaseTruncation: the rows must be committed for the other processes to see them.
 *
 * Truncating also removes the rows the migrations seed, such as the roles, so the trait marks the database as
 * not migrated when the test ends: the next RefreshDatabase test runs the migrations again.
 */
trait RunsInParallelProcesses
{
    protected function setUpRunsInParallelProcesses(): void
    {
        $this->beforeApplicationDestroyed(fn () => RefreshDatabaseState::$migrated = false);
    }

    /**
     * Forks one process per key. Each one prepares first, such as loading the trip, then all of them run at the
     * same moment, so every run passes its checks and the database decides.
     *
     * @template TKey of array-key
     * @template TPrepared
     *
     * @param  iterable<TKey>  $keys
     * @param  Closure(TKey): TPrepared  $prepare
     * @param  Closure(TPrepared): string  $run  returns the result of a run that throws nothing
     * @return Collection<TKey, string> the result of each process by its key: the run's result, or the class of its error
     */
    protected function inParallelProcesses(iterable $keys, Closure $prepare, Closure $run): Collection
    {
        $startAt = microtime(true) + 2;
        $children = [];

        DB::disconnect();

        foreach ($keys as $key) {
            $pair = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);
            $pid = pcntl_fork();

            if (! $pair || $pid === -1) {
                $this->fail('The test could not start a process.');
            }

            [$parentEnd, $childEnd] = $pair;

            if ($pid === 0) {
                fclose($parentEnd);
                $this->runAsAChild($key, $prepare, $run, $startAt, $childEnd);
            }

            fclose($childEnd);
            $children[$key] = [$pid, $parentEnd];
        }

        return collect($children)->map(function (array $child): string {
            [$pid, $parentEnd] = $child;
            $result = stream_get_contents($parentEnd);
            fclose($parentEnd);
            pcntl_waitpid($pid, $status);

            return $result ?: 'no result';
        });
    }

    /**
     * Runs in the child: prepares, waits for the start time, runs, writes the result to the parent, and ends with
     * SIGKILL, so the child runs none of the parent's shutdown work (PHPUnit's handlers, the destructors of the
     * copied objects).
     *
     * @param  resource  $toParent
     */
    private function runAsAChild(int|string $key, Closure $prepare, Closure $run, float $startAt, $toParent): never
    {
        try {
            $prepared = $prepare($key);
            time_sleep_until($startAt);
            $result = $run($prepared);
        } catch (Throwable $exception) {
            $result = $exception::class;
        }

        fwrite($toParent, $result);
        fclose($toParent);
        posix_kill(posix_getpid(), SIGKILL);

        exit(1);
    }
}
