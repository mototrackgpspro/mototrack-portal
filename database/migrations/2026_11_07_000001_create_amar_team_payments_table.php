<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateAmarTeamPaymentsTable extends Migration
{
    /**
     * Payments taken in Amar Team (MyTeam): one row per "device.renewed" push = one device, with the money and
     * where it was taken. The payment report lists them next to the portal's own (app / admin) payments.
     * delivery_id is the same on every retry of a push, so a payment is never saved twice.
     *
     * @return void
     */
    public function up()
    {
        if (Schema::hasTable('amar_team_payments')) {
            return;
        }

        Schema::create('amar_team_payments', function (Blueprint $table) {
            $table->increments('id');
            $table->string('delivery_id', 64)->unique();
            $table->unsignedInteger('device_id')->nullable()->index();
            $table->string('imei', 64)->nullable()->index();
            $table->string('customer_code', 30)->nullable();
            $table->string('customer_name', 150)->nullable();
            $table->decimal('amount', 12, 2)->default(0);
            $table->decimal('discount', 12, 2)->default(0);
            $table->unsignedSmallInteger('bills')->default(0);       // bill payments in this push
            $table->string('period', 60)->nullable();                // "Nov 2026 - Jan 2027"
            $table->dateTime('paid_at')->nullable()->index();        // Bangladesh time, like orders.paid_at
            $table->string('method', 191)->nullable();               // MyTeam account(s): "bKash 44", "Cash"
            $table->string('received_by', 191)->nullable();          // who collected the money
            $table->string('recorded_by', 191)->nullable();          // who entered it in MyTeam
            $table->string('reference', 191)->nullable();            // transaction / cheque no.
            $table->text('note')->nullable();
            $table->dateTime('valid_until')->nullable();              // device expiry after this payment
            $table->text('payments')->nullable();                     // the MyTeam payment lines (JSON)
            $table->timestamps();
        });
    }

    /**
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('amar_team_payments');
    }
}
