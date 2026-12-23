<?php

declare(strict_types=1);

namespace Communiktor\Laravel\Facades;

use Communiktor\Laravel\ClientFactory;
use Communiktor\Resources\Contacts;
use Communiktor\Resources\Files;
use Communiktor\Resources\Groups;
use Communiktor\Resources\Instances;
use Communiktor\Resources\Messages;
use Communiktor\Resources\Otp;
use Communiktor\Resources\PaymentLinks;
use Communiktor\Resources\Templates;
use Communiktor\Resources\Webhooks;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * @method static array account()
 * @method static mixed request(string $method, string $path, array $values = [])
 *
 * @see \Communiktor\Communiktor
 */
final class Communiktor extends Facade
{
    public static function messages(): Messages
    {
        return self::client()->messages;
    }

    /** Files that have no public link. */
    public static function files(): Files
    {
        return self::client()->files;
    }

    /** Verification codes. */
    public static function otp(): Otp
    {
        return self::client()->otp;
    }

    public static function paymentLinks(): PaymentLinks
    {
        return self::client()->paymentLinks;
    }

    public static function contacts(): Contacts
    {
        return self::client()->contacts;
    }

    public static function instances(): Instances
    {
        return self::client()->instances;
    }

    public static function templates(): Templates
    {
        return self::client()->templates;
    }

    public static function groups(): Groups
    {
        return self::client()->groups;
    }

    public static function webhooks(): Webhooks
    {
        return self::client()->webhooks;
    }

    /**
     * Another account than the one of the configuration, for an application
     * where each customer brings their own key.
     */
    public static function using(#[\SensitiveParameter] string $apiKey, ?string $instance = null): \Communiktor\Communiktor
    {
        return app(ClientFactory::class)->make($apiKey, $instance);
    }

    /**
     * For your tests: nothing leaves, and every message, file and code is accepted.
     * Look at what was sent with Http::assertSent().
     */
    public static function fake(): void
    {
        config(['communiktor.key' => config('communiktor.key') ?: 'fake', 'communiktor.instance' => config('communiktor.instance') ?: 'FAKE']);
        self::clearResolvedInstance(\Communiktor\Communiktor::class);
        app()->forgetInstance(\Communiktor\Communiktor::class);
        $api = rtrim((string) config('communiktor.url'), '/');
        Http::fake(["$api/*" => fn () => Http::response([
            'success' => true,
            'data' => [
                'message' => (string) Str::uuid(), 'otp' => (string) Str::uuid(), 'verified' => true, 'status' => 'verified',
                'upload' => ['url' => "$api/fake-upload"], 'url' => "$api/fake-file", 'expiresAt' => now()->addDays(7)->toIso8601ZuluString(),
            ],
        ])]);
    }

    protected static function getFacadeAccessor(): string
    {
        return \Communiktor\Communiktor::class;
    }

    private static function client(): \Communiktor\Communiktor
    {
        return self::getFacadeRoot();
    }
}
