@extends('layouts.tutors-layout')

@section('sidebar')
    @include('components.tutors-sidebar')
@endsection

@section('filter-bar')
@endsection

@section('subjects-filter')
    <div class="subjects-filter">
        <span class="filter-label">Subjects:</span>
        <a href="{{ route('tutors.index', request('search') ? ['search' => request('search')] : []) }}" class="subject-chip {{ empty($selectedSubjectId) ? 'active' : '' }}" style="text-decoration: none;">
            <i class="fas fa-th-large"></i> All Subjects
        </a>
        @php
            $subjectIcons = [
                'Mathematics' => 'fas fa-calculator',
                'English' => 'fas fa-book',
                'Science' => 'fas fa-flask',
                'Social Studies' => 'fas fa-globe',
                'History' => 'fas fa-clock',
                'Computer Science' => 'fas fa-laptop-code',
                'Physics' => 'fas fa-bolt',
                'Chemistry' => 'fas fa-atom',
                'Biology' => 'fas fa-heartbeat',
                'Geography' => 'fas fa-globe-africa',
                'Natural Science' => 'fas fa-leaf',
                'Integrated Science' => 'fas fa-microscope',
                'Art' => 'fas fa-palette',
                'Music' => 'fas fa-music',
                'General Education' => 'fas fa-graduation-cap',
                'Primary Education' => 'fas fa-school',
                'Junior High School' => 'fas fa-chalkboard-teacher',
                'Senior High School' => 'fas fa-university',
                'Business Administration' => 'fas fa-briefcase',
                'Medicine' => 'fas fa-stethoscope',
                'French' => 'fas fa-language',
                'Economics' => 'fas fa-chart-line',
                'Literature' => 'fas fa-feather-alt',
                'Religious Studies' => 'fas fa-pray',
                'Physical Education' => 'fas fa-running',
                'ICT' => 'fas fa-desktop',
            ];
        @endphp
        @foreach($subjects as $subject)
            <a href="{{ route('tutors.index', array_merge(['subject' => $subject->obfuscated_id], request('search') ? ['search' => request('search')] : [])) }}" class="subject-chip {{ ($selectedSubjectId ?? null) === $subject->id ? 'active' : '' }}" style="text-decoration: none;">
                <i class="{{ $subjectIcons[$subject->name] ?? 'fas fa-book-open' }}"></i> {{ $subject->name }}
            </a>
        @endforeach
    </div>
@endsection

