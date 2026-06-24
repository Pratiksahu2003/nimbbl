<?php

namespace Nimbbl\Laravel;

use Illuminate\Support\ServiceProvider;
use Nimbbl\Api\RestClient\NimbblClient;
class NimbblServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/nimbbl.php', 'nimbbl');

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
                $app['cache']->store()
            );
        });

        $this->app->alias(NimbblManager::class, 'nimbbl');
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__.'/../config/nimbbl.php' => config_path('nimbbl.php'),
            ], 'nimbbl-config');
        }

        if ($this->app['config']['nimbbl']['register_routes']) {
            $this->loadRoutesFrom(__DIR__.'/../routes/nimbbl.php');
        }
    }
}
