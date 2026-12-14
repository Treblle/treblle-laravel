<?php

declare(strict_types=1);

namespace Treblle\Laravel\Jobs;

use Throwable;
use RuntimeException;
use GuzzleHttp\Client;
use Illuminate\Bus\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Queue\SerializesModels;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Treblle\Laravel\DataTransferObject\TrebllePayloadData;

/**
 * Queue job for sending Treblle monitoring data asynchronously.
 *
 * Also called directly (handle() inline) for synchronous transmission,
 * keeping all HTTP transmission logic in one place.
 *
 * @package Treblle\Laravel\Jobs
 */
final class SendTreblleData implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    /**
     * The number of times the job may be attempted.
     */
    public int $tries = 3;

    /**
     * The number of seconds to wait before retrying the job.
     */
    public int $backoff = 5;

    /**
     * The number of seconds the job can run before timing out.
     */
    public int $timeout = 10;

    public function __construct(
        private readonly TrebllePayloadData $payloadData,
    ) {
    }

    /**
     * Send the payload to Treblle.
     *
     * Monitoring data is best-effort: this never throws and never marks the job
     * as failed, so an ingress outage cannot fill the failed_jobs table with
     * payloads. Transient failures (network errors, 5xx, 429) are retried with
     * backoff up to $tries attempts when running on a queue, then dropped.
     */
    public function handle(): void
    {
        try {
            $jsonPayload = json_encode($this->payloadData->toArray());

            if (false === $jsonPayload) {
                throw new RuntimeException('Failed to JSON encode Treblle payload: ' . json_last_error_msg());
            }

            $compressedPayload = gzencode($jsonPayload, 6);

            if (false === $compressedPayload) {
                throw new RuntimeException('Failed to gzip compress Treblle payload');
            }
        } catch (Throwable $throwable) {
            // Encoding failures are deterministic — retrying cannot help.
            $this->logFailure($throwable->getMessage());
            $this->drop();

            return;
        }

        try {
            $url = $this->getUrl();

            if (config('treblle.debug')) {
                Log::debug('Treblle: Sending payload', [
                    'url'              => $url,
                    'api_key'          => $this->payloadData->apiKey,
                    'sdk_token'        => mb_substr($this->payloadData->sdkToken, 0, 10) . '...',
                    'payload_size'     => strlen($jsonPayload),
                    'compressed_size'  => strlen($compressedPayload),
                    'payload'          => $this->payloadData->toArray(),
                ]);
            }

            // Free the uncompressed payload before the HTTP call
            unset($jsonPayload);

            /** @var Client $client */
            $client = app('treblle.http_client');

            $response = $client->post($url, [
                'body'    => $compressedPayload,
                'headers' => [
                    'Content-Type'     => 'application/json',
                    'Content-Encoding' => 'gzip',
                    'x-api-key'        => $this->payloadData->sdkToken,
                ],
            ]);

            $statusCode = $response->getStatusCode();

            if (config('treblle.debug')) {
                Log::debug('Treblle: Response received', [
                    'status_code' => $statusCode,
                    'body'        => (string) $response->getBody(),
                ]);
            }
        } catch (Throwable $throwable) {
            $this->logFailure($throwable->getMessage());
            $this->retryOrDrop();

            return;
        }

        // The client is configured with http_errors => false, so error statuses
        // do not throw. Server errors and rate limiting are worth another try;
        // other 4xx responses (bad credentials, bad payload) are not.
        if ($statusCode >= 500 || 429 === $statusCode) {
            $this->logFailure('Treblle ingress responded with HTTP ' . $statusCode);
            $this->retryOrDrop();
        }
    }

    /**
     * Release the job for another attempt, or drop it once attempts are used up.
     *
     * A no-op when handle() is called inline for synchronous transmission,
     * where there is no underlying queue job.
     */
    private function retryOrDrop(): void
    {
        if (null === $this->job) {
            return;
        }

        if ($this->attempts() < $this->tries) {
            $this->release($this->backoff);

            return;
        }

        $this->drop();
    }

    /**
     * Remove the job from the queue without recording it as failed.
     */
    private function drop(): void
    {
        if (null !== $this->job) {
            $this->delete();
        }
    }

    private function logFailure(string $message): void
    {
        if (config('treblle.debug')) {
            Log::error('Treblle: Failed to send data', ['error' => $message]);
        }
    }

    /**
     * Returns the Treblle ingress URL.
     *
     * Defaults to https://ingress.treblle.com. Override via TREBLLE_API_URL
     * for custom deployments or local testing.
     */
    private function getUrl(): string
    {
        return config('treblle.url') ?: 'https://ingress.treblle.com';
    }
}
