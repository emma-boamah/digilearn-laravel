@extends('layouts.tutors-layout')

@section('sidebar')
    @include('components.tutors-sidebar')
@endsection

@section('filter-bar')
    <div style="flex: 1; display: flex; justify-content: space-between; align-items: center; padding: 0.5rem 0;">
        <h2 style="margin: 0; font-size: 1.25rem; font-weight: 700; color: var(--text-main);">Profile</h2>
    </div>
@endsection

@section('content')
<style nonce="{{ request()->attributes->get('csp_nonce') }}">
    .profile-wrap {
        padding: 1.75rem 1.25rem 2.75rem;
        max-width: 920px;
        margin: 0 auto;
    }

    .profile-photo-row {
        display: flex;
        align-items: center;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 1rem;
        padding: 0.9rem 1rem;
        margin-bottom: 1.15rem;
        border-radius: 10px;
        border: 1px solid var(--gray-200);
        background: var(--bg-main);
    }

    .profile-photo-left {
        display: flex;
        align-items: center;
        gap: 0.9rem;
        min-width: 0;
    }

    .profile-avatar-img {
        width: 64px;
        height: 64px;
        border-radius: 50%;
        object-fit: cover;
        border: 2px solid var(--gray-200);
        background: var(--gray-100);
        flex-shrink: 0;
    }

    .profile-photo-name {
        margin: 0 0 0.15rem 0;
        font-size: 0.95rem;
        font-weight: 700;
        color: var(--text-main);
    }

    .profile-photo-hint {
        margin: 0;
        font-size: 0.78rem;
        color: var(--gray-500);
    }

    .profile-alert {
        padding: 0.85rem 1rem;
        border-radius: 10px;
        margin-bottom: 1.15rem;
        font-size: 0.88rem;
        font-weight: 500;
        transition: opacity 0.3s ease, transform 0.3s ease;
    }
    .profile-alert.is-fading {
        opacity: 0;
        transform: translateY(-4px);
    }
    .profile-alert-success {
        background: rgba(16, 185, 129, 0.12);
        color: #065f46;
        border: 1px solid rgba(16, 185, 129, 0.3);
    }
    .profile-alert-error {
        background: rgba(225, 30, 45, 0.1);
        color: #991b1b;
        border: 1px solid rgba(225, 30, 45, 0.25);
    }
    [data-theme="dark"] .profile-alert-success { color: #6ee7b7; }
    [data-theme="dark"] .profile-alert-error { color: #fca5a5; }

    /* Left-aligned Tabs flush with card & page header */
    .profile-tabs {
        display: flex;
        align-items: center;
        justify-content: flex-start;
        gap: 0.45rem;
        border-bottom: 1px solid var(--gray-200);
        margin-bottom: 1.25rem;
        overflow-x: auto;
        padding-bottom: 0.55rem;
    }

    .profile-tab-btn {
        display: inline-flex;
        align-items: center;
        gap: 0.45rem;
        padding: 0.52rem 0.95rem;
        border-radius: 8px;
        border: 1px solid transparent;
        background: transparent;
        color: var(--gray-600);
        font-size: 0.86rem;
        font-weight: 700;
        cursor: pointer;
        white-space: nowrap;
        transition: all 0.15s ease;
    }
    .profile-tab-btn:hover {
        color: var(--text-main);
        background: var(--gray-100);
    }
    .profile-tab-btn.active {
        background: var(--secondary-blue);
        color: #ffffff;
    }
    [data-theme="dark"] .profile-tab-btn.active {
        background: #2b7dc2;
        color: #ffffff;
    }

    .tab-count-pill {
        font-size: 0.72rem;
        font-weight: 700;
        padding: 0.08rem 0.45rem;
        border-radius: 9999px;
        background: rgba(38, 119, 184, 0.14);
        color: var(--secondary-blue);
    }
    .profile-tab-btn.active .tab-count-pill {
        background: rgba(255, 255, 255, 0.22);
        color: #ffffff;
    }
    [data-theme="dark"] .profile-tab-btn:not(.active) .tab-count-pill {
        background: rgba(59, 130, 246, 0.18);
        color: #60a5fa;
    }

    /* Card */
    .profile-card {
        background: var(--bg-surface);
        border: 1px solid var(--gray-200);
        border-radius: 14px;
        padding: 1.4rem;
        box-shadow: var(--shadow-sm);
    }

    .profile-card-header {
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
        flex-wrap: wrap;
        gap: 0.75rem;
        margin-bottom: 1.2rem;
        padding-bottom: 0.85rem;
        border-bottom: 1px solid var(--gray-200);
    }

    .profile-card-title {
        margin: 0;
        font-size: 1.02rem;
        font-weight: 700;
        color: var(--text-main);
        display: flex;
        align-items: center;
        gap: 0.45rem;
    }

    .profile-card-subtitle {
        margin: 0.25rem 0 0 0;
        font-size: 0.82rem;
        color: var(--gray-500);
        line-height: 1.4;
    }

    .profile-grid-2 {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 1rem;
        margin-bottom: 1rem;
    }

    .profile-field {
        margin-bottom: 1rem;
    }
    .profile-grid-2 .profile-field {
        margin-bottom: 0;
    }

    .profile-label {
        display: block;
        font-size: 0.8rem;
        font-weight: 700;
        color: var(--gray-700);
        margin-bottom: 0.35rem;
    }

    .profile-input {
        width: 100%;
        padding: 0.58rem 0.8rem;
        border-radius: 8px;
        border: 1px solid var(--gray-300);
        background: var(--bg-main);
        color: var(--text-main);
        font-size: 0.88rem;
        font-family: inherit;
        transition: border-color 0.15s ease;
    }
    .profile-input:focus {
        outline: none;
        border-color: var(--secondary-blue);
    }

    /* Button Hierarchy: Solid Primary Save vs Soft-Tinted Secondary Add */
    .btn-blue {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 0.4rem;
        background: var(--secondary-blue);
        color: #ffffff;
        border: none;
        padding: 0.56rem 1.15rem;
        border-radius: 8px;
        font-weight: 700;
        font-size: 0.84rem;
        cursor: pointer;
        white-space: nowrap;
        transition: background-color 0.15s ease, opacity 0.15s ease;
    }
    .btn-blue:hover:not(:disabled) {
        background: var(--secondary-blue-hover);
    }
    .btn-blue:disabled {
        opacity: 0.48;
        cursor: not-allowed;
    }
    [data-theme="dark"] .btn-blue {
        background: #2b7dc2;
    }
    [data-theme="dark"] .btn-blue:hover:not(:disabled) {
        background: #3b8fd4;
    }

    .btn-outline-blue {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 0.38rem;
        background: rgba(38, 119, 184, 0.08);
        color: var(--secondary-blue);
        border: 1px solid rgba(38, 119, 184, 0.35);
        padding: 0.48rem 0.92rem;
        border-radius: 8px;
        font-weight: 700;
        font-size: 0.82rem;
        cursor: pointer;
        white-space: nowrap;
        transition: all 0.15s ease;
    }
    .btn-outline-blue:hover {
        background: rgba(38, 119, 184, 0.14);
        border-color: var(--secondary-blue);
    }
    [data-theme="dark"] .btn-outline-blue {
        background: rgba(59, 130, 246, 0.14);
        color: #60a5fa;
        border-color: rgba(96, 165, 250, 0.38);
    }
    [data-theme="dark"] .btn-outline-blue:hover {
        background: rgba(59, 130, 246, 0.22);
    }

    .btn-outline {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 0.35rem;
        background: transparent;
        color: var(--text-main);
        border: 1px solid var(--gray-300);
        padding: 0.45rem 0.85rem;
        border-radius: 8px;
        font-weight: 600;
        font-size: 0.8rem;
        cursor: pointer;
        white-space: nowrap;
    }
    .btn-outline:hover {
        background: var(--gray-100);
    }

    /* Card Footer & Feedback States */
    .profile-card-footer {
        margin-top: 1.25rem;
        padding-top: 0.95rem;
        border-top: 1px solid var(--gray-200);
        display: flex;
        justify-content: flex-end;
        align-items: center;
        gap: 0.75rem;
    }

    .unsaved-badge {
        display: none;
        font-size: 0.78rem;
        font-weight: 600;
        color: #d97706;
    }
    [data-theme="dark"] .unsaved-badge {
        color: #fbbf24;
    }
    .unsaved-badge.visible {
        display: inline-flex;
        align-items: center;
        gap: 0.3rem;
    }

    .saved-badge {
        display: inline-flex;
        align-items: center;
        gap: 0.3rem;
        font-size: 0.78rem;
        font-weight: 600;
        color: #059669;
    }
    [data-theme="dark"] .saved-badge {
        color: #34d399;
    }

    /* Selected Subjects Grid (3 balanced columns on desktop) */
    .subjects-grid {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(235px, 1fr));
        gap: 0.85rem;
    }

    .subject-card {
        border: 1px solid var(--gray-200);
        border-radius: 10px;
        padding: 0.9rem;
        background: var(--bg-main);
        display: flex;
        flex-direction: column;
        gap: 0.65rem;
        transition: border-color 0.15s ease;
    }
    .subject-card:hover {
        border-color: var(--gray-300);
    }
    .subject-card.is-primary {
        border-color: rgba(38, 119, 184, 0.55);
        box-shadow: 0 0 0 1px rgba(38, 119, 184, 0.2);
    }

    .subject-primary-btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 0.35rem;
        width: 100%;
        padding: 0.38rem 0.65rem;
        border-radius: 7px;
        font-size: 0.75rem;
        font-weight: 700;
        cursor: pointer;
        border: 1px dashed var(--gray-300);
        background: var(--bg-surface);
        color: var(--text-muted);
        transition: all 0.15s ease;
    }
    .subject-primary-btn:hover {
        border-color: var(--secondary-blue);
        color: var(--secondary-blue);
    }
    .subject-card.is-primary .subject-primary-btn {
        border-style: solid;
        border-color: rgba(38, 119, 184, 0.45);
        background: rgba(38, 119, 184, 0.12);
        color: var(--secondary-blue);
    }
    [data-theme="dark"] .subject-card.is-primary .subject-primary-btn {
        border-color: rgba(96, 165, 250, 0.45);
        background: rgba(59, 130, 246, 0.2);
        color: #60a5fa;
    }

    .primary-subject-callout {
        display: flex;
        align-items: flex-start;
        gap: 0.65rem;
        padding: 0.78rem 0.95rem;
        margin-bottom: 1rem;
        border-radius: 10px;
        border: 1px solid rgba(38, 119, 184, 0.22);
        background: rgba(38, 119, 184, 0.06);
        font-size: 0.82rem;
        line-height: 1.45;
        color: var(--text-main);
    }
    .primary-subject-callout i {
        color: var(--secondary-blue);
        margin-top: 0.15rem;
        flex-shrink: 0;
    }
    .primary-subject-callout-muted {
        color: var(--text-muted);
    }
    [data-theme="dark"] .primary-subject-callout {
        background: rgba(59, 130, 246, 0.12);
        border-color: rgba(96, 165, 250, 0.28);
    }
    [data-theme="dark"] .primary-subject-callout i {
        color: #60a5fa;
    }

    .subject-card-head {
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
        gap: 0.5rem;
    }

    .subject-name {
        font-size: 0.9rem;
        font-weight: 700;
        color: var(--text-main);
        line-height: 1.3;
    }

    .subject-remove-btn {
        background: transparent;
        border: 1px solid transparent;
        color: var(--gray-400);
        width: 26px;
        height: 26px;
        border-radius: 6px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        cursor: pointer;
        flex-shrink: 0;
        font-size: 0.82rem;
        transition: all 0.15s ease;
    }
    .subject-remove-btn:hover {
        color: var(--primary-red);
        background: rgba(225, 30, 45, 0.08);
        border-color: rgba(225, 30, 45, 0.2);
    }

    /* Unified Currency Prefix/Suffix Rate Input */
    .rate-input-group {
        display: flex;
        align-items: center;
        border: 1px solid var(--gray-300);
        border-radius: 8px;
        background: var(--bg-surface);
        overflow: hidden;
        transition: border-color 0.15s ease, box-shadow 0.15s ease;
    }
    .rate-input-group:focus-within {
        border-color: var(--secondary-blue);
        box-shadow: 0 0 0 3px rgba(38, 119, 184, 0.12);
    }

    .rate-affix {
        font-size: 0.74rem;
        font-weight: 700;
        color: var(--gray-500);
        padding: 0 0.55rem;
        user-select: none;
        background: transparent;
        flex-shrink: 0;
    }

    .rate-input-inner {
        flex: 1;
        min-width: 0;
        border: none;
        background: transparent;
        color: var(--text-main);
        font-weight: 700;
        font-size: 0.88rem;
        padding: 0.44rem 0.2rem;
        text-align: left;
    }
    .rate-input-inner:focus {
        outline: none;
    }

    .level-select {
        width: 100%;
        padding: 0.36rem 0.55rem;
        border-radius: 7px;
        border: 1px solid var(--gray-200);
        background: var(--bg-surface);
        color: var(--gray-600);
        font-size: 0.78rem;
        font-weight: 600;
    }
    .level-select:focus {
        outline: none;
        border-color: var(--secondary-blue);
    }

    /* Expandable Available Subjects Drawer */
    .add-subject-drawer {
        display: none;
        margin-bottom: 1.1rem;
        padding: 0.95rem;
        border-radius: 10px;
        border: 1px solid var(--gray-200);
        background: var(--bg-main);
    }
    .add-subject-drawer.open {
        display: block;
    }

    .drawer-chips {
        display: flex;
        flex-wrap: wrap;
        gap: 0.45rem;
        margin-top: 0.7rem;
        max-height: 200px;
        overflow-y: auto;
    }

    .subject-pick-btn {
        display: inline-flex;
        align-items: center;
        gap: 0.35rem;
        padding: 0.38rem 0.75rem;
        border-radius: 8px;
        border: 1px solid var(--gray-300);
        background: var(--bg-surface);
        color: var(--text-main);
        font-size: 0.8rem;
        font-weight: 600;
        cursor: pointer;
        transition: all 0.15s ease;
    }
    .subject-pick-btn:hover {
        border-color: var(--secondary-blue);
        color: var(--secondary-blue);
    }
    [data-theme="dark"] .subject-pick-btn:hover {
        color: #60a5fa;
        border-color: #60a5fa;
    }

    .subjects-empty {
        border: 1px dashed var(--gray-300);
        border-radius: 10px;
        padding: 1.25rem;
        text-align: center;
        font-size: 0.85rem;
        color: var(--gray-500);
    }

    /* Undo Remove Toast */
    .undo-toast {
        position: fixed;
        right: 1.5rem;
        bottom: 1.5rem;
        z-index: 1200;
        background: #0f172a;
        color: #f8fafc;
        border: 1px solid rgba(148, 163, 184, 0.25);
        border-radius: 10px;
        padding: 0.65rem 0.9rem;
        display: none;
        align-items: center;
        gap: 0.75rem;
        font-size: 0.84rem;
        box-shadow: var(--shadow-lg);
    }
    .undo-toast.visible {
        display: inline-flex;
    }
    .undo-toast-btn {
        background: rgba(59, 130, 246, 0.22);
        color: #93c5fd;
        border: none;
        border-radius: 6px;
        padding: 0.28rem 0.65rem;
        font-weight: 700;
        font-size: 0.8rem;
        cursor: pointer;
    }
    .undo-toast-btn:hover {
        background: rgba(59, 130, 246, 0.35);
    }

    .tab-panel {
        display: none;
    }
    .tab-panel.active {
        display: block;
    }

    @media (max-width: 720px) {
        .profile-wrap {
            padding: 1.15rem 0.75rem 2rem 0.75rem;
        }
        .profile-grid-2 {
            grid-template-columns: 1fr;
        }
    }
