@extends('layouts.tutors-layout')

@section('sidebar')
    @include('components.tutors-sidebar')
@endsection

@section('filter-bar')
    <div style="flex: 1; display: flex; justify-content: space-between; align-items: center; padding: 0.5rem 0;">
        <h2 style="margin: 0; font-size: 1.25rem; font-weight: 700; color: var(--text-main);">Live Classroom</h2>
    </div>
@endsection

@section('content')
<style nonce="{{ request()->attributes->get('csp_nonce') }}">
    .hub-wrap {
        padding: 1.75rem 2rem;
        max-width: 1120px;
        margin: 0 auto;
    }

    .hub-alert {
        padding: 0.85rem 1rem;
        border-radius: 10px;
        margin-bottom: 1.25rem;
        font-size: 0.9rem;
        font-weight: 500;
    }
    .hub-alert-success {
        background: rgba(16, 185, 129, 0.12);
        color: #065f46;
        border: 1px solid rgba(16, 185, 129, 0.3);
    }
    .hub-alert-error {
        background: rgba(225, 30, 45, 0.1);
        color: #991b1b;
        border: 1px solid rgba(225, 30, 45, 0.25);
    }
    [data-theme="dark"] .hub-alert-success { color: #6ee7b7; }
    [data-theme="dark"] .hub-alert-error { color: #fca5a5; }

    .hub-card {
        background: var(--bg-surface);
        border: 1px solid var(--gray-200);
        border-radius: 14px;
        padding: 1.25rem 1.35rem;
        box-shadow: var(--shadow-sm);
    }

    .hub-launcher-card {
        margin-bottom: 2rem;
    }

    .hub-launcher-title {
        margin: 0 0 1rem 0;
        font-size: 1.05rem;
        font-weight: 700;
        color: var(--text-main);
        display: flex;
        align-items: center;
        gap: 0.5rem;
    }

    .hub-launcher-form {
        display: flex;
        flex-wrap: wrap;
        gap: 0.75rem;
        align-items: flex-end;
    }

    .hub-field-topic {
        flex: 2 1 260px;
    }

    .hub-field-grade {
        flex: 1 1 160px;
    }

    .hub-label {
        display: block;
        font-size: 0.78rem;
        font-weight: 700;
        color: var(--gray-600);
        margin-bottom: 0.35rem;
    }

    .hub-input {
        width: 100%;
        padding: 0.58rem 0.85rem;
        border-radius: 8px;
        border: 1px solid var(--gray-300);
        background: var(--bg-main);
        color: var(--text-main);
        font-size: 0.88rem;
        transition: border-color 0.15s ease;
    }
    .hub-input:focus {
        outline: none;
        border-color: var(--secondary-blue);
    }
    .hub-input::placeholder {
        color: var(--gray-400);
    }

    .hub-section-heading {
        font-size: 1.02rem;
        font-weight: 700;
        color: var(--text-main);
        margin: 0 0 0.85rem 0;
        display: flex;
        align-items: center;
        gap: 0.45rem;
    }

    .hub-grid {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
        gap: 1rem;
    }

    .hub-room-card {
        display: flex;
        flex-direction: column;
        justify-content: space-between;
        gap: 0.9rem;
    }

    .hub-card-top {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: 0.5rem;
    }

    .hub-badge {
        font-size: 0.7rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.03em;
        padding: 0.22rem 0.6rem;
        border-radius: 9999px;
        background: rgba(38, 119, 184, 0.12);
        color: var(--secondary-blue);
    }
    [data-theme="dark"] .hub-badge {
        background: rgba(59, 130, 246, 0.18);
        color: #60a5fa;
    }

    .hub-room-id {
        font-size: 0.74rem;
        font-family: monospace;
        color: var(--gray-500);
    }

    .hub-room-title {
        margin: 0 0 0.25rem 0;
        font-size: 0.98rem;
        font-weight: 700;
        color: var(--text-main);
    }

    .hub-room-meta {
        margin: 0;
        font-size: 0.82rem;
        color: var(--gray-500);
    }

    .hub-actions {
        display: flex;
        align-items: center;
        gap: 0.5rem;
        flex-wrap: wrap;
    }

    .hub-btn-primary {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 0.4rem;
        background: var(--secondary-blue);
        color: #ffffff;
        border: none;
        padding: 0.54rem 1.05rem;
        border-radius: 8px;
        font-weight: 700;
        font-size: 0.84rem;
        text-decoration: none;
        cursor: pointer;
        white-space: nowrap;
        transition: background-color 0.15s ease;
    }
    .hub-btn-primary:hover {
        background: var(--secondary-blue-hover);
        color: #ffffff;
    }
    [data-theme="dark"] .hub-btn-primary {
        background: #2b7dc2;
    }
    [data-theme="dark"] .hub-btn-primary:hover {
        background: #3b8fd4;
    }

    .hub-btn-secondary {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 0.35rem;
        background: transparent;
        color: var(--text-main);
        border: 1px solid var(--gray-300);
        padding: 0.52rem 0.85rem;
        border-radius: 8px;
        font-weight: 600;
        font-size: 0.82rem;
        cursor: pointer;
        white-space: nowrap;
        transition: background-color 0.15s ease, border-color 0.15s ease;
    }
    .hub-btn-secondary:hover {
        background: var(--gray-100);
        border-color: var(--gray-400);
    }

    .hub-empty {
        background: var(--bg-surface);
        border: 1px dashed var(--gray-300);
        border-radius: 14px;
        padding: 1.5rem;
        text-align: center;
        font-size: 0.88rem;
        color: var(--gray-500);
    }

    @media (max-width: 640px) {
        .hub-wrap {
            padding: 1.25rem 1rem;
        }
    }
</style>
    <div class="hub-wrap">
        @if(session('success'))
            <div class="hub-alert hub-alert-success">
                <i class="fa-solid fa-circle-check" style="margin-right: 0.45rem;"></i> {{ session('success') }}
            </div>
        @endif

        @if(session('error'))
            <div class="hub-alert hub-alert-error">
                <i class="fa-solid fa-circle-exclamation" style="margin-right: 0.45rem;"></i> {{ session('error') }}
            </div>
        @endif

        <!-- Instant Live Classroom Launcher -->
        <div class="hub-card hub-launcher-card">
            <h3 class="hub-launcher-title">
                <i class="fa-solid fa-video" style="color: var(--secondary-blue);"></i> Start Live Classroom
            </h3>

            <form action="{{ route('tutors.classroom.instant') }}" method="POST" class="hub-launcher-form">
                @csrf
                <div class="hub-field-topic">
                    <label class="hub-label">Topic</label>
                    <input type="text" name="topic" placeholder="e.g., Algebra Revision" class="hub-input">
                </div>
                <div class="hub-field-grade">
                    <label class="hub-label">Grade</label>
                    <input type="text" name="grade_level" placeholder="All Grades" class="hub-input">
                </div>
                <button type="submit" class="hub-btn-primary">
                    <i class="fa-solid fa-play"></i> Launch
                </button>
            </form>
        </div>

        <!-- Scheduled 1-on-1 Tuition Rooms -->
        <div style="margin-bottom: 2rem;">
            <h3 class="hub-section-heading">
                <i class="fa-solid fa-calendar-check" style="color: var(--secondary-blue);"></i> 1-on-1 Sessions
            </h3>

            @if($upcomingBookings->isEmpty())
                <div class="hub-empty">No upcoming 1-on-1 sessions.</div>
            @else
                <div class="hub-grid">
                    @foreach($upcomingBookings as $booking)
                        @php
                            $roomUrl = $booking->virtualClass
                                ? route('dashboard.classroom.show', ['roomId' => $booking->virtualClass->room_id])
                                : $booking->meeting_link;
                        @endphp
                        <div class="hub-card hub-room-card">
                            <div>
                                <div class="hub-card-top">
                                    <span class="hub-badge">{{ str_replace('_', ' ', $booking->status) }}</span>
                                    @if($booking->virtualClass)
                                        <span class="hub-room-id">#{{ $booking->virtualClass->room_id }}</span>
                                    @endif
                                </div>
                                <h4 class="hub-room-title">
                                    {{ $booking->student->name ?? 'Student' }} &middot; {{ $booking->subject->name ?? 'Tuition' }}
                                </h4>
                                <p class="hub-room-meta">
                                    <i class="fa-regular fa-clock" style="margin-right: 0.25rem;"></i>
                                    {{ $booking->start_time ? $booking->start_time->format('M d, Y @ h:i A') : 'Ready anytime' }}
                                </p>
                            </div>

                            @if($roomUrl)
                                <div class="hub-actions">
                                    <a href="{{ $roomUrl }}" class="hub-btn-primary">
                                        <i class="fa-solid fa-video"></i> Join
                                    </a>
                                    <button type="button" onclick="copyInviteLink('{{ $roomUrl }}', this)" class="hub-btn-secondary">
                                        <i class="fa-regular fa-copy"></i> Copy
                                    </button>
                                </div>
                            @endif
                        </div>
                    @endforeach
                </div>
            @endif
        </div>

        <!-- Hosted Instant / Group Classrooms -->
        <div>
            <h3 class="hub-section-heading">
                <i class="fa-solid fa-chalkboard-user" style="color: var(--secondary-blue);"></i> Active Rooms
            </h3>

            @if($hostedRooms->isEmpty())
                <div class="hub-empty">No active classrooms.</div>
            @else
                <div class="hub-grid">
                    @foreach($hostedRooms as $room)
                        @php $roomUrl = route('dashboard.classroom.show', ['roomId' => $room->room_id]); @endphp
                        <div class="hub-card hub-room-card">
                            <div>
                                <div class="hub-card-top">
                                    <span class="hub-badge">{{ $room->status }}</span>
                                    <span class="hub-room-id">#{{ $room->room_id }}</span>
                                </div>
                                <h4 class="hub-room-title">{{ $room->topic ?? 'Live Classroom' }}</h4>
                                <p class="hub-room-meta">{{ $room->grade_level ?? 'All Grades' }} &middot; {{ $room->created_at->diffForHumans() }}</p>
                            </div>
                            <div class="hub-actions">
                                <a href="{{ $roomUrl }}" class="hub-btn-primary">
                                    <i class="fa-solid fa-door-open"></i> Open
                                </a>
                                <button type="button" onclick="copyInviteLink('{{ $roomUrl }}', this)" class="hub-btn-secondary">
                                    <i class="fa-regular fa-copy"></i> Copy
                                </button>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
    </div>

    <script nonce="{{ request()->attributes->get('csp_nonce') }}">
        function copyInviteLink(url, btn) {
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(url).then(() => {
                    const original = btn.innerHTML;
                    btn.innerHTML = '<i class="fa-solid fa-check"></i> Copied';
                    setTimeout(() => { btn.innerHTML = original; }, 1800);
                });
            }
        }
    </script>
@endsection
