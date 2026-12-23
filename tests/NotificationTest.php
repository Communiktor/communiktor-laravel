<?php

namespace Communiktor\Laravel\Tests;

use Communiktor\CommuniktorException;
use Communiktor\Laravel\CommuniktorMessage;
use Communiktor\Laravel\Facades\Communiktor;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Notifications\ChannelManager;
use Illuminate\Notifications\Notifiable;
use Illuminate\Notifications\Notification;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification as AnyNotification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

final class NotificationTest extends TestCase
{
    /** Someone notified with a message. */
    private function notify(CommuniktorMessage|string $message, ?string $phone = '+237 690 00 00 05'): void
    {
        $customer = new class($phone)
        {
            use Notifiable;

            public function __construct(private ?string $phone) {}

            public function routeNotificationForCommuniktor(): ?string
            {
                return $this->phone;
            }
        };
        $customer->notifyNow(new class($message) extends Notification
        {
            public function __construct(private CommuniktorMessage|string $message) {}

            public function via(object $notifiable): array
            {
                return ['communiktor'];
            }

            public function toCommuniktor(object $notifiable): CommuniktorMessage|string
            {
                return $this->message;
            }
        });
    }

    /** What the only call holds. */
    private static function body(): array
    {
        self::assertCount(1, Http::recorded());
        [$request] = Http::recorded()[0];

        return [parse_url($request->url(), PHP_URL_PATH), json_decode($request->body(), true)];
    }

    public function test_a_text_goes_to_the_number_of_the_notifiable(): void
    {
        Communiktor::fake();
        $this->notify('Your order is ready');

        self::assertSame(['/messages/text', ['instance' => 'SHOP', 'text' => 'Your order is ready', 'receiver' => '237690000005']], [self::body()[0], array_replace(['instance' => null, 'text' => null, 'receiver' => null], self::body()[1])]);
        Http::assertSent(fn (Request $request) => $request->hasHeader('X-API-KEY', 'key') && str_starts_with($request->header('User-Agent')[0], 'communiktor-laravel/'));
    }

    public function test_a_template_with_all_it_takes(): void
    {
        Communiktor::fake();
        $this->notify(CommuniktorMessage::template('invoice_ready', 'fr', ['Awa', 1024])
            ->header(url: 'https://shop.test/f.pdf', filename: 'f.pdf')->button(0, 'F-12')
            ->from('OFFICIAL')->sendsAt(new \DateTimeImmutable('2027-01-05T09:00:00Z'))->metadata(['order' => 1024]));

        [$path, $body] = self::body();
        self::assertSame('/messages/template', $path);
        self::assertEquals([
            'instance' => 'OFFICIAL', 'receiver' => '237690000005', 'template' => 'invoice_ready', 'language' => 'fr', 'variables' => ['Awa', '1024'],
            'header' => ['url' => 'https://shop.test/f.pdf', 'filename' => 'f.pdf'], 'buttons' => [['index' => 0, 'value' => 'F-12']],
            'sendsAt' => '2027-01-05T09:00:00+00:00', 'metadata' => ['order' => 1024],
        ], $body);
    }

    public function test_a_template_with_the_values_of_its_fields(): void
    {
        Communiktor::fake();
        $this->notify(CommuniktorMessage::template('order_paid', 'fr')->values(['body_1' => 'Awa', 'body_2' => 1024]));

        self::assertEquals(['instance' => 'SHOP', 'receiver' => '237690000005', 'template' => 'order_paid', 'language' => 'fr', 'values' => ['body_1' => 'Awa', 'body_2' => 1024]], self::body()[1]);
    }

