@extends('layouts.apparea')

@section('content')
<div class="mx-auto max-w-4xl px-4 py-6">
    <div class="mb-5 rounded-3xl bg-gradient-to-r from-amber-900 to-orange-700 p-5 text-white shadow-sm sm:p-7">
        <h1 class="text-xl font-black sm:text-2xl"><i class="ri-community-line"></i> โรงเรียนที่เข้าร่วมการแข่งขัน</h1>
        <p class="mt-1 text-sm text-white/90">{{ $networkName }} · ครั้งที่ {{ active_event_number() }}</p>
    </div>

    <p class="mb-4 rounded-2xl bg-amber-50 p-4 text-sm text-amber-900">
        ปิดโรงเรียนที่ไม่เข้าร่วมในครั้งนี้ (เช่น ยุบ เลิก หรือไม่เข้าร่วม) โรงเรียนที่ปิดจะไม่แสดงในรายชื่อและเข้าสู่ระบบไม่ได้ เฉพาะครั้งนี้เท่านั้น ไม่กระทบครั้งอื่น
        ปิดไม่ได้ถ้าโรงเรียนมีทีมลงทะเบียนแล้ว
    </p>

    <div class="overflow-hidden rounded-3xl border border-slate-100 bg-white shadow-sm">
        @forelse($schools as $s)
            @php $isOut = in_array($s->id, $excludedIds, true); $mine = (int) $s->school_group === (int) $networkId; @endphp
            <div class="flex items-center gap-3 border-b border-slate-100 px-4 py-3 last:border-0 {{ $isOut ? 'opacity-60' : '' }}">
                <div class="min-w-0 flex-1 text-sm font-bold text-slate-800"><x-school-name :school="$s" /></div>
                @if($mine)
                    <form method="POST" action="{{ url('area/schoolparticipation/'.$s->id) }}" class="shrink-0 text-center">
                        @csrf
                        <button type="submit" role="switch" aria-checked="{{ $isOut ? 'false' : 'true' }}" title="{{ $isOut ? 'ไม่เข้าร่วม (กดเพื่อเปิด)' : 'เข้าร่วม (กดเพื่อปิด)' }}"
                                class="relative inline-flex h-7 w-12 items-center rounded-full transition {{ $isOut ? 'bg-gray-300' : 'bg-emerald-500' }}">
                            <span class="inline-block h-5 w-5 transform rounded-full bg-white shadow transition {{ $isOut ? 'translate-x-1' : 'translate-x-6' }}"></span>
                        </button>
                        <div class="mt-0.5 text-[10px] font-bold {{ $isOut ? 'text-gray-400' : 'text-emerald-600' }}">{{ $isOut ? 'ไม่เข้าร่วม' : 'เข้าร่วม' }}</div>
                    </form>
                @else
                    <span class="shrink-0 text-right text-[11px] text-slate-400">สังกัดหลักเครือข่ายอื่น<br>จัดการโดยแอดมินเขต</span>
                @endif
            </div>
        @empty
            <p class="py-8 text-center text-sm italic text-slate-400">- ไม่พบโรงเรียนในเครือข่าย -</p>
        @endforelse
    </div>
</div>
@endsection
