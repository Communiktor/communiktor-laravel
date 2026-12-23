<?php

declare(strict_types=1);

namespace Communiktor\Laravel;

use Communiktor\SignatureException;
use Communiktor\Webhook;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class WebhookController
{
    public function __invoke(Request $request): Response
    {
        try {
            $event = Webhook::verify($request->getContent(), $request->header('X-Communiktor-Signature'), (string) config('communiktor.webhook_secret'));
        } catch (SignatureException $e) {
            return response($e->getMessage(), 401);
        }
        event(new WebhookReceived($event['event'], $event['instance'], $event['data'] ?? []));

        return response('');
    }
}
