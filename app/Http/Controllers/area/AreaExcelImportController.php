<?php

namespace App\Http\Controllers\area;

use App\Activities;
use App\Http\Controllers\Concerns\AuthorizesNetworkRegistration;
use App\Http\Controllers\Controller;
use App\Services\ExcelTemplateService;
use App\Services\NetworkExcelImportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Session;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AreaExcelImportController extends Controller
{
    use AuthorizesNetworkRegistration;

    public function __construct(
        private ExcelTemplateService $templates,
        private NetworkExcelImportService $importer,
    ) {
        $this->middleware('auth');
    }

    // ==================== ชุดที่ 1: นักเรียน & ครู (ทุกรายการพร้อมกัน) ====================

    public function allParticipantsTemplate(): StreamedResponse
    {
        $groupId = $this->registrationGroupId();
        $onlySchoolId = (int) Auth::user()->position === 0 ? (int) Auth::user()->school_id : null;
        if ($onlySchoolId !== null) {
            $this->authorizedRegistrationSchool($onlySchoolId);
        }

        $spreadsheet = $this->templates->buildAllParticipantsTemplate($groupId, $onlySchoolId);
        $suffix = $onlySchoolId !== null ? 'school_'.$onlySchoolId : 'network_'.$groupId;

        return $this->templates->downloadResponse($spreadsheet, 'template_all_participants_'.$suffix.'.xlsx');
    }

    public function allParticipantsPreview(Request $request): JsonResponse
    {
        $file = $this->validatedSpreadsheetFile($request);
        $groupId = $this->registrationGroupId();
        $onlySchoolId = (int) Auth::user()->position === 0 ? (int) Auth::user()->school_id : null;
        if ($onlySchoolId !== null) {
            $this->authorizedRegistrationSchool($onlySchoolId);
        }

        $result = $this->importer->previewAllParticipants(
            $file,
            $groupId,
            (int) Auth::id(),
            $onlySchoolId,
            $request->boolean('overwrite_duplicates')
        );

        return response()->json($result);
    }

    public function allParticipantsCommit(Request $request): JsonResponse
    {
        $token = $this->validatedToken($request);
        $groupId = $this->registrationGroupId();
        $onlySchoolId = (int) Auth::user()->position === 0 ? (int) Auth::user()->school_id : null;
        if ($onlySchoolId !== null) {
            $this->authorizedRegistrationSchool($onlySchoolId);
        }

        $result = $this->importer->commit(
            $token,
            NetworkExcelImportService::TYPE_ALL_PARTICIPANTS,
            $onlySchoolId ?? $groupId,
            $groupId,
            (int) Auth::id(),
            (string) $request->ip()
        );

        $msg = $this->formatCommitMessage('นำเข้าข้อมูลนักเรียน/ครู (ทุกรายการ) สำเร็จ', $result);
        Session::flash('massage', $msg);

        return response()->json(['ok' => true, 'message' => $msg, 'result' => $result]);
    }

    // ==================== ชุดที่ 2: กรรมการตัดสิน (ทุกรายการพร้อมกัน) ====================

    public function allJudgesTemplate(): StreamedResponse
    {
        $groupId = $this->registrationGroupId();
        $spreadsheet = $this->templates->buildAllJudgesTemplate($groupId);

        return $this->templates->downloadResponse($spreadsheet, 'template_all_judges_network_'.$groupId.'.xlsx');
    }

    public function allJudgesPreview(Request $request): JsonResponse
    {
        $file = $this->validatedSpreadsheetFile($request);
        $groupId = $this->registrationGroupId();

        $result = $this->importer->previewAllJudges(
            $file,
            $groupId,
            (int) Auth::id(),
            $request->boolean('overwrite_duplicates')
        );

        return response()->json($result);
    }

    public function allJudgesCommit(Request $request): JsonResponse
    {
        $token = $this->validatedToken($request);
        $groupId = $this->registrationGroupId();

        $result = $this->importer->commit(
            $token,
            NetworkExcelImportService::TYPE_ALL_JUDGES,
            $groupId,
            $groupId,
            (int) Auth::id(),
            (string) $request->ip()
        );

        $msg = $this->formatCommitMessage('นำเข้าข้อมูลกรรมการตัดสิน (ทุกรายการ) สำเร็จ', $result);
        Session::flash('massage', $msg);

        return response()->json(['ok' => true, 'message' => $msg, 'result' => $result]);
    }

    // ==================== 1. นักเรียน & ครูผู้ควบคุม (รายทีม) ====================

    public function participantsTemplate(int $teamId): StreamedResponse
    {
        $team = $this->authorizedRegistrationTeam($teamId);
        $activity = Activities::findOrFail((int) $team->school_activity);

        $spreadsheet = $this->templates->buildParticipantsTemplate($team, $activity);

        return $this->templates->downloadResponse($spreadsheet, 'template_participants_team_'.$team->id.'.xlsx');
    }

    public function participantsPreview(Request $request, int $teamId): JsonResponse
    {
        $file = $this->validatedSpreadsheetFile($request);
        $team = $this->authorizedRegistrationTeam($teamId);

        $result = $this->importer->previewParticipants(
            $file,
            $team,
            (int) Auth::id(),
            $request->boolean('overwrite_duplicates')
        );

        return response()->json($result);
    }

    public function participantsCommit(Request $request, int $teamId): JsonResponse
    {
        $token = $this->validatedToken($request);
        $team = $this->authorizedRegistrationTeam($teamId);

        $result = $this->importer->commit(
            $token,
            NetworkExcelImportService::TYPE_PARTICIPANTS,
            (int) $team->id,
            (int) $team->school_schoolgroup,
            (int) Auth::id(),
            (string) $request->ip()
        );

        $msg = $this->formatCommitMessage('นำเข้าข้อมูลผู้เข้าร่วมสำเร็จ', $result);
        Session::flash('massage', $msg);

        return response()->json(['ok' => true, 'message' => $msg, 'result' => $result]);
    }

    // ==================== 2. หลายโรงเรียนทั้งรายการ (เฉพาะเครือข่าย/แอดมิน) ====================

    public function activitySchoolsTemplate(int $activityId): StreamedResponse
    {
        $this->ensureNetworkBulkManager();
        $activity = Activities::findOrFail($activityId);
        $groupId = $this->registrationGroupId();

        $spreadsheet = $this->templates->buildActivitySchoolsTemplate($activity, $groupId);

        return $this->templates->downloadResponse($spreadsheet, 'template_activity_'.$activity->id.'_schools.xlsx');
    }

    public function activitySchoolsPreview(Request $request, int $activityId): JsonResponse
    {
        $this->ensureNetworkBulkManager();
        $file = $this->validatedSpreadsheetFile($request);
        $activity = Activities::findOrFail($activityId);
        $groupId = $this->registrationGroupId();

        $result = $this->importer->previewActivitySchools(
            $file,
            $activity,
            $groupId,
            (int) Auth::id(),
            $request->boolean('overwrite_duplicates')
        );

        return response()->json($result);
    }

    public function activitySchoolsCommit(Request $request, int $activityId): JsonResponse
    {
        $this->ensureNetworkBulkManager();
        $token = $this->validatedToken($request);
        $activity = Activities::findOrFail($activityId);
        $groupId = $this->registrationGroupId();

        $result = $this->importer->commit(
            $token,
            NetworkExcelImportService::TYPE_ACTIVITY_SCHOOLS,
            (int) $activity->id,
            $groupId,
            (int) Auth::id(),
            (string) $request->ip()
        );

        $msg = $this->formatCommitMessage('นำเข้าข้อมูลสำเร็จ', $result);
        Session::flash('massage', $msg);

        return response()->json(['ok' => true, 'message' => $msg, 'result' => $result]);
    }

    // ==================== 3. กรรมการตัดสิน (รายกิจกรรม) ====================

    public function judgesTemplate(int $activityId): StreamedResponse
    {
        $activity = Activities::findOrFail($activityId);

        $spreadsheet = $this->templates->buildJudgesTemplate($activity);

        return $this->templates->downloadResponse($spreadsheet, 'template_judges_activity_'.$activity->id.'.xlsx');
    }

    public function judgesPreview(Request $request, int $activityId): JsonResponse
    {
        $file = $this->validatedSpreadsheetFile($request);
        $activity = Activities::findOrFail($activityId);
        $groupId = $this->registrationGroupId();

        $result = $this->importer->previewJudges(
            $file,
            $activity,
            $groupId,
            (int) Auth::id(),
            $request->boolean('overwrite_duplicates')
        );

        return response()->json($result);
    }

    public function judgesCommit(Request $request, int $activityId): JsonResponse
    {
        $token = $this->validatedToken($request);
        $activity = Activities::findOrFail($activityId);
        $groupId = $this->registrationGroupId();

        $result = $this->importer->commit(
            $token,
            NetworkExcelImportService::TYPE_JUDGES,
            (int) $activity->id,
            $groupId,
            (int) Auth::id(),
            (string) $request->ip()
        );

        $msg = $this->formatCommitMessage('นำเข้าข้อมูลกรรมการตัดสินสำเร็จ', $result);
        Session::flash('massage', $msg);

        return response()->json(['ok' => true, 'message' => $msg, 'result' => $result]);
    }

    // ==================== 4. กรรมการดำเนินงาน ====================

    public function staffTemplate(): StreamedResponse
    {
        $groupId = $this->registrationGroupId();
        $spreadsheet = $this->templates->buildStaffTemplate($groupId);

        return $this->templates->downloadResponse($spreadsheet, 'template_staff_network_'.$groupId.'.xlsx');
    }

    public function staffPreview(Request $request): JsonResponse
    {
        $file = $this->validatedSpreadsheetFile($request);
        $groupId = $this->registrationGroupId();

        $result = $this->importer->previewStaff(
            $file,
            $groupId,
            (int) Auth::id(),
            $request->boolean('overwrite_duplicates')
        );

        return response()->json($result);
    }

    public function staffCommit(Request $request): JsonResponse
    {
        $token = $this->validatedToken($request);
        $groupId = $this->registrationGroupId();

        $result = $this->importer->commit(
            $token,
            NetworkExcelImportService::TYPE_STAFF,
            $groupId,
            $groupId,
            (int) Auth::id(),
            (string) $request->ip()
        );

        $msg = $this->formatCommitMessage('นำเข้าข้อมูลกรรมการดำเนินงานสำเร็จ', $result);
        Session::flash('massage', $msg);

        return response()->json(['ok' => true, 'message' => $msg, 'result' => $result]);
    }

    // ==================== Helpers ====================

    /** @param array{inserted:int, updated:int, created_teams:int, skipped_duplicates:int} $result */
    private function formatCommitMessage(string $prefix, array $result): string
    {
        $parts = [];
        if (($result['inserted'] ?? 0) > 0) {
            $parts[] = "เพิ่มใหม่ {$result['inserted']} รายการ";
        }
        if (($result['updated'] ?? 0) > 0) {
            $parts[] = "อัปเดตทับ {$result['updated']} รายการ";
        }

        $msg = $prefix.(empty($parts) ? '' : ' '.implode(', ', $parts));
        if (($result['created_teams'] ?? 0) > 0) {
            $msg .= " (สร้างทีมโรงเรียนใหม่ {$result['created_teams']} ทีม)";
        }
        if (($result['skipped_duplicates'] ?? 0) > 0) {
            $msg .= " (ข้ามซ้ำ {$result['skipped_duplicates']} รายการ)";
        }

        return $msg;
    }

    private function ensureNetworkBulkManager(): void
    {
        if (! in_array((int) Auth::user()?->position, [5, 10], true)) {
            abort(403, 'เฉพาะผู้ดูแลเครือข่ายหรือผู้ดูแลระบบเท่านั้นที่สามารถนำเข้าหลายโรงเรียนได้');
        }
    }

    private function validatedSpreadsheetFile(Request $request): \Illuminate\Http\UploadedFile
    {
        $request->validate([
            'file' => ['required', 'file', 'max:5120', 'mimes:xlsx,xls,csv,txt'],
        ], [
            'file.required' => 'กรุณาเลือกไฟล์ Excel ที่ต้องการนำเข้า',
            'file.max' => 'ขนาดไฟล์ต้องไม่เกิน 5 MB',
            'file.mimes' => 'รองรับเฉพาะไฟล์ Excel (.xlsx, .xls) หรือ .csv เท่านั้น',
        ]);

        $file = $request->file('file');
        $ext = strtolower((string) $file->getClientOriginalExtension());
        if (! in_array($ext, ['xlsx', 'xls', 'csv'], true)) {
            throw ValidationException::withMessages([
                'file' => 'รองรับเฉพาะไฟล์นามสกุล .xlsx, .xls หรือ .csv เท่านั้น',
            ]);
        }

        return $file;
    }

    private function validatedToken(Request $request): string
    {
        $validated = $request->validate([
            'import_token' => ['required', 'string', 'max:100'],
        ]);

        return $validated['import_token'];
    }
}