</style>

@php
    $selectedSubjectIds = old('subjects', array_keys($tutorSubjects));
    $selectedSubjectIds = array_map('intval', is_array($selectedSubjectIds) ? $selectedSubjectIds : []);
    $selectedPrimarySubjectId = (int) old('primary_subject_id', $primarySubjectId ?? ($selectedSubjectIds[0] ?? 0));
    if (!in_array($selectedPrimarySubjectId, $selectedSubjectIds, true)) {
        $selectedPrimarySubjectId = (int) ($selectedSubjectIds[0] ?? 0);
    }
    $savedSection = session('saved_section');
    $educationLevelOptions = [
        'All Levels',
        'Primary',
        'JHS',
        'SHS 1–3',
        'Remedial',
        'Tertiary',
    ];
    $initialsAvatarUrl = 'https://ui-avatars.com/api/?name=' . urlencode($user->name ?? 'Tutor') . '&size=80&background=random&color=fff&bold=true';
    $profilePhotoUrl = $user->getAvatarWithFallback(80);
@endphp

<div class="profile-wrap">
    @if(session('success'))
        <div class="profile-alert profile-alert-success">
            <i class="fa-solid fa-circle-check" style="margin-right: 0.45rem;"></i> {{ session('success') }}
        </div>
    @endif

    @if($errors->any())
        <div class="profile-alert profile-alert-error">
            <ul style="margin: 0; padding-left: 1.25rem;">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <!-- Left-aligned Section Tabs -->
    <div class="profile-tabs" role="tablist">
        <button type="button" class="profile-tab-btn {{ $activeTab === 'profile' ? 'active' : '' }}" data-tab-trigger="profile" role="tab">
            <i class="fa-solid fa-user-gear"></i>
            <span>Public Profile</span>
        </button>
        <button type="button" class="profile-tab-btn {{ $activeTab === 'subjects' ? 'active' : '' }}" data-tab-trigger="subjects" role="tab">
            <i class="fa-solid fa-book-open"></i>
            <span>Subjects &amp; Rates</span>
            <span class="tab-count-pill" id="selectedSubjectsCount">{{ count($selectedSubjectIds) }}</span>
        </button>
        <button type="button" class="profile-tab-btn {{ $activeTab === 'payout' ? 'active' : '' }}" data-tab-trigger="payout" role="tab">
            <i class="fa-solid fa-credit-card"></i>
            <span>Payout Details</span>
        </button>
    </div>

    <!-- Tab 1: Public Profile -->
    <div class="tab-panel {{ $activeTab === 'profile' ? 'active' : '' }}" data-tab-panel="profile">
        <form action="{{ route('tutors.profile.settings.update') }}" method="POST" enctype="multipart/form-data" class="section-form" data-section="profile">
            @csrf
            @method('PUT')
            <input type="hidden" name="section" value="profile">

            <div class="profile-card">
                <div class="profile-card-header">
                    <div>
                        <h3 class="profile-card-title">
                            <i class="fa-solid fa-user-gear" style="color: var(--secondary-blue);"></i> Public Profile
                        </h3>
                        <p class="profile-card-subtitle">Manage how students see your credentials and schedule lessons.</p>
                    </div>
                </div>

                <div class="profile-photo-row">
                    <div class="profile-photo-left">
                        <img src="{{ $profilePhotoUrl }}"
                             alt="{{ $user->name }}"
                             id="profileAvatarPreview"
                             class="profile-avatar-img"
                             data-fallback-avatar="{{ $initialsAvatarUrl }}">
                        <div>
                            <p class="profile-photo-name">{{ $user->name }}</p>
                            <p class="profile-photo-hint" id="headshotSelectedLabel">Synced with your account photo &bull; JPG, PNG or WebP, max 5MB</p>
                        </div>
                    </div>
                    <label for="profileHeadshotInput" class="btn-outline-blue" style="cursor: pointer;">
                        <i class="fa-solid fa-camera"></i> Change Photo
                    </label>
                    <input type="file"
                           id="profileHeadshotInput"
                           name="headshot_file"
                           accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"
                           style="display: none;">
                </div>

                <div class="profile-grid-2">
                    <div class="profile-field">
                        <label class="profile-label">Full Legal Name</label>
                        <input type="text" name="legal_name" value="{{ old('legal_name', $tutorProfile->legal_name) }}" required class="profile-input">
                    </div>

                    <div class="profile-field">
                        <label class="profile-label">Professional Tagline</label>
                        <input type="text" name="tagline" value="{{ old('tagline', $tutorProfile->tagline) }}" required class="profile-input">
                    </div>
                </div>

                <div class="profile-field">
                    <label class="profile-label">Bio &amp; Teaching Philosophy</label>
                    <textarea name="bio" rows="3" required class="profile-input">{{ old('bio', $tutorProfile->bio) }}</textarea>
                </div>

                <div class="profile-field">
                    <label class="profile-label">Qualifications &amp; Academic Background</label>
                    <textarea name="qualifications" rows="2" required class="profile-input">{{ old('qualifications', $tutorProfile->qualifications) }}</textarea>
                </div>

                <div class="profile-grid-2">
                    <div class="profile-field">
                        <label class="profile-label">Intro Video URL (YouTube / Vimeo)</label>
                        <input type="url" name="intro_video_url" value="{{ old('intro_video_url', $tutorProfile->intro_video_url) }}" placeholder="https://www.youtube.com/watch?v=..." class="profile-input">
                    </div>

                    <div class="profile-field">
                        <label class="profile-label">Scheduling Preference</label>
                        <select name="scheduling_preference" id="schedPrefSelect" class="profile-input">
                            <option value="in_app" @selected(old('scheduling_preference', $tutorProfile->scheduling_preference) === 'in_app')>DigiLearn Calendar (Recommended)</option>
                            <option value="external" @selected(old('scheduling_preference', $tutorProfile->scheduling_preference) === 'external')>External Link (Calendly etc.)</option>
                        </select>
                    </div>
                </div>

                <div id="externalLinkSettings" class="profile-field" style="{{ old('scheduling_preference', $tutorProfile->scheduling_preference) === 'external' ? '' : 'display: none;' }}">
                    <label class="profile-label">External Scheduling URL</label>
                    <input type="url" name="scheduling_link" id="schedLinkInput" value="{{ old('scheduling_link', $tutorProfile->scheduling_link) }}" placeholder="https://calendly.com/your-username" class="profile-input">
                </div>

                <div class="profile-field" style="margin-bottom: 0;">
                    <label class="profile-label">Communication Handle</label>
                    <input type="text" name="communication_handle" value="{{ old('communication_handle', $tutorProfile->communication_handle) }}" required class="profile-input">
                </div>

                <div class="profile-card-footer">
                    @if($savedSection === 'profile')
                        <span class="saved-badge" data-saved-badge="profile"><i class="fa-solid fa-check"></i> Saved just now</span>
                    @endif
                    <span class="unsaved-badge" data-dirty-badge="profile"><i class="fa-solid fa-circle-dot"></i> Unsaved changes</span>
                    <button type="submit" class="btn-blue" data-save-btn="profile" disabled>
                        <i class="fa-solid fa-floppy-disk"></i> Save
                    </button>
                </div>
            </div>
        </form>
    </div>

    <!-- Tab 2: Subjects & Rates -->
    <div class="tab-panel {{ $activeTab === 'subjects' ? 'active' : '' }}" data-tab-panel="subjects">
        <form action="{{ route('tutors.profile.settings.update') }}" method="POST" class="section-form" data-section="subjects">
            @csrf
            @method('PUT')
            <input type="hidden" name="section" value="subjects">

            <div class="profile-card">
                <div class="profile-card-header">
                    <div>
                        <h3 class="profile-card-title">
                            <i class="fa-solid fa-book-open" style="color: var(--secondary-blue);"></i> Subjects &amp; Rates (GHS)
                        </h3>
                    </div>
                    <button type="button" id="toggleAddSubjectBtn" class="btn-outline-blue">
                        <i class="fa-solid fa-plus"></i> Add Subject
                    </button>
                </div>

                <!-- Expandable Available Subjects Picker -->
                <div id="addSubjectDrawer" class="add-subject-drawer">
                    <div style="display: flex; justify-content: space-between; align-items: center; gap: 0.75rem;">
                        <input type="text" id="subjectSearchInput" placeholder="Search subjects..." class="profile-input" style="max-width: 280px; padding: 0.44rem 0.75rem;">
                        <button type="button" id="closeAddSubjectBtn" class="btn-outline">Done</button>
                    </div>
                    <div class="drawer-chips" id="availableSubjectsPool">
                        @foreach($allSubjects as $subject)
                            @php $isSelected = in_array((int) $subject->id, $selectedSubjectIds, true); @endphp
                            <button type="button"
                                class="subject-pick-btn"
                                data-pick-subject="{{ $subject->id }}"
                                data-subject-name="{{ strtolower($subject->name) }}"
                                style="{{ $isSelected ? 'display: none;' : '' }}">
                                <i class="fa-solid fa-plus"></i>
                                <span>{{ $subject->name }}</span>
                            </button>
                        @endforeach
                        <span id="noMoreSubjectsMsg" style="font-size: 0.82rem; color: var(--gray-500); display: none;">All available subjects added.</span>
                    </div>
                </div>

                <!-- Primary Subject Guidance Callout -->
                <div class="primary-subject-callout" id="primarySubjectCallout" style="{{ count($selectedSubjectIds) > 0 ? '' : 'display: none;' }}">
                    <i class="fa-solid fa-star"></i>
                    <div>
                        <strong>What does Primary Subject mean?</strong>
                        <span class="primary-subject-callout-muted">Your <strong>Primary Subject</strong> and its hourly rate are highlighted on your <strong>Find Tutors</strong> marketplace card so students quickly see your main specialty. All other subjects you add remain visible and bookable on your full profile.</span>
                    </div>
                </div>

                <!-- Selected Subjects Grid -->
                <div id="selectedSubjectsGrid" class="subjects-grid">
                    @foreach($allSubjects as $subject)
                        @php
                            $isSelected = in_array((int) $subject->id, $selectedSubjectIds, true);
                            $isPrimary = $isSelected && ((int) $subject->id === $selectedPrimarySubjectId);
                            $rate = old("rates.{$subject->id}", $tutorSubjects[$subject->id] ?? 50.00);
                            $level = old("levels.{$subject->id}", $tutorSubjectLevels[$subject->id] ?? 'All Levels');
                        @endphp
                        <div class="subject-card {{ $isPrimary ? 'is-primary' : '' }}" data-selected-card="{{ $subject->id }}" data-card-title="{{ $subject->name }}" style="{{ $isSelected ? '' : 'display: none;' }}">
                            <input type="checkbox"
                                name="subjects[]"
                                value="{{ $subject->id }}"
                                data-subject-checkbox="{{ $subject->id }}"
                                @checked($isSelected)
                                style="display: none;">
                            <input type="radio"
                                name="primary_subject_id"
                                value="{{ $subject->id }}"
                                data-primary-radio="{{ $subject->id }}"
                                @checked($isPrimary)
                                style="display: none;">
                            <div class="subject-card-head">
                                <span class="subject-name">{{ $subject->name }}</span>
                                <button type="button" class="subject-remove-btn tutor-compact-btn" data-remove-subject="{{ $subject->id }}" title="Remove subject">
                                    <i class="fa-regular fa-trash-can"></i>
                                </button>
                            </div>
                            <div class="rate-input-group">
                                <span class="rate-affix">GHS</span>
                                <input type="number" step="0.50" min="0" name="rates[{{ $subject->id }}]" value="{{ $rate }}" class="rate-input-inner">
                                <span class="rate-affix">/ hr</span>
                            </div>
                            <select name="levels[{{ $subject->id }}]" class="level-select" aria-label="Level for {{ $subject->name }}">
                                @foreach($educationLevelOptions as $opt)
                                    <option value="{{ $opt }}" @selected($level === $opt)>{{ $opt }}</option>
                                @endforeach
                            </select>
                            <button type="button"
                                    class="subject-primary-btn tutor-compact-btn"
                                    data-set-primary="{{ $subject->id }}"
                                    title="Feature this subject on your Find Tutors marketplace card">
                                <i class="fa-solid fa-star"></i>
                                <span data-primary-label="{{ $subject->id }}">{{ $isPrimary ? 'Primary Subject' : 'Set as Primary' }}</span>
                            </button>
                        </div>
                    @endforeach
                </div>

                <div id="emptySubjectsBox" class="subjects-empty" style="{{ count($selectedSubjectIds) > 0 ? 'display: none;' : '' }}">
                    No subjects selected. Click <strong>Add Subject</strong> above to choose subjects you teach.
                </div>

                <div class="profile-card-footer">
                    @if($savedSection === 'subjects')
                        <span class="saved-badge" data-saved-badge="subjects"><i class="fa-solid fa-check"></i> Saved just now</span>
                    @endif
                    <span class="unsaved-badge" data-dirty-badge="subjects"><i class="fa-solid fa-circle-dot"></i> Unsaved changes</span>
                    <button type="submit" class="btn-blue" data-save-btn="subjects" disabled>
                        <i class="fa-solid fa-floppy-disk"></i> Save
                    </button>
                </div>
            </div>
        </form>
    </div>

    <!-- Tab 3: Payout Details -->
    <div class="tab-panel {{ $activeTab === 'payout' ? 'active' : '' }}" data-tab-panel="payout">
        <form action="{{ route('tutors.profile.settings.update') }}" method="POST" class="section-form" data-section="payout">
            @csrf
            @method('PUT')
            <input type="hidden" name="section" value="payout">

            <div class="profile-card">
                <div class="profile-card-header">
                    <div>
                        <h3 class="profile-card-title">
                            <i class="fa-solid fa-credit-card" style="color: var(--secondary-blue);"></i> Payout Details
                        </h3>
                        <p class="profile-card-subtitle">Configure where your completed lesson earnings are settled.</p>
                    </div>
                </div>

                <div class="profile-field">
                    <label class="profile-label">Preferred Payout Method</label>
                    <select name="payout_method" id="payoutMethodSelect" class="profile-input" style="font-weight: 600;">
                        <option value="momo" @selected(old('payout_method', $tutorProfile->payout_method) === 'momo')>Mobile Money (MTN, Telecel, AT)</option>
                        <option value="bank" @selected(old('payout_method', $tutorProfile->payout_method) === 'bank')>Bank Account Transfer</option>
                    </select>
                </div>

                <!-- MoMo Fields -->
                <div id="momoFields" class="profile-grid-2">
                    <div class="profile-field">
                        <label class="profile-label">Network Provider</label>
                        <select name="payout_momo_network" class="profile-input">
                            <option value="MTN" @selected(old('payout_momo_network', $tutorProfile->payout_momo_network) === 'MTN')>MTN Mobile Money</option>
                            <option value="Telecel" @selected(old('payout_momo_network', $tutorProfile->payout_momo_network) === 'Telecel')>Telecel Cash</option>
                            <option value="AT" @selected(old('payout_momo_network', $tutorProfile->payout_momo_network) === 'AT')>AT Money</option>
                        </select>
                    </div>

                    <div class="profile-field">
                        <label class="profile-label">Mobile Money Phone Number</label>
                        <input type="text" name="payout_momo_number" value="{{ old('payout_momo_number', $tutorProfile->payout_momo_number) }}" placeholder="e.g. 0244123456" class="profile-input">
                    </div>
                </div>

                <!-- Bank Fields -->
                <div id="bankFields" class="profile-grid-2">
                    <div class="profile-field">
                        <label class="profile-label">Bank Name</label>
                        <input type="text" name="payout_bank_name" value="{{ old('payout_bank_name', $tutorProfile->payout_bank_name) }}" placeholder="e.g. GCB Bank" class="profile-input">
                    </div>

                    <div class="profile-field">
                        <label class="profile-label">Account Name</label>
                        <input type="text" name="payout_bank_account_name" value="{{ old('payout_bank_account_name', $tutorProfile->payout_bank_account_name) }}" placeholder="Name on bank account" class="profile-input">
                    </div>

                    <div class="profile-field">
                        <label class="profile-label">Account Number</label>
                        <input type="text" name="payout_bank_account_number" value="{{ old('payout_bank_account_number', $tutorProfile->payout_bank_account_number) }}" class="profile-input">
                    </div>

                    <div class="profile-field">
                        <label class="profile-label">Branch</label>
                        <input type="text" name="payout_bank_branch" value="{{ old('payout_bank_branch', $tutorProfile->payout_bank_branch) }}" class="profile-input">
                    </div>
                </div>

                <div class="profile-card-footer">
                    @if($savedSection === 'payout')
                        <span class="saved-badge" data-saved-badge="payout"><i class="fa-solid fa-check"></i> Saved just now</span>
                    @endif
                    <span class="unsaved-badge" data-dirty-badge="payout"><i class="fa-solid fa-circle-dot"></i> Unsaved changes</span>
                    <button type="submit" class="btn-blue" data-save-btn="payout" disabled>
                        <i class="fa-solid fa-floppy-disk"></i> Save
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>

