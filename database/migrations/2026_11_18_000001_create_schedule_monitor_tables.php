<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * MotoTrack: history of the scheduled jobs (app/Console/Kernel.php) for the admin page "Server Status".
 * Written by App\Console\ScheduleMonitor. New tables only, no existing data is touched.
 */
class CreateScheduleMonitorTables extends Migration
{
    public function up()
    {
        if (!Schema::hasTable('schedule_task_runs')) {
            Schema::create('schedule_task_runs', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->string('task', 32);
                $table->string('command', 255)->nullable();
                $table->boolean('background')->default(false);
                $table->string('status', 16);          // running | success | failed | unknown
                $table->integer('exit_code')->nullable();
                $table->dateTime('started_at');
                $table->dateTime('finished_at')->nullable();
                $table->integer('duration_sec')->nullable();
                $table->text('output')->nullable();     // end of the output (foreground jobs)

                $table->index(['task', 'id']);
                $table->index(['task', 'status']);
                $table->index('started_at');
            });
        }

        if (!Schema::hasTable('schedule_tasks')) {
            Schema::create('schedule_tasks', function (Blueprint $table) {
                $table->string('task', 32)->primary();
                $table->string('command', 255)->nullable();
                $table->dateTime('last_skipped_at')->nullable();
                $table->string('skip_reason', 16)->nullable(); // busy | condition
            });
        }
    }

    public function down()
    {
        Schema::dropIfExists('schedule_tasks');
        Schema::dropIfExists('schedule_task_runs');
    }
}
