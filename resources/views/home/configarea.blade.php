@extends('layouts.apparea')

@section('content')
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/cropperjs/1.5.13/cropper.min.css">
<script src="https://cdnjs.cloudflare.com/ajax/libs/cropperjs/1.5.13/cropper.min.js"></script>
@php
    $areaCfg = $config[0] ?? null;
    $areaJudgeMode = old('judge_certificate_mode', ($areaCfg?->judge_certificate_mode ?: 'shared'));
    $areaMainUrl = ($areaCfg && $areaCfg->app_certificate) ? get_secure_file_url('upload', $areaCfg->app_certificate, $areaCfg->app_year) : '';
    $areaJudgeUrl = ($areaCfg && $areaCfg->judge_certificate) ? get_secure_file_url('upload', $areaCfg->judge_certificate, $areaCfg->app_year) : '';
@endphp
<div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-10 font-sarabun text-slate-800">

    <div class="relative bg-gradient-to-r from-amber-800 to-orange-600 rounded-3xl shadow-xl p-8 md:p-12 mb-8 text-white overflow-hidden border-b-8 border-orange-500">
        <div class="relative z-10 text-white">
            <h2 class="text-xl md:text-2xl font-bold opacity-90 italic mb-2 text-white leading-none">
                {{ session('app_name')}} {{Auth::user()->getschoolgroup->schoolgroup_name}}
            </h2>
            <h1 class="text-3xl md:text-5xl font-black tracking-tight uppercase italic text-white leading-none">
                Configuration & Systems
            </h1>
        </div>
        <i class="ri-settings-4-line absolute -right-10 -bottom-10 text-[15rem] opacity-10 rotate-12 text-white"></i>
    </div>

    @if(Session::has('massage') || session('status'))
        <div class="mb-8 p-4 bg-emerald-50 border-l-4 border-emerald-500 text-emerald-700 rounded-xl shadow-sm font-bold animate-fade-in italic text-sm flex items-center gap-3">
            <i class="ri-checkbox-circle-fill text-xl text-emerald-500"></i> {{ Session::get('massage') ?: session('status') }}
        </div>
    @endif

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-8">
        
        <div class="lg:col-span-5">
            <div class="bg-white rounded-3xl shadow-xl shadow-slate-100 border border-slate-100 overflow-hidden">
                <div class="bg-amber-900 px-6 py-5 text-white flex items-center gap-3">
                    <div class="w-10 h-10 bg-white/20 rounded-2xl flex items-center justify-center backdrop-blur-sm text-white">
                        <i class="ri-award-line text-xl text-white"></i>
                    </div>
                    <div>
                        <h3 class="text-base font-black uppercase italic leading-none text-white">Certificate Setting</h3>
                        <p class="text-orange-200 text-xs mt-1 font-bold opacity-90 leading-none">ตั้งค่าพื้นหลังเกียรติบัตรระดับเครือข่าย</p>
                    </div>
                </div>

                <div class="p-6">
                    <form id="areaConfigCertForm" method="POST" enctype="multipart/form-data" action="{{ $areaCfg ? Route('config.update', $areaCfg->id) : '#' }}" onsubmit="return validateAreaConfigForm(event)" class="space-y-6">
                        {{ csrf_field() }}
                        <input type="hidden" name="_method" value="put">
                        <input type="hidden" name="cropped_certificate" id="area_cropped_certificate">
                        <input type="hidden" name="cropped_judge_certificate" id="area_cropped_judge_certificate">

                        {{-- ส่วนที่ 1: พื้นหลังเกียรติบัตรหลักเครือข่าย --}}
                        <div class="space-y-3">
                            <div class="flex items-center justify-between gap-2">
                                <h4 class="text-sm font-black text-slate-800 flex items-center gap-1.5">
                                    <i class="ri-file-shield-2-line text-orange-600"></i> 1. พื้นหลังเกียรติบัตรหลัก
                                </h4>
                                <span class="px-2 py-0.5 bg-orange-50 text-orange-700 border border-orange-200 rounded-lg text-[10px] font-bold">นักเรียน / ครู / ดำเนินงาน</span>
                            </div>

                            <div class="relative bg-slate-100 rounded-2xl border-2 border-dashed border-slate-300 p-2 overflow-hidden aspect-[1.414/1] flex items-center justify-center shadow-inner">
                                <img id="app_certificate_preview" src="{{ $areaMainUrl }}" class="w-full h-full object-contain rounded-xl {{ $areaMainUrl ? '' : 'hidden' }}" alt="พื้นหลังเกียรติบัตรหลัก">
                                <div id="no_img_placeholder" class="{{ $areaMainUrl ? 'hidden' : '' }} text-center text-slate-400">
                                    <i class="ri-image-add-line text-4xl"></i>
                                    <p class="text-xs font-bold mt-1">ยังไม่ได้เลือกรูปพื้นหลังหลัก</p>
                                </div>
                            </div>

                            <div class="bg-slate-50 p-3.5 rounded-2xl border border-slate-200 space-y-2">
                                <label class="block text-xs font-bold text-slate-600">อัปโหลดและครอปพื้นหลังหลัก (JPG, PNG, WebP — แนะนำ A4 แนวนอน)</label>
                                <input type="file"
                                       class="ui-file block w-full text-xs text-slate-500 file:mr-3 file:py-2 file:px-4 file:rounded-xl file:border-0 file:text-xs file:font-bold file:bg-orange-600 file:text-white hover:file:bg-orange-700 cursor-pointer"
                                       id="cert_input"
                                       accept="image/jpeg,image/png,image/webp">
                                @error('app_certificate')
                                    <p class="ui-error">{{ $message }}</p>
                                @enderror
                            </div>
                        </div>

                        <hr class="border-slate-100">

                        {{-- ส่วนที่ 2: พื้นหลังเกียรติบัตรกรรมการตัดสิน --}}
                        <div class="space-y-3">
                            <div class="flex items-center justify-between gap-2">
                                <h4 class="text-sm font-black text-slate-800 flex items-center gap-1.5">
                                    <i class="ri-award-line text-orange-600"></i> 2. พื้นหลังเกียรติบัตรกรรมการตัดสิน
                                </h4>
                                <span id="area_judge_mode_badge" class="px-2 py-0.5 rounded-lg text-[10px] font-bold {{ $areaJudgeMode === 'separate' ? 'bg-amber-50 text-amber-700 border border-amber-200' : 'bg-slate-100 text-slate-600 border border-slate-200' }}">
                                    {{ $areaJudgeMode === 'separate' ? 'แยกพื้นหลัง' : 'ใช้ร่วมกัน' }}
                                </span>
                            </div>

                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                                <label id="area_mode_card_shared" class="flex items-start gap-2 p-3 rounded-2xl border cursor-pointer transition-all {{ $areaJudgeMode === 'shared' ? 'border-orange-500 bg-orange-50/50' : 'border-slate-200 hover:border-slate-300' }}">
                                    <input type="radio" name="judge_certificate_mode" value="shared" {{ $areaJudgeMode === 'shared' ? 'checked' : '' }} onchange="toggleAreaJudgeMode('shared')" class="mt-0.5 accent-orange-600">
                                    <div class="leading-tight">
                                        <p class="text-xs font-black text-slate-800">ใช้ร่วมกับพื้นหลังเครือข่าย</p>
                                        <p class="text-[11px] text-slate-500 mt-0.5">ค่าเริ่มต้น</p>
                                    </div>
                                </label>
                                <label id="area_mode_card_separate" class="flex items-start gap-2 p-3 rounded-2xl border cursor-pointer transition-all {{ $areaJudgeMode === 'separate' ? 'border-orange-500 bg-orange-50/50' : 'border-slate-200 hover:border-slate-300' }}">
                                    <input type="radio" name="judge_certificate_mode" value="separate" {{ $areaJudgeMode === 'separate' ? 'checked' : '' }} onchange="toggleAreaJudgeMode('separate')" class="mt-0.5 accent-orange-600">
                                    <div class="leading-tight">
                                        <p class="text-xs font-black text-slate-800">ใช้พื้นหลังแยก</p>
                                        <p class="text-[11px] text-slate-500 mt-0.5">เฉพาะกรรมการตัดสิน</p>
                                    </div>
                                </label>
                            </div>

                            <div id="area_judge_shared_box" class="{{ $areaJudgeMode === 'shared' ? '' : 'hidden' }} space-y-1.5">
                                <div class="relative bg-slate-100 rounded-2xl border-2 border-dashed border-slate-200 p-2 overflow-hidden aspect-[1.414/1] flex items-center justify-center">
                                    <img id="area_judge_shared_preview" src="{{ $areaMainUrl }}" class="w-full h-full object-contain rounded-xl opacity-90 {{ $areaMainUrl ? '' : 'hidden' }}" alt="ใช้ร่วมกับพื้นหลังหลัก">
                                    <span class="absolute bottom-2 right-2 px-2.5 py-1 bg-slate-900/75 text-white text-[10px] font-bold rounded-lg backdrop-blur-sm">กำลังใช้ร่วมกับพื้นหลังเครือข่าย</span>
                                </div>
                                @if($areaJudgeUrl)
                                    <p class="text-[11px] text-slate-500"><i class="ri-information-line"></i> รูปพื้นหลังกรรมการตัดสินที่เคยอัปโหลดไว้ยังคงถูกเก็บอยู่ สามารถสลับกลับมาใช้ได้ทุกเมื่อ</p>
                                @endif
                            </div>

                            <div id="area_judge_separate_box" class="{{ $areaJudgeMode === 'separate' ? '' : 'hidden' }} space-y-3" data-has-existing="{{ $areaJudgeUrl ? '1' : '0' }}">
                                <div class="relative bg-slate-100 rounded-2xl border-2 border-dashed border-slate-300 p-2 overflow-hidden aspect-[1.414/1] flex items-center justify-center shadow-inner">
                                    <img id="judge_certificate_preview" src="{{ $areaJudgeUrl }}" class="w-full h-full object-contain rounded-xl {{ $areaJudgeUrl ? '' : 'hidden' }}" alt="พื้นหลังเกียรติบัตรกรรมการตัดสิน">
                                    <div id="judge_no_img_placeholder" class="{{ $areaJudgeUrl ? 'hidden' : '' }} text-center text-slate-400">
                                        <i class="ri-image-add-line text-4xl"></i>
                                        <p class="text-xs font-bold mt-1">กรุณาอัปโหลดรูปพื้นหลังกรรมการตัดสิน</p>
                                    </div>
                                </div>

                                <div class="bg-slate-50 p-3.5 rounded-2xl border border-slate-200 space-y-2">
                                    <label class="block text-xs font-bold text-slate-600">อัปโหลดและครอปพื้นหลังกรรมการตัดสิน (JPG, PNG, WebP)</label>
                                    <input type="file"
                                           class="ui-file block w-full text-xs text-slate-500 file:mr-3 file:py-2 file:px-4 file:rounded-xl file:border-0 file:text-xs file:font-bold file:bg-orange-600 file:text-white hover:file:bg-orange-700 cursor-pointer"
                                           id="judge_cert_input"
                                           accept="image/jpeg,image/png,image/webp">
                                    @error('judge_certificate')
                                        <p class="ui-error">{{ $message }}</p>
                                    @enderror
                                </div>
                            </div>
                        </div>

                        <hr class="border-slate-100">

                        {{-- ส่วนที่ 3: กำหนดเลขทะเบียนเกียรติบัตรกรรมการตัดสินเอง (2 ช่อง) --}}
                        <div class="space-y-3">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <h4 class="text-sm font-black text-slate-800 flex items-center gap-1.5">
                                    <i class="ri-hashtag text-orange-600"></i> 3. เลขทะเบียนเกียรติบัตรกรรมการตัดสิน
                                </h4>
                                <span id="area_judge_num_preview" class="px-2.5 py-0.5 bg-slate-100 text-slate-600 rounded-lg text-[10px] font-bold"></span>
                            </div>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                <x-form.input
                                    name="judge_cert_prefix"
                                    id="area_judge_cert_prefix"
                                    label="เลขหลัก / คำนำหน้า"
                                    value="{{ old('judge_cert_prefix', $areaCfg?->judge_cert_prefix) }}"
                                    placeholder="เช่น cpn1xslwos"
                                    oninput="updateAreaJudgeNumberPreview()"
                                />
                                <x-form.input
                                    name="judge_cert_start"
                                    id="area_judge_cert_start"
                                    label="เลขเริ่มต้นสำหรับรัน"
                                    value="{{ old('judge_cert_start', $areaCfg?->judge_cert_start) }}"
                                    placeholder="เช่น 0001"
                                    inputmode="numeric"
                                    oninput="this.value=this.value.replace(/[^0-9]/g,''); updateAreaJudgeNumberPreview()"
                                />
                            </div>
                            <p class="text-[11px] text-slate-400">หากต้องการกำหนดเอง ต้องกรอกครบทั้ง 2 ช่อง (เว้นว่างทั้ง 2 ช่องหากต้องการใช้เลขอัตโนมัติของระบบ — ระบบจะรันเลขต่อเนื่องไม่ซ้ำกันและเติม /{{ thainumDigit($areaCfg?->app_year ?: active_year()) }} อัตโนมัติ)</p>
                        </div>

                        <div class="pt-3 border-t border-slate-100 space-y-2.5">
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                <a href="{{ event_url('area/printtest/' . Auth::user()->schoolgroup) }}" target="_blank" class="ui-btn ui-btn-secondary w-full justify-center text-xs">
                                    <i class="ri-eye-line"></i> ตัวอย่างทั่วไป
                                </a>
                                <a href="{{ event_url('area/printtest/' . Auth::user()->schoolgroup . '?type=judge') }}" target="_blank" class="ui-btn ui-btn-secondary w-full justify-center text-xs">
                                    <i class="ri-award-line"></i> ตัวอย่างกรรมการ
                                </a>
                            </div>
                            <a href="https://www.canva.com/design/DAGe9nyQhgg/bmcJSUUxPOwYJ1tyd72Fsw/edit" target="_blank" class="ui-btn ui-btn-secondary w-full justify-center text-xs">
                                <i class="ri-palette-line"></i> Canva Template
                            </a>
                            <x-form.button type="submit" variant="primary" class="w-full justify-center py-3 text-sm">
                                <i class="ri-save-3-line"></i> บันทึกข้อมูลตั้งค่า
                            </x-form.button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <div class="lg:col-span-7">
            <div class="bg-white rounded-3xl shadow-xl shadow-slate-100 border border-slate-100 overflow-hidden">
                <div class="bg-slate-50 px-8 py-5 border-b border-slate-100 flex justify-between items-center">
                    <h2 class="text-base font-black text-slate-800 uppercase italic tracking-wide leading-none">สถานะการเข้าใช้งาน (System Access)</h2>
                </div>

                <div class="p-4 md:p-8">
                    <div class="overflow-x-auto">
                        <table class="w-full text-left border-separate border-spacing-y-3">
                            <thead>
                                <tr class="text-slate-400 text-[10px] uppercase tracking-[0.2em] font-black italic">
                                    <th class="px-6 py-2 text-center w-12 text-slate-400">ID</th>
                                    <th class="px-6 py-2 text-slate-400">รายการระบบ</th>
                                    <th class="px-6 py-2 text-slate-400">รายละเอียด</th>
                                    <th class="px-6 py-2 text-center text-slate-400">สถานะ</th>
                                    <th class="px-6 py-2 text-right text-slate-400">จัดการ</th>
                                </tr>
                            </thead>
                            <tbody class="text-xs font-bold italic">
                                @forelse($systemactive as $l)
                                <tr class="bg-white hover:bg-orange-50/50 transition-all border border-slate-100 shadow-sm rounded-2xl group">
                                    <td class="px-6 py-5 text-center text-slate-300 rounded-l-2xl border-l-4 border-transparent group-hover:border-orange-500 italic">
                                        {{$l->id}}
                                    </td>
                                    <td class="px-6 py-5">
                                        <p class="text-slate-800 font-black uppercase text-sm leading-none">{{$l->systemname}}</p>
                                    </td>
                                    <td class="px-6 py-5 text-slate-400 font-medium italic">
                                        {{$l->detail}}
                                    </td>
                                    <td class="px-6 py-5 text-center">
                                        @if($l->status == 1)
                                            <span class="px-3 py-1 bg-red-100 text-red-600 rounded-lg text-[9px] font-black uppercase tracking-tighter shadow-sm flex items-center justify-center gap-1 mx-auto w-max text-red-600">
                                                <i class="ri-lock-2-line"></i> ปิดระบบ
                                            </span>
                                        @else
                                            <span class="px-3 py-1 bg-emerald-100 text-emerald-600 rounded-lg text-[9px] font-black uppercase tracking-tighter shadow-sm flex items-center justify-center gap-1 mx-auto w-max text-emerald-600">
                                                <i class="ri-lock-unlock-line"></i> เปิดใช้งาน
                                            </span>
                                        @endif
                                    </td>
                                    <td class="px-6 py-5 text-right rounded-r-2xl">
                                        @if(Auth::user()->position == 5)
                                            <form method="POST" action="{{ route('systemactive.network-school.update') }}" class="inline-block" onsubmit="event.preventDefault(); appConfirmSubmit(this, 'ยืนยันการเปลี่ยนสิทธิ์แก้ไขข้อมูลของโรงเรียน?', {danger: {{ $l->status ? 'false' : 'true' }} });">
                                                @csrf @method('PUT')
                                                <input type="hidden" name="scope_type" value="network">
                                                <input type="hidden" name="scope_id" value="{{ Auth::user()->schoolgroup }}">
                                                <input type="hidden" name="is_closed" value="{{ $l->status ? 0 : 1 }}">
                                                <x-form.button type="submit" variant="secondary" :disabled="!empty($l->master_freeze)">
                                                    <i class="ri-settings-line"></i> {{ $l->status ? 'ล๊อคไม่ให้ใช้งาน' : 'ใช้งานได้' }}
                                                </x-form.button>
                                            </form>
                                        @endif
                                    </td>
                                </tr>
                                @empty
                                <tr><td colspan="5" class="text-center py-10 italic text-slate-300 font-bold">ไม่พบข้อมูลระบบการใช้งาน</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

