@extends('layouts.app')

@section('title', 'Account & Data Deletion - DigiLearn')

@section('content')
<div style="max-width: 820px; margin: 2.5rem auto; padding: 0 1.25rem;">
    <div style="background: var(--bg-surface); border: 1px solid var(--border-color); border-radius: 16px; padding: 2rem; box-shadow: 0 4px 20px rgba(0, 0, 0, 0.04);">
        <h1 style="font-size: 1.75rem; font-weight: 800; color: var(--text-main); margin-bottom: 0.5rem;">
            Account &amp; Data Deletion
        </h1>
        <p style="color: var(--text-muted); font-size: 0.95rem; line-height: 1.6; margin-bottom: 1.5rem;">
            DigiLearn gives you full control over your account and tutor profile. You can delete immediately inside your account settings or submit a web deletion request below.
        </p>

        @if(session('success'))
            <div style="background: rgba(16, 185, 129, 0.12); border: 1px solid rgba(16, 185, 129, 0.35); color: #047857; padding: 0.9rem 1.1rem; border-radius: 10px; font-size: 0.9rem; font-weight: 600; margin-bottom: 1.5rem;">
                {{ session('success') }}
            </div>
        @endif

        @if($errors->any())
            <div style="background: rgba(239, 68, 68, 0.1); border: 1px solid rgba(239, 68, 68, 0.35); color: #b91c1c; padding: 0.9rem 1.1rem; border-radius: 10px; font-size: 0.9rem; margin-bottom: 1.5rem;">
                <ul style="margin: 0; padding-left: 1.2rem;">
                    @foreach($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <!-- Option 1: Immediate Self-Service Deletion -->
        <div style="border: 1px solid var(--border-color); border-radius: 12px; padding: 1.25rem; margin-bottom: 1.5rem;">
            <h2 style="font-size: 1.05rem; font-weight: 700; color: var(--text-main); margin-bottom: 0.45rem;">
                Option 1: Immediate Self-Service Deletion
            </h2>
            <p style="color: var(--text-muted); font-size: 0.88rem; line-height: 1.55; margin-bottom: 1rem;">
                When you have no active bookings or pending payouts, you can delete immediately in-app:
            </p>
            <div style="display: flex; flex-wrap: wrap; gap: 0.75rem;">
                @auth
                    <a href="{{ route('profile.show') }}" class="btn btn-primary" style="text-decoration: none; font-size: 0.85rem;">
                        Delete Account in Profile Settings
                    </a>
                    @if($user->tutorProfile)
                        <a href="{{ route('tutors.profile.settings') }}#tutorDangerZone" style="display: inline-flex; align-items: center; padding: 0.55rem 1rem; border-radius: 8px; border: 1px solid var(--border-color); color: var(--text-main); text-decoration: none; font-weight: 600; font-size: 0.85rem;">
                            Delete Tutor Profile Only
                        </a>
                    @endif
                @else
                    <a href="{{ route('login', ['redirect_to' => route('profile.show')]) }}" class="btn btn-primary" style="text-decoration: none; font-size: 0.85rem;">
                        Sign In to Delete Immediately
                    </a>
                @endauth
            </div>
        </div>

        <!-- Data Retention Disclosure -->
        <div style="border: 1px solid var(--border-color); border-radius: 12px; padding: 1.25rem; margin-bottom: 1.5rem;">
            <h2 style="font-size: 1.05rem; font-weight: 700; color: var(--text-main); margin-bottom: 0.55rem;">
                What Data Is Deleted vs. Retained
            </h2>
            <ul style="color: var(--text-muted); font-size: 0.88rem; line-height: 1.65; padding-left: 1.25rem; margin: 0;">
                <li><strong>Deleted permanently:</strong> Personal profile info, uploaded avatars/headshots, Google OAuth links, tutor listings, teaching subjects, weekly availability slots, and KYC verification documents.</li>
                <li><strong>Tutor Profile Only option:</strong> Removes your tutor listing, subjects, availability, and KYC files while keeping your student DigiLearn account active.</li>
                <li><strong>Retained for legal &amp; escrow compliance:</strong> Completed payment, payout, and booking records remain preserved without personal profile files where required for accounting and anti-fraud auditing.</li>
            </ul>
        </div>

        <!-- Option 2: Request Assisted Deletion -->
        <div style="border: 1px solid var(--border-color); border-radius: 12px; padding: 1.25rem;">
            <h2 style="font-size: 1.05rem; font-weight: 700; color: var(--text-main); margin-bottom: 0.45rem;">
                Option 2: Request Assisted Deletion
            </h2>
            <p style="color: var(--text-muted); font-size: 0.88rem; line-height: 1.55; margin-bottom: 1rem;">
                Can't sign in, or need assistance resolving active bookings/payouts before closing your account? Submit a request below for our super-admin team.
            </p>

            @if($pendingRequest)
                <div style="background: rgba(59, 130, 246, 0.1); border: 1px solid rgba(59, 130, 246, 0.25); color: var(--text-main); padding: 0.85rem 1rem; border-radius: 10px; font-size: 0.86rem; margin-bottom: 1rem;">
                    You currently have an open deletion request (#{{ $pendingRequest->id }}) for <strong>{{ $pendingRequest->email }}</strong> submitted {{ $pendingRequest->created_at->diffForHumans() }}.
                </div>
            @endif

            <form method="POST" action="{{ route('account-deletion.store') }}">
                @csrf
                <div style="margin-bottom: 0.9rem;">
                    <label for="deletion_email" style="display: block; font-size: 0.84rem; font-weight: 600; color: var(--text-main); margin-bottom: 0.35rem;">Account Email Address</label>
                    <input
                        type="email"
                        id="deletion_email"
                        name="email"
                        value="{{ old('email', $user?->email) }}"
                        @if($user) readonly @endif
                        required
                        placeholder="you@example.com"
                        style="width: 100%; padding: 0.6rem 0.8rem; border-radius: 8px; border: 1px solid var(--border-color); background: var(--bg-main); color: var(--text-main); font-size: 0.9rem;"
                    >
                </div>

                <div style="margin-bottom: 0.9rem;">
                    <label for="deletion_scope" style="display: block; font-size: 0.84rem; font-weight: 600; color: var(--text-main); margin-bottom: 0.35rem;">What would you like deleted?</label>
                    <select
                        id="deletion_scope"
                        name="scope"
                        style="width: 100%; padding: 0.6rem 0.8rem; border-radius: 8px; border: 1px solid var(--border-color); background: var(--bg-main); color: var(--text-main); font-size: 0.9rem;"
                    >
                        <option value="account" {{ old('scope') === 'account' ? 'selected' : '' }}>Entire DigiLearn Account &amp; Associated Data</option>
                        <option value="tutor_profile" {{ old('scope') === 'tutor_profile' ? 'selected' : '' }}>Tutor Profile Only (Keep Student Account)</option>
                    </select>
                </div>

                <div style="margin-bottom: 1rem;">
                    <label for="deletion_reason" style="display: block; font-size: 0.84rem; font-weight: 600; color: var(--text-main); margin-bottom: 0.35rem;">Reason or Helpful Notes (optional)</label>
                    <textarea
                        id="deletion_reason"
                        name="reason"
                        rows="3"
                        placeholder="Optional context (e.g. cannot access old email, need help closing active bookings)"
                        style="width: 100%; padding: 0.6rem 0.8rem; border-radius: 8px; border: 1px solid var(--border-color); background: var(--bg-main); color: var(--text-main); font-size: 0.9rem;"
                    >{{ old('reason') }}</textarea>
                </div>

                <button type="submit" style="padding: 0.65rem 1.25rem; border-radius: 9px; border: none; background: #dc2626; color: #ffffff; font-weight: 700; font-size: 0.88rem; cursor: pointer;">
                    Submit Deletion Request
                </button>
            </form>
        </div>
    </div>
</div>
@endsection
