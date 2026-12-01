<?php

namespace App\Http\Controllers;

use App\School;
use App\Schoolgroup;
use App\Services\SchoolParticipationService;

/** ผู้ดูแลเครือข่ายเปิด/ปิดการเข้าร่วมการแข่งขันของโรงเรียนในเครือข่ายตนเอง (เฉพาะครั้งที่เปิดอยู่) */
class NetworkSchoolParticipationController extends Controller
{
    private function networkId(): int
    {
        return (int) request()->attributes->get('schoolgroup_id');
    }

    public function index()
    {
        $networkId = $this->networkId();

        return view('area.school-participation', [
            'schools' => School::inNetwork($networkId)->orderBy('school_name')->get(),
            'networkId' => $networkId,
            'networkName' => Schoolgroup::find($networkId)->schoolgroup_name ?? '',
            'excludedIds' => School::excludedIds(),
        ]);
    }

    public function toggle(SchoolParticipationService $service, $id)
    {
        // ปิดได้เฉพาะโรงเรียนที่สังกัดหลักอยู่ในเครือข่ายนี้ (โรงเรียนที่สังกัดหลายเครือข่ายให้แอดมินเขตจัดการ)
        $school = School::inNetwork($this->networkId())->where('school_group', $this->networkId())->findOrFail((int) $id);
        [$ok, $message] = $service->toggle($school);

        return redirect(url('area/schoolparticipation'))->with($ok ? 'massage' : 'error', $message);
    }
}
