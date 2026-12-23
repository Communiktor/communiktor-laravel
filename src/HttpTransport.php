<?php

declare(strict_types=1);

namespace Communiktor\Laravel;

use Communiktor\CommuniktorException;
use Communiktor\Transport;
use GuzzleHttp\Exception\ConnectException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;

/** Goes through the HTTP client of Laravel: Http::fake(), Telescope and Pulse see the calls. */
final class HttpTransport implements Transport
{
    public function __construct(private readonly Factory $http) {}

    public function send(string $method, #[\SensitiveParameter] string $url, #[\SensitiveParameter] array $headers, ?string $body, float $timeout): array
    {
        // Without redirects: the key and the message would go to another host.
        $request = $this->http->withHeaders($headers)->withoutRedirecting()->timeout((int) ceil($timeout))->connectTimeout((int) ceil(min($timeout, 10)));
        if ($body !== null) {
            $request->withBody($body, $headers['Content-Type'] ?? 'application/json');
        }
        try {
            $response = $request->send($method, $url);
        } catch (ConnectionException $e) {
            // Without $e and without what follows "?": Guzzle keeps the key in its traces, and writes the signed address of a file.
            throw CommuniktorException::noAnswer(self::sent($e->getPrevious()), (string) preg_replace('/\?\S*/', '', $e->getMessage()));
        }

        return [$response->status(), $response->body()];
    }

    /** Once connected, the request may have been taken before the answer was lost. */
    private static function sent(?\Throwable $cause): bool
    {
        if (! $cause instanceof ConnectException) {
            return true;
        }

        // Guzzle 7 also gives this exception for an answer that came too late; Guzzle 8 has others for that.
        return method_exists($cause, 'getHandlerContext') && ($cause->getHandlerContext()['pretransfer_time'] ?? 1) > 0;
    }
}
