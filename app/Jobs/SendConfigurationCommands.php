<?php
namespace App\Jobs;

use App\Jobs\Job;
use Illuminate\Queue\SerializesModels;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Contracts\Queue\ShouldQueue;
use Tobuli\Services\DeviceActivationLog;

class SendConfigurationCommands extends Job implements ShouldQueue
{
    use InteractsWithQueue, SerializesModels;

    private $smsManager;
    private $phoneNumber;
    private $commands;
    private $logId;

    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct($smsManager, $phoneNumber, $commands, $logId = null)
    {
        $this->logId = $logId;
        $this->queue = 'send';
        $this->smsManager = $smsManager;
        $this->phoneNumber = $phoneNumber;
        $this->commands = $commands;
    }

    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle()
    {
        // MotoTrack: when sent immediately (not by the queue worker) the SMS delays must not hit the
        // web request time limit, and the sending must finish even though the page has already answered
        @set_time_limit(300);
        @ignore_user_abort(true);

        $status = 1;
        $results = [];
        $firstError = null;

        DeviceActivationLog::update($this->logId, ['status' => 'sending']);

        foreach ($this->commands as $command) {
            try {
                $this->smsManager->send($this->phoneNumber, $command);
                $results[] = ['command' => $command, 'ok' => true];
            } catch (\Throwable $e) {
                $status = 0;
                $msg = strip_tags($e->getMessage());
                $firstError = $firstError ?: $msg;
                $results[] = ['command' => $command, 'ok' => false, 'error' => $msg];
            }

            sleep(config('tobuli.device_configuration.delay', 5));
        }

        $okCount = count(array_filter($results, function ($r) { return $r['ok']; }));
        DeviceActivationLog::update($this->logId, [
            'status'  => $okCount === count($results) ? 'sent' : ($okCount ? 'partial' : 'failed'),
            'results' => json_encode($results, JSON_UNESCAPED_UNICODE),
            'error'   => $firstError ? mb_substr($firstError, 0, 500) : null,
            'sent_at' => date('Y-m-d H:i:s'),
        ]);
    }
}
