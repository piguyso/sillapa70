@extends('layouts.apparea')

@section('content')
@php
    $school = $review['school'];
    $schoolgroup = $review['schoolgroup'];
    $confirmation = $review['confirmation'];
    $isConfirmed = $review['is_confirmed'];
    $summary = $review['summary'];
    $items = $review['items'];
    $logs = $review['logs'];
    $schoolNetworks = $review['school_networks'];
    $hasEntries = $summary['teams_count'] > 0;
@endphp

<div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8 font-sarabun text-slate-800 space-y-6">
    {{-- Header --}}
    <div class="rounded-3xl shadow-xl p-6 sm:p-8 text-white relative overflow-hidden" style="background: linear-gradient(135deg, var(--ui-secondary, #0f172a), var(--ui-primary, #059669));">
        <div class="relative z-10 flex flex-col md:flex-row md:items-center md:justify-between gap-4">
            <div class="space-y-1">
                <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-white/15 text-xs font-bold">
                    <i class="ri-shield-check-line"></i> ระบบยืนยันข้อมูลก่อนโอนไประดับเขตพื้นที่
                </div>
                <h1 class="text-2xl sm:text-3xl font-black text-white leading-tight">ยืนยันข้อมูลนักเรียนและครูผู้ควบคุม</h1>
                <p class="text-sm text-white/90">
                    {{ $school->school_name }}
                    @if($school->school_code)
                        ({{ $school->school_code }})
                    @endif
                    — {{ $schoolgroup->schoolgroup_name }}
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-2 shrink-0">
                <a href="{{ url('area/areasubjectgroup/'.$groupId) }}" class="ui-btn ui-btn-secondary text-xs whitespace-nowrap">
                    <i class="ri-edit-box-line"></i> ไปหน้าบันทึกรายชื่อนักเรียน/ครู
                </a>
            </div>
        </div>
        <i class="ri-verified-badge-line absolute -right-6 -bottom-8 text-[10rem] opacity-10"></i>
    </div>

    {{-- กรณีโรงเรียนสังกัดหลายเครือข่าย ให้สลับตรวจและยืนยันแยกเครือข่ายได้ --}}
    @if($schoolNetworks->count() > 1)
        <div class="p-4 rounded-2xl bg-sky-50 border border-sky-200 flex flex-wrap items-center justify-between gap-3">
            <div class="text-xs sm:text-sm font-bold text-sky-900">
                <i class="ri-exchange-line mr-1"></i> โรงเรียนของท่านสังกัดหลายเครือข่าย กรุณาตรวจสอบและยืนยันข้อมูลแยกตามแต่ละเครือข่าย:
            </div>
            <div class="flex flex-wrap items-center gap-2">
                @foreach($schoolNetworks as $net)
                    <a href="{{ url('area/data-confirmation?network='.$net->id) }}"
                       class="px-3 py-1.5 rounded-xl text-xs font-bold transition {{ (int) $net->id === (int) $groupId ? 'text-white shadow-sm' : 'bg-white text-slate-700 border border-slate-200 hover:bg-slate-100' }}"
                       @if((int) $net->id === (int) $groupId) style="background-color: var(--ui-primary, #059669);" @endif>
                        {{ $net->schoolgroup_name }}
                    </a>
                @endforeach
            </div>
        </div>
    @endif

    {{-- แบนเนอร์แจ้งเตือนสถานะปัจจุบัน --}}
    @if($isConfirmed)
        <div class="p-5 rounded-3xl bg-emerald-50 border-2 border-emerald-200 flex flex-col md:flex-row md:items-center justify-between gap-4">
            <div class="flex items-start gap-3">
                <div class="w-11 h-11 rounded-2xl bg-emerald-600 text-white flex items-center justify-center shrink-0">
                    <i class="ri-checkbox-circle-fill text-2xl"></i>
                </div>
                <div>
                    <h2 class="text-base sm:text-lg font-black text-emerald-900">โรงเรียนยืนยันข้อมูลนักเรียนและครูผู้ควบคุมเรียบร้อยแล้ว</h2>
                    <p class="text-sm text-emerald-800 mt-0.5">
                        ผู้ยืนยัน (ผอ.): <strong>{{ $confirmation->director_name }}</strong>
                        • ยืนยันเมื่อ <strong>{{ \App\Services\SchoolDataConfirmationService::formatThaiDateTime($confirmation->confirmed_at) }}</strong>
                    </p>
                    <p class="text-xs text-emerald-700 mt-1">
                        ระบบล็อกการเพิ่ม/แก้ไข/ลบรายชื่อนักเรียนและครูของโรงเรียนไว้แล้ว หากต้องการแก้ไขกรุณากด "ยกเลิกการยืนยัน" ด้านล่างก่อน (ในช่วงที่เครือข่ายเปิดให้แก้ไข)
                    </p>
                </div>
            </div>
            <span class="px-4 py-1.5 rounded-full bg-emerald-600 text-white text-xs font-black whitespace-nowrap self-start md:self-center">
                <i class="ri-lock-2-line mr-1"></i> ยืนยันแล้ว
            </span>
        </div>
    @else
        <div class="p-5 rounded-3xl {{ $hasEntries ? 'bg-amber-50 border-2 border-amber-300' : 'bg-slate-50 border border-slate-200' }} flex items-start gap-3">
            <div class="w-11 h-11 rounded-2xl {{ $hasEntries ? 'bg-amber-500 text-white' : 'bg-slate-400 text-white' }} flex items-center justify-center shrink-0">
                <i class="{{ $hasEntries ? 'ri-error-warning-fill' : 'ri-information-fill' }} text-2xl"></i>
            </div>
            <div class="space-y-1">
                @if($hasEntries)
                    <h2 class="text-base sm:text-lg font-black text-amber-900">
                        {{ $confirmation && $confirmation->status === 'cancelled' ? 'ยกเลิกการยืนยันข้อมูลแล้ว — กรุณาตรวจสอบและกดยืนยันใหม่อีกครั้ง' : 'โรงเรียนยังไม่ได้ยืนยันข้อมูล' }}
                    </h2>
                    <p class="text-sm text-amber-800 font-bold">
                        แจ้งเตือนสำคัญ: หากโรงเรียนไม่ยืนยันข้อมูล จะไม่สามารถโอนข้อมูลเข้าแข่งขันระดับเขตพื้นที่ได้ทั้งหมด
                    </p>
                    <p class="text-xs text-amber-700">
                        กรุณาตรวจสอบรายชื่อนักเรียนและครูผู้ควบคุมทุกรายการด้านล่างให้ถูกต้อง แล้วให้ผู้อำนวยการสถานศึกษาพิมพ์ชื่อ-นามสกุลเพื่อกดยืนยัน
                    </p>
                    @if($confirmation && $confirmation->status === 'cancelled')
                        <p class="text-xs text-amber-900 bg-white/70 px-3 py-1.5 rounded-xl inline-block mt-1">
                            ยกเลิกล่าสุดเมื่อ {{ \App\Services\SchoolDataConfirmationService::formatThaiDateTime($confirmation->cancelled_at) }}
                            @if($confirmation->cancel_reason)
                                • เหตุผล: {{ $confirmation->cancel_reason }}
                            @endif
                        </p>
                    @endif
                @else
                    <h2 class="text-base sm:text-lg font-black text-slate-800">ยังไม่มีรายการแข่งขันที่ลงทะเบียนในเครือข่ายนี้</h2>
                    <p class="text-xs text-slate-600">หากโรงเรียนส่งนักเรียนเข้าแข่งขัน กรุณาไปบันทึกรายชื่อให้เรียบร้อยก่อนแล้วจึงกลับมายืนยันข้อมูลในหน้านี้</p>
                @endif
            </div>
        </div>
    @endif

    {{-- แจ้งเตือนหากเครือข่ายปิดช่วงเวลาแก้ไข --}}
    @if(!$canAct)
        <div class="p-4 rounded-2xl bg-red-50 border border-red-200 text-red-800 text-xs sm:text-sm font-bold flex items-center gap-2.5">
            <i class="ri-time-line text-xl shrink-0"></i>
            <span>ขณะนี้ผู้ดูแลเครือข่ายปิดช่วงเวลาการแก้ไขข้อมูลของโรงเรียนแล้ว ไม่สามารถกดยืนยันหรือยกเลิกการยืนยันได้ กรุณาติดต่อผู้ดูแลเครือข่ายหากจำเป็นต้องแก้ไข</span>
        </div>
    @endif

    {{-- การ์ดสรุป 4 ช่อง --}}
    <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
        <div class="bg-white rounded-2xl border border-slate-200 p-4 text-center shadow-sm">
            <p class="text-xs font-bold text-slate-500">รายการแข่งขันที่ส่ง</p>
            <p class="text-3xl font-black text-slate-800 mt-1">{{ number_format($summary['activities_count']) }}</p>
            <p class="text-[11px] text-slate-400">รายการ</p>
        </div>
        <div class="bg-white rounded-2xl border border-slate-200 p-4 text-center shadow-sm">
            <p class="text-xs font-bold text-slate-500">จำนวนทีม</p>
            <p class="text-3xl font-black text-slate-800 mt-1">{{ number_format($summary['teams_count']) }}</p>
            <p class="text-[11px] text-slate-400">ทีม</p>
        </div>
        <div class="bg-white rounded-2xl border border-emerald-200 p-4 text-center shadow-sm">
            <p class="text-xs font-bold text-emerald-700">นักเรียน</p>
            <p class="text-3xl font-black text-emerald-700 mt-1">{{ number_format($summary['students_count']) }}</p>
            <p class="text-[11px] text-emerald-600">คน</p>
        </div>
        <div class="bg-white rounded-2xl border border-sky-200 p-4 text-center shadow-sm">
            <p class="text-xs font-bold text-sky-700">ครูผู้ควบคุม</p>
            <p class="text-3xl font-black text-sky-700 mt-1">{{ number_format($summary['teachers_count']) }}</p>
            <p class="text-[11px] text-sky-600">คน</p>
        </div>
    </div>

    @if($summary['empty_teams_count'] > 0)
        <div class="p-4 rounded-2xl bg-red-50 border border-red-200 text-red-700 text-xs sm:text-sm font-bold flex items-center gap-2.5">
            <i class="ri-alert-fill text-lg shrink-0"></i>
            <span>พบทีมที่ลงทะเบียนไว้แต่ยังไม่มีรายชื่อนักเรียนหรือครู จำนวน {{ $summary['empty_teams_count'] }} ทีม (แถบสีแดงในตารางด้านล่าง) กรุณาเพิ่มรายชื่อหรือลบทีมว่างออกก่อนยืนยัน</span>
        </div>
    @endif

    {{-- ตารางรายการแข่งขันและรายชื่อนักเรียน / ครูผู้ควบคุม เพื่อให้ ผอ. ตรวจสอบ --}}
    <div class="bg-white rounded-3xl border border-slate-200 shadow-sm overflow-hidden">
        <div class="px-6 py-4 bg-slate-50 border-b border-slate-200 flex flex-wrap items-center justify-between gap-2">
            <h3 class="text-base font-black text-slate-800">
                <i class="ri-file-list-3-line mr-1" style="color: var(--ui-primary, #059669);"></i>
                รายการแข่งขันและรายชื่อนักเรียน / ครูผู้ควบคุม สำหรับตรวจสอบความถูกต้อง
            </h3>
            <span class="text-xs font-bold text-slate-500">เฉพาะข้อมูลนักเรียนและครูผู้ควบคุมของโรงเรียน</span>
        </div>

        @if(empty($items))
            <div class="p-10 text-center text-slate-400 font-bold text-sm">
                ยังไม่มีรายการแข่งขันที่ลงทะเบียนในเครือข่ายนี้
            </div>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-sm text-left border-collapse">
                    <thead class="bg-slate-100 text-slate-600 text-xs uppercase">
                        <tr>
                            <th class="px-4 py-3 font-black text-center whitespace-nowrap w-14">ลำดับ</th>
                            <th class="px-4 py-3 font-black">กลุ่มสาระ / รายการแข่งขัน</th>
                            <th class="px-4 py-3 font-black">รายชื่อนักเรียน</th>
                            <th class="px-4 py-3 font-black">รายชื่อครูผู้ควบคุม</th>
                            <th class="px-4 py-3 font-black text-center whitespace-nowrap">ผลการแข่งขัน</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach($items as $idx => $item)
                            <tr class="{{ $item['is_empty'] ? 'bg-red-50/60' : 'hover:bg-slate-50/70' }} align-top">
                                <td class="px-4 py-3 text-center font-black text-slate-500">{{ $idx + 1 }}</td>
                                <td class="px-4 py-3">
                                    <div class="font-bold text-slate-800">
                                        {{ $item['activity_name'] }}
                                        @if($item['class_name'])
                                            <span class="text-slate-500 font-semibold">({{ $item['class_name'] }})</span>
                                        @endif
                                    </div>
                                    <div class="text-xs text-slate-500 mt-0.5 flex flex-wrap items-center gap-2">
                                        <span>{{ $item['subject_name'] }}</span>
                                        <span class="px-2 py-0.5 rounded-full bg-slate-100 text-slate-600 font-bold">ทีมที่ {{ $item['team_no'] }}</span>
                                        @if($item['is_empty'])
                                            <span class="px-2 py-0.5 rounded-full bg-red-100 text-red-700 font-black">ยังไม่มีรายชื่อ</span>
                                        @endif
                                    </div>
                                </td>
                                <td class="px-4 py-3">
                                    @if(!empty($item['students']))
                                        <ol class="list-decimal list-inside space-y-0.5 text-slate-700 text-xs sm:text-sm">
                                            @foreach($item['students'] as $st)
                                                <li>{{ $st }}</li>
                                            @endforeach
                                        </ol>
                                    @else
                                        <span class="text-xs font-bold text-red-500">ไม่มีรายชื่อนักเรียน</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3">
                                    @if(!empty($item['teachers']))
                                        <ol class="list-decimal list-inside space-y-0.5 text-slate-700 text-xs sm:text-sm">
                                            @foreach($item['teachers'] as $tc)
                                                <li>{{ $tc }}</li>
                                            @endforeach
                                        </ol>
                                    @else
                                        <span class="text-xs text-slate-400">ไม่มีรายชื่อครูผู้ควบคุม</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-center">
                                    @if(!$item['result_announced'])
                                        <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-slate-100 text-slate-600 font-bold text-xs whitespace-nowrap">
                                            <i class="ri-time-line"></i> รอประกาศ
                                        </span>
                                    @else
                                        @php
                                            $badgeStyle = match ($item['result_badge']) {
                                                'gold' => 'background-color: #fef3c7; color: #92400e; border: 1px solid #fcd34d;',
                                                'silver' => 'background-color: #f1f5f9; color: #334155; border: 1px solid #cbd5e1;',
                                                'bronze' => 'background-color: #ffedd5; color: #9a3412; border: 1px solid #fdba74;',
                                                'no_contest' => 'background-color: #e0f2fe; color: #075985; border: 1px solid #7dd3fc;',
                                                'absent' => 'background-color: #fee2e2; color: #b91c1c; border: 1px solid #fca5a5;',
                                                default => 'background-color: #ecfdf5; color: #065f46; border: 1px solid #a7f3d0;',
                                            };
                                        @endphp
                                        <div class="inline-flex flex-col items-center gap-1">
                                            <span class="px-2.5 py-1 rounded-full font-black text-xs whitespace-nowrap" style="{{ $badgeStyle }}">
                                                {{ $item['result_label'] }}
                                            </span>
                                            @if($item['score_text'] !== null)
                                                <span class="text-[11px] font-bold text-slate-600 whitespace-nowrap">คะแนน {{ $item['score_text'] }}</span>
                                            @endif
                                            @if($item['is_representative'])
                                                <span class="px-2 py-0.5 rounded-full text-[10px] font-black whitespace-nowrap" style="background-color: #dcfce7; color: #166534;">
                                                    <i class="ri-award-fill"></i> ตัวแทนระดับเขต
                                                </span>
                                            @endif
                                        </div>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>

    {{-- กล่องดำเนินการ ยืนยัน / ยกเลิกการยืนยัน --}}
    @if($hasEntries)
        <div class="bg-white rounded-3xl border border-slate-200 shadow-sm p-6 space-y-4">
            @if(!$isConfirmed)
                <h3 class="text-base font-black text-slate-800 flex items-center gap-2">
                    <i class="ri-user-follow-line text-xl" style="color: var(--ui-primary, #059669);"></i>
                    การยืนยันข้อมูลโดยผู้อำนวยการสถานศึกษา (ไม่ต้องเซ็น)
                </h3>

                <form id="school-confirm-form" method="POST" action="{{ url('area/data-confirmation/confirm') }}" class="space-y-4">
                    @csrf
                    <div class="max-w-xl">
                        <x-form.input
                            name="director_name"
                            label="ชื่อ-นามสกุล ผู้อำนวยการสถานศึกษา (พิมพ์ชื่อเพื่อยืนยัน)"
                            placeholder="เช่น นายสมชาย ใจดี"
                            :value="old('director_name', $confirmation?->director_name)"
                            :disabled="!$canAct"
                            required
                        />
                    </div>

                    <label class="flex items-start gap-2.5 cursor-pointer select-none p-3.5 rounded-2xl bg-slate-50 border border-slate-200">
                        <input
                            type="checkbox"
                            name="acknowledge"
                            id="acknowledge"
                            value="1"
                            {{ old('acknowledge') ? 'checked' : '' }}
                            @disabled(!$canAct)
                            class="w-4 h-4 mt-0.5 rounded border-slate-300 shrink-0"
                            style="accent-color: var(--ui-primary, #059669);"
                        >
                        <span class="text-xs sm:text-sm font-bold text-slate-700 leading-relaxed">
                            ข้าพเจ้าได้ตรวจสอบรายชื่อนักเรียนและครูผู้ควบคุมทุกรายการแข่งขันข้างต้นจำนวน {{ number_format($summary['activities_count']) }} รายการ (นักเรียน {{ number_format($summary['students_count']) }} คน, ครูผู้ควบคุม {{ number_format($summary['teachers_count']) }} คน) แล้ว ขอรับรองว่าถูกต้องครบถ้วน
                        </span>
                    </label>
                    @error('acknowledge')
                        <p class="ui-error">{{ $message }}</p>
                    @enderror

                    <div class="flex flex-wrap items-center gap-3 pt-1">
                        <x-form.button
                            type="button"
                            variant="primary"
                            id="btn-submit-confirm"
                            :disabled="!$canAct"
                            class="{{ !$canAct ? 'opacity-50 cursor-not-allowed' : '' }}"
                        >
                            <i class="ri-checkbox-circle-line"></i> ยืนยันข้อมูล
                        </x-form.button>
                        <span class="text-xs text-slate-500">ระบบจะบันทึกวัน-เวลา ชื่อผู้อำนวยการ และล็อกการแก้ไขข้อมูลโดยอัตโนมัติ</span>
                    </div>
                </form>
            @else
                <div class="flex flex-col md:flex-row md:items-start justify-between gap-4">
                    <div class="space-y-1">
                        <h3 class="text-base font-black text-slate-800 flex items-center gap-2">
                            <i class="ri-arrow-go-back-line text-amber-600 text-xl"></i>
                            ต้องการแก้ไขข้อมูลนักเรียนหรือครูผู้ควบคุม?
                        </h3>
                        <p class="text-xs sm:text-sm text-slate-600">
                            หากพบข้อผิดพลาด สามารถกด <strong>"ยกเลิกการยืนยัน"</strong> เพื่อปลดล็อกและกลับไปแก้ไขรายชื่อได้ แล้วค่อยกลับมากดยืนยันใหม่อีกครั้ง (ระบบจะเก็บประวัติ Log ทั้งหมดไว้ทุกครั้ง)
                        </p>
                    </div>
                </div>

                <form id="school-cancel-form" method="POST" action="{{ url('area/data-confirmation/cancel') }}" class="space-y-3 pt-2 border-t border-slate-100">
                    @csrf
                    <div class="max-w-xl">
                        <x-form.input
                            name="cancel_reason"
                            label="เหตุผลในการยกเลิกการยืนยัน (ระบุเพื่อให้ตรวจสอบย้อนหลังได้)"
                            placeholder="เช่น แก้ไขตัวสะกดชื่อนักเรียน / เปลี่ยนตัวครูผู้ควบคุม"
                            :value="old('cancel_reason')"
                            :disabled="!$canAct"
                        />
                    </div>
                    <div class="flex flex-wrap items-center gap-3">
                        <x-form.button
                            type="button"
                            variant="danger"
                            id="btn-submit-cancel"
                            :disabled="!$canAct"
                            class="{{ !$canAct ? 'opacity-50 cursor-not-allowed' : '' }}"
                        >
                            <i class="ri-close-circle-line"></i> ยกเลิกการยืนยันข้อมูล
                        </x-form.button>
                    </div>
                </form>
            @endif
        </div>
    @endif

    {{-- ตารางประวัติ Log การยืนยัน / ยกเลิกทั้งหมด --}}
    <div class="bg-white rounded-3xl border border-slate-200 shadow-sm overflow-hidden">
        <div class="px-6 py-4 bg-slate-50 border-b border-slate-200 flex items-center justify-between gap-2">
            <h3 class="text-base font-black text-slate-800">
                <i class="ri-history-line mr-1" style="color: var(--ui-primary, #059669);"></i>
                ประวัติการยืนยันและยกเลิกข้อมูลทั้งหมด ({{ $logs->count() }} รายการ)
            </h3>
            <span class="text-xs text-slate-500">บันทึกถาวรไม่สามารถลบได้</span>
        </div>

        @if($logs->isEmpty())
            <div class="p-8 text-center text-slate-400 font-bold text-sm">
                ยังไม่มีประวัติการยืนยันหรือยกเลิกข้อมูล
            </div>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-xs sm:text-sm text-left border-collapse">
                    <thead class="bg-slate-100 text-slate-600 text-xs">
                        <tr>
                            <th class="px-4 py-3 font-black whitespace-nowrap">วัน-เวลา</th>
                            <th class="px-4 py-3 font-black text-center whitespace-nowrap">การกระทำ</th>
                            <th class="px-4 py-3 font-black">ชื่อผู้อำนวยการ</th>
                            <th class="px-4 py-3 font-black">ข้อมูล ณ เวลานั้น / เหตุผล</th>
                            <th class="px-4 py-3 font-black whitespace-nowrap">บัญชีผู้ใช้ / IP</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach($logs as $log)
                            <tr>
                                <td class="px-4 py-3 whitespace-nowrap font-semibold text-slate-700">
                                    {{ \App\Services\SchoolDataConfirmationService::formatThaiDateTime($log->created_at) }}
                                </td>
                                <td class="px-4 py-3 text-center whitespace-nowrap">
                                    @if($log->action === 'confirmed')
                                        <span class="px-2.5 py-1 rounded-full bg-emerald-100 text-emerald-700 font-black text-xs">ยืนยันข้อมูล</span>
                                    @else
                                        <span class="px-2.5 py-1 rounded-full bg-amber-100 text-amber-800 font-black text-xs">ยกเลิกการยืนยัน</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3 font-bold text-slate-800">{{ $log->director_name }}</td>
                                <td class="px-4 py-3 text-slate-600">
                                    @if($log->reason)
                                        <div class="font-semibold text-amber-900">เหตุผล: {{ $log->reason }}</div>
                                    @endif
                                    @if(is_array($log->snapshot_summary))
                                        <div class="text-xs text-slate-400">
                                            รายการ {{ $log->snapshot_summary['activities_count'] ?? 0 }} |
                                            ทีม {{ $log->snapshot_summary['teams_count'] ?? 0 }} |
                                            นักเรียน {{ $log->snapshot_summary['students_count'] ?? 0 }} |
                                            ครู {{ $log->snapshot_summary['teachers_count'] ?? 0 }}
                                        </div>
                                    @endif
                                </td>
                                <td class="px-4 py-3 whitespace-nowrap text-xs text-slate-500">
                                    {{ $log->actor_username ?: '-' }}
                                    <div class="text-[11px] text-slate-400">{{ $log->ip_address ?: '-' }}</div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const confirmBtn = document.getElementById('btn-submit-confirm');
    if (confirmBtn) {
        confirmBtn.addEventListener('click', function () {
            const form = document.getElementById('school-confirm-form');
            const nameInput = document.getElementById('director_name');
            const ack = document.getElementById('acknowledge');
            const directorName = (nameInput?.value || '').trim();

            if (directorName.length < 3) {
                appAlert('กรุณากรอกชื่อ-นามสกุลผู้อำนวยการสถานศึกษาให้ครบถ้วนก่อนกดยืนยัน', { title: 'ข้อมูลไม่ครบถ้วน' });
                nameInput?.focus();
                return;
            }
            if (!ack?.checked) {
                appAlert('กรุณาติ๊กช่องรับรองความถูกต้องของข้อมูลนักเรียนและครูผู้ควบคุมก่อนกดยืนยัน', { title: 'กรุณารับรองข้อมูล' });
                return;
            }

            appConfirm(
                `ยืนยันความถูกต้องของข้อมูลนักเรียนและครูผู้ควบคุมในนาม "${directorName}" ใช่หรือไม่? (หลังยืนยันระบบจะล็อกการแก้ไขจนกว่าจะกดยกเลิกการยืนยัน)`,
                { title: 'ยืนยันข้อมูลโรงเรียน', confirmText: 'ยืนยันข้อมูล', danger: false }
            ).then(function (ok) {
                if (ok) form.submit();
            });
        });
    }

    const cancelBtn = document.getElementById('btn-submit-cancel');
    if (cancelBtn) {
        cancelBtn.addEventListener('click', function () {
            const form = document.getElementById('school-cancel-form');
            appConfirm(
                'ต้องการยกเลิกการยืนยันข้อมูลเพื่อปลดล็อกการแก้ไขใช่หรือไม่? ระบบจะเก็บประวัติการยกเลิกไว้ใน Log และต้องกลับมากดยืนยันใหม่ก่อนโอนข้อมูล',
                { title: 'ยืนยันการยกเลิก', confirmText: 'ยกเลิกการยืนยัน', danger: true }
            ).then(function (ok) {
                if (ok) form.submit();
            });
        });
    }
});
</script>
@endsection
