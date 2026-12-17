<?php

namespace App\Services;

use App\addschool;
use App\addschools_areas;
use Illuminate\Support\Collection;

/**
 * รายงานตาราง 3 แบบ ใช้ร่วมกันทั้งหน้าเว็บและไฟล์ Excel (ข้อมูลตรงกันเสมอ)
 *  - participants : 1 แถว = 1 ทีม พร้อมรายชื่อนักเรียนและครูในแถวเดียวกัน
 *  - schools      : 1 แถว = 1 ทีม (รายชื่อโรงเรียนที่เข้าร่วม)
 *  - activities   : 1 แถว = 1 รายการแข่งขันที่มีทีมลงทะเบียน พร้อมจำนวนทีม
 */
class ParticipantReportService
{
    /** จำนวนกรรมการที่คาดว่าต้องใช้ต่อรายการที่มีทีมลงทะเบียน (ใช้ประเมินเท่านั้น) */
    public const JUDGES_PER_ACTIVITY = 3;

    public const LEVEL_DISTRICT = 'district';
    public const LEVEL_NETWORK = 'network';

    public const TYPES = [
        'participants' => ['title' => 'รายงานผู้เข้าร่วมการแข่งขัน', 'file' => 'รายชื่อผู้เข้าร่วม'],
        'schools' => ['title' => 'รายชื่อโรงเรียนที่เข้าร่วมการแข่งขัน', 'file' => 'รายชื่อโรงเรียน'],
        'activities' => ['title' => 'รายการแข่งขันที่มีการลงทะเบียน', 'file' => 'รายการแข่งขัน'],
    ];

    /** @return array<int, array{key:string,label:string,width:int,kind:string}> kind: text|list|num */
    /** ตัวกรองจำนวนทีมที่ลงทะเบียนต่อรายการ (ใช้กับรายงานรายการแข่งขัน) */
    /** ตัวเลือกตัวกรอง (คีย์ => ข้อความ) เทียบกับจำนวนตัวแทนเข้ารอบ N: ระดับเครือข่ายใช้ค่าจาก config ระดับเขตพื้นที่ใช้ 3 */
    public static function teamFilters(string $level): array
    {
        $n = self::topN($level);
        $out = ['' => 'เฉพาะที่มีผู้ลงทะเบียน (ค่าเริ่มต้น)', 'none' => 'ไม่มีผู้ลงทะเบียน'];
        if ($n > 1) {
            $out['lt'] = 'ลงทะเบียนน้อยกว่า '.$n.' ทีม ('.($n === 2 ? '1 ทีม' : '1-'.($n - 1).' ทีม').')';
        }
        $out['eq'] = 'ลงทะเบียน '.$n.' ทีม';
        $out['gt'] = 'ลงทะเบียนมากกว่า '.$n.' ทีม';

        return $out;
    }

    /** คีย์เดิม (lt3/eq3/gt3) จากลิงก์ที่บันทึกไว้ → คีย์ใหม่ */
    public static function normalizeTeamFilter(?string $key): string
    {
        return ['lt3' => 'lt', 'eq3' => 'eq', 'gt3' => 'gt'][$key] ?? (string) $key;
    }

    /** จำนวนอันดับที่นับว่าเข้ารอบ: ระดับเครือข่ายตาม config จำนวนตัวแทน ระดับเขตพื้นที่ใช้อันดับ 1-3 (เกียรติบัตร) */
    public static function topN(string $level): int
    {
        return $level === self::LEVEL_NETWORK ? TransferReadinessService::representativeCount() : 3;
    }

    public static function topLabel(string $level): string
    {
        $n = self::topN($level);

        return $level === self::LEVEL_NETWORK
            ? 'เฉพาะตัวแทนเข้าระดับเขต (อันดับ '.($n === 1 ? '1' : '1-'.$n).')'
            : 'เฉพาะอันดับ 1-3';
    }

