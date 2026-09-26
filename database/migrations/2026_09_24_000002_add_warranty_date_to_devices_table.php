<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddWarrantyDateToDevicesTable extends Migration
{
    /**
     * Device warranty end date (optional).
     *
     * @return void
     */
    public function up()
    {
        Schema::table('devices', function (Blueprint $table) {
            if (!Schema::hasColumn('devices', 'warranty_date')) {
                $table->date('warranty_date')->nullable();
            }
        });
    }

    /**
     * @return void
     */
    public function down()
    {
        Schema::table('devices', function (Blueprint $table) {
            if (Schema::hasColumn('devices', 'warranty_date')) {
                $table->dropColumn('warranty_date');
            }
        });
    }
}
