@extends('layouts.app')

@section('content')
@php
    $allEntries = $overview['all_entries'];
    $completeNetworks = $overview['complete_networks'];
    $incompleteNetworks = $overview['incomplete_networks'];
    $networkNamesList = collect($allEntries)->pluck('schoolgroup_name', 'schoolgroup_id')->unique()->sort();
@endphp

<div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8 font-sarabun text-slate-800 space-y-6">
    {{-- Header --}}
    <div class="rounded-3xl shadow-xl p-6 sm:p-8 text-white relative overflow-hidden" style="background: linear-gradient(135deg, var(--ui-secondary, #0f172a), var(--ui-primary, #059669));">
        <div class="relative z-10 flex flex-col md:flex-row md:items-center md:justify-between gap-4">
            <div class="space-y-1">
                <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-white/15 text-xs font-bold">
                    <i class="ri-shield-check-line"></i> ระบบตรวจสอบความพร้อมก่อนโอนข้อมูลระดับเขตพื้นที่
                </div>
                <h1 class="text-2xl sm:text-3xl font-black text-white leading-tight">ยืนยันข้อมูล — ภาพรวมทุกเครือข่ายสถานศึกษา</h1>
                <p class="text-sm text-white/90">
                    ติดตามรายการยืนยันข้อมูลของโรงเรียน เครือข่ายที่ยืนยันครบ และเครือข่ายที่ยังยืนยันไม่ครบพร้อมรายชื่อโรงเรียน
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-2 shrink-0">
                <a href="{{ url('datatranfer') }}" class="ui-btn ui-btn-secondary text-xs whitespace-nowrap">
                    <i class="ri-download-cloud-2-line"></i> ไปหน้าดึงข้อมูลจากเครือข่าย
                </a>
            </div>
        </div>
        <i class="ri-organization-chart absolute -right-6 -bottom-8 text-[10rem] opacity-10"></i>
    </div>

    {{-- สถานะความพร้อมรวม --}}
    <div class="p-5 rounded-3xl {{ $overview['ready'] ? 'bg-emerald-50 border-2 border-emerald-200' : 'bg-amber-50 border-2 border-amber-300' }} flex flex-col md:flex-row md:items-center justify-between gap-3">
        <div class="flex items-start gap-3">
            <div class="w-11 h-11 rounded-2xl {{ $overview['ready'] ? 'bg-emerald-600' : 'bg-amber-500' }} text-white flex items-center justify-center shrink-0">
                <i class="{{ $overview['ready'] ? 'ri-checkbox-circle-fill' : 'ri-error-warning-fill' }} text-2xl"></i>
            </div>
            <div>
                <h2 class="text-base sm:text-lg font-black {{ $overview['ready'] ? 'text-emerald-900' : 'text-amber-900' }}">
                    @if($overview['ready'])
                        ทุกเครือข่ายยืนยันข้อมูลโรงเรียนครบ 100% แล้ว ({{ $overview['total_confirmed_schools'] }} โรงเรียน)
                    @elseif($overview['total_required_schools'] === 0)
                        ยังไม่มีโรงเรียนที่ลงทะเบียนรายการแข่งขันระดับเครือข่าย
                    @else
                        ยังมี {{ $overview['incomplete_networks_count'] }} เครือข่ายที่ยืนยันข้อมูลไม่ครบ (ค้าง {{ $overview['total_unconfirmed_schools'] }} โรงเรียน) — ระบบยังล็อกการโอนข้อมูล
                    @endif
                </h2>
                <p class="text-xs sm:text-sm {{ $overview['ready'] ? 'text-emerald-700' : 'text-amber-800' }} mt-0.5">
                    สถานะประกาศผลระดับเครือข่าย:
                    @if($readiness['announcements_ready'] ?? false)
                        <strong class="text-emerald-700">ประกาศผลครบทุกรายการแล้ว</strong>
                    @else
                        <strong>ค้างประกาศผล {{ $readiness['pending_items'] ?? 0 }} รายการ ({{ $readiness['pending_networks'] ?? 0 }} เครือข่าย)</strong>
                    @endif
                </p>
            </div>
        </div>
    </div>

    {{-- การ์ดสรุป 4 ช่อง --}}
    <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
        <div class="bg-white rounded-2xl border border-slate-200 p-4 text-center shadow-sm">
            <p class="text-xs font-bold text-slate-500">เครือข่ายที่มีรายชื่อ</p>
            <p class="text-3xl font-black text-slate-800 mt-1">{{ number_format($overview['total_networks_with_entries']) }}</p>
            <p class="text-[11px] text-slate-400">เครือข่าย</p>
        </div>
        <div class="bg-white rounded-2xl border border-emerald-200 p-4 text-center shadow-sm">
            <p class="text-xs font-bold text-emerald-700">เครือข่ายที่ยืนยันครบ</p>
            <p class="text-3xl font-black text-emerald-700 mt-1">{{ number_format($overview['complete_networks_count']) }}</p>
            <p class="text-[11px] text-emerald-600">เครือข่าย</p>
        </div>
        <div class="bg-white rounded-2xl border border-red-200 p-4 text-center shadow-sm">
            <p class="text-xs font-bold text-red-700">เครือข่ายที่ยังไม่ครบ</p>
            <p class="text-3xl font-black text-red-600 mt-1">{{ number_format($overview['incomplete_networks_count']) }}</p>
            <p class="text-[11px] text-red-500">ค้าง {{ number_format($overview['total_unconfirmed_schools']) }} โรงเรียน</p>
        </div>
        <div class="bg-white rounded-2xl border border-sky-200 p-4 text-center shadow-sm">
            <p class="text-xs font-bold text-sky-700">โรงเรียนยืนยันแล้ว</p>
            <p class="text-3xl font-black text-sky-700 mt-1">{{ number_format($overview['total_confirmed_schools']) }} / {{ number_format($overview['total_required_schools']) }}</p>
            <p class="text-[11px] text-sky-600">โรงเรียนที่ลงทะเบียน</p>
        </div>
    </div>

    {{-- แท็บ 3 มุมมองหลักของแอดมิน --}}
    <div class="bg-white rounded-3xl border border-slate-200 shadow-sm overflow-hidden">
        <div class="px-4 sm:px-6 pt-4 bg-slate-50 border-b border-slate-200 flex flex-wrap items-center gap-2" id="admin-tabs">
            <button type="button" data-tab="entries" class="admin-tab-btn px-4 py-2.5 rounded-t-2xl text-xs sm:text-sm font-black border-b-2 transition">
                <i class="ri-list-check-2 mr-1"></i> รายการยืนยันข้อมูล ({{ count($allEntries) }})
            </button>
            <button type="button" data-tab="complete" class="admin-tab-btn px-4 py-2.5 rounded-t-2xl text-xs sm:text-sm font-black border-b-2 transition">
                <i class="ri-checkbox-circle-line mr-1"></i> เครือข่ายที่ยืนยันครบ ({{ count($completeNetworks) }})
            </button>
            <button type="button" data-tab="incomplete" class="admin-tab-btn px-4 py-2.5 rounded-t-2xl text-xs sm:text-sm font-black border-b-2 transition">
                <i class="ri-error-warning-line mr-1"></i> เครือข่ายที่ยังยืนยันไม่ครบ ({{ count($incompleteNetworks) }})
            </button>
        </div>

        {{-- แท็บ 1: รายการยืนยันข้อมูลทั้งหมด --}}
        <div id="tab-panel-entries" class="admin-tab-panel p-4 sm:p-6 space-y-4">
            <div class="flex flex-col md:flex-row md:items-center justify-between gap-3">
                <div class="flex flex-wrap items-center gap-2">
                    <select id="admin-network-filter" class="ui-select text-xs py-2 w-auto min-w-[200px]">
                        <option value="all">ทุกเครือข่าย</option>
                        @foreach($networkNamesList as $sgId => $sgName)
                            <option value="{{ $sgId }}">{{ $sgName }}</option>
                        @endforeach
                    </select>
                    <select id="admin-state-filter" class="ui-select text-xs py-2 w-auto min-w-[160px]">
                        <option value="all">ทุกสถานะ</option>
                        <option value="confirmed">ยืนยันแล้ว</option>
                        <option value="pending">ยังไม่ยืนยัน</option>
                        <option value="cancelled">ยกเลิกการยืนยัน</option>
                    </select>
                </div>
                <div class="w-full md:w-72">
                    <input type="text" id="admin-search-input" placeholder="ค้นหาชื่อโรงเรียน / ชื่อ ผอ. ..." class="ui-input text-xs py-2">
                </div>
            </div>

            <div class="overflow-x-auto border border-slate-200 rounded-2xl">
                <table class="w-full text-xs sm:text-sm text-left border-collapse">
                    <thead class="bg-slate-100 text-slate-600 text-xs">
                        <tr>
                            <th class="px-4 py-3 font-black">เครือข่าย</th>
                            <th class="px-4 py-3 font-black">โรงเรียน</th>
                            <th class="px-4 py-3 font-black text-center whitespace-nowrap">รายการ / นร. / ครู</th>
                            <th class="px-4 py-3 font-black text-center whitespace-nowrap">สถานะ</th>
                            <th class="px-4 py-3 font-black">ชื่อ ผอ.</th>
                            <th class="px-4 py-3 font-black whitespace-nowrap">วัน-เวลาที่ยืนยัน</th>
                            <th class="px-4 py-3 font-black text-center whitespace-nowrap">ประวัติ / รายชื่อ</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($allEntries as $row)
                            <tr class="admin-entry-row hover:bg-slate-50/70"
                                data-network="{{ $row['schoolgroup_id'] }}"
                                data-state="{{ $row['state'] }}"
                                data-search="{{ mb_strtolower($row['schoolgroup_name'].' '.$row['school_name'].' '.$row['school_code'].' '.($row['director_name'] ?? '')) }}">
                                <td class="px-4 py-3 font-semibold text-slate-700">{{ $row['schoolgroup_name'] }}</td>
                                <td class="px-4 py-3">
                                    <div class="font-bold text-slate-800">{{ $row['school_name'] }}</div>
                                    @if($row['school_code'])
                                        <div class="text-[11px] text-slate-400">รหัส: {{ $row['school_code'] }}</div>
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-center whitespace-nowrap text-xs font-semibold text-slate-600">
                                    {{ $row['activities_count'] }} / {{ $row['students_count'] }} / {{ $row['teachers_count'] }}
                                </td>
                                <td class="px-4 py-3 text-center whitespace-nowrap">
                                    @if($row['state'] === 'confirmed')
                                        <span class="px-2.5 py-1 rounded-full bg-emerald-100 text-emerald-700 font-black text-xs">ยืนยันแล้ว</span>
                                    @elseif($row['state'] === 'cancelled')
                                        <span class="px-2.5 py-1 rounded-full bg-amber-100 text-amber-800 font-black text-xs">ยกเลิกยืนยัน</span>
                                    @else
                                        <span class="px-2.5 py-1 rounded-full bg-red-100 text-red-700 font-black text-xs">ยังไม่ยืนยัน</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3 font-bold text-slate-800">{{ $row['director_name'] ?: '-' }}</td>
                                <td class="px-4 py-3 whitespace-nowrap text-xs">
                                    @if($row['state'] === 'confirmed')
                                        <span class="font-bold text-emerald-700">{{ $row['confirmed_at_text'] }}</span>
                                    @elseif($row['state'] === 'cancelled')
                                        <span class="text-amber-700">ยกเลิกเมื่อ {{ $row['cancelled_at_text'] }}</span>
                                    @else
                                        <span class="text-slate-400">-</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-center whitespace-nowrap">
                                    <x-form.button
                                        type="button"
                                        variant="secondary"
                                        onclick="window.SchoolConfirmDetailModal.open('{{ url('admin/data-confirmations/'.$row['schoolgroup_id'].'/'.$row['school_id']) }}')"
                                        class="text-xs px-3 py-1.5 whitespace-nowrap"
                                    >
                                        <i class="ri-eye-line"></i> ดูข้อมูล @if($row['log_count'] > 0) ({{ $row['log_count'] }}) @endif
                                    </x-form.button>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="px-4 py-10 text-center text-slate-400 font-bold">ยังไม่มีโรงเรียนที่ลงทะเบียนแข่งขัน</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        {{-- แท็บ 2: เครือข่ายที่ยืนยันครบ --}}
        <div id="tab-panel-complete" class="admin-tab-panel hidden p-4 sm:p-6">
            @if(empty($completeNetworks))
                <div class="p-10 text-center text-slate-400 font-bold text-sm">
                    ยังไม่มีเครือข่ายที่ยืนยันข้อมูลครบทุกโรงเรียน
                </div>
            @else
                <div class="overflow-x-auto border border-slate-200 rounded-2xl">
                    <table class="w-full text-xs sm:text-sm text-left border-collapse">
                        <thead class="bg-emerald-50 text-emerald-900 text-xs">
                            <tr>
                                <th class="px-4 py-3 font-black text-center w-14">ลำดับ</th>
                                <th class="px-4 py-3 font-black">ชื่อเครือข่ายสถานศึกษา</th>
                                <th class="px-4 py-3 font-black text-center whitespace-nowrap">โรงเรียนยืนยันครบ</th>
                                <th class="px-4 py-3 font-black whitespace-nowrap">วัน-เวลาที่ยืนยันครบ</th>
                                <th class="px-4 py-3 font-black text-center whitespace-nowrap">สถานะประกาศผล</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach($completeNetworks as $idx => $net)
                                @php $ann = $announcementByNetwork->get($net['id']); @endphp
                                <tr class="hover:bg-slate-50">
                                    <td class="px-4 py-3 text-center font-black text-slate-500">{{ $idx + 1 }}</td>
                                    <td class="px-4 py-3 font-bold text-slate-800">
                                        <i class="ri-checkbox-circle-fill text-emerald-500 mr-1"></i>{{ $net['name'] }}
                                    </td>
                                    <td class="px-4 py-3 text-center whitespace-nowrap">
                                        <span class="px-2.5 py-1 rounded-full bg-emerald-100 text-emerald-700 font-black text-xs">
                                            {{ $net['confirmed_schools'] }} / {{ $net['required_schools'] }} โรงเรียน (100%)
                                        </span>
                                    </td>
                                    <td class="px-4 py-3 whitespace-nowrap text-xs font-semibold text-emerald-700">
                                        {{ $net['latest_confirmed_at_text'] }}
                                    </td>
                                    <td class="px-4 py-3 text-center whitespace-nowrap">
                                        @if($ann && $ann['announcements_ready'])
                                            <span class="px-2.5 py-1 rounded-full bg-emerald-100 text-emerald-700 font-black text-xs">ประกาศผลครบ ({{ $ann['announced'] }}/{{ $ann['activities'] }})</span>
                                        @elseif($ann)
                                            <span class="px-2.5 py-1 rounded-full bg-amber-100 text-amber-800 font-bold text-xs">ค้างประกาศผล {{ count($ann['pending']) }} รายการ</span>
                                        @else
                                            <span class="text-slate-400 text-xs">-</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        {{-- แท็บ 3: เครือข่ายที่ยังยืนยันไม่ครบ พร้อมชื่อโรงเรียน --}}
        <div id="tab-panel-incomplete" class="admin-tab-panel hidden p-4 sm:p-6 space-y-4">
            @if(empty($incompleteNetworks))
                <div class="p-10 text-center text-emerald-600 font-black text-sm">
                    <i class="ri-checkbox-circle-fill text-2xl align-middle mr-1"></i> ไม่มีเครือข่ายที่ค้างการยืนยันข้อมูล ทุกเครือข่ายยืนยันครบแล้ว!
                </div>
            @else
                @foreach($incompleteNetworks as $net)
                    <div class="rounded-2xl border-2 border-red-100 bg-white overflow-hidden shadow-sm">
                        <div class="px-5 py-3.5 bg-red-50/70 border-b border-red-100 flex flex-wrap items-center justify-between gap-2">
                            <div class="flex items-center gap-2">
                                <i class="ri-error-warning-fill text-red-500 text-lg"></i>
                                <h3 class="text-sm sm:text-base font-black text-slate-800">{{ $net['name'] }}</h3>
                            </div>
                            <div class="flex flex-wrap items-center gap-2 text-xs font-bold">
                                <span class="px-2.5 py-1 rounded-full bg-white border border-slate-200 text-slate-700">
                                    ยืนยันแล้ว {{ $net['confirmed_schools'] }} / {{ $net['required_schools'] }} โรงเรียน ({{ $net['percent'] }}%)
                                </span>
                                <span class="px-2.5 py-1 rounded-full bg-red-600 text-white">
                                    ค้าง {{ $net['unconfirmed_schools'] }} โรงเรียน
                                </span>
                            </div>
                        </div>

                        <div class="overflow-x-auto">
                            <table class="w-full text-xs sm:text-sm text-left border-collapse">
                                <thead class="bg-slate-50 text-slate-500 text-xs">
                                    <tr>
                                        <th class="px-4 py-2.5 font-black text-center w-12">ลำดับ</th>
                                        <th class="px-4 py-2.5 font-black">ชื่อโรงเรียนที่ยังไม่ยืนยัน</th>
                                        <th class="px-4 py-2.5 font-black text-center whitespace-nowrap">รายการ / นร. / ครู</th>
                                        <th class="px-4 py-2.5 font-black text-center whitespace-nowrap">สถานะล่าสุด</th>
                                        <th class="px-4 py-2.5 font-black text-center whitespace-nowrap">ตรวจสอบ</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100">
                                    @foreach($net['unconfirmed_list'] as $i => $uSchool)
                                        <tr class="hover:bg-slate-50/70">
                                            <td class="px-4 py-2.5 text-center font-black text-slate-400">{{ $i + 1 }}</td>
                                            <td class="px-4 py-2.5">
                                                <div class="font-bold text-slate-800">{{ $uSchool['school_name'] }}</div>
                                                @if($uSchool['school_code'])
                                                    <div class="text-[11px] text-slate-400">รหัส: {{ $uSchool['school_code'] }}</div>
                                                @endif
                                            </td>
                                            <td class="px-4 py-2.5 text-center whitespace-nowrap text-xs font-semibold text-slate-600">
                                                {{ $uSchool['activities_count'] }} รายการ / {{ $uSchool['students_count'] }} นร. / {{ $uSchool['teachers_count'] }} ครู
                                            </td>
                                            <td class="px-4 py-2.5 text-center whitespace-nowrap">
                                                @if($uSchool['state'] === 'cancelled')
                                                    <span class="px-2.5 py-1 rounded-full bg-amber-100 text-amber-800 font-black text-xs">
                                                        ยกเลิกเมื่อ {{ $uSchool['cancelled_at_text'] }}
                                                    </span>
                                                @else
                                                    <span class="px-2.5 py-1 rounded-full bg-red-100 text-red-700 font-black text-xs">
                                                        ยังไม่เคยยืนยัน
                                                    </span>
                                                @endif
                                            </td>
                                            <td class="px-4 py-2.5 text-center whitespace-nowrap">
                                                <x-form.button
                                                    type="button"
                                                    variant="secondary"
                                                    onclick="window.SchoolConfirmDetailModal.open('{{ url('admin/data-confirmations/'.$net['id'].'/'.$uSchool['school_id']) }}')"
                                                    class="text-xs px-3 py-1.5 whitespace-nowrap"
                                                >
                                                    <i class="ri-eye-line"></i> รายละเอียด
                                                </x-form.button>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                @endforeach
            @endif
        </div>
    </div>
