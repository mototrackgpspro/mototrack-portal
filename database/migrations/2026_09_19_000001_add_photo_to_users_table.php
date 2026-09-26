<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddPhotoToUsersTable extends Migration
{
    public function up()
    {
        if (Schema::hasColumn('users', 'photo')) {
            return;
        }

        Schema::table('users', function (Blueprint $table) {
            $table->string('photo')->nullable()->after('phone_number');
        });
    }

    public function down()
    {
        if (! Schema::hasColumn('users', 'photo')) {
            return;
        }

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('photo');
        });
    }
}
