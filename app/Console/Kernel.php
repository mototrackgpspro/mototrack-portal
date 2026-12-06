<?php namespace App\Console;

use App\Console\Scheduling\StableEventMutex;
use App\Console\Scheduling\StableSchedulingMutex;
use Illuminate\Console\Scheduling\EventMutex;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Console\Scheduling\SchedulingMutex;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel {

    /**
     * MotoTrack: jobs that send SMS / email / push / calls to customers or talk to a payment gateway.
     * With SCHEDULE_SENDING_JOBS=false in .env they are skipped on that server (test server while
     * another server is still live for the same customers). Not set = they run, as before.
     */
    const SENDING_JOBS = [
        'schedules:check',             // scheduled report emails
        'subscriptions:check',         // payment gateway renewals
        'devices_expiration:check',    // expiry SMS / events
        'users_expiration:check',      // expiry SMS / email
        'devices:expiry_supervisor',   // expiry SMS + deactivation
        'dgepay:reconcile',            // DGePay
        'payments:recover-app',        // DGePay
        'devices:bill_call_reminders', // calls in the app
        'devices:auto_repair',         // SMS to trackers (restart)
        'server:alert-sms',            // SMS to the admins
    ];

    public function __construct(Application $app, Dispatcher $events)
    {
        // MotoTrack: lock names that are the same on every server (see App\Console\Scheduling\StableMutexName),
        // so "on one server" and "without overlapping" also work between servers that share the Redis cache.
        // Must be bound before the Schedule is built.
        $app->singleton(EventMutex::class, StableEventMutex::class);
        $app->singleton(SchedulingMutex::class, StableSchedulingMutex::class);

        parent::__construct($app, $events);
    }

    /**
     * The Artisan commands provided by your application.
     *
     * @var array
     */
    protected $commands = [
        'App\Console\Commands\Inspire',
        'App\Console\Commands\Tracker\RestartCommand',
        'App\Console\Commands\Tracker\ConfigCommand',
        'App\Console\Commands\Tracker\ConfigAliasCommand',
        'App\Console\Commands\Socket\SSLCertCommand',
        'App\Console\Commands\Socket\ServiceCommand',
        'App\Console\Commands\AutoCleanServerCommand',
        'App\Console\Commands\AutoCleanServerFilterCommand',
        'App\Console\Commands\BackupMysqlCommand',
        'App\Console\Commands\CheckAlertsCommand',
        'App\Console\Commands\CheckServerCommand',
        'App\Console\Commands\CheckServiceCommand',
        'App\Console\Commands\CheckServiceExpireCommand',
        'App\Console\Commands\CheckDeviceModelCacheCommand',
        'App\Console\Commands\CheckSchedulesCommand',
        'App\Console\Commands\CleanServerCommand',
        'App\Console\Commands\CleanReportLogCommand',
        'App\Console\Commands\CleanDevicesCommand',
        'App\Console\Commands\CleanEventsCommand',
        'App\Console\Commands\CleanUnregisteredDeviceLogCommand',
        'App\Console\Commands\CleanUserCommand',
        'App\Console\Commands\CleanDeviceCamerasCommand',
        'App\Console\Commands\CleanExpiredSharingsCommand',
        'App\Console\Commands\CleanModelCommand',
        'App\Console\Commands\ReportsDailyCommand',
        'App\Console\Commands\SendEventsCommand',
        'App\Console\Commands\ReportsCleanCommand',
        'App\Console\Commands\ServerTranslationsCommand',
        'App\Console\Commands\OptimizeServerDBCommand',
        'App\Console\Commands\CompressLogsCommand',
        'App\Console\Commands\UpdateIconsCommand',
        'App\Console\Commands\InsertCommand',
        'App\Console\Commands\SendServerSmsCommand',
        'App\Console\Commands\SendCustomerLoginSmsCommand',
        'App\Console\Commands\CheckPositionsCommand',
        'App\Console\Commands\CheckTimeCommand',
        'App\Console\Commands\ResetDevicesTimezoneCommand',
        'App\Console\Commands\CheckSubscriptionsCommand',
        'App\Console\Commands\CheckDevicesExpirationCommand',
        'App\Console\Commands\CheckOfflineDevices',
        'App\Console\Commands\CheckUsersExpirationCommand',
        'App\Console\Commands\SettingsCommand',
        'App\Console\Commands\ArchiveChecklistsCommand',
        'App\Console\Commands\KeyCreateCommand',
        'App\Console\Commands\GeoCacheSetupCommand',
        'App\Console\Commands\CopyDevicesCommand',
        'App\Console\Commands\CalcVirtualOdometerCommand',
        'App\Console\Commands\SplitDevicesCommand',
        'App\Console\Commands\FakeDevicesCommand',
        'App\Console\Commands\DropDeviceFreeTablesCommand',
        'App\Console\Commands\RegenerateDeviceCamerasCommand',
        'App\Console\Commands\AlterPositionTablesCommand',
        'App\Console\Commands\BackupManageCommand',
        'App\Console\Commands\DeleteInvalidFuelEventsCommand',
        'App\Console\Commands\DeviceExpirySupervisorCommand',
        'App\Console\Commands\DevicesAutoSetupCommand',
        'App\Console\Commands\DgepayReconcileCommand',
        'App\Console\Commands\SyncManagerRegionDevicesCommand',
        'App\Console\Commands\BillCallRemindersCommand',
        'App\Console\Commands\TestCallAlertCommand',
        'App\Console\Commands\DevicesAutoRepairCommand',
        'App\Console\Commands\CleanOldPositionsCommand',
        'App\Console\Commands\ServerAlertSmsCommand',
        'App\Console\Commands\RecordAppPaymentCommand',
        'App\Console\Commands\RecoverAppPaymentsCommand',
        'App\Console\Commands\PlaybackCheckCommand',
        'App\Console\Commands\DistanceHoursCommand',
    ];

    /**
     * Define the application's command schedule.
     *
     * @param  \Illuminate\Console\Scheduling\Schedule  $schedule
     * @return void
     */
    protected function schedule(Schedule $schedule)
    {
        $schedule
            ->command('queue:restart')
            ->hourly();

        $schedule->command('queue:work redis --sleep=3 --tries=1 --queue=tracker')
            ->everyMinute()
            ->runInBackground()   // never block schedule:run (a foreground queue:work runs forever and hangs the scheduler)
            ->withoutOverlapping();

        // MotoTrack: GPS device activation SMS are queued on the "send" queue. Without a worker for
        // that queue they are never sent, so make sure it is processed even if supervisor has none.
        $schedule->command('queue:work redis --queue=send --tries=1 --stop-when-empty')
            ->everyMinute()
            ->runInBackground()   // activation / server SMS: drain the "send" queue without blocking the tick
            ->withoutOverlapping();

        // MotoTrack: "systemctl restart supervisord" (hourly at :03) removed. The scheduler runs as www-data, which
        // may not restart services, so it always failed (exit 1, "interactive authentication required"); and if it
        // had worked it would have stopped every worker (positions, alerts, scheduler) once an hour.
        // queue:restart above refreshes the queue workers; scripts/watchdog.sh (root cron) restarts crashed workers.

        $schedule
            ->command('schedules:check')
            ->everyMinute();

        $schedule
            ->command('subscriptions:check')
            ->hourly();

        // MotoTrack: devices expire at 12:00 PM Bangladesh time on their expiry date (Device::isExpired()). The hourly
        // run at 12:00 (BD) writes the "expired" events right then.
        $schedule
            ->command('devices_expiration:check')
            ->hourly()
            ->timezone('Asia/Dhaka');

        $schedule
            ->command('users_expiration:check')
            ->hourly();

        $schedule
            ->command('camera:clean')
            ->daily();

        $schedule
            ->command('sharing:clean')
            ->everyMinute();

        $schedule
            ->command('checklists:archive')
            ->withoutOverlapping();

        // MotoTrack: runs about 90 s (own loop), so in the background: it must not delay the jobs after it.
        // The overlap lock expires after 5 min if a run is killed.
        $schedule
            ->command('devices:check_offline')
            ->everyMinute()
            ->withoutOverlapping(5)
            ->runInBackground();

        // hourly: SMS on the last 3 days (not after 12 PM on the expiry day); the device expires at 12:00 PM (BD) and the
        // 12:00 run sends the "expired" SMS
        $schedule
            ->command('devices:expiry_supervisor')
            ->hourly()
            ->timezone('Asia/Dhaka')
            ->withoutOverlapping();

        // DGePay safety net: activate paid orders whose callback/IPN was missed
        $schedule
            ->command('dgepay:reconcile')
            ->everyFiveMinutes()
            ->withoutOverlapping();

        // MotoTrack: due bill reminder calls in the app at 6 PM and 9 PM Bangladesh time (one per account each time;
        // before the bill day only the 6 PM one, see BillCallRemindersCommand)
        $schedule
            ->command('devices:bill_call_reminders')
            ->cron('0 18,21 * * *')
            ->timezone('Asia/Dhaka')
            ->withoutOverlapping();

        // MotoTrack: trackers online with the ignition on but no new GPS location for 30 min get one restart SMS
        // (RESET#), through the "send" queue. Only active, not expired devices of an
        // active customer. Every 5 hours (00:20, 05:20, 10:20, 15:20, 20:20); once per tracker per 6 hours, max 30 per run.
        // Check by hand first: php artisan devices:auto_repair --dry-run
        // AUTO_REPAIR_ENABLED=false in .env = never on this server (the command refuses too). Not set = runs.
        $schedule
            ->command('devices:auto_repair')
            ->cron('20 */5 * * *')
            ->timezone('Asia/Dhaka')
            ->when(function () {
                return (bool) env('AUTO_REPAIR_ENABLED', true);
            })
            ->withoutOverlapping()
            ->runInBackground();

        // MotoTrack: a manager sees every vehicle of his region, also the ones added after he was saved
        $schedule
            ->command('managers:sync-region-devices')
            ->everyFiveMinutes();

        // MotoTrack: delete GPS positions older than 90 days, every night at 3:10 AM Bangladesh time (quiet hours).
        // Only position history; devices, events, reports and users are kept. Check first: php artisan positions:clean --dry-run
        $schedule
            ->command('positions:clean --days=90')
            ->dailyAt('03:10')
            ->timezone('Asia/Dhaka')
            ->withoutOverlapping()
            ->runInBackground();

        // MotoTrack: SMS to the admins when the Server Status pop-up has a problem (and when it is fixed).
        // Numbers: SERVER_ALERT_SMS_TO in .env, or the defaults in the command. Test: php artisan server:alert-sms --test
        $schedule
            ->command('server:alert-sms')
            ->everyMinute()
            ->withoutOverlapping(10);

        // MotoTrack: app payments (MOTO-APP) paid at DGePay but refused by /api/ipn are recorded when it is safe
        // (DGePay confirms, customer + vehicles + plan are known). Never duplicates. Check: payments:recover-app --dry-run
        $schedule
            ->command('payments:recover-app --days=3')
            ->everyTenMinutes()
            ->withoutOverlapping(30);

        // MotoTrack: km per vehicle per hour, by the same rules as Playback (device_distance_hours). Every report, the
        // app and the odometer read it, so they all show the same km. Only reads positions; no SMS / payments.
        // Vehicles seen for the first time are set up 20 per run (about 6-8 hours for the whole fleet after the update);
        // until then their km are calculated live. By hand: php artisan distance:hours --device=ID
        $schedule
            ->command('distance:hours')
            ->everyFiveMinutes()
            ->withoutOverlapping(60)
            ->runInBackground();

        // MotoTrack: several servers (load balancer) - no job may ever run twice.
        //  - onOneServer: when more than one server runs the scheduler on the same Redis cache, only the first
        //    takes the job for that minute; the others skip it. With one server it changes nothing.
        //  - SCHEDULE_SENDING_JOBS=false (.env): skip the customer SMS / email / payment jobs on this server.
        //    Not set = true, so a server without the line works exactly as before.
        $sendingJobs = (bool) env('SCHEDULE_SENDING_JOBS', true);

        foreach ($schedule->events() as $event) {
            $event->onOneServer();

            if (!$sendingJobs) {
                $name = strtok(ScheduleMonitor::label($event), ' ');

                if (in_array($name, self::SENDING_JOBS, true)) {
                    $event->skip(function () {
                        return true;
                    });
                }
            }
        }

        // MotoTrack: keep this LAST - records every run of the jobs above for the admin "Server Status" page
        // (start, end, duration, exit code, output when it fails). It only listens and never changes a job.
        ScheduleMonitor::attach($schedule);
    }

    /**
     * Register the commands for the application.
     *
     * @return void
     */
    // protected function commands()
    // {
    //     $this->load(__DIR__.'/Commands');

    //     require base_path('routes/console.php');
    // }
}