    public function test_every_kind_of_message(): void
    {
        Communiktor::fake();
        $messages = [
            'image' => CommuniktorMessage::image('https://shop.test/a.jpg', 'Robe')->with(['viewOnce' => true]),
            'video' => CommuniktorMessage::video('https://shop.test/a.mp4'),
            'audio' => CommuniktorMessage::audio('https://shop.test/a.ogg')->with(['asNote' => true]),
            'document' => CommuniktorMessage::document('https://shop.test/a.pdf', 'a.pdf'),
            'location' => CommuniktorMessage::location(4.05, 9.7, 'Akwa'),
            'vcard' => CommuniktorMessage::contact(['fullname' => 'Awa', 'phone' => '237690000009']),
        ];
        foreach ($messages as $type => $message) {
            $this->notify($message);
            Http::assertSent(fn (Request $request) => str_ends_with($request->url(), "/messages/$type"));
        }
    }

    public function test_to_a_group_or_to_another_number(): void
    {
        Communiktor::fake();
        $this->notify(CommuniktorMessage::text('Hello')->to('123@g.us'), null);
        self::assertSame(['123@g.us', true], [self::body()[1]['receiver'], self::body()[1]['group']]);
    }

    public function test_nothing_leaves_without_a_number(): void
    {
        Communiktor::fake();
        $this->notify('Hello', null);
        Http::assertNothingSent();
    }

    public function test_a_refusal_stops_the_job(): void
    {
        Http::fake(['*' => Http::response(['success' => false, 'code' => 402, 'message' => 'Your message credit is too low'], 402)]);
        $this->expectExceptionObject(new CommuniktorException('Your message credit is too low', 402));
        $this->notify('Hello');
    }

    public function test_no_answer_is_said(): void
    {
        Http::fake(fn () => throw new ConnectionException('timed out'));
        try {
            Communiktor::account();
            self::fail();
        } catch (CommuniktorException $e) {
            self::assertSame([0, true], [$e->status, $e->uncertain]);
        }
    }

    public function test_a_server_never_reached_is_told_from_an_answer_lost(): void
    {
        $deaf = stream_socket_server('tcp://127.0.0.1:0'); // takes the request, and says nothing
        foreach (['127.0.0.1:1' => [false, 'could not be reached'], stream_socket_get_name($deaf, false) => [true, 'may have been taken']] as $address => [$uncertain, $said]) {
            config(['communiktor.url' => "http://$address", 'communiktor.timeout' => 1]);
            try {
                Communiktor::using('key')->account();
                self::fail();
            } catch (CommuniktorException $e) {
                self::assertSame($uncertain, $e->uncertain);
                self::assertStringContainsString($said, $e->getMessage());
            }
        }
    }

