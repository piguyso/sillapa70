<?php

namespace App\Services;

use App\Activities;
use App\School;
use App\SchoolDataConfirmation;
use App\SchoolDataConfirmationLog;
use App\Schoolgroup;
use App\User;
use App\addschools_areas;
use App\addstudents_areas;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class SchoolDataConfirmationService
{
    private static ?bool $tablesReady = null;

    private const THAI_MONTHS = [
        1 => 'ม.ค.', 2 => 'ก.พ.', 3 => 'มี.ค.', 4 => 'เม.ย.',
        5 => 'พ.ค.', 6 => 'มิ.ย.', 7 => 'ก.ค.', 8 => 'ส.ค.',
        9 => 'ก.ย.', 10 => 'ต.ค.', 11 => 'พ.ย.', 12 => 'ธ.ค.',
    ];

    public static function tablesReady(): bool
    {
        return self::$tablesReady ??= Schema::hasTable('school_data_confirmations')
            && Schema::hasTable('school_data_confirmation_logs');
    }

    public static function formatThaiDateTime(?Carbon $dt): string
    {
        if (! $dt) {
            return '-';
        }
        $local = $dt->copy()->timezone('Asia/Bangkok');
        $month = self::THAI_MONTHS[(int) $local->month] ?? '';
        $beYear = (int) $local->year + 543;

        return $local->day.' '.$month.' '.$beYear.' เวลา '.$local->format('H:i').' น.';
    }

    /** ตรวจว่าโรงเรียนนี้ยืนยันข้อมูลในเครือข่ายและครั้งการแข่งขันปัจจุบันแล้วหรือไม่ */
    public function isConfirmed(int $schoolgroupId, int $schoolId, ?int $eventId = null): bool
    {
        $eventId ??= active_event_id();
        if (! $eventId || ! self::tablesReady()) {
            return false;
        }

        return SchoolDataConfirmation::where('event_id', $eventId)
            ->where('schoolgroup_id', $schoolgroupId)
            ->where('school_id', $schoolId)
            ->where('status', SchoolDataConfirmation::STATUS_CONFIRMED)
            ->exists();
    }

    /** รายชื่อ school_id ที่ยืนยันแล้วในเครือข่าย */
    /** @return array<int, int> */
    public function confirmedSchoolIds(int $schoolgroupId, ?int $eventId = null): array
    {
        $eventId ??= active_event_id();
        if (! $eventId || ! self::tablesReady()) {
            return [];
        }

        return SchoolDataConfirmation::where('event_id', $eventId)
            ->where('schoolgroup_id', $schoolgroupId)
            ->where('status', SchoolDataConfirmation::STATUS_CONFIRMED)
            ->pluck('school_id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /** ตรวจว่าโรงเรียนได้รับอนุญาตให้แก้ไข/ยืนยันข้อมูลในช่วงเวลานี้หรือไม่ (อ้างอิงสิทธิ์จากแอดมินเครือข่าย) */
    public function canSchoolEditOrConfirm(User $user): bool
    {
        if ((int) $user->position !== 0) {
            return false;
        }

        return app(CompetitionAccessService::class)->blockingRule($user, 'network') === null;
    }

    /** ดึงรายการแข่งขันและรายชื่อนักเรียน/ครูทั้งหมดของโรงเรียนในเครือข่าย สำหรับให้ ผอ. ตรวจสอบ */
    public function schoolReviewData(int $schoolgroupId, int $schoolId, ?int $eventId = null): array
    {
        $eventId ??= active_event_id();

        $school = School::findOrFail($schoolId);
        $schoolgroup = Schoolgroup::findOrFail($schoolgroupId);

        $teams = addschools_areas::with([
            'getactivityname.getactivitysubject',
            'getactivityname.getclass',
            'getstudentname.getstudenttitle',
        ])
            ->where('school_schoolgroup', $schoolgroupId)
            ->where('school', $schoolId)
            ->orderBy('school_activity')
            ->orderBy('id')
            ->get();

        // นับลำดับทีมภายในแต่ละกิจกรรมของโรงเรียน
        $teamOrderCounter = [];
        $items = [];
        $totalStudents = 0;
        $totalTeachers = 0;
        $emptyTeams = 0;
        $uniqueActivityIds = [];
        $topN = TransferReadinessService::representativeCount($eventId);

        foreach ($teams as $team) {
            $actId = (int) $team->school_activity;
            $uniqueActivityIds[$actId] = true;
            $teamOrderCounter[$actId] = ($teamOrderCounter[$actId] ?? 0) + 1;
            $teamNo = $teamOrderCounter[$actId];

            $activity = $team->getactivityname;
            $subjectName = optional(optional($activity)->getactivitysubject)->subject_name ?? 'ไม่ระบุกลุ่มสาระ';
            $className = optional(optional($activity)->getclass)->class_name ?? '';
            $activityName = $activity ? (string) $activity->activity_name : 'รายการแข่งขัน ID '.$actId;

            $students = [];
            $teachers = [];
            foreach ($team->getstudentname as $person) {
                $titleLabel = trim((string) optional($person->getstudenttitle)->title);
                $fullName = trim(($titleLabel !== '' ? $titleLabel : '').$person->name.' '.$person->lastname);
                if ((int) $person->type === 0) {
                    $students[] = $fullName;
                } else {
                    $teachers[] = $fullName;
                }
            }

            $totalStudents += count($students);
            $totalTeachers += count($teachers);
            $isEmpty = empty($students) && empty($teachers);
            if ($isEmpty) {
                $emptyTeams++;
            }

            $actStatus = (int) $team->activity_status;
            $score = (float) ($team->student_score ?? 0);
            $rank = (int) ($team->activity_rank ?? 0);
            $resultAnnounced = in_array($actStatus, TransferReadinessService::ANNOUNCED_STATUSES, true);
            $scoreText = null;
            $isRepresentative = false;

            if (! $resultAnnounced) {
                $resultLabel = 'รอประกาศ';
                $resultBadge = 'pending';
            } elseif ($actStatus === 98) {
                $resultLabel = 'งดมอบเกียรติบัตร (ไม่มีการแข่งขัน)';
                $resultBadge = 'no_contest';
                $isRepresentative = true;
            } elseif ($actStatus === 99) {
                $resultLabel = 'เข้าร่วม (ไม่มีการแข่งขัน)';
                $resultBadge = 'no_contest';
                $isRepresentative = true;
            } elseif ($score > 0) {
                [$medal, $rankLabel] = CertificateText::award($team);
                $resultLabel = trim($medal.' '.$rankLabel);
                $scoreText = rtrim(rtrim(number_format($score, 2, '.', ''), '0'), '.');
                $isRepresentative = ($rank >= 1 && $rank <= $topN);
                $resultBadge = match (true) {
                    $score >= 80 => 'gold',
                    $score >= 70 => 'silver',
                    $score >= 60 => 'bronze',
                    default => 'participated',
                };
            } else {
                $resultLabel = 'ไม่เข้าร่วม';
                $resultBadge = 'absent';
            }

            $items[] = [
                'team_id' => (int) $team->id,
                'activity_id' => $actId,
                'subject_name' => $subjectName,
                'activity_name' => $activityName,
                'class_name' => $className,
                'team_no' => $teamNo,
                'students' => $students,
                'teachers' => $teachers,
                'students_count' => count($students),
                'teachers_count' => count($teachers),
                'is_empty' => $isEmpty,
                'result_announced' => $resultAnnounced,
                'result_label' => $resultLabel,
                'result_badge' => $resultBadge,
                'score_text' => $scoreText,
                'rank' => ($actStatus === 1 && $rank > 0) ? $rank : null,
                'is_representative' => $isRepresentative,
            ];
        }

        usort($items, function (array $a, array $b) {
            return [$a['subject_name'], $a['activity_name'], $a['class_name'], $a['team_no']]
                <=> [$b['subject_name'], $b['activity_name'], $b['class_name'], $b['team_no']];
        });

        $confirmation = null;
        $logs = collect();
        if ($eventId && self::tablesReady()) {
            $confirmation = SchoolDataConfirmation::with(['confirmedBy', 'cancelledBy'])
                ->where('event_id', $eventId)
                ->where('schoolgroup_id', $schoolgroupId)
                ->where('school_id', $schoolId)
                ->first();

            if ($confirmation) {
                $logs = SchoolDataConfirmationLog::where('confirmation_id', $confirmation->id)
                    ->orderByDesc('created_at')
                    ->orderByDesc('id')
                    ->get();
            }
        }

        // เครือข่ายทั้งหมดที่โรงเรียนนี้สังกัด (สำหรับโรงเรียนขยายโอกาส)
        $schoolNetworks = $school->schoolgroups()->orderBy('schoolgroup_name')->get();

        return [
            'school' => $school,
            'schoolgroup' => $schoolgroup,
            'school_networks' => $schoolNetworks,
            'confirmation' => $confirmation,
            'is_confirmed' => $confirmation?->isConfirmed() ?? false,
            'logs' => $logs,
            'items' => $items,
            'summary' => [
                'activities_count' => count($uniqueActivityIds),
                'teams_count' => count($items),
                'students_count' => $totalStudents,
                'teachers_count' => $totalTeachers,
                'empty_teams_count' => $emptyTeams,
            ],
        ];
    }

    /** บันทึกการยืนยันข้อมูลโดย ผอ. (ใช้บัญชีโรงเรียน) พร้อมเก็บ Log ถาวร */
    public function confirm(
        User $actor,
        int $schoolgroupId,
        int $schoolId,
        string $directorName,
        string $ip,
        string $userAgent
    ): SchoolDataConfirmation {
        $eventId = active_event_id();
        if (! $eventId) {
            throw ValidationException::withMessages(['director_name' => 'ไม่พบรหัสครั้งการแข่งขันที่เปิดใช้งาน']);
        }

        $directorName = trim(preg_replace('/\s+/u', ' ', $directorName) ?? $directorName);
        if (mb_strlen($directorName) < 3) {
            throw ValidationException::withMessages(['director_name' => 'กรุณาระบุชื่อ-นามสกุลผู้อำนวยการสถานศึกษาให้ครบถ้วน']);
        }

        $school = School::participating()->inNetwork($schoolgroupId)->whereKey($schoolId)->first();
        if (! $school) {
            throw ValidationException::withMessages(['director_name' => 'โรงเรียนนี้ไม่ได้เข้าร่วมการแข่งขันในเครือข่ายปัจจุบัน']);
        }

        $review = $this->schoolReviewData($schoolgroupId, $schoolId, $eventId);
        if ($review['summary']['teams_count'] <= 0) {
            throw ValidationException::withMessages(['director_name' => 'ยังไม่มีรายการแข่งขันที่ลงทะเบียนในเครือข่ายนี้ จึงยังไม่สามารถยืนยันข้อมูลได้']);
        }

        $snapshotPayload = [
            'activities_count' => $review['summary']['activities_count'],
            'teams_count' => $review['summary']['teams_count'],
            'students_count' => $review['summary']['students_count'],
            'teachers_count' => $review['summary']['teachers_count'],
            'empty_teams_count' => $review['summary']['empty_teams_count'],
            'activities' => array_map(fn ($item) => [
                'activity_id' => $item['activity_id'],
                'activity_name' => $item['activity_name'],
                'class_name' => $item['class_name'],
                'team_no' => $item['team_no'],
                'students' => $item['students'],
                'teachers' => $item['teachers'],
            ], $review['items']),
        ];

        $confirmation = DB::transaction(function () use (
            $eventId,
            $schoolgroupId,
            $schoolId,
            $directorName,
            $actor,
            $ip,
            $userAgent,
            $review,
            $snapshotPayload
        ): SchoolDataConfirmation {
            $now = now();
            $record = SchoolDataConfirmation::where('event_id', $eventId)
                ->where('schoolgroup_id', $schoolgroupId)
                ->where('school_id', $schoolId)
                ->lockForUpdate()
                ->first();

            if (! $record) {
                $record = new SchoolDataConfirmation;
                $record->event_id = $eventId;
                $record->year = (string) active_year();
                $record->schoolgroup_id = $schoolgroupId;
                $record->school_id = $schoolId;
            }

            $record->status = SchoolDataConfirmation::STATUS_CONFIRMED;
            $record->director_name = $directorName;
            $record->confirmed_at = $now;
            $record->confirmed_by_user_id = $actor->id;
            $record->cancel_reason = null;
            $record->snapshot_activities_count = $review['summary']['activities_count'];
            $record->snapshot_teams_count = $review['summary']['teams_count'];
            $record->snapshot_students_count = $review['summary']['students_count'];
            $record->snapshot_teachers_count = $review['summary']['teachers_count'];
            $record->confirmed_ip = $ip;
            $record->save();

            SchoolDataConfirmationLog::create([
                'confirmation_id' => $record->id,
                'event_id' => $eventId,
                'schoolgroup_id' => $schoolgroupId,
                'school_id' => $schoolId,
                'action' => SchoolDataConfirmationLog::ACTION_CONFIRMED,
                'director_name' => $directorName,
                'reason' => null,
                'actor_user_id' => $actor->id,
                'actor_username' => $actor->email,
                'actor_position' => $actor->position,
                'ip_address' => $ip,
                'user_agent' => mb_substr($userAgent, 0, 255),
                'snapshot_summary' => $snapshotPayload,
                'created_at' => $now,
            ]);

            return $record;
        });

        AuditLogger::record('school_data_confirmed', [
            'subject_table' => 'school_data_confirmations',
            'subject_id' => $confirmation->id,
            'description' => $school->school_name.' ยืนยันข้อมูลโดย '.$directorName,
            'changes' => [
                'schoolgroup_id' => $schoolgroupId,
                'school_id' => $schoolId,
                'director_name' => $directorName,
                'summary' => $review['summary'],
            ],
        ]);

        return $confirmation;
    }

    /** ยกเลิกการยืนยันข้อมูล (เพื่อกลับไปแก้ไขและยืนยันใหม่) พร้อมเก็บ Log ถาวร */
    public function cancel(
        User $actor,
        int $schoolgroupId,
        int $schoolId,
        ?string $reason,
        string $ip,
        string $userAgent
    ): SchoolDataConfirmation {
        $eventId = active_event_id();
        if (! $eventId) {
            throw ValidationException::withMessages(['cancel_reason' => 'ไม่พบรหัสครั้งการแข่งขันที่เปิดใช้งาน']);
        }

        $reason = trim((string) $reason);
        $review = $this->schoolReviewData($schoolgroupId, $schoolId, $eventId);

        $confirmation = DB::transaction(function () use (
            $eventId,
            $schoolgroupId,
            $schoolId,
            $reason,
            $actor,
            $ip,
            $userAgent,
            $review
        ): SchoolDataConfirmation {
            $record = SchoolDataConfirmation::where('event_id', $eventId)
                ->where('schoolgroup_id', $schoolgroupId)
                ->where('school_id', $schoolId)
                ->lockForUpdate()
                ->first();

            if (! $record || ! $record->isConfirmed()) {
                throw ValidationException::withMessages(['cancel_reason' => 'โรงเรียนนี้ยังไม่ได้ยืนยันข้อมูล หรือถูกยกเลิกไปแล้ว']);
            }

            $now = now();
            $record->status = SchoolDataConfirmation::STATUS_CANCELLED;
            $record->cancelled_at = $now;
            $record->cancelled_by_user_id = $actor->id;
            $record->cancel_reason = $reason !== '' ? mb_substr($reason, 0, 500) : null;
            $record->save();

            SchoolDataConfirmationLog::create([
                'confirmation_id' => $record->id,
                'event_id' => $eventId,
                'schoolgroup_id' => $schoolgroupId,
                'school_id' => $schoolId,
                'action' => SchoolDataConfirmationLog::ACTION_CANCELLED,
                'director_name' => $record->director_name,
                'reason' => $record->cancel_reason,
                'actor_user_id' => $actor->id,
                'actor_username' => $actor->email,
                'actor_position' => $actor->position,
                'ip_address' => $ip,
                'user_agent' => mb_substr($userAgent, 0, 255),
                'snapshot_summary' => $review['summary'],
                'created_at' => $now,
            ]);

            return $record;
        });

        AuditLogger::record('school_data_confirmation_cancelled', [
            'subject_table' => 'school_data_confirmations',
            'subject_id' => $confirmation->id,
            'description' => $review['school']->school_name.' ยกเลิกการยืนยันข้อมูล',
            'changes' => [
                'schoolgroup_id' => $schoolgroupId,
                'school_id' => $schoolId,
                'director_name' => $confirmation->director_name,
                'cancel_reason' => $confirmation->cancel_reason,
            ],
        ]);

        return $confirmation;
    }

    /** สรุปสถานะการยืนยันข้อมูลของโรงเรียนทั้งหมดในเครือข่ายเดียว */
    public function networkSummary(int $schoolgroupId, ?int $eventId = null): array
    {
        $eventId ??= active_event_id();
        $schoolgroup = Schoolgroup::findOrFail($schoolgroupId);
        $schools = School::participating()->inNetwork($schoolgroupId)->orderBy('school_name')->get();

        // นับจำนวนทีม/รายการแข่งขันของแต่ละโรงเรียนในเครือข่ายนี้
        $teamRows = addschools_areas::where('school_schoolgroup', $schoolgroupId)
            ->select('id', 'school', 'school_activity')
            ->get();

        $teamsBySchool = $teamRows->groupBy('school');

        // ป้องกันกรณีข้อมูลเดิมมีทีมลงทะเบียนของโรงเรียนที่ไม่อยู่ใน pivot
        $knownIds = $schools->pluck('id')->all();
        $extraIds = $teamsBySchool->keys()->map(fn ($id) => (int) $id)->diff($knownIds)->values()->all();
        if (! empty($extraIds)) {
            $extraSchools = School::whereIn('id', $extraIds)->orderBy('school_name')->get();
            $schools = $schools->concat($extraSchools)->sortBy('school_name')->values();
        }
        $teamIds = $teamRows->pluck('id')->all();

        $peopleCountsByTeam = empty($teamIds)
            ? collect()
            : addstudents_areas::whereIn('school', $teamIds)
                ->select('school')
                ->selectRaw('SUM(CASE WHEN type = 0 THEN 1 ELSE 0 END) as students_count')
                ->selectRaw('SUM(CASE WHEN type = 1 THEN 1 ELSE 0 END) as teachers_count')
                ->groupBy('school')
                ->get()
                ->keyBy('school');

        $confirmations = ($eventId && self::tablesReady())
            ? SchoolDataConfirmation::where('event_id', $eventId)
                ->where('schoolgroup_id', $schoolgroupId)
                ->get()
                ->keyBy('school_id')
            : collect();

        $logCounts = ($eventId && self::tablesReady() && $confirmations->isNotEmpty())
            ? SchoolDataConfirmationLog::whereIn('confirmation_id', $confirmations->pluck('id')->all())
                ->select('confirmation_id', DB::raw('COUNT(*) as total'))
                ->groupBy('confirmation_id')
                ->pluck('total', 'confirmation_id')
            : collect();

        $rows = [];
        $requiredCount = 0;
        $confirmedCount = 0;
        $unconfirmedCount = 0;
        $noEntriesCount = 0;
        $latestConfirmedAt = null;

        foreach ($schools as $school) {
            $schoolTeams = $teamsBySchool->get($school->id, collect());
            $teamsCount = $schoolTeams->count();
            $activitiesCount = $schoolTeams->pluck('school_activity')->unique()->count();
            $studentsCount = 0;
            $teachersCount = 0;
            foreach ($schoolTeams as $t) {
                $pc = $peopleCountsByTeam->get($t->id);
                if ($pc) {
                    $studentsCount += (int) $pc->students_count;
                    $teachersCount += (int) $pc->teachers_count;
                }
            }

            $required = $teamsCount > 0;
            /** @var SchoolDataConfirmation|null $conf */
            $conf = $confirmations->get($school->id);
            $logCount = $conf ? (int) ($logCounts->get($conf->id, 0)) : 0;

            if (! $required) {
                $state = 'no_entries';
                $noEntriesCount++;
            } elseif ($conf && $conf->isConfirmed()) {
                $state = 'confirmed';
                $requiredCount++;
                $confirmedCount++;
                if ($conf->confirmed_at && (! $latestConfirmedAt || $conf->confirmed_at->gt($latestConfirmedAt))) {
                    $latestConfirmedAt = $conf->confirmed_at;
                }
            } elseif ($conf && $conf->status === SchoolDataConfirmation::STATUS_CANCELLED) {
                $state = 'cancelled';
                $requiredCount++;
                $unconfirmedCount++;
            } else {
                $state = 'pending';
                $requiredCount++;
                $unconfirmedCount++;
            }

            $rows[] = [
                'school_id' => (int) $school->id,
                'school_code' => (string) ($school->school_code ?? ''),
                'school_name' => (string) $school->school_name,
                'schoolgroup_id' => (int) $schoolgroupId,
                'schoolgroup_name' => (string) $schoolgroup->schoolgroup_name,
                'required' => $required,
                'state' => $state, // confirmed | pending | cancelled | no_entries
                'activities_count' => $activitiesCount,
                'teams_count' => $teamsCount,
                'students_count' => $studentsCount,
                'teachers_count' => $teachersCount,
                'confirmation_id' => $conf?->id,
                'director_name' => $conf?->director_name,
                'confirmed_at' => $conf?->confirmed_at,
                'confirmed_at_text' => self::formatThaiDateTime($conf?->confirmed_at),
                'cancelled_at' => $conf?->cancelled_at,
                'cancelled_at_text' => self::formatThaiDateTime($conf?->cancelled_at),
                'cancel_reason' => $conf?->cancel_reason,
                'log_count' => $logCount,
            ];
        }

        // เรียงให้โรงเรียนที่ยังไม่ยืนยันขึ้นก่อน เพื่อให้ตามงานง่าย
        $orderMap = ['pending' => 1, 'cancelled' => 2, 'confirmed' => 3, 'no_entries' => 4];
        usort($rows, function (array $a, array $b) use ($orderMap) {
            return [$orderMap[$a['state']] ?? 9, $a['school_name']]
                <=> [$orderMap[$b['state']] ?? 9, $b['school_name']];
        });

        $percent = $requiredCount > 0 ? (int) round(($confirmedCount / $requiredCount) * 100) : 100;

        return [
            'schoolgroup' => $schoolgroup,
            'schools' => $rows,
            'total_schools' => count($rows),
            'required_schools' => $requiredCount,
            'confirmed_schools' => $confirmedCount,
            'unconfirmed_schools' => $unconfirmedCount,
            'no_entries_schools' => $noEntriesCount,
            'ready' => $unconfirmedCount === 0,
            'has_entries' => $requiredCount > 0,
            'percent' => $percent,
            'latest_confirmed_at' => $latestConfirmedAt,
            'latest_confirmed_at_text' => self::formatThaiDateTime($latestConfirmedAt),
        ];
    }

    /** ภาพรวมทั้งเขตพื้นที่สำหรับผู้ดูแลระบบ (แอดมิน) + ใช้ร่วมกับ TransferReadinessService */
    public function adminOverview(?int $eventId = null): array
    {
        $eventId ??= active_event_id();

        $networkIds = addschools_areas::query()
            ->distinct()
            ->pluck('school_schoolgroup')
            ->merge(DB::table('school_schoolgroup')->distinct()->pluck('schoolgroup_id'))
            ->filter()
            ->unique()
            ->values();

        $schoolgroups = Schoolgroup::whereIn('id', $networkIds)->orderBy('schoolgroup_name')->get();

        $allEntries = [];
        $completeNetworks = [];
        $incompleteNetworks = [];
        $networksById = [];

        $totalRequiredSchools = 0;
        $totalConfirmedSchools = 0;
        $totalUnconfirmedSchools = 0;

        foreach ($schoolgroups as $sg) {
            $summary = $this->networkSummary((int) $sg->id, $eventId);
            $networksById[(int) $sg->id] = $summary;

            $requiredRows = array_values(array_filter($summary['schools'], fn ($r) => $r['required']));
            $unconfirmedRows = array_values(array_filter($requiredRows, fn ($r) => $r['state'] !== 'confirmed'));

            foreach ($requiredRows as $r) {
                $allEntries[] = $r;
            }

            if ($summary['required_schools'] === 0) {
                continue;
            }

            $totalRequiredSchools += $summary['required_schools'];
            $totalConfirmedSchools += $summary['confirmed_schools'];
            $totalUnconfirmedSchools += $summary['unconfirmed_schools'];

            $netPayload = [
                'id' => (int) $sg->id,
                'name' => (string) $sg->schoolgroup_name,
                'required_schools' => $summary['required_schools'],
                'confirmed_schools' => $summary['confirmed_schools'],
                'unconfirmed_schools' => $summary['unconfirmed_schools'],
                'percent' => $summary['percent'],
                'ready' => $summary['ready'],
                'latest_confirmed_at' => $summary['latest_confirmed_at'],
                'latest_confirmed_at_text' => $summary['latest_confirmed_at_text'],
                'unconfirmed_list' => $unconfirmedRows,
            ];

            if ($summary['ready']) {
                $completeNetworks[] = $netPayload;
            } else {
                $incompleteNetworks[] = $netPayload;
            }
        }

        // ดึง log ล่าสุดทั้งระบบ (สูงสุด 200 รายการล่าสุด) สำหรับตรวจสอบย้อนหลัง
        $recentLogs = ($eventId && self::tablesReady())
            ? SchoolDataConfirmationLog::with(['school', 'schoolgroup'])
                ->where('event_id', $eventId)
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->limit(200)
                ->get()
            : collect();

        return [
            'ready' => $totalRequiredSchools > 0 && $totalUnconfirmedSchools === 0,
            'total_networks_with_entries' => count($completeNetworks) + count($incompleteNetworks),
            'complete_networks_count' => count($completeNetworks),
            'incomplete_networks_count' => count($incompleteNetworks),
            'total_required_schools' => $totalRequiredSchools,
            'total_confirmed_schools' => $totalConfirmedSchools,
            'total_unconfirmed_schools' => $totalUnconfirmedSchools,
            'all_entries' => $allEntries,
            'complete_networks' => $completeNetworks,
            'incomplete_networks' => $incompleteNetworks,
            'networks_by_id' => $networksById,
            'recent_logs' => $recentLogs,
        ];
    }
}
