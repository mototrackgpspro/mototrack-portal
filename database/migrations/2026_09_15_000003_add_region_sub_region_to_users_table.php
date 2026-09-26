<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddRegionSubRegionToUsersTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('users', function (Blueprint $table) {
            if (!Schema::hasColumn('users', 'region_id')) {
                $table->integer('region_id')->unsigned()->nullable()->index();
                $table->foreign('region_id')->references('id')->on('regions')->onDelete('set null');
            }
            if (!Schema::hasColumn('users', 'sub_region_id')) {
                $table->integer('sub_region_id')->unsigned()->nullable()->index();
                $table->foreign('sub_region_id')->references('id')->on('sub_regions')->onDelete('set null');
            }
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('users', function (Blueprint $table) {
            if (Schema::hasColumn('users', 'region_id')) {
                $table->dropForeign(['region_id']);
                $table->dropColumn('region_id');
            }
            if (Schema::hasColumn('users', 'sub_region_id')) {
                $table->dropForeign(['sub_region_id']);
                $table->dropColumn('sub_region_id');
            }
        });
    }
}
