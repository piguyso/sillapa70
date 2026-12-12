@props([
    'id' => 'excelImportModal',
    'title' => 'นำเข้าข้อมูลด้วย Excel',
    'subtitle' => '',
    'hint' => '',
    'templateUrl',
    'previewUrl',
    'commitUrl',
    'columns' => [],
])

<div id="{{ $id }}" class="hidden fixed inset-0 z-[110] bg-slate-900/75 backdrop-blur-sm flex items-center justify-center p-3 sm:p-5 overflow-y-auto" role="dialog" aria-modal="true" aria-labelledby="{{ $id }}_title">
    <div class="bg-white rounded-3xl w-[90vw] max-w-[90vw] shadow-2xl border border-slate-200 overflow-hidden my-auto font-sarabun text-slate-800">
        {{-- Header --}}
        <div class="px-6 py-5 text-white flex items-center justify-between gap-4" style="background: linear-gradient(135deg, var(--ui-secondary, #0f172a), var(--ui-primary, #059669));">
            <div class="flex items-center gap-3 min-w-0">
                <div class="w-11 h-11 rounded-2xl bg-white/20 flex items-center justify-center shrink-0">
                    <i class="ri-file-excel-2-line text-2xl text-white"></i>
                </div>
                <div class="min-w-0">
                    <h3 id="{{ $id }}_title" class="text-base sm:text-lg font-black leading-tight text-white truncate">{{ $title }}</h3>
                    @if($subtitle)
                        <p class="text-xs text-white/85 mt-0.5 truncate">{{ $subtitle }}</p>
                    @endif
                </div>
            </div>
            <button type="button" onclick="window.ExcelImportModal.close('{{ $id }}')" class="w-9 h-9 rounded-xl bg-white/15 hover:bg-white/25 text-white flex items-center justify-center shrink-0 transition-all" aria-label="ปิดหน้าต่าง">
                <i class="ri-close-line text-xl"></i>
            </button>
        </div>

        {{-- Body --}}
        <div class="p-5 sm:p-6 space-y-5 max-h-[78vh] overflow-y-auto">
            {{-- ขั้นที่ 1: ดาวน์โหลดไฟล์แม่แบบ --}}
            <div class="p-4 rounded-2xl bg-slate-50 border border-slate-200 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div class="space-y-1">
                    <p class="text-sm font-black text-slate-800 flex items-center gap-1.5">
                        <span class="w-6 h-6 rounded-full text-white text-xs font-black inline-flex items-center justify-center shrink-0" style="background-color: var(--ui-primary, #059669);">1</span>
                        ดาวน์โหลดไฟล์แม่แบบ Excel (.xlsx)
                    </p>
                    @if($hint)
                        <p class="text-xs text-slate-500 pl-7">{{ $hint }}</p>
                    @endif
                </div>
                <a href="{{ $templateUrl }}" class="ui-btn ui-btn-secondary text-xs whitespace-nowrap shrink-0">
                    <i class="ri-download-2-line"></i> ดาวน์โหลดแม่แบบ (.xlsx)
                </a>
            </div>

            {{-- ขั้นที่ 2: เลือกไฟล์และตรวจสอบ --}}
            <div class="p-4 rounded-2xl bg-white border border-slate-200 space-y-3">
                <p class="text-sm font-black text-slate-800 flex items-center gap-1.5">
                    <span class="w-6 h-6 rounded-full text-white text-xs font-black inline-flex items-center justify-center shrink-0" style="background-color: var(--ui-primary, #059669);">2</span>
                    เลือกไฟล์ที่กรอกข้อมูลแล้วเพื่อตรวจสอบก่อนนำเข้า
                </p>
                <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-3 pl-0 sm:pl-7">
                    <input
                        type="file"
                        id="{{ $id }}_file"
                        accept=".xlsx,.xls,.csv"
                        class="ui-file block w-full text-xs text-slate-600 file:mr-3 file:py-2 file:px-4 file:rounded-xl file:border-0 file:text-xs file:font-bold file:bg-slate-100 file:text-slate-700 hover:file:bg-slate-200 cursor-pointer"
                    >
                    <x-form.button type="button" variant="primary" id="{{ $id }}_btn_preview" onclick="window.ExcelImportModal.preview('{{ $id }}')" class="whitespace-nowrap shrink-0">
                        <i class="ri-search-eye-line"></i> ตรวจสอบไฟล์
                    </x-form.button>
                </div>
                <div class="pl-0 sm:pl-7 pt-1">
                    <label for="{{ $id }}_overwrite" class="inline-flex items-start sm:items-center gap-2.5 cursor-pointer select-none px-3 py-2 rounded-xl bg-slate-50 border border-slate-200 hover:bg-slate-100 transition-colors">
                        <input
                            type="checkbox"
                            id="{{ $id }}_overwrite"
                            name="overwrite_duplicates"
                            value="1"
                            onchange="window.ExcelImportModal.onOverwriteChange('{{ $id }}')"
                            class="w-4 h-4 mt-0.5 sm:mt-0 rounded border-slate-300 cursor-pointer shrink-0"
                            style="accent-color: var(--ui-primary, #059669);"
                        >
                        <span class="text-xs font-bold text-slate-700 leading-snug">
                            ทับข้อมูลที่ซ้ำในระบบ
                            <span class="font-normal text-slate-500">(หากพบชื่อ-นามสกุลซ้ำกับข้อมูลเดิม จะอัปเดตคำนำหน้า/ตำแหน่งทับแทนการข้าม)</span>
                        </span>
                    </label>
                </div>
                <p id="{{ $id }}_file_error" class="ui-error hidden pl-0 sm:pl-7"></p>
                <p class="text-[11px] text-slate-400 pl-0 sm:pl-7">รองรับไฟล์ .xlsx, .xls และ .csv ขนาดไม่เกิน 5 MB (สูงสุด 3,000 แถวต่อครั้ง)</p>
            </div>

            {{-- ขั้นที่ 3: ผลการตรวจสอบ (Preview) --}}
            <div id="{{ $id }}_preview_section" class="hidden space-y-4">
                {{-- แถบสรุป 5 การ์ด --}}
                <div class="grid grid-cols-2 sm:grid-cols-5 gap-3">
                    <div class="p-3 rounded-2xl bg-slate-50 border border-slate-200 text-center">
                        <p class="text-[11px] font-bold text-slate-500">ข้อมูลทั้งหมด</p>
                        <p id="{{ $id }}_stat_total" class="text-2xl font-black text-slate-800 mt-0.5">0</p>
                    </div>
                    <div class="p-3 rounded-2xl bg-emerald-50 border border-emerald-200 text-center">
                        <p class="text-[11px] font-bold text-emerald-700">เพิ่มใหม่</p>
                        <p id="{{ $id }}_stat_valid" class="text-2xl font-black text-emerald-700 mt-0.5">0</p>
                    </div>
                    <div class="p-3 rounded-2xl bg-sky-50 border border-sky-200 text-center">
                        <p class="text-[11px] font-bold text-sky-700">อัปเดตทับ</p>
                        <p id="{{ $id }}_stat_update" class="text-2xl font-black text-sky-700 mt-0.5">0</p>
                    </div>
                    <div class="p-3 rounded-2xl bg-amber-50 border border-amber-200 text-center">
                        <p class="text-[11px] font-bold text-amber-700">ซ้ำ (ข้าม)</p>
                        <p id="{{ $id }}_stat_dup" class="text-2xl font-black text-amber-700 mt-0.5">0</p>
                    </div>
                    <div class="p-3 rounded-2xl bg-red-50 border border-red-200 text-center col-span-2 sm:col-span-1">
                        <p class="text-[11px] font-bold text-red-700">ผิดพลาด</p>
                        <p id="{{ $id }}_stat_error" class="text-2xl font-black text-red-600 mt-0.5">0</p>
                    </div>
                </div>

                {{-- แถบสถานะผลตรวจ --}}
                <div id="{{ $id }}_status_banner" class="p-3.5 rounded-2xl text-xs font-bold flex items-start gap-2.5"></div>

                {{-- ตัวกรองตาราง Preview --}}
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div class="flex flex-wrap items-center gap-1.5" id="{{ $id }}_filters">
                        <button type="button" data-filter="all" onclick="window.ExcelImportModal.filter('{{ $id }}', 'all')" class="px-3 py-1.5 rounded-xl text-xs font-bold bg-slate-800 text-white">ทั้งหมด</button>
                        <button type="button" data-filter="error" onclick="window.ExcelImportModal.filter('{{ $id }}', 'error')" class="px-3 py-1.5 rounded-xl text-xs font-bold bg-slate-100 text-slate-600 hover:bg-slate-200">เฉพาะผิดพลาด</button>
                        <button type="button" data-filter="update" onclick="window.ExcelImportModal.filter('{{ $id }}', 'update')" class="px-3 py-1.5 rounded-xl text-xs font-bold bg-slate-100 text-slate-600 hover:bg-slate-200">เฉพาะอัปเดตทับ</button>
                        <button type="button" data-filter="duplicate" onclick="window.ExcelImportModal.filter('{{ $id }}', 'duplicate')" class="px-3 py-1.5 rounded-xl text-xs font-bold bg-slate-100 text-slate-600 hover:bg-slate-200">เฉพาะซ้ำ</button>
                        <button type="button" data-filter="valid" onclick="window.ExcelImportModal.filter('{{ $id }}', 'valid')" class="px-3 py-1.5 rounded-xl text-xs font-bold bg-slate-100 text-slate-600 hover:bg-slate-200">เฉพาะเพิ่มใหม่</button>
                    </div>
                    <p id="{{ $id }}_sample_note" class="text-[11px] text-slate-400 hidden"></p>
                </div>

                {{-- ตาราง Preview --}}
                <div class="border border-slate-200 rounded-2xl overflow-hidden">
                    <div class="overflow-x-auto max-h-[45vh] overflow-y-auto">
                        <table class="w-full text-left text-xs border-collapse">
                            <thead class="bg-slate-100 text-slate-600 sticky top-0 z-10">
                                <tr>
                                    <th class="px-3 py-2.5 font-black text-center whitespace-nowrap">แถว</th>
                                    @foreach($columns as $col)
                                        <th class="px-3 py-2.5 font-black whitespace-nowrap">{{ $col }}</th>
                                    @endforeach
                                    <th class="px-3 py-2.5 font-black text-center whitespace-nowrap">สถานะ</th>
                                    <th class="px-3 py-2.5 font-black">รายละเอียด / หมายเหตุ</th>
                                </tr>
                            </thead>
                            <tbody id="{{ $id }}_tbody" class="divide-y divide-slate-100 bg-white"></tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        {{-- Footer --}}
        <div class="px-6 py-4 bg-slate-50 border-t border-slate-200 flex flex-wrap items-center justify-end gap-2">
            <x-form.button type="button" variant="secondary" onclick="window.ExcelImportModal.close('{{ $id }}')">ปิดหน้าต่าง</x-form.button>
            <x-form.button type="button" variant="primary" id="{{ $id }}_btn_commit" disabled onclick="window.ExcelImportModal.commit('{{ $id }}')" class="opacity-50 cursor-not-allowed">
                <i class="ri-check-double-line"></i> ยืนยันนำเข้าข้อมูล
            </x-form.button>
        </div>
    </div>
