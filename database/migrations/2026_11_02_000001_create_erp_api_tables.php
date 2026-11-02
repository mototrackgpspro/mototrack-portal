<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ERP API (Turbomill / Nawab): API clients and their access / refresh tokens.
 */
class CreateErpApiTables extends Migration
{
    public function up()
    {
        Schema::create('erp_api_clients', function (Blueprint $table) {
            $table->increments('id');
            $table->string('name', 100);
            $table->unsignedInteger('user_id');                 // the account whose devices this client can see
            $table->string('client_id', 40)->unique();
            $table->string('client_secret_hash', 100);
            $table->string('webhook_url', 500)->nullable();     // alerts are POSTed here
            $table->string('webhook_secret', 100)->nullable();  // HMAC key for the X-Signature header
            $table->unsignedBigInteger('last_event_id')->default(0);
            $table->unsignedInteger('rate_limit_per_min')->default(120);
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('erp_api_tokens', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedInteger('client_pk');
            $table->string('type', 10);                          // access | refresh
            $table->string('token_hash', 64)->unique();          // sha256 of the token
            $table->dateTime('expires_at');
            $table->dateTime('revoked_at')->nullable();
            $table->timestamps();

            $table->index(['client_pk', 'type']);
        });
    }

    public function down()
    {
        Schema::dropIfExists('erp_api_tokens');
        Schema::dropIfExists('erp_api_clients');
    }
}
