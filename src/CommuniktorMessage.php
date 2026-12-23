<?php

declare(strict_types=1);

namespace Communiktor\Laravel;

use Communiktor\Communiktor;

/** What a notification sends: CommuniktorMessage::text('Your order is ready')->metadata(['order' => 1024]). */
final class CommuniktorMessage
{
    /** @param  array<string, mixed>  $values  Named arguments of the method of the same name in Communiktor\Resources\Messages. */
    private function __construct(private readonly string $type, private array $values) {}

    public static function text(string $text): self
    {
        return new self('text', compact('text'));
    }

    /**
     * A template approved by Meta, on an official number: the way to write first to someone.
     *
     * @param  list<string|int|float>  $variables
     */
    public static function template(string $template, string $language, array $variables = []): self
    {
        return new self('template', compact('template', 'language', 'variables'));
    }

    public static function image(string $url, ?string $caption = null): self
    {
        return new self('image', compact('url', 'caption'));
    }

    public static function video(string $url, ?string $caption = null): self
    {
        return new self('video', compact('url', 'caption'));
    }

    public static function audio(string $url): self
    {
        return new self('audio', compact('url'));
    }

    public static function document(string $url, ?string $filename = null, ?string $caption = null): self
    {
        return new self('document', compact('url', 'filename', 'caption'));
    }

    public static function location(float $latitude, float $longitude, ?string $name = null, ?string $address = null): self
    {
        return new self('location', compact('latitude', 'longitude', 'name', 'address'));
    }

    /** @param  array{fullname: string, phone: string, organization?: string, title?: string, email?: string, url?: string, address?: string, note?: string}  $contact */
    public static function contact(array $contact): self
    {
        return new self('contact', compact('contact'));
    }

    /** For the header of a template: its text, or the link of its file. */
    public function header(?string $text = null, ?string $url = null, ?string $filename = null): self
    {
        return $this->with(['header' => array_filter(compact('text', 'url', 'filename'), fn (?string $value) => $value !== null)]);
    }

    /** The value of a button of a template, by position (the first is 0). */
    public function button(int $index, string $value): self
    {
        return $this->with(['buttons' => [$index => $value] + ($this->values['buttons'] ?? [])]);
    }

    /**
     * Instead of the variables, the header and the buttons of a template: a value for each of its `fields`, by its key.
     *
     * @param  array<string, string|int|float>  $values
     */
    public function values(array $values): self
    {
        return $this->with(['values' => $values]);
    }

    /** Another receiver than the one of the notifiable. */
    public function to(string $receiver): self
    {
        return $this->with(['receiver' => $receiver]);
    }

    /** Another number than the one of the configuration. */
    public function from(string $instance): self
    {
        return $this->with(['instance' => $instance]);
    }

    /** Communiktor keeps the message and sends it at this time. */
    public function sendsAt(\DateTimeInterface|string $date): self
    {
        return $this->with(['sendsAt' => $date]);
    }

    public function replyTo(string $message): self
    {
        return $this->with(['replyTo' => $message]);
    }

    /**
     * Given back in the webhooks of this message.
     *
     * @param  array<string, mixed>  $metadata
     */
    public function metadata(array $metadata): self
    {
        return $this->with(['metadata' => $metadata]);
    }

    /**
     * For 24 hours, the same message with the same key leaves once. In a
     * notification, give $this->id: Laravel keeps it when the queue tries again.
     */
    public function idempotencyKey(?string $key): self
    {
        return $this->with(['idempotencyKey' => $key]);
    }

    /**
     * Any other option of the message: ['viewOnce' => true].
     *
     * @param  array<string, mixed>  $options
     */
    public function with(array $options): self
    {
        $this->values = $options + $this->values;

        return $this;
    }

    public function hasReceiver(): bool
    {
        return ($this->values['receiver'] ?? '') !== '';
    }

    /** Sends it and gives its identifier. */
    public function send(Communiktor $client): string
    {
        $values = $this->values;
        $receiver = (string) ($values['receiver'] ?? '');
        if (str_ends_with($receiver, '@g.us')) {
            $values['group'] = true;
        } else {
            // Numbers are often kept as people write them: +237 690 00 00 00.
            $values['receiver'] = (string) preg_replace('/\D+/', '', $receiver);
        }

        return $client->messages->{$this->type}(...$values);
    }
}
