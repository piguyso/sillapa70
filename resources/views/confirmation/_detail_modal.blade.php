{{-- Modal แสดงรายละเอียดรายชื่อนักเรียน/ครู และประวัติ Log การยืนยัน/ยกเลิกของโรงเรียน --}}
<div id="schoolConfirmDetailModal" class="hidden fixed inset-0 z-[110] bg-slate-900/75 backdrop-blur-sm flex items-center justify-center p-3 sm:p-5 overflow-y-auto" role="dialog" aria-modal="true">
    <div class="bg-white rounded-3xl w-[92vw] max-w-5xl shadow-2xl border border-slate-200 overflow-hidden my-auto font-sarabun text-slate-800">
        <div class="px-6 py-4 text-white flex items-center justify-between gap-4" style="background: linear-gradient(135deg, var(--ui-secondary, #0f172a), var(--ui-primary, #059669));">
            <div class="min-w-0">
                <h3 id="scdm_title" class="text-base sm:text-lg font-black text-white truncate">รายละเอียดการยืนยันข้อมูล</h3>
                <p id="scdm_subtitle" class="text-xs text-white/85 mt-0.5 truncate"></p>
            </div>
            <button type="button" onclick="window.SchoolConfirmDetailModal.close()" class="w-9 h-9 rounded-xl bg-white/15 hover:bg-white/25 text-white flex items-center justify-center shrink-0 transition" aria-label="ปิดหน้าต่าง">
                <i class="ri-close-line text-xl"></i>
            </button>
        </div>

        <div id="scdm_body" class="p-5 sm:p-6 space-y-5 max-h-[78vh] overflow-y-auto">
            <div class="py-12 text-center text-slate-400 font-bold">
                <i class="ri-loader-4-line animate-spin text-2xl"></i> กำลังโหลดข้อมูล...
            </div>
        </div>

        <div class="px-6 py-3.5 bg-slate-50 border-t border-slate-200 flex justify-end">
            <x-form.button type="button" variant="secondary" onclick="window.SchoolConfirmDetailModal.close()">ปิดหน้าต่าง</x-form.button>
        </div>
    </div>
</div>

