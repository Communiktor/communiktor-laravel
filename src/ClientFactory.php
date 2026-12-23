<?php

declare(strict_types=1);

namespace Communiktor\Laravel;

use Communiktor\Communiktor;
use Communiktor\CommuniktorException;
use Illuminate\Contracts\Config\Repository;

/** Makes clients that go through the HTTP client of Laravel. */
final class ClientFactory
{
    public function __construct(private readonly Repository $config, private readonly HttpTransport $transport) {}

    /** The client of the configuration. */
    public function default(): Communiktor
    {
        $key = (string) $this->config->get('communiktor.key');
        if ($key === '') {
            throw new CommuniktorException('Set COMMUNIKTOR_API_KEY in your .env file.');
        }

        return $this->make($key, $this->config->get('communiktor.instance') ?: null);
    }

    /** The client of another account: its key, and the number it uses when a call names none. */
    public function make(#[\SensitiveParameter] string $apiKey, ?string $instance = null): Communiktor
    {
        return new Communiktor(
            apiKey: $apiKey,
            instance: $instance,
            timeout: (float) $this->config->get('communiktor.timeout'),
            baseUrl: $this->config->get('communiktor.url'),
            transport: $this->transport,
            userAgent: 'communiktor-laravel/'.Communiktor::VERSION,
        );
    }
}
