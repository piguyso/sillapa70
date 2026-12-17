@extends($level === 'network' ? 'layouts.apparea' : 'layouts.app')

@section('content')
<style>
    .pr-table { width: 100%; border-collapse: collapse; font-size: 14px; }
    .pr-table th, .pr-table td { border: 1px solid #cbd5e1; padding: 6px 8px; vertical-align: top; }
    .pr-table th { background: #e2e8f0; white-space: nowrap; }
    .pr-names div { white-space: nowrap; }
    .pr-tab { padding: 6px 14px; border-radius: 10px; font-weight: 700; font-size: 14px; border: 1px solid #cbd5e1; background: #fff; color: #334155; }
    .pr-tab.active { background: var(--ui-primary); border-color: var(--ui-primary); color: #fff; }
    @media print {
        @page { size: A4 landscape; margin: 10mm; }
        .no-print, nav, header, footer { display: none !important; }
        .pr-table { font-size: 11px; }
        .pr-table tr { page-break-inside: avoid; }
    }
</style>

<div class="max-w-[1600px] mx-auto px-4 py-6">
    <h1 class="text-xl font-black text-slate-800 mb-1">
        {{ $types[$type]['title'] }}
        {{ $level === 'network' ? $networkName : 'ระดับเขตพื้นที่การศึกษา' }}
    </h1>
    <p class="text-sm text-slate-500 mb-3">
        ปีการศึกษา {{ active_year() }} ·
        {{ number_format($rows->count()) }} {{ $type === 'activities' ? 'รายการ' : 'ทีม' }}
    </p>
    <p class="text-sm font-bold text-slate-700 mb-3">ตัวกรอง: {{ $filterSummary ? implode(' | ', $filterSummary) : 'ทั้งหมด' }}</p>

    <div class="no-print flex flex-wrap gap-2 mb-4">
        <a href="{{ url($level === 'network' ? 'area/dashboard/'.$networkId : 'dashboard') }}" class="pr-tab"><i class="ri-dashboard-line"></i> สรุป Dashboard</a>
        @foreach($types as $key => $t)
            <a href="{{ $tabUrls[$key] }}" class="pr-tab {{ $key === $type ? 'active' : '' }}">{{ $t['file'] }}</a>
        @endforeach
    </div>

    <form method="get" onchange="this.submit()" class="no-print grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3 items-end mb-4">
        <x-form.select label="กลุ่มสาระ" name="subject" onchange="this.form.activity && (this.form.activity.value='')">
            <option value="">ทั้งหมด</option>
            @foreach($subjects as $s)
                <option value="{{ $s->id }}" @selected($filters['subject'] == $s->id)>{{ $s->subjectgroup_name }}</option>
            @endforeach
        </x-form.select>
        <x-form.select label="ระดับชั้น" name="class" onchange="this.form.activity && (this.form.activity.value='')">
            <option value="">ทั้งหมด</option>
            @foreach($classes as $c)
                <option value="{{ $c->id }}" @selected($filters['class'] == $c->id)>{{ $c->class_name }}</option>
            @endforeach
        </x-form.select>
        @if($type !== 'activities')
            <x-form.select label="รายการแข่งขัน" name="activity">
                <option value="">ทั้งหมด</option>
                @foreach($activities as $a)
                    <option value="{{ $a->id }}" @selected($filters['activity'] == $a->id)>{{ $a->activity_name }}</option>
                @endforeach
            </x-form.select>
        @endif
        @if($level === 'district')
            <x-form.select label="เครือข่าย" name="schoolgroup" onchange="this.form.school && (this.form.school.value='')">
                <option value="">ทั้งหมด</option>
                @foreach($schoolgroups as $g)
                    <option value="{{ $g->id }}" @selected($filters['schoolgroup'] == $g->id)>{{ $g->schoolgroup_name }}</option>
                @endforeach
            </x-form.select>
        @endif
        <x-form.select label="โรงเรียน" name="school">
            <option value="">ทั้งหมด</option>
            @foreach($schools as $sc)
                <option value="{{ $sc->id }}" @selected(($filters['school'] ?? null) == $sc->id)>{{ $sc->school_name }}</option>
            @endforeach
        </x-form.select>
        @if($type === 'activities')
            <x-form.select label="จำนวนผู้ลงทะเบียน" name="teams">
                @foreach(\App\Services\ParticipantReportService::teamFilters($level) as $k => $label)
                    <option value="{{ $k }}" @selected(($filters['teams'] ?? '') === $k)>{{ $label }}</option>
                @endforeach
            </x-form.select>
        @endif
        @if($type === 'participants')
            <label class="flex items-center gap-2 text-sm font-bold text-slate-700 pb-2">
                <input type="checkbox" name="top3" value="1" @checked($filters['top3'])> {{ \App\Services\ParticipantReportService::topLabel($level) }}
            </label>
        @endif
        <div class="flex flex-wrap sm:flex-nowrap items-center gap-2 pb-1 whitespace-nowrap">
            <a href="{{ $exportUrl }}" class="ui-btn ui-btn-secondary"><i class="ri-file-excel-2-line"></i> Excel</a>
            <x-form.button variant="secondary" onclick="window.print()"><i class="ri-printer-line"></i> พิมพ์</x-form.button>
        </div>
    </form>

    @if($type === 'activities')
        @php
            $dashCards = [
                ['id' => 'dash-activities', 'label' => 'รายการแข่งขัน', 'val' => $rows->count(), 'unit' => 'รายการ', 'icon' => 'ri-trophy-line', 'soft' => 'bg-rose-50 text-rose-600', 'num' => 'text-rose-700'],
                ['id' => 'dash-teams', 'label' => 'ทีมที่ลงทะเบียน', 'val' => $rows->sum('teams'), 'unit' => 'ทีม', 'icon' => 'ri-team-line', 'soft' => 'bg-sky-50 text-sky-600', 'num' => 'text-sky-700'],
                ['id' => 'dash-students', 'label' => 'นักเรียน', 'val' => $rows->sum('students'), 'unit' => 'คน', 'icon' => 'ri-graduation-cap-line', 'soft' => 'bg-violet-50 text-violet-600', 'num' => 'text-violet-700'],
                ['id' => 'dash-teachers', 'label' => 'ครูผู้ควบคุม', 'val' => $rows->sum('teachers'), 'unit' => 'คน', 'icon' => 'ri-user-star-line', 'soft' => 'bg-emerald-50 text-emerald-600', 'num' => 'text-emerald-700'],
                ['id' => 'dash-judges', 'label' => 'กรรมการตัดสิน', 'val' => $rows->sum('judges'), 'unit' => 'คน (คาดว่า <span id="dash-judges-est">'.number_format($rows->sum('judges_est')).'</span> คน)', 'icon' => 'ri-auction-line', 'soft' => 'bg-amber-50 text-amber-600', 'num' => 'text-amber-700'],
            ];
        @endphp
        <div class="mb-4 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5">
            @foreach($dashCards as $card)
                <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm flex items-center gap-3.5">
                    <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl text-2xl {{ $card['soft'] }}">
                        <i class="{{ $card['icon'] }}"></i>
                    </span>
                    <div class="min-w-0">
                        <p class="text-xs font-bold text-slate-500 truncate">{{ $card['label'] }}</p>
                        <p id="{{ $card['id'] }}" class="text-2xl font-black leading-tight {{ $card['num'] }}">{{ number_format($card['val']) }}</p>
                        <p class="text-[11px] text-slate-400">{!! $card['unit'] !!}</p>
                    </div>
                </div>
            @endforeach
        </div>

        @php
            $selectedSchoolId = $filters['school'] ?? null;
            $baseQuery = request()->except(['school']);
        @endphp
        <div class="mb-4 rounded-2xl border border-slate-200 bg-white shadow-sm overflow-hidden">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 bg-slate-50 px-4 py-2.5">
                <div class="flex items-center gap-2">
                    <i class="ri-school-line text-slate-600"></i>
                    <h2 class="text-sm font-black text-slate-800">
                        @if($selectedSchoolId)
                            สรุปจำนวนเฉพาะโรงเรียน: {{ $schoolSummaries->first()['school_name'] ?? '-' }}
                        @else
                            สรุปจำนวนรายโรงเรียน ({{ number_format($schoolSummaries->count()) }} โรงเรียน)
                        @endif
                    </h2>
                </div>
                <div class="no-print flex items-center gap-2 text-xs">
                    @if($selectedSchoolId)
                        <a href="{{ request()->url().($baseQuery ? '?'.http_build_query($baseQuery) : '') }}" class="inline-flex items-center gap-1 rounded-lg border border-slate-300 bg-white px-2.5 py-1 font-bold text-slate-700 hover:bg-slate-100">
                            <i class="ri-close-line"></i> แสดงทุกโรงเรียน
                        </a>
                    @else
                        <span class="text-slate-400">คลิกชื่อโรงเรียนเพื่อดูเฉพาะโรงเรียนนั้น</span>
                    @endif
                </div>
            </div>
            <div class="overflow-x-auto max-h-72 overflow-y-auto">
                <table class="w-full text-sm border-collapse">
                    <thead class="sticky top-0 bg-slate-100 text-slate-600 text-xs">
                        <tr>
                            <th class="border-b border-slate-200 px-3 py-2 text-center w-14">ลำดับ</th>
                            <th class="border-b border-slate-200 px-3 py-2 text-left">โรงเรียน</th>
                            <th class="border-b border-slate-200 px-3 py-2 text-center whitespace-nowrap">รายการ</th>
                            <th class="border-b border-slate-200 px-3 py-2 text-center whitespace-nowrap">ทีม</th>
                            <th class="border-b border-slate-200 px-3 py-2 text-center whitespace-nowrap">นักเรียน</th>
                            <th class="border-b border-slate-200 px-3 py-2 text-center whitespace-nowrap">ครู</th>
                            <th class="border-b border-slate-200 px-3 py-2 text-center whitespace-nowrap" title="จำนวนกรรมการตัดสินที่ลงทะเบียนในรายการที่โรงเรียนส่ง">กรรมการ (ในรายการที่ส่ง)</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($schoolSummaries as $idx => $ss)
                            @php $schoolUrl = request()->url().'?'.http_build_query(array_merge($baseQuery, ['school' => $ss['school_id']])); @endphp
                            <tr class="hover:bg-slate-50">
                                <td class="px-3 py-2 text-center text-slate-500">{{ $idx + 1 }}</td>
                                <td class="px-3 py-2 font-bold text-slate-800">
                                    @if($selectedSchoolId)
                                        {{ $ss['school_name'] }}
                                    @else
                                        <a href="{{ $schoolUrl }}" class="hover:underline text-slate-800" style="color:var(--ui-primary)">{{ $ss['school_name'] }}</a>
                                    @endif
                                </td>
                                <td class="px-3 py-2 text-center font-bold text-rose-700">{{ number_format($ss['activities']) }}</td>
                                <td class="px-3 py-2 text-center font-bold text-sky-700">{{ number_format($ss['teams']) }}</td>
                                <td class="px-3 py-2 text-center font-bold text-violet-700">{{ number_format($ss['students']) }}</td>
                                <td class="px-3 py-2 text-center font-bold text-emerald-700">{{ number_format($ss['teachers']) }}</td>
                                <td class="px-3 py-2 text-center font-bold text-amber-700">{{ number_format($ss['judges']) }} <span class="text-[11px] font-normal text-slate-400">({{ number_format($ss['judges_est']) }})</span></td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="px-3 py-6 text-center text-slate-400">ไม่พบข้อมูลโรงเรียน</td></tr>
                        @endforelse
                    </tbody>
                    @if(!$selectedSchoolId && $schoolSummaries->count() > 1)
                        <tfoot class="sticky bottom-0 bg-slate-100 text-xs font-black text-slate-800 border-t border-slate-200">
                            <tr>
                                <td colspan="2" class="px-3 py-2 text-right">รวมสุทธิ (ตามตารางด้านล่าง)</td>
                                <td class="px-3 py-2 text-center text-rose-700">{{ number_format($rows->count()) }}</td>
                                <td class="px-3 py-2 text-center text-sky-700">{{ number_format($rows->sum('teams')) }}</td>
                                <td class="px-3 py-2 text-center text-violet-700">{{ number_format($rows->sum('students')) }}</td>
                                <td class="px-3 py-2 text-center text-emerald-700">{{ number_format($rows->sum('teachers')) }}</td>
                                <td class="px-3 py-2 text-center text-amber-700">{{ number_format($rows->sum('judges')) }} <span class="text-[11px] font-normal text-slate-500">({{ number_format($rows->sum('judges_est')) }})</span></td>
                            </tr>
                        </tfoot>
                    @endif
                </table>
            </div>
        </div>
    @endif

    <div class="no-print mb-3 flex items-center gap-3">
        <input type="search" id="tbl-search" placeholder="ค้นหา (ชื่อ โรงเรียน รายการ ฯลฯ)..." autocomplete="off" class="w-full max-w-md rounded-xl border border-slate-300 px-3 py-2 text-sm">
        <span id="tbl-search-count" class="text-xs font-bold text-slate-500"></span>
    </div>

    <div class="lg:flex lg:items-start lg:gap-4">
    @if($type === 'activities')
        <aside id="grp-panel" class="no-print mb-4 w-full shrink-0 rounded-2xl border border-slate-200 bg-white p-3 lg:sticky lg:top-2 lg:mb-0 lg:w-80" data-key="grp-{{ $level }}-{{ $networkId }}-{{ active_year() }}">
            <div class="mb-2 flex items-center justify-between">
                <h2 class="text-sm font-black text-slate-800"><i class="ri-folder-chart-line"></i> กลุ่มการแข่งขัน</h2>
                <button type="button" id="grp-add" class="ui-btn ui-btn-secondary text-xs"><i class="ri-add-line"></i> เพิ่มกลุ่ม</button>
            </div>
            <p class="mb-2 text-[11px] text-slate-500">ลากรายการแข่งขันจากตารางด้านขวามาวางในกลุ่ม เพื่อสรุปจำนวนรายการ ทีม นักเรียน ครู กรรมการ</p>
            <div id="grp-list" class="space-y-2 overflow-y-auto pr-1" style="max-height:calc(100vh - 16rem);min-height:8rem"></div>
            <div class="mt-3 rounded-xl bg-slate-50 p-2 text-[11px] text-slate-600">
                ทั้งหมดในตาราง: {{ number_format($rows->count()) }} รายการ · {{ number_format($rows->sum('teams')) }} ทีม ·
                นักเรียน {{ number_format($rows->sum('students')) }} · ครู {{ number_format($rows->sum('teachers')) }} · กรรมการ {{ number_format($rows->sum('judges')) }}
            </div>
        </aside>
    @endif
    <div class="min-w-0 flex-1 overflow-x-auto">

        <table class="pr-table">
            <thead>
                <tr>
                    <th>ลำดับ</th>
                    @foreach($columns as $col)@continue($type === 'activities' && in_array($col['key'], ['students','teachers','judges'], true))<th>{{ $col['label'] }}</th>@endforeach
                </tr>
            </thead>
            <tbody>
                @forelse($rows as $i => $row)
                    <tr @if($type === 'activities') data-aid="{{ $row['activity_id'] }}" data-name="{{ $row['activity'] }}" data-class="{{ $row['class'] }}" data-teams="{{ $row['teams'] }}" data-students="{{ $row['students'] }}" data-teachers="{{ $row['teachers'] }}" data-judges="{{ $row['judges'] }}" data-judges-est="{{ $row['judges_est'] }}" @endif>
                        <td class="text-center">{{ $i + 1 }}</td>
                        @foreach($columns as $col)
                            @continue($type === 'activities' && in_array($col['key'], ['students','teachers','judges'], true))
                            @php $v = $row[$col['key']] ?? null; @endphp
                            @if($col['kind'] === 'list')
                                <td class="pr-names">@foreach((array) $v as $n)<div>{{ $n }}</div>@endforeach</td>
                            @elseif($col['kind'] === 'num')
                                <td class="text-center">
                                    {{ $v ?? '-' }}
                                    @if($type === 'activities' && $col['key'] === 'teams' && !empty($filters['school']) && ($row['total_teams'] ?? 0) !== ($row['teams'] ?? 0))
                                        <div class="text-[11px] text-slate-400 whitespace-nowrap">ทั้งรายการ {{ number_format($row['total_teams']) }} ทีม</div>
                                    @endif
                                </td>
                            @elseif($type === 'activities' && $col['key'] === 'activity')
                                <td>{{ $v }} <span class="grp-tag ml-1 text-[11px] font-bold text-sky-700"></span>
                                    <div class="mt-1 flex flex-wrap gap-3 text-xs font-bold text-slate-600">
                                        <span title="นักเรียน"><i class="ri-user-line text-sky-600"></i> นักเรียน {{ $row['students'] }}</span>
                                        <span title="ครู"><i class="ri-user-star-line text-emerald-600"></i> ครู {{ $row['teachers'] }}</span>
                                        <span title="กรรมการ"><i class="ri-auction-line text-amber-600"></i> กรรมการ (คาดว่า) {{ $row['judges_est'] }}</span>
                                    </div></td>
                            @else
                                <td>{{ $v }}</td>
                            @endif
                        @endforeach
                    </tr>
                @empty
                    <tr><td colspan="{{ count($columns) + 1 }}" class="text-center text-slate-400 py-8">ไม่พบข้อมูล</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    </div>
</div>
@if($type === 'activities')
<script>
(function () {
    var panel = document.getElementById('grp-panel'); if (!panel) return;
    var key = panel.dataset.key, list = document.getElementById('grp-list'), groups = [];
    try { groups = JSON.parse(localStorage.getItem(key) || '[]') || []; } catch (e) { groups = []; }
    var rows = {};
    document.querySelectorAll('tr[data-aid]').forEach(function (tr) { rows[tr.dataset.aid] = tr; });
    function save() { try { localStorage.setItem(key, JSON.stringify(groups)); } catch (e) {} }
    function num(n) { return Number(n || 0).toLocaleString('th-TH'); }
    function owner(id) { for (var i = 0; i < groups.length; i++) if (groups[i].ids.indexOf(id) > -1) return i; return -1; }
    function render() {
        list.innerHTML = '';
        groups.forEach(function (g, gi) {
            var t = {a: 0, tm: 0, s: 0, te: 0, j: 0, je: 0}, chips = '';
            g.ids = g.ids.filter(function (id) { return rows[id]; });
            g.ids.forEach(function (id) {
                var d = rows[id].dataset; t.a++; t.tm += +d.teams; t.s += +d.students; t.te += +d.teachers; t.j += +d.judges; t.je += +d.judgesEst;
                chips += '<span class="mr-1 mb-1 inline-flex items-center gap-1 rounded-lg bg-slate-100 px-2 py-0.5 text-[11px]">' + d.name.replace(/</g, '&lt;') + ' <span class="font-bold text-sky-700">(' + d.class.replace(/</g, '&lt;') + ')</span>' +
                    ' <button type="button" data-rm="' + gi + ':' + id + '" class="text-rose-500">×</button></span>';
            });
            var box = document.createElement('div');
            box.className = 'rounded-xl border-2 border-dashed border-slate-300 p-2';
            box.innerHTML = '<div class="mb-1 flex items-center gap-1"><input value="' + g.name.replace(/"/g, '&quot;') + '" data-name="' + gi + '" class="min-w-0 flex-1 rounded border border-slate-200 px-2 py-0.5 text-sm font-bold">' +
                '<button type="button" data-del="' + gi + '" class="text-rose-500" title="ลบกลุ่ม"><i class="ri-delete-bin-line"></i></button></div>' +
                '<div class="min-h-[28px]">' + (chips || '<span class="text-[11px] text-slate-400">ลากรายการมาวางที่นี่</span>') + '</div>' +
                '<div class="mt-1 grid grid-cols-3 gap-1 text-center text-[11px] font-bold text-slate-700">' +
                '<div class="rounded bg-sky-50 p-1">รายการ<br>' + num(t.a) + '</div><div class="rounded bg-sky-50 p-1">ทีม<br>' + num(t.tm) + '</div><div class="rounded bg-sky-50 p-1">นักเรียน<br>' + num(t.s) + '</div>' +
                '<div class="rounded bg-emerald-50 p-1">ครู<br>' + num(t.te) + '</div><div class="rounded bg-amber-50 p-1">กรรมการจริง<br>' + num(t.j) + '</div><div class="rounded bg-amber-50 p-1">กรรมการ (คาดว่า)<br>' + num(t.je) + '</div></div>';
            box.addEventListener('dragover', function (e) { e.preventDefault(); box.classList.add('bg-sky-50'); });
            box.addEventListener('dragleave', function () { box.classList.remove('bg-sky-50'); });
            box.addEventListener('drop', function (e) {
                e.preventDefault(); var id = e.dataTransfer.getData('text/plain'); if (!rows[id]) return;
                var o = owner(id); if (o > -1) groups[o].ids.splice(groups[o].ids.indexOf(id), 1);
                g.ids.push(id); save(); render();
            });
            list.appendChild(box);
        });
        Object.keys(rows).forEach(function (id) {
            var o = owner(id), tag = rows[id].querySelector('.grp-tag');
            if (tag) tag.textContent = o > -1 ? 'กลุ่ม: ' + groups[o].name : '';
            rows[id].style.background = o > -1 ? '#f0f9ff' : '';
        });
    }
    list.addEventListener('click', function (e) {
        var b = e.target.closest('button'); if (!b) return;
        if (b.dataset.del !== undefined) { groups.splice(+b.dataset.del, 1); }
        else if (b.dataset.rm) { var p = b.dataset.rm.split(':'); var ids = groups[+p[0]].ids; ids.splice(ids.indexOf(p[1]), 1); }
        else return;
        save(); render();
    });
    list.addEventListener('change', function (e) { if (e.target.dataset.name !== undefined) { groups[+e.target.dataset.name].name = e.target.value; save(); render(); } });
    document.getElementById('grp-add').addEventListener('click', function () { groups.push({name: 'กลุ่มที่ ' + (groups.length + 1), ids: []}); save(); render(); });
    Object.keys(rows).forEach(function (id) {
        rows[id].draggable = true; rows[id].style.cursor = 'grab';
        rows[id].addEventListener('dragstart', function (e) { e.dataTransfer.setData('text/plain', id); e.dataTransfer.effectAllowed = 'move'; });
    });
    if (!groups.length) groups.push({name: 'กลุ่มที่ 1', ids: []});
    render();
})();
</script>
@endif
<script>
(function(){var i=document.getElementById('tbl-search'),c=document.getElementById('tbl-search-count');if(!i)return;var rs=document.querySelectorAll('.pr-table:last-of-type tbody tr');
var dA=document.getElementById('dash-activities'),dTm=document.getElementById('dash-teams'),dS=document.getElementById('dash-students'),dTe=document.getElementById('dash-teachers'),dJ=document.getElementById('dash-judges'),dJe=document.getElementById('dash-judges-est');
function fmt(n){return Number(n||0).toLocaleString('th-TH');}
i.addEventListener('input',function(){var q=i.value.trim().toLowerCase(),n=0,a=0,tm=0,s=0,te=0,j=0,je=0;rs.forEach(function(tr){var ok=!q||tr.textContent.toLowerCase().indexOf(q)>-1;tr.style.display=ok?'':'none';if(ok){n++;if(tr.dataset.aid){a++;tm+=+tr.dataset.teams;s+=+tr.dataset.students;te+=+tr.dataset.teachers;j+=+tr.dataset.judges;je+=+tr.dataset.judgesEst;}}});c.textContent=q?('พบ '+n+' แถว'):'';if(dA){dA.textContent=fmt(a);dTm.textContent=fmt(tm);dS.textContent=fmt(s);dTe.textContent=fmt(te);dJ.textContent=fmt(j);if(dJe)dJe.textContent=fmt(je);}});
i.addEventListener('keydown',function(e){if(e.key==='Enter')e.preventDefault();});})();
</script>
@endsection
