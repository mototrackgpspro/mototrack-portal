<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * MotoTrack: plan offers.
 *  - regular_price + discount_percent: `price` stays the amount the customer pays (after the discount),
 *    so every payment path (web, app, payment links) charges the discounted price without other changes.
 *  - bonus_value + bonus_type: free extra time added to the expiry date on every purchase (e.g. +1 month).
 */
class AddOffersToDevicePlans extends Migration
{
    public function up()
    {
        Schema::table('device_plans', function (Blueprint $table) {
            if (! Schema::hasColumn('device_plans', 'regular_price')) {
                $table->decimal('regular_price', 10, 2)->nullable()->after('price');
            }
            if (! Schema::hasColumn('device_plans', 'discount_percent')) {
                $table->decimal('discount_percent', 5, 2)->default(0)->after('regular_price');
            }
            if (! Schema::hasColumn('device_plans', 'bonus_value')) {
                $table->unsignedInteger('bonus_value')->default(0)->after('discount_percent');
            }
            if (! Schema::hasColumn('device_plans', 'bonus_type')) {
                $table->string('bonus_type', 10)->default('months')->after('bonus_value');
            }
        });

        // existing plans: no discount yet, so the regular price is the current price
        DB::table('device_plans')->whereNull('regular_price')->update(['regular_price' => DB::raw('price')]);
    }

    public function down()
    {
        Schema::table('device_plans', function (Blueprint $table) {
            foreach (['bonus_type', 'bonus_value', 'discount_percent', 'regular_price'] as $column) {
                if (Schema::hasColumn('device_plans', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
}
