<?php

namespace App\Services;

use App\Activities;
use App\Jows_areas;
use App\School;
use App\addschools_areas;
use App\addstudents_areas;
use App\titles;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\IOFactory;

class NetworkExcelImportService
{
    public const TYPE_PARTICIPANTS = 'participants';

    public const TYPE_ACTIVITY_SCHOOLS = 'activity_schools';

    public const TYPE_ALL_PARTICIPANTS = 'all_participants';

    public const TYPE_JUDGES = 'judges';

    public const TYPE_ALL_JUDGES = 'all_judges';

    public const TYPE_STAFF = 'staff';

    public const MAX_ROWS = 3000;

    public const TOKEN_TTL_MINUTES = 15;

    /** @var array<string, string> */
    private const TITLE_ALIASES = [
        'ด.ช.' => 'เด็กชาย',
        'ดช.' => 'เด็กชาย',
        'ด.ช' => 'เด็กชาย',
        'ดช' => 'เด็กชาย',
        'ด.ญ.' => 'เด็กหญิง',
        'ดญ.' => 'เด็กหญิง',
        'ด.ญ' => 'เด็กหญิง',
        'ดญ' => 'เด็กหญิง',
        'น.ส.' => 'นางสาว',
        'นส.' => 'นางสาว',
        'น.ส' => 'นางสาว',
        'นส' => 'นางสาว',
        'ว่าที่ ร.ต.' => 'ว่าที่ร้อยตรี',
        'ว่าที่ร.ต.' => 'ว่าที่ร้อยตรี',
        'ว่าที่ รต.' => 'ว่าที่ร้อยตรี',
        'ว่าที่รต.' => 'ว่าที่ร้อยตรี',
        'ว่าที่ ร.ต.หญิง' => 'ว่าที่ร้อยตรีหญิง',
        'ว่าที่ร.ต.หญิง' => 'ว่าที่ร้อยตรีหญิง',
        'ว่าที่ ร.ต. หญิง' => 'ว่าที่ร้อยตรีหญิง',
        'นาย.' => 'นาย',
        'นาง.' => 'นาง',
    ];

    /** @return array<string, mixed> */
    public function previewParticipants(UploadedFile $file, addschools_areas $team, int $userId, bool $overwriteDuplicates = false): array
    {
        if (app(SchoolDataConfirmationService::class)->isConfirmed((int) $team->school_schoolgroup, (int) $team->school)) {
            throw ValidationException::withMessages(['file' => 'โรงเรียนนี้ยืนยันข้อมูลแล้ว กรุณายกเลิกการยืนยันในเมนู "ยืนยันข้อมูล" ก่อนจึงจะนำเข้าข้อมูลได้']);
        }

        $activity = Activities::findOrFail((int) $team->school_activity);
        if ((int) $activity->activity_status !== 0) {
            throw ValidationException::withMessages(['file' => 'รายการนี้ปิดรับสมัครหรือประกาศผลแล้ว ไม่สามารถนำเข้าข้อมูลได้']);
        }

        $rawRows = $this->readSpreadsheetRows($file, ['ประเภท', 'คำนำหน้า', 'ชื่อ', 'นามสกุล']);
        $titleIndex = $this->buildTitleIndex();

        $existing = addstudents_areas::where('school', $team->id)->get();
        $existingStudentCount = $existing->where('type', 0)->count();
        $existingTeacherCount = $existing->where('type', 1)->count();
        $existingKeys = [];
        foreach ($existing as $person) {
            $existingKeys[$this->personKey((int) $person->type, (string) $person->name, (string) $person->lastname)] = (int) $person->id;
        }

        $maxStudents = (int) $activity->activity_studennumber;
        $maxTeachers = (int) $activity->activity_teachernumber;

        $seenInFile = [];
        $newStudentCount = 0;
        $newTeacherCount = 0;
        $previewRows = [];
        $validPayloads = [];
        $updatePayloads = [];
        $summary = ['total' => 0, 'valid' => 0, 'update' => 0, 'duplicate' => 0, 'error' => 0, 'skipped_sample' => 0];

        foreach ($rawRows as $entry) {
            $rowNum = $entry['row'];
            $cells = $entry['cells'];
            if ($this->isSampleRow($cells)) {
                $summary['skipped_sample']++;
                continue;
            }
            $summary['total']++;

            $rawType = $cells[0] ?? '';
            $rawTitle = $cells[1] ?? '';
            $name = $cells[2] ?? '';
            $lastname = $cells[3] ?? '';

            $errors = [];
            $notes = [];

            $parsedType = $this->parseParticipantType($rawType);
            if ($parsedType === null) {
                $errors[] = 'ประเภทต้องระบุเป็น "นักเรียน" หรือ "ครู"';
            }

            [$titleId, $resolvedTitle, $titleNote] = $this->resolveTitle($rawTitle, $titleIndex);
            if ($titleId === null) {
                $errors[] = $rawTitle === ''
                    ? 'กรุณาระบุคำนำหน้า'
                    : "ไม่พบคำนำหน้า '{$rawTitle}' ในระบบ";
            } elseif ($titleNote !== null) {
                $notes[] = $titleNote;
            }

            if ($name === '') {
                $errors[] = 'กรุณาระบุชื่อ';
            } elseif (mb_strlen($name) > 150) {
                $errors[] = 'ชื่อยาวเกิน 150 ตัวอักษร';
            }

            if ($lastname === '') {
                $errors[] = 'กรุณาระบุนามสกุล';
            } elseif (mb_strlen($lastname) > 150) {
                $errors[] = 'นามสกุลยาวเกิน 150 ตัวอักษร';
            }

            $status = 'valid';
            if (! empty($errors)) {
                $status = 'error';
                $summary['error']++;
            } else {
                $key = $this->personKey($parsedType, $name, $lastname);
                if (isset($seenInFile[$key])) {
                    $status = 'duplicate';
                    $notes[] = "ซ้ำกับแถวที่ {$seenInFile[$key]} ในไฟล์เดียวกัน (จะข้ามอัตโนมัติ)";
                    $summary['duplicate']++;
                } elseif (isset($existingKeys[$key])) {
                    if ($overwriteDuplicates) {
                        $status = 'update';
                        $seenInFile[$key] = $rowNum;
                        $notes[] = 'พบรายชื่อเดิมในทีม (จะอัปเดตทับข้อมูลเดิม)';
                        $summary['update']++;
                        $updatePayloads[] = [
                            'id' => $existingKeys[$key],
                            'title' => $titleId,
                            'name' => $name,
                            'lastname' => $lastname,
                        ];
                    } else {
                        $status = 'duplicate';
                        $notes[] = 'มีรายชื่อนี้อยู่ในทีมแล้ว (จะข้ามอัตโนมัติ)';
                        $summary['duplicate']++;
                    }
                } else {
                    if ($parsedType === 0) {
                        if ($existingStudentCount + $newStudentCount + 1 > $maxStudents) {
                            $status = 'error';
                            $errors[] = "เกินเกณฑ์นักเรียนสูงสุด {$maxStudents} คน (มีเดิม {$existingStudentCount} + ใหม่ ".($newStudentCount + 1).')';
                            $summary['error']++;
                        } else {
                            $newStudentCount++;
                            $seenInFile[$key] = $rowNum;
                            $summary['valid']++;
                            $validPayloads[] = [
                                'type' => 0,
                                'title' => $titleId,
                                'name' => $name,
                                'lastname' => $lastname,
                            ];
                        }
                    } else {
                        if ($existingTeacherCount + $newTeacherCount + 1 > $maxTeachers) {
                            $status = 'error';
                            $errors[] = "เกินเกณฑ์ครูผู้ควบคุมสูงสุด {$maxTeachers} คน (มีเดิม {$existingTeacherCount} + ใหม่ ".($newTeacherCount + 1).')';
                            $summary['error']++;
                        } else {
                            $newTeacherCount++;
                            $seenInFile[$key] = $rowNum;
                            $summary['valid']++;
                            $validPayloads[] = [
                                'type' => 1,
                                'title' => $titleId,
                                'name' => $name,
                                'lastname' => $lastname,
                            ];
                        }
                    }
                }
            }

            $previewRows[] = [
                'row' => $rowNum,
                'status' => $status,
                'columns' => [
                    $parsedType === 0 ? 'นักเรียน' : ($parsedType === 1 ? 'ครูผู้ควบคุม' : $rawType),
                    $resolvedTitle ?: $rawTitle,
                    $name,
                    $lastname,
                ],
                'errors' => $errors,
                'notes' => $notes,
            ];
        }

        return $this->finalizePreview(
            self::TYPE_PARTICIPANTS,
            (int) $team->id,
            (int) $team->school_schoolgroup,
            $userId,
            $summary,
            $previewRows,
            [
                'team_id' => (int) $team->id,
                'activity_id' => (int) $activity->id,
                'rows' => $validPayloads,
                'updates' => $updatePayloads,
            ],
            [
                'existing_students' => $existingStudentCount,
                'existing_teachers' => $existingTeacherCount,
                'max_students' => $maxStudents,
                'max_teachers' => $maxTeachers,
            ]
        );
    }

