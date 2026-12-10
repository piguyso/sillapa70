<?php

namespace Tests\Feature;

use App\Configs;
use App\Services\CertificateText;
use App\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class JudgeCertificateBackgroundTest extends TestCase
{
    /** @var array<int, string> */
    private array $createdStoragePaths = [];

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
        foreach ($this->createdStoragePaths as $path) {
            Storage::disk('public')->delete($path);
        }
        DB::rollBack();
        parent::tearDown();
    }

    private function activeEvent(): object
    {
        return DB::table('events')->where('is_active', 1)->firstOrFail();
    }

    private function samplePngDataUri(int $r = 10, int $g = 120, int $b = 80): string
    {
        $img = imagecreatetruecolor(141, 100);
        $color = imagecolorallocate($img, $r, $g, $b);
        imagefill($img, 0, 0, $color);
        ob_start();
        imagepng($img);
        $bin = ob_get_clean();
        imagedestroy($img);

        return 'data:image/png;base64,'.base64_encode($bin);
    }

    public function test_default_mode_is_shared_for_district_and_network(): void
    {
        $event = $this->activeEvent();
        config(['app.event_number' => $event->event_number, 'app.year' => $event->academic_year]);

        $district = Configs::where('event_id', $event->id)->where('schoolgroup', 0)->firstOrFail();
        $network = Configs::where('event_id', $event->id)->where('schoolgroup', '>', 0)->firstOrFail();

        $this->assertSame('shared', $district->judge_certificate_mode);
        $this->assertSame('shared', $network->judge_certificate_mode);

        $this->assertSame(
            CertificateText::resolveBackgroundPath(0, 'general'),
            CertificateText::resolveBackgroundPath(0, 'judge')
        );
        $this->assertSame(
            CertificateText::resolveBackgroundPath((int) $network->schoolgroup, 'general'),
            CertificateText::resolveBackgroundPath((int) $network->schoolgroup, 'judge')
        );
    }

    public function test_district_admin_can_enable_separate_judge_bg_and_switch_back_keeping_file(): void
    {
        $event = $this->activeEvent();
        $admin = User::where('position', 10)->firstOrFail();
        $district = Configs::where('event_id', $event->id)->where('schoolgroup', 0)->firstOrFail();

        // 1. เลือกโหมด separate โดยไม่แนบรูปและไม่มีรูปเดิม -> ต้อง validation error
        $this->actingAs($admin)
            ->put('/'.$event->event_number.'/config/'.$district->id, [
                'judge_certificate_mode' => 'separate',
            ])
            ->assertSessionHasErrors('judge_certificate');

        // 2. อัปโหลดรูปพื้นหลังกรรมการตัดสินแบบครอป + เลือก separate -> สำเร็จและได้ไฟล์ .webp แยก
        $this->actingAs($admin)
            ->put('/'.$event->event_number.'/config/'.$district->id, [
                'judge_certificate_mode' => 'separate',
                'cropped_judge_certificate' => $this->samplePngDataUri(20, 80, 160),
            ])
            ->assertRedirect();

        $district->refresh();
        $this->assertSame('separate', $district->judge_certificate_mode);
        $this->assertNotEmpty($district->judge_certificate);
        $this->assertStringEndsWith('.webp', $district->judge_certificate);
        $this->createdStoragePaths[] = storage_year_path('upload', $district->judge_certificate, $district->app_year);

        config(['app.event_number' => $event->event_number, 'app.year' => $event->academic_year]);
        $generalPath = CertificateText::resolveBackgroundPath(0, 'general');
        $judgePath = CertificateText::resolveBackgroundPath(0, 'judge');
        $this->assertNotSame($generalPath, $judgePath);
        $this->assertStringEndsWith($district->judge_certificate, $judgePath);

        // 3. สลับกลับเป็น shared -> ไฟล์กรรมการยังถูกเก็บไว้ แต่ resolver คืนพื้นหลังหลัก
        $savedJudgeFile = $district->judge_certificate;
        $this->actingAs($admin)
            ->put('/'.$event->event_number.'/config/'.$district->id, [
                'judge_certificate_mode' => 'shared',
            ])
            ->assertRedirect();

        $district->refresh();
        $this->assertSame('shared', $district->judge_certificate_mode);
        $this->assertSame($savedJudgeFile, $district->judge_certificate);
        $this->assertSame(
            CertificateText::resolveBackgroundPath(0, 'general'),
            CertificateText::resolveBackgroundPath(0, 'judge')
        );
    }

    public function test_network_admin_can_manage_only_own_judge_certificate(): void
    {
        $event = $this->activeEvent();
        $netAdmin = User::where('position', 5)->where('schoolgroup', '>', 0)->firstOrFail();
        $ownConfig = Configs::where('event_id', $event->id)->where('schoolgroup', $netAdmin->schoolgroup)->firstOrFail();
        $otherConfig = Configs::where('event_id', $event->id)
            ->where('schoolgroup', '!=', $netAdmin->schoolgroup)
            ->firstOrFail();

        // อัปเดตเครือข่ายตัวเองได้
        $this->actingAs($netAdmin)
            ->put('/'.$event->event_number.'/config/'.$ownConfig->id, [
                'judge_certificate_mode' => 'separate',
                'cropped_judge_certificate' => $this->samplePngDataUri(180, 90, 20),
            ])
            ->assertRedirect();

        $ownConfig->refresh();
        $this->assertSame('separate', $ownConfig->judge_certificate_mode);
        $this->assertNotEmpty($ownConfig->judge_certificate);
        $this->assertStringEndsWith('.webp', $ownConfig->judge_certificate);
        $this->createdStoragePaths[] = storage_year_path('upload', $ownConfig->judge_certificate, $ownConfig->app_year);

        config(['app.event_number' => $event->event_number, 'app.year' => $event->academic_year]);
        $this->assertStringEndsWith(
            $ownConfig->judge_certificate,
            CertificateText::resolveBackgroundPath((int) $netAdmin->schoolgroup, 'judge')
        );

        // แก้ไขเครือข่ายอื่นหรือเขตพื้นที่ต้องไม่ได้ (404)
        $this->actingAs($netAdmin)
            ->put('/'.$event->event_number.'/config/'.$otherConfig->id, [
                'judge_certificate_mode' => 'separate',
                'cropped_judge_certificate' => $this->samplePngDataUri(10, 10, 10),
            ])
            ->assertStatus(404);
    }

    public function test_missing_judge_file_falls_back_safely_to_general_background(): void
    {
        $event = $this->activeEvent();
        config(['app.event_number' => $event->event_number, 'app.year' => $event->academic_year]);

        $district = Configs::where('event_id', $event->id)->where('schoolgroup', 0)->firstOrFail();
        $district->judge_certificate_mode = 'separate';
        $district->judge_certificate = 'non_existent_judge_bg.webp';
        $district->save();

        $this->assertSame(
            CertificateText::resolveBackgroundPath(0, 'general'),
            CertificateText::resolveBackgroundPath(0, 'judge')
        );
    }

    public function test_config_pages_render_successfully_for_district_and_network(): void
    {
        $event = $this->activeEvent();
        $admin = User::where('position', 10)->firstOrFail();
        $netAdmin = User::where('position', 5)->where('schoolgroup', '>', 0)->firstOrFail();

        $this->actingAs($admin)
            ->get('/'.$event->event_number.'/config')
            ->assertOk()
            ->assertSee('พื้นหลังเกียรติบัตรกรรมการตัดสิน')
            ->assertSee('judge_cert_prefix')
            ->assertSee('judge_cert_start');

        $this->actingAs($netAdmin)
            ->get('/'.$event->event_number.'/areaconfig')
            ->assertOk()
            ->assertSee('พื้นหลังเกียรติบัตรกรรมการตัดสิน')
            ->assertSee('judge_cert_prefix')
            ->assertSee('judge_cert_start');
    }

    public function test_custom_judge_registration_number_requires_both_fields_and_runs_sequentially(): void
    {
        $event = $this->activeEvent();
        $admin = User::where('position', 10)->firstOrFail();
        $netAdmin = User::where('position', 5)->where('schoolgroup', '>', 0)->firstOrFail();
        $district = Configs::where('event_id', $event->id)->where('schoolgroup', 0)->firstOrFail();
        $network = Configs::where('event_id', $event->id)->where('schoolgroup', $netAdmin->schoolgroup)->firstOrFail();

        // กรอกแค่ช่อง prefix ช่องเดียว -> ต้อง error
        $this->actingAs($admin)
            ->put('/'.$event->event_number.'/config/'.$district->id, [
                'judge_cert_prefix' => 'cpn1xslwos',
                'judge_cert_start' => '',
            ])
            ->assertSessionHasErrors('judge_cert_start');

        // กรอกแค่ช่อง start ช่องเดียว -> ต้อง error
        $this->actingAs($netAdmin)
            ->put('/'.$event->event_number.'/config/'.$network->id, [
                'judge_cert_prefix' => '',
                'judge_cert_start' => '0001',
            ])
            ->assertSessionHasErrors('judge_cert_prefix');

        // กรอกครบ 2 ช่องทั้งเขตและเครือข่าย -> บันทึกได้และคง prefix ตามจริง + รันเลขและปีเป็นเลขไทย
        $this->actingAs($admin)
            ->put('/'.$event->event_number.'/config/'.$district->id, [
                'judge_cert_prefix' => 'cpn1xslwos',
                'judge_cert_start' => '0001',
            ])
            ->assertRedirect();

        $this->actingAs($netAdmin)
            ->put('/'.$event->event_number.'/config/'.$network->id, [
                'judge_cert_prefix' => 'net2code',
                'judge_cert_start' => '0050',
            ])
            ->assertRedirect();

        config(['app.event_number' => $event->event_number, 'app.year' => $event->academic_year]);
        $thaiYear = thainumDigit($event->academic_year);

        // ตรวจสอบการรันเลขต่อเนื่องไม่ซ้ำกันตาม offset map (เขตพื้นที่)
        $fakeMap = [101 => 0, 102 => 1, 103 => 2];
        $this->assertSame(
            'เลขที่ cpn1xslwos-๐๐๐๑/'.$thaiYear,
            CertificateText::formatJudgeNumber(0, null, 101, $event->academic_year, $fakeMap)
        );
        $this->assertSame(
            'เลขที่ cpn1xslwos-๐๐๐๒/'.$thaiYear,
            CertificateText::formatJudgeNumber(0, null, 102, $event->academic_year, $fakeMap)
        );
        $this->assertSame(
            'เลขที่ cpn1xslwos-๐๐๐๓/'.$thaiYear,
            CertificateText::formatJudgeNumber(0, null, 103, $event->academic_year, $fakeMap)
        );

        // ตรวจสอบระดับเครือข่าย (เริ่มที่ 0050 -> ๐๐๕๐, ๐๐๕๑)
        $this->assertSame(
            'เลขที่ net2code-๐๐๕๐/'.$thaiYear,
            CertificateText::formatJudgeNumber((int) $netAdmin->schoolgroup, null, 101, $event->academic_year, $fakeMap)
        );
        $this->assertSame(
            'เลขที่ net2code-๐๐๕๑/'.$thaiYear,
            CertificateText::formatJudgeNumber((int) $netAdmin->schoolgroup, null, 102, $event->academic_year, $fakeMap)
        );

        // ล้างทั้ง 2 ช่อง -> กลับไปใช้รูปแบบอัตโนมัติของระบบ
        $this->actingAs($admin)
            ->put('/'.$event->event_number.'/config/'.$district->id, [
                'judge_cert_prefix' => '',
                'judge_cert_start' => '',
            ])
            ->assertRedirect();

        $activity = (object) ['id' => 17, 'activity_class' => '05', 'activity_subject' => '4123'];
        $this->assertSame(
            'เลขที่ ๐๒-๑๗๐๕๔๑๒๓/'.$thaiYear,
            CertificateText::formatJudgeNumber(0, $activity, 101, $event->academic_year, $fakeMap)
        );
    }
}
