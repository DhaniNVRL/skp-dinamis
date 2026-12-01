<?php

namespace App\Http\Middleware;

use App\Models\Activity;
use Closure;
use Illuminate\Http\Request;

class EnsureRespondentSurveyOpen
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();
        if (!$user?->hasRole('user')) return $next($request);

        $activityId = $user->profile?->activity_id;
        $activity = $activityId ? Activity::query()->find($activityId, ['id', 'survey_open']) : null;
        if (!$activity || !$activity->survey_open) {
            $message = 'Survei untuk activity ini sudah ditutup. Jawaban yang belum tersimpan tidak dapat dikirim. Hubungi administrator.';
            if ($request->expectsJson()) return response()->json(['message' => $message, 'code' => 'SURVEY_CLOSED'], 423);
            if (!$request->isMethodSafe()) return response()->view('errors.survey-closed', ['message' => $message], 423);
            return redirect()->route('user.dashboard')->with('error', $message);
        }

        return $next($request);
    }
}
