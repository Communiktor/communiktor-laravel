<?php

namespace Communiktor\Laravel\Tests;

use Communiktor\Laravel\CommuniktorServiceProvider;

abstract class TestCase extends \Orchestra\Testbench\TestCase
{
    protected function getPackageProviders($app): array
    {
        return [CommuniktorServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('app.key', 'base64:'.base64_encode(str_repeat('k', 32)));
        $app['config']->set('communiktor', ['key' => 'key', 'instance' => 'SHOP', 'webhook_secret' => 'whsec_test', 'url' => 'https://api.communiktor.com', 'timeout' => 30]);
    }
}
