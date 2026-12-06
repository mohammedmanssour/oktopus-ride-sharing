<?php

namespace Modules\Trips\Maps\Concerns;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Modules\Trips\Enums\JourneyFailure;
use Modules\Trips\Exceptions\JourneyUnavailableException;
use Throwable;

/**
 * One call to a maps provider: a timeout on each attempt, and a retry after a connection error (a timeout
 * included) or a server error, 100 ms later. Any other answer is returned at once, for the adapter to read.
 *
 * The adapter declares `int $timeoutSeconds` and `int $retries`.
 */
trait CallsMapsProvider
{
    private const int RetryDelayMilliseconds = 100;

    /**
     * cURL error 28 is CURLE_OPERATION_TIMEDOUT.
     */
    private const string TimeoutMessage = 'cURL error 28:';

    /**
     * The attempts the last call made.
     */
    private int $attempts = 0;

    /**
     * @param  callable(PendingRequest): Response  $send
     *
     * @throws JourneyUnavailableException when the last attempt cannot reach the provider
     */
    private function send(callable $send): Response
    {
        $this->attempts = 0;

        $request = Http::acceptJson()
            ->timeout($this->timeoutSeconds)
            ->retry($this->retries + 1, self::RetryDelayMilliseconds, fn (Throwable $exception): bool => $this->isWorthRetrying($exception), throw: false)
            ->beforeSending(function (): void {
                $this->attempts++;
            });

        try {
            return $send($request);
        } catch (ConnectionException $exception) {
            $reason = str_contains($exception->getMessage(), self::TimeoutMessage) ? JourneyFailure::Timeout : JourneyFailure::Connection;

            throw new JourneyUnavailableException($reason, $this->attempts, previous: $exception);
        }
    }

    /**
     * Only a failure that can go away by itself is worth a second attempt.
     */
    private function isWorthRetrying(Throwable $exception): bool
    {
        return $exception instanceof ConnectionException
            || ($exception instanceof RequestException && $exception->response->serverError());
    }

    private function failedStatus(Response $response): JourneyUnavailableException
    {
        return new JourneyUnavailableException(JourneyFailure::HttpStatus, $this->attempts, $response->status());
    }

    private function unexpectedAnswer(Response $response): JourneyUnavailableException
    {
        return new JourneyUnavailableException(JourneyFailure::UnexpectedAnswer, $this->attempts, $response->status());
    }
}
