<?php

namespace Modules\Accounting\Providers;

use Illuminate\Database\Eloquent\Factory;
use Illuminate\Support\ServiceProvider;

class AccountingServiceProvider extends ServiceProvider
{
    /**
     * Boot the application events.
     *
     * @return void
     */
    public function boot()
    {
        $this->registerTranslations();
        $this->registerConfig();
        $this->registerViews();
        $this->registerFactories();
        $this->loadMigrationsFrom(__DIR__.'/../Database/Migrations');

        // Automatic posting engine. It replaces the old per-location "default map" listeners
        // (MapSellTransaction, MapPaymentTransaction, ...), which only covered some screens and
        // would post the same operations twice.
        \App\Transaction::saved(function ($transaction) {
            \Modules\Accounting\Utils\AutoPostingEngine::queueTransaction($transaction->id);
        });
        \App\Transaction::deleted(function ($transaction) {
            app(\Modules\Accounting\Utils\AutoPostingEngine::class)->removeTransactionEntries($transaction->id);
        });
        \App\TransactionPayment::saved(function ($payment) {
            \Modules\Accounting\Utils\AutoPostingEngine::queuePayment($payment->id);
        });
        \App\TransactionPayment::deleted(function ($payment) {
            app(\Modules\Accounting\Utils\AutoPostingEngine::class)->removePaymentEntries($payment->id);
        });

        // Every customer / supplier has its own ledger account in the chart of accounts
        \App\Contact::created(function ($contact) {
            \Modules\Accounting\Utils\AccountingUtil::createContactLedger($contact);
        });

        \App\Contact::updated(function ($contact) {
            \Modules\Accounting\Utils\AccountingUtil::syncContactLedgerName($contact);
            if ($contact->wasChanged('type')) {
                \Modules\Accounting\Utils\AccountingUtil::createContactLedger($contact);
            }
        });
    }

    /**
     * Register the service provider.
     *
     * @return void
     */
    public function register()
    {
        $this->app->register(RouteServiceProvider::class);
    }

    /**
     * Register config.
     *
     * @return void
     */
    protected function registerConfig()
    {
        $this->publishes([
            __DIR__.'/../Config/config.php' => config_path('accounting.php'),
        ], 'config');
        $this->mergeConfigFrom(
            __DIR__.'/../Config/config.php', 'accounting'
        );
    }

    /**
     * Register views.
     *
     * @return void
     */
    public function registerViews()
    {
        $viewPath = resource_path('views/modules/accounting');

        $sourcePath = __DIR__.'/../Resources/views';

        $this->publishes([
            $sourcePath => $viewPath,
        ], 'views');

        $this->loadViewsFrom(array_merge(array_map(function ($path) {
            return $path.'/modules/accounting';
        }, config('view.paths')), [$sourcePath]), 'accounting');
    }

    /**
     * Register translations.
     *
     * @return void
     */
    public function registerTranslations()
    {
        $langPath = resource_path('lang/modules/accounting');

        if (is_dir($langPath)) {
            $this->loadTranslationsFrom($langPath, 'accounting');
        } else {
            $this->loadTranslationsFrom(__DIR__.'/../Resources/lang', 'accounting');
        }
    }

    /**
     * Register an additional directory of factories.
     *
     * @return void
     */
    public function registerFactories()
    {
        if (! app()->environment('production') && $this->app->runningInConsole()) {
            app(Factory::class)->load(__DIR__.'/../Database/factories');
        }
    }

    /**
     * Get the services provided by the provider.
     *
     * @return array
     */
    public function provides()
    {
        return [];
    }
}
