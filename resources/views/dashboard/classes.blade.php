@extends('layouts.dashboard-components')

@section('title', 'Live Classrooms')

@push('styles')
<style nonce="{{ request()->attributes->get('csp_nonce') }}">
    .classes-page {
        padding: 1.75rem 1.5rem;
        margin-top: 60px;
        max-width: 1120px;
    }

    .classes-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        flex-wrap: wrap;
        gap: 1rem;
        margin-bottom: 1.5rem;
    }

    .classes-title {
        font-size: 1.4rem;
        font-weight: 800;
        color: var(--text-main);
        margin: 0;
    }

    .classes-alert {
        padding: 0.85rem 1rem;
        border-radius: 10px;
        margin-bottom: 1.25rem;
        font-size: 0.9rem;
        font-weight: 500;
    }
    .classes-alert-success {
        background: rgba(16, 185, 129, 0.12);
        color: #065f46;
        border: 1px solid rgba(16, 185, 129, 0.3);
    }
    .classes-alert-info {
        background: rgba(38, 119, 184, 0.12);
        color: #1e40af;
        border: 1px solid rgba(38, 119, 184, 0.3);
    }
    .classes-alert-error {
        background: rgba(225, 30, 45, 0.1);
        color: #991b1b;
        border: 1px solid rgba(225, 30, 45, 0.25);
    }
    [data-theme="dark"] .classes-alert-success { color: #6ee7b7; }
    [data-theme="dark"] .classes-alert-info { color: #93c5fd; }
    [data-theme="dark"] .classes-alert-error { color: #fca5a5; }

    .section-heading {
        font-size: 1.02rem;
        font-weight: 700;
        color: var(--text-main);
        margin: 1.75rem 0 0.9rem 0;
        display: flex;
        align-items: center;
        gap: 0.45rem;
    }

    .room-grid {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
        gap: 1rem;
    }

    .room-card {
        background: var(--bg-surface);
        border: 1px solid var(--gray-200);
        border-radius: 14px;
        padding: 1.25rem;
        box-shadow: var(--shadow-sm);
        display: flex;
        flex-direction: column;
        justify-content: space-between;
        gap: 0.9rem;
    }

    .room-card-top {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: 0.5rem;
    }

    .room-badge {
        display: inline-flex;
        align-items: center;
        gap: 0.35rem;
        font-size: 0.7rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.03em;
        padding: 0.22rem 0.6rem;
        border-radius: 9999px;
        background: rgba(38, 119, 184, 0.12);
        color: var(--secondary-blue);
    }
    [data-theme="dark"] .room-badge {
        background: rgba(59, 130, 246, 0.18);
        color: #60a5fa;
    }

    .room-id-tag {
        font-size: 0.74rem;
        color: var(--gray-500);
        font-family: monospace;
    }

    .room-title {
        margin: 0 0 0.25rem 0;
        font-size: 0.98rem;
        font-weight: 700;
        color: var(--text-main);
    }

    .room-meta {
        margin: 0;
        font-size: 0.82rem;
        color: var(--gray-500);
    }

    .room-btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 0.4rem;
        align-self: flex-start;
        padding: 0.52rem 1.05rem;
        border-radius: 8px;
        font-weight: 700;
        font-size: 0.84rem;
        text-decoration: none;
        color: #ffffff;
        background: var(--secondary-blue);
        white-space: nowrap;
        transition: background-color 0.15s ease;
    }
    .room-btn:hover {
        background: var(--secondary-blue-hover);
        color: #ffffff;
    }
    [data-theme="dark"] .room-btn {
        background: #2b7dc2;
    }
    [data-theme="dark"] .room-btn:hover {
        background: #3b8fd4;
    }

    .empty-state-box {
        background: var(--bg-surface);
        border: 1px dashed var(--gray-300);
        border-radius: 14px;
        padding: 1.5rem;
        text-align: center;
        font-size: 0.88rem;
        color: var(--gray-500);
    }
</style>
@endpush

@section('content')
<div class="classes-page">
    @if(session('success'))
        <div class="classes-alert classes-alert-success">{{ session('success') }}</div>
    @endif

    @if(session('info'))
        <div class="classes-alert classes-alert-info">{{ session('info') }}</div>
    @endif

    @if(session('error'))
        <div class="classes-alert classes-alert-error">{{ session('error') }}</div>
    @endif

    <div class="classes-header">
        <h1 class="classes-title">Live Classrooms</h1>
        <a href="{{ route('tutors.index') }}" class="room-btn">
            <i class="fa-solid fa-user-plus"></i> Book Tutor
        </a>
    </div>

    <h2 class="section-heading">
        <i class="fa-solid fa-video" style="color: var(--secondary-blue);"></i> Active Classes
    </h2>
    @if($liveGradeClasses->isEmpty())
        <div class="empty-state-box">No live classes running right now.</div>
    @else
        <div class="room-grid">
            @foreach($liveGradeClasses as $class)
                <div class="room-card">
                    <div>
                        <div class="room-card-top">
                            <span class="room-badge">Live</span>
                            <span class="room-id-tag">#{{ $class->room_id }}</span>
                        </div>
                        <h3 class="room-title">{{ $class->topic ?? 'Live Class' }}</h3>
                        <p class="room-meta">
                            {{ $class->tutor->name ?? 'Instructor' }} &middot; {{ $class->grade_level ?? 'All Grades' }}
                        </p>
                    </div>
                    <a href="{{ route('dashboard.classroom.show', ['roomId' => $class->room_id]) }}" class="room-btn">
                        <i class="fa-solid fa-door-open"></i> Join
                    </a>
                </div>
            @endforeach
        </div>
    @endif

    <h2 class="section-heading">
        <i class="fa-solid fa-chalkboard-user" style="color: var(--secondary-blue);"></i> 1-on-1 Sessions
    </h2>
    @if($tutorBookings->isEmpty())
        <div class="empty-state-box">No upcoming 1-on-1 sessions.</div>
    @else
        <div class="room-grid">
            @foreach($tutorBookings as $booking)
                @php
                    $roomUrl = $booking->virtualClass
                        ? route('dashboard.classroom.show', ['roomId' => $booking->virtualClass->room_id])
                        : $booking->meeting_link;
                @endphp
                <div class="room-card">
                    <div>
                        <div class="room-card-top">
                            <span class="room-badge">{{ str_replace('_', ' ', $booking->status) }}</span>
                            @if($booking->virtualClass)
                                <span class="room-id-tag">#{{ $booking->virtualClass->room_id }}</span>
                            @endif
                        </div>
                        <h3 class="room-title">
                            {{ $booking->subject->name ?? 'Tuition' }} &middot; {{ $booking->tutor->name ?? 'Tutor' }}
                        </h3>
                        <p class="room-meta">
                            <i class="fa-regular fa-clock"></i>
                            {{ $booking->start_time ? $booking->start_time->format('M d, Y @ h:i A') : 'Ready anytime' }}
                        </p>
                    </div>
                    @if($roomUrl)
                        <a href="{{ $roomUrl }}" class="room-btn">
                            <i class="fa-solid fa-video"></i> Join
                        </a>
                    @endif
                </div>
            @endforeach
        </div>
    @endif
</div>
@endsection
