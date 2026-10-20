<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * MotoTrack: one kind of time everywhere - Bangladesh time (Asia/Dhaka).
 *
 * Before: Traccar had decoder.timezone = Asia/Dhaka, which moved every GPS time 6 hours back, so GPS times
 * were saved like UTC while everything else (server time, payments, expiry, logs) was saved in Bangladesh time.
 * Pages that mixed the two showed times 6 hours wrong.
 *
 * After (together with removing decoder.timezone from /opt/traccar/conf/traccar.xml):
 *  - new GPS times arrive in Bangladesh time;
 *  - this migration moves the GPS times already saved forward by 6 hours;
 *  - every account uses "UTC 00:00" = no conversion, the stored Bangladesh time is shown as it is.
 *
 * Run it right after Traccar is restarted without decoder.timezone, while the insert worker is stopped
 * (see the switch steps). down() moves the times back - only valid right after up().
 */
class StoreGpsTimesInBdTime extends Migration
{
    const HOURS = 6;

    /** traccar_devices columns that hold GPS times */
    const DEVICE_COLUMNS = [
        'time', 'device_time', 'moved_at', 'stoped_at', 'move_begin_at', 'stop_begin_at',
        'parked_end_at', 'engine_on_at', 'engine_off_at', 'engine_changed_at',
    ];

    public function up()
    {
        $this->setAccountsToNoConversion();
        $this->shift('+');
    }

    public function down()
    {
        $this->shift('-');
    }

    private function setAccountsToNoConversion(): void
    {
        if (! Schema::hasTable('users') || ! Schema::hasTable('timezones')) {
            return;
        }

        $id = DB::table('timezones')->where('zone', '+0hours')->value('id');

        if ($id) {
            DB::table('users')->update(['timezone_id' => $id]);
        }
    }

    private function shift(string $sign): void
    {
        $web = DB::connection();

        // each device's last GPS time and the moved / stopped / engine times taken from GPS
        if (Schema::hasTable('traccar_devices')) {
            foreach (self::DEVICE_COLUMNS as $column) {
                if (Schema::hasColumn('traccar_devices', $column)) {
                    $this->shiftColumn($web, 'traccar_devices', $column, $sign);
                }
            }
        }

        // alert / event times (taken from the GPS position)
        if (Schema::hasTable('events') && Schema::hasColumn('events', 'time')) {
            $this->shiftColumn($web, 'events', 'time', $sign);
        }

        // GPS history: one positions_<id> table per device in the tracker database
        $traccar = DB::connection('traccar_mysql');
        $database = $traccar->getDatabaseName();

        $tables = $traccar->select(
            "SELECT TABLE_NAME AS name FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_NAME LIKE 'positions\\_%'",
            [$database]
        );

        foreach ($tables as $table) {
            $name = $table->name;

            if (! preg_match('/^positions_\d+$/', $name)) {
                continue;
            }

            foreach (['time', 'device_time'] as $column) {
                if ($this->hasColumn($traccar, $database, $name, $column)) {
                    $this->shiftColumn($traccar, $name, $column, $sign);
                }
            }
        }
    }

    private function shiftColumn($connection, string $table, string $column, string $sign): void
    {
        $connection->statement(
            "UPDATE `{$table}` SET `{$column}` = `{$column}` {$sign} INTERVAL " . self::HOURS . " HOUR
             WHERE `{$column}` IS NOT NULL AND `{$column}` > '1971-01-01 00:00:00'"
        );
    }

    private function hasColumn($connection, string $database, string $table, string $column): bool
    {
        return (bool) $connection->selectOne(
            'SELECT 1 AS ok FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND COLUMN_NAME = ?',
            [$database, $table, $column]
        );
    }
}