<!-- Undo Subject Removal Toast -->
<div id="undoSubjectToast" class="undo-toast" role="status" aria-live="polite">
    <span id="undoToastLabel">Removed subject</span>
    <button type="button" id="undoToastBtn" class="undo-toast-btn">Undo</button>
</div>

<script nonce="{{ request()->attributes->get('csp_nonce') }}">
    document.addEventListener('DOMContentLoaded', function () {
        // 0. Auto-dismiss success banner
        document.querySelectorAll('.profile-alert-success').forEach((banner) => {
            setTimeout(() => {
                banner.classList.add('is-fading');
                setTimeout(() => banner.remove(), 320);
            }, 3500);
        });

        // 1. Tab switching
        const tabButtons = document.querySelectorAll('[data-tab-trigger]');
        const tabPanels = document.querySelectorAll('[data-tab-panel]');

        function switchTab(tabName) {
            tabButtons.forEach((btn) => {
                btn.classList.toggle('active', btn.dataset.tabTrigger === tabName);
            });
            tabPanels.forEach((panel) => {
                panel.classList.toggle('active', panel.dataset.tabPanel === tabName);
            });
            if (window.history && window.history.replaceState) {
                const url = new URL(window.location.href);
                url.searchParams.set('tab', tabName);
                window.history.replaceState({}, '', url.toString());
            }
        }

        tabButtons.forEach((btn) => {
            btn.addEventListener('click', () => switchTab(btn.dataset.tabTrigger));
        });

        // 2. Smart Save States per section
        function setSectionDirty(section, isDirty = true) {
            const dirtyBadge = document.querySelector(`[data-dirty-badge="${section}"]`);
            const savedBadge = document.querySelector(`[data-saved-badge="${section}"]`);
            const saveBtn = document.querySelector(`[data-save-btn="${section}"]`);

            if (dirtyBadge) dirtyBadge.classList.toggle('visible', isDirty);
            if (savedBadge && isDirty) savedBadge.style.display = 'none';
            if (saveBtn) saveBtn.disabled = !isDirty;
        }

        document.querySelectorAll('.section-form').forEach((form) => {
            const section = form.dataset.section;
            form.addEventListener('input', (e) => {
                if (e.target && e.target.id === 'subjectSearchInput') return;
                setSectionDirty(section, true);
            });
            form.addEventListener('change', () => setSectionDirty(section, true));
            form.addEventListener('submit', () => {
                const dirtyBadge = document.querySelector(`[data-dirty-badge="${section}"]`);
                if (dirtyBadge) dirtyBadge.classList.remove('visible');
            });
        });

        // 3. Payout method toggle
        const methodSelect = document.getElementById('payoutMethodSelect');
        const momoFields = document.getElementById('momoFields');
        const bankFields = document.getElementById('bankFields');

        function togglePayoutFields() {
            if (!methodSelect) return;
            if (methodSelect.value === 'momo') {
                momoFields.style.display = 'grid';
                bankFields.style.display = 'none';
            } else {
                momoFields.style.display = 'none';
                bankFields.style.display = 'grid';
            }
        }
        if (methodSelect) {
            methodSelect.addEventListener('change', togglePayoutFields);
            togglePayoutFields();
        }

        // 4. Scheduling preference toggle
        const schedSelect = document.getElementById('schedPrefSelect');
        const externalSettings = document.getElementById('externalLinkSettings');
        const schedInput = document.getElementById('schedLinkInput');

        function toggleSchedPref() {
            if (!schedSelect) return;
            if (schedSelect.value === 'external') {
                externalSettings.style.display = '';
                if (schedInput) schedInput.required = true;
            } else {
                externalSettings.style.display = 'none';
                if (schedInput) {
                    schedInput.required = false;
                    schedInput.value = '';
                }
            }
        }
        if (schedSelect) {
            schedSelect.addEventListener('change', toggleSchedPref);
        }

        // 5. Subjects picker, selected-only list & Undo toast
        const addDrawer = document.getElementById('addSubjectDrawer');
        const toggleAddBtn = document.getElementById('toggleAddSubjectBtn');
        const closeAddBtn = document.getElementById('closeAddSubjectBtn');
        const searchInput = document.getElementById('subjectSearchInput');
        const countBadge = document.getElementById('selectedSubjectsCount');
        const emptyBox = document.getElementById('emptySubjectsBox');
        const primaryCallout = document.getElementById('primarySubjectCallout');
        const noMoreMsg = document.getElementById('noMoreSubjectsMsg');
        const undoToast = document.getElementById('undoSubjectToast');
        const undoToastLabel = document.getElementById('undoToastLabel');
        const undoToastBtn = document.getElementById('undoToastBtn');
        let lastRemovedSubjectId = null;
        let undoTimeout = null;

        function refreshSubjectCounts() {
            const checkedCount = document.querySelectorAll('[data-subject-checkbox]:checked').length;
            if (countBadge) countBadge.textContent = checkedCount;
            if (emptyBox) emptyBox.style.display = checkedCount === 0 ? '' : 'none';
            if (primaryCallout) primaryCallout.style.display = checkedCount === 0 ? 'none' : 'flex';

            const filterTerm = (searchInput?.value || '').trim().toLowerCase();
            let visiblePoolCount = 0;
            document.querySelectorAll('[data-pick-subject]').forEach((btn) => {
                const id = btn.dataset.pickSubject;
                const checkbox = document.querySelector(`[data-subject-checkbox="${id}"]`);
                const alreadySelected = checkbox && checkbox.checked;
                const matchesSearch = !filterTerm || btn.dataset.subjectName.includes(filterTerm);
                const shouldShow = !alreadySelected && matchesSearch;
                btn.style.display = shouldShow ? 'inline-flex' : 'none';
                if (shouldShow) visiblePoolCount++;
            });

            if (noMoreMsg) {
                noMoreMsg.style.display = visiblePoolCount === 0 ? 'inline' : 'none';
            }
        }

        function setPrimarySubject(id, markDirty = true) {
            document.querySelectorAll('[data-selected-card]').forEach((card) => {
                const cardId = card.dataset.selectedCard;
                const radio = card.querySelector(`[data-primary-radio="${cardId}"]`);
                const label = card.querySelector(`[data-primary-label="${cardId}"]`);
                const isTarget = String(cardId) === String(id);
                card.classList.toggle('is-primary', isTarget);
                if (radio) radio.checked = isTarget;
                if (label) label.textContent = isTarget ? 'Primary Subject' : 'Set as Primary';
            });
            if (markDirty) {
                setSectionDirty('subjects', true);
            }
        }

        function ensureValidPrimarySubject(markDirty = false) {
            const selectedCheckboxes = Array.from(document.querySelectorAll('[data-subject-checkbox]:checked'));
            if (selectedCheckboxes.length === 0) {
                document.querySelectorAll('[data-primary-radio]').forEach((radio) => { radio.checked = false; });
                document.querySelectorAll('[data-selected-card]').forEach((card) => card.classList.remove('is-primary'));
                return;
            }
            const hasActivePrimary = selectedCheckboxes.some((cb) => {
                const radio = document.querySelector(`[data-primary-radio="${cb.value}"]`);
                return radio && radio.checked;
            });
            if (!hasActivePrimary) {
                setPrimarySubject(selectedCheckboxes[0].value, markDirty);
            }
        }

        function addSubjectById(id) {
            const checkbox = document.querySelector(`[data-subject-checkbox="${id}"]`);
            const card = document.querySelector(`[data-selected-card="${id}"]`);
            if (checkbox) checkbox.checked = true;
            if (card) card.style.display = 'flex';
            ensureValidPrimarySubject(false);
            setSectionDirty('subjects', true);
            refreshSubjectCounts();
        }

        function showUndoToast(id, title) {
            if (!undoToast) return;
            lastRemovedSubjectId = id;
            undoToastLabel.textContent = `Removed ${title}`;
            undoToast.classList.add('visible');
            if (undoTimeout) clearTimeout(undoTimeout);
            undoTimeout = setTimeout(() => {
                undoToast.classList.remove('visible');
                lastRemovedSubjectId = null;
            }, 6000);
        }

        if (undoToastBtn) {
            undoToastBtn.addEventListener('click', () => {
                if (lastRemovedSubjectId) {
                    addSubjectById(lastRemovedSubjectId);
                    lastRemovedSubjectId = null;
                }
                undoToast.classList.remove('visible');
            });
        }

        if (toggleAddBtn && addDrawer) {
            toggleAddBtn.addEventListener('click', () => {
                addDrawer.classList.toggle('open');
                refreshSubjectCounts();
                if (addDrawer.classList.contains('open') && searchInput) {
                    searchInput.focus();
                }
            });
        }

        if (closeAddBtn && addDrawer) {
            closeAddBtn.addEventListener('click', () => {
                addDrawer.classList.remove('open');
            });
        }

        if (searchInput) {
            searchInput.addEventListener('input', refreshSubjectCounts);
        }

        document.querySelectorAll('[data-pick-subject]').forEach((btn) => {
            btn.addEventListener('click', () => addSubjectById(btn.dataset.pickSubject));
        });

        document.querySelectorAll('[data-set-primary]').forEach((btn) => {
            btn.addEventListener('click', () => setPrimarySubject(btn.dataset.setPrimary, true));
        });

        document.querySelectorAll('[data-remove-subject]').forEach((btn) => {
            btn.addEventListener('click', () => {
                const id = btn.dataset.removeSubject;
                const checkbox = document.querySelector(`[data-subject-checkbox="${id}"]`);
                const radio = document.querySelector(`[data-primary-radio="${id}"]`);
                const card = document.querySelector(`[data-selected-card="${id}"]`);
                const title = card?.dataset.cardTitle || 'subject';
                if (checkbox) checkbox.checked = false;
                if (radio) radio.checked = false;
                if (card) {
                    card.classList.remove('is-primary');
                    card.style.display = 'none';
                }
                ensureValidPrimarySubject(false);
                setSectionDirty('subjects', true);
                refreshSubjectCounts();
                showUndoToast(id, title);
            });
        });

        ensureValidPrimarySubject(false);
        refreshSubjectCounts();

        // 6. Avatar fallback & instant upload preview
        const avatarPreview = document.getElementById('profileAvatarPreview');
        const headshotInput = document.getElementById('profileHeadshotInput');
        const headshotLabel = document.getElementById('headshotSelectedLabel');

        if (avatarPreview) {
            avatarPreview.addEventListener('error', () => {
                const fallback = avatarPreview.getAttribute('data-fallback-avatar');
                if (fallback && avatarPreview.src !== fallback) {
                    avatarPreview.src = fallback;
                }
            }, { once: true });
        }

        if (headshotInput && avatarPreview) {
            headshotInput.addEventListener('change', () => {
                const file = headshotInput.files && headshotInput.files[0];
                if (!file) return;
                avatarPreview.src = URL.createObjectURL(file);
                if (headshotLabel) {
                    headshotLabel.textContent = file.name;
                }
                setSectionDirty('profile', true);
            });
        }
    });
</script>
@endsection
