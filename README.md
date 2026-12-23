# Communiktor for Laravel

WhatsApp notifications, verification codes, payment links and webhooks for Laravel 12 and 13, with the [Communiktor](https://communiktor.com) API.

```sh
composer require communiktor/laravel
```

Create an API key in your dashboard, copy the identifier of the number that sends, and add both to `.env`:

```ini
COMMUNIKTOR_API_KEY=
COMMUNIKTOR_INSTANCE=BUV3WTC
COMMUNIKTOR_WEBHOOK_SECRET=
```

## Notifications

Say where the number of your users is:

```php
class User extends Authenticatable
{
    use Notifiable;

    public function routeNotificationForCommuniktor(): ?string
    {
        return $this->phone; // with its country code: +237 690 00 00 00
    }
}
```

Then add the `communiktor` channel to a notification:

```php
use Communiktor\Laravel\CommuniktorMessage;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

class OrderShipped extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $backoff = 30;

    public function __construct(private Order $order) {}

    public function via(object $notifiable): array
    {
        return ['communiktor'];
    }

    public function toCommuniktor(object $notifiable): CommuniktorMessage
    {
        return CommuniktorMessage::text("Your order {$this->order->number} is on its way.")
            ->metadata(['order' => $this->order->id])
            ->idempotencyKey($this->id); // however many tries, the message leaves once
    }
}
```

Laravel gives each notification an `id` and keeps it when the queue tries again: with it as the key, the message leaves once, even when the answer of a first try was lost. The message must be the same at each try, so make what changes, such as a signed link, in the constructor. Without a key, keep `$tries` at 1.

`toCommuniktor` can also return a simple string. A user without a number gets nothing, without an error.

The other messages are made the same way:

```php
CommuniktorMessage::document($order->invoice_url, 'invoice.pdf', 'Thank you!');
CommuniktorMessage::image('https://example.com/dress.jpg', 'The blue one')->sendsAt(now()->addDay());
CommuniktorMessage::location(4.05, 9.7, 'Our shop');
```

The link of a file must be public. When yours is on a private disk, hand it over first: the link you get works for 7 days, and takes a file of 60 MB at most.

```php
use Communiktor\Laravel\Facades\Communiktor;
use Illuminate\Support\Facades\Storage;

$file = Communiktor::files()->upload('invoice.pdf', Storage::get($order->invoice_path));

return CommuniktorMessage::document($file['url'], 'invoice.pdf', 'Thank you!');
```

`from('OTHER')` sends from another number, and `to('237690000000')` to another receiver.

### With the official WhatsApp API

If your number is on Meta's [official WhatsApp API](https://docs.communiktor.com/docs/official-api), a notification that writes first to someone must be a template approved by Meta. You write freely only for 24 hours after the last message of the customer: outside of it, any other message is accepted, then fails, and the reason comes in the `message.sent.failed` event.

```php
CommuniktorMessage::template('invoice_ready', 'en', [$user->name, $order->number])
    ->header(url: $order->invoice_url, filename: 'invoice.pdf') // or header(text: '…')
    ->button(0, $order->number); // the end of its link
```

`Communiktor::templates()->list()` gives your approved templates and what each one takes. When your users choose the template, show one input for each of its `fields`, then send the answers with `->values(['body_1' => 'Awa'])`. These messages are paid from your message credit: when it is too low, the API answers 402. Contacts, groups, QR and pairing codes are for numbers linked to a WhatsApp app only.

## Everything else

The facade gives the whole API, described in [communiktor/sdk](https://github.com/Communiktor/communiktor-php):

```php
use Communiktor\Laravel\Facades\Communiktor;

$id = Communiktor::messages()->text('237690000000', 'Hello');

$code = Communiktor::otp()->send('237690000000');
session(['verification' => ['phone' => '237690000000', 'otp' => $code['otp']]]);
$verified = Communiktor::otp()->verify(session('verification.otp'), $request->input('code'))['verified'];

$link = Communiktor::paymentLinks()->create(15000, '2 chargers', receiver: '237690000000');
```

Keep the identifier of the code on your server with the number it was sent to, in the session for example, and never take them from the browser: someone could confirm their own number and claim another.

You can also ask for `Communiktor\Communiktor` in a constructor. A refusal throws a `Communiktor\CommuniktorException`, with the reason, its `status`, and `uncertain`: true when the message may have left all the same, so check before you send it again, or give the call an `idempotencyKey` of yours from the start: the same request with the same key is done once in 24 hours.

### Several accounts

When each of your customers brings their own API key, `using` gives the client of one of them:

```php
Communiktor::using($customer->api_key, $customer->instance)->messages->text('237690000000', 'Hello');
```

## Receive messages and events

Add a route:

```php
Route::communiktorWebhooks('/webhooks/communiktor');
```

Put its address on the page of your number, and its secret in `COMMUNIKTOR_WEBHOOK_SECRET`. The package checks the signature of each event, then tells your application:

```php
use Communiktor\Laravel\WebhookReceived;
use Illuminate\Contracts\Queue\ShouldQueue;

class AnswerCustomer implements ShouldQueue
{
    public function handle(WebhookReceived $event): void
    {
        if ($event->name === 'message.incoming') {
            logger($event->data['message']['sender'].': '.$event->data['message']['text']);
        }
    }
}
```

The names of the events are in the [documentation](https://docs.communiktor.com/docs/webhooks).

## Tests

`Communiktor::fake()` keeps every message inside your tests. The calls go through the HTTP client of Laravel, so you can look at them:

```php
Communiktor::fake();

$user->notify(new OrderShipped($order));

Http::assertSent(fn ($request) => $request['receiver'] === '237690000000');
```

## License

MIT
