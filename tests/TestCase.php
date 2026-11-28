<?php

namespace Tests;

use Illuminate\Contracts\Config\Repository;
use Livewire\LivewireServiceProvider;
use Orchestra\Testbench\TestCase as OrchestraTestCase;
use Webpatser\LivewireGate\GateServiceProvider;

abstract class TestCase extends OrchestraTestCase
{
    protected function getPackageProviders($app): array
    {
        return [LivewireServiceProvider::class, GateServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        tap($app['config'], function (Repository $config): void {
            $config->set('session.driver', 'array');
            $config->set('livewire-gate.drivers.turnstile.site_key', null);
            $config->set('livewire-gate.drivers.turnstile.secret_key', null);
            $config->set('livewire-gate.drivers.hcaptcha.site_key', null);
            $config->set('livewire-gate.drivers.hcaptcha.secret_key', null);
            $config->set('livewire-gate.drivers.recaptcha.site_key', null);
            $config->set('livewire-gate.drivers.recaptcha.secret_key', null);
        });
    }
}
