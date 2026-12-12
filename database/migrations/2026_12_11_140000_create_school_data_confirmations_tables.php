<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('school_data_confirmations')) {
            Schema::create('school_data_confirmations', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('event_id');
                $table->string('year', 20)->nullable();
                $table->unsignedBigInteger('schoolgroup_id');
                $table->unsignedBigInteger('school_id');
                $table->string('status', 20)->default('cancelled'); // confirmed | cancelled
                $table->string('director_name', 255);
                $table->timestamp('confirmed_at')->nullable();
                $table->unsignedBigInteger('confirmed_by_user_id')->nullable();
                $table->timestamp('cancelled_at')->nullable();
                $table->unsignedBigInteger('cancelled_by_user_id')->nullable();
                $table->string('cancel_reason', 500)->nullable();
                $table->unsignedInteger('snapshot_activities_count')->default(0);
                $table->unsignedInteger('snapshot_teams_count')->default(0);
                $table->unsignedInteger('snapshot_students_count')->default(0);
                $table->unsignedInteger('snapshot_teachers_count')->default(0);
                $table->string('confirmed_ip', 45)->nullable();
                $table->timestamps();

                $table->unique(['event_id', 'schoolgroup_id', 'school_id'], 'sdc_event_group_school_unique');
                $table->index(['event_id', 'status'], 'sdc_event_status_idx');
                $table->index(['event_id', 'schoolgroup_id', 'status'], 'sdc_event_group_status_idx');
            });
        }

        if (! Schema::hasTable('school_data_confirmation_logs')) {
            Schema::create('school_data_confirmation_logs', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('confirmation_id');
                $table->unsignedBigInteger('event_id');
                $table->unsignedBigInteger('schoolgroup_id');
                $table->unsignedBigInteger('school_id');
                $table->string('action', 30); // confirmed | cancelled
                $table->string('director_name', 255);
                $table->string('reason', 500)->nullable();
                $table->unsignedBigInteger('actor_user_id')->nullable();
                $table->string('actor_username', 255)->nullable();
                $table->tinyInteger('actor_position')->nullable();
                $table->string('ip_address', 45)->nullable();
                $table->string('user_agent', 255)->nullable();
                $table->json('snapshot_summary')->nullable();
                $table->timestamp('created_at')->useCurrent();

                $table->index(['confirmation_id', 'created_at'], 'sdcl_confirmation_time_idx');
                $table->index(['event_id', 'schoolgroup_id', 'school_id'], 'sdcl_event_group_school_idx');
                $table->foreign('confirmation_id', 'sdcl_confirmation_fk')
                    ->references('id')
                    ->on('school_data_confirmations')
                    ->onDelete('cascade');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('school_data_confirmation_logs');
        Schema::dropIfExists('school_data_confirmations');
    }
};
