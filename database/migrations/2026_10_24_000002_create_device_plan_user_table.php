<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateDevicePlanUserTable extends Migration
{
    /**
     * Device plans assigned to a user (Admin -> Users -> add / edit -> Device plans).
     * The app's device plan list (api/device-plans) and app checkout only use the user's plans.
     *
     * @return void
     */
    public function up()
    {
        if (Schema::hasTable('device_plan_user')) {
            return;
        }

        Schema::create('device_plan_user', function (Blueprint $table) {
            $table->unsignedInteger('device_plan_id');
            $table->unsignedInteger('user_id');

            $table->primary(['device_plan_id', 'user_id']);
            $table->index('user_id');

            $table->foreign('device_plan_id')->references('id')->on('device_plans')->onDelete('cascade');
            $table->foreign('user_id')->references('id')->on('users')->onDelete('cascade');
        });
    }

    /**
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('device_plan_user');
    }
}