{{-- Crop Modal สำหรับพื้นหลังเกียรติบัตรระดับเครือข่าย --}}
<div id="areaCropModal" class="hidden fixed inset-0 z-[120] bg-black/80 flex items-center justify-center p-4">
    <div class="bg-white rounded-3xl max-w-3xl w-full overflow-hidden shadow-2xl">
        <div class="p-5 border-b flex flex-wrap justify-between items-center gap-3">
            <h3 id="area_crop_title" class="font-black text-slate-800">ครอปรูปพื้นหลังเกียรติบัตร</h3>
            <div class="flex items-center gap-2">
                <button type="button" onclick="setAreaCropRatio(1.4142)" class="px-3 py-1.5 text-xs font-bold rounded-lg border border-slate-200 hover:bg-slate-100 text-slate-700">สัดส่วน A4 แนวนอน</button>
                <button type="button" onclick="setAreaCropRatio(NaN)" class="px-3 py-1.5 text-xs font-bold rounded-lg border border-slate-200 hover:bg-slate-100 text-slate-700">อิสระ</button>
            </div>
            <button type="button" onclick="closeAreaCropModal()" class="text-slate-400 hover:text-slate-600"><i class="ri-close-line text-2xl"></i></button>
        </div>
        <div class="p-5">
            <div class="max-h-[62vh] overflow-hidden bg-slate-100 rounded-xl">
                <img id="area_crop_image_element" src="" class="max-w-full">
            </div>
        </div>
        <div class="p-5 border-t bg-slate-50 flex justify-end gap-3">
            <x-form.button type="button" variant="secondary" onclick="closeAreaCropModal()">ยกเลิก</x-form.button>
            <x-form.button type="button" variant="primary" id="btn_area_crop_done">ครอปและใช้งาน</x-form.button>
        </div>
    </div>