    /** สรุปตัวกรองที่เลือก (ใช้เป็นหัวรายงานตอนพิมพ์/ส่งออก) เช่น ['กลุ่มสาระ: ภาพยนตร์สั้น', 'ระดับชั้น: ป.1 - ป.6'] */
    public function filterSummary(array $filters, string $type, string $level): array
    {
        $out = [];
        if (! empty($filters['subject'])) {
            $out[] = 'กลุ่มสาระ: '.(\App\Subjectgroup::find($filters['subject'])->subjectgroup_name ?? $filters['subject']);
        }
        if (! empty($filters['class'])) {
            $out[] = 'ระดับชั้น: '.(\App\Classes::find($filters['class'])->class_name ?? $filters['class']);
        }
        if ($type !== 'activities' && ! empty($filters['activity'])) {
            $out[] = 'รายการแข่งขัน: '.(\App\Activities::find($filters['activity'])->activity_name ?? $filters['activity']);
        }
        if ($level === self::LEVEL_DISTRICT && ! empty($filters['schoolgroup'])) {
            $out[] = 'เครือข่าย: '.(\App\Schoolgroup::find($filters['schoolgroup'])->schoolgroup_name ?? $filters['schoolgroup']);
        }
        if (! empty($filters['school'])) {
            $out[] = 'โรงเรียน: '.(\App\School::find($filters['school'])->school_name ?? $filters['school']);
        }
        if ($type === 'participants' && ! empty($filters['top3'])) {
            $out[] = self::topLabel($level);
        }
        if ($type === 'activities' && ! empty($filters['teams'])) {
            $out[] = 'จำนวนผู้ลงทะเบียน: '.(self::teamFilters($level)[$filters['teams']] ?? $filters['teams']);
        }

        return $out;
    }

    public function columns(string $type, string $level): array
    {
        $cols = [
            ['key' => 'subject', 'label' => 'กลุ่มสาระ', 'width' => 18, 'kind' => 'text'],
            ['key' => 'activity', 'label' => 'รายการแข่งขัน', 'width' => 32, 'kind' => 'text'],
            ['key' => 'class', 'label' => 'ระดับชั้น', 'width' => 12, 'kind' => 'text'],
        ];
        if ($type !== 'activities') {
            $cols[] = ['key' => 'school', 'label' => 'โรงเรียน', 'width' => 28, 'kind' => 'text'];
            if ($level === self::LEVEL_DISTRICT) {
                $cols[] = ['key' => 'schoolgroup', 'label' => 'เครือข่าย', 'width' => 18, 'kind' => 'text'];
            }
        }
        if ($type === 'participants') {
            $cols[] = ['key' => 'students', 'label' => 'รายชื่อนักเรียน', 'width' => 34, 'kind' => 'list'];
            $cols[] = ['key' => 'teachers', 'label' => 'รายชื่อครู', 'width' => 30, 'kind' => 'list'];
            $cols[] = ['key' => 'score', 'label' => 'คะแนน', 'width' => 8, 'kind' => 'num'];
            $cols[] = ['key' => 'rank', 'label' => 'ลำดับที่', 'width' => 8, 'kind' => 'num'];
            $cols[] = ['key' => 'result', 'label' => 'ผล', 'width' => 26, 'kind' => 'text'];
        }
        if ($type === 'activities') {
            $cols[] = ['key' => 'teams', 'label' => 'จำนวนทีม', 'width' => 12, 'kind' => 'num'];
            $cols[] = ['key' => 'students', 'label' => 'นักเรียน', 'width' => 10, 'kind' => 'num'];
            $cols[] = ['key' => 'teachers', 'label' => 'ครู', 'width' => 8, 'kind' => 'num'];
            $cols[] = ['key' => 'judges', 'label' => 'กรรมการ', 'width' => 10, 'kind' => 'num'];
            $cols[] = ['key' => 'schools', 'label' => 'โรงเรียนที่ลงทะเบียน', 'width' => 50, 'kind' => 'list'];
        }

        return $cols;
    }

