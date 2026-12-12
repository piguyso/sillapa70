<?php

namespace App\Http\Controllers;

use App\School;
use App\Services\SchoolDataConfirmationService;
use App\Services\TransferReadinessService;
use Illuminate\Http\JsonResponse;
use Illuminate\View\View;

class AdminDataConfirmationController extends Controller
{
    public function __construct(
        private SchoolDataConfirmationService $service,
        private TransferReadinessService $readiness,
    ) {
        $this->middleware(['auth', 'systemadmin']);
    }

    /** หน้าสรุปการยืนยันข้อมูลสำหรับผู้ดูแลระบบระดับเขตพื้นที่ (3 มุมมองหลัก) */
    public function index(): View
    {
        $overview = $this->service->adminOverview();
        $readiness = $this->readiness->summary();

        $announcementByNetwork = collect($readiness['networks'] ?? [])->keyBy('id');

        return view('confirmation.admin', [
            'overview' => $overview,
            'readiness' => $readiness,
            'announcementByNetwork' => $announcementByNetwork,
        ]);
    }

    /** API สำหรับแอดมินดูรายละเอียดรายชื่อและประวัติ Log การยืนยัน/ยกเลิกของโรงเรียนใดก็ได้ */
    public function schoolDetail(int $schoolgroupId, int $schoolId): JsonResponse
    {
        $exists = School::whereKey($schoolId)->exists();
        if (! $exists) {
            abort(404);
        }

        $review = $this->service->schoolReviewData($schoolgroupId, $schoolId);

        return response()->json([
            'school' => [
                'id' => $review['school']->id,
                'name' => $review['school']->school_name,
                'code' => $review['school']->school_code,
            ],
            'schoolgroup' => [
                'id' => $review['schoolgroup']->id,
                'name' => $review['schoolgroup']->schoolgroup_name,
            ],
            'is_confirmed' => $review['is_confirmed'],
            'confirmation' => $review['confirmation'] ? [
                'status' => $review['confirmation']->status,
                'director_name' => $review['confirmation']->director_name,
                'confirmed_at' => SchoolDataConfirmationService::formatThaiDateTime($review['confirmation']->confirmed_at),
                'cancelled_at' => SchoolDataConfirmationService::formatThaiDateTime($review['confirmation']->cancelled_at),
                'cancel_reason' => $review['confirmation']->cancel_reason,
            ] : null,
            'summary' => $review['summary'],
            'items' => $review['items'],
            'logs' => $review['logs']->map(fn ($log) => [
                'id' => $log->id,
                'action' => $log->action,
                'director_name' => $log->director_name,
                'reason' => $log->reason,
                'actor_username' => $log->actor_username,
                'ip_address' => $log->ip_address,
                'created_at' => SchoolDataConfirmationService::formatThaiDateTime($log->created_at),
                'snapshot' => $log->snapshot_summary,
            ])->values(),
        ]);
    }
}