</div>

<script>
    let areaCropper;
    let areaCropTarget = 'main';
    const ALLOWED_AREA_MIMES = ['image/jpeg', 'image/png', 'image/webp'];
    const certInputEl = document.getElementById('cert_input');
    const judgeCertInputEl = document.getElementById('judge_cert_input');
    const areaCropModal = document.getElementById('areaCropModal');
    const areaCropImgEl = document.getElementById('area_crop_image_element');
    const areaCropTitleEl = document.getElementById('area_crop_title');

    function openAreaCropper(file, target, title) {
        if (!file) return;
        if (!ALLOWED_AREA_MIMES.includes(file.type)) {
            appAlert('รองรับเฉพาะไฟล์รูป JPG, PNG และ WebP เท่านั้น ไม่รองรับ GIF', { title: 'ชนิดไฟล์ไม่ถูกต้อง' });
            return;
        }
        areaCropTarget = target;
        areaCropTitleEl.innerText = title;
        const reader = new FileReader();
        reader.onload = function(ev) {
            areaCropImgEl.src = ev.target.result;
            areaCropModal.classList.remove('hidden');
            if (areaCropper) areaCropper.destroy();
            areaCropper = new Cropper(areaCropImgEl, {
                aspectRatio: 1.4142,
                viewMode: 1,
                autoCropArea: 1,
            });
        };
        reader.readAsDataURL(file);
    }

    function setAreaCropRatio(ratio) {
        if (areaCropper) areaCropper.setAspectRatio(ratio);
    }

    function closeAreaCropModal() {
        areaCropModal.classList.add('hidden');
        if (certInputEl) certInputEl.value = '';
        if (judgeCertInputEl) judgeCertInputEl.value = '';
    }

    certInputEl?.addEventListener('change', (e) => openAreaCropper(e.target.files[0], 'main', 'ครอปพื้นหลังเกียรติบัตรหลัก (A4 แนวนอน)'));
    judgeCertInputEl?.addEventListener('change', (e) => openAreaCropper(e.target.files[0], 'judge', 'ครอปพื้นหลังเกียรติบัตรกรรมการตัดสิน (A4 แนวนอน)'));

    document.getElementById('btn_area_crop_done')?.addEventListener('click', function() {
        const canvas = areaCropper.getCroppedCanvas({
            maxWidth: 2400,
            maxHeight: 2400,
            imageSmoothingQuality: 'high',
        });
        const base64data = canvas.toDataURL('image/webp', 0.88);
        if (areaCropTarget === 'main') {
            const img = document.getElementById('app_certificate_preview');
            img.src = base64data;
            img.classList.remove('hidden');
            document.getElementById('no_img_placeholder')?.classList.add('hidden');
            const sharedImg = document.getElementById('area_judge_shared_preview');
            if (sharedImg) { sharedImg.src = base64data; sharedImg.classList.remove('hidden'); }
            document.getElementById('area_cropped_certificate').value = base64data;
        } else {
            const img = document.getElementById('judge_certificate_preview');
            img.src = base64data;
            img.classList.remove('hidden');
            document.getElementById('judge_no_img_placeholder')?.classList.add('hidden');
            document.getElementById('area_cropped_judge_certificate').value = base64data;
        }
        closeAreaCropModal();
    });

    function toggleAreaJudgeMode(mode) {
        const isSeparate = mode === 'separate';
        document.getElementById('area_judge_shared_box')?.classList.toggle('hidden', isSeparate);
        document.getElementById('area_judge_separate_box')?.classList.toggle('hidden', !isSeparate);
        const badge = document.getElementById('area_judge_mode_badge');
        if (badge) {
            badge.innerText = isSeparate ? 'แยกพื้นหลัง' : 'ใช้ร่วมกัน';
            badge.className = 'px-2 py-0.5 rounded-lg text-[10px] font-bold ' +
                (isSeparate ? 'bg-amber-50 text-amber-700 border border-amber-200' : 'bg-slate-100 text-slate-600 border border-slate-200');
        }
        document.getElementById('area_mode_card_shared')?.classList.toggle('border-orange-500', !isSeparate);
        document.getElementById('area_mode_card_shared')?.classList.toggle('bg-orange-50/50', !isSeparate);
        document.getElementById('area_mode_card_separate')?.classList.toggle('border-orange-500', isSeparate);
        document.getElementById('area_mode_card_separate')?.classList.toggle('bg-orange-50/50', isSeparate);
    }

    function toAreaThaiDigits(str) {
        const thai = ['๐','๑','๒','๓','๔','๕','๖','๗','๘','๙'];
        return String(str).replace(/[0-9]/g, (d) => thai[Number(d)]);
    }

    function updateAreaJudgeNumberPreview() {
        const prefix = (document.getElementById('area_judge_cert_prefix')?.value || '').trim();
        const start = (document.getElementById('area_judge_cert_start')?.value || '').trim();
        const previewEl = document.getElementById('area_judge_num_preview');
        if (!previewEl) return;
        const thaiYear = toAreaThaiDigits(@json((string) ($areaCfg?->app_year ?: active_year())));
        if (prefix && start) {
            previewEl.innerText = `ตัวอย่าง: เลขที่ ${prefix}-${toAreaThaiDigits(start)}/${thaiYear}`;
            previewEl.className = 'px-2.5 py-0.5 bg-emerald-50 text-emerald-700 border border-emerald-200 rounded-lg text-[10px] font-bold';
        } else if (prefix || start) {
            previewEl.innerText = 'กรุณากรอกให้ครบทั้ง 2 ช่อง';
            previewEl.className = 'px-2.5 py-0.5 bg-amber-50 text-amber-700 border border-amber-200 rounded-lg text-[10px] font-bold';
        } else {
            previewEl.innerText = `อัตโนมัติ (เลขที่ ๐๒-.../${thaiYear})`;
            previewEl.className = 'px-2.5 py-0.5 bg-slate-100 text-slate-600 rounded-lg text-[10px] font-bold';
        }
    }

    document.addEventListener('DOMContentLoaded', updateAreaJudgeNumberPreview);

    function validateAreaConfigForm(e) {
        const selectedMode = document.querySelector('#areaConfigCertForm input[name="judge_certificate_mode"]:checked')?.value;
        if (selectedMode === 'separate') {
            const hasExisting = document.getElementById('area_judge_separate_box')?.dataset.hasExisting === '1';
            const hasCropped = Boolean(document.getElementById('area_cropped_judge_certificate')?.value);
            if (!hasExisting && !hasCropped) {
                e.preventDefault();
                appAlert('กรุณาอัปโหลดรูปพื้นหลังเกียรติบัตรกรรมการตัดสินก่อนเลือกโหมดแยกพื้นหลัง', { title: 'ข้อมูลไม่ครบ' });
                return false;
            }
        }
        const prefix = (document.getElementById('area_judge_cert_prefix')?.value || '').trim();
        const start = (document.getElementById('area_judge_cert_start')?.value || '').trim();
        if ((prefix && !start) || (!prefix && start)) {
            e.preventDefault();
            appAlert('กรุณากรอกเลขหลัก (คำนำหน้า) และเลขเริ่มต้นสำหรับรันให้ครบทั้ง 2 ช่อง (หรือเว้นว่างทั้ง 2 ช่องเพื่อใช้เลขอัตโนมัติ)', { title: 'ข้อมูลไม่ครบ' });
            return false;
        }
        return true;
    }
</script>
@endsection