    public function test_a_redirect_is_not_followed(): void
    {
        $upload = ['url' => 'https://files.test/a', 'expiresAt' => '2026-12-30T10:00:00Z', 'upload' => ['url' => 'https://storage.test/put']];
        Http::fake(['*/files' => Http::response(['success' => true, 'data' => $upload]), 'other.test/*' => Http::response(['success' => true]), '*' => Http::response(['success' => true], 307, ['Location' => 'https://other.test/taken'])]);
        foreach ([fn () => Communiktor::account(), fn () => Communiktor::messages()->text('1', 'Hello'), fn () => Communiktor::files()->upload('a.pdf', 'abc')] as $call) {
            try {
                $call();
                self::fail();
            } catch (CommuniktorException $e) {
                self::assertSame(307, $e->status);
            }
        }
        Http::assertSentCount(4);
        Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'other.test'));
    }

    public function test_errors_show_neither_the_key_nor_the_address_of_a_file(): void
    {
        $kept = ini_set('zend.exception_ignore_args', '0');
        config(['communiktor.url' => 'http://127.0.0.1:1']);
        $client = Communiktor::using('secret-key', 'SHOP');
        foreach ([fn () => $client->account(), fn () => $client->store('http://127.0.0.1:1/put?signature=secret-key', 'abc')] as $call) {
            try {
                $call();
                self::fail();
            } catch (CommuniktorException $e) {
                for ($shown = '', $one = $e; $one; $one = $one->getPrevious()) {
                    self::assertInstanceOf(CommuniktorException::class, $one);
                    // The frames of the package: the others are those of the test.
                    $frames = array_filter($one->getTrace(), fn (array $frame) => str_starts_with($frame['class'] ?? '', 'Communiktor\\') && ! str_contains($frame['class'], 'Tests'));
                    self::assertNotEmpty($frames);
                    $shown .= $one->getMessage();
                    $args = array_column($frames, 'args');
                    array_walk_recursive($args, function (mixed $arg) use (&$shown): void {
                        $shown .= is_string($arg) ? " $arg" : '';
                    });
                }
                self::assertStringNotContainsString('secret-key', $shown);
            }
        }
        ini_set('zend.exception_ignore_args', (string) $kept);
    }

    public function test_a_queued_notification_keeps_its_key_when_it_is_tried_again(): void
    {
        Http::fake(['*' => Http::sequence()->push(status: 502)->push(['success' => true, 'data' => ['message' => 'm-1']])]);
        Queue::fake();
        AnyNotification::route('communiktor', '+237 690 00 00 05')->notify(new OrderReady);
        $job = serialize(Queue::pushed(SendQueuedNotifications::class)->sole());

        $failed = null;
        try {
            unserialize($job)->handle($this->app->make(ChannelManager::class));
        } catch (CommuniktorException $failed) {
        }
        self::assertTrue($failed?->uncertain);
        unserialize($job)->handle($this->app->make(ChannelManager::class));

        [$first, $second] = array_column(Http::recorded()->all(), 0);
        self::assertTrue(Str::isUuid($first->header('Idempotency-Key')[0]));
        self::assertSame([$first->header('Idempotency-Key'), $first->body()], [$second->header('Idempotency-Key'), $second->body()]);
        self::assertStringNotContainsStringIgnoringCase('idempotency', $first->body());
    }

    public function test_the_facade_and_a_missing_key(): void
    {
        Communiktor::fake();
        self::assertNotEmpty(Communiktor::messages()->text('237690000005', 'Hello'));
        self::assertTrue(Communiktor::otp()->verify(Communiktor::otp()->send('237690000005')['otp'], '123456')['verified']);

        config(['communiktor.key' => null]);
        $this->app->forgetInstance(\Communiktor\Communiktor::class);
        $this->expectExceptionMessage('COMMUNIKTOR_API_KEY');
        $this->app->make(\Communiktor\Communiktor::class);
    }

    public function test_another_account_uses_its_own_key_and_number(): void
    {
        Http::fake(['*' => Http::response(['success' => true, 'data' => ['message' => 'm-1']])]);
        config(['communiktor.key' => null]); // not needed: each customer brings theirs

        self::assertSame('m-1', Communiktor::using('customer-key', 'THEIRS')->messages->text('237690000005', 'Hello'));
        Http::assertSent(fn (Request $request) => $request->hasHeader('X-API-KEY', 'customer-key') && $request['instance'] === 'THEIRS');

        $this->expectExceptionMessage('which number'); // never the one of the configuration
        Communiktor::using('customer-key')->messages->text('237690000005', 'Hello');
    }

    public function test_a_file_of_a_private_disk_is_handed_over_first(): void
    {
        Http::preventStrayRequests();
        Communiktor::fake();
        $file = Communiktor::files()->upload('été.pdf', '%PDF é');
        $this->notify(CommuniktorMessage::document($file['url'], 'été.pdf'));

        [$asked, $put, $message] = array_column(Http::recorded()->all(), 0);
        self::assertSame(['instance' => 'SHOP', 'filename' => 'été.pdf', 'size' => 7], json_decode($asked->body(), true));
        self::assertSame(['PUT', '%PDF é', ['application/octet-stream'], false], [$put->method(), $put->body(), $put->header('Content-Type'), $put->hasHeader('X-API-KEY')]);
        self::assertSame($file['url'], $message['url']);
    }
}

final class OrderReady extends Notification implements ShouldQueue
{
    use Queueable;

    public function via(): array
    {
        return ['communiktor'];
    }

    public function toCommuniktor(): CommuniktorMessage
    {
        return CommuniktorMessage::text('Your order is ready')->idempotencyKey($this->id);
    }
}