    /**
     * @param  array{subject?:int|null, activity?:int|null, schoolgroup?:int|null, top3?:bool}  $filters
     */
    public function rows(string $type, string $level, array $filters): Collection
    {
        if ($type === 'activities') {
            $allTeams = ! empty($filters['school'])
                ? $this->teams($type, $level, array_merge($filters, ['school' => null]))
                : $this->teams($type, $level, $filters);
            $teams = ! empty($filters['school'])
                ? $allTeams->where('school', (int) $filters['school'])->values()
                : $allTeams;

            $totalCounts = $allTeams->groupBy('school_activity')->map->count();
            $counts = $teams->groupBy('school_activity')->map->count();
            $schoolNames = $teams->groupBy('school_activity')->map(fn ($g) => $g->map(fn ($t) => $t->getschoolname->school_name ?? '-')->sort()->values()->all());
            $mode = (string) ($filters['teams'] ?? '');
            $n = self::topN($level);
            $hasSchool = ! empty($filters['school']);
            $people = $teams->groupBy('school_activity')->map(fn ($g) => $g->flatMap(fn ($t) => $t->getstudentname ?? [])->countBy(fn ($p) => (int) $p->type === 1 ? 'teacher' : 'student'));
            $judgeQuery = $level === self::LEVEL_NETWORK
                ? \App\Jows_areas::query()->where('jow_area', (int) ($filters['schoolgroup'] ?? 0))
                : \App\Jows::query();
            $judges = $judgeQuery->where('jow_type', 0)->whereNotNull('jow_activity')->get()->groupBy('jow_activity')->map->count();

            // ฐานเป็นรายการแข่งขันทั้งหมดของงาน เพื่อให้เห็นรายการที่ไม่มีผู้ลงทะเบียนด้วย
            return \App\Activities::query()->with(['getactivitysubject', 'getclass'])
                ->when(! empty($filters['subject']), fn ($q) => $q->where('activity_subject', (int) $filters['subject']))
                ->when(! empty($filters['class']), fn ($q) => $q->where('activity_class', (int) $filters['class']))
                ->when(! empty($filters['activity']), fn ($q) => $q->where('id', (int) $filters['activity']))
                ->get()
                ->map(fn ($activity) => [
                    'subject' => $activity->getactivitysubject?->subjectgroup_name ?? '-',
                    'activity' => $activity->activity_name ?? '-',
                    'class' => $activity->getclass?->class_name ?? '-',
                    'teams' => (int) ($counts[$activity->id] ?? 0),
                    'total_teams' => (int) ($totalCounts[$activity->id] ?? 0),
                    'students' => (int) ($people[$activity->id]['student'] ?? 0),
                    'teachers' => (int) ($people[$activity->id]['teacher'] ?? 0),
                    'judges_est' => ((int) ($counts[$activity->id] ?? 0)) > 0 ? self::JUDGES_PER_ACTIVITY : 0,
                    'judges' => (int) ($judges[$activity->id] ?? 0),
                    'schools' => $schoolNames[$activity->id] ?? [],
                    'activity_id' => (int) $activity->id,
                    '_sort' => sprintf('%08d-%08d', $activity->activity_subject ?? 0, $activity->id),
                ])
                ->filter(function ($r) use ($mode, $n, $hasSchool) {
                    $total = $r['total_teams'];
                    $matchActivity = match ($mode) {
                        'none' => $total === 0,
                        'lt' => $total >= 1 && $total < $n,
                        'eq' => $total === $n,
                        'gt' => $total > $n,
                        default => $total > 0,
                    };
                    if (! $matchActivity) {
                        return false;
                    }

                    return $hasSchool && $mode !== 'none' ? $r['teams'] > 0 : true;
                })
                ->sortBy('_sort')->values();
        }

        $teams = $this->teams($type, $level, $filters);

        return $teams
            ->sortBy(fn ($t) => sprintf('%08d-%08d-%08d-%s', $t->getactivityname->activity_subject ?? 0, $t->school_activity,
                $type === 'participants' ? $this->sortRank($t) : 0, $t->getschoolname->school_name ?? ''))
            ->values()
            ->map(fn ($t) => $type === 'participants' ? $this->participantRow($t, $level) : $this->schoolRow($t));
    }

    /**
     * สรุปจำนวนรายการ/ทีม/นักเรียน/ครู/กรรมการ แยกตามโรงเรียน สำหรับหน้ารายงานรายการแข่งขัน
     * - ไม่เลือกโรงเรียน: แสดงทุกรายชื่อโรงเรียนในขอบเขต (ระดับเครือข่ายแสดงครบทุกโรงเรียนที่เข้าร่วม)
     * - เลือกโรงเรียน: แสดงเฉพาะโรงเรียนที่เลือกเท่านั้น
     */
    public function schoolSummaries(string $level, array $filters, Collection $activityRows, Collection $schools): Collection
    {
        $activityMap = $activityRows->keyBy('activity_id');
        $teamsBySchool = $activityMap->isEmpty()
            ? collect()
            : $this->teams('activities', $level, $filters)
                ->filter(fn ($t) => $activityMap->has((int) $t->school_activity))
                ->groupBy(fn ($t) => (int) $t->school);

        $schoolMap = [];
        if (! empty($filters['school'])) {
            $sid = (int) $filters['school'];
            $found = $schools->firstWhere('id', $sid);
            $schoolMap[$sid] = $found->school_name
                ?? (\App\School::find($sid)->school_name ?? 'โรงเรียน #'.$sid);
        } else {
            if ($level === self::LEVEL_NETWORK || ! empty($filters['schoolgroup'])) {
                foreach ($schools as $sc) {
                    $schoolMap[(int) $sc->id] = $sc->school_name;
                }
            }
            foreach ($teamsBySchool as $sid => $group) {
                if (! isset($schoolMap[(int) $sid])) {
                    $schoolMap[(int) $sid] = $group->first()?->getschoolname?->school_name ?? ('โรงเรียน #'.$sid);
                }
            }
        }

        return collect($schoolMap)->map(function (string $schoolName, int $schoolId) use ($teamsBySchool, $activityMap) {
            $schoolTeams = $teamsBySchool->get($schoolId, collect());
            $activityIds = $schoolTeams->pluck('school_activity')->map(fn ($id) => (int) $id)->unique();
            $people = $schoolTeams->flatMap(fn ($t) => $t->getstudentname ?? []);

            return [
                'school_id' => $schoolId,
                'school_name' => $schoolName,
                'activities' => $activityIds->count(),
                'teams' => $schoolTeams->count(),
                'students' => $people->where('type', 0)->count(),
                'teachers' => $people->where('type', 1)->count(),
                'judges' => $activityIds->sum(fn ($aid) => (int) ($activityMap[$aid]['judges'] ?? 0)),
                'judges_est' => $activityIds->count() * self::JUDGES_PER_ACTIVITY,
            ];
        })->sortBy([
            ['teams', 'desc'],
            ['students', 'desc'],
            ['school_name', 'asc'],
        ])->values();
    }

