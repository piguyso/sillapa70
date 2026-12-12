@extends('layouts.apparea')

@section('content')
@php
    $schoolgroup = $network['schoolgroup'];
    $schools = $network['schools'];
@endphp

<div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8 font-sarabun text-slate-800 space-y-6">
    {{-- Header --}}
    <div class="rounded-3xl shadow-xl p-6 sm:p-8 text-white relative overflow-hidden" style="background: linear-gradient(135deg, var(--ui-secondary, #0f172a), var(--ui-primary, #059669));">
        <div class="relative z-10 flex flex-col md:flex-row md:items-center md:justify-between gap-4">
            <div class="space-y-1">
                <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-white/15 text-xs font-bold">
                    <i class="ri-shield-check-line"></i> ติดตามสถานะการยืนยันข้อมูลระดับเครือข่าย
                </div>
                <h1 class="text-2xl sm:text-3xl font-black text-white leading-tight">ยืนยันข้อมูล — {{ $schoolgroup->schoolgroup_name }}</h1>
                <p class="text-sm text-white/90">
                    ตรวจสอบรายชื่อโรงเรียนที่ยืนยันข้อมูลนักเรียนและครูผู้ควบคุมแล้ว และโรงเรียนที่ยังไม่ยืนยัน
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-2 shrink-0">
                <a href="{{ url('area/schoolparticipation') }}" class="ui-btn ui-btn-secondary text-xs whitespace-nowrap">
                    <i class="ri-community-line"></i> จัดการโรงเรียนที่เข้าร่วม
                </a>
            </div>
        </div>
        <i class="ri-building-2-line absolute -right-6 -bottom-8 text-[10rem] opacity-10"></i>
    </div>

    {{-- ข้อความแจ้งเตือนสำคัญของเครือข่าย --}}
    @if($network['has_entries'] && $network['ready'])
        <div class="p-5 rounded-3xl bg-emerald-50 border-2 border-emerald-200 flex items-start gap-3">
            <div class="w-11 h-11 rounded-2xl bg-emerald-600 text-white flex items-center justify-center shrink-0">
                <i class="ri-checkbox-circle-fill text-2xl"></i>
            </div>
            <div>
                <h2 class="text-base sm:text-lg font-black text-emerald-900">
                    โรงเรียนในเครือข่ายยืนยันข้อมูลครบทั้งหมดแล้ว ({{ $network['confirmed_schools'] }} / {{ $network['required_schools'] }} โรงเรียน)
                </h2>
                <p class="text-xs sm:text-sm text-emerald-700 mt-0.5">
                    ยืนยันครบเมื่อ {{ $network['latest_confirmed_at_text'] }} — กรุณาประกาศผลการแข่งขันให้ครบทุกรายการที่มีการลงรายชื่อไว้ เพื่อให้เขตพื้นที่สามารถโอนข้อมูลได้
                </p>
            </div>
        </div>
    @else
        <div class="p-5 rounded-3xl bg-amber-50 border-2 border-amber-300 flex items-start gap-3">
            <div class="w-11 h-11 rounded-2xl bg-amber-500 text-white flex items-center justify-center shrink-0">
                <i class="ri-error-warning-fill text-2xl"></i>
            </div>
            <div class="space-y-1">
                <h2 class="text-base sm:text-lg font-black text-amber-900">
                    แจ้งเตือนสำคัญ: หากโรงเรียนไม่ยืนยันข้อมูลให้ครบ จะไม่สามารถโอนข้อมูลเข้าแข่งขันระดับเขตพื้นที่ได้ทั้งหมด
                </h2>
                <p class="text-xs sm:text-sm text-amber-800">
                    @if($network['unconfirmed_schools'] > 0)
                        ขณะนี้มีโรงเรียนที่ลงทะเบียนแข่งขันแต่ยังไม่ยืนยันข้อมูลจำนวน <strong>{{ $network['unconfirmed_schools'] }} โรงเรียน</strong> (โรงเรียนสามารถกดยืนยันได้เฉพาะช่วงเวลาที่เครือข่ายเปิดให้แก้ไขข้อมูล)
                    @else
                        ยังไม่มีโรงเรียนที่ลงทะเบียนรายการแข่งขันในเครือข่ายนี้
                    @endif
                </p>
            </div>
        </div>
    @endif

    {{-- การ์ดสรุป 4 ช่อง --}}
    <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
        <div class="bg-white rounded-2xl border border-slate-200 p-4 text-center shadow-sm">
            <p class="text-xs font-bold text-slate-500">โรงเรียนที่ต้องยืนยัน</p>
            <p class="text-3xl font-black text-slate-800 mt-1">{{ number_format($network['required_schools']) }}</p>
            <p class="text-[11px] text-slate-400">จากทั้งหมด {{ number_format($network['total_schools']) }} โรงเรียน</p>
        </div>
        <div class="bg-white rounded-2xl border border-emerald-200 p-4 text-center shadow-sm">
            <p class="text-xs font-bold text-emerald-700">ยืนยันแล้ว</p>
            <p class="text-3xl font-black text-emerald-700 mt-1">{{ number_format($network['confirmed_schools']) }}</p>
            <p class="text-[11px] text-emerald-600">โรงเรียน</p>
        </div>
        <div class="bg-white rounded-2xl border border-red-200 p-4 text-center shadow-sm">
            <p class="text-xs font-bold text-red-700">ยังไม่ยืนยัน</p>
            <p class="text-3xl font-black text-red-600 mt-1">{{ number_format($network['unconfirmed_schools']) }}</p>
            <p class="text-[11px] text-red-500">โรงเรียน</p>
        </div>
        <div class="bg-white rounded-2xl border border-slate-200 p-4 text-center shadow-sm">
            <p class="text-xs font-bold text-slate-500">ความคืบหน้า</p>
            <p class="text-3xl font-black mt-1" style="color: var(--ui-primary, #059669);">{{ $network['percent'] }}%</p>
            <div class="w-full h-2 rounded-full bg-slate-100 mt-2 overflow-hidden">
                <div class="h-full rounded-full transition-all" style="width: {{ $network['percent'] }}%; background-color: var(--ui-primary, #059669);"></div>
            </div>
        </div>
    </div>

    {{-- ตารางสถานะโรงเรียนในเครือข่าย --}}
    <div class="bg-white rounded-3xl border border-slate-200 shadow-sm overflow-hidden">
        <div class="p-4 sm:p-5 bg-slate-50 border-b border-slate-200 flex flex-col md:flex-row md:items-center justify-between gap-3">
            <div class="flex flex-wrap items-center gap-1.5" id="net-filter-buttons">
                <button type="button" data-filter="all" class="px-3 py-1.5 rounded-xl text-xs font-bold bg-slate-800 text-white">ทั้งหมด ({{ count($schools) }})</button>
                <button type="button" data-filter="unconfirmed" class="px-3 py-1.5 rounded-xl text-xs font-bold bg-slate-100 text-slate-600 hover:bg-slate-200">ยังไม่ยืนยัน ({{ $network['unconfirmed_schools'] }})</button>
                <button type="button" data-filter="confirmed" class="px-3 py-1.5 rounded-xl text-xs font-bold bg-slate-100 text-slate-600 hover:bg-slate-200">ยืนยันแล้ว ({{ $network['confirmed_schools'] }})</button>
                @if($network['no_entries_schools'] > 0)
                    <button type="button" data-filter="no_entries" class="px-3 py-1.5 rounded-xl text-xs font-bold bg-slate-100 text-slate-600 hover:bg-slate-200">ไม่มีรายการลงทะเบียน ({{ $network['no_entries_schools'] }})</button>
                @endif
            </div>
            <div class="w-full md:w-72">
                <input type="text" id="net-search-input" placeholder="ค้นหาชื่อโรงเรียน / รหัสโรงเรียน..." class="ui-input text-xs py-2">
            </div>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-xs sm:text-sm text-left border-collapse">
                <thead class="bg-slate-100 text-slate-600 text-xs">
                    <tr>
                        <th class="px-4 py-3 font-black text-center whitespace-nowrap w-12">ลำดับ</th>
                        <th class="px-4 py-3 font-black">โรงเรียน</th>
                        <th class="px-4 py-3 font-black text-center whitespace-nowrap">รายการ / นร. / ครู</th>
                        <th class="px-4 py-3 font-black text-center whitespace-nowrap">สถานะ</th>
                        <th class="px-4 py-3 font-black">ผู้อำนวยการผู้ยืนยัน</th>
                        <th class="px-4 py-3 font-black whitespace-nowrap">วัน-เวลาที่ยืนยัน</th>
                        <th class="px-4 py-3 font-black text-center whitespace-nowrap">จัดการ</th>
                    </tr>
                </thead>
                <tbody id="net-schools-tbody" class="divide-y divide-slate-100">
                    @forelse($schools as $idx => $s)
                        @php
                            $filterGroup = in_array($s['state'], ['pending', 'cancelled'], true) ? 'unconfirmed' : $s['state'];
                        @endphp
                        <tr class="net-school-row hover:bg-slate-50/70"
                            data-state="{{ $filterGroup }}"
                            data-search="{{ mb_strtolower($s['school_name'].' '.$s['school_code'].' '.($s['director_name'] ?? '')) }}">
                            <td class="px-4 py-3 text-center font-black text-slate-500">{{ $idx + 1 }}</td>
                            <td class="px-4 py-3">
                                <div class="font-bold text-slate-800">{{ $s['school_name'] }}</div>
                                @if($s['school_code'])
                                    <div class="text-[11px] text-slate-400">รหัส: {{ $s['school_code'] }}</div>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-center whitespace-nowrap text-xs font-semibold text-slate-600">
                                @if($s['required'])
                                    {{ $s['activities_count'] }} รายการ / {{ $s['students_count'] }} นร. / {{ $s['teachers_count'] }} ครู
                                @else
                                    <span class="text-slate-400">-</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-center whitespace-nowrap">
                                @if($s['state'] === 'confirmed')
                                    <span class="px-2.5 py-1 rounded-full bg-emerald-100 text-emerald-700 font-black text-xs">
                                        <i class="ri-checkbox-circle-fill mr-0.5"></i> ยืนยันแล้ว
                                    </span>
                                @elseif($s['state'] === 'cancelled')
                                    <span class="px-2.5 py-1 rounded-full bg-amber-100 text-amber-800 font-black text-xs">
                                        <i class="ri-error-warning-fill mr-0.5"></i> ยกเลิกการยืนยัน
                                    </span>
                                @elseif($s['state'] === 'pending')
                                    <span class="px-2.5 py-1 rounded-full bg-red-100 text-red-700 font-black text-xs">
                                        <i class="ri-close-circle-fill mr-0.5"></i> ยังไม่ยืนยัน
                                    </span>
                                @else
                                    <span class="px-2.5 py-1 rounded-full bg-slate-100 text-slate-500 font-bold text-xs">
                                        ไม่มีรายการลงทะเบียน
                                    </span>
                                @endif
                            </td>
                            <td class="px-4 py-3">
                                @if($s['director_name'])
                                    <div class="font-bold text-slate-800">{{ $s['director_name'] }}</div>
                                    @if($s['state'] === 'cancelled' && $s['cancel_reason'])
                                        <div class="text-[11px] text-amber-700">เหตุผลยกเลิก: {{ $s['cancel_reason'] }}</div>
                                    @endif
                                @else
                                    <span class="text-slate-400">-</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 whitespace-nowrap text-xs">
                                @if($s['state'] === 'confirmed')
                                    <span class="font-bold text-emerald-700">{{ $s['confirmed_at_text'] }}</span>
                                @elseif($s['state'] === 'cancelled')
                                    <span class="text-amber-700">ยกเลิกเมื่อ {{ $s['cancelled_at_text'] }}</span>
                                @else
                                    <span class="text-slate-400">-</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-center whitespace-nowrap">
                                <div class="flex items-center justify-center gap-2">
                                    <x-form.button
                                        type="button"
                                        variant="secondary"
                                        onclick="window.SchoolConfirmDetailModal.open('{{ url('area/data-confirmation/school/'.$s['school_id']) }}')"
                                        class="text-xs px-3 py-1.5 whitespace-nowrap"
                                    >
                                        <i class="ri-eye-line"></i> รายละเอียด @if($s['log_count'] > 0) ({{ $s['log_count'] }}) @endif
                                    </x-form.button>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-4 py-10 text-center text-slate-400 font-bold">ไม่พบข้อมูลโรงเรียนในเครือข่ายนี้</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

@include('confirmation._detail_modal')

<script>
document.addEventListener('DOMContentLoaded', function () {
    let currentFilter = 'all';
    const buttons = document.querySelectorAll('#net-filter-buttons button[data-filter]');
    const searchInput = document.getElementById('net-search-input');
    const rows = document.querySelectorAll('.net-school-row');

    function applyFilter() {
        const q = (searchInput?.value || '').trim().toLowerCase();
        rows.forEach((row) => {
            const matchState = currentFilter === 'all' || row.dataset.state === currentFilter;
            const matchSearch = !q || (row.dataset.search || '').includes(q);
            row.style.display = (matchState && matchSearch) ? '' : 'none';
        });
    }

    buttons.forEach((btn) => {
        btn.addEventListener('click', function () {
            currentFilter = btn.dataset.filter;
            buttons.forEach((b) => {
                b.className = b === btn
                    ? 'px-3 py-1.5 rounded-xl text-xs font-bold bg-slate-800 text-white'
                    : 'px-3 py-1.5 rounded-xl text-xs font-bold bg-slate-100 text-slate-600 hover:bg-slate-200';
            });
            applyFilter();
        });
    });

    searchInput?.addEventListener('input', applyFilter);
});
</script>
@endsection
