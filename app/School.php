<?php

namespace App;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class School extends Model
{
    /** เครือข่ายหลัก (school_group) */
    public function getschoolgroup(){
        return $this->hasOne('App\Schoolgroup','id','school_group');
    }

    /** ทุกเครือข่ายที่โรงเรียนสังกัด (โรงเรียนขยายโอกาสสังกัดได้หลายเครือข่าย) */
    public function schoolgroups()
    {
        return $this->belongsToMany(Schoolgroup::class, 'school_schoolgroup', 'school_id', 'schoolgroup_id')->withTimestamps();
    }

    /** โรงเรียนที่สังกัดเครือข่ายนี้ (นับทั้งเครือข่ายหลักและเครือข่ายเพิ่มเติม) */
    public function scopeInNetwork(Builder $query, $networkId): Builder
    {
        return $query->whereIn($this->getTable().'.id',
            DB::table('school_schoolgroup')->where('schoolgroup_id', (int) $networkId)->select('school_id'));
    }

    /** ตารางข้อยกเว้นถูกสร้างแล้วหรือยัง (กันหน้าเว็บพังก่อนรัน migrate) */
    private static function exclusionsReady(): bool
    {
        static $ready = null;

        return $ready ??= \Illuminate\Support\Facades\Schema::hasTable('school_event_exclusions');
    }

    /** รหัสโรงเรียนที่ปิดไม่เข้าร่วมในครั้งที่เปิดอยู่ */
    public static function excludedIds(): array
    {
        $eventId = active_event_id();

        return ($eventId && self::exclusionsReady())
            ? DB::table('school_event_exclusions')->where('event_id', $eventId)->pluck('school_id')->map(fn ($v) => (int) $v)->all()
            : [];
    }

    /** เฉพาะโรงเรียนที่เข้าร่วมการแข่งขันในครั้งที่เปิดอยู่ (ตัดโรงเรียนที่ปิดออก) */
    public function scopeParticipating(Builder $query): Builder
    {
        $eventId = active_event_id();
        if (! $eventId || ! self::exclusionsReady()) {
            return $query;
        }

        return $query->whereNotIn($this->getTable().'.id',
            DB::table('school_event_exclusions')->where('event_id', $eventId)->select('school_id'));
    }

    /** จำนวนโรงเรียนที่เข้าร่วมในแต่ละเครือข่าย (schoolgroup_id => จำนวน) */
    public static function participatingCountsByNetwork()
    {
        $q = DB::table('school_schoolgroup')->select('schoolgroup_id', DB::raw('count(*) as total'));
        if ($ids = self::excludedIds()) {
            $q->whereNotIn('school_id', $ids);
        }

        return $q->groupBy('schoolgroup_id')->pluck('total', 'schoolgroup_id');
    }

    /** บันทึกสังกัดทั้งหมด; $primaryId ต้องอยู่ในรายการเสมอ */
    /** URL โลโก้โรงเรียน (null ถ้าไม่มี) */
    public function getLogoUrlAttribute(): ?string
    {
        return $this->school_logo ? get_secure_file_url('upload', $this->school_logo) : null;
    }

    public function syncNetworks(array $networkIds, int $primaryId): void
    {
        $ids = array_values(array_unique(array_map('intval', array_merge([$primaryId], $networkIds))));
        $this->schoolgroups()->sync($ids);
        if ((int) $this->school_group !== $primaryId) {
            $this->school_group = $primaryId;
            $this->save();
        }
    }
}
