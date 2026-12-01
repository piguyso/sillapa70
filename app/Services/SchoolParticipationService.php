<?php

namespace App\Services;

use App\addschool;
use App\addschools_areas;
use App\School;
use Illuminate\Support\Facades\DB;

/** เปิด/ปิดการเข้าร่วมการแข่งขันของโรงเรียนในครั้งที่เปิดอยู่ (ใช้ร่วมกันระหว่างแอดมินเขตและแอดมินเครือข่าย) */
class SchoolParticipationService
{
    /** @return array{0:bool,1:string} [สำเร็จหรือไม่, ข้อความ] */
    public function toggle(School $school): array
    {
        $eventId = active_event_id();
        if (! $eventId) {
            return [false, 'ไม่พบครั้งการแข่งขันที่เปิดอยู่'];
        }

        $row = DB::table('school_event_exclusions')->where('event_id', $eventId)->where('school_id', $school->id);
        if ($row->exists()) {
            $row->delete();

            return [true, 'เปิดให้ '.$school->school_name.' เข้าร่วมการแข่งขันครั้งนี้แล้ว'];
        }

        $teams = addschool::where('school', $school->id)->count() + addschools_areas::where('school', $school->id)->count();
        if ($teams > 0) {
            return [false, 'ปิด '.$school->school_name.' ไม่ได้ เพราะมีทีมลงทะเบียนในครั้งนี้แล้ว '.$teams.' ทีม กรุณาลบทีมก่อน'];
        }

        DB::table('school_event_exclusions')->insert(['event_id' => $eventId, 'school_id' => $school->id, 'created_at' => now(), 'updated_at' => now()]);

        return [true, 'ปิด '.$school->school_name.' ไม่เข้าร่วมการแข่งขันครั้งนี้แล้ว'];
    }
}