@once
<script>
window.SchoolConfirmDetailModal = (function () {
    function esc(s) {
        return String(s ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function close() {
        document.getElementById('schoolConfirmDetailModal')?.classList.add('hidden');
    }

    async function open(url) {
        const modal = document.getElementById('schoolConfirmDetailModal');
        const body = document.getElementById('scdm_body');
        const title = document.getElementById('scdm_title');
        const subtitle = document.getElementById('scdm_subtitle');
        if (!modal || !body) return;

        title.textContent = 'รายละเอียดการยืนยันข้อมูล';
        subtitle.textContent = 'กำลังโหลด...';
        body.innerHTML = '<div class="py-12 text-center text-slate-400 font-bold"><i class="ri-loader-4-line animate-spin text-2xl"></i> กำลังโหลดข้อมูล...</div>';
        modal.classList.remove('hidden');

        try {
            const res = await fetch(url, { headers: { 'Accept': 'application/json' } });
            const data = await res.json();
            if (!res.ok) {
                body.innerHTML = `<div class="p-4 rounded-2xl bg-red-50 border border-red-200 text-red-700 text-sm font-bold">${esc(data.message || 'ไม่สามารถโหลดข้อมูลได้')}</div>`;
                return;
            }

            title.textContent = data.school.name + (data.school.code ? ` (${data.school.code})` : '');
            subtitle.textContent = data.schoolgroup.name;

            const statusHtml = data.is_confirmed
                ? `<div class="p-4 rounded-2xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs sm:text-sm font-bold flex flex-wrap items-center justify-between gap-2">
                        <div><i class="ri-checkbox-circle-fill text-lg align-middle mr-1"></i> ยืนยันข้อมูลแล้ว โดย <u>${esc(data.confirmation.director_name)}</u></div>
                        <div class="text-emerald-700"><i class="ri-time-line mr-1"></i>${esc(data.confirmation.confirmed_at)}</div>
                   </div>`
                : (data.confirmation && data.confirmation.status === 'cancelled'
                    ? `<div class="p-4 rounded-2xl bg-amber-50 border border-amber-200 text-amber-800 text-xs sm:text-sm font-bold">
                            <i class="ri-error-warning-fill text-lg align-middle mr-1"></i> ยกเลิกการยืนยันเมื่อ ${esc(data.confirmation.cancelled_at)}
                            ${data.confirmation.cancel_reason ? `<div class="font-normal mt-1">เหตุผล: ${esc(data.confirmation.cancel_reason)}</div>` : ''}
                       </div>`
                    : `<div class="p-4 rounded-2xl bg-red-50 border border-red-200 text-red-700 text-xs sm:text-sm font-bold">
                            <i class="ri-close-circle-fill text-lg align-middle mr-1"></i> โรงเรียนนี้ยังไม่ยืนยันข้อมูล
                       </div>`);

            const statsHtml = `
                <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
                    <div class="p-3 rounded-2xl bg-slate-50 border border-slate-200 text-center">
                        <div class="text-[11px] font-bold text-slate-500">รายการแข่งขัน</div>
                        <div class="text-xl font-black text-slate-800 mt-0.5">${data.summary.activities_count}</div>
                    </div>
                    <div class="p-3 rounded-2xl bg-slate-50 border border-slate-200 text-center">
                        <div class="text-[11px] font-bold text-slate-500">จำนวนทีม</div>
                        <div class="text-xl font-black text-slate-800 mt-0.5">${data.summary.teams_count}</div>
                    </div>
                    <div class="p-3 rounded-2xl bg-emerald-50 border border-emerald-200 text-center">
                        <div class="text-[11px] font-bold text-emerald-700">นักเรียน (คน)</div>
                        <div class="text-xl font-black text-emerald-700 mt-0.5">${data.summary.students_count}</div>
                    </div>
                    <div class="p-3 rounded-2xl bg-sky-50 border border-sky-200 text-center">
                        <div class="text-[11px] font-bold text-sky-700">ครูผู้ควบคุม (คน)</div>
                        <div class="text-xl font-black text-sky-700 mt-0.5">${data.summary.teachers_count}</div>
                    </div>
                </div>`;

            const itemsHtml = data.items.length
                ? `<div class="border border-slate-200 rounded-2xl overflow-hidden">
                    <div class="overflow-x-auto max-h-64 overflow-y-auto">
                        <table class="w-full text-xs text-left border-collapse">
                            <thead class="bg-slate-100 text-slate-600 sticky top-0">
                                <tr>
                                    <th class="px-3 py-2 font-black">รายการแข่งขัน</th>
                                    <th class="px-3 py-2 font-black">นักเรียน</th>
                                    <th class="px-3 py-2 font-black">ครูผู้ควบคุม</th>
                                    <th class="px-3 py-2 font-black text-center whitespace-nowrap">ผลการแข่งขัน</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                ${data.items.map(it => {
                                    let resHtml = '<span class="px-2 py-0.5 rounded-full bg-slate-100 text-slate-600 font-bold whitespace-nowrap">รอประกาศ</span>';
                                    if (it.result_announced) {
                                        const scoreLine = it.score_text !== null && it.score_text !== undefined
                                            ? `<div class="text-[11px] text-slate-500 mt-0.5">คะแนน ${esc(it.score_text)}</div>` : '';
                                        const repLine = it.is_representative
                                            ? '<div class="mt-0.5"><span class="px-1.5 py-0.5 rounded-full text-[10px] font-black" style="background-color:#dcfce7;color:#166534;">ตัวแทนระดับเขต</span></div>' : '';
                                        resHtml = `<div class="font-bold text-slate-800 whitespace-nowrap">${esc(it.result_label)}</div>${scoreLine}${repLine}`;
                                    }
                                    return `
                                    <tr class="${it.is_empty ? 'bg-red-50/50' : ''}">
                                        <td class="px-3 py-2 align-top">
                                            <div class="font-bold text-slate-800">${esc(it.activity_name)} ${it.class_name ? `<span class="text-slate-500">(${esc(it.class_name)})</span>` : ''}</div>
                                            <div class="text-[11px] text-slate-400">${esc(it.subject_name)} • ทีมที่ ${it.team_no}</div>
                                        </td>
                                        <td class="px-3 py-2 align-top">
                                            ${it.students.length ? it.students.map((s, i) => `<div>${i + 1}. ${esc(s)}</div>`).join('') : '<span class="text-red-500 font-bold">ไม่มีรายชื่อ</span>'}
                                        </td>
                                        <td class="px-3 py-2 align-top">
                                            ${it.teachers.length ? it.teachers.map((t, i) => `<div>${i + 1}. ${esc(t)}</div>`).join('') : '<span class="text-slate-400">-</span>'}
                                        </td>
                                        <td class="px-3 py-2 align-top text-center">${resHtml}</td>
                                    </tr>`;
                                }).join('')}
                            </tbody>
                        </table>
                    </div>
                  </div>`
                : '<div class="p-4 rounded-2xl bg-slate-50 text-center text-xs text-slate-400 font-bold">ไม่มีรายการลงทะเบียนในเครือข่ายนี้</div>';

            const logsHtml = data.logs.length
                ? `<div class="border border-slate-200 rounded-2xl overflow-hidden">
                    <div class="overflow-x-auto">
                        <table class="w-full text-xs text-left border-collapse">
                            <thead class="bg-slate-100 text-slate-600">
                                <tr>
                                    <th class="px-3 py-2 font-black whitespace-nowrap">วัน-เวลา</th>
                                    <th class="px-3 py-2 font-black text-center whitespace-nowrap">การกระทำ</th>
                                    <th class="px-3 py-2 font-black">ชื่อ ผอ.</th>
                                    <th class="px-3 py-2 font-black">เหตุผล / รายละเอียด</th>
                                    <th class="px-3 py-2 font-black whitespace-nowrap">บัญชีผู้ใช้ / IP</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                ${data.logs.map(l => `
                                    <tr>
                                        <td class="px-3 py-2 whitespace-nowrap font-semibold text-slate-600">${esc(l.created_at)}</td>
                                        <td class="px-3 py-2 text-center whitespace-nowrap">
                                            ${l.action === 'confirmed'
                                                ? '<span class="px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-700 font-black">ยืนยันข้อมูล</span>'
                                                : '<span class="px-2 py-0.5 rounded-full bg-amber-100 text-amber-800 font-black">ยกเลิกยืนยัน</span>'}
                                        </td>
                                        <td class="px-3 py-2 font-bold text-slate-800">${esc(l.director_name)}</td>
                                        <td class="px-3 py-2 text-slate-600">
                                            ${l.reason ? `<div>${esc(l.reason)}</div>` : ''}
                                            ${l.snapshot ? `<div class="text-[11px] text-slate-400">รายการ ${l.snapshot.activities_count ?? 0} | ทีม ${l.snapshot.teams_count ?? 0} | นร. ${l.snapshot.students_count ?? 0} | ครู ${l.snapshot.teachers_count ?? 0}</div>` : ''}
                                        </td>
                                        <td class="px-3 py-2 whitespace-nowrap text-slate-500">${esc(l.actor_username || '-')} <span class="text-[11px]">(${esc(l.ip_address || '-')})</span></td>
                                    </tr>
                                `).join('')}
                            </tbody>
                        </table>
                    </div>
                  </div>`
                : '<div class="p-4 rounded-2xl bg-slate-50 text-center text-xs text-slate-400 font-bold">ยังไม่มีประวัติการยืนยันหรือยกเลิก</div>';

            body.innerHTML = `
                ${statusHtml}
                ${statsHtml}
                <div class="space-y-2">
                    <h4 class="text-sm font-black text-slate-800"><i class="ri-list-check-2 mr-1"></i> รายการแข่งขันและรายชื่อนักเรียน / ครูผู้ควบคุม</h4>
                    ${itemsHtml}
                </div>
                <div class="space-y-2">
                    <h4 class="text-sm font-black text-slate-800"><i class="ri-history-line mr-1"></i> ประวัติการยืนยันและยกเลิกทั้งหมด (${data.logs.length} ครั้ง)</h4>
                    ${logsHtml}
                </div>
            `;
        } catch (err) {
            body.innerHTML = '<div class="p-4 rounded-2xl bg-red-50 border border-red-200 text-red-700 text-sm font-bold">ไม่สามารถเชื่อมต่อเซิร์ฟเวอร์ได้</div>';
        }
    }

    return { open, close };
})();
</script>
@endonce