    private function teams(string $type, string $level, array $filters): Collection
    {
        $model = $level === self::LEVEL_NETWORK ? addschools_areas::class : addschool::class;
        $with = ['getactivityname.getactivitysubject', 'getactivityname.getclass'];
        $with[] = 'getschoolname';
        if ($type !== 'activities') {
            $with[] = 'getschoolgroup';
        }
        if ($type === 'activities') {
            $with['getstudentname'] = fn ($q) => $q->select('id', 'school', 'type');
        }
        if ($type === 'participants') {
            $with['getstudentname'] = fn ($q) => $q->with('getstudenttitle')->orderBy('type')->orderBy('id');
        }

        $query = $model::query()->with($with);

        if (! empty($filters['schoolgroup'])) {
            $query->where('school_schoolgroup', (int) $filters['schoolgroup']);
        }
        if (! empty($filters['school'])) {
            $query->where('school', (int) $filters['school']);
        }
        if (! empty($filters['activity'])) {
            $query->where('school_activity', (int) $filters['activity']);
        }
        if (! empty($filters['subject'])) {
            $query->whereHas('getactivityname', fn ($q) => $q->where('activity_subject', (int) $filters['subject']));
        }
        if (! empty($filters['class'])) {
            $query->whereHas('getactivityname', fn ($q) => $q->where('activity_class', (int) $filters['class']));
        }
        if ($type === 'participants' && ! empty($filters['top3'])) {
            $query->where('activity_status', 1)->whereBetween('activity_rank', [1, self::topN($level)])->where('student_score', '>', 0);
        }

        return $query->get();
    }

    private function sortRank($team): int
    {
        $rank = (int) $team->activity_rank;

        return ((int) $team->activity_status === 1 && $rank > 0) ? $rank : 9999;
    }

    private function schoolRow($team): array
    {
        $activity = $team->getactivityname;

        return [
            'subject' => $activity?->getactivitysubject?->subjectgroup_name ?? '-',
            'activity' => $activity->activity_name ?? '-',
            'class' => $activity?->getclass?->class_name ?? '-',
            'school' => $team->getschoolname->school_name ?? '-',
            'schoolgroup' => $team->getschoolgroup->schoolgroup_name ?? '-',
            'activity_id' => (int) $team->school_activity,
        ];
    }

    private function participantRow($team, string $level): array
    {
        $people = $team->getstudentname ?? collect();
        $names = function ($type) use ($people) {
            return $people->where('type', $type)->values()->map(fn ($p, $i) => ($i + 1).'. '
                .trim(($p->getstudenttitle->title ?? '').$p->name.' '.$p->lastname))->all();
        };

        $status = (int) $team->activity_status;
        if ($status === 98) {
            $result = 'งดมอบเกียรติบัตร';
        } elseif ($status === 99) {
            $result = 'เข้าร่วม (ไม่มีการแข่งขัน)';
        } elseif ($status === 1 && (float) $team->student_score > 0) {
            [$medal, $rank] = CertificateText::award($team);
            $result = trim($medal.' '.$rank);
            if ($level === self::LEVEL_NETWORK && (int) $team->activity_rank >= 1 && (int) $team->activity_rank <= self::topN($level)) {
                $result .= ' (ตัวแทนเข้าระดับเขต)';
            }
        } elseif ($status === 1) {
            $result = 'ไม่เข้าร่วม';
        } else {
            $result = '-';
        }

        return $this->schoolRow($team) + [
            'students' => $names(0),
            'teachers' => $names(1),
            'score' => ($status === 1) ? (float) $team->student_score : null,
            'rank' => ($status === 1 && (int) $team->activity_rank > 0) ? (int) $team->activity_rank : null,
            'result' => $result,
        ];
    }
}