</div>

@include('confirmation._detail_modal')

<script>
document.addEventListener('DOMContentLoaded', function () {
    const tabButtons = document.querySelectorAll('.admin-tab-btn');
    const tabPanels = {
        entries: document.getElementById('tab-panel-entries'),
        complete: document.getElementById('tab-panel-complete'),
        incomplete: document.getElementById('tab-panel-incomplete'),
    };

    function setTab(key) {
        tabButtons.forEach((btn) => {
            const active = btn.dataset.tab === key;
            btn.className = active
                ? 'admin-tab-btn px-4 py-2.5 rounded-t-2xl text-xs sm:text-sm font-black border-b-2 bg-white text-slate-900 border-emerald-600 transition'
                : 'admin-tab-btn px-4 py-2.5 rounded-t-2xl text-xs sm:text-sm font-bold border-b-2 border-transparent text-slate-500 hover:text-slate-800 transition';
        });
        Object.entries(tabPanels).forEach(([k, el]) => {
            if (el) el.classList.toggle('hidden', k !== key);
        });
    }

    tabButtons.forEach((btn) => btn.addEventListener('click', () => setTab(btn.dataset.tab)));
    setTab('entries');

    const netFilter = document.getElementById('admin-network-filter');
    const stateFilter = document.getElementById('admin-state-filter');
    const searchInput = document.getElementById('admin-search-input');
    const entryRows = document.querySelectorAll('.admin-entry-row');

    function applyEntryFilter() {
        const net = netFilter?.value || 'all';
        const st = stateFilter?.value || 'all';
        const q = (searchInput?.value || '').trim().toLowerCase();
        entryRows.forEach((row) => {
            const okNet = net === 'all' || row.dataset.network === net;
            const okSt = st === 'all' || row.dataset.state === st;
            const okQ = !q || (row.dataset.search || '').includes(q);
            row.style.display = (okNet && okSt && okQ) ? '' : 'none';
        });
    }

    netFilter?.addEventListener('change', applyEntryFilter);
    stateFilter?.addEventListener('change', applyEntryFilter);
    searchInput?.addEventListener('input', applyEntryFilter);
});
</script>
@endsection