    /** @return array<string, mixed> */
    public function previewActivitySchools(UploadedFile $file, Activities $activity, int $schoolgroupId, int $userId, bool $overwriteDuplicates = false): array
    {
        if ((int) $activity->activity_status !== 0) {
            throw ValidationException::withMessages(['file' => 'รายการนี้ปิดรับสมัครหรือประกาศผลแล้ว ไม่สามารถนำเข้าข้อมูลได้']);
        }

        $rawRows = $this->readSpreadsheetRows($file, ['โรงเรียน', 'ทีมที่', 'ประเภท', 'คำนำหน้า', 'ชื่อ', 'นามสกุล']);
        $titleIndex = $this->buildTitleIndex();
        $schoolIndex = $this->buildNetworkSchoolIndex($schoolgroupId);
        $confirmedSchoolsLookup = array_flip(app(SchoolDataConfirmationService::class)->confirmedSchoolIds($schoolgroupId));

        $maxStudents = (int) $activity->activity_studennumber;
        $maxTeachers = (int) $activity->activity_teachernumber;
        $maxTeamsPerSchool = max(1, (int) $activity->activity_schoolteamnumber);

        // โหลดทีมที่มีอยู่แล้วในรายการนี้ของเครือข่ายนี้ เรียงตาม id เพื่อให้ทีมที่ 1, 2, ... คงที่
        $existingTeamsBySchool = addschools_areas::where('school_activity', $activity->id)
            ->where('school_schoolgroup', $schoolgroupId)
            ->orderBy('id')
            ->get()
            ->groupBy('school');

        $existingTeamIds = $existingTeamsBySchool->flatten()->pluck('id')->all();
        $existingPeopleByTeam = empty($existingTeamIds)
            ? collect()
            : addstudents_areas::whereIn('school', $existingTeamIds)->get()->groupBy('school');

        // ติดตามสถานะสะสมต่อ (school_id, team_no)
        $teamTrackers = [];
        $previewRows = [];
        $validPayloads = [];
        $updatePayloads = [];
        $summary = ['total' => 0, 'valid' => 0, 'update' => 0, 'duplicate' => 0, 'error' => 0, 'skipped_sample' => 0];

        foreach ($rawRows as $entry) {
            $rowNum = $entry['row'];
            $cells = $entry['cells'];
            if ($this->isSampleRow($cells)) {
                $summary['skipped_sample']++;
                continue;
            }
            $summary['total']++;

            $rawSchool = $cells[0] ?? '';
            $rawTeamNo = $cells[1] ?? '';
            $rawType = $cells[2] ?? '';
            $rawTitle = $cells[3] ?? '';
            $name = $cells[4] ?? '';
            $lastname = $cells[5] ?? '';

            $errors = [];
            $notes = [];

            [$school, $schoolNote, $schoolError] = $this->resolveSchool($rawSchool, $schoolIndex);
            if ($schoolError !== null) {
                $errors[] = $schoolError;
            } else {
                if (isset($confirmedSchoolsLookup[(int) $school->id])) {
                    $errors[] = "โรงเรียน '{$school->school_name}' ยืนยันข้อมูลแล้ว กรุณายกเลิกการยืนยันก่อนนำเข้า";
                } elseif ($schoolNote !== null) {
                    $notes[] = $schoolNote;
                }
            }

            $teamNo = 1;
            if ($rawTeamNo !== '') {
                if (! ctype_digit($rawTeamNo) || (int) $rawTeamNo < 1) {
                    $errors[] = 'คอลัมน์ "ทีมที่" ต้องเป็นตัวเลขตั้งแต่ 1 ขึ้นไป';
                } else {
                    $teamNo = (int) $rawTeamNo;
                    if ($teamNo > $maxTeamsPerSchool) {
                        $errors[] = "จำนวนทีมต่อโรงเรียนต้องไม่เกิน {$maxTeamsPerSchool} ทีม";
                    }
                }
            }

            $parsedType = $this->parseParticipantType($rawType);
            if ($parsedType === null) {
                $errors[] = 'ประเภทต้องระบุเป็น "นักเรียน" หรือ "ครู"';
            }

            [$titleId, $resolvedTitle, $titleNote] = $this->resolveTitle($rawTitle, $titleIndex);
            if ($titleId === null) {
                $errors[] = $rawTitle === ''
                    ? 'กรุณาระบุคำนำหน้า'
                    : "ไม่พบคำนำหน้า '{$rawTitle}' ในระบบ";
            } elseif ($titleNote !== null) {
                $notes[] = $titleNote;
            }

            if ($name === '') {
                $errors[] = 'กรุณาระบุชื่อ';
            } elseif (mb_strlen($name) > 150) {
                $errors[] = 'ชื่อยาวเกิน 150 ตัวอักษร';
            }

            if ($lastname === '') {
                $errors[] = 'กรุณาระบุนามสกุล';
            } elseif (mb_strlen($lastname) > 150) {
                $errors[] = 'นามสกุลยาวเกิน 150 ตัวอักษร';
            }

            $status = 'valid';
            if (! empty($errors)) {
                $status = 'error';
                $summary['error']++;
            } else {
                $slotKey = $school->id.'#'.$teamNo;
                if (! isset($teamTrackers[$slotKey])) {
                    $schoolExistingTeams = $existingTeamsBySchool->get($school->id, collect())->values();
                    $matchedTeam = $schoolExistingTeams->get($teamNo - 1);
                    $people = $matchedTeam ? $existingPeopleByTeam->get($matchedTeam->id, collect()) : collect();

                    $existingKeys = [];
                    foreach ($people as $p) {
                        $existingKeys[$this->personKey((int) $p->type, (string) $p->name, (string) $p->lastname)] = (int) $p->id;
                    }

                    $teamTrackers[$slotKey] = [
                        'existing_team_id' => $matchedTeam?->id,
                        'existing_students' => $people->where('type', 0)->count(),
                        'existing_teachers' => $people->where('type', 1)->count(),
                        'new_students' => 0,
                        'new_teachers' => 0,
                        'existing_keys' => $existingKeys,
                        'seen_in_file' => [],
                    ];
                }

                $tracker = &$teamTrackers[$slotKey];
                $pKey = $this->personKey($parsedType, $name, $lastname);

                if (isset($tracker['seen_in_file'][$pKey])) {
                    $status = 'duplicate';
                    $notes[] = "ซ้ำกับแถวที่ {$tracker['seen_in_file'][$pKey]} ในไฟล์เดียวกัน (จะข้ามอัตโนมัติ)";
                    $summary['duplicate']++;
                } elseif (isset($tracker['existing_keys'][$pKey])) {
                    if ($overwriteDuplicates) {
                        $status = 'update';
                        $tracker['seen_in_file'][$pKey] = $rowNum;
                        $notes[] = 'พบรายชื่อเดิมในทีม (จะอัปเดตทับข้อมูลเดิม)';
                        $summary['update']++;
                        $updatePayloads[] = [
                            'id' => $tracker['existing_keys'][$pKey],
                            'title' => $titleId,
                            'name' => $name,
                            'lastname' => $lastname,
                        ];
                    } else {
                        $status = 'duplicate';
                        $notes[] = 'มีรายชื่อนี้อยู่ในทีมแล้ว (จะข้ามอัตโนมัติ)';
                        $summary['duplicate']++;
                    }
                } else {
                    if ($parsedType === 0) {
                        if ($tracker['existing_students'] + $tracker['new_students'] + 1 > $maxStudents) {
                            $status = 'error';
                            $errors[] = "โรงเรียนนี้ (ทีมที่ {$teamNo}) เกินเกณฑ์นักเรียนสูงสุด {$maxStudents} คน";
                            $summary['error']++;
                        } else {
                            $tracker['new_students']++;
                            $tracker['seen_in_file'][$pKey] = $rowNum;
                            if ($tracker['existing_team_id'] === null && $tracker['new_students'] + $tracker['new_teachers'] === 1) {
                                $notes[] = "จะสร้างทีมที่ {$teamNo} ให้อัตโนมัติ";
                            }
                            $summary['valid']++;
                            $validPayloads[] = [
                                'school_id' => (int) $school->id,
                                'team_no' => $teamNo,
                                'type' => 0,
                                'title' => $titleId,
                                'name' => $name,
                                'lastname' => $lastname,
                            ];
                        }
                    } else {
                        if ($tracker['existing_teachers'] + $tracker['new_teachers'] + 1 > $maxTeachers) {
                            $status = 'error';
                            $errors[] = "โรงเรียนนี้ (ทีมที่ {$teamNo}) เกินเกณฑ์ครูผู้ควบคุมสูงสุด {$maxTeachers} คน";
                            $summary['error']++;
                        } else {
                            $tracker['new_teachers']++;
                            $tracker['seen_in_file'][$pKey] = $rowNum;
                            if ($tracker['existing_team_id'] === null && $tracker['new_students'] + $tracker['new_teachers'] === 1) {
                                $notes[] = "จะสร้างทีมที่ {$teamNo} ให้อัตโนมัติ";
                            }
                            $summary['valid']++;
                            $validPayloads[] = [
                                'school_id' => (int) $school->id,
                                'team_no' => $teamNo,
                                'type' => 1,
                                'title' => $titleId,
                                'name' => $name,
                                'lastname' => $lastname,
                            ];
                        }
                    }
                }
                unset($tracker);
            }

            $previewRows[] = [
                'row' => $rowNum,
                'status' => $status,
                'columns' => [
                    $school ? $school->school_name : $rawSchool,
                    (string) $teamNo,
                    $parsedType === 0 ? 'นักเรียน' : ($parsedType === 1 ? 'ครูผู้ควบคุม' : $rawType),
                    $resolvedTitle ?: $rawTitle,
                    $name,
                    $lastname,
                ],
                'errors' => $errors,
                'notes' => $notes,
            ];
        }

        return $this->finalizePreview(
            self::TYPE_ACTIVITY_SCHOOLS,
            (int) $activity->id,
            $schoolgroupId,
            $userId,
            $summary,
            $previewRows,
            [
                'activity_id' => (int) $activity->id,
                'rows' => $validPayloads,
                'updates' => $updatePayloads,
            ],
            [
                'max_students' => $maxStudents,
                'max_teachers' => $maxTeachers,
                'max_teams_per_school' => $maxTeamsPerSchool,
            ]
        );
    }

