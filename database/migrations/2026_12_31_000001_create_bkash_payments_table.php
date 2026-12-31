<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateBkashPaymentsTable extends Migration
{
    /**
     * Payments started at bKash. The orders and subscriptions stay as they are for DGePay; this keeps bKash's own ids and
     * what happened, see Tobuli\Entities\BkashPayment.
     *
     * @return void
     */
    public function up()
    {
        if (Schema::hasTable('bkash_payments')) {
            return;
        }

        Schema::create('bkash_payments', function (Blueprint $table) {
            $table->increments('id');
            $table->string('transaction_id', 64)->unique();       // ours: MOTO-<order>-<id>, TEST-... in sandbox
            $table->string('payment_id', 100)->nullable()->unique(); // bKash paymentID
            $table->string('trx_id', 50)->nullable()->index();    // bKash trxID, on the customer's bKash message
            $table->unsignedInteger('user_id')->index();
            $table->string('environment', 10);                    // sandbox | live
            $table->decimal('amount', 12, 2);
            $table->string('status', 20)->default('created')->index();
            $table->string('payer', 20)->nullable();              // wallet number with the middle hidden
            $table->string('message', 191)->nullable();           // bKash's last message when it was not paid
            $table->dateTime('executed_at')->nullable();
            $table->dateTime('paid_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('bkash_payments');
    }
}
