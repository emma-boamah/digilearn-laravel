<?php

namespace App\Http\Controllers;

use App\Models\AccountDeletionRequest;
use App\Models\User;
use App\Notifications\AccountDeletionRequestedNotification;
use App\Services\TutorAccountService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

class AccountDeletionController extends Controller
{
    /**
     * Show the public & authenticated Account & Data Deletion instructions and request form.
     */
    public function show(TutorAccountService $tutorAccountService)
    {
        $user = Auth::user();
        $blockers = $user ? $tutorAccountService->getSelfDeletionBlockers($user) : ['active_bookings' => 0, 'pending_payouts' => 0];
        $pendingRequest = $user
            ? AccountDeletionRequest::where('status', 'pending')
                ->where(function ($query) use ($user) {
                    $query->where('user_id', $user->id)->orWhere('email', $user->email);
                })
                ->latest()
                ->first()
            : null;

        return view('account-deletion', compact('user', 'blockers', 'pendingRequest'));
    }

    /**
     * Submit an assisted account or tutor-profile deletion request (store-compliance web endpoint).
     */
    public function store(Request $request)
    {
        $authUser = Auth::user();

        $validated = $request->validate([
            'email' => 'required|email|max:255',
            'scope' => 'required|in:account,tutor_profile',
            'reason' => 'nullable|string|max:1500',
        ]);

        $email = $authUser ? $authUser->email : strtolower(trim($validated['email']));
        $targetUser = $authUser ?? User::where('email', $email)->first();

        $deletionRequest = AccountDeletionRequest::firstOrNew([
            'email' => $email,
            'scope' => $validated['scope'],
            'status' => 'pending',
        ]);

        $deletionRequest->fill([
            'user_id' => $targetUser?->id,
            'reason' => $validated['reason'] ?? null,
        ]);
        $deletionRequest->save();

        Log::channel('security')->info('account_deletion_requested', [
            'request_id' => $deletionRequest->id,
            'target_user_id' => $targetUser?->id,
            'email' => $email,
            'scope' => $validated['scope'],
            'ip' => $request->ip(),
        ]);

        try {
            $superAdmins = User::where('is_superuser', true)
                ->orWhereHas('roles', fn ($q) => $q->where('name', 'super-admin'))
                ->get();

            if ($superAdmins->isNotEmpty()) {
                Notification::send($superAdmins, new AccountDeletionRequestedNotification($deletionRequest));
            }
        } catch (\Throwable $e) {
            Log::warning('Failed to notify super-admins of account deletion request: ' . $e->getMessage());
        }

        return redirect()->route('account-deletion.show')
            ->with('success', "Deletion request #{$deletionRequest->id} has been recorded for {$email}. Our team will review and process it promptly.");
    }
}
