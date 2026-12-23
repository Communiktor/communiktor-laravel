<?php

declare(strict_types=1);

namespace Communiktor\Laravel;

use Communiktor\Communiktor;
use Illuminate\Notifications\Notification;

final class CommuniktorChannel
{
    public function __construct(private readonly Communiktor $client) {}

    /** The identifier of the message, null when the notifiable has no number. */
    public function send(mixed $notifiable, Notification $notification): ?string
    {
        /** @phpstan-ignore method.notFound (written by the application) */
        $message = $notification->toCommuniktor($notifiable);
        $message = is_string($message) ? CommuniktorMessage::text($message) : $message;
        if (! $message->hasReceiver()) {
            $receiver = (string) $notifiable->routeNotificationFor('communiktor', $notification);
            if ($receiver === '') {
                return null;
            }
            $message->to($receiver);
        }

        return $message->send($this->client);
    }
}