    /**
     * ชุดที่ 1: นำเข้านักเรียนและครู (ทุกรายการแข่งขันพร้อมกัน)
     * - บัญชีเครือข่าย/แอดมิน ($onlySchoolId = null): นำเข้าได้ทุกโรงเรียนในเครือข่าย
     * - บัญชีโรงเรียน ($onlySchoolId = school_id): นำเข้าได้เฉพาะโรงเรียนของตัวเอง
     *
     * @return array<string, mixed>
     */
    public function previewAllParticipants(UploadedFile $file, int $schoolgroupId, int $userId, ?int $onlySchoolId = null, bool $overwriteDuplicates = false): array
    {
        $rawRows = $this->readSpreadsheetRows($file, ['รายการแข่งขัน', 'โรงเรียน', 'ทีมที่', 'ประเภท', 'คำนำหน้า', 'ชื่อ', 'นามสกุล']);
        $titleIndex = $this->buildTitleIndex();
        $schoolIndex = $this->buildNetworkSchoolIndex($schoolgroupId, $onlySchoolId);
        $activityIndex = $this->buildActivityIndex();
        $confirmedSchoolsLookup = array_flip(app(SchoolDataConfirmationService::class)->confirmedSchoolIds($schoolgroupId));

        // โหลดทีมและรายชื่อเดิมทั้งหมดของเครือข่ายนี้ในครั้งเดียว
        $existingTeamsQuery = addschools_areas::where('school_schoolgroup', $schoolgroupId)->orderBy('id');
        if ($onlySchoolId !== null) {
            $existingTeamsQuery->where('school', $onlySchoolId);
        }
        $existingTeams = $existingTeamsQuery->get();
        $existingTeamsByActSchool = $existingTeams->groupBy(fn ($t) => $t->school_activity.'#'.$t->school);

        $existingTeamIds = $existingTeams->pluck('id')->all();
        $existingPeopleByTeam = empty($existingTeamIds)
            ? collect()
            : addstudents_areas::whereIn('school', $existingTeamIds)->get()->groupBy('school');

        $teamTrackers = [];
        $previewRows = [];
        $validPayloads = [];
        $updatePayloads = [];
        $summary = ['total' => 0, 'valid' => 0, 'update' => 0, 'duplicate' => 0, 'error' => 0, 'skipped_sample' => 0];

        foreach ($rawRows as $entry) {
            $rowNum = $entry['row'];
            $cells = $entry['cells'];
            if ($this->isSampleRow($cells)) {
                $summary['skipped_sample']++;
                continue;
            }
            $summary['total']++;

            $rawActivity = $cells[0] ?? '';
            $rawSchool = $cells[1] ?? '';
            $rawTeamNo = $cells[2] ?? '';
            $rawType = $cells[3] ?? '';
            $rawTitle = $cells[4] ?? '';
            $name = $cells[5] ?? '';
            $lastname = $cells[6] ?? '';

            $errors = [];
            $notes = [];

            [$activity, $actNote, $actError] = $this->resolveActivity($rawActivity, $activityIndex);
            if ($actError !== null) {
                $errors[] = $actError;
            } else {
                if ((int) $activity->activity_status !== 0) {
                    $errors[] = "รายการ '{$activity->activity_name}' ปิดรับสมัครหรือประกาศผลแล้ว";
                } elseif ($actNote !== null) {
                    $notes[] = $actNote;
                }
            }

            [$school, $schoolNote, $schoolError] = $this->resolveSchool($rawSchool, $schoolIndex, $onlySchoolId !== null);
            if ($schoolError !== null) {
                $errors[] = $schoolError;
            } else {
                if (isset($confirmedSchoolsLookup[(int) $school->id])) {
                    $errors[] = "โรงเรียน '{$school->school_name}' ยืนยันข้อมูลแล้ว กรุณายกเลิกการยืนยันก่อนนำเข้า";
                } elseif ($schoolNote !== null) {
                    $notes[] = $schoolNote;
                }
            }

            $maxTeamsPerSchool = $activity ? max(1, (int) $activity->activity_schoolteamnumber) : 1;
            $teamNo = 1;
            if ($rawTeamNo !== '') {
                if (! ctype_digit($rawTeamNo) || (int) $rawTeamNo < 1) {
                    $errors[] = 'คอลัมน์ "ทีมที่" ต้องเป็นตัวเลขตั้งแต่ 1 ขึ้นไป';
                } else {
                    $teamNo = (int) $rawTeamNo;
                    if ($activity && $teamNo > $maxTeamsPerSchool) {
                        $errors[] = "รายการนี้ส่งได้ไม่เกิน {$maxTeamsPerSchool} ทีมต่อโรงเรียน";
                    }
                }
            }

            $parsedType = $this->parseParticipantType($rawType);
            if ($parsedType === null) {
                $errors[] = 'ประเภทต้องระบุเป็น "นักเรียน" หรือ "ครู"';
            }

            [$titleId, $resolvedTitle, $titleNote] = $this->resolveTitle($rawTitle, $titleIndex);
            if ($titleId === null) {
                $errors[] = $rawTitle === ''
                    ? 'กรุณาระบุคำนำหน้า'
                    : "ไม่พบคำนำหน้า '{$rawTitle}' ในระบบ";
            } elseif ($titleNote !== null) {
                $notes[] = $titleNote;
            }

            if ($name === '') {
                $errors[] = 'กรุณาระบุชื่อ';
            } elseif (mb_strlen($name) > 150) {
                $errors[] = 'ชื่อยาวเกิน 150 ตัวอักษร';
            }

            if ($lastname === '') {
                $errors[] = 'กรุณาระบุนามสกุล';
            } elseif (mb_strlen($lastname) > 150) {
                $errors[] = 'นามสกุลยาวเกิน 150 ตัวอักษร';
            }

            $status = 'valid';
            if (! empty($errors)) {
                $status = 'error';
                $summary['error']++;
            } else {
                $slotKey = $activity->id.'#'.$school->id.'#'.$teamNo;
                if (! isset($teamTrackers[$slotKey])) {
                    $schoolExistingTeams = $existingTeamsByActSchool->get($activity->id.'#'.$school->id, collect())->values();
                    $matchedTeam = $schoolExistingTeams->get($teamNo - 1);
                    $people = $matchedTeam ? $existingPeopleByTeam->get($matchedTeam->id, collect()) : collect();

                    $existingKeys = [];
                    foreach ($people as $p) {
                        $existingKeys[$this->personKey((int) $p->type, (string) $p->name, (string) $p->lastname)] = (int) $p->id;
                    }

                    $teamTrackers[$slotKey] = [
                        'existing_team_id' => $matchedTeam?->id,
                        'existing_students' => $people->where('type', 0)->count(),
                        'existing_teachers' => $people->where('type', 1)->count(),
                        'new_students' => 0,
                        'new_teachers' => 0,
                        'existing_keys' => $existingKeys,
                        'seen_in_file' => [],
                    ];
                }

                $tracker = &$teamTrackers[$slotKey];
                $pKey = $this->personKey($parsedType, $name, $lastname);
                $maxStudents = (int) $activity->activity_studennumber;
                $maxTeachers = (int) $activity->activity_teachernumber;

                if (isset($tracker['seen_in_file'][$pKey])) {
                    $status = 'duplicate';
                    $notes[] = "ซ้ำกับแถวที่ {$tracker['seen_in_file'][$pKey]} ในไฟล์เดียวกัน (จะข้ามอัตโนมัติ)";
                    $summary['duplicate']++;
                } elseif (isset($tracker['existing_keys'][$pKey])) {
                    if ($overwriteDuplicates) {
                        $status = 'update';
                        $tracker['seen_in_file'][$pKey] = $rowNum;
                        $notes[] = 'พบรายชื่อเดิมในทีมของรายการนี้ (จะอัปเดตทับข้อมูลเดิม)';
                        $summary['update']++;
                        $updatePayloads[] = [
                            'id' => $tracker['existing_keys'][$pKey],
                            'title' => $titleId,
                            'name' => $name,
                            'lastname' => $lastname,
                        ];
                    } else {
                        $status = 'duplicate';
                        $notes[] = 'มีรายชื่อนี้อยู่ในทีมของรายการนี้แล้ว (จะข้ามอัตโนมัติ)';
                        $summary['duplicate']++;
                    }
                } else {
                    if ($parsedType === 0) {
                        if ($tracker['existing_students'] + $tracker['new_students'] + 1 > $maxStudents) {
                            $status = 'error';
                            $errors[] = "เกินเกณฑ์นักเรียนสูงสุด {$maxStudents} คน (ทีมที่ {$teamNo})";
                            $summary['error']++;
                        } else {
                            $tracker['new_students']++;
                            $tracker['seen_in_file'][$pKey] = $rowNum;
                            if ($tracker['existing_team_id'] === null && $tracker['new_students'] + $tracker['new_teachers'] === 1) {
                                $notes[] = "จะสร้างทีมที่ {$teamNo} ให้อัตโนมัติ";
                            }
                            $summary['valid']++;
                            $validPayloads[] = [
                                'activity_id' => (int) $activity->id,
                                'school_id' => (int) $school->id,
                                'team_no' => $teamNo,
                                'type' => 0,
                                'title' => $titleId,
                                'name' => $name,
                                'lastname' => $lastname,
                            ];
                        }
                    } else {
                        if ($tracker['existing_teachers'] + $tracker['new_teachers'] + 1 > $maxTeachers) {
                            $status = 'error';
                            $errors[] = "เกินเกณฑ์ครูผู้ควบคุมสูงสุด {$maxTeachers} คน (ทีมที่ {$teamNo})";
                            $summary['error']++;
                        } else {
                            $tracker['new_teachers']++;
                            $tracker['seen_in_file'][$pKey] = $rowNum;
                            if ($tracker['existing_team_id'] === null && $tracker['new_students'] + $tracker['new_teachers'] === 1) {
                                $notes[] = "จะสร้างทีมที่ {$teamNo} ให้อัตโนมัติ";
                            }
                            $summary['valid']++;
                            $validPayloads[] = [
                                'activity_id' => (int) $activity->id,
                                'school_id' => (int) $school->id,
                                'team_no' => $teamNo,
                                'type' => 1,
                                'title' => $titleId,
                                'name' => $name,
                                'lastname' => $lastname,
                            ];
                        }
                    }
                }
                unset($tracker);
            }

            $previewRows[] = [
                'row' => $rowNum,
                'status' => $status,
                'columns' => [
                    $activity ? ExcelTemplateService::formatActivityLabel($activity) : $rawActivity,
                    $school ? $school->school_name : $rawSchool,
                    (string) $teamNo,
                    $parsedType === 0 ? 'นักเรียน' : ($parsedType === 1 ? 'ครูผู้ควบคุม' : $rawType),
                    $resolvedTitle ?: $rawTitle,
                    $name,
                    $lastname,
                ],
                'errors' => $errors,
                'notes' => $notes,
            ];
        }

        return $this->finalizePreview(
            self::TYPE_ALL_PARTICIPANTS,
            $onlySchoolId ?? $schoolgroupId,
            $schoolgroupId,
            $userId,
            $summary,
            $previewRows,
            [
                'only_school_id' => $onlySchoolId,
                'rows' => $validPayloads,
                'updates' => $updatePayloads,
            ]
        );
    }

