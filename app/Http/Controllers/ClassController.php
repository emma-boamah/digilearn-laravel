<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Str;
use App\Models\User;
use Illuminate\Support\Facades\Notification;
use App\Models\VirtualClass;
use App\Notifications\ClassStartedNotification;
use Illuminate\Support\Facades\Auth;
class ClassController extends Controller
{
    //
    public function startClass(Request $request)
    {
        $user = Auth::user();
        if (!$user || (!$user->tutorProfile && !$user->is_superuser)) {
            abort(403, 'Only tutors or administrators can start a class.');
        }

        $validated = $request->validate([
            'grade_level' => 'required|string|max:50',
            'topic' => 'nullable|string|max:255',
        ]);

        $roomId = 'class-' . Str::lower(Str::random(10));

        $virtualClass = VirtualClass::create([
            'tutor_id' => $user->id,
            'grade_level' => $validated['grade_level'],
            'room_id' => $roomId,
            'type' => 'grade_class',
            'topic' => $validated['topic'] ?? ($validated['grade_level'] . ' Live Class'),
            'start_time' => now(),
            'started_at' => now(),
            'end_time' => now()->addHours(2),
            'is_active' => true,
            'status' => 'active',
        ]);

        // Notify students
        $students = User::where('grade', $validated['grade_level'])->get();
        if ($students->isNotEmpty()) {
            Notification::send($students, new ClassStartedNotification($virtualClass));
        }

        return redirect()->route('dashboard.classroom.show', $roomId);
    }
}
