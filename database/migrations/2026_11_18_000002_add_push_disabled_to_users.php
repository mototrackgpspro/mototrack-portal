<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * MotoTrack: a user who does not want push notifications (the "Disable push notifications" switch in the edit user form).
 * 0 = pushes are sent as before (default for every existing user), 1 = no push is sent to this user's phones.
 */
class AddPushDisabledToUsers extends Migration
{
    public function up()
    {
        if (! Schema::hasColumn('users', 'push_disabled')) {
            Schema::table('users', function (Blueprint $table) {
                $table->boolean('push_disabled')->default(0);
            });
        }
    }

    public function down()
    {
        if (Schema::hasColumn('users', 'push_disabled')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('push_disabled');
            });
        }
    }
}
