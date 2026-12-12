<?php

namespace App\Services;

use App\Activities;
use App\Addschool;
use App\Configs;
use App\Schoolgroup;
use App\addschools_areas;
use Illuminate\Database\Eloquent\Builder;

/**
 * ตรวจความพร้อมก่อนโอนข้อมูลจากระดับเครือข่ายไประดับเขตพื้นที่ (2 ด่านบังคับ — All-or-Nothing)
 * 1) ด่านการยืนยันข้อมูลโรงเรียน: โรงเรียนที่มีการลงทะเบียนในเครือข่ายต้องกดยืนยันข้อมูลครบทุกโรงเรียน
 * 2) ด่านการประกาศผลระดับเครือข่าย: ทุกรายการที่มีการลงรายชื่อไว้ต้องประกาศผลครบทุกทีม (activity_status เป็น 1, 98 หรือ 99)
 */
class TransferReadinessService
{
    public const ANNOUNCED_STATUSES = [1, 98, 99];

    public const NO_CONTEST_STATUSES = [98, 99];

    /** จำนวนตัวแทนเครือข่ายที่เข้าระดับเขตเมื่อยังไม่ได้ตั้งค่า (อันดับ 1–3) */
    public const DEFAULT_REPRESENTATIVES = 3;

    public const MAX_REPRESENTATIVES = 10;

    /** จำนวนตัวแทนที่ตั้งไว้ในหน้าตั้งค่าของครั้งการแข่งขันที่เปิดอยู่ (อันดับ 1..N) */
    public static function representativeCount(?int $eventId = null): int
    {
        $eventId ??= active_event_id();
        $count = $eventId
            ? (int) Configs::where('event_id', $eventId)->where('schoolgroup', 0)->value('representative_count')
            : 0;

        return $count >= 1 ? min($count, self::MAX_REPRESENTATIVES) : self::DEFAULT_REPRESENTATIVES;
    }

    /** @return int[] เช่น [1, 2] */
    public static function transferRanks(?int $eventId = null): array
    {
        return range(1, self::representativeCount($eventId));
    }

    /** ข้อความอันดับที่โอน เช่น "1–2" หรือ "1" */
    public static function transferRanksLabel(?int $eventId = null): string
    {
        $count = self::representativeCount($eventId);

        return $count > 1 ? '1–'.$count : '1';
    }

    /** เงื่อนไขทีมที่ต้องโอน: อันดับตัวแทนตามที่ตั้งในหน้าตั้งค่า (ค่าเริ่มต้น 1–3) ที่ประกาศผลแล้ว หรือรายการที่ไม่มีการแข่งขัน (98/99) */
    public static function applyTransferableScope(Builder $query): Builder
    {
        return $query->where(function (Builder $q) {
            $q->where(function (Builder $ranked) {
                $ranked->where('activity_status', 1)
                    ->whereIn('activity_rank', self::transferRanks())
                    ->where('student_score', '>', 0);
            })->orWhereIn('activity_status', self::NO_CONTEST_STATUSES);
        });
    }

    public function summary(): array
    {
        $statuses = implode(',', self::ANNOUNCED_STATUSES);
        $groups = addschools_areas::query()
            ->select('school_schoolgroup', 'school_activity')
            ->selectRaw('COUNT(*) as total')
            ->selectRaw("SUM(CASE WHEN activity_status IN ($statuses) THEN 1 ELSE 0 END) as announced")
            ->groupBy('school_schoolgroup', 'school_activity')
            ->get();

        $networkNames = Schoolgroup::whereIn('id', $groups->pluck('school_schoolgroup')->unique())
            ->pluck('schoolgroup_name', 'id');
        $activityNames = Activities::whereIn('id', $groups->pluck('school_activity')->unique())
            ->pluck('activity_name', 'id');

        $confOverview = app(SchoolDataConfirmationService::class)->adminOverview();
        $confNetworksById = $confOverview['networks_by_id'] ?? [];

        $networks = $groups->groupBy('school_schoolgroup')->map(function ($rows, $networkId) use ($networkNames, $activityNames, $confNetworksById) {
            $netId = (int) $networkId;
            $pending = $rows->filter(fn ($row) => (int) $row->announced < (int) $row->total);
            $announcementsReady = $pending->isEmpty();

            $confNet = $confNetworksById[$netId] ?? null;
            $requiredSchools = (int) ($confNet['required_schools'] ?? 0);
            $confirmedSchools = (int) ($confNet['confirmed_schools'] ?? 0);
            $unconfirmedSchools = (int) ($confNet['unconfirmed_schools'] ?? 0);
            $unconfirmedSchoolNames = $confNet
                ? collect($confNet['schools'])
                    ->filter(fn ($s) => $s['required'] && $s['state'] !== 'confirmed')
                    ->pluck('school_name')
                    ->values()
                    ->all()
                : [];
            $confirmationsReady = $requiredSchools > 0 && $unconfirmedSchools === 0;

            return [
                'id' => $netId,
                'name' => $networkNames->get($networkId, 'เครือข่าย ID '.$networkId),
                'activities' => $rows->count(),
                'announced' => $rows->count() - $pending->count(),
                'announcements_ready' => $announcementsReady,
                'required_schools' => $requiredSchools,
                'confirmed_schools' => $confirmedSchools,
                'unconfirmed_schools' => $unconfirmedSchools,
                'confirmations_ready' => $confirmationsReady,
                'unconfirmed_school_names' => $unconfirmedSchoolNames,
                'ready' => $announcementsReady && $confirmationsReady,
                'pending' => $pending->map(fn ($row) => $activityNames->get($row->school_activity, 'กิจกรรม ID '.$row->school_activity))
                    ->sort()->values()->all(),
            ];
        })->sortBy('name')->values();

        $announcementsReady = $networks->isNotEmpty() && $networks->every(fn ($n) => $n['announcements_ready']);
        $confirmationsReady = $networks->isNotEmpty() && $networks->every(fn ($n) => $n['confirmations_ready']);

        $transferable = self::applyTransferableScope(addschools_areas::query());
        $districtTeams = Addschool::query();

        return [
            'ready' => $announcementsReady && $confirmationsReady,
            'announcements_ready' => $announcementsReady,
            'confirmations_ready' => $confirmationsReady,
            'networks' => $networks->all(),
            'pending_networks' => $networks->where('announcements_ready', false)->count(),
            'pending_items' => $networks->sum(fn ($n) => count($n['pending'])),
            'unconfirmed_networks' => $networks->where('confirmations_ready', false)->count(),
            'unconfirmed_schools' => $networks->sum(fn ($n) => (int) $n['unconfirmed_schools']),
            'required_schools' => $networks->sum(fn ($n) => (int) $n['required_schools']),
            'confirmed_schools' => $networks->sum(fn ($n) => (int) $n['confirmed_schools']),
            'transferable_teams' => (clone $transferable)->count(),
            'transfer_ranks_label' => self::transferRanksLabel(),
            'no_contest_teams' => (clone $transferable)->whereIn('activity_status', self::NO_CONTEST_STATUSES)->count(),
            'district_teams' => (clone $districtTeams)->count(),
            'district_scored_teams' => (clone $districtTeams)->where(function ($q) {
                $q->where('student_score', '>', 0)->orWhere('activity_status', '!=', 0);
            })->count(),
        ];
    }
}
