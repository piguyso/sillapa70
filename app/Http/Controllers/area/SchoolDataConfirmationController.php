<?php

namespace App\Http\Controllers\area;

use App\Http\Controllers\Concerns\AuthorizesNetworkRegistration;
use App\Http\Controllers\Controller;
use App\School;
use App\Services\SchoolDataConfirmationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Session;
use Illuminate\View\View;

class SchoolDataConfirmationController extends Controller
{
    use AuthorizesNetworkRegistration;

    public function __construct(private SchoolDataConfirmationService $service)
    {
        $this->middleware('auth');
    }

    /** หน้า "ยืนยันข้อมูล" ใช้ร่วมกันทั้งโรงเรียน (position=0) และเครือข่าย (position=5, 10) */
    public function index(): View
    {
        $user = Auth::user();
        $position = (int) $user->position;
        $groupId = $this->registrationGroupId();

        if ($position === 0) {
            $schoolId = (int) $user->school_id;
            if ($schoolId <= 0) {
                abort(403, 'บัญชีนี้ไม่ได้ผูกกับโรงเรียน');
            }
            $review = $this->service->schoolReviewData($groupId, $schoolId);
            $canAct = $this->service->canSchoolEditOrConfirm($user);

            return view('confirmation.school', [
                'review' => $review,
                'canAct' => $canAct,
                'groupId' => $groupId,
            ]);
        }

        if ($position === 5 || $position >= 10) {
            $network = $this->service->networkSummary($groupId);

            return view('confirmation.network', [
                'network' => $network,
                'groupId' => $groupId,
            ]);
        }

        abort(403, 'คุณไม่มีสิทธิ์เข้าถึงหน้ายืนยันข้อมูล');
    }

    /** โรงเรียนกดยืนยันข้อมูล (ผอ. พิมพ์ชื่อแล้วกดยืนยัน) — เฉพาะช่วงที่เครือข่ายเปิดให้แก้ไข */
    public function confirm(Request $request): RedirectResponse
    {
        $user = Auth::user();
        if ((int) $user->position !== 0 || (int) $user->school_id <= 0) {
            abort(403, 'เฉพาะบัญชีโรงเรียนเท่านั้นที่สามารถยืนยันข้อมูลโรงเรียนได้');
        }

        $validated = $request->validate([
            'director_name' => ['required', 'string', 'min:3', 'max:255'],
            'acknowledge' => ['accepted'],
        ], [
            'director_name.required' => 'กรุณากรอกชื่อ-นามสกุลผู้อำนวยการสถานศึกษา',
            'director_name.min' => 'กรุณากรอกชื่อ-นามสกุลผู้อำนวยการสถานศึกษาให้ครบถ้วน',
            'acknowledge.accepted' => 'กรุณาติ๊กรับรองความถูกต้องของข้อมูลนักเรียนและครูผู้ควบคุมก่อนกดยืนยัน',
        ]);

        $groupId = $this->registrationGroupId();
        $this->service->confirm(
            $user,
            $groupId,
            (int) $user->school_id,
            $validated['director_name'],
            (string) $request->ip(),
            (string) $request->userAgent()
        );

        Session::flash('massage', 'ยืนยันข้อมูลนักเรียนและครูผู้ควบคุมเรียบร้อยแล้ว (ระบบล็อกการแก้ไขและบันทึกประวัติไว้แล้ว)');

        return redirect(url('area/data-confirmation'));
    }

    /** โรงเรียนกดยกเลิกการยืนยัน (เพื่อแก้ไขแล้วกลับมายืนยันใหม่) — เฉพาะช่วงที่เครือข่ายเปิดให้แก้ไข */
    public function cancel(Request $request): RedirectResponse
    {
        $user = Auth::user();
        if ((int) $user->position !== 0 || (int) $user->school_id <= 0) {
            abort(403, 'เฉพาะบัญชีโรงเรียนเท่านั้นที่สามารถยกเลิกการยืนยันข้อมูลได้');
        }

        $validated = $request->validate([
            'cancel_reason' => ['nullable', 'string', 'max:500'],
        ], [
            'cancel_reason.max' => 'เหตุผลต้องไม่เกิน 500 ตัวอักษร',
        ]);

        $groupId = $this->registrationGroupId();
        $this->service->cancel(
            $user,
            $groupId,
            (int) $user->school_id,
            $validated['cancel_reason'] ?? null,
            (string) $request->ip(),
            (string) $request->userAgent()
        );

        Session::flash('massage', 'ยกเลิกการยืนยันข้อมูลแล้ว สามารถแก้ไขรายชื่อนักเรียน/ครู และกลับมากดยืนยันใหม่ได้');

        return redirect(url('area/data-confirmation'));
    }

    /** API สำหรับเครือข่ายดูรายละเอียดรายชื่อและประวัติ Log การยืนยัน/ยกเลิกของโรงเรียนในเครือข่าย */
    public function schoolDetail(int $schoolId): JsonResponse
    {
        $user = Auth::user();
        $position = (int) $user->position;
        $groupId = $this->registrationGroupId();

        if ($position === 0 && (int) $user->school_id !== $schoolId) {
            abort(403);
        }
        if (! in_array($position, [0, 5], true) && $position < 10) {
            abort(403);
        }

        $inNetwork = School::inNetwork($groupId)->whereKey($schoolId)->exists()
            || \App\addschools_areas::where('school_schoolgroup', $groupId)->where('school', $schoolId)->exists();
        if (! $inNetwork) {
            abort(404);
        }

        $review = $this->service->schoolReviewData($groupId, $schoolId);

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
