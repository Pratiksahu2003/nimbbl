<?php

namespace Nimbbl\Laravel;

use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Nimbbl\Api\RestClient\NimbblClient;
use Nimbbl\Laravel\Events\NimbblPaymentCallbackReceived;
use Nimbbl\Laravel\Events\NimbblWebhookReceived;
use Nimbbl\Laravel\Listeners\RecordNimbblCallback;
use Nimbbl\Laravel\Listeners\RecordNimbblWebhook;
use Nimbbl\Laravel\Services\PaymentRecorder;

class NimbblServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/nimbbl.php', 'nimbbl');

        $this->app->singleton(PaymentRecorder::class);

        $this->app->singleton(NimbblClient::class, function ($app) {
            $config = $app['config']['nimbbl'];

            $client = new NimbblClient(
                $config['access_key'],
                $config['access_secret'],
                $config['base_url'],
                $config['api_version']
            );

            if (! empty($config['log_file'])) {
                NimbblClient::setLogFile($config['log_file']);
            }

            return $client;
        });

        $this->app->singleton(NimbblManager::class, function ($app) {
            return new NimbblManager(
                $app->make(NimbblClient::class),
                $app['config']['nimbbl'],
                $app['cache']->store(),
                $app->make(PaymentRecorder::class)
            );
        });

        $this->app->alias(NimbblManager::class, 'nimbbl');
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');

        Event::listen(NimbblWebhookReceived::class, RecordNimbblWebhook::class);
        Event::listen(NimbblPaymentCallbackReceived::class, RecordNimbblCallback::class);

        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__.'/../config/nimbbl.php' => config_path('nimbbl.php'),
            ], 'nimbbl-config');

            $this->publishes([
                __DIR__.'/../database/migrations' => database_path('migrations'),
            ], 'nimbbl-migrations');
        }

        if ($this->app['config']['nimbbl']['register_routes']) {
            $this->loadRoutesFrom(__DIR__.'/../routes/nimbbl.php');
        }
    }
}
