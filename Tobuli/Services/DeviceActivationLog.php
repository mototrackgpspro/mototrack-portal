<?php

namespace Tobuli\Services;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * History of "GPS device activation" (device configuration by SMS).
 *
 * One row per activation: who sent it, to which device / SIM, which template and APN,
 * the exact SMS commands, and the result reported by the sending job.
 * The table is created automatically the first time it is needed (no migration step).
 *
 * status: queued -> sending -> sent | partial | failed
 */
class DeviceActivationLog
{
    const TABLE = 'device_activation_logs';

    public static function ensureTable(): bool
    {
        static $checked = null;
        if ($checked !== null) return $checked;

        try {
            if (!Schema::hasTable(self::TABLE)) {
                Schema::create(self::TABLE, function (Blueprint $t) {
                    $t->increments('id');
                    $t->unsignedInteger('user_id')->nullable()->index();
                    $t->unsignedInteger('device_id')->nullable()->index();
                    $t->string('device_name')->nullable();
                    $t->string('imei', 64)->nullable()->index();
                    $t->string('sim_number', 64)->nullable();
                    $t->unsignedInteger('config_id')->nullable();
                    $t->string('config_name')->nullable();
                    $t->string('apn_name')->nullable();
                    $t->text('commands')->nullable();         // JSON array of the SMS texts
                    $t->text('results')->nullable();          // JSON array [{command, ok, error}]
                    $t->string('status', 20)->default('queued')->index();
                    $t->string('error', 500)->nullable();
                    $t->string('source', 30)->nullable();     // map popup | add device | script
                    $t->dateTime('created_at')->nullable()->index();
                    $t->dateTime('sent_at')->nullable();
                });
            }
            $checked = true;
        } catch (\Throwable $e) {
            \Log::error('DeviceActivationLog table: ' . $e->getMessage());
            $checked = false;
        }

        return $checked;
    }

    /** @return int|null id of the new log row */
    public static function start(string $phone, array $commands, array $context = [])
    {
        if (!self::ensureTable()) return null;

        try {
            $device = $context['device'] ?? null;
            $config = $context['config'] ?? null;
            $user   = $context['user'] ?? (auth()->check() ? auth()->user() : null);

            return DB::table(self::TABLE)->insertGetId([
                'user_id'     => $user->id ?? null,
                'device_id'   => $device->id ?? null,
                'device_name' => $device->name ?? null,
                'imei'        => $device->imei ?? null,
                'sim_number'  => $phone,
                'config_id'   => $config->id ?? null,
                'config_name' => $config ? trim($config->brand . ' ' . $config->model) : null,
                'apn_name'    => $context['apn_name'] ?? null,
                'commands'    => json_encode(array_values($commands), JSON_UNESCAPED_UNICODE),
                'status'      => 'queued',
                'source'      => $context['source'] ?? null,
                'created_at'  => date('Y-m-d H:i:s'),
            ]);
        } catch (\Throwable $e) {
            \Log::error('DeviceActivationLog start: ' . $e->getMessage());
            return null;
        }
    }

    public static function update($id, array $values): void
    {
        if (!$id || !self::ensureTable()) return;

        try {
            DB::table(self::TABLE)->where('id', $id)->update($values);
        } catch (\Throwable $e) {
            \Log::error('DeviceActivationLog update: ' . $e->getMessage());
        }
    }
}
