<?php

namespace App\Http\Controllers;

use App\Events\ClassroomMessageEvent;
use App\Events\ClassroomSignalEvent;
use App\Events\ClassroomWhiteboardEvent;
use App\Models\ClassroomMessage;
use App\Models\ClassroomParticipant;
use App\Models\User;
use App\Models\VirtualClass;
use App\Services\ClassroomService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;

class VirtualClassroomController extends Controller
{
    protected ClassroomService $classroomService;

    public function __construct(ClassroomService $classroomService)
    {
        $this->classroomService = $classroomService;
    }

    /**
     * Authorize access to a classroom room and ensure it has not ended.
     */
    protected function authorizeRoom(string $roomId, bool $requireHost = false, bool $allowEnded = false): VirtualClass
    {
        $user = Auth::user();
        $virtualClass = $this->classroomService->resolveRoom($roomId);

        if (!$virtualClass) {
            abort(404, 'Classroom session not found.');
        }

        if (!$this->classroomService->canAccessRoom($virtualClass, $user, true)) {
            abort(403, 'You are not authorized for this classroom session.');
        }

        if ($requireHost && !$virtualClass->isHost($user)) {
            abort(403, 'Only the session host can perform this action.');
        }

        if (!$allowEnded && $virtualClass->isEnded()) {
            abort(410, 'This classroom session has already ended.');
        }

        return $virtualClass;
    }

    protected function buildSenderPayload(User $user, VirtualClass $virtualClass): array
    {
        $isHost = $virtualClass->isHost($user);

        return [
            'id' => $user->id,
            'name' => $user->name,
            'role' => $isHost ? 'tutor' : ($user->role ?? ($user->tutorProfile ? 'tutor' : 'student')),
            'avatar_initial' => strtoupper(substr($user->name, 0, 1)),
            'is_tutor' => $isHost,
        ];
    }

    /**
     * Send WebRTC signal or room control action.
     */
    public function signal(Request $request, string $roomId)
    {
        $validated = $request->validate([
            'type' => 'required|string|in:offer,answer,ice-candidate,mute-request,mute-all,kick-user,hand-raise,reaction,screen-share-start,screen-share-stop,camera-toggle,mic-toggle,material-uploaded,room-lock,session-ended',
            'payload' => 'nullable|array',
            'targetUserId' => 'nullable|integer',
        ]);

        $hostOnlyTypes = ['mute-request', 'mute-all', 'kick-user', 'room-lock', 'session-ended'];
        $requireHost = in_array($validated['type'], $hostOnlyTypes, true);

        $virtualClass = $this->authorizeRoom($roomId, $requireHost);
        $user = Auth::user();

        if ($validated['type'] === 'kick-user' && !empty($validated['targetUserId'])) {
            ClassroomParticipant::where('virtual_class_id', $virtualClass->id)
                ->where('user_id', (int) $validated['targetUserId'])
                ->update(['is_kicked' => true, 'left_at' => now()]);
        } elseif ($validated['type'] === 'mute-request' && !empty($validated['targetUserId'])) {
            ClassroomParticipant::where('virtual_class_id', $virtualClass->id)
                ->where('user_id', (int) $validated['targetUserId'])
                ->update(['is_muted_by_host' => true]);
        }

        $sender = $this->buildSenderPayload($user, $virtualClass);

        broadcast(new ClassroomSignalEvent(
            $roomId,
            $validated['type'],
            $validated['payload'] ?? [],
            $sender,
            $validated['targetUserId'] ?? null
        ))->toOthers();

        return response()->json(['status' => 'success']);
    }

    /**
     * Send and persist real-time chat message in the classroom.
     */
    public function sendMessage(Request $request, string $roomId)
    {
        $virtualClass = $this->authorizeRoom($roomId);

        $validated = $request->validate([
            'message' => 'required|string|max:1000',
        ]);

        $user = Auth::user();
        $isHost = $virtualClass->isHost($user);
        $role = $isHost ? 'tutor' : ($user->role ?? ($user->tutorProfile ? 'tutor' : 'student'));

        $record = ClassroomMessage::create([
            'virtual_class_id' => $virtualClass->id,
            'user_id' => $user->id,
            'sender_name' => $user->name,
            'sender_role' => $role,
            'is_system' => false,
            'content' => $validated['message'],
        ]);

        $messageData = [
            'id' => (string) $record->id,
            'user_id' => $user->id,
            'user_name' => $user->name,
            'user_role' => $role,
            'avatar_initial' => strtoupper(substr($user->name, 0, 1)),
            'is_system' => false,
            'content' => $record->content,
            'created_at' => $record->created_at?->format('h:i A') ?? now()->format('h:i A'),
        ];

        broadcast(new ClassroomMessageEvent($roomId, $messageData));

        return response()->json([
            'status' => 'success',
            'message' => $messageData,
        ]);
    }

