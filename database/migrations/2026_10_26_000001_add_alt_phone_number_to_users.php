<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * MotoTrack: alternative phone number for a user (optional, shown in the add / edit user form).
 */
class AddAltPhoneNumberToUsers extends Migration
{
    public function up()
    {
        if (! Schema::hasColumn('users', 'alt_phone_number')) {
            Schema::table('users', function (Blueprint $table) {
                $table->string('alt_phone_number', 32)->nullable()->after('phone_number');
            });
        }
    }

    public function down()
    {
        if (Schema::hasColumn('users', 'alt_phone_number')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('alt_phone_number');
            });
        }
    }
}
