<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * MotoTrack: all accounts use Bangladesh time (UTC +6:00).
 * Existing accounts are switched here once; new or edited accounts are kept on UTC +6:00
 * by the User model (Tobuli\Entities\User::boot -> saving).
 */
class SetBdTimezoneForAllUsers extends Migration
{
    public function up()
    {
        if (! Schema::hasTable('users') || ! Schema::hasTable('timezones')) {
            return;
        }

        $bdTimezoneId = DB::table('timezones')->where('zone', '+6hours')->value('id');

        if (! $bdTimezoneId) {
            return;
        }

        DB::table('users')
            ->where(function ($query) use ($bdTimezoneId) {
                $query->whereNull('timezone_id')->orWhere('timezone_id', '<>', $bdTimezoneId);
            })
            ->update(['timezone_id' => $bdTimezoneId]);
    }

    public function down()
    {
        // not reversible on purpose: every account must stay on Bangladesh time
    }
}