    /**
     * ชุดที่ 2: นำเข้ากรรมการตัดสิน (ทุกรายการแข่งขันพร้อมกัน)
     *
     * @return array<string, mixed>
     */
    public function previewAllJudges(UploadedFile $file, int $schoolgroupId, int $userId, bool $overwriteDuplicates = false): array
    {
        $rawRows = $this->readSpreadsheetRows($file, ['รายการแข่งขัน', 'หน้าที่/ตำแหน่ง', 'คำนำหน้า', 'ชื่อ', 'นามสกุล']);
        $titleIndex = $this->buildTitleIndex();
        $activityIndex = $this->buildActivityIndex();

        $existing = Jows_areas::where('jow_area', $schoolgroupId)
            ->where('jow_type', 0)
            ->where('jow_activity', '>', 0)
            ->get();

        $existingKeys = [];
        foreach ($existing as $j) {
            $existingKeys[$j->jow_activity.'|'.$this->judgeKey((string) $j->jow_name, (string) $j->jow_lastname)] = (int) $j->id;
        }

        $seenInFile = [];
        $previewRows = [];
        $validPayloads = [];
        $updatePayloads = [];
        $summary = ['total' => 0, 'valid' => 0, 'update' => 0, 'duplicate' => 0, 'error' => 0, 'skipped_sample' => 0];

        foreach ($rawRows as $entry) {
            $rowNum = $entry['row'];
            $cells = $entry['cells'];
            if ($this->isSampleRow($cells)) {
                $summary['skipped_sample']++;
                continue;
            }
            $summary['total']++;

            $rawActivity = $cells[0] ?? '';
            $role = $cells[1] ?? '';
            $rawTitle = $cells[2] ?? '';
            $name = $cells[3] ?? '';
            $lastname = $cells[4] ?? '';

            $errors = [];
            $notes = [];

            [$activity, $actNote, $actError] = $this->resolveActivity($rawActivity, $activityIndex);
            if ($actError !== null) {
                $errors[] = $actError;
            } elseif ($actNote !== null) {
                $notes[] = $actNote;
            }

            if (! in_array($role, ExcelTemplateService::JUDGE_ROLES, true)) {
                $errors[] = 'หน้าที่/ตำแหน่งต้องเป็น "ประธานกรรมการ", "กรรมการ" หรือ "กรรมการและเลขานุการ"';
            }

            [$titleId, $resolvedTitle, $titleNote] = $this->resolveTitle($rawTitle, $titleIndex);
            if ($titleId === null) {
                $errors[] = $rawTitle === ''
                    ? 'กรุณาระบุคำนำหน้า'
                    : "ไม่พบคำนำหน้า '{$rawTitle}' ในระบบ";
            } elseif ($titleNote !== null) {
                $notes[] = $titleNote;
            }

            if ($name === '') {
                $errors[] = 'กรุณาระบุชื่อ';
            } elseif (mb_strlen($name) > 150) {
                $errors[] = 'ชื่อยาวเกิน 150 ตัวอักษร';
            }

            if ($lastname === '') {
                $errors[] = 'กรุณาระบุนามสกุล';
            } elseif (mb_strlen($lastname) > 150) {
                $errors[] = 'นามสกุลยาวเกิน 150 ตัวอักษร';
            }

            $status = 'valid';
            if (! empty($errors)) {
                $status = 'error';
                $summary['error']++;
            } else {
                $key = $activity->id.'|'.$this->judgeKey($name, $lastname);
                if (isset($seenInFile[$key])) {
                    $status = 'duplicate';
                    $notes[] = "ซ้ำกับแถวที่ {$seenInFile[$key]} ในไฟล์เดียวกัน (จะข้ามอัตโนมัติ)";
                    $summary['duplicate']++;
                } elseif (isset($existingKeys[$key])) {
                    if ($overwriteDuplicates) {
                        $status = 'update';
                        $seenInFile[$key] = $rowNum;
                        $notes[] = 'พบรายชื่อกรรมการเดิมในรายการนี้ (จะอัปเดตทับคำนำหน้า/ตำแหน่ง)';
                        $summary['update']++;
                        $updatePayloads[] = [
                            'id' => $existingKeys[$key],
                            'jowclass' => $role,
                            'jow_title' => $titleId,
                            'jow_name' => $name,
                            'jow_lastname' => $lastname,
                        ];
                    } else {
                        $status = 'duplicate';
                        $notes[] = 'มีรายชื่อกรรมการท่านนี้อยู่ในรายการนี้แล้ว (จะข้ามอัตโนมัติ)';
                        $summary['duplicate']++;
                    }
                } else {
                    $seenInFile[$key] = $rowNum;
                    $summary['valid']++;
                    $validPayloads[] = [
                        'jow_activity' => (int) $activity->id,
                        'jowclass' => $role,
                        'jow_title' => $titleId,
                        'jow_name' => $name,
                        'jow_lastname' => $lastname,
                    ];
                }
            }

            $previewRows[] = [
                'row' => $rowNum,
                'status' => $status,
                'columns' => [
                    $activity ? ExcelTemplateService::formatActivityLabel($activity) : $rawActivity,
                    $role,
                    $resolvedTitle ?: $rawTitle,
                    $name,
                    $lastname,
                ],
                'errors' => $errors,
                'notes' => $notes,
            ];
        }

        return $this->finalizePreview(
            self::TYPE_ALL_JUDGES,
            $schoolgroupId,
            $schoolgroupId,
            $userId,
            $summary,
            $previewRows,
            [
                'rows' => $validPayloads,
                'updates' => $updatePayloads,
            ]
        );
    }

    /** @return array<string, mixed> */
    public function previewJudges(UploadedFile $file, Activities $activity, int $schoolgroupId, int $userId, bool $overwriteDuplicates = false): array
    {
        $rawRows = $this->readSpreadsheetRows($file, ['หน้าที่/ตำแหน่ง', 'คำนำหน้า', 'ชื่อ', 'นามสกุล']);
        $titleIndex = $this->buildTitleIndex();

        $existing = Jows_areas::where('jow_activity', $activity->id)
            ->where('jow_area', $schoolgroupId)
            ->where('jow_type', 0)
            ->get();

        $existingKeys = [];
        foreach ($existing as $j) {
            $existingKeys[$this->judgeKey((string) $j->jow_name, (string) $j->jow_lastname)] = (int) $j->id;
        }

        $seenInFile = [];
        $previewRows = [];
        $validPayloads = [];
        $updatePayloads = [];
        $summary = ['total' => 0, 'valid' => 0, 'update' => 0, 'duplicate' => 0, 'error' => 0, 'skipped_sample' => 0];

        foreach ($rawRows as $entry) {
            $rowNum = $entry['row'];
            $cells = $entry['cells'];
            if ($this->isSampleRow($cells)) {
                $summary['skipped_sample']++;
                continue;
            }
            $summary['total']++;

            $role = $cells[0] ?? '';
            $rawTitle = $cells[1] ?? '';
            $name = $cells[2] ?? '';
            $lastname = $cells[3] ?? '';

            $errors = [];
            $notes = [];

            if (! in_array($role, ExcelTemplateService::JUDGE_ROLES, true)) {
                $errors[] = 'หน้าที่/ตำแหน่งต้องเป็น "ประธานกรรมการ", "กรรมการ" หรือ "กรรมการและเลขานุการ"';
            }

            [$titleId, $resolvedTitle, $titleNote] = $this->resolveTitle($rawTitle, $titleIndex);
            if ($titleId === null) {
                $errors[] = $rawTitle === ''
                    ? 'กรุณาระบุคำนำหน้า'
                    : "ไม่พบคำนำหน้า '{$rawTitle}' ในระบบ";
            } elseif ($titleNote !== null) {
                $notes[] = $titleNote;
            }

            if ($name === '') {
                $errors[] = 'กรุณาระบุชื่อ';
            } elseif (mb_strlen($name) > 150) {
                $errors[] = 'ชื่อยาวเกิน 150 ตัวอักษร';
            }

            if ($lastname === '') {
                $errors[] = 'กรุณาระบุนามสกุล';
            } elseif (mb_strlen($lastname) > 150) {
                $errors[] = 'นามสกุลยาวเกิน 150 ตัวอักษร';
            }

            $status = 'valid';
            if (! empty($errors)) {
                $status = 'error';
                $summary['error']++;
            } else {
                $key = $this->judgeKey($name, $lastname);
                if (isset($seenInFile[$key])) {
                    $status = 'duplicate';
                    $notes[] = "ซ้ำกับแถวที่ {$seenInFile[$key]} ในไฟล์เดียวกัน (จะข้ามอัตโนมัติ)";
                    $summary['duplicate']++;
                } elseif (isset($existingKeys[$key])) {
                    if ($overwriteDuplicates) {
                        $status = 'update';
                        $seenInFile[$key] = $rowNum;
                        $notes[] = 'พบรายชื่อกรรมการเดิมในรายการ (จะอัปเดตทับคำนำหน้า/ตำแหน่ง)';
                        $summary['update']++;
                        $updatePayloads[] = [
                            'id' => $existingKeys[$key],
                            'jowclass' => $role,
                            'jow_title' => $titleId,
                            'jow_name' => $name,
                            'jow_lastname' => $lastname,
                        ];
                    } else {
                        $status = 'duplicate';
                        $notes[] = 'มีรายชื่อกรรมการท่านนี้อยู่ในรายการแล้ว (จะข้ามอัตโนมัติ)';
                        $summary['duplicate']++;
                    }
                } else {
                    $seenInFile[$key] = $rowNum;
                    $summary['valid']++;
                    $validPayloads[] = [
                        'jowclass' => $role,
                        'jow_title' => $titleId,
                        'jow_name' => $name,
                        'jow_lastname' => $lastname,
                    ];
                }
            }

            $previewRows[] = [
                'row' => $rowNum,
                'status' => $status,
                'columns' => [
                    $role,
                    $resolvedTitle ?: $rawTitle,
                    $name,
                    $lastname,
                ],
                'errors' => $errors,
                'notes' => $notes,
            ];
        }

        return $this->finalizePreview(
            self::TYPE_JUDGES,
            (int) $activity->id,
            $schoolgroupId,
            $userId,
            $summary,
            $previewRows,
            [
                'activity_id' => (int) $activity->id,
                'rows' => $validPayloads,
                'updates' => $updatePayloads,
            ]
        );
    }

