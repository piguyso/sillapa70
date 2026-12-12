<?php

namespace Tests\Feature;

use App\Activities;
use App\Jows_areas;
use App\School;
use App\User;
use App\addschools_areas;
use App\addstudents_areas;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class NetworkExcelImportTest extends TestCase
{
    /** @var array<int, string> */
    private array $tempFiles = [];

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
        foreach ($this->tempFiles as $file) {
            if (file_exists($file)) {
                @unlink($file);
            }
        }
        DB::rollBack();
        parent::tearDown();
    }

    private function activeEvent(): object
    {
        $event = DB::table('events')->where('is_active', 1)->firstOrFail();
        config(['app.event_number' => $event->event_number, 'app.year' => $event->academic_year]);

        return $event;
    }

    /** @param array<int, array<int, mixed>> $rows */
    private function makeUploadedXlsx(array $rows, string $filename = 'import.xlsx'): UploadedFile
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        foreach ($rows as $rIdx => $row) {
            foreach ($row as $cIdx => $val) {
                $col = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($cIdx + 1);
                $sheet->setCellValue($col.($rIdx + 1), $val);
            }
        }

        $tmpPath = tempnam(sys_get_temp_dir(), 'xlsx_test_');
        $xlsxPath = $tmpPath.'.xlsx';
        @unlink($tmpPath);
        (new Xlsx($spreadsheet))->save($xlsxPath);
        $this->tempFiles[] = $xlsxPath;

        return new UploadedFile(
            $xlsxPath,
            $filename,
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            null,
            true
        );
    }

    private function openActivity(): Activities
    {
        return Activities::where('activity_status', 0)
            ->where('activity_studennumber', '>=', 2)
            ->where('activity_teachernumber', '>=', 1)
            ->firstOrFail();
    }

    public function test_all_four_excel_templates_download_as_valid_xlsx(): void
    {
        $event = $this->activeEvent();
        $netAdmin = User::where('position', 5)->where('schoolgroup', '>', 0)->firstOrFail();
        $school = School::participating()->inNetwork($netAdmin->schoolgroup)->firstOrFail();
        $activity = $this->openActivity();

        $team = new addschools_areas;
        $team->school_schoolgroup = $netAdmin->schoolgroup;
        $team->school_name = $school->id;
        $team->school = $school->id;
        $team->school_activity = $activity->id;
        $team->save();

        $urls = [
            '/'.$event->event_number.'/area/import/participants/'.$team->id.'/template' => ['ประเภท', 'คำนำหน้า', 'ชื่อ', 'นามสกุล'],
            '/'.$event->event_number.'/area/import/activity-schools/'.$activity->id.'/template' => ['โรงเรียน', 'ทีมที่', 'ประเภท', 'คำนำหน้า', 'ชื่อ', 'นามสกุล'],
            '/'.$event->event_number.'/area/import/judges/'.$activity->id.'/template' => ['หน้าที่/ตำแหน่ง', 'คำนำหน้า', 'ชื่อ', 'นามสกุล'],
            '/'.$event->event_number.'/area/import/staff/template' => ['คำนำหน้า', 'ชื่อ', 'นามสกุล'],
        ];

        foreach ($urls as $url => $expectedHeaders) {
            $response = $this->actingAs($netAdmin)->get($url);
            $response->assertOk();
            $content = $response->streamedContent();
            $tmp = tempnam(sys_get_temp_dir(), 'tpl_').'.xlsx';
            file_put_contents($tmp, $content);
            $this->tempFiles[] = $tmp;

            $spreadsheet = IOFactory::load($tmp);
            $this->assertSame(2, $spreadsheet->getSheetCount(), "Template {$url} should have 2 sheets");
            $sheet = $spreadsheet->getSheet(0);
            foreach ($expectedHeaders as $idx => $header) {
                $col = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($idx + 1);
                $this->assertSame($header, $sheet->getCell($col.'1')->getValue());
            }
        }
    }

    public function test_school_can_preview_and_commit_participants_and_is_blocked_from_other_school(): void
    {
        $event = $this->activeEvent();
        $schoolUser = User::where('position', 0)->whereNotNull('school_id')->where('schoolgroup', '>', 0)->firstOrFail();
        $activity = $this->openActivity();

        // สร้างทีมของโรงเรียนตัวเอง
        $ownTeam = new addschools_areas;
        $ownTeam->school_schoolgroup = $schoolUser->schoolgroup;
        $ownTeam->school_name = $schoolUser->school_id;
        $ownTeam->school = $schoolUser->school_id;
        $ownTeam->school_activity = $activity->id;
        $ownTeam->save();

        // สร้างทีมของโรงเรียนอื่นในเครือข่ายเดียวกัน
        $otherSchool = School::participating()->inNetwork($schoolUser->schoolgroup)
            ->where('id', '!=', $schoolUser->school_id)
            ->firstOrFail();
        $otherTeam = new addschools_areas;
        $otherTeam->school_schoolgroup = $schoolUser->schoolgroup;
        $otherTeam->school_name = $otherSchool->id;
        $otherTeam->school = $otherSchool->id;
        $otherTeam->school_activity = $activity->id;
        $otherTeam->save();

        // โรงเรียนต้องถูกบล็อก 404 เมื่อยิงเข้าทีมโรงเรียนอื่น
        $file = $this->makeUploadedXlsx([
            ['ประเภท', 'คำนำหน้า', 'ชื่อ', 'นามสกุล'],
            ['นักเรียน', 'ด.ช.', 'ทดสอบ', 'ข้ามโรง'],
        ]);
        $this->actingAs($schoolUser)
            ->postJson('/'.$event->event_number.'/area/import/participants/'.$otherTeam->id.'/preview', ['file' => $file])
            ->assertStatus(404);

        // โรงเรียนนำเข้าทีมตัวเอง: มีแถวตัวอย่าง + แปลงคำย่อ ด.ช./น.ส. + แถวซ้ำในไฟล์
        $validFile = $this->makeUploadedXlsx([
            ['ประเภท', 'คำนำหน้า', 'ชื่อ', 'นามสกุล'],
            ['นักเรียน', 'เด็กชาย', '[ตัวอย่าง] สมชาย', 'ใจดี'],
            ['นักเรียน', 'ด.ช.', 'กิตติ', 'ทดสอบหนึ่ง'],
            ['นักเรียน', 'ด.ช.', 'กิตติ', 'ทดสอบหนึ่ง'],
            ['ครู', 'น.ส.', 'สุนิสา', 'ครูทดสอบ'],
        ]);

        $preview = $this->actingAs($schoolUser)
            ->postJson('/'.$event->event_number.'/area/import/participants/'.$ownTeam->id.'/preview', ['file' => $validFile])
            ->assertOk()
            ->json();

        $this->assertTrue($preview['can_commit']);
        $this->assertSame(1, $preview['summary']['skipped_sample']);
        $this->assertSame(2, $preview['summary']['valid']);
        $this->assertSame(1, $preview['summary']['duplicate']);
        $this->assertSame(0, $preview['summary']['error']);
        $token = $preview['import_token'];
        $this->assertNotEmpty($token);

        // Commit จริง
        $this->actingAs($schoolUser)
            ->postJson('/'.$event->event_number.'/area/import/participants/'.$ownTeam->id.'/commit', ['import_token' => $token])
            ->assertOk()
            ->assertJsonPath('result.inserted', 2)
            ->assertJsonPath('result.skipped_duplicates', 1);

        $this->assertSame(2, addstudents_areas::where('school', $ownTeam->id)->count());

        // Replay token เดิมต้องไม่สำเร็จ
        $this->actingAs($schoolUser)
            ->postJson('/'.$event->event_number.'/area/import/participants/'.$ownTeam->id.'/commit', ['import_token' => $token])
            ->assertStatus(422);
    }

    public function test_strict_mode_a_blocks_commit_when_any_error_or_over_quota(): void
    {
        $event = $this->activeEvent();
        $netAdmin = User::where('position', 5)->where('schoolgroup', '>', 0)->firstOrFail();
        $school = School::participating()->inNetwork($netAdmin->schoolgroup)->firstOrFail();
        $activity = $this->openActivity();
        $activity->activity_studennumber = 1;
        $activity->save();

        $team = new addschools_areas;
        $team->school_schoolgroup = $netAdmin->schoolgroup;
        $team->school_name = $school->id;
        $team->school = $school->id;
        $team->school_activity = $activity->id;
        $team->save();

        // แถวที่ 2 ผ่าน แต่แถวที่ 3 เกินโควตา (1 คน) -> แบบ A ต้อง can_commit = false
        $file = $this->makeUploadedXlsx([
            ['ประเภท', 'คำนำหน้า', 'ชื่อ', 'นามสกุล'],
            ['นักเรียน', 'เด็กชาย', 'คนแรก', 'ผ่านเกณฑ์'],
            ['นักเรียน', 'เด็กหญิง', 'คนที่สอง', 'เกินเกณฑ์'],
        ]);

        $preview = $this->actingAs($netAdmin)
            ->postJson('/'.$event->event_number.'/area/import/participants/'.$team->id.'/preview', ['file' => $file])
            ->assertOk()
            ->json();

        $this->assertFalse($preview['can_commit']);
        $this->assertNull($preview['import_token']);
        $this->assertSame(1, $preview['summary']['valid']);
        $this->assertSame(1, $preview['summary']['error']);
    }

    public function test_network_multi_school_import_creates_teams_and_blocks_out_of_network_schools(): void
    {
        $event = $this->activeEvent();
        $netAdmin = User::where('position', 5)->where('schoolgroup', '>', 0)->firstOrFail();
        $schoolUser = User::where('position', 0)->where('schoolgroup', $netAdmin->schoolgroup)->firstOrFail();
        $activity = $this->openActivity();

        $ownSchools = School::participating()->inNetwork($netAdmin->schoolgroup)->take(2)->get();
        $this->assertGreaterThanOrEqual(2, $ownSchools->count());

        // โรงเรียน (position=0) ห้ามใช้ endpoint นำเข้าหลายโรงเรียน -> 403
        $dummyFile = $this->makeUploadedXlsx([
            ['โรงเรียน', 'ทีมที่', 'ประเภท', 'คำนำหน้า', 'ชื่อ', 'นามสกุล'],
            [$ownSchools[0]->school_name, 1, 'นักเรียน', 'เด็กชาย', 'เอก', 'ทดสอบ'],
        ]);
        $this->actingAs($schoolUser)
            ->postJson('/'.$event->event_number.'/area/import/activity-schools/'.$activity->id.'/preview', ['file' => $dummyFile])
            ->assertStatus(403);

        // โรงเรียนนอกเครือข่ายต้อง error และล็อก commit
        $outsideSchool = School::whereNotIn('id', School::inNetwork($netAdmin->schoolgroup)->pluck('id'))->first();
        if ($outsideSchool) {
            $badFile = $this->makeUploadedXlsx([
                ['โรงเรียน', 'ทีมที่', 'ประเภท', 'คำนำหน้า', 'ชื่อ', 'นามสกุล'],
                [$ownSchools[0]->school_name, 1, 'นักเรียน', 'เด็กชาย', 'เอก', 'ทดสอบ'],
                [$outsideSchool->school_name, 1, 'นักเรียน', 'เด็กชาย', 'นอกเขต', 'ทดสอบ'],
            ]);
            $badPreview = $this->actingAs($netAdmin)
                ->postJson('/'.$event->event_number.'/area/import/activity-schools/'.$activity->id.'/preview', ['file' => $badFile])
                ->assertOk()
                ->json();
            $this->assertFalse($badPreview['can_commit']);
            $this->assertSame(1, $badPreview['summary']['error']);
        }

        // เครือข่ายนำเข้า 2 โรงเรียนในเครือข่ายตัวเองพร้อมกัน
        $bulkFile = $this->makeUploadedXlsx([
            ['โรงเรียน', 'ทีมที่', 'ประเภท', 'คำนำหน้า', 'ชื่อ', 'นามสกุล'],
            [$ownSchools[0]->school_name, 1, 'นักเรียน', 'ด.ช.', 'หนึ่ง', 'นามสกุลเอ'],
            [$ownSchools[0]->school_name, 1, 'ครู', 'นาย', 'ครูหนึ่ง', 'นามสกุลเอ'],
            [$ownSchools[1]->school_name, '', 'นักเรียน', 'ด.ญ.', 'สอง', 'นามสกุลบี'],
        ]);

        $preview = $this->actingAs($netAdmin)
            ->postJson('/'.$event->event_number.'/area/import/activity-schools/'.$activity->id.'/preview', ['file' => $bulkFile])
            ->assertOk()
            ->json();

        $this->assertTrue($preview['can_commit']);
        $this->assertSame(3, $preview['summary']['valid']);

        $commit = $this->actingAs($netAdmin)
            ->postJson('/'.$event->event_number.'/area/import/activity-schools/'.$activity->id.'/commit', [
                'import_token' => $preview['import_token'],
            ])
            ->assertOk()
            ->json();

        $this->assertSame(3, $commit['result']['inserted']);
        $this->assertGreaterThanOrEqual(1, $commit['result']['created_teams']);
    }

    public function test_judges_and_staff_import_respects_roles_and_deduplicates(): void
    {
        $event = $this->activeEvent();
        $netAdmin = User::where('position', 5)->where('schoolgroup', '>', 0)->firstOrFail();
        $schoolUser = User::where('position', 0)->where('schoolgroup', $netAdmin->schoolgroup)->firstOrFail();
        $activity = $this->openActivity();

        // โรงเรียนต้องถูกบล็อก 403 ทั้งกรรมการตัดสินและกรรมการดำเนินงาน
        $jFile = $this->makeUploadedXlsx([
            ['หน้าที่/ตำแหน่ง', 'คำนำหน้า', 'ชื่อ', 'นามสกุล'],
            ['ประธานกรรมการ', 'นาย', 'ทดสอบ', 'กรรมการ'],
        ]);
        $this->actingAs($schoolUser)
            ->postJson('/'.$event->event_number.'/area/import/judges/'.$activity->id.'/preview', ['file' => $jFile])
            ->assertStatus(403);

        $sFile = $this->makeUploadedXlsx([
            ['คำนำหน้า', 'ชื่อ', 'นามสกุล'],
            ['นางสาว', 'ทดสอบ', 'ดำเนินงาน'],
        ]);
        $this->actingAs($schoolUser)
            ->postJson('/'.$event->event_number.'/area/import/staff/preview', ['file' => $sFile])
            ->assertStatus(403);

        // เครือข่าย: กรรมการตัดสิน (ตรวจตำแหน่งผิด -> error)
        $badJudgeFile = $this->makeUploadedXlsx([
            ['หน้าที่/ตำแหน่ง', 'คำนำหน้า', 'ชื่อ', 'นามสกุล'],
            ['ตำแหน่งมั่ว', 'นาย', 'วิชัย', 'ทดสอบ'],
        ]);
        $badPrev = $this->actingAs($netAdmin)
            ->postJson('/'.$event->event_number.'/area/import/judges/'.$activity->id.'/preview', ['file' => $badJudgeFile])
            ->assertOk()
            ->json();
        $this->assertFalse($badPrev['can_commit']);
        $this->assertSame(1, $badPrev['summary']['error']);

        // เครือข่าย: กรรมการตัดสินถูกต้อง + ซ้ำในไฟล์
        $goodJudgeFile = $this->makeUploadedXlsx([
            ['หน้าที่/ตำแหน่ง', 'คำนำหน้า', 'ชื่อ', 'นามสกุล'],
            ['ประธานกรรมการ', 'นาย', 'ประเสริฐ', 'ตัดสินหนึ่ง'],
            ['กรรมการ', 'น.ส.', 'อารี', 'ตัดสินสอง'],
            ['กรรมการ', 'นางสาว', 'อารี', 'ตัดสินสอง'],
        ]);
        $jPrev = $this->actingAs($netAdmin)
            ->postJson('/'.$event->event_number.'/area/import/judges/'.$activity->id.'/preview', ['file' => $goodJudgeFile])
            ->assertOk()
            ->json();
        $this->assertTrue($jPrev['can_commit']);
        $this->assertSame(2, $jPrev['summary']['valid']);
        $this->assertSame(1, $jPrev['summary']['duplicate']);

        $this->actingAs($netAdmin)
            ->postJson('/'.$event->event_number.'/area/import/judges/'.$activity->id.'/commit', ['import_token' => $jPrev['import_token']])
            ->assertOk()
            ->assertJsonPath('result.inserted', 2);

        $this->assertTrue(Jows_areas::where('jow_activity', $activity->id)
            ->where('jow_area', $netAdmin->schoolgroup)
            ->where('jow_type', 0)
            ->where('jow_name', 'ประเสริฐ')
            ->exists());

        // เครือข่าย: กรรมการดำเนินงาน
        $goodStaffFile = $this->makeUploadedXlsx([
            ['คำนำหน้า', 'ชื่อ', 'นามสกุล'],
            ['ว่าที่ ร.ต.', 'สมชาย', 'ดำเนินงานเอก'],
            ['นาง', 'สมหญิง', 'ดำเนินงานโท'],
        ]);
        $sPrev = $this->actingAs($netAdmin)
            ->postJson('/'.$event->event_number.'/area/import/staff/preview', ['file' => $goodStaffFile])
            ->assertOk()
            ->json();
        $this->assertTrue($sPrev['can_commit']);
        $this->assertSame(2, $sPrev['summary']['valid']);

        $this->actingAs($netAdmin)
            ->postJson('/'.$event->event_number.'/area/import/staff/commit', ['import_token' => $sPrev['import_token']])
            ->assertOk()
            ->assertJsonPath('result.inserted', 2);

        $this->assertTrue(Jows_areas::where('jow_area', $netAdmin->schoolgroup)
            ->where('jow_type', 1)
            ->where('jow_name', 'สมชาย')
            ->exists());
    }

    public function test_import_buttons_render_on_first_page_of_each_of_three_sections(): void
    {
        $event = $this->activeEvent();
        $netAdmin = User::where('position', 5)->where('schoolgroup', '>', 0)->firstOrFail();
        $schoolUser = User::where('position', 0)->whereNotNull('school_id')->where('schoolgroup', $netAdmin->schoolgroup)->firstOrFail();

        // ชุดที่ 1: หน้าแรกของนักเรียน/ครู (/area/areasubjectgroup/{id}) — แสดงเฉพาะปุ่มนักเรียนและครู
        $this->actingAs($netAdmin)
            ->withSession(['area' => $netAdmin->schoolgroup])
            ->get('/'.$event->event_number.'/area/areasubjectgroup/'.$netAdmin->schoolgroup)
            ->assertOk()
            ->assertSee('นำเข้า Excel นักเรียนและครู (ทุกรายการ)')
            ->assertDontSee('นำเข้า Excel กรรมการตัดสิน');

        $this->actingAs($schoolUser)
            ->withSession(['area' => $schoolUser->schoolgroup])
            ->get('/'.$event->event_number.'/area/areasubjectgroup/'.$schoolUser->schoolgroup)
            ->assertOk()
            ->assertSee('นำเข้า Excel นักเรียนและครู (ทุกรายการ)')
            ->assertDontSee('นำเข้า Excel กรรมการตัดสิน');

        // ชุดที่ 2: หน้าแรกของกรรมการตัดสิน (/areajow)
        $this->actingAs($netAdmin)
            ->withSession(['area' => $netAdmin->schoolgroup])
            ->get('/'.$event->event_number.'/areajow')
            ->assertOk()
            ->assertSee('นำเข้า Excel กรรมการตัดสิน (ทุกรายการ)');

        // ชุดที่ 3: หน้าแรกของกรรมการดำเนินงาน (/area/addjow2)
        $this->actingAs($netAdmin)
            ->withSession(['area' => $netAdmin->schoolgroup])
            ->get('/'.$event->event_number.'/area/addjow2')
            ->assertOk()
            ->assertSee('นำเข้า Excel (กรรมการดำเนินงาน)');
    }

    public function test_all_activities_participants_and_judges_bulk_import_across_multiple_activities(): void
    {
        $event = $this->activeEvent();
        $netAdmin = User::where('position', 5)->where('schoolgroup', '>', 0)->firstOrFail();
        $schoolUser = User::where('position', 0)->whereNotNull('school_id')->where('schoolgroup', $netAdmin->schoolgroup)->firstOrFail();

        $activities = Activities::with('getclass')
            ->where('activity_status', 0)
            ->where('activity_studennumber', '>=', 2)
            ->where('activity_teachernumber', '>=', 1)
            ->take(2)
            ->get();
        $this->assertCount(2, $activities);

        $ownSchools = School::participating()->inNetwork($netAdmin->schoolgroup)->take(2)->get();
        $this->assertGreaterThanOrEqual(2, $ownSchools->count());

        // 1. ดาวน์โหลดแม่แบบชุดที่ 1 และชุดที่ 2
        foreach ([
            '/'.$event->event_number.'/area/import/all-participants/template',
            '/'.$event->event_number.'/area/import/all-judges/template',
        ] as $url) {
            $res = $this->actingAs($netAdmin)->get($url)->assertOk();
            $tmp = tempnam(sys_get_temp_dir(), 'tpl_all_').'.xlsx';
            file_put_contents($tmp, $res->streamedContent());
            $this->tempFiles[] = $tmp;
            $this->assertSame(2, IOFactory::load($tmp)->getSheetCount());
        }

        // 2. ชุดที่ 1 (เครือข่าย): นำเข้านักเรียน/ครู 2 รายการแข่งขัน × 2 โรงเรียนในไฟล์เดียว (ใช้ทั้งป้าย Dropdown และรหัสตัวเลข)
        $label0 = \App\Services\ExcelTemplateService::formatActivityLabel($activities[0]);
        $allPartFile = $this->makeUploadedXlsx([
            ['รายการแข่งขัน', 'โรงเรียน', 'ทีมที่', 'ประเภท', 'คำนำหน้า', 'ชื่อ', 'นามสกุล'],
            [$label0, $ownSchools[0]->school_name, 1, 'นักเรียน', 'ด.ช.', 'รวมหนึ่ง', 'รายการแรก'],
            [$label0, $ownSchools[0]->school_name, 1, 'ครู', 'นาย', 'ครูรวมหนึ่ง', 'รายการแรก'],
            [(string) $activities[1]->id, $ownSchools[1]->school_name, '', 'นักเรียน', 'ด.ญ.', 'รวมสอง', 'รายการสอง'],
        ]);

        $p1 = $this->actingAs($netAdmin)
            ->postJson('/'.$event->event_number.'/area/import/all-participants/preview', ['file' => $allPartFile])
            ->assertOk()
            ->json();

        $this->assertTrue($p1['can_commit']);
        $this->assertSame(3, $p1['summary']['valid']);

        $this->actingAs($netAdmin)
            ->postJson('/'.$event->event_number.'/area/import/all-participants/commit', ['import_token' => $p1['import_token']])
            ->assertOk()
            ->assertJsonPath('result.inserted', 3);

        // 3. ชุดที่ 1 (บัญชีโรงเรียน): หากระบุโรงเรียนอื่นในเครือข่าย -> ต้อง error (แบบ A ล็อก)
        $otherSchool = $ownSchools->firstWhere('id', '!=', $schoolUser->school_id);
        if ($otherSchool) {
            $wrongSchoolFile = $this->makeUploadedXlsx([
                ['รายการแข่งขัน', 'โรงเรียน', 'ทีมที่', 'ประเภท', 'คำนำหน้า', 'ชื่อ', 'นามสกุล'],
                [$label0, $otherSchool->school_name, 1, 'นักเรียน', 'ด.ช.', 'ข้ามโรง', 'ไม่ได้'],
            ]);
            $schoolPrev = $this->actingAs($schoolUser)
                ->postJson('/'.$event->event_number.'/area/import/all-participants/preview', ['file' => $wrongSchoolFile])
                ->assertOk()
                ->json();
            $this->assertFalse($schoolPrev['can_commit']);
            $this->assertSame(1, $schoolPrev['summary']['error']);
        }

        // 4. ชุดที่ 2 (เครือข่าย): นำเข้ากรรมการตัดสินหลายรายการพร้อมกันในไฟล์เดียว
        $allJudgeFile = $this->makeUploadedXlsx([
            ['รายการแข่งขัน', 'หน้าที่/ตำแหน่ง', 'คำนำหน้า', 'ชื่อ', 'นามสกุล'],
            [$label0, 'ประธานกรรมการ', 'นาย', 'กรรมการรวมหนึ่ง', 'ทดสอบ'],
            [(string) $activities[1]->id, 'กรรมการ', 'น.ส.', 'กรรมการรวมสอง', 'ทดสอบ'],
        ]);

        $p2 = $this->actingAs($netAdmin)
            ->postJson('/'.$event->event_number.'/area/import/all-judges/preview', ['file' => $allJudgeFile])
            ->assertOk()
            ->json();

        $this->assertTrue($p2['can_commit']);
        $this->assertSame(2, $p2['summary']['valid']);

        $this->actingAs($netAdmin)
            ->postJson('/'.$event->event_number.'/area/import/all-judges/commit', ['import_token' => $p2['import_token']])
            ->assertOk()
            ->assertJsonPath('result.inserted', 2);

        $this->assertTrue(Jows_areas::where('jow_activity', $activities[0]->id)->where('jow_area', $netAdmin->schoolgroup)->where('jow_name', 'กรรมการรวมหนึ่ง')->exists());
        $this->assertTrue(Jows_areas::where('jow_activity', $activities[1]->id)->where('jow_area', $netAdmin->schoolgroup)->where('jow_name', 'กรรมการรวมสอง')->exists());
    }

    public function test_overwrite_duplicates_checkbox_updates_existing_records_without_creating_duplicates(): void
    {
        $event = $this->activeEvent();
        $netAdmin = User::where('position', 5)->where('schoolgroup', '>', 0)->firstOrFail();
        $school = School::participating()->inNetwork($netAdmin->schoolgroup)->firstOrFail();
        $activity = $this->openActivity();
        // บีบโควตานักเรียนเหลือ 1 คน เพื่อพิสูจน์ว่าอัปเดตทับไม่กินโควตาเพิ่ม
        $activity->activity_studennumber = 1;
        $activity->save();

        $titleChildMale = \App\titles::where('title', 'เด็กชาย')->firstOrFail();
        $titleMr = \App\titles::where('title', 'นาย')->firstOrFail();
        $titleMiss = \App\titles::where('title', 'นางสาว')->firstOrFail();
        $titleMrs = \App\titles::where('title', 'นาง')->firstOrFail();

        // สร้างทีมและนักเรียนเดิม 1 คน (เต็มโควตาแล้ว)
        $team = new addschools_areas;
        $team->school_schoolgroup = $netAdmin->schoolgroup;
        $team->school_name = $school->id;
        $team->school = $school->id;
        $team->school_activity = $activity->id;
        $team->save();

        $student = new addstudents_areas;
        $student->title = $titleChildMale->title_id;
        $student->name = 'อัปเดตทดสอบ';
        $student->lastname = 'คนเดิม';
        $student->activity = $activity->id;
        $student->school = $team->id;
        $student->type = 0;
        $student->schoolgroup = $netAdmin->schoolgroup;
        $student->save();

        $label = \App\Services\ExcelTemplateService::formatActivityLabel($activity);

        // 1.1 นักเรียนซ้ำเมื่อไม่ได้ติ๊กทับข้อมูล -> ข้าม (can_commit = false)
        $fileSkip = $this->makeUploadedXlsx([
            ['รายการแข่งขัน', 'โรงเรียน', 'ทีมที่', 'ประเภท', 'คำนำหน้า', 'ชื่อ', 'นามสกุล'],
            [$label, $school->school_name, 1, 'นักเรียน', 'นาย', 'อัปเดตทดสอบ', 'คนเดิม'],
        ]);
        $skipPrev = $this->actingAs($netAdmin)
            ->postJson('/'.$event->event_number.'/area/import/all-participants/preview', [
                'file' => $fileSkip,
                'overwrite_duplicates' => '0',
            ])
            ->assertOk()
            ->json();

        $this->assertFalse($skipPrev['can_commit']);
        $this->assertSame(0, $skipPrev['summary']['update']);
        $this->assertSame(1, $skipPrev['summary']['duplicate']);

        // 1.2 นักเรียนซ้ำเมื่อติ๊กทับข้อมูล + มีแถวซ้ำซ้อนในไฟล์เดียวกัน -> อัปเดต 1, ข้ามในไฟล์ 1, ไม่เกินโควตา
        $fileOverwrite = $this->makeUploadedXlsx([
            ['รายการแข่งขัน', 'โรงเรียน', 'ทีมที่', 'ประเภท', 'คำนำหน้า', 'ชื่อ', 'นามสกุล'],
            [$label, $school->school_name, 1, 'นักเรียน', 'นาย', 'อัปเดตทดสอบ', 'คนเดิม'],
            [$label, $school->school_name, 1, 'นักเรียน', 'นาย', 'อัปเดตทดสอบ', 'คนเดิม'],
        ]);
        $owPrev = $this->actingAs($netAdmin)
            ->postJson('/'.$event->event_number.'/area/import/all-participants/preview', [
                'file' => $fileOverwrite,
                'overwrite_duplicates' => '1',
            ])
            ->assertOk()
            ->json();

        $this->assertTrue($owPrev['can_commit']);
        $this->assertSame(0, $owPrev['summary']['valid']);
        $this->assertSame(1, $owPrev['summary']['update']);
        $this->assertSame(1, $owPrev['summary']['duplicate']);
        $this->assertSame(0, $owPrev['summary']['error']);

        $this->actingAs($netAdmin)
            ->postJson('/'.$event->event_number.'/area/import/all-participants/commit', [
                'import_token' => $owPrev['import_token'],
            ])
            ->assertOk()
            ->assertJsonPath('result.inserted', 0)
            ->assertJsonPath('result.updated', 1);

        $this->assertSame(1, addstudents_areas::where('school', $team->id)->count());
        $this->assertSame((int) $titleMr->title_id, (int) $student->fresh()->title);

        // 2. กรรมการตัดสิน: อัปเดตทับตำแหน่งและคำนำหน้า (กรรมการ/นางสาว -> ประธานกรรมการ/นาง) + เพิ่มใหม่ 1 คน
        $judge = new Jows_areas;
        $judge->jow_title = $titleMiss->title_id;
        $judge->jow_name = 'กรรมการทับ';
        $judge->jow_lastname = 'ทดสอบ';
        $judge->jow_activity = $activity->id;
        $judge->jow_type = 0;
        $judge->jowclass = 'กรรมการ';
        $judge->jow_area = $netAdmin->schoolgroup;
        $judge->save();

        $judgeFile = $this->makeUploadedXlsx([
            ['รายการแข่งขัน', 'หน้าที่/ตำแหน่ง', 'คำนำหน้า', 'ชื่อ', 'นามสกุล'],
            [$label, 'ประธานกรรมการ', 'นาง', 'กรรมการทับ', 'ทดสอบ'],
            [$label, 'กรรมการ', 'นาย', 'กรรมการใหม่', 'ทดสอบ'],
        ]);
        $jPrev = $this->actingAs($netAdmin)
            ->postJson('/'.$event->event_number.'/area/import/all-judges/preview', [
                'file' => $judgeFile,
                'overwrite_duplicates' => '1',
            ])
            ->assertOk()
            ->json();

        $this->assertTrue($jPrev['can_commit']);
        $this->assertSame(1, $jPrev['summary']['valid']);
        $this->assertSame(1, $jPrev['summary']['update']);

        $this->actingAs($netAdmin)
            ->postJson('/'.$event->event_number.'/area/import/all-judges/commit', [
                'import_token' => $jPrev['import_token'],
            ])
            ->assertOk()
            ->assertJsonPath('result.inserted', 1)
            ->assertJsonPath('result.updated', 1);

        $judgeFresh = $judge->fresh();
        $this->assertSame('ประธานกรรมการ', $judgeFresh->jowclass);
        $this->assertSame((int) $titleMrs->title_id, (int) $judgeFresh->jow_title);
        $this->assertSame(1, Jows_areas::where('jow_activity', $activity->id)->where('jow_area', $netAdmin->schoolgroup)->where('jow_name', 'กรรมการทับ')->count());

        // 3. กรรมการดำเนินงาน: อัปเดตทับคำนำหน้า (นางสาว -> นาง)
        $staff = new Jows_areas;
        $staff->jow_title = $titleMiss->title_id;
        $staff->jow_name = 'ดำเนินงานทับ';
        $staff->jow_lastname = 'ทดสอบ';
        $staff->jow_branch = $netAdmin->schoolgroup;
        $staff->jow_type = 1;
        $staff->jow_area = $netAdmin->schoolgroup;
        $staff->save();

        $staffFile = $this->makeUploadedXlsx([
            ['คำนำหน้า', 'ชื่อ', 'นามสกุล'],
            ['นาง', 'ดำเนินงานทับ', 'ทดสอบ'],
        ]);
        $sPrev = $this->actingAs($netAdmin)
            ->postJson('/'.$event->event_number.'/area/import/staff/preview', [
                'file' => $staffFile,
                'overwrite_duplicates' => '1',
            ])
            ->assertOk()
            ->json();

        $this->assertTrue($sPrev['can_commit']);
        $this->assertSame(0, $sPrev['summary']['valid']);
        $this->assertSame(1, $sPrev['summary']['update']);

        $this->actingAs($netAdmin)
            ->postJson('/'.$event->event_number.'/area/import/staff/commit', [
                'import_token' => $sPrev['import_token'],
            ])
            ->assertOk()
            ->assertJsonPath('result.inserted', 0)
            ->assertJsonPath('result.updated', 1);

        $this->assertSame((int) $titleMrs->title_id, (int) $staff->fresh()->jow_title);
        $this->assertSame(1, Jows_areas::where('jow_type', 1)->where('jow_area', $netAdmin->schoolgroup)->where('jow_name', 'ดำเนินงานทับ')->count());
    }
}
