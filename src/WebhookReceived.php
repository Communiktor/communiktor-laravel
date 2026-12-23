<?php

declare(strict_types=1);

namespace Communiktor\Laravel;

/** An event sent by Communiktor, its signature checked. */
final class WebhookReceived
{
    /**
     * @param  string  $name  message.incoming, message.sent.failed, payment.completed...
     * @param  string  $instance  The number it is about.
     * @param  array<string, mixed>  $data
     */
    public function __construct(public readonly string $name, public readonly string $instance, public readonly array $data) {}
}