    /**
     * Broadcast and persist whiteboard draw / clear / shape / PDF page actions.
     */
    public function syncWhiteboard(Request $request, string $roomId)
    {
        $virtualClass = $this->authorizeRoom($roomId);

        $validated = $request->validate([
            'action' => 'required|string|in:draw,clear,add-object,modify-object,remove-object,load-state,cursor,change-page,load-pdf',
            'data' => 'required|array',
            'snapshot' => 'nullable|string|max:2000000',
        ]);

        if ($validated['action'] === 'clear') {
            $virtualClass->update(['whiteboard_state' => null]);
        } elseif (!empty($validated['snapshot'])) {
            $virtualClass->update(['whiteboard_state' => $validated['snapshot']]);
        } elseif ($validated['action'] === 'load-state' && isset($validated['data']['json'])) {
            $json = is_string($validated['data']['json'])
                ? $validated['data']['json']
                : json_encode($validated['data']['json']);
            $virtualClass->update(['whiteboard_state' => $json]);
        }

        $user = Auth::user();
        $sender = $this->buildSenderPayload($user, $virtualClass);

        broadcast(new ClassroomWhiteboardEvent(
            $roomId,
            $validated['action'],
            $validated['data'],
            $sender
        ))->toOthers();

        return response()->json(['status' => 'success']);
    }

    /**
     * Get ICE / STUN / TURN servers for WebRTC.
     */
    public function getIceServers(string $roomId)
    {
        $this->authorizeRoom($roomId);

        return response()->json([
            'iceServers' => $this->classroomService->getIceServers(),
        ]);
    }

    /**
     * Upload presentation slides or PDF lesson sheet, persist, and broadcast to peers.
     */
    public function uploadMaterial(Request $request, string $roomId)
    {
        $virtualClass = $this->authorizeRoom($roomId);

        $request->validate([
            'file' => 'required|file|mimes:pdf,png,jpg,jpeg|max:10240', // Max 10MB
        ]);

        $user = Auth::user();
        $file = $request->file('file');
        $path = $file->store('classroom-materials/' . $roomId, 'public');
        $url = asset(Storage::url($path));

        $material = [
            'url' => $url,
            'filename' => $file->getClientOriginalName(),
            'mime' => $file->getClientMimeType(),
            'uploaded_by' => $user->name,
            'uploaded_at' => now()->toISOString(),
        ];

        $materials = $virtualClass->materials ?? [];
        $materials[] = $material;
        $virtualClass->update(['materials' => $materials]);

        $sender = $this->buildSenderPayload($user, $virtualClass);
        broadcast(new ClassroomSignalEvent(
            $roomId,
            'material-uploaded',
            ['material' => $material],
            $sender,
            null
        ))->toOthers();

        return response()->json([
            'status' => 'success',
            'url' => $url,
            'filename' => $material['filename'],
            'mime' => $material['mime'],
            'material' => $material,
        ]);
    }

    /**
     * Record clean participant departure from classroom.
     */
    public function leave(Request $request, string $roomId)
    {
        $virtualClass = $this->authorizeRoom($roomId, false, true);
        $user = Auth::user();

        ClassroomParticipant::where('virtual_class_id', $virtualClass->id)
            ->where('user_id', $user->id)
            ->update(['left_at' => now()]);

        if ($user->current_room_id === $roomId) {
            $user->update(['current_room_id' => null]);
        }

        return response()->json(['status' => 'success']);
    }

    /**
     * Host-only: lock or unlock classroom admission.
     */
    public function toggleLock(Request $request, string $roomId)
    {
        $virtualClass = $this->authorizeRoom($roomId, true);
        $user = Auth::user();

        $isLocked = $request->has('is_locked')
            ? $request->boolean('is_locked')
            : !$virtualClass->is_locked;

        $virtualClass->update(['is_locked' => $isLocked]);

        broadcast(new ClassroomSignalEvent(
            $roomId,
            'room-lock',
            ['is_locked' => $isLocked],
            $this->buildSenderPayload($user, $virtualClass),
            null
        ))->toOthers();

        return response()->json([
            'status' => 'success',
            'is_locked' => $isLocked,
        ]);
    }

    /**
     * Host-only: end the live classroom session for all participants.
     */
    public function endSession(Request $request, string $roomId)
    {
        $virtualClass = $this->authorizeRoom($roomId, true, true);
        $user = Auth::user();

        if (!$virtualClass->isEnded()) {
            $virtualClass->update([
                'status' => 'ended',
                'is_active' => false,
                'ended_at' => now(),
            ]);

            ClassroomParticipant::where('virtual_class_id', $virtualClass->id)
                ->whereNull('left_at')
                ->update(['left_at' => now()]);

            User::where('current_room_id', $roomId)->update(['current_room_id' => null]);

            ClassroomMessage::create([
                'virtual_class_id' => $virtualClass->id,
                'user_id' => $user->id,
                'sender_name' => 'System',
                'sender_role' => 'system',
                'is_system' => true,
                'content' => 'The host ended this classroom session.',
            ]);

            broadcast(new ClassroomSignalEvent(
                $roomId,
                'session-ended',
                ['ended_at' => now()->toISOString()],
                $this->buildSenderPayload($user, $virtualClass),
                null
            ))->toOthers();
        }

        return response()->json([
            'status' => 'success',
            'redirect' => $user->tutorProfile ? route('tutors.classroom.hub') : route('dashboard.join-class'),
        ]);
    }
}