    /** @return array<string, mixed> */
    public function previewStaff(UploadedFile $file, int $schoolgroupId, int $userId, bool $overwriteDuplicates = false): array
    {
        $rawRows = $this->readSpreadsheetRows($file, ['คำนำหน้า', 'ชื่อ', 'นามสกุล']);
        $titleIndex = $this->buildTitleIndex();

        $existing = Jows_areas::where('jow_type', 1)
            ->where('jow_area', $schoolgroupId)
            ->get();

        $existingKeys = [];
        foreach ($existing as $j) {
            $existingKeys[$this->judgeKey((string) $j->jow_name, (string) $j->jow_lastname)] = (int) $j->id;
        }

        $seenInFile = [];
        $previewRows = [];
        $validPayloads = [];
        $updatePayloads = [];
        $summary = ['total' => 0, 'valid' => 0, 'update' => 0, 'duplicate' => 0, 'error' => 0, 'skipped_sample' => 0];

        foreach ($rawRows as $entry) {
            $rowNum = $entry['row'];
            $cells = $entry['cells'];
            if ($this->isSampleRow($cells)) {
                $summary['skipped_sample']++;
                continue;
            }
            $summary['total']++;

            $rawTitle = $cells[0] ?? '';
            $name = $cells[1] ?? '';
            $lastname = $cells[2] ?? '';

            $errors = [];
            $notes = [];

            [$titleId, $resolvedTitle, $titleNote] = $this->resolveTitle($rawTitle, $titleIndex);
            if ($titleId === null) {
                $errors[] = $rawTitle === ''
                    ? 'กรุณาระบุคำนำหน้า'
                    : "ไม่พบคำนำหน้า '{$rawTitle}' ในระบบ";
            } elseif ($titleNote !== null) {
                $notes[] = $titleNote;
            }

            if ($name === '') {
                $errors[] = 'กรุณาระบุชื่อ';
            } elseif (mb_strlen($name) > 150) {
                $errors[] = 'ชื่อยาวเกิน 150 ตัวอักษร';
            }

            if ($lastname === '') {
                $errors[] = 'กรุณาระบุนามสกุล';
            } elseif (mb_strlen($lastname) > 150) {
                $errors[] = 'นามสกุลยาวเกิน 150 ตัวอักษร';
            }

            $status = 'valid';
            if (! empty($errors)) {
                $status = 'error';
                $summary['error']++;
            } else {
                $key = $this->judgeKey($name, $lastname);
                if (isset($seenInFile[$key])) {
                    $status = 'duplicate';
                    $notes[] = "ซ้ำกับแถวที่ {$seenInFile[$key]} ในไฟล์เดียวกัน (จะข้ามอัตโนมัติ)";
                    $summary['duplicate']++;
                } elseif (isset($existingKeys[$key])) {
                    if ($overwriteDuplicates) {
                        $status = 'update';
                        $seenInFile[$key] = $rowNum;
                        $notes[] = 'พบรายชื่อกรรมการดำเนินงานเดิม (จะอัปเดตทับข้อมูลเดิม)';
                        $summary['update']++;
                        $updatePayloads[] = [
                            'id' => $existingKeys[$key],
                            'jow_title' => $titleId,
                            'jow_name' => $name,
                            'jow_lastname' => $lastname,
                        ];
                    } else {
                        $status = 'duplicate';
                        $notes[] = 'มีรายชื่อกรรมการดำเนินงานท่านนี้อยู่แล้ว (จะข้ามอัตโนมัติ)';
                        $summary['duplicate']++;
                    }
                } else {
                    $seenInFile[$key] = $rowNum;
                    $summary['valid']++;
                    $validPayloads[] = [
                        'jow_title' => $titleId,
                        'jow_name' => $name,
                        'jow_lastname' => $lastname,
                    ];
                }
            }

            $previewRows[] = [
                'row' => $rowNum,
                'status' => $status,
                'columns' => [
                    $resolvedTitle ?: $rawTitle,
                    $name,
                    $lastname,
                ],
                'errors' => $errors,
                'notes' => $notes,
            ];
        }

        return $this->finalizePreview(
            self::TYPE_STAFF,
            $schoolgroupId,
            $schoolgroupId,
            $userId,
            $summary,
            $previewRows,
            [
                'rows' => $validPayloads,
                'updates' => $updatePayloads,
            ]
        );
    }