</div>

@once
<script>
window.ExcelImportModal = (function () {
    const configs = {};
    const state = {};

    function esc(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function register(id, cfg) {
        configs[id] = cfg;
        state[id] = { token: null, rows: [], summary: null, filter: 'all' };
    }

    function open(id) {
        const modal = document.getElementById(id);
        if (!modal) return;
        reset(id);
        modal.classList.remove('hidden');
    }

    function close(id) {
        document.getElementById(id)?.classList.add('hidden');
    }

    function reset(id) {
        state[id] = { token: null, rows: [], summary: null, filter: 'all' };
        const fileEl = document.getElementById(id + '_file');
        if (fileEl) fileEl.value = '';
        const overwriteEl = document.getElementById(id + '_overwrite');
        if (overwriteEl) overwriteEl.checked = false;
        hideError(id);
        document.getElementById(id + '_preview_section')?.classList.add('hidden');
        setCommitEnabled(id, false, 'ยืนยันนำเข้าข้อมูล');
    }

    function onOverwriteChange(id) {
        const fileInput = document.getElementById(id + '_file');
        if (fileInput && fileInput.files && fileInput.files.length > 0) {
            preview(id);
        }
    }

    function formatActionLabel(s) {
        const parts = [];
        if ((s.valid || 0) > 0) parts.push(`เพิ่มใหม่ ${s.valid}`);
        if ((s.update || 0) > 0) parts.push(`อัปเดตทับ ${s.update}`);
        return parts.length ? `ยืนยัน (${parts.join(' / ')} รายการ)` : 'ยืนยันนำเข้าข้อมูล';
    }

    function showError(id, msg) {
        const el = document.getElementById(id + '_file_error');
        if (!el) return;
        el.textContent = msg;
        el.classList.remove('hidden');
    }

    function hideError(id) {
        const el = document.getElementById(id + '_file_error');
        if (!el) return;
        el.textContent = '';
        el.classList.add('hidden');
    }

    function setCommitEnabled(id, enabled, label) {
        const btn = document.getElementById(id + '_btn_commit');
        if (!btn) return;
        btn.disabled = !enabled;
        btn.classList.toggle('opacity-50', !enabled);
        btn.classList.toggle('cursor-not-allowed', !enabled);
        btn.innerHTML = `<i class="ri-check-double-line"></i> ${esc(label)}`;
    }

    async function preview(id) {
        const cfg = configs[id];
        const fileInput = document.getElementById(id + '_file');
        const overwriteEl = document.getElementById(id + '_overwrite');
        const btn = document.getElementById(id + '_btn_preview');
        if (!cfg || !fileInput) return;

        hideError(id);
        const file = fileInput.files?.[0];
        if (!file) {
            showError(id, 'กรุณาเลือกไฟล์ Excel (.xlsx, .xls หรือ .csv) ก่อนกดตรวจสอบ');
            return;
        }

        const formData = new FormData();
        formData.append('file', file);
        formData.append('overwrite_duplicates', overwriteEl && overwriteEl.checked ? '1' : '0');
        const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

        btn.disabled = true;
        btn.innerHTML = '<i class="ri-loader-4-line animate-spin"></i> กำลังตรวจสอบ...';
        setCommitEnabled(id, false, 'ยืนยันนำเข้าข้อมูล');

        try {
            const res = await fetch(cfg.previewUrl, {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' },
                body: formData,
            });
            const data = await res.json().catch(() => ({}));

            if (!res.ok) {
                const msg = data?.errors?.file?.[0] || data?.message || 'เกิดข้อผิดพลาดในการตรวจสอบไฟล์';
                showError(id, msg);
                document.getElementById(id + '_preview_section')?.classList.add('hidden');
                return;
            }

            state[id] = {
                token: data.import_token || null,
                rows: data.rows || [],
                summary: data.summary || { total: 0, valid: 0, update: 0, duplicate: 0, error: 0, skipped_sample: 0 },
                filter: 'all',
            };
            renderPreview(id, data);
        } catch (err) {
            showError(id, 'ไม่สามารถเชื่อมต่อเซิร์ฟเวอร์ได้ กรุณาลองใหม่อีกครั้ง');
        } finally {
            btn.disabled = false;
            btn.innerHTML = '<i class="ri-search-eye-line"></i> ตรวจสอบไฟล์';
        }
    }

    function renderPreview(id, data) {
        const s = state[id].summary;
        const validCount = s.valid || 0;
        const updateCount = s.update || 0;
        const dupCount = s.duplicate || 0;
        const actionableCount = validCount + updateCount;

        document.getElementById(id + '_preview_section')?.classList.remove('hidden');
        document.getElementById(id + '_stat_total').textContent = s.total || 0;
        document.getElementById(id + '_stat_valid').textContent = validCount;
        document.getElementById(id + '_stat_update').textContent = updateCount;
        document.getElementById(id + '_stat_dup').textContent = dupCount;
        document.getElementById(id + '_stat_error').textContent = s.error || 0;

        const sampleNote = document.getElementById(id + '_sample_note');
        if (sampleNote) {
            if (s.skipped_sample > 0) {
                sampleNote.textContent = `* ข้ามแถว [ตัวอย่าง] อัตโนมัติ ${s.skipped_sample} แถว`;
                sampleNote.classList.remove('hidden');
            } else {
                sampleNote.classList.add('hidden');
            }
        }

        const banner = document.getElementById(id + '_status_banner');
        if (s.error > 0) {
            banner.className = 'p-3.5 rounded-2xl text-xs font-bold flex items-start gap-2.5 bg-red-50 border border-red-200 text-red-700';
            banner.innerHTML = `<i class="ri-error-warning-fill text-lg shrink-0"></i><span>พบข้อมูลผิดพลาด ${s.error} แถว — กรุณาแก้ไขไฟล์ Excel ให้ถูกต้องครบทุกแถวแล้วอัปโหลดตรวจสอบใหม่อีกครั้ง (ระบบไม่อนุญาตให้นำเข้าเมื่อยังมีแถวผิดพลาด)</span>`;
            setCommitEnabled(id, false, 'แก้ไขข้อผิดพลาดก่อนนำเข้า');
        } else if (actionableCount === 0) {
            banner.className = 'p-3.5 rounded-2xl text-xs font-bold flex items-start gap-2.5 bg-amber-50 border border-amber-200 text-amber-800';
            let emptyReason = 'กรุณากรอกข้อมูลตั้งแต่แถวที่ 2 ในแผ่นงาน "ข้อมูลนำเข้า"';
            if (dupCount > 0) {
                emptyReason = 'ทุกแถวมีอยู่ในระบบแล้ว หากต้องการอัปเดตทับข้อมูลเดิม กรุณาติ๊กเลือก "ทับข้อมูลที่ซ้ำในระบบ" ด้านบน';
            } else if (s.skipped_sample > 0) {
                emptyReason = `พบเฉพาะแถวตัวอย่างที่มีคำว่า [ตัวอย่าง] จำนวน ${s.skipped_sample} แถว กรุณาลบคำว่า [ตัวอย่าง] ออกหรือกรอกข้อมูลจริงในแถวใหม่`;
            }
            banner.innerHTML = `<i class="ri-information-fill text-lg shrink-0"></i><span>ไม่พบข้อมูลที่พร้อมนำเข้า (${emptyReason})</span>`;
            setCommitEnabled(id, false, 'ไม่มีข้อมูลให้นำเข้า');
        } else {
            banner.className = 'p-3.5 rounded-2xl text-xs font-bold flex items-start gap-2.5 bg-emerald-50 border border-emerald-200 text-emerald-800';
            const parts = [];
            if (validCount > 0) parts.push(`เพิ่มข้อมูลใหม่ ${validCount} รายการ`);
            if (updateCount > 0) parts.push(`อัปเดตทับข้อมูลเดิม ${updateCount} รายการ`);
            const dupText = dupCount > 0 ? ` (ข้ามซ้ำอัตโนมัติ ${dupCount} รายการ)` : '';
            banner.innerHTML = `<i class="ri-checkbox-circle-fill text-lg shrink-0"></i><span>ตรวจสอบผ่านทั้งหมด! พร้อม${parts.join(' และ ')}${dupText}</span>`;
            setCommitEnabled(id, Boolean(data.can_commit), formatActionLabel(s));
        }

        filter(id, s.error > 0 ? 'error' : 'all');
    }

    function filter(id, mode) {
        if (!state[id]) return;
        state[id].filter = mode;
        const filterWrap = document.getElementById(id + '_filters');
        if (filterWrap) {
            filterWrap.querySelectorAll('button[data-filter]').forEach((b) => {
                const active = b.dataset.filter === mode;
                b.className = active
                    ? 'px-3 py-1.5 rounded-xl text-xs font-bold bg-slate-800 text-white'
                    : 'px-3 py-1.5 rounded-xl text-xs font-bold bg-slate-100 text-slate-600 hover:bg-slate-200';
            });
        }

        const tbody = document.getElementById(id + '_tbody');
        if (!tbody) return;
        const rows = state[id].rows.filter((r) => mode === 'all' || r.status === mode);
        const colSpan = (configs[id]?.columnsCount || 4) + 3;

        if (!rows.length) {
            tbody.innerHTML = `<tr><td colspan="${colSpan}" class="px-4 py-8 text-center text-slate-400 font-bold">ไม่มีรายการในหมวดหมู่นี้</td></tr>`;
            return;
        }

        tbody.innerHTML = rows.map((r) => {
            const rowBg = r.status === 'error'
                ? 'bg-red-50/60'
                : (r.status === 'update'
                    ? 'bg-sky-50/60'
                    : (r.status === 'duplicate' ? 'bg-amber-50/50' : 'hover:bg-slate-50'));
            const badge = r.status === 'error'
                ? '<span class="px-2 py-0.5 rounded-lg bg-red-100 text-red-700 font-black whitespace-nowrap">ผิดพลาด</span>'
                : (r.status === 'update'
                    ? '<span class="px-2 py-0.5 rounded-lg bg-sky-100 text-sky-700 font-black whitespace-nowrap">อัปเดตทับ</span>'
                    : (r.status === 'duplicate'
                        ? '<span class="px-2 py-0.5 rounded-lg bg-amber-100 text-amber-800 font-black whitespace-nowrap">ซ้ำ (ข้าม)</span>'
                        : '<span class="px-2 py-0.5 rounded-lg bg-emerald-100 text-emerald-700 font-black whitespace-nowrap">เพิ่มใหม่</span>'));
            const detailParts = [];
            (r.errors || []).forEach((e) => detailParts.push(`<div class="text-red-600 font-bold">• ${esc(e)}</div>`));
            (r.notes || []).forEach((n) => detailParts.push(`<div class="text-slate-600">• ${esc(n)}</div>`));
            const colsHtml = (r.columns || []).map((c) => `<td class="px-3 py-2.5 text-slate-700 font-semibold">${esc(c)}</td>`).join('');

            return `<tr class="${rowBg}">
                <td class="px-3 py-2.5 text-center font-black text-slate-500">${esc(r.row)}</td>
                ${colsHtml}
                <td class="px-3 py-2.5 text-center">${badge}</td>
                <td class="px-3 py-2.5">${detailParts.join('') || '<span class="text-slate-400">-</span>'}</td>
            </tr>`;
        }).join('');
    }

    function commit(id) {
        const st = state[id];
        const cfg = configs[id];
        const validCount = st?.summary?.valid || 0;
        const updateCount = st?.summary?.update || 0;
        const dupCount = st?.summary?.duplicate || 0;
        if (!st || !cfg || !st.token || !st.summary || st.summary.error > 0 || (validCount + updateCount) <= 0) {
            return;
        }

        const parts = [];
        if (validCount > 0) parts.push(`เพิ่มข้อมูลใหม่จำนวน ${validCount} รายการ`);
        if (updateCount > 0) parts.push(`อัปเดตทับข้อมูลเดิมจำนวน ${updateCount} รายการ`);
        const dupMsg = dupCount > 0 ? ` (และข้ามรายการซ้ำ ${dupCount} รายการ)` : '';

        appConfirm(`ยืนยันการ${parts.join(' และ ')}${dupMsg} ใช่หรือไม่?`, {
            title: 'ยืนยันการนำเข้าข้อมูลจาก Excel',
            confirmText: 'ยืนยันบันทึกข้อมูล',
            danger: false,
        }).then(async (confirmed) => {
            if (!confirmed) return;
            const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
            setCommitEnabled(id, false, 'กำลังบันทึกข้อมูล...');
            try {
                const res = await fetch(cfg.commitUrl, {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': csrf,
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                    },
                    body: JSON.stringify({ import_token: st.token }),
                });
                const data = await res.json().catch(() => ({}));
                if (!res.ok) {
                    const msg = data?.errors?.import_token?.[0] || data?.errors?.file?.[0] || data?.message || 'ไม่สามารถนำเข้าข้อมูลได้';
                    appAlert(msg, { title: 'นำเข้าข้อมูลไม่สำเร็จ' });
                    setCommitEnabled(id, false, 'กรุณาตรวจสอบไฟล์ใหม่');
                    return;
                }
                window.location.reload();
            } catch (err) {
                appAlert('ไม่สามารถเชื่อมต่อเซิร์ฟเวอร์ได้ กรุณาลองใหม่อีกครั้ง', { title: 'เกิดข้อผิดพลาด' });
                setCommitEnabled(id, true, formatActionLabel(st.summary));
            }
        });
    }

    return { register, open, close, preview, filter, commit, onOverwriteChange };
})();
</script>
@endonce

<script>
document.addEventListener('DOMContentLoaded', function () {
    window.ExcelImportModal.register(@json($id), {
        previewUrl: @json($previewUrl),
        commitUrl: @json($commitUrl),
        columnsCount: {{ count($columns) }},
    });
});
</script>
