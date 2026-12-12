<?php

namespace App\Services;

use App\Activities;
use App\School;
use App\Schoolgroup;
use App\addschools_areas;
use App\titles;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ExcelTemplateService
{
    public const MAX_VALIDATION_ROW = 500;

    public static function formatActivityLabel(Activities $activity): string
    {
        $className = optional($activity->getclass)->class_name;
        $suffix = $className ? " ({$className})" : '';

        return '['.$activity->id.'] '.trim((string) $activity->activity_name).$suffix;
    }

    public function buildAllParticipantsTemplate(int $schoolgroupId, ?int $onlySchoolId = null): Spreadsheet
    {
        $spreadsheet = $this->createBaseSpreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('ข้อมูลนำเข้า');

        $headers = ['รายการแข่งขัน', 'โรงเรียน', 'ทีมที่', 'ประเภท', 'คำนำหน้า', 'ชื่อ', 'นามสกุล'];
        $this->writeHeaders($sheet, $headers, [46, 34, 10, 14, 18, 22, 22]);

        $activities = Activities::with(['getclass', 'getactivitysubject'])
            ->where('activity_status', 0)
            ->orderBy('activity_subject')
            ->orderBy('id')
            ->get();

        $schoolsQuery = School::participating()->inNetwork($schoolgroupId)->orderBy('school_name');
        if ($onlySchoolId !== null) {
            $schoolsQuery->whereKey($onlySchoolId);
        }
        $schools = $schoolsQuery->get();

        $sampleAct = $activities->first() ? self::formatActivityLabel($activities->first()) : '[1] ชื่อรายการแข่งขัน';
        $sampleSchool = $schools->first()?->school_name ?: 'ชื่อโรงเรียนในเครือข่าย';
        $samples = [
            [$sampleAct, $sampleSchool, 1, 'นักเรียน', 'เด็กชาย', '[ตัวอย่าง] สมชาย', 'ใจดี'],
            [$sampleAct, $sampleSchool, 1, 'ครู', 'นางสาว', '[ตัวอย่าง] สุดา', 'รักสอน'],
        ];
        $this->writeSampleRows($sheet, $samples);

        $refSheet = $spreadsheet->createSheet();
        $refSheet->setTitle('คู่มือและรายการอ้างอิง');

        $groupName = Schoolgroup::whereKey($schoolgroupId)->value('schoolgroup_name') ?: ('เครือข่าย #'.$schoolgroupId);
        $scopeNote = $onlySchoolId !== null
            ? 'สิทธิ์บัญชีโรงเรียน: นำเข้าได้เฉพาะโรงเรียน "'.$sampleSchool.'" เท่านั้น'
            : 'สิทธิ์บัญชีเครือข่าย: นำเข้าได้ทุกโรงเรียนที่สังกัด '.$groupName.' ในไฟล์เดียว';

        $guideLines = [
            'ชุดที่ 1: แม่แบบนำเข้านักเรียนและครูผู้ควบคุม (ทุกรายการแข่งขันพร้อมกัน)',
            $scopeNote,
            'คอลัมน์ "รายการแข่งขัน" เลือกจาก Dropdown หรือกรอกเป็น รหัสรายการ (ตัวเลข) เช่น 339 จากตารางด้านล่างได้',
            'คอลัมน์ "โรงเรียน" เลือกจาก Dropdown หรือกรอกรหัสโรงเรียน (school_code)',
            'คอลัมน์ "ทีมที่" เว้นว่างได้ (ค่าเริ่มต้น = 1) ระบบจะสร้างทีมโรงเรียนให้อัตโนมัติหากยังไม่มี',
            'แถวที่มีคำว่า [ตัวอย่าง] จะถูกข้ามอัตโนมัติ (สูงสุด 3,000 แถวต่อครั้ง)',
        ];
        [$titleEndRow, $schoolEndRow, $activityEndRow] = $this->populateAllReferenceSheet($refSheet, $guideLines, $schools, $activities, true, false);

        if ($activityEndRow >= 2) {
            $this->applyListValidation($sheet, 'A', 2, self::MAX_VALIDATION_ROW, "'คู่มือและรายการอ้างอิง'!\$G\$2:\$G\${$activityEndRow}");
        }
        if ($schoolEndRow >= 2) {
            $this->applyListValidation($sheet, 'B', 2, self::MAX_VALIDATION_ROW, "'คู่มือและรายการอ้างอิง'!\$D\$2:\$D\${$schoolEndRow}");
        }
        $this->applyListValidation($sheet, 'D', 2, self::MAX_VALIDATION_ROW, "'คู่มือและรายการอ้างอิง'!\$B\$2:\$B\$3");
        if ($titleEndRow >= 2) {
            $this->applyListValidation($sheet, 'E', 2, self::MAX_VALIDATION_ROW, "'คู่มือและรายการอ้างอิง'!\$A\$2:\$A\${$titleEndRow}");
        }

        $spreadsheet->setActiveSheetIndex(0);

        return $spreadsheet;
    }

    public function buildAllJudgesTemplate(int $schoolgroupId): Spreadsheet
    {
        $spreadsheet = $this->createBaseSpreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('ข้อมูลนำเข้า');

        $headers = ['รายการแข่งขัน', 'หน้าที่/ตำแหน่ง', 'คำนำหน้า', 'ชื่อ', 'นามสกุล'];
        $this->writeHeaders($sheet, $headers, [48, 24, 20, 24, 24]);

        $activities = Activities::with(['getclass', 'getactivitysubject'])
            ->orderBy('activity_subject')
            ->orderBy('id')
            ->get();

        $sampleAct = $activities->first() ? self::formatActivityLabel($activities->first()) : '[1] ชื่อรายการแข่งขัน';
        $samples = [
            [$sampleAct, 'ประธานกรรมการ', 'นาย', '[ตัวอย่าง] วิชัย', 'เก่งกล้า'],
            [$sampleAct, 'กรรมการ', 'นางสาว', '[ตัวอย่าง] อรุณี', 'ใจงาม'],
            [$sampleAct, 'กรรมการและเลขานุการ', 'นาง', '[ตัวอย่าง] มานี', 'มีสุข'],
        ];
        $this->writeSampleRows($sheet, $samples);

        $refSheet = $spreadsheet->createSheet();
        $refSheet->setTitle('คู่มือและรายการอ้างอิง');

        $groupName = Schoolgroup::whereKey($schoolgroupId)->value('schoolgroup_name') ?: ('เครือข่าย #'.$schoolgroupId);
        $guideLines = [
            'ชุดที่ 2: แม่แบบนำเข้ากรรมการตัดสิน (ทุกรายการแข่งขันพร้อมกัน)',
            'เครือข่าย: '.$groupName,
            'คอลัมน์ "รายการแข่งขัน" เลือกจาก Dropdown หรือกรอกเป็น รหัสรายการ (ตัวเลข) จากแผ่นงานอ้างอิงได้',
            'คอลัมน์ "หน้าที่/ตำแหน่ง" เลือกจาก: ประธานกรรมการ, กรรมการ, กรรมการและเลขานุการ',
            'แถวที่มีคำว่า [ตัวอย่าง] จะถูกข้ามอัตโนมัติ (สูงสุด 3,000 แถวต่อครั้ง)',
        ];
        [$titleEndRow, , $activityEndRow] = $this->populateAllReferenceSheet($refSheet, $guideLines, collect(), $activities, false, true);

        if ($activityEndRow >= 2) {
            $this->applyListValidation($sheet, 'A', 2, self::MAX_VALIDATION_ROW, "'คู่มือและรายการอ้างอิง'!\$G\$2:\$G\${$activityEndRow}");
        }
        $this->applyListValidation($sheet, 'B', 2, self::MAX_VALIDATION_ROW, "'คู่มือและรายการอ้างอิง'!\$C\$2:\$C\$4");
        if ($titleEndRow >= 2) {
            $this->applyListValidation($sheet, 'C', 2, self::MAX_VALIDATION_ROW, "'คู่มือและรายการอ้างอิง'!\$A\$2:\$A\${$titleEndRow}");
        }

        $spreadsheet->setActiveSheetIndex(0);

        return $spreadsheet;
    }

    public const JUDGE_ROLES = [
        'ประธานกรรมการ',
        'กรรมการ',
        'กรรมการและเลขานุการ',
    ];

    public const PARTICIPANT_TYPES = [
        'นักเรียน',
        'ครู',
    ];

    public function buildParticipantsTemplate(addschools_areas $team, Activities $activity): Spreadsheet
    {
        $spreadsheet = $this->createBaseSpreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('ข้อมูลนำเข้า');

        $headers = ['ประเภท', 'คำนำหน้า', 'ชื่อ', 'นามสกุล'];
        $this->writeHeaders($sheet, $headers, [18, 22, 26, 26]);

        $samples = [
            ['นักเรียน', 'เด็กชาย', '[ตัวอย่าง] สมชาย', 'ใจดี'],
            ['ครู', 'นางสาว', '[ตัวอย่าง] สุดา', 'รักสอน'],
        ];
        $this->writeSampleRows($sheet, $samples);

        $refSheet = $spreadsheet->createSheet();
        $refSheet->setTitle('คู่มือและรายการอ้างอิง');

        $schoolName = optional($team->getschoolname)->school_name ?: ('ทีม #'.$team->id);
        $guideLines = [
            'แม่แบบนำเข้าข้อมูลนักเรียนและครูผู้ควบคุม (รายทีม)',
            'โรงเรียน: '.$schoolName,
            'รายการแข่งขัน: '.$activity->activity_name,
            'เกณฑ์กำหนด: นักเรียนไม่เกิน '.(int) $activity->activity_studennumber.' คน | ครูผู้ควบคุมไม่เกิน '.(int) $activity->activity_teachernumber.' คน',
            'คำแนะนำ: แถวที่มีคำว่า [ตัวอย่าง] จะถูกข้ามอัตโนมัติ (หรือลบออกก่อนกรอกข้อมูลจริง)',
            'รองรับคำนำหน้าแบบย่อ เช่น ด.ช., ด.ญ., น.ส., ว่าที่ ร.ต. ระบบจะแปลงให้ตรงตามตารางคำนำหน้าอัตโนมัติ',
        ];
        $titleEndRow = $this->populateReferenceSheet($refSheet, $guideLines, true, false, false);

        $this->applyListValidation($sheet, 'A', 2, self::MAX_VALIDATION_ROW, "'คู่มือและรายการอ้างอิง'!\$B\$2:\$B\$3");
        if ($titleEndRow >= 2) {
            $this->applyListValidation($sheet, 'B', 2, self::MAX_VALIDATION_ROW, "'คู่มือและรายการอ้างอิง'!\$A\$2:\$A\${$titleEndRow}");
        }

        $spreadsheet->setActiveSheetIndex(0);

        return $spreadsheet;
    }

    public function buildActivitySchoolsTemplate(Activities $activity, int $schoolgroupId): Spreadsheet
    {
        $spreadsheet = $this->createBaseSpreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('ข้อมูลนำเข้า');

        $headers = ['โรงเรียน', 'ทีมที่', 'ประเภท', 'คำนำหน้า', 'ชื่อ', 'นามสกุล'];
        $this->writeHeaders($sheet, $headers, [36, 12, 16, 20, 24, 24]);

        $schools = School::participating()->inNetwork($schoolgroupId)->orderBy('school_name')->get();
        $sampleSchool = $schools->first()?->school_name ?: 'ชื่อโรงเรียนในเครือข่าย';
        $samples = [
            [$sampleSchool, 1, 'นักเรียน', 'เด็กหญิง', '[ตัวอย่าง] นารี', 'เรียนดี'],
            [$sampleSchool, 1, 'ครู', 'นาย', '[ตัวอย่าง] สมศักดิ์', 'สอนดี'],
        ];
        $this->writeSampleRows($sheet, $samples);

        $refSheet = $spreadsheet->createSheet();
        $refSheet->setTitle('คู่มือและรายการอ้างอิง');

        $groupName = Schoolgroup::whereKey($schoolgroupId)->value('schoolgroup_name') ?: ('เครือข่าย #'.$schoolgroupId);
        $guideLines = [
            'แม่แบบนำเข้าข้อมูลหลายโรงเรียนทั้งรายการ (เฉพาะเครือข่ายตนเอง)',
            'เครือข่าย: '.$groupName,
            'รายการแข่งขัน: '.$activity->activity_name,
            'เกณฑ์กำหนด: นักเรียนไม่เกิน '.(int) $activity->activity_studennumber.' คน/ทีม | ครูไม่เกิน '.(int) $activity->activity_teachernumber.' คน/ทีม | ส่งได้ไม่เกิน '.(int) $activity->activity_schoolteamnumber.' ทีม/โรงเรียน',
            'คอลัมน์ "โรงเรียน" ใส่ชื่อโรงเรียน (หรือรหัสโรงเรียน) เฉพาะที่สังกัดเครือข่ายนี้ตามรายชื่อในแผ่นงานอ้างอิง',
            'คอลัมน์ "ทีมที่" เว้นว่างได้ (ค่าเริ่มต้น = 1) หากโรงเรียนมีทีมอยู่แล้วระบบจะเพิ่มรายชื่อเข้าทีมเดิมให้อัตโนมัติ',
            'แถวที่มีคำว่า [ตัวอย่าง] จะถูกข้ามอัตโนมัติ (หรือลบออกก่อนกรอกข้อมูลจริง)',
        ];
        [$titleEndRow, $schoolEndRow] = $this->populateReferenceSheetWithSchools($refSheet, $guideLines, $schools);

        if ($schoolEndRow >= 2) {
            $this->applyListValidation($sheet, 'A', 2, self::MAX_VALIDATION_ROW, "'คู่มือและรายการอ้างอิง'!\$D\$2:\$D\${$schoolEndRow}");
        }
        $this->applyListValidation($sheet, 'C', 2, self::MAX_VALIDATION_ROW, "'คู่มือและรายการอ้างอิง'!\$B\$2:\$B\$3");
        if ($titleEndRow >= 2) {
            $this->applyListValidation($sheet, 'D', 2, self::MAX_VALIDATION_ROW, "'คู่มือและรายการอ้างอิง'!\$A\$2:\$A\${$titleEndRow}");
        }

        $spreadsheet->setActiveSheetIndex(0);

        return $spreadsheet;
    }

    public function buildJudgesTemplate(Activities $activity): Spreadsheet
    {
        $spreadsheet = $this->createBaseSpreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('ข้อมูลนำเข้า');

        $headers = ['หน้าที่/ตำแหน่ง', 'คำนำหน้า', 'ชื่อ', 'นามสกุล'];
        $this->writeHeaders($sheet, $headers, [26, 22, 26, 26]);

        $samples = [
            ['ประธานกรรมการ', 'นาย', '[ตัวอย่าง] วิชัย', 'เก่งกล้า'],
            ['กรรมการ', 'นางสาว', '[ตัวอย่าง] อรุณี', 'ใจงาม'],
            ['กรรมการและเลขานุการ', 'นาง', '[ตัวอย่าง] มานี', 'มีสุข'],
        ];
        $this->writeSampleRows($sheet, $samples);

        $refSheet = $spreadsheet->createSheet();
        $refSheet->setTitle('คู่มือและรายการอ้างอิง');

        $guideLines = [
            'แม่แบบนำเข้าข้อมูลกรรมการตัดสิน (รายกิจกรรม)',
            'รายการแข่งขัน: '.$activity->activity_name,
            'คอลัมน์ "หน้าที่/ตำแหน่ง" ต้องเลือกจาก: ประธานกรรมการ, กรรมการ, กรรมการและเลขานุการ',
            'แถวที่มีคำว่า [ตัวอย่าง] จะถูกข้ามอัตโนมัติ (หรือลบออกก่อนกรอกข้อมูลจริง)',
        ];
        $titleEndRow = $this->populateReferenceSheet($refSheet, $guideLines, false, true, false);

        $this->applyListValidation($sheet, 'A', 2, self::MAX_VALIDATION_ROW, "'คู่มือและรายการอ้างอิง'!\$C\$2:\$C\$4");
        if ($titleEndRow >= 2) {
            $this->applyListValidation($sheet, 'B', 2, self::MAX_VALIDATION_ROW, "'คู่มือและรายการอ้างอิง'!\$A\$2:\$A\${$titleEndRow}");
        }

        $spreadsheet->setActiveSheetIndex(0);

        return $spreadsheet;
    }

    public function buildStaffTemplate(int $schoolgroupId): Spreadsheet
    {
        $spreadsheet = $this->createBaseSpreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('ข้อมูลนำเข้า');

        $headers = ['คำนำหน้า', 'ชื่อ', 'นามสกุล'];
        $this->writeHeaders($sheet, $headers, [22, 28, 28]);

        $samples = [
            ['นาย', '[ตัวอย่าง] สมปอง', 'ดำเนินงาน'],
            ['นางสาว', '[ตัวอย่าง] สุภา', 'มีสุข'],
        ];
        $this->writeSampleRows($sheet, $samples);

        $refSheet = $spreadsheet->createSheet();
        $refSheet->setTitle('คู่มือและรายการอ้างอิง');

        $groupName = Schoolgroup::whereKey($schoolgroupId)->value('schoolgroup_name') ?: ('เครือข่าย #'.$schoolgroupId);
        $guideLines = [
            'แม่แบบนำเข้าข้อมูลกรรมการดำเนินงาน',
            'เครือข่าย: '.$groupName,
            'กรอกคำนำหน้า ชื่อ และนามสกุล (รองรับคำย่อ เช่น ด.ช., ด.ญ., น.ส., ว่าที่ ร.ต.)',
            'แถวที่มีคำว่า [ตัวอย่าง] จะถูกข้ามอัตโนมัติ (หรือลบออกก่อนกรอกข้อมูลจริง)',
        ];
        $titleEndRow = $this->populateReferenceSheet($refSheet, $guideLines, false, false, false);

        if ($titleEndRow >= 2) {
            $this->applyListValidation($sheet, 'A', 2, self::MAX_VALIDATION_ROW, "'คู่มือและรายการอ้างอิง'!\$A\$2:\$A\${$titleEndRow}");
        }

        $spreadsheet->setActiveSheetIndex(0);

        return $spreadsheet;
    }

    public function downloadResponse(Spreadsheet $spreadsheet, string $filename): StreamedResponse
    {
        return response()->streamDownload(function () use ($spreadsheet): void {
            $writer = new Xlsx($spreadsheet);
            $writer->save('php://output');
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'max-age=0',
        ]);
    }

    private function createBaseSpreadsheet(): Spreadsheet
    {
        $spreadsheet = new Spreadsheet;
        $spreadsheet->getDefaultStyle()->getFont()->setName('TH Sarabun New')->setSize(14);

        return $spreadsheet;
    }

    /** @param array<int, string> $headers @param array<int, int> $widths */
    private function writeHeaders($sheet, array $headers, array $widths): void
    {
        foreach ($headers as $idx => $label) {
            $col = Coordinate::stringFromColumnIndex($idx + 1);
            $sheet->setCellValue($col.'1', $label);
            $sheet->getColumnDimension($col)->setWidth($widths[$idx] ?? 22);
        }

        $lastCol = Coordinate::stringFromColumnIndex(count($headers));
        $sheet->getStyle("A1:{$lastCol}1")->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 14],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '1E293B']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'CBD5E1']]],
        ]);
        $sheet->getRowDimension(1)->setRowHeight(28);
        $sheet->freezePane('A2');
    }

    /** @param array<int, array<int, mixed>> $samples */
    private function writeSampleRows($sheet, array $samples): void
    {
        $rowNum = 2;
        foreach ($samples as $row) {
            foreach ($row as $colIdx => $value) {
                $col = Coordinate::stringFromColumnIndex($colIdx + 1);
                $sheet->setCellValue($col.$rowNum, $value);
            }
            $lastCol = Coordinate::stringFromColumnIndex(count($row));
            $sheet->getStyle("A{$rowNum}:{$lastCol}{$rowNum}")->applyFromArray([
                'font' => ['italic' => true, 'color' => ['rgb' => '64748B']],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'F8FAFC']],
            ]);
            $rowNum++;
        }
    }

    /** @param array<int, string> $guideLines */
    private function populateReferenceSheet($refSheet, array $guideLines, bool $withParticipantTypes, bool $withJudgeRoles, bool $withSchools): int
    {
        $refSheet->setCellValue('A1', 'คำนำหน้าที่รองรับ');
        $refSheet->setCellValue('B1', 'ประเภทผู้เข้าร่วม');
        $refSheet->setCellValue('C1', 'ตำแหน่งกรรมการตัดสิน');
        $refSheet->setCellValue('F1', 'คู่มือการใช้งาน');

        $refSheet->getStyle('A1:F1')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '0F766E']],
        ]);

        $titleList = titles::orderBy('title_id')->pluck('title')->all();
        $row = 2;
        foreach ($titleList as $t) {
            $refSheet->setCellValue('A'.$row, $t);
            $row++;
        }
        $titleEndRow = $row - 1;

        if ($withParticipantTypes) {
            foreach (self::PARTICIPANT_TYPES as $i => $type) {
                $refSheet->setCellValue('B'.($i + 2), $type);
            }
        }

        if ($withJudgeRoles) {
            foreach (self::JUDGE_ROLES as $i => $role) {
                $refSheet->setCellValue('C'.($i + 2), $role);
            }
        }

        foreach ($guideLines as $i => $line) {
            $refSheet->setCellValue('F'.($i + 2), $line);
        }

        $refSheet->getColumnDimension('A')->setWidth(24);
        $refSheet->getColumnDimension('B')->setWidth(20);
        $refSheet->getColumnDimension('C')->setWidth(24);
        $refSheet->getColumnDimension('F')->setWidth(80);

        return $titleEndRow;
    }

    /**
     * @param  array<int, string>  $guideLines
     * @param  \Illuminate\Support\Collection<int, School>  $schools
     * @return array{0:int, 1:int}
     */
    private function populateReferenceSheetWithSchools($refSheet, array $guideLines, $schools): array
    {
        $titleEndRow = $this->populateReferenceSheet($refSheet, $guideLines, true, false, true);
        $refSheet->setCellValue('D1', 'รายชื่อโรงเรียนในเครือข่าย');
        $refSheet->setCellValue('E1', 'รหัสโรงเรียน');
        $refSheet->getColumnDimension('D')->setWidth(42);
        $refSheet->getColumnDimension('E')->setWidth(18);

        $row = 2;
        foreach ($schools as $school) {
            $refSheet->setCellValue('D'.$row, $school->school_name);
            $refSheet->setCellValue('E'.$row, $school->school_code ?: '');
            $row++;
        }
        $schoolEndRow = $row - 1;

        return [$titleEndRow, $schoolEndRow];
    }

    /**
     * @param  array<int, string>  $guideLines
     * @param  \Illuminate\Support\Collection<int, School>  $schools
     * @param  \Illuminate\Support\Collection<int, Activities>  $activities
     * @return array{0:int, 1:int, 2:int}
     */
    private function populateAllReferenceSheet($refSheet, array $guideLines, $schools, $activities, bool $withParticipantTypes, bool $withJudgeRoles): array
    {
        $titleEndRow = $this->populateReferenceSheet($refSheet, $guideLines, $withParticipantTypes, $withJudgeRoles, false);

        $refSheet->setCellValue('D1', 'รายชื่อโรงเรียนในเครือข่าย');
        $refSheet->setCellValue('E1', 'รหัสโรงเรียน');
        $refSheet->setCellValue('G1', 'รายการแข่งขัน (ใช้เลือกใน Dropdown)');
        $refSheet->setCellValue('H1', 'รหัสรายการ');
        $refSheet->setCellValue('I1', 'กลุ่มสาระ');
        $refSheet->setCellValue('J1', 'นร.สูงสุด');
        $refSheet->setCellValue('K1', 'ครูสูงสุด');
        $refSheet->setCellValue('L1', 'ทีม/โรง');

        $refSheet->getStyle('G1:L1')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '0F766E']],
        ]);

        $schoolRow = 2;
        foreach ($schools as $school) {
            $refSheet->setCellValue('D'.$schoolRow, $school->school_name);
            $refSheet->setCellValue('E'.$schoolRow, $school->school_code ?: '');
            $schoolRow++;
        }
        $schoolEndRow = $schoolRow - 1;

        $actRow = 2;
        foreach ($activities as $act) {
            $refSheet->setCellValue('G'.$actRow, self::formatActivityLabel($act));
            $refSheet->setCellValue('H'.$actRow, (int) $act->id);
            $refSheet->setCellValue('I'.$actRow, optional($act->getactivitysubject)->subjectgroup_name ?: '');
            $refSheet->setCellValue('J'.$actRow, (int) $act->activity_studennumber);
            $refSheet->setCellValue('K'.$actRow, (int) $act->activity_teachernumber);
            $refSheet->setCellValue('L'.$actRow, (int) $act->activity_schoolteamnumber);
            $actRow++;
        }
        $activityEndRow = $actRow - 1;

        $refSheet->getColumnDimension('D')->setWidth(36);
        $refSheet->getColumnDimension('E')->setWidth(16);
        $refSheet->getColumnDimension('G')->setWidth(52);
        $refSheet->getColumnDimension('H')->setWidth(12);
        $refSheet->getColumnDimension('I')->setWidth(24);
        $refSheet->getColumnDimension('J')->setWidth(12);
        $refSheet->getColumnDimension('K')->setWidth(12);
        $refSheet->getColumnDimension('L')->setWidth(10);

        return [$titleEndRow, $schoolEndRow, $activityEndRow];
    }

    private function applyListValidation($sheet, string $col, int $startRow, int $endRow, string $formula): void
    {
        for ($r = $startRow; $r <= $endRow; $r++) {
            $validation = $sheet->getCell($col.$r)->getDataValidation();
            $validation->setType(DataValidation::TYPE_LIST);
            $validation->setErrorStyle(DataValidation::STYLE_INFORMATION);
            $validation->setAllowBlank(true);
            $validation->setShowInputMessage(true);
            $validation->setShowErrorMessage(true);
            $validation->setShowDropDown(true);
            $validation->setFormula1($formula);
        }
    }
}