    /** @return array{inserted:int, updated:int, created_teams:int, skipped_duplicates:int} */
    public function commit(
        string $token,
        string $expectedType,
        int $expectedTargetId,
        int $schoolgroupId,
        int $userId,
        string $ip,
    ): array {
        $cacheKey = $this->cacheKey($token);
        $cached = Cache::pull($cacheKey);

        if (! is_array($cached)) {
            throw ValidationException::withMessages(['import_token' => 'เซสชันการตรวจสอบหมดอายุหรือถูกใช้งานไปแล้ว กรุณาอัปโหลดไฟล์ตรวจสอบใหม่อีกครั้ง']);
        }

        if (
            ($cached['user_id'] ?? null) !== $userId
            || ($cached['event_id'] ?? null) !== active_event_id()
            || ($cached['schoolgroup_id'] ?? null) !== $schoolgroupId
            || ($cached['type'] ?? null) !== $expectedType
            || ($cached['target_id'] ?? null) !== $expectedTargetId
        ) {
            throw ValidationException::withMessages(['import_token' => 'โทเคนการนำเข้าไม่ตรงกับสิทธิ์หรือรายการปัจจุบัน']);
        }

        $payload = $cached['payload'] ?? [];
        $rows = $payload['rows'] ?? [];
        $updates = $payload['updates'] ?? [];
        $skippedDuplicates = (int) ($cached['summary']['duplicate'] ?? 0);

        if (empty($rows) && empty($updates)) {
            throw ValidationException::withMessages(['import_token' => 'ไม่มีรายการที่พร้อมนำเข้าหรืออัปเดต']);
        }

        $result = DB::transaction(function () use ($expectedType, $payload, $rows, $updates, $schoolgroupId): array {
            $inserted = 0;
            $updated = 0;
            $createdTeams = 0;

            if ($expectedType === self::TYPE_PARTICIPANTS) {
                $team = addschools_areas::where('school_schoolgroup', $schoolgroupId)
                    ->lockForUpdate()
                    ->findOrFail((int) $payload['team_id']);
                if (app(SchoolDataConfirmationService::class)->isConfirmed((int) $team->school_schoolgroup, (int) $team->school)) {
                    throw ValidationException::withMessages(['file' => 'โรงเรียนนี้ยืนยันข้อมูลแล้ว กรุณายกเลิกการยืนยันข้อมูลก่อนนำเข้า']);
                }
                $activity = Activities::findOrFail((int) $team->school_activity);

                if ((int) $activity->activity_status !== 0) {
                    throw ValidationException::withMessages(['file' => 'รายการนี้ปิดรับสมัครหรือประกาศผลแล้ว']);
                }

                if (! empty($rows)) {
                    $curStudents = addstudents_areas::where('school', $team->id)->where('type', 0)->count();
                    $curTeachers = addstudents_areas::where('school', $team->id)->where('type', 1)->count();
                    $addStudents = collect($rows)->where('type', 0)->count();
                    $addTeachers = collect($rows)->where('type', 1)->count();

                    if ($curStudents + $addStudents > (int) $activity->activity_studennumber) {
                        throw ValidationException::withMessages(['file' => 'จำนวนนักเรียนรวมเกินเกณฑ์ที่กำหนด กรุณาตรวจสอบไฟล์ใหม่']);
                    }
                    if ($curTeachers + $addTeachers > (int) $activity->activity_teachernumber) {
                        throw ValidationException::withMessages(['file' => 'จำนวนครูผู้ควบคุมรวมเกินเกณฑ์ที่กำหนด กรุณาตรวจสอบไฟล์ใหม่']);
                    }

                    foreach ($rows as $r) {
                        $person = new addstudents_areas;
                        $person->title = $r['title'];
                        $person->name = $r['name'];
                        $person->lastname = $r['lastname'];
                        $person->activity = $activity->id;
                        $person->school = $team->id;
                        $person->type = $r['type'];
                        $person->schoolgroup = $team->school_schoolgroup;
                        $person->save();
                        $inserted++;
                    }
                }

                foreach ($updates as $u) {
                    $person = addstudents_areas::where('school', $team->id)
                        ->whereKey((int) $u['id'])
                        ->first();
                    if ($person) {
                        $person->title = $u['title'];
                        $person->name = $u['name'];
                        $person->lastname = $u['lastname'];
                        $person->save();
                        $updated++;
                    }
                }
            } elseif ($expectedType === self::TYPE_ACTIVITY_SCHOOLS) {
                $activity = Activities::findOrFail((int) $payload['activity_id']);
                if ((int) $activity->activity_status !== 0) {
                    throw ValidationException::withMessages(['file' => 'รายการนี้ปิดรับสมัครหรือประกาศผลแล้ว']);
                }

                $allowedSchoolIds = School::participating()->inNetwork($schoolgroupId)->pluck('id')->map(fn ($v) => (int) $v)->all();
                $allowedLookup = array_flip($allowedSchoolIds);
                $confirmedLookup = array_flip(app(SchoolDataConfirmationService::class)->confirmedSchoolIds($schoolgroupId));

                $grouped = collect($rows)->groupBy(fn ($r) => $r['school_id'].'#'.$r['team_no']);
                $maxStudents = (int) $activity->activity_studennumber;
                $maxTeachers = (int) $activity->activity_teachernumber;
                $maxTeamsPerSchool = max(1, (int) $activity->activity_schoolteamnumber);

                foreach ($grouped as $slotRows) {
                    $schoolId = (int) $slotRows[0]['school_id'];
                    $teamNo = (int) $slotRows[0]['team_no'];

                    if (! isset($allowedLookup[$schoolId])) {
                        throw ValidationException::withMessages(['file' => 'พบโรงเรียนที่ไม่อยู่ในเครือข่ายหรือถูกปิดเข้าร่วมในครั้งนี้']);
                    }
                    if (isset($confirmedLookup[$schoolId])) {
                        throw ValidationException::withMessages(['file' => 'พบโรงเรียนที่ยืนยันข้อมูลแล้ว กรุณายกเลิกการยืนยันก่อนนำเข้า']);
                    }

                    $existingTeams = addschools_areas::where('school_activity', $activity->id)
                        ->where('school_schoolgroup', $schoolgroupId)
                        ->where('school', $schoolId)
                        ->orderBy('id')
                        ->lockForUpdate()
                        ->get()
                        ->values();

                    $team = $existingTeams->get($teamNo - 1);
                    if (! $team) {
                        if ($existingTeams->count() >= $maxTeamsPerSchool) {
                            throw ValidationException::withMessages(['file' => 'จำนวนทีมต่อโรงเรียนเกินที่เกณฑ์กำหนด กรุณาตรวจสอบไฟล์ใหม่']);
                        }
                        $team = new addschools_areas;
                        $team->school_schoolgroup = $schoolgroupId;
                        $team->school_name = $schoolId;
                        $team->school = $schoolId;
                        $team->school_activity = $activity->id;
                        $team->save();
                        $createdTeams++;
                    }

                    $curStudents = addstudents_areas::where('school', $team->id)->where('type', 0)->count();
                    $curTeachers = addstudents_areas::where('school', $team->id)->where('type', 1)->count();
                    $addStudents = $slotRows->where('type', 0)->count();
                    $addTeachers = $slotRows->where('type', 1)->count();

                    if ($curStudents + $addStudents > $maxStudents || $curTeachers + $addTeachers > $maxTeachers) {
                        throw ValidationException::withMessages(['file' => 'จำนวนผู้เข้าร่วมของบางโรงเรียนเกินเกณฑ์ที่กำหนด กรุณาตรวจสอบไฟล์ใหม่']);
                    }

                    foreach ($slotRows as $r) {
                        $person = new addstudents_areas;
                        $person->title = $r['title'];
                        $person->name = $r['name'];
                        $person->lastname = $r['lastname'];
                        $person->activity = $activity->id;
                        $person->school = $team->id;
                        $person->type = $r['type'];
                        $person->schoolgroup = $schoolgroupId;
                        $person->save();
                        $inserted++;
                    }
                }

                foreach ($updates as $u) {
                    $person = addstudents_areas::where('activity', $activity->id)
                        ->where('schoolgroup', $schoolgroupId)
                        ->whereKey((int) $u['id'])
                        ->first();
                    if ($person) {
                        $team = addschools_areas::find((int) $person->school);
                        if ($team && isset($confirmedLookup[(int) $team->school])) {
                            throw ValidationException::withMessages(['file' => 'พบโรงเรียนที่ยืนยันข้อมูลแล้ว กรุณายกเลิกการยืนยันก่อนนำเข้า']);
                        }
                        $person->title = $u['title'];
                        $person->name = $u['name'];
                        $person->lastname = $u['lastname'];
                        $person->save();
                        $updated++;
                    }
                }
            } elseif ($expectedType === self::TYPE_ALL_PARTICIPANTS) {
                $onlySchoolId = $payload['only_school_id'] ?? null;
                $allowedQuery = School::participating()->inNetwork($schoolgroupId);
                if ($onlySchoolId !== null) {
                    $allowedQuery->whereKey((int) $onlySchoolId);
                }
                $allowedLookup = array_flip($allowedQuery->pluck('id')->map(fn ($v) => (int) $v)->all());
                $confirmedLookup = array_flip(app(SchoolDataConfirmationService::class)->confirmedSchoolIds($schoolgroupId));

                if (! empty($rows)) {
                    $activityIds = collect($rows)->pluck('activity_id')->unique()->all();
                    $activitiesMap = Activities::whereIn('id', $activityIds)->get()->keyBy('id');

                    $grouped = collect($rows)->groupBy(fn ($r) => $r['activity_id'].'#'.$r['school_id'].'#'.$r['team_no']);

                    foreach ($grouped as $slotRows) {
                        $activityId = (int) $slotRows[0]['activity_id'];
                        $schoolId = (int) $slotRows[0]['school_id'];
                        $teamNo = (int) $slotRows[0]['team_no'];

                        $activity = $activitiesMap->get($activityId);
                        if (! $activity || (int) $activity->activity_status !== 0) {
                            throw ValidationException::withMessages(['file' => 'พบบางรายการแข่งขันถูกปิดรับสมัครหรือประกาศผลแล้ว กรุณาตรวจสอบไฟล์ใหม่']);
                        }
                        if (! isset($allowedLookup[$schoolId])) {
                            throw ValidationException::withMessages(['file' => 'พบโรงเรียนที่ไม่มีสิทธิ์นำเข้าในครั้งนี้']);
                        }
                        if (isset($confirmedLookup[$schoolId])) {
                            throw ValidationException::withMessages(['file' => 'พบโรงเรียนที่ยืนยันข้อมูลแล้ว กรุณายกเลิกการยืนยันก่อนนำเข้า']);
                        }

                        $maxStudents = (int) $activity->activity_studennumber;
                        $maxTeachers = (int) $activity->activity_teachernumber;
                        $maxTeamsPerSchool = max(1, (int) $activity->activity_schoolteamnumber);

                        $existingTeams = addschools_areas::where('school_activity', $activity->id)
                            ->where('school_schoolgroup', $schoolgroupId)
                            ->where('school', $schoolId)
                            ->orderBy('id')
                            ->lockForUpdate()
                            ->get()
                            ->values();

                        $team = $existingTeams->get($teamNo - 1);
                        if (! $team) {
                            if ($existingTeams->count() >= $maxTeamsPerSchool) {
                                throw ValidationException::withMessages(['file' => 'จำนวนทีมต่อโรงเรียนของบางรายการเกินเกณฑ์กำหนด กรุณาตรวจสอบไฟล์ใหม่']);
                            }
                            $team = new addschools_areas;
                            $team->school_schoolgroup = $schoolgroupId;
                            $team->school_name = $schoolId;
                            $team->school = $schoolId;
                            $team->school_activity = $activity->id;
                            $team->save();
                            $createdTeams++;
                        }

                        $curStudents = addstudents_areas::where('school', $team->id)->where('type', 0)->count();
                        $curTeachers = addstudents_areas::where('school', $team->id)->where('type', 1)->count();
                        $addStudents = $slotRows->where('type', 0)->count();
                        $addTeachers = $slotRows->where('type', 1)->count();

                        if ($curStudents + $addStudents > $maxStudents || $curTeachers + $addTeachers > $maxTeachers) {
                            throw ValidationException::withMessages(['file' => 'จำนวนผู้เข้าร่วมของบางทีมเกินเกณฑ์ที่กำหนด กรุณาตรวจสอบไฟล์ใหม่']);
                        }

                        foreach ($slotRows as $r) {
                            $person = new addstudents_areas;
                            $person->title = $r['title'];
                            $person->name = $r['name'];
                            $person->lastname = $r['lastname'];
                            $person->activity = $activity->id;
                            $person->school = $team->id;
                            $person->type = $r['type'];
                            $person->schoolgroup = $schoolgroupId;
                            $person->save();
                            $inserted++;
                        }
                    }
                }

                if (! empty($updates)) {
                    $updateIds = collect($updates)->pluck('id')->map(fn ($v) => (int) $v)->unique()->all();
                    $updatePersons = addstudents_areas::where('schoolgroup', $schoolgroupId)
                        ->whereIn('id', $updateIds)
                        ->get()
                        ->keyBy('id');

                    $updateActIds = $updatePersons->pluck('activity')->unique()->all();
                    $updateActivitiesMap = empty($updateActIds)
                        ? collect()
                        : Activities::whereIn('id', $updateActIds)->get()->keyBy('id');

                    $updateTeamIds = $updatePersons->pluck('school')->unique()->all();
                    $updateTeamsMap = empty($updateTeamIds)
                        ? collect()
                        : addschools_areas::where('school_schoolgroup', $schoolgroupId)
                            ->whereIn('id', $updateTeamIds)
                            ->get()
                            ->keyBy('id');

                    foreach ($updates as $u) {
                        $person = $updatePersons->get((int) $u['id']);
                        if (! $person) {
                            continue;
                        }
                        $act = $updateActivitiesMap->get((int) $person->activity);
                        if (! $act || (int) $act->activity_status !== 0) {
                            throw ValidationException::withMessages(['file' => 'พบบางรายการแข่งขันถูกปิดรับสมัครหรือประกาศผลแล้ว กรุณาตรวจสอบไฟล์ใหม่']);
                        }
                        $team = $updateTeamsMap->get((int) $person->school);
                        if (! $team || ! isset($allowedLookup[(int) $team->school])) {
                            throw ValidationException::withMessages(['file' => 'พบโรงเรียนที่ไม่มีสิทธิ์นำเข้าในครั้งนี้']);
                        }
                        if (isset($confirmedLookup[(int) $team->school])) {
                            throw ValidationException::withMessages(['file' => 'พบโรงเรียนที่ยืนยันข้อมูลแล้ว กรุณายกเลิกการยืนยันก่อนนำเข้า']);
                        }

                        $person->title = $u['title'];
                        $person->name = $u['name'];
                        $person->lastname = $u['lastname'];
                        $person->save();
                        $updated++;
                    }
                }
            } elseif ($expectedType === self::TYPE_ALL_JUDGES) {
                if (! empty($rows)) {
                    $activityIds = collect($rows)->pluck('jow_activity')->unique()->all();
                    $validActivityIds = array_flip(Activities::whereIn('id', $activityIds)->pluck('id')->map(fn ($v) => (int) $v)->all());

                    foreach ($rows as $r) {
                        $actId = (int) $r['jow_activity'];
                        if (! isset($validActivityIds[$actId])) {
                            throw ValidationException::withMessages(['file' => 'ไม่พบบางรายการแข่งขันในครั้งการแข่งขันนี้']);
                        }
                        $jow = new Jows_areas;
                        $jow->jow_title = $r['jow_title'];
                        $jow->jow_name = $r['jow_name'];
                        $jow->jow_lastname = $r['jow_lastname'];
                        $jow->jow_activity = $actId;
                        $jow->jow_type = 0;
                        $jow->jowclass = $r['jowclass'];
                        $jow->jow_area = $schoolgroupId;
                        $jow->save();
                        $inserted++;
                    }
                }

                foreach ($updates as $u) {
                    $jow = Jows_areas::where('jow_area', $schoolgroupId)
                        ->where('jow_type', 0)
                        ->whereKey((int) $u['id'])
                        ->first();
                    if ($jow) {
                        $jow->jowclass = $u['jowclass'];
                        $jow->jow_title = $u['jow_title'];
                        $jow->jow_name = $u['jow_name'];
                        $jow->jow_lastname = $u['jow_lastname'];
                        $jow->save();
                        $updated++;
                    }
                }
            } elseif ($expectedType === self::TYPE_JUDGES) {
                $activity = Activities::findOrFail((int) $payload['activity_id']);
                foreach ($rows as $r) {
                    $jow = new Jows_areas;
                    $jow->jow_title = $r['jow_title'];
                    $jow->jow_name = $r['jow_name'];
                    $jow->jow_lastname = $r['jow_lastname'];
                    $jow->jow_activity = $activity->id;
                    $jow->jow_type = 0;
                    $jow->jowclass = $r['jowclass'];
                    $jow->jow_area = $schoolgroupId;
                    $jow->save();
                    $inserted++;
                }

                foreach ($updates as $u) {
                    $jow = Jows_areas::where('jow_area', $schoolgroupId)
                        ->where('jow_activity', $activity->id)
                        ->where('jow_type', 0)
                        ->whereKey((int) $u['id'])
                        ->first();
                    if ($jow) {
                        $jow->jowclass = $u['jowclass'];
                        $jow->jow_title = $u['jow_title'];
                        $jow->jow_name = $u['jow_name'];
                        $jow->jow_lastname = $u['jow_lastname'];
                        $jow->save();
                        $updated++;
                    }
                }
            } elseif ($expectedType === self::TYPE_STAFF) {
                foreach ($rows as $r) {
                    $jow = new Jows_areas;
                    $jow->jow_title = $r['jow_title'];
                    $jow->jow_name = $r['jow_name'];
                    $jow->jow_lastname = $r['jow_lastname'];
                    $jow->jow_branch = $schoolgroupId;
                    $jow->jow_type = 1;
                    $jow->jow_area = $schoolgroupId;
                    $jow->save();
                    $inserted++;
                }

                foreach ($updates as $u) {
                    $jow = Jows_areas::where('jow_area', $schoolgroupId)
                        ->where('jow_type', 1)
                        ->whereKey((int) $u['id'])
                        ->first();
                    if ($jow) {
                        $jow->jow_title = $u['jow_title'];
                        $jow->jow_name = $u['jow_name'];
                        $jow->jow_lastname = $u['jow_lastname'];
                        $jow->save();
                        $updated++;
                    }
                }
            }

            return [
                'inserted' => $inserted,
                'updated' => $updated,
                'created_teams' => $createdTeams,
            ];
        });

        Log::notice('Network Excel import committed', [
            'user_id' => $userId,
            'ip' => $ip,
            'type' => $expectedType,
            'target_id' => $expectedTargetId,
            'schoolgroup_id' => $schoolgroupId,
            'inserted' => $result['inserted'],
            'updated' => $result['updated'],
            'created_teams' => $result['created_teams'],
            'skipped_duplicates' => $skippedDuplicates,
        ]);

        return [
            'inserted' => $result['inserted'],
            'updated' => $result['updated'],
            'created_teams' => $result['created_teams'],
            'skipped_duplicates' => $skippedDuplicates,
        ];
    }

