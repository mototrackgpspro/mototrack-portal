<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * MotoTrack: GT06 / Concox tracker commands.
 *
 * 1. Activation list used when a NEW device is added (the Concox / GT06 device configuration):
 *      APN, SERVER, GMT  -> unchanged
 *      TIMER,10,300#     -> TIMER,10,60#   (parked: every 60 s instead of every 5 min)
 *      + HBT,1#          heartbeat every minute, so parked devices do not show offline
 *      + SENDS,30#       GPS stays on 30 min after the vehicle stops
 *      RESET#            stays last
 *    The row is marked "edited" so the GPSWox config update does not overwrite it.

 * The single commands for installed devices (engine cut, restart ...) are in
 * config/mt_sms_commands.php and shown in the Devices table Actions menu.
 */
class UpdateGt06ActivationCommands extends Migration
{
    const TIMER     = 'TIMER,10,60#';
    const OLD_TIMER = 'TIMER,10,300#';
    const HBT       = 'HBT,1#';
    const SENDS     = 'SENDS,30#';
    const RESET     = 'RESET#';

    const ACTION_BRAND = 'GT06 action:';

    public function up()
    {
        if (! Schema::hasTable('device_config')) {
            return;
        }

        // 1. activation list of the Concox / GT06 configuration(s)
        foreach ($this->gt06Configs() as $row) {
            $commands = json_decode($row->commands, true);

            if (! is_array($commands)) {
                continue;
            }

            $result = [];
            $added  = false;

            foreach ($commands as $command) {
                $upper = strtoupper(trim($command));

                // old values of the commands we set are replaced
                if (strpos($upper, 'HBT,') === 0 || strpos($upper, 'SENDS,') === 0) {
                    continue;
                }

                if (strpos($upper, 'TIMER,') === 0) {
                    $result[] = self::TIMER;
                    continue;
                }

                if ($upper === self::RESET && ! $added) {
                    $result[] = self::HBT;
                    $result[] = self::SENDS;
                    $added = true;
                }

                $result[] = $command;
            }

            if (! $added) {
                $result[] = self::HBT;
                $result[] = self::SENDS;
            }

            DB::table('device_config')->where('id', $row->id)->update([
                'commands'   => json_encode(array_values($result)),
                'edited'     => 1,
                'updated_at' => now(),
            ]);
        }

        // 2. the device list commands are in config/mt_sms_commands.php (Actions -> SMS commands);
        //    remove the extra "GT06 action:" entries an earlier version of this file added
        DB::table('device_config')->where('brand', self::ACTION_BRAND)->delete();
    }

    public function down()
    {
        if (! Schema::hasTable('device_config')) {
            return;
        }

        DB::table('device_config')->where('brand', self::ACTION_BRAND)->delete();

        foreach ($this->gt06Configs() as $row) {
            $commands = json_decode($row->commands, true);

            if (! is_array($commands)) {
                continue;
            }

            $result = [];

            foreach ($commands as $command) {
                if ($command === self::HBT || $command === self::SENDS) {
                    continue;
                }

                $result[] = $command === self::TIMER ? self::OLD_TIMER : $command;
            }

            DB::table('device_config')->where('id', $row->id)->update([
                'commands'   => json_encode(array_values($result)),
                'updated_at' => now(),
            ]);
        }
    }

    /** Concox / GT06 configurations that contain a TIMER command (the activation list). */
    private function gt06Configs()
    {
        return DB::table('device_config')
            ->where('brand', '!=', self::ACTION_BRAND)
            ->where(function ($query) {
                $query->where('brand', 'like', '%concox%')
                    ->orWhere('model', 'like', '%GT06%');
            })
            ->where('commands', 'like', '%TIMER,%')
            ->get(['id', 'commands']);
    }
}
