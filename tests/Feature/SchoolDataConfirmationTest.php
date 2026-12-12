<?php

namespace Tests\Feature;

use App\Activities;
use App\CompetitionAccessRule;
use App\School;
use App\SchoolDataConfirmation;
use App\SchoolDataConfirmationLog;
use App\Services\TransferReadinessService;
use App\User;
use App\addschools_areas;
use App\addstudents_areas;
use App\titles;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SchoolDataConfirmationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        if (config('database.default') === 'sqlite' && ! in_array('sqlite', \PDO::getAvailableDrivers(), true)) {
            $this->markTestSkipped('PDO SQLite is not installed in this environment.');
        }
        DB::beginTransaction();
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        parent::tearDown();
    }

    private function activeEvent(): object
    {
        $event = DB::table('events')->where('is_active', 1)->firstOrFail();
        config(['app.event_number' => $event->event_number, 'app.year' => $event->academic_year]);

        return $event;
    }

    private function openActivity(): Activities
    {
        return Activities::where('activity_status', 0)
            ->where('activity_studennumber', '>=', 2)
            ->where('activity_teachernumber', '>=', 1)
            ->firstOrFail();
    }

    private function ensureSchoolAccessOpen(int $eventId, int $schoolgroupId, int $schoolId): void
    {
        CompetitionAccessRule::where('event_id', $eventId)
            ->where('competition_level', 'network')
            ->where(function ($q) use ($schoolgroupId, $schoolId) {
                $q->where('subject_type', 'master')
                    ->orWhere(function ($s) use ($schoolgroupId, $schoolId) {
                        $s->where('subject_type', 'school')
                            ->where(function ($sc) use ($schoolgroupId, $schoolId) {
                                $sc->where('scope_type', 'all')
                                    ->orWhere(fn ($n) => $n->where('scope_type', 'network')->where('scope_id', $schoolgroupId))
                                    ->orWhere(fn ($k) => $k->where('scope_type', 'school')->where('scope_id', $schoolId));
                            });
                    });
            })
            ->update(['is_closed' => false]);
    }

    private function createTeamWithStudent(int $schoolgroupId, int $schoolId, int $activityId, string $studentName = 'นักเรียนทดสอบ'): array
    {
        $title = titles::firstOrFail();

        $team = new addschools_areas;
        $team->school_schoolgroup = $schoolgroupId;
        $team->school_name = $schoolId;
        $team->school = $schoolId;
        $team->school_activity = $activityId;
        $team->save();

        $student = new addstudents_areas;
        $student->title = $title->title_id;
        $student->name = $studentName;
        $student->lastname = 'นามสกุลทดสอบ';
        $student->activity = $activityId;
        $student->school = $team->id;
        $student->type = 0;
        $student->schoolgroup = $schoolgroupId;
        $student->save();

        return [$team, $student, $title];
    }

    public function test_school_confirm_locks_edits_and_cancel_reconfirm_keeps_full_logs(): void
    {
        $event = $this->activeEvent();
        $schoolUser = User::where('position', 0)->whereNotNull('school_id')->where('schoolgroup', '>', 0)->firstOrFail();
        $activity = $this->openActivity();
        $this->ensureSchoolAccessOpen((int) $event->id, (int) $schoolUser->schoolgroup, (int) $schoolUser->school_id);

        [$team, $student, $title] = $this->createTeamWithStudent(
            (int) $schoolUser->schoolgroup,
            (int) $schoolUser->school_id,
            (int) $activity->id,
            'เด็กยืนยันหนึ่ง'
        );

        // 1. โรงเรียนเปิดหน้า "ยืนยันข้อมูล" ต้องเห็นรายชื่อ รายการแข่งขัน และผล "รอประกาศ"
        $this->actingAs($schoolUser)
            ->get('/'.$event->event_number.'/area/data-confirmation')
            ->assertOk()
            ->assertSee('ยืนยันข้อมูลนักเรียนและครูผู้ควบคุม')
            ->assertSee('เด็กยืนยันหนึ่ง')
            ->assertSee('รอประกาศ')
            ->assertSee('ไม่สามารถโอนข้อมูลเข้าแข่งขันระดับเขตพื้นที่ได้ทั้งหมด');

        // 1.1 เมื่อเครือข่ายประกาศผลแล้ว หน้าโรงเรียนต้องแสดงผลการแข่งขัน (เหรียญ + อันดับ + คะแนน)
        $team->activity_status = 1;
        $team->student_score = 92;
        $team->activity_rank = 1;
        $team->save();

        $this->actingAs($schoolUser)
            ->get('/'.$event->event_number.'/area/data-confirmation')
            ->assertOk()
            ->assertSee('เหรียญทอง')
            ->assertSee('ชนะเลิศ')
            ->assertSee('ตัวแทนระดับเขต');

        // คืนสถานะก่อนทดสอบการเพิ่ม/แก้ไขรายชื่อ
        $team->activity_status = 0;
        $team->student_score = 0;
        $team->activity_rank = 0;
        $team->save();

        // 2. ผอ. พิมพ์ชื่อแล้วกดยืนยันข้อมูล
        $this->actingAs($schoolUser)
            ->post('/'.$event->event_number.'/area/data-confirmation/confirm', [
                'director_name' => 'นายสมชาย ผู้อำนวยการ',
                'acknowledge' => '1',
            ])
            ->assertRedirect();

        $conf = SchoolDataConfirmation::where('event_id', $event->id)
            ->where('schoolgroup_id', $schoolUser->schoolgroup)
            ->where('school_id', $schoolUser->school_id)
            ->firstOrFail();
        $this->assertSame(SchoolDataConfirmation::STATUS_CONFIRMED, $conf->status);
        $this->assertSame('นายสมชาย ผู้อำนวยการ', $conf->director_name);

        // 3. หลังยืนยันแล้ว ต้องล็อกการเพิ่ม/แก้ไข/ลบรายชื่อนักเรียนของโรงเรียนนี้ (แบบ 1)
        $beforeCount = addstudents_areas::where('school', $team->id)->count();
        $this->actingAs($schoolUser)
            ->post('/'.$event->event_number.'/areaaddstudent', [
                'title' => $title->title_id,
                'name' => 'พยายามเพิ่มหลังล็อก',
                'lastname' => 'ไม่ได้',
                'school' => $team->id,
                'type' => 0,
            ])
            ->assertSessionHas('error');
        $this->assertSame($beforeCount, addstudents_areas::where('school', $team->id)->count());

        $this->actingAs($schoolUser)
            ->delete('/'.$event->event_number.'/areaaddstudent/'.$student->id)
            ->assertSessionHas('error');
        $this->assertTrue(addstudents_areas::whereKey($student->id)->exists());

        // 4. กดยกเลิกการยืนยันพร้อมเหตุผล -> ปลดล็อกให้แก้ไขได้
        $this->actingAs($schoolUser)
            ->post('/'.$event->event_number.'/area/data-confirmation/cancel', [
                'cancel_reason' => 'แก้ไขตัวสะกดชื่อนักเรียน',
            ])
            ->assertRedirect();

        $this->assertSame(SchoolDataConfirmation::STATUS_CANCELLED, $conf->fresh()->status);

        // ตอนนี้เพิ่มนักเรียนใหม่ได้แล้ว
        $this->actingAs($schoolUser)
            ->post('/'.$event->event_number.'/areaaddstudent', [
                'title' => $title->title_id,
                'name' => 'เพิ่มหลังยกเลิก',
                'lastname' => 'ได้แล้ว',
                'school' => $team->id,
                'type' => 0,
            ])
            ->assertSessionMissing('error');
        $this->assertSame($beforeCount + 1, addstudents_areas::where('school', $team->id)->count());

        // 5. กดยืนยันใหม่ -> Log ต้องมีครบทั้งหมด 3 รายการ (confirmed -> cancelled -> confirmed)
        $this->actingAs($schoolUser)
            ->post('/'.$event->event_number.'/area/data-confirmation/confirm', [
                'director_name' => 'นายสมชาย ผู้อำนวยการ',
                'acknowledge' => '1',
            ])
            ->assertRedirect();

        $logs = SchoolDataConfirmationLog::where('confirmation_id', $conf->id)->orderBy('id')->get();
        $this->assertCount(3, $logs);
        $this->assertSame(['confirmed', 'cancelled', 'confirmed'], $logs->pluck('action')->all());
        $this->assertSame('แก้ไขตัวสะกดชื่อนักเรียน', $logs[1]->reason);
    }

    public function test_school_cannot_confirm_or_cancel_when_network_closes_editing_window(): void
    {
        $event = $this->activeEvent();
        $schoolUser = User::where('position', 0)->whereNotNull('school_id')->where('schoolgroup', '>', 0)->firstOrFail();
        $activity = $this->openActivity();
        $this->createTeamWithStudent((int) $schoolUser->schoolgroup, (int) $schoolUser->school_id, (int) $activity->id);

        // แอดมินเครือข่ายปิดระบบแก้ไขของโรงเรียนในเครือข่ายนี้
        CompetitionAccessRule::updateOrCreate(
            [
                'event_id' => $event->id,
                'competition_level' => 'network',
                'subject_type' => 'school',
                'scope_type' => 'network',
                'scope_id' => (int) $schoolUser->schoolgroup,
            ],
            ['is_closed' => true]
        );

        // หน้าดูข้อมูลยังเปิดดูได้ (200) แต่แสดงข้อความว่าเครือข่ายปิดช่วงเวลาแก้ไขแล้ว
        $this->actingAs($schoolUser)
            ->get('/'.$event->event_number.'/area/data-confirmation')
            ->assertOk()
            ->assertSee('ปิดช่วงเวลาการแก้ไขข้อมูลของโรงเรียนแล้ว');

        // POST ยืนยันต้องถูกบล็อก 423
        $this->actingAs($schoolUser)
            ->post('/'.$event->event_number.'/area/data-confirmation/confirm', [
                'director_name' => 'นายปิดระบบ ยืนยันไม่ได้',
                'acknowledge' => '1',
            ])
            ->assertStatus(423);
    }

    public function test_network_and_admin_views_and_transfer_readiness_gate(): void
    {
        $event = $this->activeEvent();
        $netAdmin = User::where('position', 5)->where('schoolgroup', '>', 0)->firstOrFail();
        $sysAdmin = User::where('position', 10)->firstOrFail();
        $schoolUser = User::where('position', 0)
            ->where('schoolgroup', $netAdmin->schoolgroup)
            ->whereNotNull('school_id')
            ->firstOrFail();
        $school = School::findOrFail($schoolUser->school_id);
        $activity = $this->openActivity();

        $this->ensureSchoolAccessOpen((int) $event->id, (int) $netAdmin->schoolgroup, (int) $school->id);

        // ล้างทีมเดิมใน transaction เพื่อควบคุมสถานะให้ชัด (เฉพาะ test transaction ที่จะ rollback)
        addstudents_areas::query()->delete();
        addschools_areas::query()->delete();
        SchoolDataConfirmation::where('event_id', $event->id)->delete();

        // สร้างทีมเดียวที่ประกาศผลเรียบร้อยแล้ว (activity_status=1, rank=1, score=90) แต่โรงเรียนยังไม่ยืนยัน
        [$team] = $this->createTeamWithStudent((int) $netAdmin->schoolgroup, (int) $school->id, (int) $activity->id);
        $team->activity_status = 1;
        $team->activity_rank = 1;
        $team->student_score = 90;
        $team->save();

        // 1. เครือข่ายเข้าเมนู "ยืนยันข้อมูล" เห็นชื่อโรงเรียน + แจ้งเตือนโอนไม่ได้ และไม่สามารถกดยืนยันแทนโรงเรียนได้ (403)
        $this->actingAs($netAdmin)
            ->get('/'.$event->event_number.'/area/data-confirmation')
            ->assertOk()
            ->assertSee($school->school_name)
            ->assertSee('ไม่สามารถโอนข้อมูลเข้าแข่งขันระดับเขตพื้นที่ได้ทั้งหมด');

        $this->actingAs($netAdmin)
            ->post('/'.$event->event_number.'/area/data-confirmation/confirm', [
                'director_name' => 'เครือข่ายกดแทนไม่ได้',
                'acknowledge' => '1',
            ])
            ->assertStatus(403);

        // 2. แอดมินเข้าหน้า /admin/data-confirmations เห็นครบทั้ง 3 มุมมอง + ชื่อโรงเรียนที่ยังไม่ยืนยัน
        $this->actingAs($sysAdmin)
            ->get('/'.$event->event_number.'/admin/data-confirmations')
            ->assertOk()
            ->assertSee('รายการยืนยันข้อมูล')
            ->assertSee('ที่ยืนยันครบ')
            ->assertSee('ที่ยังยืนยันไม่ครบ')
            ->assertSee($school->school_name);

        // โรงเรียนและเครือข่ายห้ามเข้าหน้าแอดมิน (403)
        $this->actingAs($schoolUser)->get('/'.$event->event_number.'/admin/data-confirmations')->assertStatus(403);
        $this->actingAs($netAdmin)->get('/'.$event->event_number.'/admin/data-confirmations')->assertStatus(403);

        // 3. ระบบโอนข้อมูล: แม้ประกาศผลครบแล้ว แต่โรงเรียนยังไม่ยืนยัน -> ต้องบล็อกด้วย TRANSFER_CONFIRMATION_INCOMPLETE
        $readinessBefore = app(TransferReadinessService::class)->summary();
        $this->assertTrue($readinessBefore['announcements_ready']);
        $this->assertFalse($readinessBefore['confirmations_ready']);
        $this->assertFalse($readinessBefore['ready']);

        $this->actingAs($sysAdmin)
            ->postJson('/'.$event->event_number.'/datatranfer', ['confirm_replace' => 1])
            ->assertStatus(422)
            ->assertJsonPath('error_code', 'TRANSFER_CONFIRMATION_INCOMPLETE');

        // 4. โรงเรียนกดยืนยันข้อมูล -> ระบบพร้อมโอนทั้ง 2 ด่าน (โรงเรียนอื่นในเครือข่ายที่ไม่ได้ลงทะเบียนไม่บล็อกตามแบบ 1)
        $this->actingAs($schoolUser)
            ->post('/'.$event->event_number.'/area/data-confirmation/confirm', [
                'director_name' => 'นายผ่านด่าน ยืนยันครบ',
                'acknowledge' => '1',
            ])
            ->assertRedirect();

        $readinessAfter = app(TransferReadinessService::class)->summary();
        $this->assertTrue($readinessAfter['announcements_ready']);
        $this->assertTrue($readinessAfter['confirmations_ready']);
        $this->assertTrue($readinessAfter['ready']);

        // 5. เครือข่ายและแอดมินเรียกดู JSON รายละเอียด + Log ย้อนหลังได้
        $this->actingAs($netAdmin)
            ->getJson('/'.$event->event_number.'/area/data-confirmation/school/'.$school->id)
            ->assertOk()
            ->assertJsonPath('is_confirmed', true)
            ->assertJsonPath('confirmation.director_name', 'นายผ่านด่าน ยืนยันครบ');

        $this->actingAs($sysAdmin)
            ->getJson('/'.$event->event_number.'/admin/data-confirmations/'.$netAdmin->schoolgroup.'/'.$school->id)
            ->assertOk()
            ->assertJsonPath('is_confirmed', true)
            ->assertJsonCount(1, 'logs');
    }
}
