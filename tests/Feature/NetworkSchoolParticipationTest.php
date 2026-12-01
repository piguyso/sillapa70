<?php

namespace Tests\Feature;

use App\Event;
use App\School;
use App\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class NetworkSchoolParticipationTest extends TestCase
{
    private function url(string $path): string
    {
        return '/'.Event::orderByDesc('is_active')->firstOrFail()->event_number.'/'.$path;
    }

    private function networkAdminWithOwnSchool(): array
    {
        foreach (User::where('position', 5)->get() as $admin) {
            $school = School::where('school_group', $admin->schoolgroup)
                ->whereNotIn('id', DB::table('addschools_areas')->select('school')->union(DB::table('addschools')->select('school')))
                ->first();
            if ($school) {
                return [$admin, $school];
            }
        }
        $this->markTestSkipped('ไม่พบเครือข่ายที่มีโรงเรียนที่ยังไม่มีทีม');
    }

    public function test_network_admin_can_toggle_own_school_and_it_is_reversible(): void
    {
        [$admin, $school] = $this->networkAdminWithOwnSchool();
        DB::beginTransaction();
        try {
            $this->actingAs($admin)->withoutMiddleware(\App\Http\Middleware\RequirePasswordChange::class)
                ->post($this->url('area/schoolparticipation/'.$school->id))->assertRedirect();
            $this->assertContains($school->id, School::excludedIds());

            $this->actingAs($admin)->withoutMiddleware(\App\Http\Middleware\RequirePasswordChange::class)
                ->post($this->url('area/schoolparticipation/'.$school->id))->assertRedirect();
            $this->assertNotContains($school->id, School::excludedIds());
        } finally {
            DB::rollBack();
        }
    }

    public function test_network_admin_cannot_toggle_school_of_another_network(): void
    {
        $admin = User::where('position', 5)->firstOrFail();
        $other = School::where('school_group', '!=', $admin->schoolgroup)
            ->whereNotIn('id', DB::table('school_schoolgroup')->where('schoolgroup_id', $admin->schoolgroup)->select('school_id'))
            ->firstOrFail();

        $this->actingAs($admin)->withoutMiddleware(\App\Http\Middleware\RequirePasswordChange::class)
            ->post($this->url('area/schoolparticipation/'.$other->id))->assertNotFound();
        $this->assertNotContains($other->id, School::excludedIds());
    }

    public function test_school_user_cannot_use_network_toggle(): void
    {
        $user = User::where('position', 0)->firstOrFail();
        $school = School::firstOrFail();

        $this->actingAs($user)->withoutMiddleware(\App\Http\Middleware\RequirePasswordChange::class)
            ->post($this->url('area/schoolparticipation/'.$school->id))->assertForbidden();
    }
}
