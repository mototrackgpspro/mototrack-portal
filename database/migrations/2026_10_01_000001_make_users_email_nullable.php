<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class MakeUsersEmailNullable extends Migration
{
    /**
     * Email is optional for users (removed from the add / edit user form).
     * The unique index stays - MySQL allows many NULLs in a unique column.
     * Password reset codes are now sent by SMS, so they are stored by phone number.
     *
     * @return void
     */
    public function up()
    {
        DB::statement('ALTER TABLE `users` MODIFY `email` VARCHAR(255) NULL DEFAULT NULL');

        if (Schema::hasTable('password_reset_codes')) {
            DB::statement('ALTER TABLE `password_reset_codes` MODIFY `email` VARCHAR(255) NULL DEFAULT NULL');

            Schema::table('password_reset_codes', function (Blueprint $table) {
                if (!Schema::hasColumn('password_reset_codes', 'phone_number')) {
                    $table->string('phone_number', 32)->nullable()->index()->after('email');
                }
            });
        }
    }

    /**
     * @return void
     */
    public function down()
    {
        if (Schema::hasTable('password_reset_codes') && Schema::hasColumn('password_reset_codes', 'phone_number')) {
            Schema::table('password_reset_codes', function (Blueprint $table) {
                $table->dropIndex(['phone_number']);
                $table->dropColumn('phone_number');
            });
        }

        // users without an email would block reverting to NOT NULL
        DB::statement("UPDATE `users` SET `email` = CONCAT('user', `id`, '@no-email.local') WHERE `email` IS NULL");
        DB::statement('ALTER TABLE `users` MODIFY `email` VARCHAR(255) NOT NULL');
    }
}
