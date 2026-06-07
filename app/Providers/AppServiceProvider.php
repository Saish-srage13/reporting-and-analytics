<?php

namespace App\Providers;

use App\Handlers\LogAlarmHandler;
use App\Models\PassportClient;
use Illuminate\Support\ServiceProvider;
use Laravel\Passport\Passport;
use Opcodes\LogViewer\Facades\LogViewer;
use Saasscaleup\LogAlarm\LogHandler as PackageLogHandler;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Use our Log Alarm handler so customizations survive composer update
        $this->app->bind(PackageLogHandler::class, LogAlarmHandler::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Passport::useClientModel(PassportClient::class);

        // Configure Log Viewer authentication
        LogViewer::auth(function ($request) {
            // Check if user is authenticated via session
            return $request->session()->get('log_viewer_authenticated', false) === true;
        });
    }
}