@section('content')
    <style nonce="{{ request()->attributes->get('csp_nonce') }}">
        #tutorSearchInput::placeholder {
            color: var(--gray-400);
        }
        #tutorSearchInput:focus {
            border-color: var(--secondary-blue);
            box-shadow: 0 0 0 3px rgba(38, 119, 184, 0.1);
        }

        /* Modern 3-Column Centered Tutor Grid & Spacious Card Styles */
        .tutors-container {
            max-width: 1200px;
            margin: 0 auto;
            width: 100%;
        }

        .tutors-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 2rem;
            justify-content: center;
            align-items: stretch;
        }

        .tutor-card {
            background: var(--bg-surface);
            border-radius: 18px;
            overflow: hidden;
            border: 1px solid var(--border-color);
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.03);
            display: flex;
            flex-direction: column;
            text-decoration: none !important;
            color: inherit !important;
            cursor: pointer;
            transition: transform 0.3s cubic-bezier(0.4, 0, 0.2, 1), box-shadow 0.3s cubic-bezier(0.4, 0, 0.2, 1), border-color 0.3s ease;
            position: relative;
        }

        .tutor-card:hover {
            transform: translateY(-6px);
            box-shadow: 0 20px 32px -10px rgba(0, 0, 0, 0.1), 0 8px 16px -6px rgba(0, 0, 0, 0.04);
            border-color: rgba(38, 119, 184, 0.4);
        }

        /* 1. Fixed 16:9 Video Thumbnail Cover */
        .tutor-card-cover {
            position: relative;
            width: 100%;
            aspect-ratio: 16 / 9;
            background: #0f172a;
            overflow: hidden;
        }

        .tutor-card-cover-img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            transition: transform 0.45s cubic-bezier(0.4, 0, 0.2, 1);
        }

        .tutor-card:hover .tutor-card-cover-img {
            transform: scale(1.06);
        }

        /* Crop standard 4:3 YouTube letterbox bars cleanly on 16:9 covers */
        .tutor-card--has-video .tutor-card-cover-img {
            transform: scale(1.16);
        }

        .tutor-card--has-video:hover .tutor-card-cover-img,
        .tutor-card--has-video.is-playing .tutor-card-cover-img {
            transform: scale(1.22);
        }

        .tutor-card-preview-slot {
            position: absolute;
            inset: 0;
            z-index: 1;
            pointer-events: none;
            overflow: hidden;
        }

        .tutor-card-preview-slot iframe {
            width: 100%;
            height: 100%;
            border: 0;
            display: block;
            pointer-events: none;
            opacity: 0;
            transform: scale(1.04);
            transition: opacity 0.25s ease;
        }

        .tutor-card-preview-slot iframe.is-ready {
            opacity: 1;
        }

        .tutor-card-cover-overlay {
            position: absolute;
            inset: 0;
            background: linear-gradient(180deg, rgba(15, 23, 42, 0.1) 0%, rgba(15, 23, 42, 0.55) 100%);
            opacity: 0.65;
            transition: opacity 0.3s ease;
            z-index: 2;
        }

        .tutor-card:hover .tutor-card-cover-overlay {
            opacity: 0.85;
        }

        .tutor-card.is-playing .tutor-card-cover-overlay,
        .tutor-card.is-playing .tutor-card-play-btn {
            opacity: 0;
        }

        /* Center Play Icon Overlay */
        .tutor-card-play-btn {
            position: absolute;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%) scale(1);
            transition: all 0.35s cubic-bezier(0.34, 1.56, 0.64, 1);
            display: flex;
            align-items: center;
            justify-content: center;
            pointer-events: none;
            z-index: 3;
        }

        .tutor-card:hover .tutor-card-play-btn {
            transform: translate(-50%, -50%) scale(1.15);
        }

        .play-btn-circle {
            width: 52px;
            height: 52px;
            border-radius: 50%;
            background: rgba(255, 255, 255, 0.95);
            display: flex;
            align-items: center;
            justify-content: center;
            box-shadow: 0 6px 18px rgba(0, 0, 0, 0.25);
            color: var(--secondary-blue);
            font-size: 1.15rem;
            padding-left: 4px;
            transition: all 0.2s ease;
        }

        .tutor-card:hover .play-btn-circle {
            background: #ffffff;
            color: var(--primary-red);
            box-shadow: 0 8px 24px rgba(0, 0, 0, 0.35);
        }

        /* Corner Watch Intro Badge */
        .tutor-card-badge {
            position: absolute;
            bottom: 12px;
            right: 12px;
            background: rgba(0, 0, 0, 0.68);
            backdrop-filter: blur(6px);
            -webkit-backdrop-filter: blur(6px);
            padding: 4px 10px;
            border-radius: 6px;
            color: #ffffff;
            font-size: 0.72rem;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 5px;
            z-index: 3;
            letter-spacing: 0.02em;
            transition: background-color 0.2s ease;
        }

        .tutor-card.is-playing .tutor-card-badge {
            background: rgba(15, 23, 42, 0.82);
        }

        .tutor-badge-live {
            display: none;
            align-items: center;
            gap: 5px;
        }

        .tutor-card.is-playing .tutor-badge-idle {
            display: none;
        }

        .tutor-card.is-playing .tutor-badge-live {
            display: inline-flex;
        }

        .tutor-live-dot {
            width: 7px;
            height: 7px;
            border-radius: 50%;
            background: #ef4444;
            animation: tutorLivePulse 1.2s ease-in-out infinite;
        }

        @keyframes tutorLivePulse {
            0%, 100% { opacity: 1; transform: scale(1); }
            50% { opacity: 0.45; transform: scale(0.8); }
        }

        /* 2. Tutor Identity Section */
        .tutor-card-body {
            padding: 1.25rem 1.4rem;
            display: flex;
            flex-direction: column;
            gap: 1rem;
            flex: 1;
        }

        .tutor-identity-row {
            display: flex;
            align-items: center;
            gap: 14px;
        }

        .tutor-avatar-wrap {
            flex-shrink: 0;
            width: 52px;
            height: 52px;
            border-radius: 50%;
            overflow: hidden;
            display: flex;
            align-items: center;
            justify-content: center;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.08);
            border: 2px solid var(--white);
            background: var(--gray-100);
        }

        .tutor-avatar-wrap img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            border-radius: 50%;
        }

        .tutor-info-col {
            flex: 1;
            min-width: 0;
            display: flex;
            flex-direction: column;
            gap: 6px;
        }

        .tutor-name-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 0.5rem;
            min-width: 0;
        }

        .tutor-name {
            flex: 1;
            min-width: 0;
            font-size: 1.075rem;
            font-weight: 700;
            color: var(--text-main);
            margin: 0;
            line-height: 1.3;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            transition: color 0.15s ease;
        }

        .tutor-card:hover .tutor-name {
            color: var(--secondary-blue);
        }

        .tutor-subject-row {
            display: flex;
            align-items: center;
            flex-wrap: wrap;
            gap: 0.4rem;
            margin-top: 1px;
        }

        .tutor-primary-subject {
            display: inline-flex;
            align-items: center;
            gap: 0.35rem;
            padding: 0.18rem 0.55rem;
            border-radius: 9999px;
            font-size: 0.75rem;
            font-weight: 700;
            background: rgba(38, 119, 184, 0.1);
            color: var(--secondary-blue);
            max-width: 100%;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .tutor-more-subjects {
            font-size: 0.72rem;
            font-weight: 600;
            color: var(--text-muted);
            white-space: nowrap;
        }

        /* Modern Single Star Rating */
        .tutor-rating-row {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            font-size: 0.825rem;
            flex-shrink: 0;
            white-space: nowrap;
        }

        .rating-star-single {
            color: var(--secondary-blue);
            font-size: 0.85rem;
        }

        .rating-score {
            font-weight: 700;
            color: var(--text-main);
            font-size: 0.85rem;
        }

        .rating-reviews {
            color: var(--text-muted);
            font-size: 0.775rem;
            font-weight: 500;
        }

        /* 3. Footer Action Section */
        .tutor-card-footer {
            display: flex;
            justify-content: space-between;
            align-items: center;
            border-top: 1px solid var(--border-color);
            padding-top: 0.9rem;
            margin-top: auto;
        }

        .tutor-price-wrap {
            display: flex;
            align-items: baseline;
            gap: 3px;
        }

        .tutor-price-amount {
            font-size: 1.2rem;
            font-weight: 800;
            color: var(--text-main);
            letter-spacing: -0.02em;
        }

        .tutor-price-unit {
            font-size: 0.78rem;
            font-weight: 500;
            color: var(--text-muted);
        }

        .tutor-card-arrow {
            width: 34px;
            height: 34px;
            border-radius: 50%;
            background: rgba(38, 119, 184, 0.08);
            color: var(--secondary-blue);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 0.85rem;
            transition: all 0.25s ease;
        }

        .tutor-card:hover .tutor-card-arrow {
            background: var(--secondary-blue);
            color: #ffffff;
            transform: translateX(3px);
            box-shadow: 0 2px 8px rgba(38, 119, 184, 0.3);
        }

        .tutors-scroll-loader {
            margin-top: 2.25rem;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            gap: 0.75rem;
            min-height: 52px;
        }

        .tutors-spinner-row {
            display: inline-flex;
            align-items: center;
            gap: 0.6rem;
            font-size: 0.875rem;
            font-weight: 600;
            color: var(--text-muted);
        }

        .tutors-spinner {
            width: 18px;
            height: 18px;
            border: 2.5px solid rgba(38, 119, 184, 0.22);
            border-top-color: var(--secondary-blue);
            border-radius: 50%;
            animation: tutorsSpin 0.75s linear infinite;
        }

        @keyframes tutorsSpin {
            to { transform: rotate(360deg); }
        }

        .tutors-load-more-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 0.45rem;
            padding: 0.6rem 1.35rem;
            border-radius: 9999px;
            border: 1px solid var(--border-color);
            background: var(--bg-surface);
            color: var(--text-main);
            font-size: 0.875rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.2s ease;
        }

        .tutors-load-more-btn:hover {
            border-color: var(--secondary-blue);
            color: var(--secondary-blue);
        }

        @media (max-width: 1080px) {
            .tutors-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
                gap: 1.5rem;
            }
        }

        @media (max-width: 680px) {
            .hero-section { height: 300px !important; }
            .hero-section h1 { font-size: 1.85rem !important; }
            .hero-section p { font-size: 0.95rem !important; line-height: 1.4 !important; }
            .tutor-search-bar { padding: 1rem 1rem !important; }
            #tutorSearchInput { font-size: 0.875rem !important; }
            .tutors-grid { 
                grid-template-columns: 1fr;
                max-width: 440px;
                margin: 0 auto;
            }
        }
    </style>
    <!-- Hero Section (clean for ads) -->
    <div class="hero-section" style="background: linear-gradient(135deg, var(--gray-900), var(--secondary-blue)); position: relative; height: 340px; display: flex; align-items: center; justify-content: center; text-align: center; color: white;">
        <div style="position: absolute; inset: 0; background: url('{{ asset('images/personalized.jpeg') }}') center/cover; opacity: 0.3;"></div>
        <div class="hero-content" style="position: relative; z-index: 10; padding: 0 1rem;">
            <h1 style="font-size: 2.5rem; font-weight: 700; margin-bottom: 0.75rem; color: white;">Personalized Learning</h1>
            <p style="font-size: 1.125rem; opacity: 0.9; max-width: 600px; margin: 0 auto; line-height: 1.5;">Connect with expert tutors and learn at your own pace.</p>
        </div>
    </div>

    <!-- Search Bar (below hero) -->
    <div class="tutor-search-bar" style="padding: 1.25rem 2rem; background: var(--bg-surface); border-bottom: 1px solid var(--border-color);">
        <form method="GET" action="{{ route('tutors.index') }}" id="tutorSearchForm" style="position: relative; max-width: 640px; margin: 0 auto;">
            @if(!empty($selectedSubjectParam))
                <input type="hidden" name="subject" value="{{ $selectedSubjectParam }}">
            @endif
            <div style="position: relative; display: flex; align-items: center;">
                <i class="fas fa-search" style="position: absolute; left: 1.125rem; color: var(--gray-400); font-size: 0.95rem; pointer-events: none; z-index: 2;"></i>
                <input 
                    type="text" 
                    name="search" 
                    id="tutorSearchInput"
                    value="{{ request('search') }}" 
                    placeholder="Search by tutor name, subject, or expertise..." 
                    style="width: 100%; padding: 0.8rem 3rem 0.8rem 2.75rem; border: 1.5px solid var(--gray-200); border-radius: 50px; font-size: 0.925rem; color: var(--text-main); background: var(--bg-surface); outline: none; transition: all 0.25s ease;"
                >
                @if(request('search'))
                    <a href="{{ route('tutors.index', !empty($selectedSubjectParam) ? ['subject' => $selectedSubjectParam] : []) }}" 
                       style="position: absolute; right: 1rem; color: var(--gray-400); font-size: 0.95rem; z-index: 2; transition: color 0.2s;"
                       onmouseover="this.style.color='var(--gray-700)'" onmouseout="this.style.color='var(--gray-400)'"
                       title="Clear search">
                        <i class="fas fa-times-circle"></i>
                    </a>
                @endif
            </div>
        </form>
    </div>

    <!-- Content Section -->
    <div class="content-section" style="padding: 2.5rem 1.5rem;">
        
        <div class="tutors-container">
            @if(request('search'))
                <div style="display: flex; align-items: center; gap: 0.75rem; margin-bottom: 2rem; padding: 0.75rem 1.25rem; background: rgba(38, 119, 184, 0.06); border: 1px solid rgba(38, 119, 184, 0.15); border-radius: 10px;">
                    <i class="fas fa-search" style="color: var(--secondary-blue); font-size: 0.875rem;"></i>
                    <span style="font-size: 0.9rem; color: var(--text-main);">
                        Showing results for "<strong>{{ request('search') }}</strong>"
                        <span style="color: var(--text-muted); margin-left: 0.25rem;">· {{ $tutors->total() }} {{ Str::plural('tutor', $tutors->total()) }} found</span>
                    </span>
                    <a href="{{ route('tutors.index', !empty($selectedSubjectParam) ? ['subject' => $selectedSubjectParam] : []) }}" 
                       style="margin-left: auto; font-size: 0.8rem; color: var(--secondary-blue); text-decoration: none; font-weight: 600; transition: opacity 0.2s;"
                       onmouseover="this.style.opacity='0.7'" onmouseout="this.style.opacity='1'">
                        Clear
                    </a>
                </div>
            @endif
            @if($tutors->count() > 0)
                <div class="tutors-grid" id="tutorsGrid">
                    @include('tutors.partials.tutor-cards', [
                        'tutors' => $tutors,
                        'selectedSubjectId' => $selectedSubjectId ?? null,
                    ])
                </div>

                <div class="tutors-scroll-loader"
                     id="tutorsScrollLoader"
                     data-next-page="{{ $tutors->nextPageUrl() ?? '' }}"
                     @if(!$tutors->hasMorePages()) style="display: none;" @endif>
                    <div class="tutors-spinner-row" id="tutorsSpinner" style="display: none;">
                        <span class="tutors-spinner" aria-hidden="true"></span>
                        <span>Loading more tutors...</span>
                    </div>
                    <button type="button" class="tutors-load-more-btn" id="tutorsLoadMoreBtn">
                        Load More Tutors
                    </button>
                    <noscript>
                        <div style="margin-top: 1rem;">
                            {{ $tutors->links() }}
                        </div>
                    </noscript>
                </div>
            @else
                <div style="text-align: center; padding: 4rem 1rem; background: var(--bg-surface); border-radius: 12px; border: 1px dashed var(--border-color); max-width: 600px; margin: 0 auto;">
                    <svg width="48" height="48" fill="none" stroke="currentColor" viewBox="0 0 24 24" style="color: var(--gray-400); margin: 0 auto 1rem;">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z" />
                    </svg>
                    <h3 style="font-size: 1.125rem; font-weight: 500; color: var(--text-main); margin-bottom: 0.5rem;">No tutors found</h3>
                    <p style="color: var(--text-muted); font-size: 0.875rem;">Try adjusting your filters or check back later.</p>
                </div>
            @endif
        </div>
    </div>

    <script nonce="{{ request()->attributes->get('csp_nonce') }}">
        document.addEventListener('DOMContentLoaded', () => {
            const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
            const finePointerQuery = window.matchMedia('(hover: hover) and (pointer: fine)');
            let activeCard = null;
            let hoverTimer = null;
            let focusTimer = null;
            let mobileObserver = null;
            const visibleCards = new Map();

            const deactivateCard = (card) => {
                if (!card) return;
                const slot = card.querySelector('.tutor-card-preview-slot');
                if (slot) {
                    slot.innerHTML = '';
                }
                card.classList.remove('is-playing');
                if (activeCard === card) {
                    activeCard = null;
                }
            };

            const activateCard = (card) => {
                if (!card || activeCard === card || reducedMotion) return;
                const youtubeId = card.dataset.youtubeId;
                const slot = card.querySelector('.tutor-card-preview-slot');
                if (!youtubeId || !slot) return;

                if (activeCard) {
                    deactivateCard(activeCard);
                }

                const iframe = document.createElement('iframe');
                const params = new URLSearchParams({
                    autoplay: '1',
                    mute: '1',
                    playsinline: '1',
                    controls: '0',
                    rel: '0',
                    modestbranding: '1',
                    loop: '1',
                    playlist: youtubeId,
                });
                iframe.src = `https://www.youtube.com/embed/${encodeURIComponent(youtubeId)}?${params.toString()}`;
                iframe.title = 'Tutor intro video preview';
                iframe.allow = 'autoplay; encrypted-media; picture-in-picture';
                iframe.addEventListener('load', () => {
                    iframe.classList.add('is-ready');
                });

                slot.innerHTML = '';
                slot.appendChild(iframe);
                card.classList.add('is-playing');
                activeCard = card;
            };

            const evaluateMobileFocusCard = () => {
                if (finePointerQuery.matches || reducedMotion) return;

                const viewportCenter = window.innerHeight / 2;
                let bestCard = null;
                let bestDistance = Infinity;

                visibleCards.forEach((ratio, card) => {
                    if (ratio < 0.35 || !card.isConnected) return;
                    const rect = card.getBoundingClientRect();
                    const cardCenter = rect.top + (rect.height / 2);
                    const distance = Math.abs(cardCenter - viewportCenter);
                    if (distance < bestDistance) {
                        bestDistance = distance;
                        bestCard = card;
                    }
                });

                if (bestCard) {
                    activateCard(bestCard);
                } else {
                    deactivateCard(activeCard);
                }
            };

            const bindCardEvents = (card) => {
                if (card.dataset.tutorCardBound === '1') return;
                card.dataset.tutorCardBound = '1';

                const img = card.querySelector('.tutor-card-cover-img[data-fallback-cover]');
                if (img) {
                    img.addEventListener('error', () => {
                        const fallback = img.getAttribute('data-fallback-cover');
                        if (fallback && img.src !== fallback) {
                            img.src = fallback;
                        }
                    });
                }

                if (!reducedMotion && card.classList.contains('tutor-card--has-video') && card.dataset.youtubeId) {
                    card.addEventListener('mouseenter', () => {
                        if (!finePointerQuery.matches) return;
                        clearTimeout(hoverTimer);
                        hoverTimer = setTimeout(() => activateCard(card), 150);
                    });

                    card.addEventListener('mouseleave', () => {
                        if (!finePointerQuery.matches) return;
                        clearTimeout(hoverTimer);
                        deactivateCard(card);
                    });

                    card.addEventListener('focusin', () => {
                        if (!finePointerQuery.matches) return;
                        clearTimeout(hoverTimer);
                        hoverTimer = setTimeout(() => activateCard(card), 150);
                    });

                    card.addEventListener('focusout', () => {
                        if (!finePointerQuery.matches) return;
                        clearTimeout(hoverTimer);
                        if (activeCard === card) {
                            deactivateCard(card);
                        }
                    });

                    if (mobileObserver) {
                        mobileObserver.observe(card);
                    }
                }
            };

            const setupInteractionMode = () => {
                clearTimeout(hoverTimer);
                clearTimeout(focusTimer);
                deactivateCard(activeCard);

                if (mobileObserver) {
                    mobileObserver.disconnect();
                    mobileObserver = null;
                    visibleCards.clear();
                }

                if (!reducedMotion && !finePointerQuery.matches && 'IntersectionObserver' in window) {
                    mobileObserver = new IntersectionObserver((entries) => {
                        entries.forEach((entry) => {
                            if (entry.isIntersecting && entry.intersectionRatio >= 0.35) {
                                visibleCards.set(entry.target, entry.intersectionRatio);
                            } else {
                                visibleCards.delete(entry.target);
                            }
                        });

                        clearTimeout(focusTimer);
                        focusTimer = setTimeout(evaluateMobileFocusCard, 280);
                    }, {
                        rootMargin: '-18% 0px -18% 0px',
                        threshold: [0.35, 0.65, 0.9],
                    });

                    document.querySelectorAll('.tutor-card--has-video[data-youtube-id]').forEach((card) => {
                        mobileObserver.observe(card);
                    });
                }
            };

            setupInteractionMode();
            document.querySelectorAll('.tutor-card').forEach(bindCardEvents);

            if (typeof finePointerQuery.addEventListener === 'function') {
                finePointerQuery.addEventListener('change', setupInteractionMode);
            }

            document.addEventListener('visibilitychange', () => {
                if (document.hidden) {
                    clearTimeout(hoverTimer);
                    clearTimeout(focusTimer);
                    deactivateCard(activeCard);
                } else if (!finePointerQuery.matches) {
                    focusTimer = setTimeout(evaluateMobileFocusCard, 200);
                }
            });

            window.addEventListener('pagehide', () => {
                clearTimeout(hoverTimer);
                clearTimeout(focusTimer);
                deactivateCard(activeCard);
            });

            // Infinite Scroll Progressive Loading (12 tutors per batch)
            const grid = document.getElementById('tutorsGrid');
            const loader = document.getElementById('tutorsScrollLoader');
            const spinner = document.getElementById('tutorsSpinner');
            const loadMoreBtn = document.getElementById('tutorsLoadMoreBtn');
            const scrollContainer = document.querySelector('.main-content');
            let nextPageUrl = loader?.dataset.nextPage || '';
            let isLoadingBatch = false;
            let scrollSentinelObserver = null;

            const setLoadingState = (loading, errorMessage = null) => {
                isLoadingBatch = loading;
                if (spinner) {
                    spinner.style.display = loading ? 'inline-flex' : 'none';
                }
                if (loadMoreBtn) {
                    loadMoreBtn.style.display = loading ? 'none' : (nextPageUrl ? 'inline-flex' : 'none');
                    loadMoreBtn.textContent = errorMessage || 'Load More Tutors';
                }
            };

            const loadNextTutorsBatch = async () => {
                if (isLoadingBatch || !nextPageUrl || !grid) return;
                setLoadingState(true);

                try {
                    const response = await fetch(nextPageUrl, {
                        headers: {
                            'X-Requested-With': 'XMLHttpRequest',
                            'Accept': 'application/json',
                        },
                    });

                    if (!response.ok) {
                        throw new Error(`HTTP ${response.status}`);
                    }

                    const data = await response.json();
                    if (data.html) {
                        const existingUrls = new Set(
                            Array.from(grid.querySelectorAll('.tutor-card')).map((el) => el.getAttribute('href'))
                        );
                        const tpl = document.createElement('template');
                        tpl.innerHTML = data.html.trim();

                        Array.from(tpl.content.children).forEach((node) => {
                            if (node.classList.contains('tutor-card') && !existingUrls.has(node.getAttribute('href'))) {
                                grid.appendChild(node);
                                bindCardEvents(node);
                            }
                        });
                    }

                    nextPageUrl = data.has_more && data.next_page_url ? data.next_page_url : '';
                    if (loader) {
                        loader.dataset.nextPage = nextPageUrl;
                        if (!nextPageUrl) {
                            loader.style.display = 'none';
                            if (scrollSentinelObserver) {
                                scrollSentinelObserver.disconnect();
                            }
                        }
                    }

                    setLoadingState(false);
                } catch (err) {
                    setLoadingState(false, 'Unable to load more tutors. Tap to retry');
                }
            };

            if (loader && nextPageUrl) {
                if (loadMoreBtn) {
                    loadMoreBtn.addEventListener('click', loadNextTutorsBatch);
                }

                if ('IntersectionObserver' in window) {
                    scrollSentinelObserver = new IntersectionObserver((entries) => {
                        if (entries.some((entry) => entry.isIntersecting)) {
                            loadNextTutorsBatch();
                        }
                    }, {
                        root: scrollContainer || null,
                        rootMargin: '250px 0px',
                        threshold: 0.01,
                    });

                    scrollSentinelObserver.observe(loader);
                }
            }
        });
    </script>
@endsection