    /**
     * @param  array<int, string>  $expectedHeaders
     * @return array<int, array{row:int, cells:array<int, string>}>
     */
    private function readSpreadsheetRows(UploadedFile $file, array $expectedHeaders): array
    {
        try {
            $spreadsheet = IOFactory::load($file->getRealPath());
        } catch (\Throwable $e) {
            throw ValidationException::withMessages(['file' => 'ไม่สามารถอ่านไฟล์ Excel ได้ กรุณาตรวจสอบว่าไฟล์ไม่เสียหายและเป็น .xlsx, .xls หรือ .csv']);
        }

        $sheet = $spreadsheet->getSheetByName('ข้อมูลนำเข้า') ?: $spreadsheet->getSheet(0);
        $highestRow = $sheet->getHighestDataRow();
        $colCount = count($expectedHeaders);

        // ตรวจหัวตารางแถวที่ 1
        $actualHeaders = [];
        for ($c = 1; $c <= $colCount; $c++) {
            $colLetter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($c);
            $actualHeaders[] = $this->cleanCell($sheet->getCell($colLetter.'1')->getFormattedValue());
        }

        foreach ($expectedHeaders as $idx => $expected) {
            if (($actualHeaders[$idx] ?? '') !== $expected) {
                throw ValidationException::withMessages([
                    'file' => "รูปแบบหัวตารางไม่ตรงกับแม่แบบ (คอลัมน์ที่ ".($idx + 1)." ควรเป็น '{$expected}' แต่พบ '".($actualHeaders[$idx] ?? '')."') กรุณาดาวน์โหลดไฟล์แม่แบบจากหน้านี้",
                ]);
            }
        }

        $rows = [];
        for ($r = 2; $r <= $highestRow; $r++) {
            $cells = [];
            $hasAnyValue = false;
            for ($c = 1; $c <= $colCount; $c++) {
                $colLetter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($c);
                $val = $this->cleanCell($sheet->getCell($colLetter.$r)->getFormattedValue());
                if ($val !== '') {
                    $hasAnyValue = true;
                }
                $cells[] = $val;
            }
            if (! $hasAnyValue) {
                continue;
            }
            $rows[] = ['row' => $r, 'cells' => $cells];
            if (count($rows) > self::MAX_ROWS) {
                throw ValidationException::withMessages(['file' => 'จำนวนข้อมูลเกิน '.self::MAX_ROWS.' แถวต่อครั้ง กรุณาแบ่งไฟล์นำเข้า']);
            }
        }

        return $rows;
    }

    /** @param array<int, string> $cells */
    private function isSampleRow(array $cells): bool
    {
        foreach ($cells as $c) {
            if (str_contains($c, '[ตัวอย่าง]')) {
                return true;
            }
        }

        return false;
    }

    private function cleanCell($value): string
    {
        $str = (string) ($value ?? '');
        $str = preg_replace('/[\x{200B}-\x{200D}\x{FEFF}]/u', '', $str) ?? $str;
        $str = preg_replace('/\s+/u', ' ', trim($str)) ?? trim($str);

        return $str;
    }

    private function parseParticipantType(string $raw): ?int
    {
        $v = mb_strtolower($raw);

        return match ($v) {
            'นักเรียน', 'นร.', 'นร', 'student', '0' => 0,
            'ครู', 'ครูผู้ควบคุม', 'ครูผู้ฝึกสอน', 'teacher', '1' => 1,
            default => null,
        };
    }

