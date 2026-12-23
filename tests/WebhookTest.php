<?php

namespace Communiktor\Laravel\Tests;

use Communiktor\Laravel\WebhookReceived;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;

final class WebhookTest extends TestCase
{
    /** In the "web" group, which asks forms for a CSRF token. */
    protected function defineRoutes($router): void
    {
        Route::middleware('web')->group(fn () => Route::communiktorWebhooks('communiktor/webhooks'));
    }

    private function receive(string $body, string $secret = 'whsec_test'): TestResponse
    {
        $time = time();

        return $this->call('POST', '/communiktor/webhooks', server: ['CONTENT_TYPE' => 'application/json', 'HTTP_X_COMMUNIKTOR_SIGNATURE' => "t=$time,v1=".hash_hmac('sha256', "$time.$body", $secret)], content: $body);
    }

    public function test_an_event_reaches_the_application(): void
    {
        Event::fake([WebhookReceived::class]);
        $this->receive('{"event":"message.incoming","instance":"SHOP","data":{"message":{"text":"Ça va ?"}}}')->assertOk();
        $this->receive('{"event":"instance.connected","instance":"SHOP","data":null}')->assertOk();

        Event::assertDispatched(fn (WebhookReceived $event) => $event->name === 'message.incoming' && $event->instance === 'SHOP' && $event->data['message']['text'] === 'Ça va ?');
        Event::assertDispatched(fn (WebhookReceived $event) => $event->name === 'instance.connected' && $event->data === []);
    }

    public function test_any_other_is_refused(): void
    {
        Event::fake([WebhookReceived::class]);
        $this->receive('{"event":"payment.completed","instance":"SHOP","data":{}}', 'whsec_other')->assertUnauthorized();
        $this->postJson('/communiktor/webhooks', ['event' => 'payment.completed'])->assertUnauthorized();
        $this->call('POST', '/communiktor/webhooks', server: ['HTTP_X_COMMUNIKTOR_SIGNATURE' => 't='.str_repeat('9', 400).',v1='.str_repeat('0', 64)], content: '{}')->assertUnauthorized();
        config(['communiktor.webhook_secret' => null]);
        $this->receive('{"event":"payment.completed","instance":"SHOP","data":{}}', '')->assertUnauthorized();
        Event::assertNotDispatched(WebhookReceived::class);
    }

    public function test_no_csrf_token_is_asked(): void
    {
        $middleware = Route::getRoutes()->getByName('communiktor.webhooks');
        $names = array_map(fn ($m) => is_string($m) ? class_basename($m) : '', app('router')->gatherRouteMiddleware($middleware));
        self::assertNotEmpty($names);
        self::assertEmpty(array_intersect($names, ['PreventRequestForgery', 'VerifyCsrfToken', 'ValidateCsrfToken']));
    }
}
