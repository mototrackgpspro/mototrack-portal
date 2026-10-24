<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateAmarTeamWebhookDeliveriesTable extends Migration
{
    /**
     * One row per push from Amar Team (POST api/webhooks/amar-team).
     * delivery_id is the same on every retry, so a retry gets the stored answer instead of a second user / device.
     *
     * @return void
     */
    public function up()
    {
        if (Schema::hasTable('amar_team_webhook_deliveries')) {
            return;
        }

        Schema::create('amar_team_webhook_deliveries', function (Blueprint $table) {
            $table->increments('id');
            $table->string('delivery_id', 64)->unique();
            $table->string('event', 50);
            $table->unsignedBigInteger('sale_id')->nullable()->index();
            $table->string('invoice_no', 50)->nullable();
            $table->string('imei', 64)->nullable()->index();
            $table->string('status', 20)->index(); // processing | done | failed
            $table->unsignedInteger('user_id')->nullable();
            $table->unsignedInteger('device_id')->nullable();
            $table->string('command_status', 255)->nullable();
            $table->text('response')->nullable();
            $table->text('error')->nullable();
            $table->longText('payload')->nullable();
            $table->timestamps();
        });
    }

    /**
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('amar_team_webhook_deliveries');
    }
}