    /** @return array{exact: array<string, array{id:int, title:string}>} */
    private function buildTitleIndex(): array
    {
        $exact = [];
        foreach (titles::all() as $t) {
            $label = trim((string) $t->title);
            $exact[mb_strtolower($label)] = ['id' => (int) $t->title_id, 'title' => $label];
        }

        return ['exact' => $exact];
    }

    /**
     * @param  array{exact: array<string, array{id:int, title:string}>}  $index
     * @return array{0:?int, 1:?string, 2:?string}
     */
    private function resolveTitle(string $raw, array $index): array
    {
        if ($raw === '') {
            return [null, null, null];
        }

        $lower = mb_strtolower($raw);
        if (isset($index['exact'][$lower])) {
            return [$index['exact'][$lower]['id'], $index['exact'][$lower]['title'], null];
        }

        $mapped = self::TITLE_ALIASES[$raw] ?? self::TITLE_ALIASES[$lower] ?? null;
        if ($mapped !== null) {
            $mappedLower = mb_strtolower($mapped);
            if (isset($index['exact'][$mappedLower])) {
                return [
                    $index['exact'][$mappedLower]['id'],
                    $index['exact'][$mappedLower]['title'],
                    "แปลงคำนำหน้า '{$raw}' → '{$mapped}'",
                ];
            }
        }

        return [null, null, null];
    }

    /** @return array{byCode: array<string, School>, byExact: array<string, School>, byNorm: array<string, array<int, School>>} */
    private function buildNetworkSchoolIndex(int $schoolgroupId, ?int $onlySchoolId = null): array
    {
        $query = School::participating()->inNetwork($schoolgroupId);
        if ($onlySchoolId !== null) {
            $query->whereKey($onlySchoolId);
        }
        $schools = $query->get();
        $byCode = [];
        $byExact = [];
        $byNorm = [];

        foreach ($schools as $school) {
            $code = trim((string) ($school->school_code ?? ''));
            if ($code !== '') {
                $byCode[$code] = $school;
            }
            $exactKey = mb_strtolower($this->cleanCell($school->school_name));
            $byExact[$exactKey] = $school;

            $normKey = $this->normalizeSchoolName($school->school_name);
            $byNorm[$normKey][] = $school;
        }

        return ['byCode' => $byCode, 'byExact' => $byExact, 'byNorm' => $byNorm];
    }

    /** @return array{byId: array<int, Activities>, byLabel: array<string, Activities>, byName: array<string, array<int, Activities>>} */
    private function buildActivityIndex(): array
    {
        $activities = Activities::with('getclass')->get();
        $byId = [];
        $byLabel = [];
        $byName = [];

        foreach ($activities as $act) {
            $byId[(int) $act->id] = $act;
            $labelKey = mb_strtolower($this->cleanCell(ExcelTemplateService::formatActivityLabel($act)));
            $byLabel[$labelKey] = $act;

            $nameKey = mb_strtolower($this->cleanCell((string) $act->activity_name));
            $byName[$nameKey][] = $act;

            $className = optional($act->getclass)->class_name;
            if ($className) {
                $withClassKey = mb_strtolower($this->cleanCell($act->activity_name.' ('.$className.')'));
                $byLabel[$withClassKey] = $act;
            }
        }

        return ['byId' => $byId, 'byLabel' => $byLabel, 'byName' => $byName];
    }

    /**
     * @param  array{byId: array<int, Activities>, byLabel: array<string, Activities>, byName: array<string, array<int, Activities>>}  $index
     * @return array{0:?Activities, 1:?string, 2:?string}
     */
    private function resolveActivity(string $raw, array $index): array
    {
        if ($raw === '') {
            return [null, null, 'กรุณาระบุรหัสรายการหรือชื่อรายการแข่งขัน'];
        }

        // 1. รูปแบบ Dropdown: "[339] ชื่อรายการ (ป.1-ป.3)"
        if (preg_match('/^\[(\d+)\]/', $raw, $m)) {
            $id = (int) $m[1];
            if (isset($index['byId'][$id])) {
                return [$index['byId'][$id], null, null];
            }

            return [null, null, "ไม่พบรหัสรายการแข่งขัน [{$id}] ในครั้งการแข่งขันนี้"];
        }

        // 2. กรอกเป็นรหัสตัวเลขล้วน เช่น "339"
        if (ctype_digit($raw)) {
            $id = (int) $raw;
            if (isset($index['byId'][$id])) {
                $act = $index['byId'][$id];

                return [$act, 'จับคู่รหัสรายการ → '.ExcelTemplateService::formatActivityLabel($act), null];
            }

            return [null, null, "ไม่พบรหัสรายการแข่งขัน '{$raw}' ในครั้งการแข่งขันนี้"];
        }

        // 3. ชื่อรายการพร้อมระดับชั้น หรือป้ายเต็ม
        $lower = mb_strtolower($raw);
        if (isset($index['byLabel'][$lower])) {
            return [$index['byLabel'][$lower], null, null];
        }

        // 4. ชื่อรายการอย่างเดียว (อนุญาตเฉพาะกรณีไม่ซ้ำกับระดับชั้นอื่น)
        $matches = $index['byName'][$lower] ?? [];
        if (count($matches) === 1) {
            return [$matches[0], null, null];
        }
        if (count($matches) > 1) {
            $examples = collect($matches)->take(3)->map(fn ($a) => ExcelTemplateService::formatActivityLabel($a))->implode(', ');

            return [null, null, "ชื่อรายการ '{$raw}' มีหลายระดับชั้น กรุณาระบุรหัสหรือเลือกจาก Dropdown เช่น {$examples}"];
        }

        return [null, null, "ไม่พบรายการแข่งขัน '{$raw}' ในครั้งการแข่งขันนี้"];
    }

    private function normalizeSchoolName(string $name): string
    {
        $s = $this->cleanCell($name);
        $s = preg_replace('/^(โรงเรียน|รร\.|ร\.ร\.)\s*/u', '', $s) ?? $s;
        $s = preg_replace('/\s+/u', '', $s) ?? $s;

        return mb_strtolower($s);
    }

    /**
     * @param  array{byCode: array<string, School>, byExact: array<string, School>, byNorm: array<string, array<int, School>>}  $index
     * @return array{0:?School, 1:?string, 2:?string}
     */
    private function resolveSchool(string $raw, array $index, bool $isSingleSchoolUser = false): array
    {
        if ($raw === '') {
            return [null, null, 'กรุณาระบุชื่อโรงเรียนหรือรหัสโรงเรียน'];
        }

        if (isset($index['byCode'][$raw])) {
            $s = $index['byCode'][$raw];

            return [$s, "จับคู่จากรหัสโรงเรียน → {$s->school_name}", null];
        }

        $exactKey = mb_strtolower($raw);
        if (isset($index['byExact'][$exactKey])) {
            return [$index['byExact'][$exactKey], null, null];
        }

        $normKey = $this->normalizeSchoolName($raw);
        $matches = $index['byNorm'][$normKey] ?? [];
        if (count($matches) === 1) {
            return [$matches[0], "จับคู่โรงเรียน → {$matches[0]->school_name}", null];
        }
        if (count($matches) > 1) {
            return [null, null, "ชื่อโรงเรียน '{$raw}' ตรงกับหลายโรงเรียนในเครือข่าย กรุณาระบุชื่อเต็มหรือรหัสโรงเรียน"];
        }

        return [null, null, $isSingleSchoolUser
            ? "บัญชีโรงเรียนสามารถนำเข้าได้เฉพาะโรงเรียนของคุณเท่านั้น (ไม่ตรงกับ '{$raw}')"
            : "ไม่พบโรงเรียน '{$raw}' ในเครือข่ายของคุณ (หรือโรงเรียนนี้ไม่ได้เข้าร่วมในครั้งนี้)"];
    }

    private function personKey(int $type, string $name, string $lastname): string
    {
        return $type.'|'.mb_strtolower($this->cleanCell($name)).'|'.mb_strtolower($this->cleanCell($lastname));
    }

    private function judgeKey(string $name, string $lastname): string
    {
        return mb_strtolower($this->cleanCell($name)).'|'.mb_strtolower($this->cleanCell($lastname));
    }

    /**
     * @param  array<string, int>  $summary
     * @param  array<int, array<string, mixed>>  $previewRows
     * @param  array<string, mixed>  $payload
     * @param  array<string, mixed>  $meta
     * @return array<string, mixed>
     */
    private function finalizePreview(
        string $type,
        int $targetId,
        int $schoolgroupId,
        int $userId,
        array $summary,
        array $previewRows,
        array $payload,
        array $meta = [],
    ): array {
        // กติกาแบบ A: ต้องไม่มี error เลย และต้องมีรายการ valid หรือ update >= 1 จึงจะอนุญาตให้ยืนยัน
        $canCommit = $summary['error'] === 0 && ($summary['valid'] + ($summary['update'] ?? 0)) > 0;
        $token = null;

        if ($canCommit) {
            $token = (string) Str::uuid();
            Cache::put($this->cacheKey($token), [
                'user_id' => $userId,
                'event_id' => active_event_id(),
                'schoolgroup_id' => $schoolgroupId,
                'type' => $type,
                'target_id' => $targetId,
                'summary' => $summary,
                'payload' => $payload,
            ], now()->addMinutes(self::TOKEN_TTL_MINUTES));
        }

        return [
            'can_commit' => $canCommit,
            'import_token' => $token,
            'summary' => $summary,
            'meta' => $meta,
            'rows' => $previewRows,
        ];
    }

    private function cacheKey(string $token): string
    {
        return 'excel_import:'.$token;
    }
}
