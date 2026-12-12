<?php

namespace App\Http\Controllers\Concerns;

use App\addschools_areas;
use App\addstudents_areas;
use App\School;
use App\Services\SchoolDataConfirmationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Session;

trait AuthorizesNetworkRegistration
{
    private function registrationGroupId(): int
    {
        return (int) (request()->attributes->get('schoolgroup_id') ?: Auth::user()?->schoolgroup);
    }

    private function authorizedRegistrationSchool(int $schoolId): School
    {
        $query = School::participating()->whereKey($schoolId)->inNetwork($this->registrationGroupId());
        if ((int) Auth::user()->position === 0) {
            $query->whereKey((int) Auth::user()->school_id);
        }

        $school = $query->first();
        if (! $school) {
            $this->logDeniedNetworkAccess('school', $schoolId);
            abort(404);
        }

        return $school;
    }

    private function authorizedRegistrationTeam(int $teamId): addschools_areas
    {
        $query = addschools_areas::whereKey($teamId)
            ->where('school_schoolgroup', $this->registrationGroupId());
        if ((int) Auth::user()->position === 0) {
            $query->where('school', (int) Auth::user()->school_id);
        }

        $team = $query->first();
        if (! $team) {
            $this->logDeniedNetworkAccess('team', $teamId);
            abort(404);
        }

        return $team;
    }

    private function authorizedRegistrationPerson(int $personId): addstudents_areas
    {
        $person = addstudents_areas::find($personId);
        if (! $person) {
            $this->logDeniedNetworkAccess('person', $personId);
            abort(404);
        }
        $this->authorizedRegistrationTeam((int) $person->school);

        return $person;
    }

    private function logDeniedNetworkAccess(string $resource, int $id): void
    {
        Log::warning('Denied cross-school network data access', [
            'user_id' => Auth::id(),
            'ip' => request()->ip(),
            'resource' => $resource,
            'resource_id' => $id,
            'school_id' => Auth::user()?->school_id,
            'schoolgroup_id' => $this->registrationGroupId(),
        ]);
    }

    /** ตรวจล็อกกรณีโรงเรียนยืนยันข้อมูลแล้ว: ห้ามเพิ่ม/แก้ไข/ลบจนกว่าจะยกเลิกการยืนยัน */
    private function blockIfSchoolConfirmed(int $schoolgroupId, int $schoolId): ?RedirectResponse
    {
        if (! app(SchoolDataConfirmationService::class)->isConfirmed($schoolgroupId, $schoolId)) {
            return null;
        }

        Session::flash('error', 'โรงเรียนนี้ยืนยันข้อมูลแล้ว ไม่สามารถเพิ่ม แก้ไข หรือลบรายชื่อนักเรียน/ครูได้ กรุณายกเลิกการยืนยันในเมนู "ยืนยันข้อมูล" ก่อน');

        return redirect()->back();
    }
}
