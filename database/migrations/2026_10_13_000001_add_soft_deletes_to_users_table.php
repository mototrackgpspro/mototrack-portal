<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Users are soft deleted: the row stays (with `deleted_at`), but the user can no longer log in, and the user is
 * left out of every normal query. An admin can restore a user. `deleted_reason` says who removed the account.
 */
class AddSoftDeletesToUsersTable extends Migration
{
    public function up()
    {
        if (!Schema::hasColumn('users', 'deleted_at')) {
            Schema::table('users', function (Blueprint $table) {
                $table->timestamp('deleted_at')->nullable()->index();
            });
        }

        if (!Schema::hasColumn('users', 'deleted_reason')) {
            Schema::table('users', function (Blueprint $table) {
                $table->string('deleted_reason', 100)->nullable();
            });
        }
    }

    public function down()
    {
        if (Schema::hasColumn('users', 'deleted_reason')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('deleted_reason');
            });
        }

        if (Schema::hasColumn('users', 'deleted_at')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('deleted_at');
            });
        }
    }
}
