<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** โรงเรียนที่ไม่เข้าร่วมการแข่งขันในแต่ละครั้ง (ไม่แตะตาราง schools จึงไม่กระทบข้อมูลปีเก่า) */
    public function up(): void
    {
        Schema::create('school_event_exclusions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('event_id');
            $table->unsignedBigInteger('school_id');
            $table->timestamps();
            $table->unique(['event_id', 'school_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('school_event_exclusions');
    }
};
