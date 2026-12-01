<?php

namespace App\Http\Middleware;

use App\School;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** บัญชีโรงเรียนที่ถูกปิด (ไม่เข้าร่วมการแข่งขันครั้งนี้) เข้าระบบไม่ได้ */
class EnsureSchoolParticipates
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user && (int) $user->position === 0 && $user->school_id && in_array((int) $user->school_id, School::excludedIds(), true)) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->with('error', 'โรงเรียนของท่านไม่ได้เข้าร่วมการแข่งขันครั้งนี้');
        }

        return $next($request);
    }
}