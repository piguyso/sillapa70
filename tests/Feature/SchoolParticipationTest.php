<?php

namespace Tests\Feature;

use App\Event;
use App\School;
use App\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SchoolParticipationTest extends TestCase
{
    public function test_participating_scope_hides_only_excluded_school_for_active_event(): void
    {
        $eventId = (int) active_event_id();
        $school = School::firstOrFail();

        DB::beginTransaction();
        try {
            DB::table('school_event_exclusions')->insert(['event_id' => $eventId, 'school_id' => $school->id]);
            $this->assertFalse(School::participating()->whereKey($school->id)->exists());
            $this->assertTrue(School::whereKey($school->id)->exists());
            $this->assertContains($school->id, School::excludedIds());

            // ครั้งอื่นไม่ได้รับผลกระทบ
            DB::table('school_event_exclusions')->where('school_id', $school->id)->update(['event_id' => $eventId + 9999]);
            $this->assertTrue(School::participating()->whereKey($school->id)->exists());
        } finally {
            DB::rollBack();
        }
    }

    public function test_only_system_admin_can_toggle(): void
    {
        $event = Event::orderByDesc('is_active')->firstOrFail();
        $school = School::firstOrFail();
        $user = User::where('position', 0)->firstOrFail();

        $this->actingAs($user)->post('/'.$event->event_number.'/school/'.$school->id.'/participation')->assertStatus(403);
    }
}
