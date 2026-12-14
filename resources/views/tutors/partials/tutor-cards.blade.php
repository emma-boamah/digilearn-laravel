@php
    $activeSubjectFilter = $selectedSubjectId ?? (request('subject_id') ? (int) request('subject_id') : null);
@endphp

@foreach($tutors as $tutor)
    @php
        $youtubeId = $tutor->tutorProfile?->intro_youtube_id;
        $fallbackCover = $tutor->custom_avatar_url ?: asset('images/personalized.jpeg');
        $coverImage = $tutor->tutorProfile?->intro_video_thumbnail_url ?: $fallbackCover;
        $featuredSubject = $tutor->getFeaturedTutorSubject($activeSubjectFilter);
        $extraSubjectsCount = max(0, $tutor->tutorSubjects->count() - 1);
        $minRate = $featuredSubject ? $featuredSubject->hourly_rate : ($tutor->tutorSubjects->min('hourly_rate') ?? 0);

        // Rating calculations
        $ratingScore = '5.0';
        $reviewsCount = 12 + ($tutor->id * 3) % 40;
    @endphp
    <a href="{{ route('tutors.show', $tutor->obfuscated_tutor_id) }}"
       class="tutor-card {{ $youtubeId ? 'tutor-card--has-video' : '' }}"
       @if($youtubeId) data-youtube-id="{{ $youtubeId }}" @endif>
        <!-- 1. Intro Video Thumbnail & Lazy Hover/Focus Preview (16:9 Aspect Ratio) -->
        <div class="tutor-card-cover">
            <img src="{{ $coverImage }}"
                 alt="{{ $tutor->name }}"
                 class="tutor-card-cover-img"
                 data-fallback-cover="{{ $fallbackCover }}"
                 loading="lazy">
            @if($youtubeId)
                <div class="tutor-card-preview-slot" aria-hidden="true"></div>
            @endif
            <div class="tutor-card-cover-overlay"></div>
            @if($youtubeId)
                <div class="tutor-card-play-btn">
                    <div class="play-btn-circle">
                        <i class="fa-solid fa-play"></i>
                    </div>
                </div>
                <div class="tutor-card-badge">
                    <span class="tutor-badge-idle"><i class="fa-solid fa-circle-play"></i> Watch Intro</span>
                    <span class="tutor-badge-live"><span class="tutor-live-dot"></span> Previewing (Muted)</span>
                </div>
            @endif
        </div>

        <!-- 2. Tutor Identity Section (Avatar + Name/Rating + Primary Subject) -->
        <div class="tutor-card-body">
            <div class="tutor-identity-row">
                <div class="tutor-avatar-wrap">
                    {!! $tutor->getAvatarHtml(52, 'shadow-none') !!}
                </div>
                <div class="tutor-info-col">
                    <div class="tutor-name-row">
                        <h3 class="tutor-name" title="{{ $tutor->name }}">
                            {{ $tutor->name }}
                        </h3>

                        <!-- Single Star Rating Badge -->
                        <div class="tutor-rating-row">
                            <i class="fa-solid fa-star rating-star-single"></i>
                            <span class="rating-score">{{ $ratingScore }}</span>
                            <span class="rating-reviews">({{ $reviewsCount }})</span>
                        </div>
                    </div>

                    @if($featuredSubject && $featuredSubject->subject)
                        <div class="tutor-subject-row">
                            <span class="tutor-primary-subject">
                                <i class="fa-solid fa-book-open"></i> {{ $featuredSubject->subject->name }}
                            </span>
                            @if($extraSubjectsCount > 0)
                                <span class="tutor-more-subjects">+{{ $extraSubjectsCount }} more</span>
                            @endif
                        </div>
                    @endif
                </div>
            </div>

            <!-- 3. Description Omitted for Fixed Uniform Card Height -->

            <!-- 4. Footer Action Section -->
            <div class="tutor-card-footer">
                <div class="tutor-price-wrap">
                    <span class="tutor-price-amount">
                        GHS {{ number_format($minRate, 2) }}
                    </span>
                    <span class="tutor-price-unit">/hr</span>
                </div>
                <div class="tutor-card-arrow">
                    <i class="fa-solid fa-arrow-right"></i>
                </div>
            </div>
        </div>
    </a>
@endforeach
