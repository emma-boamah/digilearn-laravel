@extends('layouts.dashboard-components')

@section('title', (isset($course) && is_object($course) ? $course->title : (isset($lesson) ? (is_object($lesson) ? ($lesson->title ?? 'Lesson') : ($lesson['title'] ?? 'Lesson')) : 'Lesson')) . ' - ' . config('app.name', 'ShoutOutGh'))

@section('head')
<script nonce="{{ request()->attributes->get('csp_nonce') }}">
    (function () {
        const savedTheme = localStorage.getItem('theme') || 'light';
        document.documentElement.setAttribute('data-theme', savedTheme);
    })();
</script>
<!-- Quill.js Rich Text Editor (Using multiple CDN fallbacks) -->
<link href="https://cdn.quilljs.com/1.3.7/quill.snow.css" rel="stylesheet">
<link href="https://cdnjs.cloudflare.com/ajax/libs/quill/1.3.7/quill.snow.css" rel="stylesheet">
<script nonce="{{ request()->attributes->get('csp_nonce') }}" src="https://cdn.quilljs.com/1.3.7/quill.min.js"></script>
<script nonce="{{ request()->attributes->get('csp_nonce') }}">
    // Fallback if primary CDN fails
    if (typeof Quill === 'undefined') {
        console.log('Loading Quill fallback from Cloudflare');
        const script = document.createElement('script');
        script.src = 'https://cdnjs.cloudflare.com/ajax/libs/quill/1.3.7/quill.min.js';
        script.onload = () => console.log('Quill fallback loaded successfully');
        script.onerror = () => console.error('All Quill CDNs failed');
        document.head.appendChild(script);
    }
</script>

<!-- Emoji Picker Element -->
<script nonce="{{ request()->attributes->get('csp_nonce') }}" type="module" src="https://cdn.jsdelivr.net/npm/emoji-picker-element@1.21.3/index.js"></script>

<!-- Additional Libraries for Enhanced Functionality -->
<script nonce="{{ request()->attributes->get('csp_nonce') }}"
    src="https://cdnjs.cloudflare.com/ajax/libs/html2canvas/1.4.1/html2canvas.min.js"></script>
<script nonce="{{ request()->attributes->get('csp_nonce') }}"
    src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>

<!-- Vimeo Player API for hover-to-play functionality -->
<script nonce="{{ request()->attributes->get('csp_nonce') }}" src="https://player.vimeo.com/api/player.js"></script>

<!-- YouTube IFrame Player API -->
<script nonce="{{ request()->attributes->get('csp_nonce') }}" src="https://www.youtube.com/iframe_api"></script>

<!-- Mux Player for Mux video playback -->
<script nonce="{{ request()->attributes->get('csp_nonce') }}" src="https://unpkg.com/@mux/mux-player"></script>

<!-- Video Facade Manager for optimized video loading -->
@vite('resources/js/video-facade.js')

<script nonce="{{ request()->attributes->get('csp_nonce') }}">
    // Handle image loading errors for CSP compliance (replaces inline onerror handlers)
    document.addEventListener('error', function (e) {
        if (e.target && e.target.tagName && e.target.tagName.toLowerCase() === 'img') {
            var fallback = e.target.getAttribute('data-fallback');
            if (fallback && e.target.src !== fallback) {
                e.target.src = fallback;
                e.target.removeAttribute('data-fallback'); // Prevent infinite loop if fallback fails
            }
        }
    }, true);

    // Initialize video facade with auto-play enabled for YouTube-like behavior
    document.addEventListener('DOMContentLoaded', function () {
        if (typeof VideoFacadeManager !== 'undefined') {
            window.videoFacadeManager = new VideoFacadeManager({ autoPlay: true });
        }
    });
</script>
@endsection

@section('content')
<style nonce="{{ request()->attributes->get('csp_nonce') }}">
    /* Enhanced sticky video styles with scroll-triggered transitions */
    .sticky-video-section {
        position: relative;
        transition: all 0.4s cubic-bezier(0.4, 0, 0.2, 1);
    }

    /* Hide close button by default, only show in compact mobile view */
    .close-sticky-video-btn {
        display: none;
    }

    /* Video Player Overlay Controls (Fullscreen & Theater Mode) */
    .video-overlay-controls {
        position: absolute;
        top: 1rem;
        right: 1rem;
        z-index: 50;
        display: flex;
        align-items: center;
        gap: 0.5rem;
        opacity: 0;
        pointer-events: none;
        transition: opacity 0.25s ease, transform 0.2s ease;
    }

    .video-container:hover .video-overlay-controls,
    .video-container:focus-within .video-overlay-controls,
    .video-overlay-controls.visible {
        opacity: 1;
        pointer-events: auto;
    }

    .video-control-btn {
        background: rgba(0, 0, 0, 0.6);
        border: 1px solid rgba(255, 255, 255, 0.2);
        color: white;
        padding: 0.5rem;
        border-radius: 0.5rem;
        cursor: pointer;
        backdrop-filter: blur(6px);
        transition: all 0.2s ease;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        touch-action: manipulation;
        -webkit-tap-highlight-color: transparent;
    }

    .video-control-btn:hover {
        background: rgba(0, 0, 0, 0.85);
        border-color: rgba(255, 255, 255, 0.4);
        transform: scale(1.08);
    }

    .video-control-btn svg {
        width: 20px;
        height: 20px;
    }

    @media (max-width: 768px) {
        /* Hide theater mode toggle on mobile - YouTube standard UX */
        #theaterModeToggle {
            display: none !important;
        }

        .video-overlay-controls {
            top: 0.75rem;
            right: 0.75rem;
        }

        /* 44x44px minimum touch target on mobile */
        .video-control-btn {
            min-width: 44px;
            min-height: 44px;
            padding: 0.625rem;
        }
    }

    /* True Fullscreen styles for Video Container */
    .video-container:fullscreen,
    .video-container:-webkit-full-screen,
    .video-container:-moz-full-screen,
    .video-container:-ms-fullscreen {
        width: 100vw !important;
        height: 100vh !important;
        max-width: 100vw !important;
        max-height: 100vh !important;
        border-radius: 0 !important;
        aspect-ratio: auto !important;
        background-color: #000 !important;
        box-shadow: none !important;
        display: flex !important;
        align-items: center !important;
        justify-content: center !important;
        z-index: 2147483647 !important;
    }

    /* CSS Viewport Fallback Fullscreen (for iOS Safari, iPhones, & unsupported browsers) */
    .video-container.is-fullscreen {
        position: fixed !important;
        top: 0 !important;
        left: 0 !important;
        right: 0 !important;
        bottom: 0 !important;
        width: 100vw !important;
        height: 100vh !important;
        height: 100dvh !important;
        max-width: 100vw !important;
        max-height: 100dvh !important;
        margin: 0 !important;
        border-radius: 0 !important;
        aspect-ratio: auto !important;
        background-color: #000 !important;
        box-shadow: none !important;
        display: flex !important;
        align-items: center !important;
        justify-content: center !important;
        z-index: 2147483647 !important;
    }

    body.video-pseudo-fullscreen {
        overflow: hidden !important;
    }

    .video-container:fullscreen #lesson-video-player,
    .video-container:-webkit-full-screen #lesson-video-player,
    .video-container.is-fullscreen #lesson-video-player,
    .video-container:fullscreen .video-preview,
    .video-container:-webkit-full-screen .video-preview,
    .video-container.is-fullscreen .video-preview {
        width: 100% !important;
        height: 100% !important;
        position: absolute !important;
        top: 0 !important;
        left: 0 !important;
        right: 0 !important;
        bottom: 0 !important;
        border-radius: 0 !important;
    }

    .video-container:fullscreen iframe,
    .video-container:-webkit-full-screen iframe,
    .video-container.is-fullscreen iframe,
    .video-container:fullscreen video,
    .video-container:-webkit-full-screen video,
    .video-container.is-fullscreen video {
        width: 100% !important;
        height: 100% !important;
        object-fit: contain !important;
    }

    /* Hide theater mode button & mobile badge while in fullscreen */
    .video-container:fullscreen #theaterModeToggle,
    .video-container:-webkit-full-screen #theaterModeToggle,
    .video-container.is-fullscreen #theaterModeToggle,
    .video-container:fullscreen .lesson-level-badge,
    .video-container:-webkit-full-screen .lesson-level-badge,
    .video-container.is-fullscreen .lesson-level-badge {
        display: none !important;
    }


    .filter-dropdown {
        position: relative;
    }

    .dropdown-button {
        display: flex;
        align-items: center;
        gap: 0.5rem;
        padding: 0.875rem 1.25rem;
        border: 2px solid var(--gray-200);
        border-radius: 0.75rem;
        background-color: var(--white);
        color: var(--gray-700);
        font-size: 0.875rem;
        font-weight: 500;
        cursor: pointer;
        min-width: 120px;
        transition: all 0.2s ease;
    }

    .dropdown-button:hover {
        border-color: var(--gray-300);
        background-color: var(--gray-50);
    }

    .dropdown-chevron {
        width: 16px;
        height: 16px;
        color: var(--gray-500);
    }

    .filter-button {
        padding: 0.875rem 1.5rem;
        border: 2px solid var(--gray-200);
        border-radius: 0.75rem;
        background-color: var(--white);
        color: var(--gray-700);
        font-size: 0.875rem;
        cursor: pointer;
        font-weight: 500;
        transition: all 0.2s ease;
        position: relative;
        text-decoration: none;
    }

    /* Mobile: Compact quiz button */
    @media (max-width: 768px) {
        .filter-button {
            padding: 0.75rem 1rem;
            font-size: 0.75rem;
            flex-shrink: 0;
        }
    }

    .filter-button:hover {
        border-color: var(--primary-red);
        color: var(--primary-red);
    }

    .filter-button.active {
        background-color: var(--primary-red);
        color: var(--white);
        border-color: var(--primary-red);
    }

    /* Enhanced Main Layout - YouTube-like */
    .lesson-page {
        display: grid;
        grid-template-columns: 1fr minmax(300px, 400px);
        gap: 1rem;
        padding: 1rem 1.5rem;
        max-width: 100%;
        margin: 0;
        margin-top: 80px;
        overflow-x: hidden;
        box-sizing: border-box;
    }

    .lesson-page.focus-mode {
        grid-template-columns: 1fr;
    }

    .lesson-page.focus-mode .lesson-sidebar {
        display: none;
    }

    .lesson-page.focus-mode .lesson-main {
        max-width: 1200px;
        margin: 0 auto;
        width: 100%;
    }

    .lesson-main {
        display: flex;
        flex-direction: column;
        gap: 1.5rem;
        min-width: 0;
    }

    .lesson-sidebar {
        display: flex;
        flex-direction: column;
        gap: 1.5rem;
        width: 100%;
        min-width: 0;
        max-width: 400px;
        position: relative;
        z-index: 0;
    }

    /* Prevent unwanted dark backgrounds on hover */
    .lesson-page-content:hover,
    .lesson-page:hover,
    .left-content:hover,
    .lesson-sidebar:hover {
        background-color: transparent !important;
    }

    /* Enhanced Left Content */
    .left-content {
        display: flex;
        flex-direction: column;
        gap: 1.5rem;
        min-width: 0;
        /* Prevents Overflow */
    }

    /* Enhanced Video Container with smooth transitions */
    .video-container {
        position: relative;
        aspect-ratio: 16/9;
        background-color: #000;
        border-radius: 1rem;
        overflow: hidden;
        box-shadow: var(--shadow-lg);
        transition: all 0.4s cubic-bezier(0.4, 0, 0.2, 1);
        width: 100%;
        max-width: 100%;
    }

    .video-container:hover {
        box-shadow: var(--shadow-xl);
    }

    .video-player {
        position: absolute;
        top: 0;
        left: 0;
        width: 100%;
        height: 100%;
        object-fit: cover;
        padding-bottom: 0 !important;
    }

    /* Enhanced Lesson Info Card with smooth transitions */
    .lesson-info-card {
        background-color: var(--white);
        border-radius: 1rem;
        padding: 2rem;
        box-shadow: var(--shadow-sm);
        border: 1px solid var(--gray-200);
        transition: all 0.4s cubic-bezier(0.4, 0, 0.2, 1);
    }

    .lesson-title {
        font-size: 1.75rem;
        font-weight: 700;
        color: var(--gray-900);
        margin-bottom: 0.75rem;
        line-height: 1.3;
        letter-spacing: -0.025em;
        transition: all 0.4s cubic-bezier(0.4, 0, 0.2, 1);
        word-wrap: break-word;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }

    .lesson-meta-actions-row {
        display: flex;
        justify-content: space-between;
        align-items: center;
        flex-wrap: wrap;
        gap: 1rem;
        margin-bottom: 1.5rem;
    }

    .lesson-meta {
        display: flex;
        align-items: center;
        gap: 1rem;
        color: var(--gray-600);
        font-size: 0.875rem;
        flex-wrap: wrap;
        transition: all 0.4s cubic-bezier(0.4, 0, 0.2, 1);
    }

    .lesson-meta-item {
        display: flex;
        align-items: center;
        gap: 0.5rem;
        padding: 0.5rem 1rem;
        background-color: var(--gray-50);
        border-radius: 0.5rem;
        font-weight: 500;
    }

    .lesson-actions {
        display: flex;
        gap: 1rem;
        flex-wrap: wrap;
        transition: all 0.4s cubic-bezier(0.4, 0, 0.2, 1);
    }

    .action-btn-primary {
        display: flex;
        align-items: center;
        gap: 0.75rem;
        padding: 0.875rem 1.5rem;
        background: linear-gradient(135deg, var(--secondary-blue), var(--secondary-blue-hover));
        color: var(--white);
        border: none;
        border-radius: 0.75rem;
        font-size: 0.875rem;
        font-weight: 600;
        cursor: pointer;
        transition: all 0.2s ease;
        box-shadow: var(--shadow-sm);
    }

    .action-btn-primary:hover {
        transform: translateY(-1px);
        box-shadow: var(--shadow-md);
    }

    .action-btn-secondary {
        display: flex;
        align-items: center;
        gap: 0.75rem;
        padding: 0.875rem 1.5rem;
        background-color: var(--white);
        color: var(--gray-700);
        border: 2px solid var(--gray-200);
        border-radius: 0.75rem;
        font-size: 0.875rem;
        font-weight: 600;
        cursor: pointer;
        transition: all 0.2s ease;
    }

    .action-btn-secondary:hover {
        border-color: var(--gray-300);
        background-color: var(--gray-50);
    }

    /* Enhanced Comments Section */
    .comments-mobile-teaser {
        display: none !important;
    }

    .comments-drawer-backdrop {
        display: none !important;
    }

    .drawer-handle-bar {
        display: none !important;
    }

    .drawer-close-btn {
        display: none !important;
    }

    .comments-card {
        background-color: var(--white);
        border-radius: 1rem;
        padding: 1.5rem;
        box-shadow: var(--shadow-sm);
        border: 1px solid var(--gray-200);
    }

    .comments-header {
        display: flex;
        align-items: center;
        justify-content: space-between;
        margin-bottom: 1.5rem;
        flex-wrap: wrap;
        gap: 1rem;
    }

    .comments-header-left {
        display: flex;
        align-items: center;
        gap: 1rem;
    }

    .comments-count {
        font-weight: 700;
        color: var(--gray-900);
        font-size: 1.125rem;
        display: flex;
        align-items: center;
        gap: 0.5rem;
    }

    .comments-dropdown {
        background: none;
        border: none;
        cursor: pointer;
        color: var(--gray-600);
        padding: 0.25rem;
    }

    .comments-dropdown .dropdown-icon {
        transition: transform 0.3s ease;
    }

    .comments-dropdown.open .dropdown-icon {
        transform: rotate(180deg);
    }

    .header-actions {
        display: flex;
        gap: 0.75rem;
    }

    .header-action-btn {
        display: flex;
        align-items: center;
        gap: 0.5rem;
        padding: 0.5rem 1rem;
        border-radius: 0.375rem;
        font-size: 0.875rem;
        font-weight: 600;
        cursor: pointer;
        transition: all 0.2s ease;
    }

    .save-header-btn {
        background-color: var(--primary-red);
        color: var(--white);
        border: none;
    }

    .save-header-btn:hover {
        background-color: var(--primary-red-hover);
    }

    .share-header-btn {
        background-color: var(--primary-red);
        color: var(--white);
        border: none;
    }

    .share-header-btn:hover {
        background-color: var(--primary-red-hover);
    }

    .emoji-trigger-btn {
        background: none;
        border: none;
        font-size: 1.25rem;
        cursor: pointer;
        padding: 0.5rem;
        transition: transform 0.2s ease;
        display: flex;
        align-items: center;
        justify-content: center;
        color: var(--gray-500);
        margin-top: 2px;
    }

    .emoji-trigger-btn:hover {
        transform: scale(1.1);
        color: var(--gray-700);
    }

    .emoji-picker-wrapper {
        position: absolute;
        z-index: 1000;
        display: none;
        box-shadow: 0 10px 40px rgba(0, 0, 0, 0.15), 0 0 0 1px rgba(0,0,0,0.05);
        border-radius: 12px;
        overflow: hidden;
        animation: scaleIn 0.2s cubic-bezier(0.175, 0.885, 0.32, 1.275);
        transform-origin: top right;
    }

    /* Upward-opening pickers (reply forms) need bottom-right origin */
    .emoji-picker-wrapper[style*="bottom"] {
        transform-origin: bottom right;
    }

    @keyframes scaleIn {
        from { opacity: 0; transform: scale(0.95); }
        to { opacity: 1; transform: scale(1); }
    }

    /* Premium Emoji Picker Styles via CSS Variables */
    emoji-picker {
        --background: #ffffff;
        --border-color: transparent;
        --border-size: 0;
        --indicator-color: var(--primary-red);
        --indicator-height: 3px;
        --button-hover-background: var(--gray-50);
        --button-active-background: var(--gray-100);
        --input-border-radius: 20px;
        --input-border-color: var(--gray-200);
        --input-font-color: var(--gray-800);
        --input-placeholder-color: var(--gray-500);
        --category-font-color: var(--gray-600);
        --search-icon-color: var(--gray-400);
        --outline-color: var(--primary-red);
        --emoji-size: 1.5rem;
        --emoji-padding: 0.4rem;
        font-family: 'Inter', system-ui, sans-serif;
        height: 400px;
        width: 320px;
    }
    
    [data-theme="dark"] emoji-picker {
        --background: #1e1e24;
        --button-hover-background: #2a2a32;
        --button-active-background: #353540;
        --input-border-color: #353540;
        --input-font-color: #e5e5e5;
        --input-placeholder-color: #9ca3af;
        --category-font-color: #9ca3af;
        --search-icon-color: #9ca3af;
    }

    .emoji-picker-wrapper.active {
        display: block;
    }

    .comment-input-container {
        display: flex;
        gap: 1rem;
        margin-bottom: 2rem;
        align-items: flex-start;
        position: relative;
    }

    .comment-avatar {
        width: 40px;
        height: 40px;
        border-radius: 50%;
        background: linear-gradient(135deg, var(--secondary-blue), var(--primary-red));
        display: flex;
        align-items: center;
        justify-content: center;
        color: var(--white);
        font-weight: 600;
        flex-shrink: 0;
        font-size: 0.875rem;
        box-shadow: var(--shadow-sm);
        overflow: hidden;
    }

    .comment-avatar img {
        width: 100%;
        height: 100%;
        object-fit: cover;
    }

    .comment-input {
        flex: 1;
        padding: 0.75rem 1rem;
        border: 1px solid var(--gray-300);
        border-radius: 0.5rem;
        font-size: 0.875rem;
        resize: none;
        min-height: 40px;
        font-family: inherit;
        transition: all 0.2s ease;
        background-color: var(--gray-50);
        color: var(--gray-500);
    }

    .comment-input:focus {
        outline: none;
        border-color: var(--secondary-blue);
        background-color: var(--white);
        color: var(--gray-900);
    }

    .comment-submit-btn {
        display: none;
        background: none;
        border: none;
        color: var(--secondary-blue);
        cursor: pointer;
        padding: 0.5rem;
        margin-top: 2px;
        transition: all 0.2s ease;
        flex-shrink: 0;
        align-self: flex-start;
    }

    .comment-submit-btn:hover {
        color: var(--secondary-blue-hover);
        transform: scale(1.1);
    }

    .comment-submit-btn .loading-spinner {
        width: 16px;
        height: 16px;
        border-width: 2px;
    }

    /* Comments List - Updated */
    .comment {
        display: flex;
        gap: 1rem;
        margin-bottom: 1.5rem;
        padding: 0;
        background-color: transparent;
        border: none;
        border-radius: 0;
    }

    .comment-content {
        flex: 1;
        min-width: 0;
        overflow: visible;
        /* Prevents Overflow on text, but allows popups */
    }

    .comment-header {
        display: flex;
        align-items: center;
        gap: 1rem;
        margin-bottom: 0.5rem;
        flex-wrap: wrap;
    }

    .comment-author {
        font-weight: 600;
        color: var(--gray-900);
        font-size: 0.875rem;
    }

    .comment-time {
        color: var(--gray-500);
        font-size: 0.75rem;
        font-weight: 500;
    }

    .comment-text {
        color: var(--gray-700);
        font-size: 0.875rem;
        line-height: 1.5;
        margin-bottom: 0.75rem;
        word-wrap: break-word;
    }

    .comment-actions {
        display: flex;
        align-items: center;
        gap: 1rem;
        flex-wrap: wrap;
    }

    .comment-action {
        display: flex;
        align-items: center;
        gap: 0.25rem;
        color: var(--gray-500);
        font-size: 0.75rem;
        font-weight: 500;
        cursor: pointer;
        background: none;
        border: none;
        padding: 0.25rem 0;
        transition: all 0.2s ease;
    }

    .comment-action:hover {
        color: var(--gray-700);
    }

    .comment-like-count {
        margin-left: 0.25rem;
    }

    .comment-action.active {
        color: var(--secondary-blue);
        font-weight: 600;
    }

    .comment-action.active i {
        color: var(--secondary-blue);
    }

    /* Hide dislike counts from users */
    .comment-dislike-count {
        display: none;
    }

    /* Comment replies thread */
    .comment-replies {
        margin-top: 1rem;
        margin-left: 0.5rem;
        padding-left: 1rem;
        border-left: 2px solid var(--gray-200);
    }

    [data-theme="dark"] .comment-replies {
        border-left-color: #374151;
    }

    .comment-replies .comment {
        margin-bottom: 1rem;
    }

    .comment-replies .comment:last-child {
        margin-bottom: 0;
    }

    /* Replies toggle button (YouTube-style) */
    .replies-toggle-btn {
        display: inline-flex;
        align-items: center;
        gap: 0.5rem;
        background: none;
        border: none;
        color: var(--secondary-blue);
        font-size: 0.8125rem;
        font-weight: 600;
        cursor: pointer;
        padding: 6px 0;
        margin-top: 0.5rem;
        transition: opacity 0.15s ease;
    }

    .replies-toggle-btn:hover {
        opacity: 0.8;
    }

    .replies-toggle-btn svg {
        transition: transform 0.2s ease;
    }

    .replies-toggle-btn.expanded svg {
        transform: rotate(180deg);
    }

    .comment-replies.collapsed {
        display: none;
    }

    /* Inline reply input (YouTube-style) */
    .inline-reply-container {
        display: flex;
        align-items: center;
        gap: 0.75rem;
        margin-top: 0.75rem;
        padding-top: 0.75rem;
        border-top: 1px solid var(--gray-200);
        animation: fadeSlideIn 0.2s ease;
        position: relative;
        overflow: visible;
        flex-wrap: wrap;
    }

    [data-theme="dark"] .inline-reply-container {
        border-top-color: #374151;
    }

    @keyframes fadeSlideIn {
        from {
            opacity: 0;
            transform: translateY(-4px);
        }
        to {
            opacity: 1;
            transform: translateY(0);
        }
    }

    .inline-reply-container .comment-avatar {
        width: 28px;
        height: 28px;
        min-width: 28px;
        font-size: 0.65rem;
    }

    .inline-reply-input {
        flex: 1;
        border: none;
        border-bottom: 1px solid var(--gray-300);
        background: transparent;
        color: var(--gray-900);
        font-size: 0.8125rem;
        padding: 6px 0;
        outline: none;
        transition: border-color 0.2s ease;
    }

    .inline-reply-input:focus {
        border-bottom-color: var(--secondary-blue);
    }

    .inline-reply-input::placeholder {
        color: var(--gray-400);
    }

    [data-theme="dark"] .inline-reply-input {
        color: #e5e7eb;
        border-bottom-color: #4b5563;
    }

    [data-theme="dark"] .inline-reply-input:focus {
        border-bottom-color: var(--secondary-blue);
    }

    .inline-reply-actions {
        display: flex;
        align-items: center;
        gap: 0.5rem;
        position: relative;
        z-index: 1002;
    }

    .inline-reply-cancel {
        background: #f1f5f9;
        border: 1px solid #e2e8f0;
        color: #475569;
        font-size: 0.8125rem;
        font-weight: 600;
        cursor: pointer;
        padding: 5px 14px;
        border-radius: 9999px;
        transition: all 0.15s ease;
        touch-action: manipulation;
        -webkit-tap-highlight-color: transparent;
        position: relative;
        z-index: 1003;
    }

    .inline-reply-cancel:hover,
    .inline-reply-cancel:active {
        background: #e2e8f0;
        color: #0f172a;
    }

    [data-theme="dark"] .inline-reply-cancel {
        background: #1e293b;
        border-color: #334155;
        color: #94a3b8;
    }

    [data-theme="dark"] .inline-reply-cancel:hover,
    [data-theme="dark"] .inline-reply-cancel:active {
        background: #334155;
        color: #f1f5f9;
    }

    .inline-reply-submit {
        background: var(--secondary-blue, #2563eb);
        color: white;
        border: none;
        font-size: 0.8125rem;
        font-weight: 600;
        padding: 5px 16px;
        border-radius: 9999px;
        cursor: pointer;
        transition: all 0.15s ease;
        opacity: 0.45;
        pointer-events: none;
        touch-action: manipulation;
        -webkit-tap-highlight-color: transparent;
        position: relative;
        z-index: 1003;
        box-shadow: 0 1px 3px rgba(37, 99, 235, 0.25);
    }

    .inline-reply-submit.active {
        opacity: 1;
        pointer-events: auto;
    }

    .inline-reply-submit:hover {
        background: var(--secondary-blue-hover, #1d4ed8);
        box-shadow: 0 2px 6px rgba(37, 99, 235, 0.35);
    }

    /* Comment edit button */
    .comment-edit-btn {
        display: inline-flex;
        align-items: center;
        gap: 0.25rem;
        color: var(--gray-400);
        font-size: 0.7rem;
        font-weight: 500;
        cursor: pointer;
        background: none;
        border: none;
        padding: 0.25rem 0;
        transition: color 0.15s ease;
    }

    .comment-edit-btn:hover {
        color: var(--gray-600);
    }

    .comment-edit-btn i {
        font-size: 0.65rem;
    }

    /* (edited) badge */
    .comment-edited-badge {
        font-size: 0.7rem;
        color: var(--gray-400);
        font-weight: 400;
        font-style: italic;
    }

    /* Inline edit container */
    .inline-edit-container {
        margin-top: 0.5rem;
        margin-bottom: 0.5rem;
        animation: fadeSlideIn 0.2s ease;
        position: relative;
    }

    .inline-edit-box {
        display: flex;
        flex-direction: column;
        gap: 0.5rem;
        padding: 0.75rem 0.875rem;
        background: #f8fafc;
        border: 1.5px solid #cbd5e1;
        border-radius: 12px;
        transition: border-color 0.2s ease, box-shadow 0.2s ease, background-color 0.2s ease;
    }

    .inline-edit-box:focus-within {
        background: #ffffff;
        border-color: var(--secondary-blue, #2563eb);
        box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.12);
    }

    .inline-edit-input {
        width: 100%;
        border: none;
        background: transparent;
        color: var(--gray-900, #0f172a);
        font-size: 0.9375rem;
        font-family: inherit;
        padding: 0.25rem 0 0.5rem 0;
        outline: none;
        line-height: 1.5;
        border-bottom: 1px solid #e2e8f0;
        transition: border-color 0.2s ease;
        box-sizing: border-box;
    }

    .inline-edit-input:focus {
        border-bottom-color: var(--secondary-blue, #2563eb);
    }

    [data-theme="dark"] .inline-edit-box {
        background: #111318;
        border-color: #2e3340;
    }

    [data-theme="dark"] .inline-edit-box:focus-within {
        background: #16181f;
        border-color: var(--secondary-blue, #2563eb);
        box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.25);
    }

    [data-theme="dark"] .inline-edit-input {
        color: #f1f5f9;
        border-bottom-color: #2e3340;
    }

    [data-theme="dark"] .inline-edit-input:focus {
        border-bottom-color: var(--secondary-blue, #2563eb);
    }

    .inline-edit-footer {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 0.5rem;
        position: relative;
    }

    .inline-edit-footer-left {
        position: relative;
        display: flex;
        align-items: center;
    }

    .inline-edit-footer-left .inline-emoji-btn {
        background: transparent;
        border: none;
        color: #64748b;
        cursor: pointer;
        padding: 4px;
        border-radius: 6px;
        display: flex;
        align-items: center;
        justify-content: center;
        transition: color 0.15s ease, background 0.15s ease;
    }

    .inline-edit-footer-left .inline-emoji-btn:hover {
        color: #0f172a;
        background: rgba(0, 0, 0, 0.05);
    }

    [data-theme="dark"] .inline-edit-footer-left .inline-emoji-btn {
        color: #94a3b8;
    }

    [data-theme="dark"] .inline-edit-footer-left .inline-emoji-btn:hover {
        color: #f8fafc;
        background: rgba(255, 255, 255, 0.08);
    }

    .inline-edit-actions {
        display: flex;
        justify-content: flex-end;
        align-items: center;
        gap: 0.5rem;
        position: relative;
        z-index: 1002;
    }

    .inline-edit-cancel {
        background: #f1f5f9;
        border: 1px solid #e2e8f0;
        color: #475569;
        font-size: 0.8125rem;
        font-weight: 600;
        cursor: pointer;
        padding: 5px 14px;
        border-radius: 9999px;
        transition: all 0.15s ease;
        touch-action: manipulation;
        -webkit-tap-highlight-color: transparent;
        position: relative;
        z-index: 1003;
    }

    .inline-edit-cancel:hover,
    .inline-edit-cancel:active {
        background: #e2e8f0;
        color: #0f172a;
    }

    [data-theme="dark"] .inline-edit-cancel {
        background: #1e293b;
        border-color: #334155;
        color: #94a3b8;
    }

    [data-theme="dark"] .inline-edit-cancel:hover,
    [data-theme="dark"] .inline-edit-cancel:active {
        background: #334155;
        color: #f1f5f9;
    }

    .inline-edit-save {
        background: var(--secondary-blue, #2563eb);
        color: white;
        border: none;
        font-size: 0.8125rem;
        font-weight: 600;
        padding: 5px 16px;
        border-radius: 9999px;
        cursor: pointer;
        transition: all 0.15s ease;
        touch-action: manipulation;
        -webkit-tap-highlight-color: transparent;
        position: relative;
        z-index: 1003;
        box-shadow: 0 1px 3px rgba(37, 99, 235, 0.25);
    }

    .inline-edit-save:hover,
    .inline-edit-save:active {
        background: var(--secondary-blue-hover, #1d4ed8);
        box-shadow: 0 2px 6px rgba(37, 99, 235, 0.35);
    }

    .inline-edit-save:disabled {
        opacity: 0.45;
        cursor: not-allowed;
        pointer-events: none;
        box-shadow: none;
    }

    /* Enhanced Right Sidebar */
    .right-sidebar {
        display: flex;
        flex-direction: column;
        gap: 1.5rem;
        width: 100%;
        min-width: 0;
        /* changed from 300px to prevent overflow */
        max-width: 400px;
    }

    /* Enhanced Action Buttons - Updated to match screenshot */
    .action-buttons-grid {
        display: grid;
        grid-template-columns: repeat(3, 1fr);
        gap: 0.75rem;
        margin-bottom: 1.5rem;
    }

    .action-btn {
        display: flex;
        align-items: center;
        justify-content: center;
        gap: 0.5rem;
        padding: 1rem 1.5rem;
        border: 1px solid var(--secondary-blue);
        color: var(--gray-900);
        border-radius: 0.5rem;
        font-size: 0.875rem;
        font-weight: 600;
        cursor: pointer;
        transition: all 0.2s ease;
        box-shadow: var(--shadow-sm);
        min-width: 0;
        /* Prevents overflow */
        text-decoration: none;
    }

    .action-btn:hover {
        border-color: var(--secondary-blue-hover);
        transform: translateY(-1px);
        box-shadow: var(--shadow-md);
    }

    .action-btn svg {
        width: 18px;
        height: 18px;
        flex-shrink: 0;
    }

    /* Document availability indicator */
    .document-indicator {
        position: absolute;
        top: -4px;
        right: -4px;
        width: 16px;
        height: 16px;
        background-color: #10b981;
        border-radius: 50%;
        display: flex;
        align-items: center;
        justify-content: center;
        color: white;
        font-size: 10px;
        font-weight: bold;
        box-shadow: 0 2px 4px rgba(0, 0, 0, 0.2);
    }

    .action-btn {
        position: relative;
    }

    /* Enhanced Notes Section - Updated to match screenshot */
    .notes-section {
        background-color: var(--gray-100);
        border-radius: 1rem;
        padding: 3rem 2rem;
        text-align: center;
        margin-bottom: 1.5rem;
    }

    .existing-note {
        margin-bottom: 1.5rem;
        padding: 1rem;
        background-color: var(--white);
        border-radius: 0.5rem;
        box-shadow: var(--shadow-sm);
        border: 1px solid var(--gray-200);
    }

    .existing-note h4 {
        font-size: 1.125rem;
        font-weight: 600;
        color: var(--gray-900);
        margin-bottom: 0.5rem;
    }

    .existing-note p {
        font-size: 0.875rem;
        color: var(--gray-600);
        margin: 0;
    }

    .add-notes-btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 0.5rem;
        padding: 0.75rem 1.5rem;
        background-color: var(--secondary-blue);
        color: var(--white);
        border: 2px solid var(--secondary-blue);
        border-radius: 0.5rem;
        font-size: 0.875rem;
        font-weight: 600;
        cursor: pointer;
        transition: all 0.2s ease;
        box-shadow: var(--shadow-sm);
    }

    .add-notes-btn:hover {
        background-color: var(--secondary-blue-hover);
        transform: translateY(-1px);
        box-shadow: var(--shadow-md);
    }

    .add-notes-btn svg {
        width: 16px;
        height: 16px;
    }

    /* Active state for notes button */
    .add-notes-btn.active {
        background-color: var(--primary-red);
        border-color: var(--primary-red);
        color: var(--white);
    }

    .add-notes-btn.active:hover {
        background-color: var(--primary-red-hover);
        border-color: var(--primary-red-hover);
    }

    /* Transition for button state changes */
    .add-notes-btn {
        transition: all 0.3s ease;
    }

    /* Enhanced Rich Text Editor - Modern Implementation */
    .notes-editor-section {
        background-color: var(--white);
        border: 3px solid var(--gray-200);
        border-radius: 0.75rem;
        overflow: hidden;
        margin-bottom: 1.5rem;
        box-shadow: var(--shadow-lg);
        display: block !important;
        visibility: visible !important;
        opacity: 1 !important;
        position: relative;
        z-index: 1;
    }

    .notes-editor-section.hidden {
        display: none !important;
    }

    .notes-editor-container {
        display: flex;
        flex-direction: column;
        min-height: 500px;
    }

    .notes-editor-header {
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: space-between;
        padding: 1rem 1.25rem;
        background-color: var(--gray-50);
        border-bottom: 1px solid var(--gray-200);
    }

    .notes-header-content {
        display: flex;
        flex-direction: column;
        align-items: center;
        width: 100%;
    }

    .notes-character-count {
        font-size: 0.75rem;
        color: var(--gray-500);
        margin-top: 0.5rem;
        font-weight: 500;
    }

    .notes-character-count.warning {
        color: #f59e0b;
    }

    .notes-character-count.error {
        color: #ef4444;
    }

    .notes-title-input {
        flex: 1;
        width: 100%;
        padding: 0.75rem 1rem;
        border: 2px solid var(--gray-200);
        border-radius: 0.5rem;
        font-size: 1rem;
        font-weight: 600;
        background-color: var(--white);
        color: var(--gray-900);
        transition: all 0.2s ease;
    }

    .notes-title-input:focus {
        outline: none;
        border-color: var(--secondary-blue);
        box-shadow: 0 0 0 3px rgba(38, 119, 184, 0.1);
    }

    .notes-title-input::placeholder {
        color: var(--gray-500);
        font-weight: 500;
    }

    .notes-editor-actions {
        display: flex;
        gap: 0.5rem;
        justify-content: center;
        flex-wrap: wrap;
        margin-top: 1rem;
        width: 100%;
    }

    .update-mode-selector {
        display: flex;
        align-items: center;
        gap: 0.75rem;
        margin-bottom: 1rem;
        padding: 0.75rem 1rem;
        background-color: var(--gray-50);
        border-radius: 0.5rem;
        border: 1px solid var(--gray-200);
    }

    .update-mode-selector label {
        display: flex;
        align-items: center;
        gap: 0.5rem;
        font-size: 0.875rem;
        font-weight: 500;
        color: var(--gray-700);
        cursor: pointer;
    }

    .update-mode-selector input[type="radio"] {
        width: 16px;
        height: 16px;
        accent-color: var(--secondary-blue);
    }

    .notes-action-btn {
        display: flex;
        align-items: center;
        gap: 0.5rem;
        padding: 0.75rem 1rem;
        border: 2px solid var(--gray-300);
        border-radius: 0.5rem;
        background-color: var(--white);
        color: var(--gray-700);
        font-size: 0.875rem;
        font-weight: 600;
        cursor: pointer;
        transition: all 0.2s ease;
        margin-top: 1rem;
    }

    .notes-action-btn:hover {
        background-color: var(--gray-50);
        border-color: var(--gray-400);
    }

    .notes-action-btn.save {
        color: var(--gray-400);
        border-color: var(--secondary-blue);
    }

    .notes-action-btn.save:hover {
        background-color: var(--gray-200);
        color: var(--secondary-blue);
    }

    .notes-action-btn.delete {
        color: var(--gray-400);
        border-color: var(--primary-red);
    }

    .notes-action-btn.delete:hover {
        background-color: var(--gray-200);
        color: var(--primary-red);
    }

    .notes-action-btn.export {
        color: var(--gray-400);
        border-color: #10b981;
    }

    .notes-action-btn.export:hover {
        background-color: var(--gray-200);
        color: #10b981;
    }

    .notes-action-btn svg {
        width: 16px;
        height: 16px;
    }

    /* Quill Editor Customization */
    .notes-editor-main {
        flex: 1;
        display: flex;
        flex-direction: column;
        position: relative;
    }

    #notesQuillEditor {
        flex: 1;
        min-height: 400px;
        display: block !important;
        visibility: visible !important;
    }

    /* Ensure Quill elements are visible */
    .ql-toolbar {
        display: block !important;
        visibility: visible !important;
    }

    .ql-container {
        display: block !important;
        visibility: visible !important;
    }

    .ql-editor {
        display: block !important;
        visibility: visible !important;
    }

    /* Consolidated Quill styles */
    .ql-toolbar {
        border: none !important;
        border-bottom: 1px solid var(--gray-200) !important;
        background-color: var(--gray-50) !important;
        padding: 1rem 1.25rem !important;
        display: block !important;
        visibility: visible !important;
        opacity: 1 !important;
    }

    /* Fix Quill Editor Container */
    #notesWrapper {
        background-color: var(--white);
        border: 3px solid var(--gray-200);
        border-radius: 0.75rem;
        overflow: hidden;
        margin-bottom: 1.5rem;
        box-shadow: var(--shadow-lg);
        display: none;
        /* Hidden by default */
    }

    #notesWrapper.active {
        display: block;
    }

    #notes-editor-container {
        min-height: 300px;
        display: flex;
        flex-direction: column;
    }

    /* Ensure Quill toolbar doesn't overlap */
    .ql-toolbar {
        position: relative !important;
        z-index: 100 !important;
        background: var(--white) !important;
        border: 1px solid var(--gray-200) !important;
        border-radius: 0.5rem 0.5rem 0 0 !important;
        padding: 0.5rem !important;
    }

    .ql-container {
        position: relative !important;
        z-index: 50 !important;
        min-height: 250px !important;
        max-height: 400px !important;
        overflow-y: auto !important;
        border: 1px solid var(--gray-200) !important;
        border-top: none !important;
        border-radius: 0 0 0.5rem 0.5rem !important;
    }

    .ql-editor {
        min-height: 250px !important;
    }


    /* Ensure Related Videos Card has proper spacing */
    .related-videos-card {
        margin-top: 1.5rem !important;
        position: relative;
        z-index: 10;
    }

    .ql-container {
        border: none !important;
        font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif !important;
        font-size: 0.9375rem !important;
        min-height: 400px !important;
        background-color: var(--white) !important;
        line-height: 1.6 !important;
        display: block !important;
        visibility: visible !important;
        opacity: 1 !important;
        min-height: 150px;
    }

    .ql-editor {
        padding: 1.5rem !important;
        min-height: 400px !important;
        line-height: 1.7 !important;
        display: block !important;
        visibility: visible !important;
        opacity: 1 !important;
    }

    .ql-editor.ql-blank::before {
        color: var(--gray-500) !important;
        font-style: normal !important;
        left: 1.5rem !important;
        opacity: 1 !important;
    }

    .ql-stroke {
        stroke: var(--gray-600) !important;
    }

    .ql-fill {
        fill: var(--gray-600) !important;
    }

    .ql-picker-label {
        color: var(--gray-700) !important;
    }

    .ql-toolbar button {
        border-radius: 0.375rem !important;
        margin: 0 0.125rem;
        transition: all 0.2s ease !important;
        height: auto;
    }

    .ql-toolbar button:hover {
        background-color: var(--gray-200) !important;
        color: var(--white) !important;
    }

    .ql-toolbar button.ql-active {
        background-color: var(--gray-400) !important;
        color: var(--white) !important;
    }

    .ql-toolbar .ql-picker {
        border-radius: 0.375rem !important;
    }

    .ql-toolbar .ql-picker-label {
        border-radius: 0.375rem !important;
        transition: all 0.2s ease !important;
    }

    .ql-toolbar .ql-picker-label:hover {
        background-color: var(--gray-200) !important;
        color: var(--secondary-blue) !important;
    }

    /* Enhanced Related Videos */
    .related-videos-card {
        background-color: var(--white);
        border-radius: 1rem;
        padding: 1.5rem;
        box-shadow: var(--shadow-sm);
        border: 1px solid var(--gray-200);
    }

    .related-videos-title {
        font-size: 1.125rem;
        font-weight: 700;
        color: var(--gray-900);
        margin-bottom: 1.5rem;
        padding-bottom: 0.75rem;
        border-bottom: 1px solid var(--gray-200);
    }

    .video-item {
        display: flex;
        gap: 1rem;
        padding: 1rem;
        border-radius: 0.75rem;
        cursor: pointer;
        transition: all 0.2s ease;
        text-decoration: none;
        color: inherit;
    }

    .video-item:hover {
        background-color: var(--gray-50);
    }

    .video-item:last-child {
        margin-bottom: 0;
    }

    .video-thumbnail {
        width: 180px;
        height: 104px;
        min-width: 180px;
        aspect-ratio: 16 / 9;
        border-radius: 0.625rem;
        object-fit: cover;
        flex-shrink: 0;
        background-color: var(--gray-200);
        position: relative;
        overflow: hidden;
        z-index: 1;
    }

    .video-thumbnail img {
        width: 100%;
        height: 100%;
        object-fit: cover;
        pointer-events: none;
    }

    .related-video-item .video-preview {
        position: absolute;
        inset: 0;
        width: 100%;
        height: 100%;
        pointer-events: none !important;
        background-color: transparent;
        opacity: 0;
        transition: opacity 0.3s ease;
    }

    .related-video-item.playing .video-preview,
    .related-video-item .video-preview:not(:empty) {
        opacity: 1;
        background-color: #000;
    }

    .related-video-item .video-preview iframe,
    .related-video-item .video-preview video {
        pointer-events: none !important;
    }

    /* Main Lesson Video Player must allow full user interaction */
    .lesson-main-video,
    .lesson-main-video .video-preview,
    .lesson-main-video .video-preview iframe,
    .lesson-main-video .video-preview video,
    .lesson-main-video .csp-facade-player,
    .lesson-main-video .csp-facade-video-cover {
        pointer-events: auto !important;
    }

    .video-info {
        flex: 1;
        display: flex;
        flex-direction: column;
        gap: 0.5rem;
        min-width: 0;
        /* Prevents overflow */
    }

    .video-info-title {
        font-size: 0.875rem;
        font-weight: 600;
        color: var(--gray-900);
        line-height: 1.3;
        display: -webkit-box;
        -webkit-line-clamp: 2;
        -webkit-box-orient: vertical;
        overflow: hidden;
        word-wrap: break-word;
    }

    .video-info-channel {
        font-size: 0.75rem;
        color: var(--gray-600);
    }

    .video-info-meta {
        font-size: 0.75rem;
        color: var(--gray-500);
    }

    .play-overlay {
        position: absolute;
        inset: 0;
        display: flex;
        align-items: center;
        justify-content: center;
        background-color: rgba(0, 0, 0, 0.4);
        opacity: 0;
        transition: opacity 0.2s ease;
        pointer-events: none !important;
        /* Prevents interferance with other elements */
    }

    /* Only show play overlay when hovering over video-item or video-thumbnail */
    .video-item:hover .play-overlay,
    .video-thumbnail:hover .play-overlay {
        opacity: 1;
    }

    .play-icon {
        width: 28px;
        height: 28px;
        color: var(--white);
        filter: drop-shadow(0 2px 4px rgba(0, 0, 0, 0.3));
        transition: transform 0.2s ease;
        pointer-events: none;
    }

    .video-item:hover .play-icon,
    .video-thumbnail:hover .play-icon {
        transform: scale(1.2);
    }

    /* Restricted Lessons */
    .restricted-lesson .video-thumbnail::after {
        content: '';
        position: absolute;
        inset: 0;
        background-color: rgba(0, 0, 0, 0.5);
        z-index: 2;
        pointer-events: none;
    }

    .premium-lock-overlay {
        position: absolute;
        inset: 0;
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        z-index: 3;
        color: white;
        opacity: 1;
        transition: all 0.2s ease;
        pointer-events: none !important;
    }

    .lock-icon-circle {
        width: 40px;
        height: 40px;
        background-color: rgba(0, 0, 0, 0.6);
        border-radius: 50%;
        display: flex;
        align-items: center;
        justify-content: center;
        margin-bottom: 0.25rem;
        border: 1px solid rgba(255, 255, 255, 0.2);
        pointer-events: none;
    }

    .premium-badge {
        position: absolute;
        top: 0.5rem;
        right: 0.5rem;
        background: linear-gradient(135deg, #f59e0b, #d97706);
        color: white;
        padding: 0.2rem 0.5rem;
        border-radius: 0.25rem;
        font-size: 0.65rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.05em;
        z-index: 4;
        box-shadow: 0 2px 4px rgba(0, 0, 0, 0.2);
        pointer-events: none !important;
    }

    .category-badges-container {
        position: absolute;
        top: 0.5rem;
        right: 0.5rem;
        display: flex;
        flex-direction: column;
        gap: 0.25rem;
        z-index: 10;
        pointer-events: none !important;
    }

    .category-badge {
        padding: 0.2rem 0.6rem;
        border-radius: 0.25rem;
        font-size: 0.65rem;
        font-weight: 800;
        text-transform: uppercase;
        letter-spacing: 0.05em;
        color: white;
        box-shadow: 0 2px 4px rgba(0, 0, 0, 0.3);
        text-align: center;
        min-width: 50px;
        pointer-events: none !important;
    }

    .bece-badge {
        background: #FCE8EA;
        color: #E11E2D;
    }

    .wassce-badge {
        background: #FCE8EA;
        color: #E11E2D;
    }

    .lesson-level-badge {
        position: absolute;
        top: 0.5rem;
        left: 0.5rem;
        background-color: var(--secondary-blue);
        color: var(--white);
        padding: 0.25rem 0.75rem;
        border-radius: 1rem;
        font-size: 0.75rem;
        font-weight: 600;
        text-transform: uppercase;
        letter-spacing: 0.025em;
        box-shadow: 0 2px 4px rgba(0, 0, 0, 0.2);
        z-index: 10;
        transition: all 0.3s ease;
    }

    .mobile-video-badge {
        display: none;
        pointer-events: none;
        /* Prevents badge from blocking taps on the video */
        opacity: 1;
        transition: opacity 3s ease-out;
    }

    .mobile-video-badge.fade-out {
        opacity: 0 !important;
    }

    @media (max-width: 768px) {
        .mobile-video-badge {
            display: block !important;
            z-index: 20;
        }
    }

    .hover-video-card:hover .lesson-level-badge {
        background-color: var(--primary-red);
        transform: scale(1.05);
    }

    .restricted-lesson:hover .lock-icon-circle {
        transform: scale(1.1);
        background-color: rgba(0, 0, 0, 0.8);
    }

    .restricted-lesson .play-overlay {
        display: none !important;
    }

    .video-details {
        flex: 1;
        display: flex;
        flex-direction: column;
        justify-content: space-between;
        min-width: 0;
    }

    .video-title {
        font-weight: 600;
        color: var(--gray-900);
        font-size: 0.875rem;
        line-height: 1.4;
        margin-bottom: 0.5rem;
        display: -webkit-box;
        -webkit-line-clamp: 2;
        -webkit-box-orient: vertical;
        overflow: hidden;
    }

    .video-meta {
        color: var(--gray-500);
        font-size: 0.75rem;
        font-weight: 500;
    }

    .action-icon-btn {
        display: flex;
        align-items: center;
        justify-content: center;
        width: 36px;
        height: 36px;
        border-radius: 50%;
        background-color: var(--gray-50);
        color: var(--gray-600);
        border: 1px solid var(--gray-200);
        transition: all 0.2s cubic-bezier(0.4, 0, 0.2, 1);
        cursor: pointer;
        text-decoration: none;
        margin-left: auto;
        flex-shrink: 0;
        padding: 0;
    }

    .action-icon-btn:hover {
        transform: translateY(-2px);
        box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
    }

    .action-icon-btn.save-btn:hover {
        background-color: #c7e6feff;
        color: var(--secondary-blue);
        border-color: var(--secondary-blue);
    }

    .hidden {
        display: none;
    }

    /* Share Modal */
    .share-modal-overlay {
        position: fixed;
        top: 0;
        left: 0;
        right: 0;
        bottom: 0;
        background-color: rgba(0, 0, 0, 0.5);
        display: flex;
        align-items: center;
        justify-content: center;
        z-index: 9999;
        opacity: 0;
        visibility: hidden;
        transition: all 0.3s ease;
    }

    .share-modal-overlay.active {
        opacity: 1;
        visibility: visible;
    }

    .share-modal {
        transform: scale(0.9);
        background-color: var(--white);
        border-radius: 1.5rem;
        padding: 2rem;
        box-shadow: var(--shadow-xl);
        z-index: 2001;
        width: 90%;
        max-width: 500px;
        max-height: 90vh;
        overflow-y: auto;
        transition: transform 0.3s ease;
    }

    .share-modal-overlay.active .share-modal {
        transform: scale(1);
    }

    .share-modal-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: 1.5rem;
    }

    .share-modal-title {
        font-size: 1.5rem;
        font-weight: 700;
        color: var(--gray-900);
    }

    .share-modal-close {
        background: none;
        border: none;
        cursor: pointer;
        padding: 0.5rem;
        border-radius: 0.5rem;
        color: var(--gray-500);
        transition: all 0.2s ease;
    }

    .share-modal-close:hover {
        background-color: var(--gray-100);
        color: var(--gray-900);
    }

    .share-platforms {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(70px, 1fr));
        gap: 1rem;
        margin-bottom: 2rem;
    }

    .share-platform {
        display: flex;
        flex-direction: column;
        align-items: center;
        gap: 0.5rem;
        cursor: pointer;
        transition: all 0.2s ease;
    }

    .share-platform:hover .share-platform-icon {
        transform: scale(1.1);
    }

    .share-platform-icon {
        width: 60px;
        height: 60px;
        border-radius: 50%;
        display: flex;
        align-items: center;
        justify-content: center;
        color: var(--white);
        font-size: 1.5rem;
        transition: all 0.2s ease;
        box-shadow: var(--shadow-sm);
    }

    .share-platform-icon:hover {
        box-shadow: var(--shadow-md);
    }

    .share-platform-icon.whatsapp {
        background-color: #25D366;
    }

    .share-platform-icon.facebook {
        background-color: #1877F2;
    }

    .share-platform-icon.email {
        background-color: var(--gray-400);
    }

    .share-platform-icon.instagram {
        background: linear-gradient(45deg, #F56040, #E1306C, #C13584, #833AB4);
    }

    .share-platform-icon.twitter {
        background-color: var(--white);
        color: #1DA1F2;
        border: 2px solid var(--gray-200);
    }

    .share-platform-name {
        font-size: 0.75rem;
        font-weight: 500;
        color: var(--gray-700);
    }

    .share-url-container {
        display: flex;
        gap: 0.75rem;
        align-items: center;
        padding: 1rem;
        background-color: var(--gray-50);
        border-radius: 0.75rem;
        border: 2px solid var(--gray-200);
    }

    .share-url-input {
        flex: 1;
        background: none;
        border: none;
        font-size: 0.875rem;
        color: var(--gray-700);
        min-width: 0;
    }

    .share-url-input:focus {
        outline: none;
    }

    .share-copy-btn {
        display: flex;
        align-items: center;
        gap: 0.5rem;
        padding: 0.75rem 1.25rem;
        background-color: var(--secondary-blue);
        color: var(--white);
        border: none;
        border-radius: 0.5rem;
        font-size: 0.875rem;
        font-weight: 600;
        cursor: pointer;
        transition: all 0.2s ease;
        flex-shrink: 0;
    }

    .share-copy-btn:hover {
        background-color: var(--primary-red-hover);
    }

    .share-copy-btn.copied {
        background-color: #10b981;
    }

    /* Notes Title Modal */
    .notes-title-modal-overlay {
        position: fixed;
        top: 0;
        left: 0;
        right: 0;
        bottom: 0;
        background-color: rgba(0, 0, 0, 0.6);
        display: flex;
        align-items: center;
        justify-content: center;
        z-index: 10000;
        opacity: 0;
        visibility: hidden;
        transition: all 0.3s ease;
        backdrop-filter: blur(4px);
    }

    .notes-title-modal-overlay.active {
        opacity: 1;
        visibility: visible;
    }

    .notes-title-modal {
        transform: scale(0.9) translateY(20px);
        background-color: var(--white);
        border-radius: 1.5rem;
        box-shadow: var(--shadow-xl);
        width: 90%;
        max-width: 500px;
        max-height: 90vh;
        overflow-y: auto;
        transition: transform 0.3s ease;
    }

    .notes-title-modal-overlay.active .notes-title-modal {
        transform: scale(1) translateY(0);
    }

    .notes-title-modal-header {
        display: flex;
        align-items: center;
        justify-content: space-between;
        padding: 2rem 2rem 1.5rem;
        border-bottom: 1px solid var(--gray-200);
    }

    .notes-title-modal-title {
        font-size: 1.5rem;
        font-weight: 700;
        color: var(--gray-900);
        margin: 0;
    }

    .notes-title-modal-close {
        background: none;
        border: none;
        cursor: pointer;
        padding: 0.5rem;
        border-radius: 0.5rem;
        color: var(--gray-500);
        transition: all 0.2s ease;
        flex-shrink: 0;
    }

    .notes-title-modal-close:hover {
        background-color: var(--gray-100);
        color: var(--gray-900);
    }

    .notes-title-modal-body {
        padding: 2rem;
    }

    .notes-title-modal-description {
        font-size: 1rem;
        color: var(--gray-700);
        margin-bottom: 1.5rem;
        line-height: 1.6;
    }

    .notes-title-input-group {
        margin-bottom: 1.5rem;
    }

    .notes-title-input {
        width: 100%;
        padding: 0.875rem 1rem;
        border: 2px solid var(--gray-200);
        border-radius: 0.75rem;
        font-size: 1rem;
        font-weight: 500;
        background-color: var(--white);
        color: var(--gray-900);
        transition: all 0.2s ease;
        margin-bottom: 1rem;
    }

    .notes-title-input:focus {
        outline: none;
        border-color: var(--secondary-blue);
        box-shadow: 0 0 0 3px rgba(38, 119, 184, 0.1);
    }

    .notes-title-input::placeholder {
        color: var(--gray-500);
        font-weight: 400;
    }

    .notes-title-suggestions {
        display: flex;
        gap: 0.5rem;
        flex-wrap: wrap;
    }

    .notes-title-suggestion-btn {
        padding: 0.5rem 1rem;
        background-color: var(--gray-100);
        color: var(--gray-700);
        border: 1px solid var(--gray-200);
        border-radius: 0.5rem;
        font-size: 0.875rem;
        font-weight: 500;
        cursor: pointer;
        transition: all 0.2s ease;
    }

    .notes-title-suggestion-btn:hover {
        background-color: var(--gray-200);
        border-color: var(--gray-300);
    }

    .notes-title-modal-tip {
        display: flex;
        align-items: flex-start;
        gap: 0.75rem;
        padding: 1rem;
        background-color: rgba(34, 197, 94, 0.1);
        border: 1px solid rgba(34, 197, 94, 0.2);
        border-radius: 0.5rem;
        font-size: 0.875rem;
        color: var(--gray-700);
    }

    .notes-title-modal-tip svg {
        color: #22c55e;
        flex-shrink: 0;
        margin-top: 0.125rem;
    }

    .notes-title-modal-footer {
        padding: 1.5rem 2rem 2rem;
        border-top: 1px solid var(--gray-200);
        display: flex;
        gap: 1rem;
        justify-content: flex-end;
    }

    .notes-title-modal-btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 0.5rem;
        padding: 0.875rem 1.5rem;
        border: none;
        border-radius: 0.75rem;
        font-size: 0.875rem;
        font-weight: 600;
        cursor: pointer;
        transition: all 0.2s ease;
        box-shadow: var(--shadow-sm);
    }

    .notes-title-modal-btn.secondary {
        background-color: var(--gray-100);
        color: var(--gray-700);
    }

    .notes-title-modal-btn.secondary:hover {
        background-color: var(--gray-200);
        transform: translateY(-1px);
        box-shadow: var(--shadow-md);
    }

    .notes-title-modal-btn.primary {
        background: linear-gradient(135deg, var(--secondary-blue), var(--secondary-blue-hover));
        color: var(--white);
    }

    .notes-title-modal-btn.primary:hover {
        transform: translateY(-1px);
        box-shadow: var(--shadow-md);
    }

    /* Notes Education Modal */
    .notes-education-modal-overlay {
        position: fixed;
        top: 0;
        left: 0;
        right: 0;
        bottom: 0;
        background-color: rgba(0, 0, 0, 0.6);
        display: flex;
        align-items: center;
        justify-content: center;
        z-index: 10000;
        opacity: 0;
        visibility: hidden;
        transition: all 0.3s ease;
        backdrop-filter: blur(4px);
    }

    .notes-education-modal-overlay.active {
        opacity: 1;
        visibility: visible;
    }

    .notes-education-modal {
        transform: scale(0.9) translateY(20px);
        background-color: var(--white);
        border-radius: 1.5rem;
        box-shadow: var(--shadow-xl);
        width: 90%;
        max-width: 500px;
        max-height: 90vh;
        overflow-y: auto;
        transition: transform 0.3s ease;
    }

    .notes-education-modal-overlay.active .notes-education-modal {
        transform: scale(1) translateY(0);
    }

    .notes-education-modal-header {
        display: flex;
        align-items: center;
        justify-content: space-between;
        padding: 2rem 2rem 1.5rem;
        border-bottom: 1px solid var(--gray-200);
    }

    .notes-education-modal-icon {
        color: var(--secondary-blue);
        background-color: rgba(38, 119, 184, 0.1);
        border-radius: 50%;
        width: 64px;
        height: 64px;
        display: flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
    }

    .notes-education-modal-title {
        font-size: 1.5rem;
        font-weight: 700;
        color: var(--gray-900);
        margin: 0 1.5rem;
        flex: 1;
    }

    .notes-education-modal-close {
        background: none;
        border: none;
        cursor: pointer;
        padding: 0.5rem;
        border-radius: 0.5rem;
        color: var(--gray-500);
        transition: all 0.2s ease;
        flex-shrink: 0;
    }

    .notes-education-modal-close:hover {
        background-color: var(--gray-100);
        color: var(--gray-900);
    }

    .notes-education-modal-body {
        padding: 2rem;
    }

    .notes-education-modal-description {
        font-size: 1rem;
        color: var(--gray-700);
        margin-bottom: 1.5rem;
        line-height: 1.6;
    }

    .notes-education-modal-options {
        display: flex;
        flex-direction: column;
        gap: 1.5rem;
        margin-bottom: 2rem;
    }

    .notes-education-option {
        padding: 1.25rem;
        border: 2px solid var(--gray-200);
        border-radius: 0.75rem;
        background-color: var(--gray-50);
        transition: all 0.2s ease;
    }

    .notes-education-option:hover {
        border-color: var(--secondary-blue);
        background-color: rgba(38, 119, 184, 0.05);
    }

    .notes-education-option-header {
        display: flex;
        align-items: center;
        gap: 0.75rem;
        margin-bottom: 0.75rem;
    }

    .notes-education-option-header input[type="radio"] {
        width: 18px;
        height: 18px;
        accent-color: var(--secondary-blue);
    }

    .notes-education-option-header strong {
        font-size: 1rem;
        color: var(--gray-900);
    }

    .notes-education-option p {
        font-size: 0.875rem;
        color: var(--gray-600);
        line-height: 1.5;
        margin: 0;
    }

    .notes-education-modal-tip {
        display: flex;
        align-items: flex-start;
        gap: 0.75rem;
        padding: 1rem;
        background-color: rgba(34, 197, 94, 0.1);
        border: 1px solid rgba(34, 197, 94, 0.2);
        border-radius: 0.5rem;
        font-size: 0.875rem;
        color: var(--gray-700);
    }

    .notes-education-modal-tip svg {
        color: #22c55e;
        flex-shrink: 0;
        margin-top: 0.125rem;
    }

    .notes-education-modal-tip kbd {
        background-color: var(--gray-200);
        border: 1px solid var(--gray-300);
        border-radius: 0.25rem;
        box-shadow: 0 1px 0 rgba(0, 0, 0, 0.1);
        color: var(--gray-700);
        font-family: monospace;
        font-size: 0.75rem;
        font-weight: 600;
        padding: 0.125rem 0.375rem;
        margin: 0 0.125rem;
    }

    .notes-education-modal-footer {
        padding: 1.5rem 2rem 2rem;
        border-top: 1px solid var(--gray-200);
        text-align: center;
    }

    .notes-education-modal-btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 0.5rem;
        padding: 0.875rem 2rem;
        background: linear-gradient(135deg, var(--secondary-blue), var(--secondary-blue-hover));
        color: var(--white);
        border: none;
        border-radius: 0.75rem;
        font-size: 0.875rem;
        font-weight: 600;
        cursor: pointer;
        transition: all 0.2s ease;
        box-shadow: var(--shadow-sm);
    }

    .notes-education-modal-btn:hover {
        transform: translateY(-1px);
        box-shadow: var(--shadow-md);
    }

    /* Loading and Success States */
    .loading-spinner {
        display: inline-block;
        width: 16px;
        height: 16px;
        border: 2px solid transparent;
        border-top: 2px solid currentColor;
        border-radius: 50%;
        animation: spin 1s linear infinite;
    }

    @keyframes spin {
        0% {
            transform: rotate(0deg);
        }

        100% {
            transform: rotate(360deg);
        }
    }

    /* Theme-aware Toast Notification System */
    .digilearn-toast,
    .success-message {
        position: fixed;
        bottom: 24px;
        right: 24px;
        z-index: 100000;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 0.875rem;
        padding: 0.875rem 1.125rem;
        min-width: 280px;
        max-width: 420px;
        border-radius: 12px;
        font-size: 0.875rem;
        font-weight: 500;
        line-height: 1.4;
        animation: toastSlideUp 0.35s cubic-bezier(0.16, 1, 0.3, 1) forwards;
        transition: opacity 0.25s ease, transform 0.25s ease;
        box-sizing: border-box;

        /* Light Theme (White background) */
        background-color: #ffffff !important;
        color: #0f172a !important;
        border: 1px solid #e2e8f0 !important;
        box-shadow: 0 10px 25px -5px rgba(15, 23, 42, 0.12), 0 8px 10px -6px rgba(15, 23, 42, 0.06) !important;
    }

    .digilearn-toast.toast-hiding,
    .success-message.toast-hiding {
        opacity: 0;
        transform: translateY(12px) scale(0.96);
        pointer-events: none;
    }

    .digilearn-toast .toast-content,
    .success-message .toast-content {
        display: flex;
        align-items: center;
        gap: 0.75rem;
        flex: 1;
        min-width: 0;
    }

    .digilearn-toast .toast-icon,
    .success-message .toast-icon {
        display: flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
        width: 28px;
        height: 28px;
        border-radius: 50%;
        background: rgba(16, 185, 129, 0.12);
        color: #10b981;
    }

    .digilearn-toast .toast-message,
    .success-message .toast-message {
        flex: 1;
        word-break: break-word;
        font-weight: 500;
        color: inherit;
    }

    .digilearn-toast .toast-close,
    .success-message .toast-close {
        display: flex;
        align-items: center;
        justify-content: center;
        background: transparent;
        border: none;
        color: #64748b;
        cursor: pointer;
        padding: 4px;
        border-radius: 6px;
        transition: color 0.15s ease, background 0.15s ease;
        flex-shrink: 0;
    }

    .digilearn-toast .toast-close:hover,
    .success-message .toast-close:hover {
        background: rgba(0, 0, 0, 0.05);
        color: #0f172a;
    }

    /* Dark Mode Theme-Aware Styling */
    [data-theme="dark"] .digilearn-toast,
    [data-theme="dark"] .success-message {
        background-color: #18181b !important;
        color: #f8fafc !important;
        border: 1px solid rgba(255, 255, 255, 0.12) !important;
        box-shadow: 0 12px 30px -5px rgba(0, 0, 0, 0.7), 0 8px 10px -6px rgba(0, 0, 0, 0.5) !important;
    }

    [data-theme="dark"] .digilearn-toast .toast-icon,
    [data-theme="dark"] .success-message .toast-icon {
        background: rgba(16, 185, 129, 0.2);
        color: #34d399;
    }

    [data-theme="dark"] .digilearn-toast .toast-close,
    [data-theme="dark"] .success-message .toast-close {
        color: #94a3b8;
    }

    [data-theme="dark"] .digilearn-toast .toast-close:hover,
    [data-theme="dark"] .success-message .toast-close:hover {
        background: rgba(255, 255, 255, 0.1);
        color: #f8fafc;
    }

    /* Comment updated highlight animation */
    @keyframes commentHighlightPulse {
        0% {
            background-color: rgba(16, 185, 129, 0.25);
        }
        100% {
            background-color: transparent;
        }
    }

    .comment-just-edited {
        animation: commentHighlightPulse 1.8s ease-out;
        border-radius: 8px;
    }

    @keyframes toastSlideUp {
        0% {
            opacity: 0;
            transform: translateY(16px) scale(0.96);
        }
        100% {
            opacity: 1;
            transform: translateY(0) scale(1);
        }
    }

    @media (max-width: 640px) {
        .digilearn-toast,
        .success-message {
            left: 1rem;
            right: 1rem;
            bottom: calc(1rem + env(safe-area-inset-bottom, 0px));
            max-width: none;
            min-width: 0;
        }
    }

    /* Course Content Styles */
    .course-content-section {
        display: flex;
        flex-direction: column;
        gap: 2rem;
    }

    .course-header-card {
        background-color: var(--white);
        border-radius: 1rem;
        padding: 2rem;
        box-shadow: var(--shadow-sm);
        border: 1px solid var(--gray-200);
    }

    .course-title {
        font-size: 2rem;
        font-weight: 700;
        color: var(--gray-900);
        margin-bottom: 0.75rem;
        line-height: 1.3;
        letter-spacing: -0.025em;
    }

    .course-description {
        color: var(--gray-600);
        font-size: 1rem;
        line-height: 1.6;
        margin-bottom: 1.5rem;
    }

    .course-meta {
        display: flex;
        gap: 1.5rem;
        margin-bottom: 1.5rem;
        flex-wrap: wrap;
    }

    .course-meta-item {
        display: flex;
        align-items: center;
        gap: 0.5rem;
        padding: 0.5rem 1rem;
        background-color: var(--gray-50);
        border-radius: 0.5rem;
        font-weight: 500;
        color: var(--gray-700);
        font-size: 0.875rem;
    }

    .course-stats {
        display: flex;
        gap: 2rem;
        justify-content: center;
    }

    .stat-item {
        text-align: center;
    }

    .stat-number {
        display: block;
        font-size: 2rem;
        font-weight: 700;
        color: var(--primary-red);
    }

    .stat-label {
        font-size: 0.875rem;
        color: var(--gray-600);
        font-weight: 500;
    }

    .course-tabs {
        background-color: var(--white);
        border-radius: 1rem;
        box-shadow: var(--shadow-sm);
        border: 1px solid var(--gray-200);
        overflow: hidden;
    }

    .tab-buttons {
        display: flex;
        border-bottom: 1px solid var(--gray-200);
    }

    .tab-btn {
        flex: 1;
        padding: 1rem 1.5rem;
        background: none;
        border: none;
        cursor: pointer;
        font-size: 0.875rem;
        font-weight: 600;
        color: var(--gray-600);
        display: flex;
        align-items: center;
        justify-content: center;
        gap: 0.5rem;
        transition: all 0.2s ease;
        position: relative;
    }

    .tab-btn:hover {
        background-color: var(--gray-50);
        color: var(--gray-900);
    }

    .tab-btn.active {
        color: var(--primary-red);
        background-color: rgba(225, 30, 45, 0.05);
    }

    .tab-btn.active::after {
        content: '';
        position: absolute;
        bottom: 0;
        left: 0;
        right: 0;
        height: 3px;
        background-color: var(--primary-red);
    }

    .tab-content {
        display: none;
        padding: 2rem;
        min-height: 400px;
    }

    .tab-content.active {
        display: block;
    }

    .course-item {
        display: flex;
        gap: 1rem;
        padding: 1.5rem;
        border: 1px solid var(--gray-200);
        border-radius: 0.75rem;
        margin-bottom: 1rem;
        transition: all 0.2s ease;
        background-color: var(--white);
    }

    .course-item:hover {
        box-shadow: var(--shadow-md);
        border-color: var(--gray-300);
    }

    .item-thumbnail {
        position: relative;
        width: 200px;
        height: 112px;
        border-radius: 0.5rem;
        overflow: hidden;
        flex-shrink: 0;
    }

    .item-video {
        width: 100%;
        height: 100%;
        object-fit: cover;
    }

    .item-icon {
        width: 64px;
        height: 64px;
        background-color: var(--gray-100);
        border-radius: 0.75rem;
        display: flex;
        align-items: center;
        justify-content: center;
        color: var(--gray-600);
        flex-shrink: 0;
    }

    .video-item .item-icon,
    .document-item .item-icon,
    .quiz-item .item-icon {
        background-color: var(--secondary-blue);
        color: var(--white);
    }

    .document-item .item-icon {
        background-color: #10b981;
    }

    .quiz-item .item-icon {
        background-color: #7c3aed;
    }

    .item-info {
        flex: 1;
        display: flex;
        flex-direction: column;
        justify-content: space-between;
    }

    .item-title {
        font-size: 1.125rem;
        font-weight: 600;
        color: var(--gray-900);
        margin-bottom: 0.5rem;
    }

    .item-description {
        color: var(--gray-600);
        font-size: 0.875rem;
        line-height: 1.5;
        margin-bottom: 1rem;
    }

    .item-meta {
        display: flex;
        gap: 1rem;
        font-size: 0.75rem;
        color: var(--gray-500);
    }

    .item-status.approved {
        color: #10b981;
        font-weight: 500;
    }

    .item-status.pending {
        color: #f59e0b;
        font-weight: 500;
    }

    .item-status.rejected {
        color: #ef4444;
        font-weight: 500;
    }

    .item-actions {
        display: flex;
        align-items: center;
        gap: 0.75rem;
    }

    .action-btn-small {
        padding: 0.5rem 1rem;
        border: 2px solid var(--secondary-blue);
        background-color: var(--white);
        color: var(--secondary-blue);
        border-radius: 0.375rem;
        font-size: 0.875rem;
        font-weight: 600;
        text-decoration: none;
        cursor: pointer;
        transition: all 0.2s ease;
    }

    .action-btn-small:hover {
        background-color: var(--secondary-blue);
        color: var(--white);
    }

    .action-btn-small.primary {
        background-color: var(--secondary-blue);
        color: var(--white);
    }

    .action-btn-small.primary:hover {
        background-color: var(--secondary-blue-hover);
    }

    .empty-tab {
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        padding: 4rem 2rem;
        text-align: center;
        color: var(--gray-500);
    }

    .empty-tab svg {
        margin-bottom: 1rem;
        opacity: 0.5;
    }

    .empty-tab h3 {
        font-size: 1.25rem;
        font-weight: 600;
        color: var(--gray-700);
        margin-bottom: 0.5rem;
    }

    .empty-tab p {
        font-size: 0.875rem;
        color: var(--gray-500);
    }

    /* Collapsible Sidebar */
    .collapsible-sidebar {
        background-color: var(--white);
        border-radius: 1rem;
        box-shadow: var(--shadow-sm);
        border: 1px solid var(--gray-200);
        overflow: hidden;
    }

    .collapsible-header {
        display: flex;
        align-items: center;
        justify-content: space-between;
        padding: 1.25rem 1.5rem;
        cursor: pointer;
        background-color: var(--white);
        transition: all 0.2s ease;
    }

    .collapsible-header:hover {
        background-color: var(--gray-50);
    }

    .collapsible-title {
        font-size: 1rem;
        font-weight: 700;
        color: var(--gray-900);
        display: flex;
        align-items: center;
        gap: 0.75rem;
    }

    .collapsible-chevron {
        width: 20px;
        height: 20px;
        color: var(--gray-500);
        transition: transform 0.3s ease;
    }

    .collapsible-header.open .collapsible-chevron {
        transform: rotate(180deg);
    }

    .collapsible-content {
        max-height: 0;
        overflow: hidden;
        transition: max-height 0.3s ease;
    }

    .collapsible-content.open {
        max-height: 2000px;
    }

    .collapsible-body {
        padding: 0 1.5rem 1.5rem;
    }

    /* Notes Editor Action Buttons */
    .editor-action-buttons {
        display: flex;
        gap: 1rem;
        width: 100%;
        justify-content: space-between;
        margin-top: 1rem;
    }

    #saveNotesBtn,
    #closeEditorBtn {
        position: relative;
        z-index: 100;
        margin: 0 !important;
        flex: 1;
        padding: 0.75rem 1.5rem;
        font-size: 0.875rem;
        border-radius: 0.5rem;
        font-weight: 600;
        transition: all 0.2s ease;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        border: none;
        cursor: pointer;
    }

    #saveNotesBtn {
        background-color: var(--secondary-blue);
        color: var(--white);
    }

    #saveNotesBtn:hover {
        background-color: var(--secondary-blue-hover);
    }

    #closeEditorBtn {
        background-color: var(--gray-200);
        color: var(--gray-700);
    }

    #closeEditorBtn:hover {
        background-color: var(--gray-300);
    }

    /* Desktop: Hide close button */
    #closeEditorBtn {
        display: none;
    }

    /* Tablet and Mobile: Show close button */
    @media (max-width: 1024px) {
        #closeEditorBtn {
            display: flex;
        }
    }

    /* CSP Fix: Move success modal styles to classes to avoid inline style violations */
    .csp-success-modal {
        position: fixed;
        top: 50%;
        left: 50%;
        transform: translate(-50%, -50%);
        background-color: var(--white);
        border: 2px solid var(--gray-200);
        border-radius: 1rem;
        padding: 2rem;
        box-shadow: var(--shadow-xl);
        z-index: 2000;
        max-width: 400px;
        text-align: center;
        font-size: 0.875rem;
        color: var(--gray-700);
        animation: slideIn 0.3s ease;
    }

    .csp-modal-close {
        position: absolute;
        top: 1rem;
        right: 1rem;
        background: none;
        border: none;
        cursor: pointer;
        color: var(--gray-500);
        font-size: 1.25rem;
        display: flex;
        align-items: center;
        justify-content: center;
        transition: color 0.2s ease;
    }

    .csp-modal-close:hover {
        color: var(--primary-red);
    }

    /* Enhanced Responsive Design */
    @media (max-width: 1200px) {
        .lesson-page {
            grid-template-columns: 1fr 350px;
            gap: 1.5rem;
        }
    }

    @media (max-width: 1024px) {
        .lesson-page {
            display: flex;
            flex-direction: column;
            gap: 1.5rem;
        }

        .lesson-sidebar {
            order: 0;
            /* Reset to natural order */
            max-width: 100%;
        }

        /* Stack action buttons vertically */
        .action-buttons-grid {
            grid-template-columns: repeat(3, 1fr);
        }

        .comments-card {
            display: block;
            order: 2;
        }

        .notes-editor-header {
            flex-direction: column;
            gap: 1rem;
            align-items: stretch;
        }

        .notes-editor-actions {
            margin-left: 0;
            justify-content: center;
        }
    }

    /* FIXED: Mobile responsive with NATURAL BLOCK FLOW - No overlapping! */
    @media (max-width: 768px) {
        * {
            -webkit-tap-highlight-color: transparent;
        }

        html {
            width: 100% !important;
            max-width: 100vw !important;
            overflow-x: hidden !important;
            overflow-y: auto !important;
            height: auto !important;
        }

        body {
            width: 100% !important;
            max-width: 100vw !important;
            overflow-x: hidden !important;
            overflow-y: auto !important;
            -webkit-overflow-scrolling: touch !important;
            position: relative;
            min-height: 100% !important;
            height: auto !important;
            margin: 0;
            padding: 0;
            font-family: system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
            background-color: #f9fafb;
            font-size: 16px;
            /* Prevents iOS zoom on input focus */
            line-height: 1.5;
            -webkit-font-smoothing: antialiased;
            -moz-osx-font-smoothing: grayscale;
            /* Enable smooth scrolling */
            scroll-behavior: smooth;
        }

        button,
        a,
        input {
            min-height: 44px;
            /* Apple's recommended touch target */
            min-width: 44px;
        }

        .lesson-page {
            display: flex;
            flex-direction: column;
            padding: 0.75rem;
            margin: 0;
            margin-top: 70px;
            gap: 1rem;
            overflow-x: hidden !important;
            overflow-y: visible !important;
            width: 100% !important;
            max-width: 100vw !important;
            box-sizing: border-box !important;
            padding-top: 0;
        }

        /* Never hide sidebar on mobile even if focus-mode was saved on desktop */
        .lesson-page.focus-mode .lesson-sidebar {
            display: flex !important;
            visibility: visible !important;
        }

        .search-box {
            min-width: 0;
            max-width: 100%;
            flex: 1 1 auto;
        }

        .dropdown-button,
        .filter-button {
            padding: 0.75rem 1rem;
            font-size: 0.8125rem;
            min-width: auto;
        }

        /* FIXED: Natural sticky positioning - no overlapping */
        .sticky-video-section {
            position: relative;
            width: 100%;
            max-width: 100%;
        }

        /* FIXED: Simple compact state - video only at bottom-right */
        .sticky-video-section.compact {
            position: fixed;
            bottom: 1rem;
            right: 1rem;
            width: min(250px, calc(100vw - 2rem));
            max-width: calc(100vw - 2rem);
            height: auto;
            z-index: 9999;
            /* High z-index to stay on top */
            box-shadow: var(--shadow-xl);
            border-radius: 0.75rem;
            overflow: visible;
            background: #000;
            animation: slideIn 0.3s ease-out;
        }

        .close-sticky-video-btn {
            display: none;
            position: absolute;
            top: 4px;
            right: 4px;
            width: 26px;
            height: 26px;
            background-color: var(--primary-red);
            color: var(--white);
            border: none;
            border-radius: 50%;
            z-index: 10000;
            cursor: pointer;
            box-shadow: 0 2px 5px rgba(0, 0, 0, 0.3);
            align-items: center;
            justify-content: center;
            padding: 0;
        }

        .sticky-video-section.compact .close-sticky-video-btn {
            display: flex;
        }

        @keyframes slideIn {
            from {
                transform: translateY(100px);
                opacity: 0;
            }

            to {
                transform: translateY(0);
                opacity: 1;
            }
        }

        .sticky-video-section.compact .video-container {
            aspect-ratio: 16/9;
            width: 100%;
            height: auto;
            border-radius: 0.75rem;
            overflow: hidden;
            transform: none;
        }

        /* FIXED: Hide lesson info completely in compact mode */
        .sticky-video-section.compact .lesson-info-card {
            display: none;
        }

        .lesson-title {
            font-size: 1.25rem;
            line-height: 1.4;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .lesson-info-card {
            padding: 1.25rem;
        }

        .lesson-meta-actions-row {
            flex-direction: column !important;
            align-items: flex-start !important;
            gap: 1.25rem !important;
        }

        /* Adjust lesson actions */
        .lesson-actions {
            flex-direction: row !important;
            gap: 0.75rem;
            width: 100%;
        }

        .action-btn-primary,
        .action-btn-secondary {
            flex: 1;
            justify-content: center;
            padding: 0.875rem 0.75rem;
            white-space: nowrap;
            font-size: 0.8125rem;
        }

        .action-buttons-grid {
            grid-template-columns: repeat(3, 1fr);
            gap: 0.5rem;
            margin: 1rem 0 1.5rem;
        }

        .action-btn {
            flex-direction: column;
            padding: 0.75rem 0.5rem;
            font-size: 0.75rem;
            gap: 0.25rem;
            position: relative;
        }

        .action-btn svg {
            width: 20px;
            height: 20px;
        }

        /* MOBILE SOCIAL COMMENTS: Teaser & Bottom Sheet Drawer (YouTube/IG/TikTok UX) */
        .comments-mobile-teaser {
            display: flex !important;
            flex-direction: column;
            gap: 0.625rem;
            background-color: var(--white);
            border: 1px solid var(--gray-200, #e2e8f0);
            border-radius: 1rem;
            padding: 0.875rem 1.125rem;
            margin-bottom: 0.875rem;
            cursor: pointer;
            box-shadow: 0 1px 4px rgba(0, 0, 0, 0.05);
            transition: all 0.2s ease;
            -webkit-tap-highlight-color: transparent;
        }

        .comments-mobile-teaser:active {
            transform: scale(0.99);
            background-color: var(--gray-50);
        }

        .teaser-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
        }

        .teaser-title-row {
            display: flex;
            align-items: center;
            gap: 0.625rem;
        }

        .teaser-heading {
            font-weight: 700;
            font-size: 1.0625rem; /* 17px - Clear, prominent heading */
            letter-spacing: -0.01em;
            color: var(--gray-900, #0f172a);
        }

        .teaser-badge {
            font-size: 0.8125rem; /* 13px */
            font-weight: 700;
            color: var(--gray-700, #334155);
            background: var(--gray-100, #f1f5f9);
            border: 1px solid var(--gray-200, #e2e8f0);
            padding: 0.15rem 0.625rem;
            border-radius: 9999px;
            line-height: 1.25;
        }

        .teaser-chevron {
            color: var(--gray-500, #64748b);
            width: 18px;
            height: 18px;
            transition: transform 0.2s ease;
        }

        .teaser-snippet {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            transition: all 0.2s ease;
        }

        .teaser-snippet.is-empty {
            background: #f8fafc;
            border-radius: 9999px;
            padding: 0.375rem 0.875rem 0.375rem 0.5rem;
            border: 1px solid var(--gray-200, #e2e8f0);
        }

        .teaser-snippet.has-comment {
            background: transparent;
            border: none;
            padding: 0.25rem 0.25rem;
            border-radius: 0;
            align-items: center;
            gap: 0.625rem;
        }

        .teaser-avatar {
            width: 28px;
            height: 28px;
            border-radius: 50%;
            background: var(--primary-100, #e0e7ff);
            color: var(--primary-700, #4338ca);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 0.75rem;
            font-weight: 700;
            overflow: hidden;
            flex-shrink: 0;
        }

        .teaser-avatar img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .teaser-mock-input {
            font-size: 0.875rem; /* 14px - Enhanced readability */
            font-weight: 500;
            color: #475569; /* High-contrast accessible slate gray */
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        .teaser-comment-body {
            display: flex;
            flex-direction: column;
            min-width: 0;
            flex: 1;
            justify-content: center;
            overflow: hidden;
        }

        .teaser-author {
            font-size: 0.75rem;
            font-weight: 600;
            color: var(--gray-800, #1e293b);
            line-height: 1.2;
            margin-bottom: 2px;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        .teaser-comment-text {
            font-size: 0.875rem; /* 14px */
            font-weight: 400;
            color: var(--gray-700, #334155);
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
            line-height: 1.4;
            flex: 1;
            min-width: 0;
        }

        /* Fullscreen Backdrop Overlay */
        .comments-drawer-backdrop {
            display: none !important;
            position: fixed;
            inset: 0;
            background: rgba(0, 0, 0, 0.55);
            backdrop-filter: blur(2px);
            -webkit-backdrop-filter: blur(2px);
            z-index: 9990;
            opacity: 0;
            pointer-events: none;
            transition: opacity 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        }

        .comments-drawer-backdrop.open {
            display: block !important;
            opacity: 1 !important;
            pointer-events: auto !important;
        }

        /* Action Buttons Typography Enhancement on Mobile */
        .action-btn {
            font-size: 0.875rem !important; /* 14px */
            font-weight: 600 !important;
        }

        .add-notes-btn,
        #addNotesBtn {
            font-size: 0.9375rem !important; /* 15px */
            font-weight: 600 !important;
        }

        /* Drawer Stream Typography Enhancement */
        .comments-card .comment-author {
            font-size: 0.9375rem !important; /* 15px */
            font-weight: 700 !important;
            color: var(--gray-900, #0f172a);
        }

        .comments-card .comment-text {
            font-size: 0.9375rem !important; /* 15px */
            line-height: 1.55 !important;
            color: var(--gray-800, #1e293b);
        }

        .comments-card .comment-time {
            font-size: 0.8125rem !important; /* 13px */
            font-weight: 500;
            color: var(--gray-500, #64748b);
        }

        .comments-card .comment-action {
            font-size: 0.8125rem !important; /* 13px */
            font-weight: 600;
            color: var(--gray-600, #475569);
        }

        .comments-card .comment-input {
            font-size: 0.9375rem !important; /* 15px/16px */
            font-weight: 500;
            color: var(--gray-900, #0f172a);
        }

        .comments-card .comment-input::placeholder {
            font-size: 0.9375rem !important;
            font-weight: 500;
            color: var(--gray-500, #64748b);
        }

        /* Bottom Sheet Drawer Container */
        .comments-card {
            position: fixed !important;
            left: 0 !important;
            right: 0 !important;
            bottom: 0 !important;
            top: auto !important;
            z-index: 9995 !important;
            height: 75vh !important;
            max-height: calc(100vh - 160px) !important;
            background: var(--white) !important;
            border-radius: 1.5rem 1.5rem 0 0 !important;
            border: 1px solid var(--gray-200) !important;
            border-bottom: none !important;
            box-shadow: 0 -10px 40px rgba(0, 0, 0, 0.3) !important;
            display: flex !important;
            flex-direction: column !important;
            padding: 0 !important;
            overflow: hidden !important;
            transform: translateY(105%) !important;
            transition: transform 0.35s cubic-bezier(0.16, 1, 0.3, 1) !important;
            margin: 0 !important;
            width: 100% !important;
            max-width: 100% !important;
            pointer-events: none !important;
            visibility: hidden !important;
        }

        .comments-card.drawer-open {
            transform: translateY(0) !important;
            pointer-events: auto !important;
            visibility: visible !important;
        }

        /* Drag Handle Bar */
        .drawer-handle-bar {
            display: flex !important;
            justify-content: center;
            align-items: center;
            padding: 0.625rem 0 0.25rem 0;
            width: 100%;
            cursor: grab;
            touch-action: none;
            background: transparent;
            order: 1 !important;
            flex-shrink: 0;
        }

        .drawer-drag-handle {
            width: 40px;
            height: 4.5px;
            border-radius: 9999px;
            background-color: var(--gray-300);
            transition: background-color 0.2s ease;
        }

        /* Drawer Header */
        .comments-header {
            order: 2 !important;
            display: flex !important;
            align-items: center !important;
            justify-content: space-between !important;
            padding: 0.375rem 1.25rem 0.75rem 1.25rem !important;
            border-bottom: 1px solid var(--gray-100) !important;
            margin-bottom: 0 !important;
            flex-direction: row !important;
            width: 100% !important;
            flex-shrink: 0;
        }

        .comments-header-left {
            display: flex;
            align-items: center;
        }

        .comments-count {
            font-size: 1rem !important;
            font-weight: 700;
        }

        #commentsToggleBtn {
            display: none !important;
        }

        /* Show the Close Button in Drawer Header */
        .drawer-close-btn {
            display: flex !important;
            align-items: center;
            justify-content: center;
            width: 32px;
            height: 32px;
            border-radius: 50%;
            background-color: var(--gray-100);
            color: var(--gray-600);
            border: none;
            cursor: pointer;
            padding: 0;
            transition: all 0.2s ease;
        }

        .drawer-close-btn:active {
            transform: scale(0.92);
            background-color: var(--gray-200);
        }

        /* Scrollable Comments Stream */
        .comments-scroll-body {
            order: 3 !important;
            flex: 1 1 auto !important;
            min-height: 0 !important;
            overflow-y: auto !important;
            -webkit-overflow-scrolling: touch !important;
            padding: 0.75rem 1.25rem 1.5rem 1.25rem !important;
            overscroll-behavior: contain;
        }

        .comments-list {
            display: flex !important;
            flex-direction: column !important;
            gap: 1rem !important;
        }

        /* Sticky Comment Input Bar Pinned at Bottom */
        .comment-input-container {
            order: 4 !important;
            position: sticky !important;
            bottom: 0 !important;
            left: 0 !important;
            right: 0 !important;
            background: var(--white) !important;
            border-top: 1px solid var(--gray-200) !important;
            padding: 0.75rem 1rem !important;
            padding-bottom: max(0.75rem, env(safe-area-inset-bottom, 0px)) !important;
            margin: 0 !important;
            box-shadow: 0 -4px 16px rgba(0, 0, 0, 0.06) !important;
            z-index: 20 !important;
            gap: 0.75rem;
            flex-shrink: 0;
        }

        .comment-avatar {
            width: 36px;
            height: 36px;
            font-size: 0.8125rem;
        }

        /* Mobile-optimized Floating Centered Emoji Picker */
        .emoji-picker-wrapper {
            position: fixed !important;
            left: 50% !important;
            top: auto !important;
            bottom: calc(env(safe-area-inset-bottom, 0px) + 70px) !important;
            right: auto !important;
            transform: translateX(-50%) !important;
            width: min(340px, calc(100vw - 24px)) !important;
            max-height: 320px !important;
            z-index: 10050 !important;
            border-radius: 16px !important;
            box-shadow: 0 16px 48px rgba(0, 0, 0, 0.45), 0 0 0 1px rgba(0, 0, 0, 0.1) !important;
        }

        .emoji-picker-wrapper emoji-picker {
            width: 100% !important;
            height: 320px !important;
            max-width: 100% !important;
        }

        body.drawer-lock-scroll {
            overflow: hidden !important;
        }

        .related-videos-card {
            padding: 1.25rem;
        }

        /* Related videos follow naturally */
        .related-videos-card {
            margin-top: 1rem;
        }

        /* On mobile, render sidebar naturally below main content */
        .lesson-sidebar {
            display: flex !important;
            flex-direction: column !important;
            gap: 1.25rem !important;
            width: 100% !important;
            min-width: unset !important;
            max-width: 100% !important;
            position: static !important;
            margin-top: 0.5rem !important;
            padding-bottom: calc(env(safe-area-inset-bottom, 20px) + 5rem) !important;
            visibility: visible !important;
            opacity: 1 !important;
        }

        .action-buttons-grid {
            display: grid !important;
            grid-template-columns: repeat(3, 1fr) !important;
            gap: 0.5rem !important;
            width: 100% !important;
            visibility: visible !important;
        }

        .notes-section {
            display: block !important;
            width: 100% !important;
            visibility: visible !important;
        }

        .related-videos-card {
            display: block !important;
            width: 100% !important;
            max-width: 100% !important;
            box-sizing: border-box !important;
            visibility: visible !important;
            opacity: 1 !important;
            margin-top: 1rem !important;
            padding: 1rem 0.75rem !important;
        }

        .collapsible-sidebar {
            width: 100%;
        }

        .video-thumbnail {
            width: 120px;
            height: 68px;
        }

        .video-info-title {
            font-size: 0.8125rem;
            -webkit-line-clamp: 3;
        }

        /* Video first */
        .video-container {
            border-radius: 0.5rem;
            width: 100%;
            max-width: 100%;
        }

        .share-modal {
            padding: 1.5rem;
            margin: 1rem;
            width: calc(100% - 2rem);
            max-width: 100%;
        }

        .share-platforms {
            grid-template-columns: repeat(3, 1fr);
            gap: 1rem;
        }

        .share-platform-icon {
            width: 50px;
            height: 50px;
            font-size: 1.25rem;
        }

        .share-url-container {
            flex-direction: column;
            gap: 0.75rem;
            padding: 0.875rem;
        }

        .share-url-input {
            width: 100%;
            text-align: center;
        }

        .share-copy-btn {
            width: 100%;
            justify-content: center;
        }

        .notes-editor-section {
            border-width: 2px;
        }

        .notes-section {
            padding: 2rem 1rem;
        }

        .notes-editor-actions {
            flex-direction: column;
            gap: 0.5rem;
        }

        .notes-action-btn {
            width: 100%;
            justify-content: center;
        }

        .notes-title-input {
            font-size: 0.9375rem;
        }

        .ql-container {
            min-height: 300px;
        }

        .ql-editor {
            padding: 1rem;
            min-height: 300px;
        }

        .ql-toolbar {
            padding: 0.75rem 1rem;
        }

        /* Fix Quill editor on mobile */
        #notesWrapper {
            margin: 1rem 0;
            width: 100%;
            max-width: 100%;
            box-sizing: border-box;
        }

        #notes-editor-container {
            min-height: 250px;
        }

        .ql-container {
            min-height: 200px !important;
            max-height: 300px !important;
            font-size: 14px !important;
        }

        .ql-toolbar {
            overflow-x: auto;
            flex-wrap: nowrap;
            padding: 4px !important;
        }

        .ql-toolbar.ql-snow .ql-formats {
            margin-right: 2px !important;
            margin-bottom: 2px !important;
            display: inline-flex;
        }

        .ql-toolbar.ql-snow button {
            width: 20px !important;
            height: 20px !important;
            padding: 1px !important;
        }

        .ql-toolbar.ql-snow .ql-picker-label {
            padding-left: 2px !important;
            padding-right: 2px !important;
            font-size: 12px !important;
        }

        .ql-toolbar.ql-snow svg {
            width: 14px !important;
            height: 14px !important;
        }


        /* Ensure related videos don't overlap */
        .related-videos-card {
            margin-top: 2rem !important;
            clear: both;
            position: relative;
            z-index: 5;
        }
    }

    @media (max-width: 480px) {
        .lesson-page {
            padding: 0.5rem;
        }


        .lesson-title {
            font-size: 1.125rem;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .lesson-info-card {
            padding: 1rem;
        }

        .lesson-meta {
            gap: 0.5rem;
        }

        .lesson-meta-item {
            padding: 0.375rem 0.75rem;
            font-size: 0.8125rem;
        }

        .lesson-actions {
            flex-direction: column;
        }

        .action-btn-primary,
        .action-btn-secondary {
            justify-content: center;
        }

        .comments-card {
            padding: 1rem;
        }

        .comment {
            padding: 0;
            margin-bottom: 1.25rem;
        }

        .comment-avatar {
            width: 32px;
            height: 32px;
            font-size: 0.75rem;
        }


        .action-buttons-grid {
            gap: 0.375rem;
        }

        .action-btn {
            padding: 0.625rem 0.375rem;
            font-size: 0.6875rem;
            position: relative;
        }

        .action-btn svg {
            width: 18px;
            height: 18px;
        }

        /* Adjust video item layout */
        .video-item {
            flex-direction: column;
            padding: 0.75rem;
        }

        .video-thumbnail {
            width: 100%;
            height: auto;
            aspect-ratio: 16/9;
        }

        .video-info-title {
            -webkit-line-clamp: 2;
        }

        .related-videos-card {
            padding: 1rem;
        }

        .share-platforms {
            grid-template-columns: repeat(3, 1fr);
            gap: 0.75rem;
        }

        .share-platform-icon {
            width: 45px;
            height: 45px;
            font-size: 1.125rem;
        }

        .notes-section {
            padding: 1.5rem 0.75rem;
        }

        /* FIXED: Smaller compact video for very small screens */
        .sticky-video-section.compact {
            width: min(220px, calc(100vw - 2rem));
            max-width: calc(100vw - 2rem);
            bottom: 0.75rem;
            right: 0.75rem;
        }

        .sticky-video-section.compact .video-container {
            transform: none;
            margin-bottom: 0;
        }
    }

    /* Landscape mobile orientation fix */
    @media (max-width: 900px) and (max-height: 500px) {
        .video-container {
            aspect-ratio: 21/9;
        }

        .lesson-info-card {
            padding: 1rem;
        }

        .lesson-title {
            font-size: 1.125rem;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
    }

    /* CSP Compliance utility classes for video player and components */
    .csp-video-card {
        width: 100%;
        height: 100%;
        position: relative;
        cursor: pointer;
    }

    .csp-video-thumb {
        width: 100%;
        height: 100%;
        background-color: #000;
    }

    .csp-img-cover {
        width: 100%;
        height: 100%;
        object-fit: cover;
        display: block;
    }

    .csp-video-preview {
        width: 100%;
        height: 100%;
        position: absolute;
        top: 0;
        left: 0;
        z-index: 2;
    }

    .csp-play-overlay {
        width: 100%;
        height: 100%;
        position: absolute;
        top: 0;
        left: 0;
        z-index: 3;
        display: flex;
        align-items: center;
        justify-content: center;
        background-color: rgba(0, 0, 0, 0.28);
        opacity: 1 !important;
        pointer-events: auto !important;
        cursor: pointer;
        transition: opacity 0.2s ease, background-color 0.2s ease;
    }

    .csp-video-card.playing .csp-play-overlay {
        opacity: 0 !important;
        pointer-events: none !important;
    }

    .csp-video-card:hover .csp-play-overlay {
        background-color: rgba(0, 0, 0, 0.42);
    }

    .csp-play-icon {
        width: 68px;
        height: 68px;
        padding: 18px;
        border-radius: 50%;
        background: rgba(15, 23, 42, 0.78);
        color: white;
        filter: drop-shadow(0 4px 12px rgba(0, 0, 0, 0.4));
        transition: transform 0.2s cubic-bezier(0.175, 0.885, 0.32, 1.275), background-color 0.2s ease;
    }

    .csp-video-card:hover .csp-play-icon {
        transform: scale(1.1);
        background: #2677B8;
    }

    .video-unmute-btn {
        position: absolute;
        top: 14px;
        left: 14px;
        z-index: 12;
        display: none;
        align-items: center;
        gap: 0.45rem;
        background: rgba(15, 23, 42, 0.82);
        color: #ffffff;
        border: 1px solid rgba(255, 255, 255, 0.2);
        backdrop-filter: blur(6px);
        padding: 0.42rem 0.85rem;
        border-radius: 9999px;
        font-size: 0.78rem;
        font-weight: 700;
        cursor: pointer;
        box-shadow: 0 4px 12px rgba(0, 0, 0, 0.25);
        transition: background-color 0.15s ease, transform 0.15s ease;
    }

    .video-unmute-btn.visible {
        display: inline-flex;
    }

    .video-unmute-btn:hover {
        background: #2677B8;
        transform: translateY(-1px);
    }

    .csp-debug-info {
        background: rgba(0, 0, 0, 0.8);
        color: white;
        padding: 8px;
        position: absolute;
        top: 10px;
        left: 10px;
        font-size: 11px;
        border-radius: 4px;
        z-index: 10;
        display: none;
    }

    .csp-error-box {
        background: #ffebee;
        padding: 20px;
        border: 1px solid #f44336;
        border-radius: 5px;
    }

    .csp-error-box-center {
        background: #ffebee;
        padding: 20px;
        border: 1px solid #f44336;
        border-radius: 5px;
        text-align: center;
    }

    .csp-hidden {
        display: none;
    }

    .csp-notes-wrapper {
        display: none;
        margin-top: 1rem;
    }

    .csp-video-auto {
        width: 100%;
        height: auto;
    }

    .csp-video-aspect {
        width: 100%;
        height: 100%;
        aspect-ratio: 16/9;
    }

    .csp-mux-aspect {
        width: 100%;
        aspect-ratio: 16/9;
    }

    .csp-facade-player {
        width: 100%;
        height: 100%;
        position: absolute;
        top: 0;
        left: 0;
    }

    .csp-facade-video-cover {
        width: 100%;
        height: 100%;
        position: absolute;
        top: 0;
        left: 0;
        object-fit: cover;
    }

    /* Pure Black Dark Mode Refinements for Lesson View */
    [data-theme="dark"] .lesson-page {
        background-color: #000000 !important;
    }

    [data-theme="dark"] .lesson-info-card,
    [data-theme="dark"] .comments-card,
    [data-theme="dark"] .related-videos-card,
    [data-theme="dark"] .notes-section,
    [data-theme="dark"] .existing-note,
    [data-theme="dark"] .course-item,
    [data-theme="dark"] .empty-tab,
    [data-theme="dark"] .course-header-card {
        background-color: #000000 !important;
        border: none !important;
        box-shadow: none !important;
    }

    [data-theme="dark"] .filter-bar {
        border-bottom: none !important;
    }

    [data-theme="dark"] .lesson-title,
    [data-theme="dark"] .video-info-title,
    [data-theme="dark"] .video-title,
    [data-theme="dark"] .comments-count,
    [data-theme="dark"] .related-videos-title,
    [data-theme="dark"] .notes-section h4,
    [data-theme="dark"] .existing-note h4 {
        color: #ffffff !important;
    }

    [data-theme="dark"] .video-info-channel,
    [data-theme="dark"] .video-info-meta,
    [data-theme="dark"] .video-meta,
    [data-theme="dark"] .lesson-meta-item,
    [data-theme="dark"] .existing-note p {
        color: #94a3b8 !important;
        /* gray-400 */
    }

    [data-theme="dark"] .comment-input {
        background-color: #16181c !important;
        border-color: #2f3336 !important;
        color: #ffffff !important;
    }

    @media (max-width: 768px) {
        [data-theme="dark"] .comments-card {
            background-color: #0f141c !important;
            border-top: 1px solid #1e293b !important;
            box-shadow: 0 -10px 40px rgba(0, 0, 0, 0.7) !important;
        }

        [data-theme="dark"] .comments-mobile-teaser {
            background-color: #0f141c !important;
            border: 1px solid #1e293b !important;
        }

        [data-theme="dark"] .teaser-heading {
            color: #ffffff !important;
        }

        [data-theme="dark"] .teaser-badge {
            background: #1e293b !important;
            color: #94a3b8 !important;
        }

        [data-theme="dark"] .teaser-snippet.is-empty {
            background: #16181c !important;
            border-color: #1e293b !important;
        }

        [data-theme="dark"] .teaser-snippet.has-comment {
            background: transparent !important;
            border: none !important;
        }

        [data-theme="dark"] .teaser-author {
            color: #f1f5f9 !important;
        }

        [data-theme="dark"] .teaser-comment-text {
            color: #94a3b8 !important;
        }

        [data-theme="dark"] .teaser-mock-input {
            color: #94a3b8 !important;
            font-weight: 500 !important;
        }

        [data-theme="dark"] .teaser-chevron {
            color: #94a3b8 !important;
        }

        [data-theme="dark"] .teaser-comment-text {
            color: #f1f5f9 !important;
            font-weight: 500 !important;
        }

        [data-theme="dark"] .drawer-drag-handle {
            background-color: #475569 !important;
        }

        [data-theme="dark"] .drawer-close-btn {
            background-color: #1e293b !important;
            color: #cbd5e1 !important;
        }

        [data-theme="dark"] .comments-header {
            border-bottom: 1px solid #1e293b !important;
        }

        [data-theme="dark"] .comment-input-container {
            background-color: #0f141c !important;
            border-top: 1px solid #1e293b !important;
        }
    }

    [data-theme="dark"] .action-icon-btn,
    [data-theme="dark"] .action-btn-secondary {
        background-color: #16181c !important;
        border-color: #2f3336 !important;
        color: #ffffff !important;
    }

    [data-theme="dark"] .action-icon-btn:hover,
    [data-theme="dark"] .action-btn-secondary:hover {
        background-color: #2f3336 !important;
        border-color: #4b5563 !important;
    }

    [data-theme="dark"] .video-item:hover {
        background-color: #16181c !important;
    }

    [data-theme="dark"] .video-info-title,
    [data-theme="dark"] .video-info-channel,
    [data-theme="dark"] .video-info-meta {
        color: inherit;
    }

    [data-theme="dark"] .video-item:hover .video-info-title {
        color: #ffffff;
    }

    /* YouTube style description box */
    .lesson-description-container {
        margin-top: 1.5rem;
        padding: 1.25rem;
        background-color: var(--gray-50);
        border-radius: 1rem;
        transition: background-color 0.2s ease;
        position: relative;
    }
    
    .lesson-description-container:hover {
        background-color: var(--gray-100);
    }
    
    [data-theme="dark"] .lesson-description-container {
        background-color: #16181c;
    }
    [data-theme="dark"] .lesson-description-container:hover {
        background-color: #1c1e22;
    }

    .lesson-description-content {
        font-size: 0.9375rem;
        line-height: 1.7;
        color: var(--gray-800);
        overflow: hidden;
        display: -webkit-box;
        -webkit-line-clamp: 5;
        -webkit-box-orient: vertical;
        max-height: 8rem; /* Matches approx 5 lines */
        transition: all 0.3s ease;
    }

    .lesson-description-content.expanded {
        display: block;
        -webkit-line-clamp: unset;
        max-height: none;
    }
    
    .lesson-description-content p {
        margin-bottom: 0.5rem;
    }
    
    .lesson-description-content ul {
        list-style-type: disc;
        margin-left: 1.5rem;
        margin-bottom: 0.5rem;
    }
    
    .lesson-description-content ol {
        list-style-type: decimal;
        margin-left: 1.5rem;
        margin-bottom: 0.5rem;
    }
    
    .lesson-description-content strong {
        font-weight: 600;
    }
    
    .lesson-description-content a {
        color: var(--secondary-blue, #2563eb);
        text-decoration: none;
    }
    
    .lesson-description-content a:hover {
        text-decoration: underline;
    }

    /* W3Schools-like diagram image styling */
    .lesson-description-content img {
        max-width: 100%;
        height: auto;
        display: block;
        margin: 1.5rem auto;
        border-radius: 8px;
        box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -1px rgba(0, 0, 0, 0.06);
        border: 1px solid var(--gray-200);
        background-color: var(--white);
        padding: 0.5rem;
    }

    [data-theme="dark"] .lesson-description-content img {
        border-color: #374151;
        background-color: #1f2937;
    }

    [data-theme="dark"] .lesson-description-content {
        color: #e5e7eb;
    }

    .lesson-description-toggle {
        margin-top: 0.5rem;
        background: none;
        border: none;
        color: var(--gray-900);
        font-weight: 600;
        font-size: 0.875rem;
        cursor: pointer;
        padding: 0;
        text-transform: none;
    }

    [data-theme="dark"] .lesson-description-toggle {
        color: #ffffff;
    }

    .lesson-description-toggle:hover {
        text-decoration: underline;
    }
</style>



<!-- Enhanced Main Layout -->
<div class="lesson-page">
    <!-- Main Content Area -->
    <main class="lesson-main">
        <!-- Enhanced Left Content -->
        <div class="left-content">
            @if(isset($course))
            <!-- Course Content with Tabs -->
            <div class="course-content-section">
                <!-- Course Header -->
                <div class="course-header-card">
                    <h1 class="course-title">{{ $course->title }}</h1>
                    <p class="course-description">{{ $course->description }}</p>

                    <div class="course-meta">
                        <div class="course-meta-item">
                            <svg width="16" height="16" fill="currentColor" viewBox="0 0 24 24">
                                <path
                                    d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.746 0 3.332.477 4.5 1.253v13C19.832 18.477 18.246 18 16.5 18c-1.746 0-3.332.477-4.5 1.253" />
                            </svg>
                            {{ $course->subject }}
                        </div>
                        <div class="course-meta-item">
                            <svg width="16" height="16" fill="currentColor" viewBox="0 0 24 24">
                                <path d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" />
                            </svg>
                            {{ $course->creator->name }}
                        </div>
                        <div class="course-meta-item">
                            <svg width="16" height="16" fill="currentColor" viewBox="0 0 24 24">
                                <path
                                    d="M8 7V3a2 2 0 012-2h4a2 2 0 012 2v4m-6 0h6m-6 0l-2 9a2 2 0 002 2h6a2 2 0 002-2l-2-9" />
                            </svg>
                            {{ $course->grade_level }}
                        </div>
                    </div>

                    <div class="course-stats">
                        <div class="stat-item">
                            <span class="stat-number">{{ $course->videos->count() }}</span>
                            <span class="stat-label">Videos</span>
                        </div>
                        <div class="stat-item">
                            <span class="stat-number">{{ $course->documents->count() }}</span>
                            <span class="stat-label">Documents</span>
                        </div>
                        <div class="stat-item">
                            <span class="stat-number">{{ $course->quizzes->count() }}</span>
                            <span class="stat-label">Quizzes</span>
                        </div>
                    </div>
                </div>

                <!-- Course Content Tabs -->
                <div class="course-tabs">
                    <div class="tab-buttons">
                        <button class="tab-btn active" data-tab="videos">
                            <svg width="16" height="16" fill="currentColor" viewBox="0 0 24 24">
                                <path
                                    d="M15 10l4.553-2.276A1 1 0 0121 8.618v6.764a1 1 0 01-1.447.894L15 14M5 18h8a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v8a2 2 0 002 2z" />
                            </svg>
                            Videos ({{ $course->videos->count() }})
                        </button>
                        <button class="tab-btn" data-tab="documents">
                            <svg width="16" height="16" fill="currentColor" viewBox="0 0 24 24">
                                <path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z" />
                                <polyline points="14,2 14,8 20,8" />
                            </svg>
                            Documents ({{ $course->documents->count() }})
                        </button>
                        <button class="tab-btn" data-tab="quizzes">
                            <svg width="16" height="16" fill="currentColor" viewBox="0 0 24 24">
                                <path
                                    d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                            </svg>
                            Quizzes ({{ $course->quizzes->count() }})
                        </button>
                    </div>

                    <!-- Videos Tab -->
                    <div class="tab-content active" id="videos-tab">
                        @forelse($course->videos as $video)
                        <div class="course-item video-item">
                            <div class="item-thumbnail">
                                <video class="item-video" muted preload="metadata"
                                    poster="{{ secure_asset($video->getThumbnailUrl()) }}">
                                    <source src="{{ secure_asset($video->video_path) }}" type="video/mp4">
                                </video>
                                <div class="play-overlay">
                                    <div class="play-button">
                                        <svg width="24" height="24" fill="currentColor" viewBox="0 0 24 24">
                                            <path d="M8 5v14l11-7z" />
                                        </svg>
                                    </div>
                                </div>
                                <div class="item-duration">{{ $video->duration_seconds ? floor($video->duration_seconds
                                    / 60) . ':' . str_pad($video->duration_seconds % 60, 2, '0', STR_PAD_LEFT) : 'N/A'
                                    }}</div>
                            </div>
                            <div class="item-info">
                                <h4 class="item-title">{{ $video->title }}</h4>
                                <p class="item-description">{{ Str::limit($video->description, 100) }}</p>
                                <div class="item-meta">
                                    <span class="item-views">{{ number_format($video->views ?? 0) }} views</span>
                                    <span class="item-status {{ $video->status }}">{{ ucfirst($video->status) }}</span>
                                </div>
                            </div>
                        </div>
                        @empty
                        <div class="empty-tab">
                            <svg width="48" height="48" fill="currentColor" viewBox="0 0 24 24">
                                <path
                                    d="M15 10l4.553-2.276A1 1 0 0121 8.618v6.764a1 1 0 01-1.447.894L15 14M5 18h8a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v8a2 2 0 002 2z" />
                            </svg>
                            <h3>No videos in this course</h3>
                            <p>Videos will be added to this course soon.</p>
                        </div>
                        @endforelse
                    </div>

                    <!-- Documents Tab -->
                    <div class="tab-content" id="documents-tab">
                        @forelse($course->documents as $document)
                        <div class="course-item document-item">
                            <div class="item-icon">
                                <svg width="32" height="32" fill="currentColor" viewBox="0 0 24 24">
                                    <path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z" />
                                    <polyline points="14,2 14,8 20,8" />
                                </svg>
                            </div>
                            <div class="item-info">
                                <h4 class="item-title">{{ $document->title }}</h4>
                                <p class="item-description">{{ Str::limit($document->description, 100) }}</p>
                                <div class="item-meta">
                                    <span class="item-size">{{ $document->getFormattedFileSize() }}</span>
                                    <span class="item-type">{{ strtoupper($document->file_type ?? 'PDF') }}</span>
                                </div>
                            </div>
                            <div class="item-actions">
                                <a href="{{ route('dashboard.lesson.document', ['lessonId' => \App\Services\UrlObfuscator::encode($document->id), 'type' => 'pdf']) }}"
                                    class="action-btn-small">
                                    <svg width="16" height="16" fill="currentColor" viewBox="0 0 24 24">
                                        <path d="M14 3v4a1 1 0 001 1h4" />
                                        <path d="M17 21H7a2 2 0 01-2-2V5a2 2 0 012-2h7l5 5v11a2 2 0 01-2 2z" />
                                        <path d="M9 9h6" />
                                        <path d="M9 13h6" />
                                        <path d="M9 17h6" />
                                    </svg>
                                    View
                                </a>
                            </div>
                        </div>
                        @empty
                        <div class="empty-tab">
                            <svg width="48" height="48" fill="currentColor" viewBox="0 0 24 24">
                                <path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z" />
                                <polyline points="14,2 14,8 20,8" />
                            </svg>
                            <h3>No documents in this course</h3>
                            <p>Documents will be added to this course soon.</p>
                        </div>
                        @endforelse
                    </div>

                    <!-- Quizzes Tab -->
                    <div class="tab-content" id="quizzes-tab">
                        @forelse($course->quizzes as $quiz)
                        <div class="course-item quiz-item">
                            <div class="item-icon">
                                <svg width="32" height="32" fill="currentColor" viewBox="0 0 24 24">
                                    <path
                                        d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                                </svg>
                            </div>
                            <div class="item-info">
                                <h4 class="item-title">{{ $quiz->title }}</h4>
                                <p class="item-description">{{ Str::limit($quiz->description, 100) }}</p>
                                <div class="item-meta">
                                    <span class="item-questions">{{ $quiz->questions_count ?? 0 }} questions</span>
                                    <span class="item-subject">{{ $quiz->subject }}</span>
                                </div>
                            </div>
                            <div class="item-actions">
                                <a href="{{ route('quiz.instructions', ['quizId' => \App\Services\UrlObfuscator::encode($quiz->id)]) }}"
                                    class="action-btn-small primary">
                                    <svg width="16" height="16" fill="currentColor" viewBox="0 0 24 24">
                                        <path
                                            d="M14.23 12.004a2.236 2.236 0 0 0 .53-1.482 2.236 2.236 0 0 0-.53-1.482l-4.23-2.882a2.236 2.236 0 0 0-2.46 0L3.31 9.04a2.236 2.236 0 0 0 0 3.848l4.23 2.882a2.236 2.236 0 0 0 2.46 0l4.23-2.882z" />
                                    </svg>
                                    Take Quiz
                                </a>
                            </div>
                        </div>
                        @empty
                        <div class="empty-tab">
                            <svg width="48" height="48" fill="currentColor" viewBox="0 0 24 24">
                                <path
                                    d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                            </svg>
                            <h3>No quizzes in this course</h3>
                            <p>Quizzes will be added to this course soon.</p>
                        </div>
                        @endforelse
                    </div>
                </div>
            </div>
            @else
            <!-- Sticky Video Section with scroll-triggered animations -->
            <div class="sticky-video-section" id="stickyVideoSection">
                <button id="closeStickyVideoBtn" class="close-sticky-video-btn" aria-label="Close Video">
                    <svg width="16" height="16" fill="none" stroke="currentColor" stroke-width="2"
                        stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24">
                        <line x1="18" y1="6" x2="6" y2="18"></line>
                        <line x1="6" y1="6" x2="18" y2="18"></line>
                    </svg>
                </button>
                <!-- Enhanced Video Player using VideoFacadeManager -->
                <div class="video-container">
                    <button id="videoUnmuteBtn" type="button" class="video-unmute-btn" aria-label="Unmute lesson video">
                        <i class="fa-solid fa-volume-xmark"></i>
                        <span>Tap to unmute</span>
                    </button>
                    <!-- Video Controls: Theater Mode and Full Screen -->
                    <div class="video-overlay-controls">
                        <button id="theaterModeToggle" type="button" class="video-control-btn" title="Theater mode (t)" aria-label="Toggle Theater Mode">
                            <svg class="theater-default-icon" width="20" height="20" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <rect x="3" y="5" width="18" height="14" rx="2" stroke-width="2" />
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 9h4v6h-4z" />
                            </svg>
                            <svg class="theater-wide-icon" width="20" height="20" fill="none" stroke="currentColor" viewBox="0 0 24 24" style="display: none;">
                                <rect x="3" y="5" width="18" height="14" rx="2" stroke-width="2" />
                                <rect x="7" y="8" width="10" height="8" rx="1" fill="currentColor" stroke-width="0" />
                            </svg>
                        </button>
                        <button id="fullscreenToggle" type="button" class="video-control-btn" title="Full screen (f)" aria-label="Toggle Full Screen">
                            <svg class="enter-fullscreen-icon" width="20" height="20" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 8V4m0 0h4M4 4l5 5m11-1V4m0 0h-4m4 0l-5 5M4 16v4m0 0h4m-4 0l5-5m11 5l-5-5m5 5v-4m0 4h-4" />
                            </svg>
                            <svg class="exit-fullscreen-icon" width="20" height="20" fill="none" stroke="currentColor" viewBox="0 0 24 24" style="display: none;">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 9L4 4m0 0v4m0-4h4m11 5l5-5m0 0v4m0-4h-4M9 15l-5 5m0 0v-4m0 4h4m11-5l5 5m0 0v-4m0 4h-4" />
                            </svg>
                        </button>
                    </div>
                    @php
                    $badgeLevelDisplay = '';
                    if (isset($lesson)) {
                        if (is_object($lesson) && $lesson instanceof \App\Models\Video && isset($lesson->level_display)) {
                            $badgeLevelDisplay = $lesson->level_display;
                        } elseif (is_array($lesson) && !empty($lesson['level_display'])) {
                            $badgeLevelDisplay = $lesson['level_display'];
                        } elseif (isset($selectedLevelGroup)) {
                            $badgeLevelDisplay = ucwords(str_replace('-', ' ', (string)$selectedLevelGroup));
                        }
                    }
                    @endphp
                    <div class="lesson-level-badge mobile-video-badge" id="lessonLevelBadge" style="{{ empty($badgeLevelDisplay) ? 'display: none;' : '' }}">{{ $badgeLevelDisplay }}</div>

                    @if(isset($lesson) && is_object($lesson) && $lesson instanceof \App\Models\Video)
                    @php
                    /** @var \App\Models\Video $lesson */
                    $videoUrl = $lesson->getVideoUrl();
                    $embedHtml = $lesson->getEmbedHtml();
                    Log::info('Video Debug - Model Instance', [
                        'lesson_id' => $lesson->id,
                        'video_url' => $videoUrl,
                        'embed_html_length' => strlen((string)$embedHtml),
                        'video_source' => $lesson->video_source,
                        'status' => $lesson->status,
                        'mux_playback_id' => $lesson->mux_playback_id ?? 'none',
                        'vimeo_id' => $lesson->vimeo_id ?? 'none',
                        'video_path' => $lesson->video_path,
                        'temp_file_path' => $lesson->temp_file_path,
                        'is_temp_expired' => $lesson->isTempExpired()
                    ]);
                    @endphp
                    @if($embedHtml)
                    <!-- Video Player Container for Main Lesson Video -->
                    <div id="lesson-video-player"
                        data-video-id="{{ $lesson->id ?? '' }}" data-video-source="{{ $lesson->video_source ?? '' }}"
                        data-vimeo-id="{{ $lesson->vimeo_id ?? '' }}"
                        data-external-video-id="{{ $lesson->external_video_id ?? '' }}"
                        data-mux-playback-id="{{ $lesson->mux_playback_id ?? '' }}"
                        data-video-path="{{ $videoUrl ?? $lesson->video_path }}" data-title="{{ $lesson->title ?? '' }}" data-lazy="false"
                        class="video-facade-card lesson-main-video csp-video-card">

                        <!-- Video Thumbnail (Poster) -->
                        <div class="video-facade-thumbnail csp-video-thumb">
                            @php
                                $mainLessonThumb = null;
                                if (is_object($lesson) && method_exists($lesson, 'getThumbnailUrl')) {
                                    $mainLessonThumb = $lesson->getThumbnailUrl();
                                }
                                if (empty($mainLessonThumb) || str_contains($mainLessonThumb, 'video-placeholder')) {
                                    if ($lesson->video_source === 'youtube' && !empty($lesson->external_video_id)) {
                                        $mainLessonThumb = "https://img.youtube.com/vi/{$lesson->external_video_id}/maxresdefault.jpg";
                                    } elseif ($lesson->video_source === 'vimeo' && !empty($lesson->vimeo_id)) {
                                        $mainLessonThumb = "https://vumbnail.com/{$lesson->vimeo_id}.jpg";
                                    } elseif ($lesson->video_source === 'mux' && !empty($lesson->mux_playback_id)) {
                                        $mainLessonThumb = "https://image.mux.com/{$lesson->mux_playback_id}/thumbnail.jpg";
                                    }
                                }
                            @endphp
                            <img src="{{ $mainLessonThumb ?: secure_asset('images/video-placeholder.jpg') }}" 
                                alt="{{ $lesson->title ?? 'Video' }}" class="csp-img-cover"
                                data-fallback="/placeholder.svg?height=315&width=560">
                        </div>

                        <!-- Video Preview Container (for hover-to-play) -->
                        <div class="video-preview csp-video-preview"></div>

                        <!-- Play Overlay -->
                        <div class="play-overlay csp-play-overlay">
                            <svg class="play-icon csp-play-icon" fill="currentColor" viewBox="0 0 24 24">
                                <polygon points="5 3 19 12 5 21 5 3" />
                            </svg>
                        </div>

                        <!-- Debug Info (optional) -->
                        <div id="video-debug-info" class="csp-debug-info">
                            <strong>Debug:</strong><br>
                            ID: {{ is_object($lesson) ? ($lesson->id ?? 'N/A') : ($lesson['id'] ?? 'N/A') }}<br>
                            Source: {{ is_object($lesson) ? ($lesson->video_source ?? 'N/A') : ($lesson['video_source'] ?? 'N/A') }}<br>
                            Status: {{ is_object($lesson) ? ($lesson->status ?? 'N/A') : ($lesson['status'] ?? 'N/A') }}
                        </div>
                    </div>
                    @else
                    <div class="csp-error-box">
                        <strong>Error:</strong> No embed HTML generated for this video.
                        <br>Video Source: {{ $lesson->video_source }}
                        <br>Status: {{ $lesson->status }}
                    </div>
                    @endif
                    @else
                    @php
                    $videoSrc = secure_asset($lesson['video_url'] ?? '');
                    $posterSrc = secure_asset($lesson['thumbnail'] ?? '');
                    \Log::info('Video Debug - Array Data', [
                    'lesson_id' => $lesson['id'] ?? 'unknown',
                    'video_url_raw' => $lesson['video_url'] ?? 'none',
                    'thumbnail_raw' => $lesson['thumbnail'] ?? 'none',
                    'video_src_secure' => $videoSrc,
                    'poster_src_secure' => $posterSrc,
                    'lesson_keys' => array_keys($lesson)
                    ]);
                    @endphp
                    @if(!empty($lesson['video_url']))
                    <!-- Video Player Container for Array-based Lesson Video -->
                    <div id="lesson-video-player" class="video-facade-card lesson-main-video csp-video-card"
                        data-video-id="{{ $lesson['id'] ?? 'unknown' }}" 
                        data-video-source="{{ str_contains($lesson['video_url'], 'youtube') || str_contains($lesson['video_url'], 'youtu.be') ? 'youtube' : 
                                            (str_contains($lesson['video_url'], 'vimeo') ? 'vimeo' : 
                                            (str_contains($lesson['video_url'], 'mux') ? 'mux' : 'local')) }}"
                        data-external-video-id="{{ (str_contains($lesson['video_url'], 'youtube') || str_contains($lesson['video_url'], 'youtu.be')) ? preg_replace('/^.*((youtu.be\/)|(v\/)|(\/u\/\w\/)|(embed\/)|(watch\?))\??v?=?([^#&?]*).*/', '$7', $lesson['video_url']) : '' }}"
                        data-vimeo-id="{{ $lesson['vimeo_id'] ?? (str_contains($lesson['video_url'] ?? '', 'vimeo') ? preg_replace('/^.*vimeo\.com\/(?:video\/)?(\d+).*/', '$1', $lesson['video_url']) : '') }}"
                        data-video-path="{{ $lesson['video_url'] ?? '' }}"
                        data-title="{{ $lesson['title'] ?? 'Lesson Video' }}" data-lazy="false">

                        <!-- Video Thumbnail (Poster) -->
                        <div class="video-facade-thumbnail csp-video-thumb">
                            <img src="{{ $posterSrc ?? '' }}" alt="{{ $lesson['title'] ?? 'Lesson Video' }}"
                                class="csp-img-cover" data-fallback="/placeholder.svg?height=315&width=560">
                        </div>

                        <!-- Video Preview Container -->
                        <div class="video-preview csp-video-preview"></div>

                        <!-- Play Overlay -->
                        <div class="play-overlay csp-play-overlay">
                            <svg class="play-icon csp-play-icon" fill="currentColor" viewBox="0 0 24 24">
                                <polygon points="5 3 19 12 5 21 5 3" />
                            </svg>
                        </div>
                    </div>
                    @else
                    <div class="csp-error-box-center">
                        <strong>Video Unavailable</strong>
                        <br>This video is currently being processed or is unavailable.
                    </div>
                    @endif
                    @endif
                </div>

                <!-- Enhanced Lesson Info -->
                <div class="lesson-info-card" id="lessonInfoCard">
                    <div style="display: flex; align-items: center; gap: 0.75rem; flex-wrap: wrap;">
                        <h1 class="lesson-title" id="lessonTitle" style="margin-bottom: 0;">{{ $lesson['title'] ?? 'Living and Non Living organism' }}</h1>
                        <span id="lessonAiBadge" style="font-size: 0.75rem; padding: 2px 8px; border-radius: 999px; font-weight: 500; background: #dbeafe; color: #1e40af; display: {{ (isset($lesson['is_agent_generated']) && $lesson['is_agent_generated']) ? 'inline-flex' : 'none' }}; align-items: center; gap: 0.25rem;">
                            <svg width="12" height="12" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"/></svg>
                            AI Found
                        </span>
                    </div>

                    <div class="lesson-meta-actions-row">
                        <div class="lesson-meta">
                            <div class="lesson-meta-item">
                                <svg width="16" height="16" fill="currentColor" viewBox="0 0 24 24">
                                    <path
                                        d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.746 0 3.332.477 4.5 1.253v13C19.832 18.477 18.246 18 16.5 18c-1.746 0-3.332.477-4.5 1.253" />
                                </svg>
                                <span id="lessonSubjectText">{{ $lesson['subject'] ?? 'Science' }}</span>
                            </div>
                            <div class="lesson-meta-item">
                                <svg width="16" height="16" fill="currentColor" viewBox="0 0 24 24">
                                    <path d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" />
                                </svg>
                                <span id="lessonInstructorText">{{ $lesson['instructor'] ?? 'Prof. Aboagye' }}</span>
                            </div>
                            <div class="lesson-meta-item">
                                <svg width="16" height="16" fill="currentColor" viewBox="0 0 24 24">
                                    <path
                                        d="M8 7V3a2 2 0 012-2h4a2 2 0 012 2v4m-6 0h6m-6 0l-2 9a2 2 0 002 2h6a2 2 0 002-2l-2-9" />
                                </svg>
                                <span id="lessonYearText">{{ $lesson['year'] ?? '2022' }}</span>
                            </div>
                        </div>

                        <div class="lesson-actions">
                            <button class="action-btn-primary">
                                <svg width="18" height="18" fill="currentColor" viewBox="0 0 24 24">
                                    <path d="M19 21l-7-5-7 5V5a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2z" />
                                </svg>
                                Save Lesson
                            </button>
                            <button class="action-btn-secondary">
                                <svg width="18" height="18" fill="currentColor" viewBox="0 0 24 24">
                                    <circle cx="18" cy="5" r="3" />
                                    <circle cx="6" cy="12" r="3" />
                                    <circle cx="18" cy="19" r="3" />
                                    <line x1="8.59" y1="13.51" x2="15.42" y2="17.49" />
                                    <line x1="15.41" y1="6.51" x2="8.59" y2="10.49" />
                                </svg>
                                Share
                            </button>
                        </div>
                    </div>

                    <div class="lesson-description-container" id="lessonDescriptionContainer" style="{{ empty($lesson['description']) ? 'display: none;' : '' }}">
                        <div class="lesson-description-content" id="lessonDescriptionContent">
                            {!! $lesson['description'] ?? '' !!}
                        </div>
                        <button class="lesson-description-toggle" id="lessonDescriptionToggle" style="display: none;">Show more</button>
                    </div>

                </div>
            </div>
            @endif

            <!-- Mobile Social Comments Teaser Banner (Only on mobile <= 768px) -->
            <div class="comments-mobile-teaser" id="commentsMobileTeaser">
                <div class="teaser-header">
                    <div class="teaser-title-row">
                        <span class="teaser-heading">Comments</span>
                        <span class="teaser-badge" id="teaserCommentsCount">0</span>
                    </div>
                    <svg class="teaser-chevron" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                        <polyline points="9 18 15 12 9 6"></polyline>
                    </svg>
                </div>
                <div class="teaser-snippet is-empty" id="teaserSnippet">
                    <div class="teaser-avatar">
                        @auth
                            @if(auth()->user()->avatar_url && !str_contains(auth()->user()->avatar_url, 'ui-avatars.com'))
                            <img src="{{ auth()->user()->avatar_url }}" alt="{{ auth()->user()->name }}">
                            @else
                            {{ auth()->user()->initials }}
                            @endif
                        @else
                            <i class="fas fa-user text-gray-400"></i>
                        @endauth
                    </div>
                    <div class="teaser-mock-input">Add a comment...</div>
                </div>
            </div>

            <!-- Backdrop Overlay for Mobile Drawer -->
            <div class="comments-drawer-backdrop" id="commentsDrawerBackdrop"></div>

            <!-- Enhanced Comments Section (Desktop in-flow, Mobile Bottom Sheet Drawer) -->
            <div class="comments-card" id="commentsCard">
                <!-- Mobile Drawer Drag Handle Bar -->
                <div class="drawer-handle-bar" id="commentsDrawerHandleBar">
                    <div class="drawer-drag-handle" id="commentsDrawerHandle"></div>
                </div>

                <div class="comments-header">
                    <div class="comments-header-left">
                        <span class="comments-count">
                            <span id="commentsCount">0</span> <span id="commentsLabel">Comments</span>
                            <button class="comments-dropdown" id="commentsToggleBtn" aria-label="Toggle comments">
                                <svg class="dropdown-icon" width="16" height="16" fill="currentColor"
                                    viewBox="0 0 24 24">
                                    <path d="M19 9l-7 7-7-7" />
                                </svg>
                            </button>
                        </span>
                    </div>
                    <!-- Mobile Drawer Close Button -->
                    <button type="button" class="drawer-close-btn" id="commentsDrawerCloseBtn" aria-label="Close comments">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                            <line x1="18" y1="6" x2="6" y2="18"></line>
                            <line x1="6" y1="6" x2="18" y2="18"></line>
                        </svg>
                    </button>
                </div>

                <div class="comment-input-container">
                    <div class="comment-avatar">
                        @auth
                            @if(auth()->user()->avatar_url && !str_contains(auth()->user()->avatar_url, 'ui-avatars.com'))
                            <img src="{{ auth()->user()->avatar_url }}" alt="{{ auth()->user()->name }}">
                            @else
                            {{ auth()->user()->initials }}
                            @endif
                        @else
                            <i class="fas fa-user text-gray-400"></i>
                        @endauth
                    </div>
                    <input type="text" class="comment-input" id="commentInput" placeholder="Add a comment..." />
                    <button class="emoji-trigger-btn" id="mainEmojiBtn" type="button" title="Insert Emoji">
                        <svg width="24" height="24" viewBox="0 0 24 24" version="1.1" xmlns="http://www.w3.org/2000/svg">
                            <g stroke="none" stroke-width="1" fill="none" fill-rule="evenodd">
                                <g fill="currentColor" fill-rule="nonzero">
                                    <path d="M17.5,12 C20.5375661,12 23,14.4624339 23,17.5 C23,20.5375661 20.5375661,23 17.5,23 C14.4624339,23 12,20.5375661 12,17.5 C12,14.4624339 14.4624339,12 17.5,12 Z M12.0000002,1.99896738 C17.523704,1.99896738 22.0015507,6.47681407 22.0015507,12.0005179 C22.0015507,12.2637452 21.9913819,12.5245975 21.9714157,12.7827034 C21.5335438,12.3671164 21.0376367,12.012094 20.4972374,11.7307716 C20.3551544,7.16057357 16.6051843,3.49896738 12.0000002,3.49896738 C7.30472352,3.49896738 3.49844971,7.30524119 3.49844971,12.0005179 C3.49844971,16.6060394 7.16059249,20.3562216 11.7317296,20.4979161 C12.0124658,21.0381559 12.3673338,21.5337732 12.7825138,21.9716342 C12.5247521,21.9918733 12.2635668,22.0020684 12.0000002,22.0020684 C6.47629639,22.0020684 1.99844971,17.5242217 1.99844971,12.0005179 C1.99844971,6.47681407 6.47629639,1.99896738 12.0000002,1.99896738 Z M17.5,13.9992349 L17.4101244,14.0072906 C17.2060313,14.0443345 17.0450996,14.2052662 17.0080557,14.4093593 L17,14.4992349 L16.9996498,16.9992349 L14.4976498,17 L14.4077742,17.0080557 C14.2036811,17.0450996 14.0427494,17.2060313 14.0057055,17.4101244 L13.9976498,17.5 L14.0057055,17.5898756 C14.0427494,17.7939687 14.2036811,17.9549004 14.4077742,17.9919443 L14.4976498,18 L17.0006498,17.9992349 L17.0011076,20.5034847 L17.0091633,20.5933603 C17.0462073,20.7974534 17.207139,20.9583851 17.411232,20.995429 L17.5011076,21.0034847 L17.5909833,20.995429 C17.7950763,20.9583851 17.956008,20.7974534 17.993052,20.5933603 L18.0011076,20.5034847 L18.0006498,17.9992349 L20.5045655,18 L20.5944411,17.9919443 C20.7985342,17.9549004 20.9594659,17.7939687 20.9965098,17.5898756 L21.0045655,17.5 L20.9965098,17.4101244 C20.9594659,17.2060313 20.7985342,17.0450996 20.5944411,17.0080557 L20.5045655,17 L17.9996498,16.9992349 L18,14.4992349 L17.9919443,14.4093593 C17.9549004,14.2052662 17.7939687,14.0443345 17.5898756,14.0072906 L17.5,13.9992349 Z M8.46174078,14.7838355 C9.12309331,15.6232213 10.0524954,16.1974014 11.0917655,16.4103066 C11.0312056,16.7638158 11,17.1282637 11,17.5 C11,17.6408778 11.0044818,17.7807089 11.0133105,17.9193584 C9.53812034,17.6766509 8.21128537,16.8896809 7.28351576,15.7121597 C7.02716611,15.3868018 7.08310832,14.9152347 7.40846617,14.6588851 C7.73382403,14.4025354 8.20539113,14.4584777 8.46174078,14.7838355 Z M9.00044779,8.75115873 C9.69041108,8.75115873 10.2497368,9.3104845 10.2497368,10.0004478 C10.2497368,10.6904111 9.69041108,11.2497368 9.00044779,11.2497368 C8.3104845,11.2497368 7.75115873,10.6904111 7.75115873,10.0004478 C7.75115873,9.3104845 8.3104845,8.75115873 9.00044779,8.75115873 Z M15.0004478,8.75115873 C15.6904111,8.75115873 16.2497368,9.3104845 16.2497368,10.0004478 C16.2497368,10.6904111 15.6904111,11.2497368 15.0004478,11.2497368 C14.3104845,11.2497368 13.7511587,10.6904111 13.7511587,10.0004478 C13.7511587,9.3104845 14.3104845,8.75115873 15.0004478,8.75115873 Z"></path>
                                </g>
                            </g>
                        </svg>
                    </button>
                    <div class="emoji-picker-wrapper" id="mainEmojiPickerWrapper" style="top: 100%; right: 0;">
                        <emoji-picker></emoji-picker>
                    </div>
                    <button class="comment-submit-btn" id="commentSubmitBtn">
                        <svg width="16" height="16" fill="currentColor" viewBox="0 0 24 24">
                            <path d="M2.01 21L23 12 2.01 3 2 10l15 2-15 2z" />
                        </svg>
                    </button>
                </div>

                <div class="comments-scroll-body" id="commentsScrollBody">
                    <div class="comments-list" id="commentsList">
                        <div class="loading-comments" id="loadingComments">
                            <div class="loading-spinner"></div>
                            <span>Loading comments...</span>
                        </div>
                    </div>
                </div>
            </div>
    </main>

    <!-- Enhanced Right Sidebar -->
    <aside class="lesson-sidebar">
        <!-- Enhanced Action Buttons -->
        <div class="action-buttons-grid">
            <button class="action-btn action-navigate-btn" id="quizActionBtn"
                data-href="{{ isset($lesson) && !empty($lesson['has_quiz']) ? route('quiz.instructions', ['quizId' => $lesson['encoded_quiz_id']]) : route('quiz.index') }}"
                data-resource-exists="{{ (isset($lesson) && !empty($lesson['has_quiz'])) ? 'true' : 'false' }}"
                data-resource-type="quiz">
                <svg fill="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org">
                    <path
                        d="M19 3h-4.18C14.4 1.84 13.3 1 12 1c-1.3 0-2.4.84-2.82 2H5c-1.1 0-2 .9-2 2v14c0 1.1.9 2 2 2h14c1.1 0 2-.9 2-2V5c0-1.1-.9-2-2-2zm-7 0c.55 0 1 .45 1 1s-.45 1-1 1-1-.45-1-1 .45-1 1-1zm1 14h-2v-2h2v2zm0-4.43c0 .34-.05.62-.16.82-.1.21-.29.41-.57.6-.28.19-.44.33-.49.43-.05.1-.08.27-.08.5h-1.4c0-.42.06-.75.18-.99.12-.24.36-.48.72-.7.24-.16.39-.3.45-.43.06-.13.09-.3.09-.5 0-.31-.08-.55-.25-.72-.17-.17-.42-.26-.74-.26-.35 0-.6.09-.76.27-.15.18-.23.46-.23.85H9c0-.77.21-1.36.63-1.78.43-.41 1.01-.62 1.76-.62.74 0 1.32.2 1.74.6.42.39.63.92.63 1.58-.01.32-.08.61-.22.84l-.01.12z" />
                </svg>
                Quiz
                <div class="document-indicator" id="quiz-indicator" style="{{ (isset($lesson) && !empty($lesson['has_quiz'])) ? 'display: flex;' : 'display: none;' }}">
                    <i class="fas fa-check"></i>
                </div>
            </button>
            <button class="action-btn action-navigate-btn" id="pdfActionBtn"
                data-href="{{ route('dashboard.lesson.document', ['lessonId' => \App\Services\UrlObfuscator::encode($lesson['id']), 'type' => 'pdf']) }}"
                data-resource-type="document">
                <svg fill="currentColor" viewBox="0 0 24 24">
                    <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z" />
                    <polyline points="14,2 14,8 20,8" />
                </svg>
                Document
                <div class="document-indicator csp-hidden" id="pdf-indicator">
                    <i class="fas fa-check"></i>
                </div>
            </button>
            <button class="action-btn action-navigate-btn" id="pptActionBtn"
                data-href="{{ route('dashboard.lesson.document', ['lessonId' => \App\Services\UrlObfuscator::encode($lesson['id']), 'type' => 'ppt']) }}"
                data-resource-type="ppt">
                <svg fill="currentColor" viewBox="0 0 24 24">
                    <rect x="3" y="3" width="18" height="18" rx="2" ry="2" />
                    <line x1="9" y1="9" x2="15" y2="9" />
                    <line x1="9" y1="12" x2="15" y2="12" />
                </svg>
                PPT
                <div class="document-indicator csp-hidden" id="ppt-indicator">
                    <i class="fas fa-check"></i>
                </div>
            </button>
        </div>

        <!-- Enhanced Notes Section -->
        <div class="notes-section" id="notesSection">
            <div class="existing-note" id="notesExistingCard" style="{{ (isset($note) && $note) ? '' : 'display: none;' }}">
                <h4 id="notesExistingTitle">{{ (isset($note) && $note) ? ($note->title ?: 'My Notes') : 'My Notes' }}</h4>
                <p id="notesExistingUpdated">{{ (isset($note) && $note) ? ('Last updated: ' . $note->formatted_updated_at) : '' }}</p>
            </div>
            <button class="add-notes-btn" id="addNotesBtn">
                {{ isset($note) && $note ? 'Edit notes' : 'Add notes' }}
                <svg fill="currentColor" viewBox="0 0 24 24">
                    <circle cx="12" cy="12" r="10" />
                    <line x1="12" y1="8" x2="12" y2="16" />
                    <line x1="8" y1="12" x2="16" y2="12" />
                </svg>
            </button>
        </div>

        <!-- Notes Title Modal -->
        <div class="notes-title-modal-overlay" id="notesTitleModalOverlay">
            <div class="notes-title-modal">
                <div class="notes-title-modal-header">
                    <h3 class="notes-title-modal-title">Name Your Notes</h3>
                    <button class="notes-title-modal-close" id="notesTitleModalClose">
                        <svg width="24" height="24" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>

                <div class="notes-title-modal-body">
                    <p class="notes-title-modal-description">
                        Give your notes a custom title to help you organize and find them later.
                    </p>

                    <div class="notes-title-input-group">
                        <input type="text" class="notes-title-input" id="notesTitleInput"
                            placeholder="Enter notes title..." maxlength="255">
                        <div class="notes-title-suggestions">
                            <button class="notes-title-suggestion-btn" id="notesSuggestionBtn"
                                data-title="{{ Str::slug($lesson['title'] ?? '') }}">
                                Use video title: "{{ Str::limit($lesson['title'] ?? 'Lesson', 30) }}"
                            </button>
                        </div>
                    </div>

                    <div class="notes-title-modal-tip">
                        <svg width="20" height="20" fill="currentColor" viewBox="0 0 24 24">
                            <path
                                d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm-2 15l-5-5 1.41-1.41L10 14.17l7.59-7.59L19 8l-9 9z" />
                        </svg>
                        <span>You can change this title anytime by editing your notes.</span>
                    </div>
                </div>

                <div class="notes-title-modal-footer">
                    <button class="notes-title-modal-btn secondary" id="notesTitleModalSkip">
                        Skip & Continue
                    </button>
                    <button class="notes-title-modal-btn primary" id="notesTitleModalContinue">
                        Continue with Title
                    </button>
                </div>
            </div>
        </div>

        <!-- Notes Wrapper (hidden by default) -->
        <div id="notesWrapper" class="csp-notes-wrapper">
            <!-- Update Mode Selector -->
            <div class="update-mode-selector">
                <label>
                    <input type="radio" name="update_mode" value="replace" checked>
                    Replace existing notes
                </label>
                <label>
                    <input type="radio" name="update_mode" value="append">
                    Add to existing notes
                </label>
            </div>

            <!-- Editor Container -->
            <div id="notes-editor-container">
                <!-- Quill will create its own toolbar inside this div -->
                <div id="notes-editor"></div>
            </div>

            <!-- Editor Action Buttons -->
            <div class="editor-action-buttons d-flex mt-2">
                <button id="closeEditorBtn" class="btn btn-secondary">
                    Close Editor
                </button>
                <button id="saveNotesBtn" class="btn btn-success">
                    Save Notes
                </button>
            </div>
        </div>

        <!-- Enhanced Related Videos -->
        <div class="related-videos-card">
            <h3 class="related-videos-title">Related Lessons</h3>
            <div id="relatedVideosList">
                @if(isset($relatedLessons) && count($relatedLessons) > 0)
                @foreach($relatedLessons as $relatedLesson)
                @include('dashboard.partials.related-lesson-card', ['lesson' => $relatedLesson])
                @endforeach
                @else
                <!-- Sample related videos for demo -->
                @for($i = 1; $i <= 8; $i++) @php $demoLesson=[ 'id'=> "demo-{$i}",
                    'title' => 'Living and non-living organisms',
                    'subject' => 'Science',
                    'instructor' => 'Prof. Aboagye',
                    'year' => '2022',
                    'video_source' => 'vimeo',
                    'vimeo_id' => '76979871',
                    'level_display' => 'Grade 4',
                    'thumbnail' => '/placeholder.svg?height=104&width=180',
                    'access_info' => ['level' => 'full']
                    ];
                    @endphp
                    @include('dashboard.partials.related-lesson-card', ['lesson' => $demoLesson])
                    @endfor
                @endif
            </div>
        </div>
    </aside>
</div>

<!-- Notes Update Mode Education Modal -->
<div class="notes-education-modal-overlay" id="notesEducationModalOverlay">
    <div class="notes-education-modal">
        <div class="notes-education-modal-header">
            <div class="notes-education-modal-icon">
                <svg width="48" height="48" fill="currentColor" viewBox="0 0 24 24">
                    <path
                        d="M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01L12 2z" />
                </svg>
            </div>
            <h3 class="notes-education-modal-title">Smart Notes Saving</h3>
            <button class="notes-education-modal-close" id="notesEducationModalClose">
                <svg width="24" height="24" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                </svg>
            </button>
        </div>

        <div class="notes-education-modal-body">
            <p class="notes-education-modal-description">
                Choose how you want to save your notes for this lesson:
            </p>

            <div class="notes-education-modal-options">
                <div class="notes-education-option">
                    <div class="notes-education-option-header">
                        <input type="radio" disabled checked>
                        <strong>Replace existing notes</strong>
                    </div>
                    <p>Completely replace your current notes with new content. Use this when you want to start fresh.
                    </p>
                </div>

                <div class="notes-education-option">
                    <div class="notes-education-option-header">
                        <input type="radio" disabled>
                        <strong>Add to existing notes</strong>
                    </div>
                    <p>Append new content to your existing notes. Perfect for adding more thoughts or continuing where
                        you left off.</p>
                </div>
            </div>

            <div class="notes-education-modal-tip">
                <svg width="20" height="20" fill="currentColor" viewBox="0 0 24 24">
                    <path
                        d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm-2 15l-5-5 1.41-1.41L10 14.17l7.59-7.59L19 8l-9 9z" />
                </svg>
                <span><strong>Pro tip:</strong> You can always edit your notes later, and this choice only affects how
                    new content is added. Use <kbd>Ctrl+S</kbd> to quickly save!</span>
            </div>
        </div>

        <div class="notes-education-modal-footer">
            <button class="notes-education-modal-btn" id="notesEducationModalGotIt">
                Got it, let's start writing!
            </button>
        </div>
    </div>
</div>

<!-- Share Modal -->
<div class="share-modal-overlay" id="shareModalOverlay">
    <div class="share-modal">
        <div class="share-modal-header">
            <h3 class="share-modal-title">share</h3>
            <button class="share-modal-close" id="shareModalClose">
                <svg width="24" height="24" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                </svg>
            </button>
        </div>

        <div class="share-platforms">
            <div class="share-platform" data-platform="whatsapp">
                <div class="share-platform-icon whatsapp">
                    <svg width="24" height="24" fill="currentColor" viewBox="0 0 24 24">
                        <path
                            d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 005.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893A11.821 11.821 0 0020.885 3.346" />
                    </svg>
                </div>
                <span class="share-platform-name">WhatsApp</span>
            </div>

            <div class="share-platform" data-platform="facebook">
                <div class="share-platform-icon facebook">
                    <svg width="24" height="24" fill="currentColor" viewBox="0 0 24 24">
                        <path
                            d="M24 12.073c0-6.627-5.373-12-12-12s-12 5.373-12 12c0 5.99 4.388 10.954 10.125 11.854v-8.385H7.078v-3.47h3.047V9.43c0-3.007 1.792-4.669 4.533-4.669 1.312 0 2.686.235 2.686.235v2.953H15.83c-1.491 0-1.956.925-1.956 1.874v2.25h3.328l-.532 3.47h-2.796v8.385C19.612 23.027 24 18.062 24 12.073z" />
                    </svg>
                </div>
                <span class="share-platform-name">Facebook</span>
            </div>

            <div class="share-platform" data-platform="email">
                <div class="share-platform-icon email">
                    <svg width="24" height="24" fill="currentColor" viewBox="0 0 24 24">
                        <path
                            d="M20 4H4c-1.1 0-1.99.9-1.99 2L2 18c0 1.1.9 2 2 2h16c1.1 0 2-.9 2-2V6c0-1.1-.9-2-2-2zm0 4l-8 5-8-5V6l8 5 8-5v2z" />
                    </svg>
                </div>
                <span class="share-platform-name">Email</span>
            </div>

            <div class="share-platform" data-platform="instagram">
                <div class="share-platform-icon instagram">
                    <svg width="24" height="24" fill="currentColor" viewBox="0 0 24 24">
                        <path
                            d="M12 2.163c3.204 0 3.584.012 4.85.07 3.252.148 4.771 1.691 4.919 4.919.058 1.265.069 1.645.069 4.849 0 3.205-.012 3.584-.069 4.849-.149 3.225-1.664 4.771-4.919 4.919-1.266.058-1.644.07-4.85.07-3.204 0-3.584-.012-4.849-.07-3.26-.149-4.771-1.699-4.919-4.92-.058-1.265-.07-1.644-.07-4.849 0-3.204.013-3.583.07-4.849.149-3.227 1.664-4.771 4.919-4.919 1.266-.057 1.645-.069 4.849-.069zm0-2.163c-3.259 0-3.667.014-4.947.072-4.358.2-6.78 2.618-6.98 6.98-.059 1.281-.073 1.689-.073 4.948 0 3.259.014 3.668.072 4.948.2 4.358 2.618 6.78 6.98 6.98 1.281.058 1.689.072 4.948.072 3.259 0 3.668-.014 4.948-.072 4.354-.2 6.782-2.618 6.979-6.98.059-1.28.073-1.689.073-4.948 0-3.259-.014-3.667-.072-4.947-.196-4.354-2.617-6.78-6.979-6.98-1.281-.059-1.69-.073-4.949-.073zm0 5.838c-3.403 0-6.162 2.759-6.162 6.162s2.759 6.163 6.162 6.163 6.162-2.759 6.162-6.163c0-3.403-2.759-6.162-6.162-6.162zm0 10.162c-2.209 0-4-1.79-4-4 0-2.209 1.791-4 4-4s4 1.791 4 4c0 2.21-1.791 4-4 4zm6.406-11.845c-.796 0-1.441.645-1.441 1.44s.645 1.44 1.441 1.44c.795 0 1.439-.645 1.439-1.44s-.644-1.44-1.439-1.44z" />
                    </svg>
                </div>
                <span class="share-platform-name">Instagram</span>
            </div>

            <div class="share-platform" data-platform="twitter">
                <div class="share-platform-icon twitter">
                    <svg width="24" height="24" fill="currentColor" viewBox="0 0 24 24">
                        <path
                            d="M23.953 4.57a10 10 0 01-2.825.775 4.958 4.958 0 002.163-2.723c-.951.555-2.005.959-3.127 1.184a4.92 4.92 0 00-8.384 4.482C7.69 8.095 4.067 6.13 1.64 3.162a4.822 4.822 0 00-.666 2.475c0 1.71.87 3.213 2.188 4.096a4.904 4.904 0 01-2.228-.616v.06a4.923 4.923 0 003.946 4.827 4.996 4.996 0 01-2.212.085 4.936 4.936 0 004.604 3.417 9.867 9.867 0 01-6.102 2.105c-.39 0-.779-.023-1.17-.067a13.995 13.995 0 007.557 2.209c9.053 0 13.998-7.496 13.998-13.985 0-.21 0-.42-.015-.63A9.935 9.935 0 0024 4.59z" />
                    </svg>
                </div>
                <span class="share-platform-name">Twitter</span>
            </div>
        </div>

        <div class="share-url-container">
            <input type="text" class="share-url-input" id="shareUrlInput" readonly>
            <button class="share-copy-btn" id="shareCopyBtn">Copy</button>
        </div>
    </div>
</div>

<script nonce="{{ request()->attributes->get('csp_nonce') }}">
    // Mutable context for the currently active lesson (updated on AJAX related-lesson swaps)
    window.currentLessonContext = {
        id: @json($lesson['id'] ?? ''),
        encodedId: @json(isset($lesson['id']) ? \App\Services\UrlObfuscator::encode($lesson['id']) : ''),
        title: @json($lesson['title'] ?? ''),
        slug: @json(\Illuminate\Support\Str::slug($lesson['title'] ?? 'notes')),
        subject: @json($lesson['subject'] ?? 'General'),
        instructor: @json($lesson['instructor'] ?? 'Unknown'),
        year: @json($lesson['year'] ?? date('Y')),
        level: @json($lesson['level'] ?? ''),
        levelGroup: @json($lesson['level_group'] ?? ($selectedLevelGroup ?? 'primary-lower')),
        totalDuration: parseInt(@json($lesson['total_duration'] ?? 300), 10) || 300,
        videoUrl: @json($lesson['video_url'] ?? ''),
        thumbnail: @json($lesson['thumbnail'] ?? ''),
    };
    window.activeNotesManager = null;
    window.notesEditorHooks = null;

    // Backward-compatible getter for default note title
    function getDefaultNoteTitle() {
        return window.currentLessonContext?.slug || 'notes';
    }

    let notesQuill = null;

    // Global constants and functions for the rich text editor
    const MAX_CHARS = 1000;

    // Global function for character count updates
    function updateCharCount() {
        if (!quillEditor || !document.querySelector('.notes-character-count')) return;

        const text = quillEditor.getText();
        const charCount = text.length;
        const charCountElement = document.querySelector('.notes-character-count');

        charCountElement.textContent = `${charCount}/${MAX_CHARS}`;

        // Update styling based on character count
        charCountElement.classList.remove('warning', 'error');

        if (charCount > MAX_CHARS * 0.9) {
            charCountElement.classList.add('warning');
        }
        if (charCount > MAX_CHARS) {
            charCountElement.classList.add('error');
        }
    }

    // Scroll tracking variables for mobile video section
    let lastScrollY = 0;
    let isScrollingDown = false;
    let scrollThreshold = 130; // Pixels to scroll before triggering compact mode (matches filter bar height)

    document.addEventListener('DOMContentLoaded', function () {
        document.body.classList.remove('drawer-lock-scroll');

        // Initialize core UI immediately without waiting for external Quill CDN
        if (typeof window.initializeMainLessonVideo === 'function') {
            window.initializeMainLessonVideo();
        }
        initializeAll();

        // Initialize Quill-dependent notes editor when Quill is ready
        if (typeof Quill !== 'undefined') {
            initializeNotesEditor();
        } else {
            const manualScript = document.createElement('script');
            manualScript.src = 'https://cdn.quilljs.com/1.3.7/quill.min.js';
            manualScript.onload = () => initializeNotesEditor();
            manualScript.onerror = () => console.warn('Quill failed to load; notes editor unavailable.');
            document.head.appendChild(manualScript);
        }
    });

    // Test basic Quill functionality (removed to prevent orphaned toolbars)

    // Initialize Mobile Search Toggle
    function initializeSearchToggle() {
        const filterBar = document.getElementById('filterBar');
        const searchToggleBtn = document.getElementById('searchToggleBtn');
        const searchInput = document.getElementById('searchInput');
        const searchBox = document.getElementById('searchBox');

        if (!searchToggleBtn) return;

        // Toggle search on button click
        searchToggleBtn.addEventListener('click', (e) => {
            e.preventDefault();
            filterBar.classList.toggle('search-active');

            // Focus search input when opened
            if (filterBar.classList.contains('search-active')) {
                setTimeout(() => {
                    searchInput?.focus();
                }, 100);
            }
        });

        // Close search when clicking outside
        document.addEventListener('click', (e) => {
            if (filterBar.classList.contains('search-active')) {
                const isClickInSearchBox = searchBox?.contains(e.target);
                const isClickOnToggle = searchToggleBtn.contains(e.target);

                if (!isClickInSearchBox && !isClickOnToggle) {
                    filterBar.classList.remove('search-active');
                }
            }
        });

        // Close search on Escape key
        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape' && filterBar.classList.contains('search-active')) {
                filterBar.classList.remove('search-active');
            }
        });
    }


    function initializeAll() {
        // Initialize all functionality independently of Quill
        initializeFilters();
        initializeComments();
        initializeActionButtons();
        initializeShareModal();
        initializeSaveLesson();
        initializeSearch();
        initializeVideoItems();
        initializeVideoCards(); // Add hover-to-play functionality for related videos
        initializeKeyboardShortcuts();
        initializeCommentsToggle();
        initializeMobileVideoScroll();
        initializeCourseTabs();
        checkDocumentAvailability();
        initializeVideoProgressTracking();
        initializeSearchToggle(); // Initialize mobile search toggle
        initializeVideoControls();
    }

    /**
     * Initialize main lesson video player with policy-compliant muted autoplay and one-click unmute.
     * Supports YouTube, Vimeo, Mux, and Local HTML5 video sources, plus click-to-play fallback.
     */
    window.initializeMainLessonVideo = function(options = {}) {
        const mainCard = document.querySelector('.lesson-main-video');
        if (!mainCard) return;

        const overlay = mainCard.querySelector('.play-overlay, .csp-play-overlay');
        const thumbnail = mainCard.querySelector('.video-facade-thumbnail, .csp-video-thumb');
        const preview = mainCard.querySelector('.video-preview, .csp-video-preview');
        const unmuteBtn = document.getElementById('videoUnmuteBtn');

        if (!preview) return;

        // Bind click-to-play fallback on overlay/card before player mounts
        if (!mainCard.dataset.playClickBound) {
            mainCard.dataset.playClickBound = 'true';
            mainCard.addEventListener('click', (e) => {
                if (e.target.closest('.video-overlay-controls, .video-unmute-btn')) return;
                if (mainCard.dataset.playerInitialized !== 'true') {
                    window.initializeMainLessonVideo({ unmuted: true });
                } else {
                    const existingMedia = preview.querySelector('video, mux-player');
                    if (existingMedia && existingMedia.paused && typeof existingMedia.play === 'function') {
                        existingMedia.play().catch(() => {});
                    }
                }
            });
        }

        if (mainCard.dataset.playerInitialized === 'true') return;

        const videoSource = mainCard.dataset.videoSource;
        let externalVideoId = mainCard.dataset.externalVideoId;
        let vimeoId = mainCard.dataset.vimeoId;
        const muxPlaybackId = mainCard.dataset.muxPlaybackId;
        const videoPath = mainCard.dataset.videoPath;

        if (!externalVideoId && videoSource === 'youtube' && videoPath) {
            const ytMatch = videoPath.match(/(?:youtu\.be\/|youtube\.com\/(?:watch\?(?:.*&)?v=|embed\/|v\/|shorts\/))([^#&?]+)/);
            if (ytMatch) externalVideoId = ytMatch[1];
        }
        if (!vimeoId && videoSource === 'vimeo' && videoPath) {
            const vimeoMatch = videoPath.match(/vimeo\.com\/(?:video\/)?(\d+)/);
            if (vimeoMatch) vimeoId = vimeoMatch[1];
        }

        const startMuted = !options.unmuted;
        let playerEl = null;

        if (videoSource === 'youtube' && externalVideoId) {
            const iframe = document.createElement('iframe');
            const muteParam = startMuted ? '&mute=1' : '';
            iframe.id = `yt-player-${mainCard.dataset.videoId || 'main'}-${Date.now()}`;
            iframe.src = `https://www.youtube.com/embed/${externalVideoId}?autoplay=1${muteParam}&playsinline=1&rel=0&modestbranding=1&enablejsapi=1&origin=${encodeURIComponent(window.location.origin)}`;
            iframe.allow = 'autoplay; encrypted-media; fullscreen; picture-in-picture';
            iframe.allowFullscreen = true;
            iframe.frameBorder = '0';
            iframe.style.cssText = 'width:100%;height:100%;position:absolute;top:0;left:0;z-index:4;';
            preview.appendChild(iframe);
            playerEl = iframe;
        } else if (videoSource === 'vimeo' && vimeoId) {
            const iframe = document.createElement('iframe');
            const mutedParam = startMuted ? '&muted=1' : '';
            iframe.src = `https://player.vimeo.com/video/${vimeoId}?autoplay=1${mutedParam}&playsinline=1&dnt=1&title=0&byline=0&portrait=0&badge=0&buttons.embed=0&buttons.share=0&buttons.like=0`;
            iframe.allow = 'autoplay; fullscreen; picture-in-picture';
            iframe.allowFullscreen = true;
            iframe.frameBorder = '0';
            iframe.style.cssText = 'width:100%;height:100%;position:absolute;top:0;left:0;z-index:4;';
            preview.appendChild(iframe);
            playerEl = iframe;
        } else if (videoSource === 'mux' && muxPlaybackId) {
            const muxPlayer = document.createElement('mux-player');
            muxPlayer.setAttribute('playback-id', muxPlaybackId);
            muxPlayer.setAttribute('stream-type', 'on-demand');
            muxPlayer.setAttribute('playsinline', '');
            muxPlayer.setAttribute('autoplay', '');
            muxPlayer.autoplay = true;
            muxPlayer.muted = startMuted;
            if (startMuted) muxPlayer.setAttribute('muted', '');
            muxPlayer.style.cssText = 'width:100%;height:100%;position:absolute;top:0;left:0;z-index:4;background:#000;';
            preview.appendChild(muxPlayer);
            playerEl = muxPlayer;
        } else if (videoPath) {
            const video = document.createElement('video');
            video.src = videoPath;
            video.controls = true;
            video.playsInline = true;
            video.autoplay = true;
            video.muted = startMuted;
            video.style.cssText = 'width:100%;height:100%;position:absolute;top:0;left:0;z-index:4;object-fit:contain;background:#000;';
            preview.appendChild(video);
            playerEl = video;

            video.play().catch((err) => {
                console.warn('Autoplay prevented for local video, showing play overlay:', err);
                mainCard.classList.remove('playing');
                if (overlay) overlay.style.display = 'flex';
            });
        }

        if (!playerEl) {
            return;
        }

        mainCard.dataset.playerInitialized = 'true';

        if (overlay) overlay.style.display = 'none';
        if (thumbnail) thumbnail.style.opacity = '0';
        preview.style.opacity = '1';
        mainCard.classList.add('playing');

        if (unmuteBtn) {
            if (startMuted) {
                unmuteBtn.classList.add('visible');
            }

            if (!unmuteBtn.dataset.bound) {
                unmuteBtn.dataset.bound = 'true';
                unmuteBtn.addEventListener('click', (e) => {
                    e.stopPropagation();

                    const activeSource = mainCard.dataset.videoSource;
                    const activeEl = preview.querySelector('iframe, video, mux-player');
                    if (!activeEl) return;

                    if (activeSource === 'youtube') {
                        if (typeof videoProgressTracker !== 'undefined' && videoProgressTracker?.youtubePlayer?.unMute) {
                            videoProgressTracker.youtubePlayer.unMute();
                            videoProgressTracker.youtubePlayer.setVolume(100);
                        } else if (activeEl.contentWindow) {
                            activeEl.contentWindow.postMessage('{"event":"command","func":"unMute","args":""}', '*');
                            activeEl.contentWindow.postMessage('{"event":"command","func":"setVolume","args":[100]}', '*');
                        }
                    } else if (activeSource === 'vimeo') {
                        const vPlayer = (typeof videoProgressTracker !== 'undefined' && videoProgressTracker?.vimeoPlayer)
                            ? videoProgressTracker.vimeoPlayer
                            : (typeof Vimeo !== 'undefined' ? new Vimeo.Player(activeEl) : null);
                        if (vPlayer) {
                            vPlayer.setMuted(false).catch(() => {});
                            vPlayer.setVolume(1).catch(() => {});
                        }
                    } else {
                        activeEl.muted = false;
                        activeEl.volume = 1;
                    }

                    unmuteBtn.classList.remove('visible');
                });
            }
        }

        window.dispatchEvent(new CustomEvent('mainVideoStarted', {
            detail: { source: videoSource, element: playerEl }
        }));
    };

    function initializeVideoControls() {
        initializeTheaterMode();
        initializeFullscreen();
    }

    // Backward compatibility alias
    function initializeFocusMode() {
        initializeTheaterMode();
    }

    function initializeTheaterMode() {
        const toggle = document.getElementById('theaterModeToggle') || document.getElementById('focusModeToggle');
        const lessonPage = document.querySelector('.lesson-page');
        
        if (!toggle || !lessonPage) return;

        const updateTheaterUI = (isTheater) => {
            const defaultIcon = toggle.querySelector('.theater-default-icon');
            const wideIcon = toggle.querySelector('.theater-wide-icon');
            if (defaultIcon && wideIcon) {
                defaultIcon.style.display = isTheater ? 'none' : 'block';
                wideIcon.style.display = isTheater ? 'block' : 'none';
            }
            toggle.title = isTheater ? 'Default view (t)' : 'Theater mode (t)';
            toggle.setAttribute('aria-label', toggle.title);
        };

        // Check for saved preference
        const savedTheater = localStorage.getItem('theaterMode') === 'true' || localStorage.getItem('focusMode') === 'true';
        if (savedTheater) {
            lessonPage.classList.add('focus-mode');
            updateTheaterUI(true);
        }

        toggle.addEventListener('click', (e) => {
            e.stopPropagation();
            const isTheater = lessonPage.classList.toggle('focus-mode');
            localStorage.setItem('theaterMode', isTheater);
            localStorage.setItem('focusMode', isTheater);
            updateTheaterUI(isTheater);
            
            // Re-trigger resize events for players if needed
            window.dispatchEvent(new Event('resize'));
        });
    }

    function initializeFullscreen() {
        const toggle = document.getElementById('fullscreenToggle');
        const videoContainer = document.querySelector('.video-container');
        if (!toggle || !videoContainer) return;

        let isPseudoFullscreen = false;

        const isNativeFullscreen = () => {
            return !!(
                document.fullscreenElement ||
                document.webkitFullscreenElement ||
                document.mozFullScreenElement ||
                document.msFullscreenElement
            );
        };

        const isFullscreenActive = () => {
            const videoEl = videoContainer.querySelector('video');
            const hasVideoFs = !!(videoEl && videoEl.webkitDisplayingFullscreen);
            return isNativeFullscreen() || hasVideoFs || isPseudoFullscreen;
        };

        const updateFullscreenUI = () => {
            const isFs = isFullscreenActive();
            const enterIcon = toggle.querySelector('.enter-fullscreen-icon');
            const exitIcon = toggle.querySelector('.exit-fullscreen-icon');

            if (isFs) {
                if (enterIcon) enterIcon.style.display = 'none';
                if (exitIcon) exitIcon.style.display = 'block';
                toggle.title = 'Exit full screen (f)';
                toggle.setAttribute('aria-label', 'Exit full screen');
            } else {
                if (enterIcon) enterIcon.style.display = 'block';
                if (exitIcon) exitIcon.style.display = 'none';
                toggle.title = 'Full screen (f)';
                toggle.setAttribute('aria-label', 'Full screen');
            }

            window.dispatchEvent(new Event('resize'));
        };

        let controlsHideTimeout = null;
        const overlayControls = videoContainer.querySelector('.video-overlay-controls');

        const showControlsBriefly = () => {
            if (!overlayControls) return;
            overlayControls.classList.add('visible');
            clearTimeout(controlsHideTimeout);
            controlsHideTimeout = setTimeout(() => {
                if (!overlayControls.matches(':hover') && !overlayControls.contains(document.activeElement)) {
                    overlayControls.classList.remove('visible');
                }
            }, 3000);
        };

        const enablePseudoFullscreen = () => {
            isPseudoFullscreen = true;
            videoContainer.classList.add('is-fullscreen');
            document.body.classList.add('video-pseudo-fullscreen');
            updateFullscreenUI();
            showControlsBriefly();
        };

        const disablePseudoFullscreen = () => {
            isPseudoFullscreen = false;
            videoContainer.classList.remove('is-fullscreen');
            document.body.classList.remove('video-pseudo-fullscreen');
            updateFullscreenUI();
        };

        const toggleFullscreen = async () => {
            try {
                const videoEl = videoContainer.querySelector('video');

                if (!isFullscreenActive()) {
                    // 1. Try standard Fullscreen API on container (Desktop & Android Chrome)
                    if (videoContainer.requestFullscreen) {
                        await videoContainer.requestFullscreen();
                    } else if (videoContainer.webkitRequestFullscreen) {
                        await videoContainer.webkitRequestFullscreen();
                    } else if (videoContainer.mozRequestFullScreen) {
                        await videoContainer.mozRequestFullScreen();
                    } else if (videoContainer.msRequestFullscreen) {
                        await videoContainer.msRequestFullscreen();
                    } else if (videoEl && typeof videoEl.webkitEnterFullscreen === 'function') {
                        // 2. iOS Safari iPhone native video fullscreen
                        videoEl.webkitEnterFullscreen();
                    } else {
                        // 3. CSS Viewport Fallback (iOS Safari iPhone with iframes or when Fullscreen API is blocked)
                        enablePseudoFullscreen();
                    }
                } else {
                    // Exiting fullscreen
                    if (isNativeFullscreen()) {
                        if (document.exitFullscreen) {
                            await document.exitFullscreen();
                        } else if (document.webkitExitFullscreen) {
                            await document.webkitExitFullscreen();
                        } else if (document.mozCancelFullScreen) {
                            await document.mozCancelFullScreen();
                        } else if (document.msExitFullscreen) {
                            await document.msExitFullscreen();
                        }
                    } else if (videoEl && videoEl.webkitDisplayingFullscreen && typeof videoEl.webkitExitFullscreen === 'function') {
                        videoEl.webkitExitFullscreen();
                    } else {
                        disablePseudoFullscreen();
                    }
                }
            } catch (err) {
                console.warn('Standard fullscreen rejected, activating viewport fullscreen:', err);
                if (!isPseudoFullscreen) {
                    enablePseudoFullscreen();
                } else {
                    disablePseudoFullscreen();
                }
            }
        };

        toggle.addEventListener('click', (e) => {
            e.stopPropagation();
            toggleFullscreen();
        });

        // Double click/tap on video container to toggle fullscreen (like YouTube)
        videoContainer.addEventListener('dblclick', (e) => {
            if (e.target.closest('button') || e.target.closest('input') || e.target.closest('a')) return;
            toggleFullscreen();
        });

        videoContainer.addEventListener('mousemove', () => {
            if (isFullscreenActive()) {
                showControlsBriefly();
            }
        });

        // Touch support on mobile / iPhone
        videoContainer.addEventListener('touchstart', (e) => {
            if (e.target.closest('.video-overlay-controls')) return;
            showControlsBriefly();
        }, { passive: true });

        // Handle Escape key for CSS pseudo-fullscreen
        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape' && isPseudoFullscreen) {
                disablePseudoFullscreen();
            }
        });

        // Cross-browser fullscreen change events
        const handleNativeFullscreenChange = () => {
            if (!isNativeFullscreen()) {
                isPseudoFullscreen = false;
                videoContainer.classList.remove('is-fullscreen');
                document.body.classList.remove('video-pseudo-fullscreen');
            }
            updateFullscreenUI();
        };

        ['fullscreenchange', 'webkitfullscreenchange', 'mozfullscreenchange', 'MSFullscreenChange'].forEach(evt => {
            document.addEventListener(evt, handleNativeFullscreenChange);
        });

        // Hook iOS video element fullscreen events
        const hookVideoFsEvents = (vEl) => {
            if (!vEl) return;
            vEl.addEventListener('webkitbeginfullscreen', updateFullscreenUI);
            vEl.addEventListener('webkitendfullscreen', updateFullscreenUI);
        };

        const existingVideo = videoContainer.querySelector('video');
        if (existingVideo) hookVideoFsEvents(existingVideo);

        window.addEventListener('mainVideoStarted', (e) => {
            if (e.detail && e.detail.element && e.detail.element.tagName === 'VIDEO') {
                hookVideoFsEvents(e.detail.element);
            }
        });
    }

    // Optimized hover-to-play functionality following YouTube/Netflix pattern
    function initializeVideoCards() {
        let hoverTimer = null;
        let activePlayer = null;
        let hasPreconnected = false;

        // Mobile detection - Using modern pointer queries with legacy touch fallback
        const isMobile = window.matchMedia("(pointer: coarse)").matches || 'ontouchstart' in window;

        document.querySelectorAll('.hover-video-card:not(.lesson-main-video)').forEach(card => {
            if (card.dataset.hoverBound === 'true') return;
            card.dataset.hoverBound = 'true';

            if (!isMobile) {
                // Desktop: hover with debounce
                card.addEventListener('mouseenter', () => {
                    hoverTimer = setTimeout(() => {
                        activatePreview(card);
                    }, 250); // prevents accidental hover
                });

                card.addEventListener('mouseleave', () => {
                    clearTimeout(hoverTimer);
                    deactivatePreview(card);
                });
            }
        });

        function activatePreview(card) {
            if (!card || card.classList.contains('lesson-main-video')) return;
            if (card.dataset.loaded === 'true') return;

            // Kill previous preview on related cards only (never touch main lesson player)
            if (activePlayer) {
                activePlayer.pause();
                activePlayer = null;
                document.querySelectorAll('.hover-video-card:not(.lesson-main-video) .video-preview').forEach(p => p.innerHTML = '');
                document.querySelectorAll('.hover-video-card:not(.lesson-main-video)').forEach(c => c.dataset.loaded = 'false');
            }

            const videoId = card.dataset.vimeoId || card.dataset.externalVideoId;
            const videoSource = card.dataset.videoSource;
            const preview = card.querySelector('.video-preview');

            if (!videoId) return; // No video to preview

            // Preconnect to Vimeo on first hover
            if (!hasPreconnected && (videoSource === 'vimeo' || videoSource === 'youtube')) {
                const link = document.createElement('link');
                link.rel = 'preconnect';
                link.href = videoSource === 'vimeo' ? 'https://player.vimeo.com' : 'https://www.youtube.com';
                document.head.appendChild(link);
                hasPreconnected = true;
            }

            if (videoSource === 'vimeo') {
                const iframe = document.createElement('iframe');
                iframe.src = `https://player.vimeo.com/video/${videoId}?autoplay=1&muted=1&background=1`;
                iframe.allow = 'autoplay';
                iframe.loading = 'lazy';
                iframe.frameBorder = '0';
                iframe.style.width = '100%';
                iframe.style.height = '100%';
                iframe.style.position = 'absolute';
                iframe.style.top = '0';
                iframe.style.left = '0';
                iframe.style.pointerEvents = 'none';

                preview.appendChild(iframe);

                activePlayer = new Vimeo.Player(iframe);
            } else if (videoSource === 'youtube') {
                const iframe = document.createElement('iframe');
                iframe.src = `https://www.youtube.com/embed/${videoId}?autoplay=1&mute=1&controls=0&modestbranding=1&rel=0&showinfo=0&loop=1&playlist=${videoId}`;
                iframe.allow = 'autoplay';
                iframe.loading = 'lazy';
                iframe.frameBorder = '0';
                iframe.style.width = '100%';
                iframe.style.height = '100%';
                iframe.style.position = 'absolute';
                iframe.style.top = '0';
                iframe.style.left = '0';
                iframe.style.pointerEvents = 'none';

                preview.appendChild(iframe);

                // For YouTube, we can't easily get a player instance, so we'll handle cleanup differently
                activePlayer = { pause: () => { }, element: iframe };
            }

            card.dataset.loaded = 'true';
        }

        function deactivatePreview(card) {
            if (!card || card.classList.contains('lesson-main-video')) return;
            card.dataset.loaded = 'false';

            const preview = card.querySelector('.video-preview');
            if (preview) {
                preview.innerHTML = ''; // destroy iframe
            }

            if (activePlayer) {
                activePlayer.pause();
                activePlayer = null;
            }
        }

        if (!window.videoCardsGlobalsBound) {
            window.videoCardsGlobalsBound = true;

            // Handle lesson link clicks
            document.addEventListener('click', function (e) {
                if (e.target.closest('.lesson-link')) {
                    e.preventDefault();
                    const link = e.target.closest('.lesson-link');
                    const lessonId = link.getAttribute('data-lesson-id');
                    if (lessonId) {
                        window.location.href = `/dashboard/lesson/${lessonId}`;
                    }
                }
            });

            // Set periodic ping to keep session alive
            setInterval(() => {
                if (document.visibilityState === 'visible') {
                    fetch('/ping', {
                        method: 'POST',
                        headers: {
                            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                            'Accept': 'application/json'
                        }
                    });
                }
            }, 300000); // 5 minutes
        }
    }

    // Enhanced mobile video scroll functionality
    function initializeMobileVideoScroll() {
        if (window.innerWidth <= 768) {
            const stickyVideoSection = document.getElementById('stickyVideoSection');
            if (!stickyVideoSection) return;

            // Create a static wrapper to observe, ensuring it stays in the document flow
            // and doesn't shrink when stickyVideoSection becomes position:fixed
            const wrapper = document.createElement('div');
            wrapper.id = 'stickyVideoWrapper';
            stickyVideoSection.parentNode.insertBefore(wrapper, stickyVideoSection);
            wrapper.appendChild(stickyVideoSection);

            // Set the wrapper's minimum height to prevent layout jumps when video goes fixed
            const updateWrapperHeight = () => {
                if (!stickyVideoSection.classList.contains('compact')) {
                    wrapper.style.minHeight = stickyVideoSection.offsetHeight + 'px';
                }
            };

            // Initial set and brief delay to ensure styles are computed
            setTimeout(updateWrapperHeight, 100);

            const observer = new IntersectionObserver((entries) => {
                entries.forEach(entry => {
                    // If the static wrapper is scrolling up and out of view (top bound crossed)
                    if (!entry.isIntersecting && entry.boundingClientRect.top < 0) {
                        if (!stickyVideoSection.classList.contains('compact') && stickyVideoSection.dataset.userClosed !== 'true') {
                            updateWrapperHeight(); // Lock the height
                            stickyVideoSection.classList.add('compact');
                        }
                    } else {
                        // Wrapper is back in view (scrolling down or at top)
                        stickyVideoSection.classList.remove('compact');
                    }
                });
            }, {
                root: null,
                threshold: 0
            });

            observer.observe(wrapper);

            // Add listener for close button
            const closeStickyBtn = document.getElementById('closeStickyVideoBtn');
            if (closeStickyBtn) {
                closeStickyBtn.addEventListener('click', (e) => {
                    e.preventDefault();
                    e.stopPropagation();
                    stickyVideoSection.classList.remove('compact');
                    stickyVideoSection.dataset.userClosed = 'true';
                });
            }

            // Observe the static wrapper, not the element that changes position
            observer.observe(wrapper);
        }

        // Clean up compact state on resize to desktop
        window.addEventListener('resize', function () {
            if (window.innerWidth > 768) {
                const stickyVideoSection = document.getElementById('stickyVideoSection');
                if (stickyVideoSection) stickyVideoSection.classList.remove('compact');
            }
        });
    }


    // Enhanced filter functionality
    function initializeFilters() {
        const filterButtons = document.querySelectorAll('.filter-button');
        filterButtons.forEach(button => {
            button.addEventListener('click', function () {
                filterButtons.forEach(btn => btn.classList.remove('active'));
                this.classList.add('active');
            });
        });
    }

    // Function to enhance emoji picker with YouTube-style hover effect (Global scope)
    function applyEmojiPickerHoverEffect(picker) {
        if (!picker) return;
        
        picker.addEventListener('mousemove', e => {
            // The shadowRoot might not be available immediately if the component is still loading
            const searchInput = picker.shadowRoot ? picker.shadowRoot.querySelector('input') : null;
            if (!searchInput) return;

            // Save the original placeholder on first hover
            if (!searchInput.dataset.originalPlaceholder) {
                searchInput.dataset.originalPlaceholder = searchInput.getAttribute('placeholder') || 'Search';
            }

            const path = e.composedPath();
            
            // Find the first element in the path that represents an emoji button
            const targetEl = path.find(el => {
                if (!el || !el.getAttribute) return false;
                
                const role = el.getAttribute('role');
                if (role === 'tab') return false; // Ignore navigation tabs
                
                const hasLabel = el.getAttribute('title') || el.getAttribute('aria-label');
                const isEmojiButton = el.tagName === 'BUTTON' || (el.part && el.part.contains('emoji')) || role === 'menuitem';
                
                return hasLabel && isEmojiButton;
            });
            
            if (targetEl) {
                const emojiName = targetEl.getAttribute('title') || targetEl.getAttribute('aria-label');
                if (emojiName) {
                    // Clean and format the name (e.g., "grinning face emoji" -> "Grinning face")
                    const cleanName = emojiName.replace(/emoji$/i, '').trim();
                    const formattedName = cleanName.charAt(0).toUpperCase() + cleanName.slice(1);
                    
                    if (searchInput.getAttribute('placeholder') !== formattedName) {
                        searchInput.setAttribute('placeholder', formattedName);
                    }
                    return;
                }
            }
            
            // If not hovering over an emoji, restore original placeholder
            if (searchInput.getAttribute('placeholder') !== searchInput.dataset.originalPlaceholder) {
                searchInput.setAttribute('placeholder', searchInput.dataset.originalPlaceholder);
            }
        });
        
        picker.addEventListener('mouseleave', () => {
            const searchInput = picker.shadowRoot ? picker.shadowRoot.querySelector('input') : null;
            if (searchInput && searchInput.dataset.originalPlaceholder) {
                searchInput.setAttribute('placeholder', searchInput.dataset.originalPlaceholder);
            }
        });
    }

    // Enhanced comment interactions
    let activeBroadcastLessonId = null;

    function initializeComments() {
        const commentInput = document.getElementById('commentInput');
        const commentSubmitBtn = document.getElementById('commentSubmitBtn');

        // Load comments immediately so counts, mobile teaser, and list are ready right away
        if (window.currentLessonContext?.id) {
            loadComments();
        }

        // Initialize real-time comment broadcasting
        initializeCommentBroadcasting();

        // Emoji Picker Logic for Main Input
        const mainEmojiBtn = document.getElementById('mainEmojiBtn');
        const mainEmojiWrapper = document.getElementById('mainEmojiPickerWrapper');
        const mainEmojiPicker = mainEmojiWrapper ? mainEmojiWrapper.querySelector('emoji-picker') : null;

        if (mainEmojiBtn && mainEmojiWrapper && mainEmojiPicker) {
            applyEmojiPickerHoverEffect(mainEmojiPicker);

            mainEmojiBtn.addEventListener('click', function (e) {
                e.preventDefault();
                e.stopPropagation();
                const isOpening = !mainEmojiWrapper.classList.contains('active');
                document.querySelectorAll('.emoji-picker-wrapper.active').forEach(p => p.classList.remove('active'));
                if (isOpening) {
                    mainEmojiWrapper.classList.add('active');
                }
            });

            mainEmojiWrapper.addEventListener('click', function (e) {
                e.stopPropagation();
            });

            mainEmojiPicker.addEventListener('emoji-click', event => {
                const unicode = event.detail?.unicode || event.detail?.emoji?.unicode || (typeof event.detail?.emoji === 'string' ? event.detail.emoji : '');
                if (!unicode) return;
                const cursorPosition = (typeof commentInput.selectionStart === 'number' && commentInput.selectionStart >= 0) ? commentInput.selectionStart : commentInput.value.length;
                const textBeforeCursor = commentInput.value.substring(0, cursorPosition);
                const textAfterCursor = commentInput.value.substring(cursorPosition, commentInput.value.length);
                
                commentInput.value = textBeforeCursor + unicode + textAfterCursor;
                commentInput.focus();
                
                // Trigger input event to show submit button
                commentInput.dispatchEvent(new Event('input', { bubbles: true }));
                
                // Move cursor after inserted emoji
                const newCursorPos = cursorPosition + unicode.length;
                commentInput.setSelectionRange(newCursorPos, newCursorPos);

                // Auto-close picker on selection
                if (mainEmojiWrapper) mainEmojiWrapper.classList.remove('active');
            });
        }

        // Unified emoji picker handler via event delegation
        // Handles BOTH toggling pickers open/closed AND closing on outside click
        document.addEventListener('click', (e) => {
            const clickedEmojiBtn = e.target.closest('.emoji-trigger-btn');
            
            if (clickedEmojiBtn) {
                // User clicked an emoji trigger button — toggle its sibling picker
                e.preventDefault();
                e.stopPropagation();
                
                const wrapper = clickedEmojiBtn.closest('.comment-input-container, .inline-edit-container, .inline-reply-container');
                if (!wrapper) return;
                
                const targetPicker = wrapper.querySelector('.emoji-picker-wrapper');
                if (!targetPicker) return;
                
                const isOpening = !targetPicker.classList.contains('active');
                
                // Close ALL open pickers first
                document.querySelectorAll('.emoji-picker-wrapper.active').forEach(picker => {
                    picker.classList.remove('active');
                });
                
                // Then open the target one (if it wasn't already open)
                if (isOpening) {
                    targetPicker.classList.add('active');
                }
            } else if (!e.target.closest('.emoji-picker-wrapper') && !e.target.closest('emoji-picker')) {
                // User clicked outside any picker and any trigger — close all
                document.querySelectorAll('.emoji-picker-wrapper.active').forEach(picker => {
                    picker.classList.remove('active');
                });
            }
        });

        // Show submit button when typing
        if (commentInput) {
            commentInput.addEventListener('input', function () {
                if (this.value.trim().length > 0) {
                    commentSubmitBtn.style.display = 'block';
                } else {
                    commentSubmitBtn.style.display = 'none';
                }
            });

            // Submit comment on Enter key
            commentInput.addEventListener('keypress', function (e) {
                if (e.key === 'Enter' && !e.shiftKey) {
                    e.preventDefault();
                    const parentId = this.dataset.parentId || null;
                    submitComment(parentId);
                }
            });
        }

        // Submit comment button click
        if (commentSubmitBtn) {
            commentSubmitBtn.addEventListener('click', () => {
                const parentId = commentInput.dataset.parentId || null;
                submitComment(parentId);
            });
        }
    }

    // Load comments from server
    function loadComments(explicitLessonId = null) {
        const lessonId = explicitLessonId || window.currentLessonContext?.id || '';
        const commentsList = document.getElementById('commentsList');

        if (!lessonId || !commentsList) {
            console.error('No lesson ID available for comments');
            return;
        }

        const requestUrl = `/dashboard/lesson/${lessonId}/comments`;

        fetch(requestUrl, {
            method: 'GET',
            headers: {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest'
            }
        })
            .then(response => {
                if (!response.ok) {
                    throw new Error(`HTTP ${response.status}: ${response.statusText}`);
                }
                return response.json();
            })
            .then(data => {
                if (String(window.currentLessonContext?.id) !== String(lessonId)) {
                    return; // Discard stale response after quick lesson switch
                }
                if (data.success) {
                    applyCommentsToUI(data.comments, data.total_count);
                } else {
                    commentsList.innerHTML = '<div class="error-message">Failed to load comments: ' + (data.message || 'Unknown error') + '</div>';
                }
            })
            .catch(error => {
                console.error('Error loading comments:', error);
                commentsList.innerHTML = '<div class="error-message">Failed to load comments: ' + error.message + '</div>';
            });
    }

    function applyCommentsToUI(comments, totalCount) {
        const safeComments = Array.isArray(comments) ? comments : [];
        const resolvedCount = Number.isFinite(Number(totalCount)) ? Number(totalCount) : safeComments.length;
        renderComments(safeComments);
        const countEl = document.getElementById('commentsCount');
        const labelEl = document.getElementById('commentsLabel');
        const teaserCount = document.getElementById('teaserCommentsCount');
        if (countEl) countEl.textContent = resolvedCount;
        if (labelEl) labelEl.textContent = resolvedCount == 1 ? 'Comment' : 'Comments';
        if (teaserCount) teaserCount.textContent = resolvedCount;
        updateTeaserSnippet(safeComments);
    }

    // Render comments in the UI
    function renderComments(comments) {
        const commentsList = document.getElementById('commentsList');

        if (comments.length === 0) {
            commentsList.innerHTML = '<div class="no-comments">No comments yet. Be the first to comment!</div>';
            return;
        }

        const currentUserId = {{ auth()->id() ?? 'null' }};
        const commentsHtml = comments.map(comment => `
                <div class="comment" data-comment-id="${comment.id}">
                    <div class="comment-avatar">
                        ${comment.user.avatar && !comment.user.avatar.includes('ui-avatars.com')
                ? `<img src="${comment.user.avatar}" alt="${comment.user.name}">`
                : comment.user.initials}
                    </div>
                    <div class="comment-content">
                        <div class="comment-header">
                            <span class="comment-author">${comment.user.name}</span>
                            <span class="comment-time">${comment.time_ago}</span>
                            ${comment.is_edited ? '<span class="comment-edited-badge">(edited)</span>' : ''}
                        </div>
                        <p class="comment-text">${comment.content}</p>
                        <div class="comment-actions">
                            <button class="comment-action like-btn ${comment.user_action === 'like' ? 'active' : ''}" data-action="like" data-comment-id="${comment.id}">
                                <i class="${comment.user_action === 'like' ? 'fa-solid' : 'fa-regular'} fa-thumbs-up"></i>
                                <span class="comment-like-count">${comment.likes_count}</span>
                            </button>
                            <button class="comment-action dislike-btn ${comment.user_action === 'dislike' ? 'active' : ''}" data-action="dislike" data-comment-id="${comment.id}">
                                <i class="${comment.user_action === 'dislike' ? 'fa-solid' : 'fa-regular'} fa-thumbs-down"></i>
                                <span class="comment-dislike-count">${comment.dislikes_count}</span>
                            </button>
                            <button class="comment-action reply-btn" data-comment-id="${comment.id}">
                                Reply
                            </button>
                            ${comment.user.id === currentUserId ? `
                                <button class="comment-action comment-edit-btn" data-comment-id="${comment.id}">
                                    <i class="fa-regular fa-pen-to-square"></i> Edit
                                </button>
                            ` : ''}
                        </div>
                        ${comment.replies && comment.replies.length > 0 ? `
                            <button class="replies-toggle-btn" data-comment-id="${comment.id}">
                                <svg width="14" height="14" fill="currentColor" viewBox="0 0 24 24"><path d="M7 10l5 5 5-5z"/></svg>
                                ${comment.replies.length === 1 ? 'View 1 reply' : `View ${comment.replies.length} replies`}
                            </button>
                            <div class="comment-replies collapsed" data-replies-for="${comment.id}">
                                ${comment.replies.map(reply => `
                                    <div class="comment reply" data-comment-id="${reply.id}">
                                        <div class="comment-avatar">
                                            ${reply.user.avatar && !reply.user.avatar.includes('ui-avatars.com')
                        ? `<img src="${reply.user.avatar}" alt="${reply.user.name}">`
                        : reply.user.initials}
                                        </div>
                                        <div class="comment-content">
                                            <div class="comment-header">
                                                <span class="comment-author">${reply.user.name}</span>
                                                <span class="comment-time">${reply.time_ago}</span>
                                                ${reply.is_edited ? '<span class="comment-edited-badge">(edited)</span>' : ''}
                                            </div>
                                            <p class="comment-text">${reply.content}</p>
                                            <div class="comment-actions">
                                                <button class="comment-action like-btn ${reply.user_action === 'like' ? 'active' : ''}" data-action="like" data-comment-id="${reply.id}">
                                                    <i class="${reply.user_action === 'like' ? 'fa-solid' : 'fa-regular'} fa-thumbs-up"></i>
                                                    <span class="comment-like-count">${reply.likes_count}</span>
                                                </button>
                                                <button class="comment-action dislike-btn ${reply.user_action === 'dislike' ? 'active' : ''}" data-action="dislike" data-comment-id="${reply.id}">
                                                    <i class="${reply.user_action === 'dislike' ? 'fa-solid' : 'fa-regular'} fa-thumbs-down"></i>
                                                    <span class="comment-dislike-count">${reply.dislikes_count}</span>
                                                </button>
                                                ${reply.user.id === currentUserId ? `
                                                    <button class="comment-action comment-edit-btn" data-comment-id="${reply.id}">
                                                        <i class="fa-regular fa-pen-to-square"></i> Edit
                                                    </button>
                                                ` : ''}
                                            </div>
                                        </div>
                                    </div>
                                `).join('')}
                            </div>
                        ` : ''}
                    </div>
                </div>
            `).join('');

        commentsList.innerHTML = commentsHtml;

        // Add event listeners for comment actions
        attachCommentEventListeners();
    }

    // Submit a new comment
    function submitComment(parentId = null) {
        @guest
        if (window.openGuestTrackingModal) {
            window.openGuestTrackingModal('Sign up for a free account to join the discussion and share comments.');
            return;
        }
        @endguest

        const commentInput = document.getElementById('commentInput');
        const commentText = commentInput.value.trim();
        const lessonId = window.currentLessonContext?.id || '';

        if (!commentText || !lessonId) return;

        const submitBtn = document.getElementById('commentSubmitBtn');
        const originalContent = submitBtn.innerHTML;

        // Show loading state
        submitBtn.innerHTML = '<div class="loading-spinner"></div>';
        submitBtn.disabled = true;

        fetch(`/dashboard/lesson/${lessonId}/comment`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
            },
            body: JSON.stringify({
                comment: commentText,
                parent_id: parentId
            })
        })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    commentInput.value = '';
                    commentInput.placeholder = 'Add a comment...';
                    delete commentInput.dataset.parentId;
                    submitBtn.style.display = 'none';
                    loadComments(); // Reload comments to show the new one
                    showSuccessMessage('Comment posted successfully!');
                } else {
                    alert(data.message || 'Failed to post comment');
                }
            })
            .catch(error => {
                console.error('Error posting comment:', error);
                alert('Failed to post comment. Please try again.');
            })
            .finally(() => {
                submitBtn.innerHTML = originalContent;
                submitBtn.disabled = false;
            });
    }

    // Attach event listeners to comment actions
    function attachCommentEventListeners() {
        // Like/dislike buttons (skip already-bound)
        document.querySelectorAll('.like-btn:not([data-bound]), .dislike-btn:not([data-bound])').forEach(btn => {
            btn.setAttribute('data-bound', 'true');
            btn.addEventListener('click', function () {
                const commentId = this.dataset.commentId;
                const action = this.dataset.action;
                const commentElement = this.closest('.comment');
                const likeBtn = commentElement.querySelector('.like-btn');
                const dislikeBtn = commentElement.querySelector('.dislike-btn');

                fetch(`/dashboard/comment/${commentId}/like`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
                    },
                    body: JSON.stringify({ action: action })
                })
                    .then(response => response.json())
                    .then(data => {
                        if (data.success) {
                            // Update the counts
                            const likeCount = likeBtn.querySelector('.comment-like-count');
                            const dislikeCount = dislikeBtn.querySelector('.comment-dislike-count');

                            if (likeCount) likeCount.textContent = data.likes_count;
                            if (dislikeCount) dislikeCount.textContent = data.dislikes_count;

                            // Update active states based on user action
                            likeBtn.classList.toggle('active', data.user_action === 'like');
                            dislikeBtn.classList.toggle('active', data.user_action === 'dislike');

                            // Toggle icon classes (regular vs solid)
                            const likeIcon = likeBtn.querySelector('i');
                            const dislikeIcon = dislikeBtn.querySelector('i');

                            if (data.user_action === 'like') {
                                likeIcon.classList.replace('fa-regular', 'fa-solid');
                                dislikeIcon.classList.replace('fa-solid', 'fa-regular');
                            } else if (data.user_action === 'dislike') {
                                dislikeIcon.classList.replace('fa-regular', 'fa-solid');
                                likeIcon.classList.replace('fa-solid', 'fa-regular');
                            } else {
                                // Action removed (unliked/undisliked)
                                likeIcon.classList.replace('fa-solid', 'fa-regular');
                                dislikeIcon.classList.replace('fa-solid', 'fa-regular');
                            }

                            // Visual feedback
                            this.style.transform = 'scale(1.1)';
                            setTimeout(() => {
                                this.style.transform = '';
                            }, 200);
                        }
                    })
                    .catch(error => console.error('Error updating comment:', error));
            });
        });

        // Edit buttons (skip already-bound)
        document.querySelectorAll('.comment-edit-btn:not([data-bound])').forEach(btn => {
            btn.setAttribute('data-bound', 'true');
            btn.addEventListener('click', function () {
                const commentId = this.dataset.commentId;
                const commentEl = this.closest('.comment');
                const commentContent = commentEl.querySelector('.comment-content');
                const commentTextEl = commentContent.querySelector('.comment-text');
                const commentActionsEl = commentContent.querySelector('.comment-actions');
                const currentText = commentTextEl.textContent;

                // Remove any existing inline edit/reply inputs
                document.querySelectorAll('.inline-edit-container, .inline-reply-container').forEach(el => el.remove());

                // Hide the original text and actions
                commentTextEl.style.display = 'none';
                commentActionsEl.style.display = 'none';

                // Create inline edit container
                const editContainer = document.createElement('div');
                editContainer.className = 'inline-edit-container';
                editContainer.innerHTML = `
                    <div class="inline-edit-box">
                        <textarea class="inline-edit-input" rows="2" placeholder="Edit your comment..."></textarea>
                        <div class="inline-edit-footer">
                            <div class="inline-edit-footer-left">
                                <button class="emoji-trigger-btn inline-emoji-btn" type="button" title="Insert Emoji">
                                    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                        <circle cx="12" cy="12" r="10"></circle>
                                        <path d="M8 14s1.5 2 4 2 4-2 4-2"></path>
                                        <line x1="9" y1="9" x2="9.01" y2="9"></line>
                                        <line x1="15" y1="9" x2="15.01" y2="9"></line>
                                    </svg>
                                </button>
                                <div class="emoji-picker-wrapper" style="top: 100%; left: 0;">
                                    <emoji-picker></emoji-picker>
                                </div>
                            </div>
                            <div class="inline-edit-actions">
                                <button class="inline-edit-cancel" type="button">Cancel</button>
                                <button class="inline-edit-save" type="button" disabled>Save</button>
                            </div>
                        </div>
                    </div>
                `;

                // Insert after the header
                commentTextEl.insertAdjacentElement('afterend', editContainer);

                const editInput = editContainer.querySelector('.inline-edit-input');
                editInput.value = currentText;
                setTimeout(() => {
                    editInput.style.height = 'auto';
                    editInput.style.height = Math.max(54, editInput.scrollHeight) + 'px';
                }, 20);
                editInput.addEventListener('input', function () {
                    this.style.height = 'auto';
                    this.style.height = Math.max(54, this.scrollHeight) + 'px';
                });

                const saveBtn = editContainer.querySelector('.inline-edit-save');
                const cancelBtn = editContainer.querySelector('.inline-edit-cancel');
                const editEmojiBtn = editContainer.querySelector('.emoji-trigger-btn');
                const editEmojiWrapper = editContainer.querySelector('.emoji-picker-wrapper');
                const editEmojiPicker = editContainer.querySelector('.emoji-picker-wrapper emoji-picker');

                // Direct emoji button toggle for reliability
                editEmojiBtn?.addEventListener('click', function (e) {
                    e.preventDefault();
                    e.stopPropagation();
                    const isOpening = !editEmojiWrapper.classList.contains('active');
                    document.querySelectorAll('.emoji-picker-wrapper.active').forEach(p => p.classList.remove('active'));
                    if (isOpening) {
                        editEmojiWrapper.classList.add('active');
                    }
                });

                editEmojiWrapper?.addEventListener('click', function (e) {
                    e.stopPropagation();
                });

                // Emoji Picker - hover effect and emoji insertion
                if (editEmojiPicker) {
                    applyEmojiPickerHoverEffect(editEmojiPicker);
                }

                editEmojiPicker?.addEventListener('emoji-click', event => {
                    const unicode = event.detail?.unicode || event.detail?.emoji?.unicode || (typeof event.detail?.emoji === 'string' ? event.detail.emoji : '');
                    if (!unicode) return;
                    const cursorPosition = (typeof editInput.selectionStart === 'number' && editInput.selectionStart >= 0) ? editInput.selectionStart : editInput.value.length;
                    const textBeforeCursor = editInput.value.substring(0, cursorPosition);
                    const textAfterCursor = editInput.value.substring(cursorPosition, editInput.value.length);
                    
                    editInput.value = textBeforeCursor + unicode + textAfterCursor;
                    editInput.focus();
                    const newCursorPos = cursorPosition + unicode.length;
                    editInput.setSelectionRange(newCursorPos, newCursorPos);
                    editInput.dispatchEvent(new Event('input', { bubbles: true }));

                    if (editEmojiWrapper) editEmojiWrapper.classList.remove('active');
                });

                editInput.focus();
                // Move cursor to end
                editInput.setSelectionRange(editInput.value.length, editInput.value.length);

                // Enable/disable save based on whether input has text
                editInput.addEventListener('input', function () {
                    saveBtn.disabled = this.value.trim().length === 0;
                });

                // Cancel edit
                const handleCancel = (e) => {
                    e.preventDefault();
                    e.stopPropagation();
                    if (editEmojiWrapper) editEmojiWrapper.classList.remove('active');
                    editContainer.remove();
                    commentTextEl.style.display = '';
                    commentActionsEl.style.display = '';
                };
                cancelBtn.addEventListener('click', handleCancel);
                cancelBtn.addEventListener('touchend', handleCancel);

                // Save edit
                const handleSave = (e) => {
                    e.preventDefault();
                    e.stopPropagation();
                    if (saveBtn.disabled) return;
                    if (editEmojiWrapper) editEmojiWrapper.classList.remove('active');
                    submitCommentEdit(commentId, editInput, editContainer, commentTextEl, commentActionsEl);
                };
                saveBtn.addEventListener('click', handleSave);
                saveBtn.addEventListener('touchend', handleSave);

                // Save on Enter
                editInput.addEventListener('keypress', function (e) {
                    if (e.key === 'Enter' && !e.shiftKey) {
                        e.preventDefault();
                        if (this.value.trim().length > 0) {
                            if (editEmojiWrapper) editEmojiWrapper.classList.remove('active');
                            submitCommentEdit(commentId, editInput, editContainer, commentTextEl, commentActionsEl);
                        }
                    }
                });

                // Cancel on Escape
                editInput.addEventListener('keydown', function (e) {
                    if (e.key === 'Escape') {
                        editContainer.remove();
                        commentTextEl.style.display = '';
                        commentActionsEl.style.display = '';
                    }
                });
            });
        });

        // Replies toggle buttons (skip already-bound)
        document.querySelectorAll('.replies-toggle-btn:not([data-bound])').forEach(btn => {
            btn.setAttribute('data-bound', 'true');
            btn.addEventListener('click', function () {
                const commentId = this.dataset.commentId;
                const repliesContainer = document.querySelector(`.comment-replies[data-replies-for="${commentId}"]`);
                if (!repliesContainer) return;

                const isCollapsed = repliesContainer.classList.contains('collapsed');
                repliesContainer.classList.toggle('collapsed');
                this.classList.toggle('expanded', isCollapsed);

                const replyCount = repliesContainer.querySelectorAll('.comment.reply').length;
                const label = replyCount === 1 ? '1 reply' : `${replyCount} replies`;
                // Update button text (keep the SVG)
                this.innerHTML = `
                    <svg width="14" height="14" fill="currentColor" viewBox="0 0 24 24"><path d="M7 10l5 5 5-5z"/></svg>
                    ${isCollapsed ? `Hide ${label}` : `View ${label}`}
                `;
                if (isCollapsed) {
                    this.classList.add('expanded');
                } else {
                    this.classList.remove('expanded');
                }
            });
        });

        // Reply buttons (skip already-bound)
        document.querySelectorAll('.reply-btn:not([data-bound])').forEach(btn => {
            btn.setAttribute('data-bound', 'true');
            btn.addEventListener('click', function () {
                const commentId = this.dataset.commentId;
                const commentEl = this.closest('.comment');
                const commentContent = commentEl.querySelector('.comment-content');

                // Remove any existing inline reply inputs
                document.querySelectorAll('.inline-reply-container').forEach(el => el.remove());

                // Get current user avatar info
                const mainAvatar = document.querySelector('.comment-input-container .comment-avatar');
                const avatarHtml = mainAvatar ? mainAvatar.innerHTML : '';

                // Create inline reply container
                const replyContainer = document.createElement('div');
                replyContainer.className = 'inline-reply-container';
                replyContainer.innerHTML = `
                    <div class="comment-avatar">${avatarHtml}</div>
                    <input type="text" class="inline-reply-input" placeholder="Add a reply..." autofocus />
                    <button class="emoji-trigger-btn inline-emoji-btn" type="button" title="Insert Emoji">
                        <svg width="24" height="24" viewBox="0 0 24 24" version="1.1" xmlns="http://www.w3.org/2000/svg">
                            <g stroke="none" stroke-width="1" fill="none" fill-rule="evenodd">
                                <g fill="currentColor" fill-rule="nonzero">
                                    <path d="M17.5,12 C20.5375661,12 23,14.4624339 23,17.5 C23,20.5375661 20.5375661,23 17.5,23 C14.4624339,23 12,20.5375661 12,17.5 C12,14.4624339 14.4624339,12 17.5,12 Z M12.0000002,1.99896738 C17.523704,1.99896738 22.0015507,6.47681407 22.0015507,12.0005179 C22.0015507,12.2637452 21.9913819,12.5245975 21.9714157,12.7827034 C21.5335438,12.3671164 21.0376367,12.012094 20.4972374,11.7307716 C20.3551544,7.16057357 16.6051843,3.49896738 12.0000002,3.49896738 C7.30472352,3.49896738 3.49844971,7.30524119 3.49844971,12.0005179 C3.49844971,16.6060394 7.16059249,20.3562216 11.7317296,20.4979161 C12.0124658,21.0381559 12.3673338,21.5337732 12.7825138,21.9716342 C12.5247521,21.9918733 12.2635668,22.0020684 12.0000002,22.0020684 C6.47629639,22.0020684 1.99844971,17.5242217 1.99844971,12.0005179 C1.99844971,6.47681407 6.47629639,1.99896738 12.0000002,1.99896738 Z M17.5,13.9992349 L17.4101244,14.0072906 C17.2060313,14.0443345 17.0450996,14.2052662 17.0080557,14.4093593 L17,14.4992349 L16.9996498,16.9992349 L14.4976498,17 L14.4077742,17.0080557 C14.2036811,17.0450996 14.0427494,17.2060313 14.0057055,17.4101244 L13.9976498,17.5 L14.0057055,17.5898756 C14.0427494,17.7939687 14.2036811,17.9549004 14.4077742,17.9919443 L14.4976498,18 L17.0006498,17.9992349 L17.0011076,20.5034847 L17.0091633,20.5933603 C17.0462073,20.7974534 17.207139,20.9583851 17.411232,20.995429 L17.5011076,21.0034847 L17.5909833,20.995429 C17.7950763,20.9583851 17.956008,20.7974534 17.993052,20.5933603 L18.0011076,20.5034847 L18.0006498,17.9992349 L20.5045655,18 L20.5944411,17.9919443 C20.7985342,17.9549004 20.9594659,17.7939687 20.9965098,17.5898756 L21.0045655,17.5 L20.9965098,17.4101244 C20.9594659,17.2060313 20.7985342,17.0450996 20.5944411,17.0080557 L20.5045655,17 L17.9996498,16.9992349 L18,14.4992349 L17.9919443,14.4093593 C17.9549004,14.2052662 17.7939687,14.0443345 17.5898756,14.0072906 L17.5,13.9992349 Z M8.46174078,14.7838355 C9.12309331,15.6232213 10.0524954,16.1974014 11.0917655,16.4103066 C11.0312056,16.7638158 11,17.1282637 11,17.5 C11,17.6408778 11.0044818,17.7807089 11.0133105,17.9193584 C9.53812034,17.6766509 8.21128537,16.8896809 7.28351576,15.7121597 C7.02716611,15.3868018 7.08310832,14.9152347 7.40846617,14.6588851 C7.73382403,14.4025354 8.20539113,14.4584777 8.46174078,14.7838355 Z M9.00044779,8.75115873 C9.69041108,8.75115873 10.2497368,9.3104845 10.2497368,10.0004478 C10.2497368,10.6904111 9.69041108,11.2497368 9.00044779,11.2497368 C8.3104845,11.2497368 7.75115873,10.6904111 7.75115873,10.0004478 C7.75115873,9.3104845 8.3104845,8.75115873 9.00044779,8.75115873 Z M15.0004478,8.75115873 C15.6904111,8.75115873 16.2497368,9.3104845 16.2497368,10.0004478 C16.2497368,10.6904111 15.6904111,11.2497368 15.0004478,11.2497368 C14.3104845,11.2497368 13.7511587,10.6904111 13.7511587,10.0004478 C13.7511587,9.3104845 14.3104845,8.75115873 15.0004478,8.75115873 Z"></path>
                                </g>
                            </g>
                        </svg>
                    </button>
                    <div class="emoji-picker-wrapper" style="bottom: 100%; right: 0;">
                        <emoji-picker></emoji-picker>
                    </div>
                    <div class="inline-reply-actions">
                        <button class="inline-reply-cancel" type="button">Cancel</button>
                        <button class="inline-reply-submit" type="button">Reply</button>
                    </div>
                `;

                commentContent.appendChild(replyContainer);

                // Get elements early for safety
                const replyInput = replyContainer.querySelector('.inline-reply-input');
                const replySubmitBtn = replyContainer.querySelector('.inline-reply-submit');
                const replyCancelBtn = replyContainer.querySelector('.inline-reply-cancel');

                if (!replyInput || !replySubmitBtn || !replyCancelBtn) {
                    console.error('Failed to find reply form elements', { replyInput, replySubmitBtn, replyCancelBtn });
                    return;
                }

                // Focus input
                setTimeout(() => replyInput.focus(), 50);

                // Enable/disable submit based on input
                replyInput.addEventListener('input', function () {
                    if (this.value.trim().length > 0) {
                        replySubmitBtn.classList.add('active');
                    } else {
                        replySubmitBtn.classList.remove('active');
                    }
                });

                // Cancel reply
                const handleReplyCancel = (e) => {
                    e.preventDefault();
                    e.stopPropagation();
                    if (replyEmojiWrapper) replyEmojiWrapper.classList.remove('active');
                    replyContainer.remove();
                };
                replyCancelBtn.addEventListener('click', handleReplyCancel);
                replyCancelBtn.addEventListener('touchend', handleReplyCancel);

                // Submit reply
                const handleReplySubmit = (e) => {
                    e.preventDefault();
                    e.stopPropagation();
                    if (replyInput.value.trim().length > 0) {
                        if (replyEmojiWrapper) replyEmojiWrapper.classList.remove('active');
                        submitInlineReply(commentId, replyInput, replyContainer);
                    }
                };
                replySubmitBtn.addEventListener('click', handleReplySubmit);
                replySubmitBtn.addEventListener('touchend', handleReplySubmit);

                // Submit on Enter
                replyInput.addEventListener('keypress', function (e) {
                    if (e.key === 'Enter' && !e.shiftKey) {
                        e.preventDefault();
                        if (this.value.trim().length > 0) {
                            submitInlineReply(commentId, replyInput, replyContainer);
                        }
                    }
                });

                // Emoji Picker
                const replyEmojiBtn = replyContainer.querySelector('.emoji-trigger-btn');
                const replyEmojiWrapper = replyContainer.querySelector('.emoji-picker-wrapper');
                const replyEmojiPicker = replyContainer.querySelector('.emoji-picker-wrapper emoji-picker');

                replyEmojiBtn?.addEventListener('click', function (e) {
                    e.preventDefault();
                    e.stopPropagation();
                    const isOpening = !replyEmojiWrapper.classList.contains('active');
                    document.querySelectorAll('.emoji-picker-wrapper.active').forEach(p => p.classList.remove('active'));
                    if (isOpening) {
                        replyEmojiWrapper.classList.add('active');
                    }
                });

                replyEmojiWrapper?.addEventListener('click', function (e) {
                    e.stopPropagation();
                });

                if (replyEmojiPicker) {
                    applyEmojiPickerHoverEffect(replyEmojiPicker);
                    
                    replyEmojiPicker.addEventListener('emoji-click', event => {
                        const unicode = event.detail?.unicode || event.detail?.emoji?.unicode || (typeof event.detail?.emoji === 'string' ? event.detail.emoji : '');
                        if (!unicode) return;
                        const cursorPosition = (typeof replyInput.selectionStart === 'number' && replyInput.selectionStart >= 0) ? replyInput.selectionStart : replyInput.value.length;
                        const textBeforeCursor = replyInput.value.substring(0, cursorPosition);
                        const textAfterCursor = replyInput.value.substring(cursorPosition, replyInput.value.length);
                        
                        replyInput.value = textBeforeCursor + unicode + textAfterCursor;
                        replyInput.focus();
                        
                        // Trigger input event to update button state
                        replyInput.dispatchEvent(new Event('input', { bubbles: true }));
                        
                        const newCursorPos = cursorPosition + unicode.length;
                        replyInput.setSelectionRange(newCursorPos, newCursorPos);

                        if (replyEmojiWrapper) replyEmojiWrapper.classList.remove('active');
                    });
                }
            });
        });
    }

    // Submit a comment edit
    function submitCommentEdit(commentId, inputEl, containerEl, textEl, actionsEl) {
        const newContent = inputEl.value.trim();
        if (!newContent) return;

        const saveBtn = containerEl.querySelector('.inline-edit-save');
        saveBtn.textContent = '...';
        saveBtn.disabled = true;
        inputEl.disabled = true;

        fetch(`/dashboard/comment/${commentId}`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-HTTP-Method-Override': 'PUT',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
            },
            body: JSON.stringify({
                content: newContent,
                comment: newContent,
                _method: 'PUT'
            })
        })
            .then(async response => {
                const isJson = response.headers.get('content-type')?.includes('application/json');
                const data = isJson ? await response.json() : null;
                if (!response.ok) {
                    const errorMsg = data?.message || `HTTP ${response.status}: ${response.statusText}`;
                    throw new Error(errorMsg);
                }
                return data;
            })
            .then(data => {
                if (data && data.success) {
                    containerEl.remove();
                    const updatedContent = data.comment?.content || newContent;
                    textEl.textContent = updatedContent;
                    textEl.style.display = '';
                    actionsEl.style.display = '';

                    // Add (edited) badge if not already present
                    const header = textEl.closest('.comment-content').querySelector('.comment-header');
                    if (header && !header.querySelector('.comment-edited-badge')) {
                        const badge = document.createElement('span');
                        badge.className = 'comment-edited-badge';
                        badge.textContent = '(edited)';
                        header.appendChild(badge);
                    }

                    // Add highlight pulse animation to the edited comment
                    const commentEl = textEl.closest('.comment');
                    if (commentEl) {
                        commentEl.classList.remove('comment-just-edited');
                        void commentEl.offsetWidth; // trigger reflow
                        commentEl.classList.add('comment-just-edited');
                    }

                    // Update teaser snippet if this was the first comment
                    const commentsCard = document.getElementById('commentsCard');
                    const firstCommentEl = commentsCard ? commentsCard.querySelector('.comment') : null;
                    if (firstCommentEl && (firstCommentEl.getAttribute('data-comment-id') == commentId || firstCommentEl.querySelector(`[data-comment-id="${commentId}"]`))) {
                        const teaserText = document.querySelector('.teaser-comment-text');
                        if (teaserText) teaserText.textContent = updatedContent;
                    }

                    showSuccessMessage('Comment updated successfully!');
                } else {
                    alert(data?.message || 'Failed to update comment');
                    saveBtn.textContent = 'Save';
                    saveBtn.disabled = false;
                    inputEl.disabled = false;
                }
            })
            .catch(error => {
                console.error('Error updating comment:', error);
                alert(error.message || 'Failed to update comment. Please try again.');
                saveBtn.textContent = 'Save';
                saveBtn.disabled = false;
                inputEl.disabled = false;
            });
    }

    // Submit an inline reply
    function submitInlineReply(parentId, inputEl, containerEl) {
        const commentText = inputEl.value.trim();
        const lessonId = window.currentLessonContext?.id || '';

        if (!commentText || !lessonId) return;

        const submitBtn = containerEl.querySelector('.inline-reply-submit');
        submitBtn.textContent = '...';
        submitBtn.disabled = true;
        inputEl.disabled = true;

        fetch(`/dashboard/lesson/${lessonId}/comment`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
            },
            body: JSON.stringify({
                comment: commentText,
                parent_id: parentId
            })
        })
            .then(response => {
                if (!response.ok) {
                    throw new Error(`HTTP ${response.status}: ${response.statusText}`);
                }
                return response.json();
            })
            .then(data => {
                if (data.success) {
                    containerEl.remove();
                    loadComments();
                    showSuccessMessage('Reply posted successfully!');
                } else {
                    alert(data.message || 'Failed to post reply');
                    submitBtn.textContent = 'Reply';
                    submitBtn.disabled = false;
                    inputEl.disabled = false;
                }
            })
            .catch(error => {
                console.error('Error posting reply:', error);
                alert('Failed to post reply. Please try again.');
                submitBtn.textContent = 'Reply';
                submitBtn.disabled = false;
                inputEl.disabled = false;
            });
    }

    // Initialize real-time comment broadcasting
    function initializeCommentBroadcasting() {
        const lessonId = window.currentLessonContext?.id || '';

        if (!lessonId || typeof Echo === 'undefined') {
            return;
        }

        if (activeBroadcastLessonId && String(activeBroadcastLessonId) !== String(lessonId)) {
            try {
                Echo.leave(`lesson.${activeBroadcastLessonId}`);
            } catch (e) {
                console.debug('Could not leave previous Echo channel:', e);
            }
        }

        if (String(activeBroadcastLessonId) === String(lessonId)) {
            return;
        }
        activeBroadcastLessonId = lessonId;

        // Listen for new comments on this lesson
        Echo.channel(`lesson.${lessonId}`)
            .listen('.comment.created', (e) => {
                if (String(window.currentLessonContext?.id) !== String(lessonId)) {
                    return;
                }

                // Only add the comment if it's not from the current user
                const currentUserId = '{{ auth()->id() }}';
                if (e.comment.user.id != currentUserId) {
                    addRealTimeComment(e.comment);

                    const commentsCount = document.getElementById('commentsCount');
                    if (commentsCount) {
                        const currentCount = parseInt(commentsCount.textContent) || 0;
                        const newCount = currentCount + 1;
                        commentsCount.textContent = newCount;
                        const label = document.getElementById('commentsLabel');
                        if (label) label.textContent = newCount == 1 ? 'Comment' : 'Comments';
                    }

                    showSuccessMessage('New comment added!');
                }
            });
    }

    // Add a real-time comment to the UI
    function addRealTimeComment(commentData) {
        const commentsList = document.getElementById('commentsList');

        // Remove "no comments" message if it exists
        const noCommentsMsg = commentsList.querySelector('.no-comments');
        if (noCommentsMsg) {
            noCommentsMsg.remove();
        }

        // Create new comment element
        const commentElement = document.createElement('div');
        commentElement.className = 'comment';
        commentElement.setAttribute('data-comment-id', commentData.id);

        commentElement.innerHTML = `
                <div class="comment-avatar">
                    ${commentData.user.avatar && !commentData.user.avatar.includes('ui-avatars.com')
                ? `<img src="${commentData.user.avatar}" alt="${commentData.user.name}">`
                : commentData.user.initials}
                </div>
                <div class="comment-content">
                    <div class="comment-header">
                        <span class="comment-author">${commentData.user.name}</span>
                        <span class="comment-time">${commentData.time_ago}</span>
                    </div>
                    <p class="comment-text">${commentData.content}</p>
                    <div class="comment-actions">
                        <button class="comment-action like-btn" data-action="like" data-comment-id="${commentData.id}">
                            <i class="fa-regular fa-thumbs-up"></i>
                            <span class="comment-like-count">${commentData.likes_count}</span>
                        </button>
                        <button class="comment-action dislike-btn" data-action="dislike" data-comment-id="${commentData.id}">
                            <i class="fa-regular fa-thumbs-down"></i>
                            <span class="comment-dislike-count">${commentData.dislikes_count}</span>
                        </button>
                        <button class="comment-action reply-btn" data-comment-id="${commentData.id}">
                            Reply
                        </button>
                    </div>
                </div>
            `;

        // Add to the top of the comments list
        const firstComment = commentsList.querySelector('.comment');
        if (firstComment) {
            commentsList.insertBefore(commentElement, firstComment);
        } else {
            commentsList.appendChild(commentElement);
        }

        // Re-attach event listeners for the new comment
        attachCommentEventListeners();
    }

    function openCommentsDrawer(focusInput = false) {
        const commentsCard = document.getElementById('commentsCard');
        const backdrop = document.getElementById('commentsDrawerBackdrop');
        if (!commentsCard) return;

        commentsCard.classList.add('drawer-open');
        if (backdrop) backdrop.classList.add('open');
        document.body.classList.add('drawer-lock-scroll');

        if (typeof loadComments === 'function') {
            loadComments();
        }

        if (focusInput) {
            setTimeout(() => {
                const input = document.getElementById('commentInput');
                if (input) input.focus();
            }, 300);
        }
    }

    function closeCommentsDrawer() {
        const commentsCard = document.getElementById('commentsCard');
        const backdrop = document.getElementById('commentsDrawerBackdrop');
        if (!commentsCard) return;

        commentsCard.classList.remove('drawer-open');
        commentsCard.style.transform = '';
        if (backdrop) backdrop.classList.remove('open');
        document.body.classList.remove('drawer-lock-scroll');

        const emojiWrapper = document.getElementById('mainEmojiPickerWrapper');
        if (emojiWrapper) emojiWrapper.classList.remove('open', 'active');
        document.querySelectorAll('.emoji-picker-wrapper.active').forEach(p => p.classList.remove('active'));
    }

    function updateTeaserSnippet(comments) {
        const snippetEl = document.getElementById('teaserSnippet');
        if (!snippetEl) return;

        if (Array.isArray(comments) && comments.length > 0) {
            const first = comments[0];
            const user = first.user || {};
            const userName = user.name || 'Student';
            const userAvatar = user.avatar_url || user.avatar || '';
            const initials = userName.split(' ').map(n => n[0]).join('').substring(0, 2).toUpperCase() || 'S';
            const rawContent = first.content || first.comment || '';
            const cleanContent = rawContent.replace(/<[^>]*>/g, '').trim();

            const avatarHtml = (userAvatar && !userAvatar.includes('ui-avatars.com'))
                ? `<img src="${userAvatar}" alt="${escapeHtml(userName)}">`
                : `<span>${escapeHtml(initials)}</span>`;

            snippetEl.className = 'teaser-snippet has-comment';
            snippetEl.innerHTML = `
                <div class="teaser-avatar">${avatarHtml}</div>
                <div class="teaser-comment-text">${escapeHtml(cleanContent || 'View comments...')}</div>
            `;
        } else {
            snippetEl.className = 'teaser-snippet is-empty';
            const userAvatar = @json(auth()->user()?->avatar_url ?? '');
            const userName = @json(auth()->user()?->name ?? 'Guest');
            const initials = @json(auth()->user()?->initials ?? 'G');
            const avatarHtml = (userAvatar && !userAvatar.includes('ui-avatars.com'))
                ? `<img src="${userAvatar}" alt="${escapeHtml(userName)}">`
                : `<span>${escapeHtml(initials)}</span>`;

            snippetEl.innerHTML = `
                <div class="teaser-avatar">${avatarHtml}</div>
                <div class="teaser-mock-input">Add a comment...</div>
            `;
        }
    }

    function escapeHtml(str) {
        if (!str) return '';
        const d = document.createElement('div');
        d.textContent = str;
        return d.innerHTML;
    }

    function initializeCommentsToggle() {
        const commentsToggleBtn = document.getElementById('commentsToggleBtn');
        const commentsList = document.getElementById('commentsList');
        const teaser = document.getElementById('commentsMobileTeaser');
        const closeBtn = document.getElementById('commentsDrawerCloseBtn');
        const backdrop = document.getElementById('commentsDrawerBackdrop');
        const commentsCard = document.getElementById('commentsCard');
        const handleBar = document.getElementById('commentsDrawerHandleBar');

        // Mobile Teaser Click to Open Drawer
        if (teaser) {
            teaser.addEventListener('click', function () {
                openCommentsDrawer();
            });
        }

        // Mobile Close Button
        if (closeBtn) {
            const handleClose = (e) => {
                e.preventDefault();
                e.stopPropagation();
                closeCommentsDrawer();
            };
            closeBtn.addEventListener('click', handleClose);
            closeBtn.addEventListener('touchend', handleClose);
        }

        // Mobile Backdrop Click to Close
        if (backdrop) {
            const handleBackdrop = (e) => {
                e.preventDefault();
                closeCommentsDrawer();
            };
            backdrop.addEventListener('click', handleBackdrop);
            backdrop.addEventListener('touchend', handleBackdrop);
        }

        // Swipe Down on Handle to Dismiss
        if (handleBar && commentsCard) {
            let startY = 0;
            let currentY = 0;
            let isDragging = false;

            handleBar.addEventListener('touchstart', function (e) {
                if (window.innerWidth > 768) return;
                startY = e.touches[0].clientY;
                currentY = startY;
                isDragging = true;
                commentsCard.style.transition = 'none';
            }, { passive: true });

            handleBar.addEventListener('touchmove', function (e) {
                if (!isDragging || window.innerWidth > 768) return;
                currentY = e.touches[0].clientY;
                const deltaY = currentY - startY;
                if (deltaY > 0) {
                    commentsCard.style.transform = `translateY(${deltaY}px)`;
                }
            }, { passive: true });

            handleBar.addEventListener('touchend', function () {
                if (!isDragging || window.innerWidth > 768) return;
                isDragging = false;
                commentsCard.style.transition = '';
                const deltaY = currentY - startY;
                if (deltaY > 70) {
                    closeCommentsDrawer();
                } else {
                    commentsCard.style.transform = '';
                }
                startY = 0;
                currentY = 0;
            });
        }

        // Desktop Dropdown Chevron Toggle
        if (commentsToggleBtn && commentsList) {
            commentsToggleBtn.addEventListener('click', function () {
                this.classList.toggle('open');
                commentsList.classList.toggle('hidden');
            });
        }

        // Close on Escape Key
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') {
                closeCommentsDrawer();
            }
        });

        // Close on Desktop Resize
        window.addEventListener('resize', function () {
            if (window.innerWidth > 768) {
                closeCommentsDrawer();
                if (commentsList) commentsList.classList.remove('hidden');
                if (commentsToggleBtn) commentsToggleBtn.classList.remove('open');
            }
        });
    }

    // Check document availability and show indicators
    function checkDocumentAvailability() {
        const lessonId = window.currentLessonContext?.id || '';

        if (!lessonId) return;

        // Check PDF documents
        fetch(`/dashboard/lesson/${lessonId}/document/pdf`, {
            method: 'GET',
            headers: {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest'
            }
        })
            .then(response => response.json())
            .then(data => {
                if (String(window.currentLessonContext?.id) !== String(lessonId)) return;
                const pdfIndicator = document.getElementById('pdf-indicator');
                if (pdfIndicator) {
                    pdfIndicator.style.display = data.exists ? 'flex' : 'none';
                }
            })
            .catch(error => console.error('Error checking PDF availability:', error));

        // Check PPT documents
        fetch(`/dashboard/lesson/${lessonId}/document/ppt`, {
            method: 'GET',
            headers: {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest'
            }
        })
            .then(response => response.json())
            .then(data => {
                if (String(window.currentLessonContext?.id) !== String(lessonId)) return;
                const pptIndicator = document.getElementById('ppt-indicator');
                if (pptIndicator) {
                    pptIndicator.style.display = data.exists ? 'flex' : 'none';
                }
            })
            .catch(error => console.error('Error checking PPT availability:', error));
    }

    // Enhanced action button functionality
    function initializeActionButtons() {
        const actionButtons = document.querySelectorAll('.action-btn');
        actionButtons.forEach(button => {
            button.addEventListener('click', function () {
                const action = this.textContent.trim();
                console.log('Action clicked:', action);

                // Add loading state
                const originalContent = this.innerHTML;
                this.innerHTML = '<div class="loading-spinner"></div>';

                setTimeout(() => {
                    this.innerHTML = originalContent;
                }, 1000);

                switch (action) {
                    case 'Test':
                        // Handle test functionality
                        break;
                    case 'Document':
                        // Handle document functionality
                        break;
                    case 'PPT':
                        // Handle PPT functionality
                        break;
                }
            });
        });

        // Navigation buttons - Check if resources exist before navigating
        document.querySelectorAll('.action-navigate-btn').forEach(btn => {
            btn.addEventListener('click', function (e) {
                e.preventDefault();
                const href = this.dataset.href;
                const resourceType = this.dataset.resourceType;
                const resourceExistsAttr = this.dataset.resourceExists;

                // Case 1: Quiz (existence status is known in Blade)
                if (resourceType === 'quiz') {
                    if (resourceExistsAttr === 'true') {
                        const quizUrl = this.dataset.href;
                        window.location.href = quizUrl;
                    } else {
                        showResourceAvailabilityMessage('quiz');
                    }
                    return;
                }

                // Case 2: Document/PPT
                if (resourceType === 'document' || resourceType === 'ppt') {
                    // Optimistically check if indicator is already visible
                    const indicatorId = resourceType === 'ppt' ? 'ppt-indicator' : 'pdf-indicator';
                    const indicator = document.getElementById(indicatorId);

                    if (indicator && indicator.style.display === 'flex') {
                        window.location.href = href;
                        return;
                    }

                    // Fallback: Re-verify with AJAX
                    fetch(href, {
                        method: 'GET',
                        headers: {
                            'Accept': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest'
                        }
                    })
                        .then(response => response.json())
                        .then(data => {
                            if (data.error === 'level_required') {
                                window.location.href = '/dashboard/level-selection';
                            } else if (data.exists) {
                                window.location.href = href;
                            } else {
                                showResourceAvailabilityMessage(resourceType === 'ppt' ? 'ppt' : 'document');
                            }
                        })
                        .catch(error => {
                            console.error('Error checking resource:', error);
                            showResourceAvailabilityMessage(resourceType === 'ppt' ? 'ppt' : 'document');
                        });
                } else {
                    window.location.href = href;
                }
            });
        });
    }

    let activeLessonSwitchController = null;

    function handleRestrictedLessonCard(card) {
        const promptData = JSON.parse(card.dataset.upgradePrompt || '{}');
        const planSlug = promptData.required_plan_slug || 'essential';

        if (window.videoFacadeManager && window.videoFacadeManager.handleRestrictedAccess) {
            window.videoFacadeManager.handleRestrictedAccess(card);
        } else if (window.openUpgradeModal) {
            window.openUpgradeModal(planSlug);
        } else {
            const planName = promptData.required_plan || 'Essential Plus';
            if (confirm(`This lesson requires the ${planName} plan. Would you like to view our pricing plans?`)) {
                window.location.href = '/pricing';
            }
        }
    }

    function updateDescriptionOverflowCheck() {
        const descriptionContent = document.getElementById('lessonDescriptionContent');
        const descriptionToggle = document.getElementById('lessonDescriptionToggle');
        if (!descriptionContent || !descriptionToggle) return;

        descriptionContent.classList.remove('expanded');
        descriptionToggle.textContent = 'Show more';
        const check = () => {
            const hasOverflow = descriptionContent.scrollHeight > descriptionContent.offsetHeight + 2;
            descriptionToggle.style.display = hasOverflow ? 'block' : 'none';
        };
        [50, 250].forEach(delay => setTimeout(check, delay));
    }

    function applySwappedLessonData(data, { pushState = true } = {}) {
        const lesson = data.lesson;
        if (!lesson) return;

        // 1. Clean up active hover previews on related cards, previous progress tracker, and previous Echo listener
        if (window.videoFacadeManager && typeof window.videoFacadeManager.deactivateAllPreviews === 'function') {
            window.videoFacadeManager.deactivateAllPreviews();
        }
        document.querySelectorAll('.related-video-item .video-preview').forEach(p => { p.innerHTML = ''; });
        document.querySelectorAll('.related-video-item').forEach(c => {
            c.dataset.loaded = 'false';
            c.classList.remove('loading', 'playing', 'is-switching');
        });

        // Destroy old tracker carefully without letting YT.Player.destroy() remove the new DOM
        if (typeof videoProgressTracker !== 'undefined' && videoProgressTracker) {
            videoProgressTracker.destroy();
            videoProgressTracker = null;
        }

        const oldMainCard = document.getElementById('lesson-video-player');
        const oldPreview = oldMainCard ? oldMainCard.querySelector('.video-preview, .csp-video-preview') : null;
        if (oldPreview) {
            oldPreview.innerHTML = '';
        }

        // 2. Update shared lesson context, title, and browser URL
        window.currentLessonContext = {
            id: lesson.id,
            encodedId: lesson.encoded_id,
            title: lesson.title || 'Lesson',
            slug: lesson.slug || 'notes',
            subject: lesson.subject || 'General',
            instructor: lesson.instructor || 'Unknown',
            year: lesson.year || new Date().getFullYear().toString(),
            level: lesson.level || '',
            levelGroup: lesson.level_group || data.selected_level_group || 'primary-lower',
            totalDuration: parseInt(lesson.total_duration, 10) || 300,
            videoUrl: lesson.video_url || '',
            thumbnail: lesson.thumbnail || '',
        };

        const appName = @json(config('app.name', 'ShoutOutGh'));
        document.title = `${window.currentLessonContext.title} - ${appName}`;

        if (pushState && data.url && window.history && typeof window.history.pushState === 'function') {
            window.history.pushState({ lessonEncodedId: lesson.encoded_id }, document.title, data.url);
        }

        // 3. Swap video player and re-initialize playback
        const mainCard = document.getElementById('lesson-video-player');
        if (mainCard) {
            mainCard.dataset.playerInitialized = 'false';
            mainCard.classList.remove('playing');
            mainCard.dataset.videoId = lesson.id ?? '';
            mainCard.dataset.videoSource = lesson.video_source || 'local';
            mainCard.dataset.vimeoId = lesson.vimeo_id || '';
            mainCard.dataset.externalVideoId = lesson.external_video_id || '';
            mainCard.dataset.muxPlaybackId = lesson.mux_playback_id || '';
            mainCard.dataset.videoPath = lesson.video_url || '';
            mainCard.dataset.title = lesson.title || '';

            const preview = mainCard.querySelector('.video-preview, .csp-video-preview');
            if (preview) {
                preview.innerHTML = '';
                preview.style.opacity = '0';
            }

            const overlay = mainCard.querySelector('.play-overlay, .csp-play-overlay');
            if (overlay) {
                overlay.style.display = 'flex';
            }

            const thumbWrapper = mainCard.querySelector('.video-facade-thumbnail, .csp-video-thumb');
            if (thumbWrapper) {
                thumbWrapper.style.opacity = '1';
                const thumbImg = thumbWrapper.querySelector('img');
                if (thumbImg) {
                    const fallbackThumb = (lesson.video_source === 'youtube' && lesson.external_video_id)
                        ? `https://img.youtube.com/vi/${lesson.external_video_id}/hqdefault.jpg`
                        : '/placeholder.svg?height=315&width=560';
                    thumbImg.setAttribute('data-fallback', fallbackThumb);
                    thumbImg.src = lesson.thumbnail || fallbackThumb;
                    thumbImg.alt = lesson.title || 'Lesson Video';
                }
            }

            const unmuteBtn = document.getElementById('videoUnmuteBtn');
            if (unmuteBtn) {
                unmuteBtn.classList.remove('visible');
            }

            const levelBadge = document.getElementById('lessonLevelBadge');
            if (levelBadge) {
                if (lesson.badge_level_display) {
                    levelBadge.textContent = lesson.badge_level_display;
                    levelBadge.style.display = '';
                } else {
                    levelBadge.textContent = '';
                    levelBadge.style.display = 'none';
                }
            }

            if (typeof window.initializeMainLessonVideo === 'function') {
                window.initializeMainLessonVideo();
            }
        }

        // 4. Update lesson title, AI badge, metadata, and description
        const titleEl = document.getElementById('lessonTitle');
        if (titleEl) titleEl.textContent = window.currentLessonContext.title;

        const aiBadge = document.getElementById('lessonAiBadge');
        if (aiBadge) aiBadge.style.display = lesson.is_agent_generated ? 'inline-flex' : 'none';

        const subjectEl = document.getElementById('lessonSubjectText');
        if (subjectEl) subjectEl.textContent = window.currentLessonContext.subject;

        const instructorEl = document.getElementById('lessonInstructorText');
        if (instructorEl) instructorEl.textContent = window.currentLessonContext.instructor;

        const yearEl = document.getElementById('lessonYearText');
        if (yearEl) yearEl.textContent = window.currentLessonContext.year;

        const descContainer = document.getElementById('lessonDescriptionContainer');
        const descContent = document.getElementById('lessonDescriptionContent');
        if (descContainer && descContent) {
            if (lesson.description) {
                descContent.innerHTML = lesson.description;
                descContainer.style.display = '';
                updateDescriptionOverflowCheck();
            } else {
                descContent.innerHTML = '';
                descContainer.style.display = 'none';
            }
        }

        // 5. Update Quiz, Document, and PPT action buttons & indicators
        const quizBtn = document.getElementById('quizActionBtn');
        const quizIndicator = document.getElementById('quiz-indicator');
        if (quizBtn) {
            quizBtn.dataset.href = lesson.quiz_url || '{{ route('quiz.index') }}';
            quizBtn.dataset.resourceExists = lesson.has_quiz ? 'true' : 'false';
        }
        if (quizIndicator) {
            quizIndicator.style.display = lesson.has_quiz ? 'flex' : 'none';
        }

        const pdfBtn = document.getElementById('pdfActionBtn');
        const pdfIndicator = document.getElementById('pdf-indicator');
        if (pdfBtn && data.documents?.pdf_url) {
            pdfBtn.dataset.href = data.documents.pdf_url;
        }
        if (pdfIndicator) {
            pdfIndicator.style.display = data.documents?.has_pdf ? 'flex' : 'none';
        }

        const pptBtn = document.getElementById('pptActionBtn');
        const pptIndicator = document.getElementById('ppt-indicator');
        if (pptBtn && data.documents?.ppt_url) {
            pptBtn.dataset.href = data.documents.ppt_url;
        }
        if (pptIndicator) {
            pptIndicator.style.display = data.documents?.has_ppt ? 'flex' : 'none';
        }

        // 6. Update Save Lesson button
        const saveBtn = document.querySelector('.action-btn-primary');
        if (saveBtn && typeof updateSaveButton === 'function') {
            saveBtn.style.display = '';
            updateSaveButton(saveBtn, !!data.is_saved);
        }

        // 7. Reset and update Notes UI + NotesManager
        if (window.notesEditorHooks && typeof window.notesEditorHooks.syncWithLesson === 'function') {
            window.notesEditorHooks.syncWithLesson(data.note || null, lesson);
        }
        if (window.activeNotesManager) {
            window.activeNotesManager.lessonId = String(lesson.id);
        }

        // 8. Swap Comments & mobile teaser immediately and rebind Echo channel
        const commentInput = document.getElementById('commentInput');
        if (commentInput) {
            commentInput.value = '';
            commentInput.placeholder = 'Add a comment...';
            delete commentInput.dataset.parentId;
        }
        const commentSubmitBtn = document.getElementById('commentSubmitBtn');
        if (commentSubmitBtn) commentSubmitBtn.style.display = 'none';
        document.querySelectorAll('.inline-reply-container, .inline-edit-container').forEach(el => el.remove());

        applyCommentsToUI(data.comments || [], data.comments_total ?? 0);
        initializeCommentBroadcasting();

        // 9. Update Related Lessons sidebar HTML and re-initialize facade/save status
        const relatedContainer = document.getElementById('relatedVideosList');
        if (relatedContainer && typeof data.related_lessons_html === 'string') {
            relatedContainer.innerHTML = data.related_lessons_html;
            document.dispatchEvent(new CustomEvent('videoCardsUpdated'));
            initializeVideoCards();
            if (typeof window.refreshRelatedSaveButtons === 'function') {
                window.refreshRelatedSaveButtons();
            }
        }

        // 10. Scroll smoothly to player if user is further down the page & record silent view analytics
        if (window.scrollY > 120) {
            window.scrollTo({ top: 0, behavior: 'smooth' });
        }
        if (typeof trackLessonAnalytics === 'function') {
            trackLessonAnalytics(lesson.id, 'view');
        }
    }

    window.switchLesson = async function (lessonIdentifier, options = {}) {
        if (!lessonIdentifier || String(lessonIdentifier).startsWith('demo-')) {
            return;
        }

        if (activeLessonSwitchController) {
            activeLessonSwitchController.abort();
        }
        activeLessonSwitchController = new AbortController();

        const commentsList = document.getElementById('commentsList');
        if (commentsList) {
            commentsList.innerHTML = '<div class="loading-comments" id="loadingComments"><div class="loading-spinner"></div><span>Loading comments...</span></div>';
        }

        const stickySection = document.getElementById('stickyVideoSection');
        if (stickySection) {
            stickySection.style.opacity = '0.75';
        }

        try {
            const response = await fetch(`/dashboard/lesson/${encodeURIComponent(lessonIdentifier)}/details`, {
                method: 'GET',
                signal: activeLessonSwitchController.signal,
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                }
            });

            if (response.status === 403) {
                const payload = await response.json().catch(() => ({}));
                if (window.openUpgradeModal) {
                    window.openUpgradeModal('essential');
                } else {
                    window.location.href = payload.pricing_url || '/pricing';
                }
                return;
            }

            if (response.status === 422) {
                const payload = await response.json().catch(() => ({}));
                window.location.href = payload.redirect_url || '/dashboard/level-selection';
                return;
            }

            if (!response.ok) {
                throw new Error(`HTTP ${response.status}`);
            }

            const data = await response.json();
            if (!data.success || !data.lesson) {
                throw new Error(data.message || 'Invalid lesson payload');
            }

            applySwappedLessonData(data, options);
        } catch (error) {
            if (error.name === 'AbortError') {
                return;
            }
            console.error('In-page lesson switch failed, falling back to full navigation:', error);
            window.location.href = `/dashboard/lesson/${encodeURIComponent(lessonIdentifier)}`;
        } finally {
            if (stickySection) {
                stickySection.style.opacity = '';
            }
            document.querySelectorAll('.related-video-item.is-switching').forEach(el => {
                el.classList.remove('is-switching');
            });
        }
    };

    // Handle clicking a related video card via event delegation so swapped cards work seamlessly
    function initializeVideoItems() {
        const relatedContainer = document.getElementById('relatedVideosList') || document;
        if (relatedContainer.dataset && relatedContainer.dataset.delegatedClickBound === 'true') {
            return;
        }
        if (relatedContainer.dataset) {
            relatedContainer.dataset.delegatedClickBound = 'true';
        }

        relatedContainer.addEventListener('click', function (e) {
            const item = e.target.closest('.related-video-item');
            if (!item) return;

            if (e.target.closest('.action-icon-btn')) {
                return; // Save button handler manages this
            }

            if (item.dataset.accessLevel === 'preview') {
                handleRestrictedLessonCard(item);
                return;
            }

            const encodedId = item.dataset.lessonId;
            const rawVideoId = item.dataset.videoId;
            if (!encodedId) {
                const url = item.dataset.href;
                if (url) window.location.href = url;
                return;
            }

            item.classList.add('is-switching');
            if (rawVideoId && typeof trackLessonAnalytics === 'function') {
                trackLessonAnalytics(rawVideoId, 'click', { source: 'related_sidebar' });
            }

            window.switchLesson(encodedId, { pushState: true });
        });

        if (!window.lessonPopstateBound) {
            window.lessonPopstateBound = true;
            window.addEventListener('popstate', function (e) {
                const stateId = e.state?.lessonEncodedId;
                const match = window.location.pathname.match(/\/dashboard\/lesson\/([^/?#]+)/);
                const targetId = stateId || (match ? match[1] : null);
                if (targetId && targetId !== window.currentLessonContext?.encodedId) {
                    window.switchLesson(targetId, { pushState: false });
                }
            });
        }
    }


    // Enhanced Rich Text Editor with Quill.js
    function initializeNotesEditor() {
        const addNotesBtn = document.getElementById('addNotesBtn');
        const notesWrapper = document.getElementById('notesWrapper');
        const saveNotesBtn = document.getElementById('saveNotesBtn');
        const notesTitleModalOverlay = document.getElementById('notesTitleModalOverlay');
        const notesTitleModalClose = document.getElementById('notesTitleModalClose');
        const notesTitleModalSkip = document.getElementById('notesTitleModalSkip');
        const notesTitleModalContinue = document.getElementById('notesTitleModalContinue');
        const notesTitleInput = document.getElementById('notesTitleInput');
        const notesTitleSuggestionBtns = document.querySelectorAll('.notes-title-suggestion-btn');
        const notesEducationModalOverlay = document.getElementById('notesEducationModalOverlay');
        const notesEducationModalClose = document.getElementById('notesEducationModalClose');
        const notesEducationModalGotIt = document.getElementById('notesEducationModalGotIt');
        const closeEditorBtn = document.getElementById('closeEditorBtn');
        let notesQuill = null;
        let isEditorOpen = false;
        let hasExistingNotes = false;
        let hasCustomTitle = false;
        let hasSeenTitleModal = localStorage.getItem('notesTitleModalShown') === 'true';
        let hasShownEducationModal = localStorage.getItem('notesEducationModalShown') === 'true';
        let pendingTitle = null;

        // Update button appearance based on state
        function updateButtonState() {
            if (isEditorOpen) {
                addNotesBtn.innerHTML = `
                        Close notes editor
                        <svg fill="currentColor" viewBox="0 0 24 24">
                            <circle cx="12" cy="12" r="10"/>
                            <line x1="8" y1="12" x2="16" y2="12"/>
                        </svg>
                    `;
                addNotesBtn.classList.add('active');
            } else {
                const buttonText = hasExistingNotes ? 'Edit notes' : 'Add notes';
                addNotesBtn.innerHTML = `
                        ${buttonText}
                        <svg fill="currentColor" viewBox="0 0 24 24">
                            <circle cx="12" cy="12" r="10"/>
                            <line x1="12" y1="8" x2="12" y2="16"/>
                            <line x1="8" y1="12" x2="16" y2="12"/>
                        </svg>
                    `;
                addNotesBtn.classList.remove('active');
            }
        }

        if (closeEditorBtn) {
            closeEditorBtn.addEventListener('click', (e) => {
                e.preventDefault();
                if (addNotesBtn) addNotesBtn.click();
            });
        }

        // Load existing notes from server
        function loadExistingNotes() {
            const lessonId = window.currentLessonContext?.id || '';
            if (!lessonId) return Promise.resolve(null);

            return fetch(`/dashboard/lesson/${lessonId}/user-notes`, {
                method: 'GET',
                headers: {
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
                }
            })
                .then(response => response.json())
                .then(data => {
                    if (data.success && data.note) {
                        hasExistingNotes = true;
                        hasCustomTitle = data.note.title !== getDefaultNoteTitle();
                        return data.note;
                    }
                    hasExistingNotes = false;
                    hasCustomTitle = false;
                    return null;
                })
                .catch(error => {
                    console.error('Error loading existing notes:', error);
                    hasExistingNotes = false;
                    return null;
                });
        }

        // Initialize Quill editor
        function initNotesEditor() {
            if (notesQuill) {
                // Editor already exists, just show it
                notesWrapper.style.display = 'block';
                return Promise.resolve();
            }

            return new Promise((resolve) => {
                // Initialize Quill with a simple toolbar
                notesQuill = new Quill('#notes-editor', {
                    theme: 'snow',
                    modules: {
                        toolbar: [
                            ['bold', 'italic', 'underline'],
                            [{ 'list': 'ordered' }, { 'list': 'bullet' }],
                            ['link'],
                            ['clean']
                        ]
                    },
                    placeholder: 'Write your notes here...',
                    bounds: '#notes-editor-container'
                });

                console.log('Quill editor initialized');

                // Load existing notes into the editor
                loadExistingNotes().then(existingNote => {
                    if (existingNote && existingNote.content) {
                        notesQuill.root.innerHTML = existingNote.content;
                        hasExistingNotes = true;
                        // Set the title in the title input
                        const titleInput = document.querySelector('.notes-title-input');
                        if (titleInput && existingNote.title) {
                            titleInput.value = existingNote.title;
                        }
                    } else {
                        hasExistingNotes = false;
                        // Set default title if creating new notes
                        if (pendingTitle) {
                            const titleInput = document.querySelector('.notes-title-input');
                            if (titleInput) {
                                titleInput.value = pendingTitle;
                            }
                            pendingTitle = null;
                        }
                    }
                    updateButtonState();
                    resolve();
                });
            });
        }

        // Destroy Quill editor
        function destroyNotesEditor() {
            if (notesQuill) {
                // Get the container element
                const editorContainer = document.getElementById('notes-editor');
                if (editorContainer) {
                    // Remove all child elements (Quill adds its own structure)
                    while (editorContainer.firstChild) {
                        editorContainer.removeChild(editorContainer.firstChild);
                    }
                    // Reset the container
                    editorContainer.innerHTML = '<div></div>';
                }
                notesQuill = null;
            }
        }

        // Clear all notes
        function clearAllNotes() {
            if (notesQuill) {
                notesQuill.setContents([]);
                hasExistingNotes = false;
                updateButtonState();
                showSuccessMessage('Notes cleared. You can now start fresh!');
            }
        }

        // Show title modal
        function showTitleModal() {
            notesTitleInput.value = '';
            notesTitleModalOverlay.classList.add('active');
            setTimeout(() => notesTitleInput.focus(), 300);
            // Mark as seen
            localStorage.setItem('notesTitleModalShown', 'true');
            hasSeenTitleModal = true;
        }

        // Hide title modal
        function hideTitleModal() {
            notesTitleModalOverlay.classList.remove('active');
        }

        // Show education modal
        function showEducationModal() {
            if (!hasShownEducationModal) {
                notesEducationModalOverlay.classList.add('active');
                hasShownEducationModal = true;
                localStorage.setItem('notesEducationModalShown', 'true');
            }
        }

        // Hide education modal
        function hideEducationModal() {
            notesEducationModalOverlay.classList.remove('active');
        }

        // Toggle editor visibility
        function toggleNotesEditor() {
            @guest
            if (window.openGuestTrackingModal) {
                window.openGuestTrackingModal('Sign up for a free account to take, format, and save your personal study notes while watching lessons.');
                return;
            }
            @endguest

            isEditorOpen = !isEditorOpen;

            if (isEditorOpen) {
                if (hasExistingNotes && hasCustomTitle) {
                    // Show editor directly for existing notes with custom title
                    initNotesEditor().then(() => {
                        notesWrapper.style.display = 'block';
                        // Show education modal for first-time users
                        setTimeout(() => {
                            showEducationModal();
                        }, 500);
                    });
                } else if (!hasSeenTitleModal) {
                    // Show title modal for first time
                    showTitleModal();
                } else {
                    // Show editor, user has seen modal before
                    initNotesEditor().then(() => {
                        notesWrapper.style.display = 'block';
                        // Show education modal for first-time users
                        setTimeout(() => {
                            showEducationModal();
                        }, 500);
                    });
                }
            } else {
                // Hide editor
                notesWrapper.style.display = 'none';
                // Don't destroy the editor, just hide it
                // This preserves the content for next time
            }

            updateButtonState();
        }

        // Handle title modal suggestion buttons
        notesTitleSuggestionBtns.forEach(btn => {
            btn.addEventListener('click', function () {
                const suggestedTitle = this.dataset.title;
                notesTitleInput.value = suggestedTitle;
            });
        });

        // Handle title modal skip button
        notesTitleModalSkip.addEventListener('click', function () {
            pendingTitle = getDefaultNoteTitle(); // Use slug as fallback
            hideTitleModal();
            proceedToEditor();
        });

        // Handle title modal continue button
        notesTitleModalContinue.addEventListener('click', function () {
            const title = notesTitleInput.value.trim();
            if (title) {
                pendingTitle = title;
            } else {
                pendingTitle = getDefaultNoteTitle(); // Use slug as fallback
            }
            hideTitleModal();
            proceedToEditor();
        });

        // Proceed to editor after title selection
        function proceedToEditor() {
            isEditorOpen = true;
            initNotesEditor().then(() => {
                notesWrapper.style.display = 'block';
                // Show education modal for first-time users
                setTimeout(() => {
                    showEducationModal();
                }, 500);
                // Focus on the editor after modal interaction
                setTimeout(() => {
                    if (notesQuill && !hasShownEducationModal) {
                        notesQuill.focus();
                    }
                }, 100);
            });
            updateButtonState();
        }

        // Handle title modal close button
        notesTitleModalClose.addEventListener('click', function () {
            hideTitleModal();
            // Don't proceed to editor if cancelled
            isEditorOpen = false;
            updateButtonState();
        });

        // Close title modal on overlay click
        notesTitleModalOverlay.addEventListener('click', function (e) {
            if (e.target === notesTitleModalOverlay) {
                hideTitleModal();
                isEditorOpen = false;
                updateButtonState();
            }
        });

        // Close title modal on Escape key
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && notesTitleModalOverlay.classList.contains('active')) {
                hideTitleModal();
                isEditorOpen = false;
                updateButtonState();
            }
        });

        // Initialize button state
        updateButtonState();

        // Handle button click
        addNotesBtn.addEventListener('click', toggleNotesEditor);

        // Handle education modal events
        if (notesEducationModalClose) {
            notesEducationModalClose.addEventListener('click', hideEducationModal);
        }

        if (notesEducationModalGotIt) {
            notesEducationModalGotIt.addEventListener('click', function () {
                hideEducationModal();
                // Focus on the editor after closing modal
                setTimeout(() => {
                    if (notesQuill) {
                        notesQuill.focus();
                    }
                }, 300);
            });
        }

        // Close modal when clicking overlay
        if (notesEducationModalOverlay) {
            notesEducationModalOverlay.addEventListener('click', function (e) {
                if (e.target === notesEducationModalOverlay) {
                    hideEducationModal();
                    // Focus on the editor after closing modal
                    setTimeout(() => {
                        if (notesQuill) {
                            notesQuill.focus();
                        }
                    }, 300);
                }
            });
        }

        // Close modal on Escape key
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && notesEducationModalOverlay.classList.contains('active')) {
                hideEducationModal();
                // Focus on the editor after closing modal
                setTimeout(() => {
                    if (notesQuill) {
                        notesQuill.focus();
                    }
                }, 300);
            }
        });

        // Add clear all button to the notes editor actions
        const notesEditorActions = document.querySelector('.notes-editor-actions');
        if (notesEditorActions) {
            const clearBtn = document.createElement('button');
            clearBtn.type = 'button';
            clearBtn.className = 'notes-action-btn clear';
            clearBtn.innerHTML = `
                    <svg width="16" height="16" fill="currentColor" viewBox="0 0 24 24">
                        <path d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                    </svg>
                    Clear All
                `;
            clearBtn.addEventListener('click', clearAllNotes);
            notesEditorActions.appendChild(clearBtn);
        }

        // Save notes handler
        saveNotesBtn.addEventListener('click', () => {
            if (!notesQuill) {
                alert('Please open the notes editor first.');
                return;
            }

            const content = notesQuill.root.innerHTML;
            const text = notesQuill.getText().trim();
            const titleInput = document.querySelector('.notes-title-input');
            const title = titleInput ? titleInput.value.trim() : '';

            if (!text) {
                alert('Please write some notes before saving.');
                return;
            }

            // Show loading state
            const originalText = saveNotesBtn.textContent;
            saveNotesBtn.innerHTML = '<div class="loading-spinner"></div> Saving...';
            saveNotesBtn.disabled = true;

            // Get selected update mode
            const updateMode = document.querySelector('input[name="update_mode"]:checked').value;

            const activeLessonId = window.currentLessonContext?.id || '';
            if (!activeLessonId) {
                saveNotesBtn.textContent = originalText;
                saveNotesBtn.disabled = false;
                return;
            }

            fetch(`/dashboard/lesson/${activeLessonId}/user-notes`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
                },
                body: JSON.stringify({
                    title: title || getDefaultNoteTitle(), // Use title or fallback to slug
                    content: content,
                    update_mode: updateMode
                })
            })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        hasExistingNotes = true; // Now we have notes saved
                        updateButtonState();
                        showSuccessMessage('Notes saved successfully!');
                        // Optionally hide the editor after saving
                        // toggleNotesEditor();
                    } else {
                        // Handle validation errors
                        if (data.errors && data.errors.title) {
                            alert('Title Error: ' + data.errors.title);
                        } else {
                            alert('Error saving notes: ' + (data.message || 'Unknown error'));
                        }
                    }
                })
                .catch(error => {
                    console.error('Error saving notes:', error);
                    alert('Failed to save notes. Please try again.');
                })
                .finally(() => {
                    // Restore button state
                    saveNotesBtn.textContent = originalText;
                    saveNotesBtn.disabled = false;
                });
        });

        // Expose sync hook for in-page lesson swapping
        window.notesEditorHooks = {
            syncWithLesson(note, lesson) {
                isEditorOpen = false;
                pendingTitle = null;
                if (notesWrapper) {
                    notesWrapper.style.display = 'none';
                }

                const existingCard = document.getElementById('notesExistingCard');
                const existingTitle = document.getElementById('notesExistingTitle');
                const existingUpdated = document.getElementById('notesExistingUpdated');
                const suggestionBtn = document.getElementById('notesSuggestionBtn');
                const titleInputEl = document.getElementById('notesTitleInput');

                if (suggestionBtn && lesson) {
                    const slug = lesson.slug || 'notes';
                    const rawTitle = lesson.title || 'Lesson';
                    const shortTitle = rawTitle.length > 30 ? rawTitle.substring(0, 30) + '...' : rawTitle;
                    suggestionBtn.dataset.title = slug;
                    suggestionBtn.textContent = `Use video title: "${shortTitle}"`;
                }

                if (note) {
                    hasExistingNotes = true;
                    hasCustomTitle = note.title !== getDefaultNoteTitle();
                    if (existingCard) existingCard.style.display = '';
                    if (existingTitle) existingTitle.textContent = note.title || 'My Notes';
                    if (existingUpdated) existingUpdated.textContent = note.updated_at ? `Last updated: ${note.updated_at}` : '';
                    if (titleInputEl) titleInputEl.value = note.title || '';
                    if (notesQuill) {
                        notesQuill.root.innerHTML = note.content || '';
                    }
                } else {
                    hasExistingNotes = false;
                    hasCustomTitle = false;
                    if (existingCard) existingCard.style.display = 'none';
                    if (titleInputEl) titleInputEl.value = '';
                    if (notesQuill) {
                        notesQuill.setContents([]);
                    }
                }

                updateButtonState();
            }
        };

        // Clean up on page unload (optional)
        window.addEventListener('beforeunload', () => {
            if (notesQuill) {
                // Save notes automatically before leaving?
                // You could add auto-save functionality here
            }
        });
    }

    // Share Modal Functionality
    function initializeShareModal() {
        const shareModalOverlay = document.getElementById('shareModalOverlay');
        const shareModalClose = document.getElementById('shareModalClose');
        const shareUrlInput = document.getElementById('shareUrlInput');
        const shareCopyBtn = document.getElementById('shareCopyBtn');
        const shareButtons = document.querySelectorAll('.action-btn-secondary, .share-header-btn');

        function openShareModal() {
            shareModalOverlay.classList.add('active');
            document.body.style.overflow = 'hidden';

            // Set the current page URL
            shareUrlInput.value = window.location.href;
        }

        function closeShareModal() {
            shareModalOverlay.classList.remove('active');
            document.body.style.overflow = '';
        }

        // Open modal when share buttons are clicked
        shareButtons.forEach(button => {
            if (button.textContent.toLowerCase().includes('share')) {
                button.addEventListener('click', function (e) {
                    e.preventDefault();
                    openShareModal();
                });
            }
        });

        // Close modal events
        shareModalClose.addEventListener('click', closeShareModal);
        shareModalOverlay.addEventListener('click', function (e) {
            if (e.target === shareModalOverlay) {
                closeShareModal();
            }
        });

        // Keyboard close
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && shareModalOverlay.classList.contains('active')) {
                closeShareModal();
            }
        });

        // Copy URL functionality
        shareCopyBtn.addEventListener('click', function () {
            shareUrlInput.select();
            shareUrlInput.setSelectionRange(0, 99999); // For mobile devices

            try {
                document.execCommand('copy');

                // Show success feedback
                const originalText = this.textContent;
                this.textContent = 'Copied!';
                this.classList.add('copied');

                setTimeout(() => {
                    this.textContent = originalText;
                    this.classList.remove('copied');
                }, 2000);
            } catch (err) {
                console.error('Failed to copy: ', err);
            }
        });

        // Social platform sharing
        const sharePlatforms = document.querySelectorAll('.share-platform');
        sharePlatforms.forEach(platform => {
            platform.addEventListener('click', function () {
                const platformType = this.dataset.platform;
                const url = encodeURIComponent(shareUrlInput.value);
                const title = encodeURIComponent(document.title);

                let shareUrl = '';

                switch (platformType) {
                    case 'whatsapp':
                        shareUrl = `https://wa.me/?text=${title}%20${url}`;
                        break;
                    case 'facebook':
                        shareUrl = `https://www.facebook.com/sharer/sharer.php?u=${url}`;
                        break;
                    case 'twitter':
                        shareUrl = `https://twitter.com/intent/tweet?url=${url}&text=${title}`;
                        break;
                    case 'email':
                        shareUrl = `mailto:?subject=${title}&body=${url}`;
                        break;
                    case 'instagram':
                        // Instagram doesn't support direct URL sharing, so we'll copy to clipboard
                        shareUrlInput.select();
                        document.execCommand('copy');
                        alert('Link copied! You can now paste it in Instagram.');
                        return;
                }

                if (shareUrl) {
                    window.open(shareUrl, '_blank', 'width=600,height=400');
                }
            });
        });
    }

    // Lesson data is now handled within the video progress tracking functions

    // Enhanced save lesson functionality
    function initializeSaveLesson() {
        const saveButton = document.querySelector('.action-btn-primary');

        if (!saveButton || (!saveButton.textContent.includes('Save Lesson') && !saveButton.textContent.includes('Saved'))) {
            console.log('Save button not found or not visible');
            return;
        }

        const initialLessonId = window.currentLessonContext?.id || '';

        // Validate lesson ID exists
        if (!initialLessonId) {
            console.error('No lesson ID available for save functionality');
            saveButton.style.display = 'none';
            return;
        }

        @auth
        // Check saved status on page load
        fetch(`/dashboard/lesson/${initialLessonId}/check-saved`, {
            method: 'GET',
            headers: {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest'
            }
        })
            .then(response => response.json())
            .then(data => {
                if (String(window.currentLessonContext?.id) !== String(initialLessonId)) return;
                updateSaveButton(saveButton, data.saved);
            })
            .catch(error => console.error('Error checking save status:', error));
        @endauth

        if (saveButton.dataset.saveBound === 'true') {
            return;
        }
        saveButton.dataset.saveBound = 'true';

        // Add click event listener reading active lesson context dynamically
        saveButton.addEventListener('click', function (e) {
            e.preventDefault();
            e.stopPropagation();

            @guest
            if (window.openGuestTrackingModal) {
                window.openGuestTrackingModal('Sign up for a free account to bookmark and organize your favorite lessons.');
                return;
            }
            @endguest

            const ctx = window.currentLessonContext || {};
            const lessonId = ctx.id;
            if (!lessonId) return;

            const isSaved = this.dataset.saved === 'true';
            const originalContent = this.innerHTML;

            // Show loading state
            this.innerHTML = '<div class="loading-spinner"></div> ' + (isSaved ? 'Removing...' : 'Saving...');
            this.disabled = true;

            const url = isSaved ?
                `/dashboard/lesson/${lessonId}/unsave` :
                `/dashboard/lesson/${lessonId}/save`;

            const method = isSaved ? 'DELETE' : 'POST';

            // Prepare lesson data from current active lesson context
            const lessonData = {
                lesson_title: ctx.title || 'Unknown Lesson',
                lesson_subject: ctx.subject || 'General',
                lesson_instructor: ctx.instructor || 'Unknown',
                lesson_year: ctx.year || new Date().getFullYear().toString(),
                lesson_duration: ctx.totalDuration || 300,
                lesson_thumbnail: ctx.thumbnail || '',
                lesson_video_url: ctx.videoUrl || '',
                selected_level: ctx.levelGroup || 'primary-lower'
            };

            const requestData = isSaved ? {} : lessonData;

            fetch(url, {
                method: method,
                headers: {
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content'),
                    'Content-Type': 'application/json',
                    'Accept': 'application/json'
                },
                body: JSON.stringify(requestData)
            })
                .then(response => {
                    if (!response.ok) {
                        throw new Error(`HTTP ${response.status}`);
                    }
                    return response.json();
                })
                .then(data => {
                    if (data.success) {
                        updateSaveButton(this, data.saved);
                        showSuccessMessage(data.message || (isSaved ? 'Lesson removed from saved' : 'Lesson saved successfully'));
                    } else {
                        this.innerHTML = originalContent;
                        this.disabled = false;
                        alert(data.message || 'An error occurred while saving');
                    }
                })
                .catch(error => {
                    console.error('Save lesson error:', error);
                    this.innerHTML = originalContent;
                    this.disabled = false;
                    alert('Failed to save lesson. Please try again. Error: ' + error.message);
                });
        });
    }

    function updateSaveButton(button, isSaved) {
        if (isSaved) {
            button.innerHTML = `
                    <svg width="18" height="18" fill="currentColor" viewBox="0 0 24 24">
                        <path d="M19 21l-7-5-7 5V5a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2z"/>
                    </svg>
                    Saved
                `;
            button.style.backgroundColor = '#10b981';
            button.dataset.saved = 'true';
        } else {
            button.innerHTML = `
                    <svg width="18" height="18" fill="currentColor" viewBox="0 0 24 24">
                        <path d="M19 21l-7-5-7 5V5a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2z"/>
                    </svg>
                    Save Lesson
                `;
            button.style.backgroundColor = 'var(--primary-red)';
            button.dataset.saved = 'false';
            button.disabled = false;
        }
    }

    window.refreshRelatedSaveButtons = function () {
        @auth
        document.querySelectorAll('.action-icon-btn.save-btn').forEach(btn => {
            const id = btn.dataset.lessonId;
            if (!id) return;
            fetch(`/dashboard/lesson/${id}/check-saved`, {
                method: 'GET',
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
            }).then(res => res.json()).then(data => {
                if (data.saved) {
                    btn.dataset.saved = 'true';
                    btn.innerHTML = '<svg width="20" height="20" fill="currentColor" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" class="text-secondary-blue"><path d="M5 5a2 2 0 012-2h10a2 2 0 012 2v16l-7-3.5L5 21V5z"/></svg>';
                }
            }).catch(e => console.error(e));
        });
        @endauth
    };

    function initializeRelatedSaveButtons() {
        if (window.relatedSaveDelegationBound) {
            window.refreshRelatedSaveButtons();
            return;
        }
        window.relatedSaveDelegationBound = true;

        document.addEventListener('click', async function (e) {
            const saveBtn = e.target.closest('.action-icon-btn.save-btn');
            if (!saveBtn) return;

            e.preventDefault();
            e.stopPropagation();

            const card = saveBtn.closest('.related-video-item');

            // Check for restricted access
            if (card && card.classList.contains('restricted-lesson')) {
                const upgradePrompt = card.dataset.upgradePrompt ? JSON.parse(card.dataset.upgradePrompt) : null;
                const planSlug = (upgradePrompt && upgradePrompt.required_plan_slug) ? upgradePrompt.required_plan_slug : 'essential';

                if (window.openUpgradeModal) {
                    window.openUpgradeModal(planSlug);
                } else {
                    alert('Failed to save: please upgrade your current plan to save this lesson.');
                }
                return;
            }

            const lessonId = saveBtn.dataset.lessonId;
            if (!lessonId) return;

            @guest
            if (window.openGuestTrackingModal) {
                window.openGuestTrackingModal('Sign up for a free account to bookmark and organize your favorite lessons.');
            }
            return;
            @endguest

            const isSaved = saveBtn.dataset.saved === 'true';
            const originalHTML = saveBtn.innerHTML;

            saveBtn.innerHTML = '<div class="loading-spinner-small"></div>';
            saveBtn.disabled = true;

            const url = isSaved ? `/dashboard/lesson/${lessonId}/unsave` : `/dashboard/lesson/${lessonId}/save`;
            const method = isSaved ? 'DELETE' : 'POST';

            const lessonData = isSaved ? {} : {
                lesson_title: saveBtn.dataset.title || (card ? card.querySelector('.video-title').textContent : 'Untitled'),
                lesson_subject: saveBtn.dataset.subject || 'General',
                lesson_instructor: saveBtn.dataset.instructor || 'Unknown',
                lesson_year: saveBtn.dataset.year || new Date().getFullYear().toString(),
                lesson_thumbnail: saveBtn.dataset.thumbnail || '',
                lesson_duration: saveBtn.dataset.duration || '0:00',
                lesson_video_url: saveBtn.dataset.videoUrl || '',
                selected_level: saveBtn.dataset.selectedLevel || 'primary-lower'
            };

            try {
                const response = await fetch(url, {
                    method: method,
                    headers: {
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                        'Content-Type': 'application/json',
                        'Accept': 'application/json'
                    },
                    body: JSON.stringify(lessonData)
                });

                let data;
                try {
                    data = await response.json();
                } catch (e) {
                    throw new Error(`HTTP error! status: ${response.status}`);
                }

                if (!response.ok) {
                    if (data && data.message) {
                        alert(data.message);
                    } else {
                        throw new Error(`HTTP error! status: ${response.status}`);
                    }
                    saveBtn.innerHTML = originalHTML;
                    return;
                }

                if (data.success) {
                    saveBtn.dataset.saved = data.saved ? 'true' : 'false';
                    saveBtn.innerHTML = data.saved ? '<svg width="20" height="20" fill="currentColor" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" class="text-secondary-blue"><path d="M5 5a2 2 0 012-2h10a2 2 0 012 2v16l-7-3.5L5 21V5z"/></svg>' : '<svg width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M5 5a2 2 0 012-2h10a2 2 0 012 2v16l-7-3.5L5 21V5z"/></svg>';
                    if (window.showSuccessMessage) window.showSuccessMessage(data.message);
                } else {
                    saveBtn.innerHTML = originalHTML;
                    if (data.message) alert(data.message);
                }
            } catch (error) {
                console.error('Save error:', error);
                saveBtn.innerHTML = originalHTML;
            } finally {
                saveBtn.disabled = false;
            }
        });

        window.refreshRelatedSaveButtons();
    }

    // Enhanced search functionality
    function initializeSearch() {
        // Listen for the global-search event from the header
        window.addEventListener('global-search', function (e) {
            const query = e.detail.query.trim();
            if (query.length > 2) {
                console.log('Searching for:', query);
                // Filter video items on the page
                const videoItems = document.querySelectorAll('.video-item-card');
                videoItems.forEach(item => {
                    const title = item.querySelector('.video-item-title')?.textContent.toLowerCase() || '';
                    if (title.includes(query)) {
                        item.style.display = 'flex';
                    } else {
                        item.style.display = 'none';
                    }
                });
            } else if (query.length === 0) {
                // Restore all items if search is cleared
                const videoItems = document.querySelectorAll('.video-item-card');
                videoItems.forEach(item => item.style.display = 'flex');
            }
        });
    }

    // Keyboard shortcuts
    function initializeKeyboardShortcuts() {
        document.addEventListener('keydown', function (e) {
            // Ctrl/Cmd + S to save notes (when notes editor is open)
            if ((e.ctrlKey || e.metaKey) && e.key === 's') {
                e.preventDefault();
                const notesWrapper = document.getElementById('notesWrapper');
                const saveNotesBtn = document.getElementById('saveNotesBtn');
                if (notesWrapper && notesWrapper.style.display !== 'none' && saveNotesBtn) {
                    saveNotesBtn.click();
                    showSuccessMessage('Notes saved with Ctrl+S! 💾');
                }
            }

            // Ctrl/Cmd + E to export notes
            if ((e.ctrlKey || e.metaKey) && e.key === 'e') {
                e.preventDefault();
                if (!document.getElementById('notesEditorSection').classList.contains('hidden')) {
                    document.getElementById('exportNotesBtn').click();
                }
            }

            // Ctrl/Cmd + N to toggle notes editor
            if ((e.ctrlKey || e.metaKey) && e.key === 'n') {
                e.preventDefault();
                document.getElementById('addNotesBtn').click();
            }

            // Video player shortcuts (only when not typing in text fields)
            const activeEl = document.activeElement;
            const isTyping = activeEl && (
                activeEl.tagName === 'INPUT' ||
                activeEl.tagName === 'TEXTAREA' ||
                activeEl.isContentEditable ||
                activeEl.closest('.ql-editor') ||
                activeEl.closest('emoji-picker')
            );

            if (!isTyping && !e.ctrlKey && !e.metaKey && !e.altKey) {
                // 'f' or 'F' to toggle Fullscreen
                if (e.key === 'f' || e.key === 'F') {
                    e.preventDefault();
                    const fsBtn = document.getElementById('fullscreenToggle');
                    if (fsBtn) fsBtn.click();
                }
                // 't' or 'T' to toggle Theater Mode
                if (e.key === 't' || e.key === 'T') {
                    e.preventDefault();
                    const theaterBtn = document.getElementById('theaterModeToggle') || document.getElementById('focusModeToggle');
                    if (theaterBtn) theaterBtn.click();
                }
            }
        });
    }

    // Utility functions
    function debounce(func, wait) {
        let timeout;
        return function executedFunction(...args) {
            const later = () => {
                clearTimeout(timeout);
                func(...args);
            };
            clearTimeout(timeout);
            timeout = setTimeout(later, wait);
        };
    }

    function showSuccessMessage(message) {
        // Remove any existing toast
        document.querySelectorAll('.digilearn-toast, .success-message').forEach(el => el.remove());

        const toast = document.createElement('div');
        toast.className = 'digilearn-toast';
        toast.setAttribute('role', 'alert');
        toast.innerHTML = `
            <div class="toast-content">
                <div class="toast-icon">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                        <polyline points="20 6 9 17 4 12"></polyline>
                    </svg>
                </div>
                <span class="toast-message">${message}</span>
            </div>
            <button class="toast-close" type="button" aria-label="Dismiss notification">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                    <line x1="18" y1="6" x2="6" y2="18"></line>
                    <line x1="6" y1="6" x2="18" y2="18"></line>
                </svg>
            </button>
        `;

        document.body.appendChild(toast);

        const dismiss = () => {
            toast.classList.add('toast-hiding');
            setTimeout(() => {
                if (toast.parentNode) toast.remove();
            }, 250);
        };

        const closeBtn = toast.querySelector('.toast-close');
        if (closeBtn) {
            closeBtn.addEventListener('click', (e) => {
                e.stopPropagation();
                dismiss();
            });
        }

        setTimeout(dismiss, 3500);
    }

    function showResourceAvailabilityMessage(type) {
        const messageDiv = document.createElement('div');
        messageDiv.className = 'no-documents-message';

        let displayType = type === 'ppt' ? 'PPT' : (type === 'quiz' ? 'quiz' : 'document');
        let messageText = type === 'quiz'
            ? `No quiz for this lesson yet.`
            : `No ${displayType} found for this lesson yet.`;

        messageDiv.innerHTML = `
                <i class="fas fa-info-circle"></i>
                ${messageText}
            `;

        // Style the message using class for CSP compliance
        messageDiv.classList.add('csp-success-modal');

        // Add close button
        const closeBtn = document.createElement('button');
        closeBtn.innerHTML = '<i class="fas fa-times"></i>';
        closeBtn.classList.add('csp-modal-close');
        closeBtn.onclick = () => messageDiv.remove();

        messageDiv.appendChild(closeBtn);
        document.body.appendChild(messageDiv);

        // Auto-remove after 5 seconds
        setTimeout(() => {
            if (messageDiv.parentNode) {
                messageDiv.remove();
            }
        }, 5000);
    }

    // IndexedDB Notes Manager for offline-first functionality
    class NotesManager {
        constructor() {
            this.dbName = 'DigiLearnNotes';
            this.version = 1;
            this.db = null;
            this.lessonId = String(window.currentLessonContext?.id || '');
            this.userId = '{{ auth()->id() }}';
            this.syncInterval = null;
            this.isOnline = navigator.onLine;
            this.pendingSyncs = new Set();
            window.activeNotesManager = this;
        }

        async init() {
            try {
                this.db = await this.openDB();
                this.setupOnlineOfflineListeners();
                this.startPeriodicSync();
                console.log('NotesManager initialized');
            } catch (error) {
                console.error('Failed to initialize NotesManager:', error);
                // Fallback to localStorage
                this.useLocalStorage = true;
            }
        }

        async openDB() {
            return new Promise((resolve, reject) => {
                const request = indexedDB.open(this.dbName, this.version);

                request.onerror = () => {
                    console.warn('IndexedDB not available, falling back to localStorage');
                    this.useLocalStorage = true;
                    reject(new Error('IndexedDB not available'));
                };

                request.onsuccess = (event) => {
                    resolve(event.target.result);
                };

                request.onupgradeneeded = (event) => {
                    const db = event.target.result;

                    // Create notes store
                    if (!db.objectStoreNames.contains('notes')) {
                        const notesStore = db.createObjectStore('notes', { keyPath: 'id' });
                        notesStore.createIndex('lessonId', 'lessonId', { unique: false });
                        notesStore.createIndex('userId', 'userId', { unique: false });
                        notesStore.createIndex('lastModified', 'lastModified', { unique: false });
                    }

                    // Create sync queue store
                    if (!db.objectStoreNames.contains('syncQueue')) {
                        const syncStore = db.createObjectStore('syncQueue', { keyPath: 'id', autoIncrement: true });
                        syncStore.createIndex('lessonId', 'lessonId', { unique: false });
                        syncStore.createIndex('timestamp', 'timestamp', { unique: false });
                    }
                };
            });
        }

        setupOnlineOfflineListeners() {
            window.addEventListener('online', () => {
                this.isOnline = true;
                console.log('Back online - syncing notes');
                this.syncWithServer();
            });

            window.addEventListener('offline', () => {
                this.isOnline = false;
                console.log('Gone offline - notes will be cached locally');
            });
        }

        startPeriodicSync() {
            // Sync every 30 seconds when online
            this.syncInterval = setInterval(() => {
                if (this.isOnline && !this.useLocalStorage) {
                    this.syncWithServer();
                }
            }, 30000);
        }

        async saveNoteLocally(noteData) {
            // Validate character limit
            const MAX_CHARS = 1000;
            const textContent = this.extractTextFromHTML(noteData.content || '');
            if (textContent.length > MAX_CHARS) {
                throw new Error(`Note content exceeds ${MAX_CHARS} character limit. Current: ${textContent.length}`);
            }

            if (this.useLocalStorage) {
                const key = `note_${this.lessonId}`;
                localStorage.setItem(key, JSON.stringify({
                    ...noteData,
                    lastModified: Date.now(),
                    synced: false
                }));
                return;
            }

            const note = {
                id: `${this.userId}_${this.lessonId}`,
                userId: this.userId,
                lessonId: this.lessonId,
                title: noteData.title || '',
                content: noteData.content || '',
                lastModified: Date.now(),
                synced: false,
                version: Date.now() // For conflict resolution
            };

            return new Promise((resolve, reject) => {
                const transaction = this.db.transaction(['notes'], 'readwrite');
                const store = transaction.objectStore('notes');
                const request = store.put(note);

                request.onsuccess = () => {
                    console.log('Note saved locally');
                    resolve(note);
                };

                request.onerror = () => {
                    console.error('Failed to save note locally');
                    reject(new Error('Failed to save locally'));
                };
            });
        }

        extractTextFromHTML(html) {
            const tempDiv = document.createElement('div');
            tempDiv.innerHTML = html;
            return tempDiv.textContent || tempDiv.innerText || '';
        }

        async loadNoteLocally() {
            if (this.useLocalStorage) {
                const key = `note_${this.lessonId}`;
                const data = localStorage.getItem(key);
                return data ? JSON.parse(data) : null;
            }

            return new Promise((resolve, reject) => {
                const transaction = this.db.transaction(['notes'], 'readonly');
                const store = transaction.objectStore('notes');
                const request = store.get(`${this.userId}_${this.lessonId}`);

                request.onsuccess = () => {
                    resolve(request.result || null);
                };

                request.onerror = () => {
                    reject(new Error('Failed to load note locally'));
                };
            });
        }

        async syncWithServer() {
            if (!this.isOnline || this.useLocalStorage) return;

            try {
                // Get all unsynced notes
                const unsyncedNotes = await this.getUnsyncedNotes();

                for (const note of unsyncedNotes) {
                    await this.syncNoteToServer(note);
                }

                // Load latest from server to check for conflicts
                await this.loadFromServer();

            } catch (error) {
                console.error('Sync failed:', error);
            }
        }

        async getUnsyncedNotes() {
            return new Promise((resolve, reject) => {
                const transaction = this.db.transaction(['notes'], 'readonly');
                const store = transaction.objectStore('notes');
                const index = store.index('lastModified');
                const request = index.openCursor();
                const unsynced = [];

                request.onsuccess = (event) => {
                    const cursor = event.target.result;
                    if (cursor) {
                        if (!cursor.value.synced) {
                            unsynced.push(cursor.value);
                        }
                        cursor.continue();
                    } else {
                        resolve(unsynced);
                    }
                };

                request.onerror = () => reject(new Error('Failed to get unsynced notes'));
            });
        }

        async syncNoteToServer(note) {
            try {
                const response = await fetch(`/dashboard/lesson/${this.lessonId}/user-notes`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
                    },
                    body: JSON.stringify({
                        title: note.title,
                        content: note.content
                    })
                });

                const data = await response.json();

                if (data.success) {
                    // Mark as synced
                    await this.markNoteSynced(note.id);
                    console.log('Note synced to server');
                }
            } catch (error) {
                console.error('Failed to sync note:', error);
                // Will retry on next sync
            }
        }

        async markNoteSynced(noteId) {
            return new Promise((resolve, reject) => {
                const transaction = this.db.transaction(['notes'], 'readwrite');
                const store = transaction.objectStore('notes');
                const request = store.get(noteId);

                request.onsuccess = () => {
                    const note = request.result;
                    if (note) {
                        note.synced = true;
                        const updateRequest = store.put(note);
                        updateRequest.onsuccess = () => resolve();
                        updateRequest.onerror = () => reject(new Error('Failed to mark synced'));
                    } else {
                        resolve();
                    }
                };

                request.onerror = () => reject(new Error('Failed to get note for sync'));
            });
        }

        async loadFromServer() {
            try {
                const response = await fetch(`/dashboard/lesson/${this.lessonId}/user-notes`, {
                    method: 'GET',
                    headers: {
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
                    }
                });

                const data = await response.json();

                if (data.success && data.note) {
                    const serverNote = data.note;
                    const localNote = await this.loadNoteLocally();

                    // Check for conflicts
                    if (localNote && localNote.lastModified > new Date(serverNote.updated_at).getTime()) {
                        // Local is newer, keep local but mark for sync
                        console.log('Local note is newer, keeping local version');
                    } else {
                        // Server is newer or same, update local
                        await this.saveNoteLocally({
                            title: serverNote.title || '',
                            content: serverNote.content || '',
                            synced: true
                        });
                        console.log('Updated local note from server');
                    }
                }
            } catch (error) {
                console.error('Failed to load from server:', error);
            }
        }

        destroy() {
            if (this.syncInterval) {
                clearInterval(this.syncInterval);
            }
            if (this.db) {
                this.db.close();
            }
        }
    }

    // Course tabs functionality
    function initializeCourseTabs() {
        console.log('testcoursecards')
        const tabButtons = document.querySelectorAll('.tab-btn');
        const tabContents = document.querySelectorAll('.tab-content');

        tabButtons.forEach(button => {
            button.addEventListener('click', function () {
                const tabName = this.dataset.tab;

                // Remove active class from all buttons
                tabButtons.forEach(btn => btn.classList.remove('active'));
                // Add active class to clicked button
                this.classList.add('active');

                // Hide all tab contents
                tabContents.forEach(content => content.classList.remove('active'));
                // Show selected tab content
                const targetContent = document.getElementById(tabName + '-tab');
                if (targetContent) {
                    targetContent.classList.add('active');
                }
            });
        });
    }

    // Video progress tracking functionality
    let videoProgressTracker = null;

    // Initialize video progress tracking
    function initializeVideoProgressTracking(dynamicVideoElement = null) {
        console.log('=== Starting Video Progress Tracking Initialization ===');

        const ctx = window.currentLessonContext || {};
        const lessonId = ctx.id || '';
        const lessonTitle = ctx.title || 'Unknown';
        const lessonSubject = ctx.subject || 'General';
        const lessonLevel = ctx.level || 'unknown';
        const lessonLevelGroup = ctx.levelGroup || 'primary-lower';
        const totalDuration = parseInt(ctx.totalDuration, 10) || 300;

        console.log('Lesson Data with Duration:', {
            lessonId,
            lessonTitle,
            lessonSubject,
            lessonLevel,
            lessonLevelGroup,
            totalDuration
        });

        if (!lessonId) {
            console.warn('No lesson ID found - skipping progress tracking');
            return;
        }

        // Find video element
        let videoElement = dynamicVideoElement;
        
        if (!videoElement) {
            const selectors = [
                '.video-container mux-player',
                '.video-container video',
                '.video-container iframe',
                '.video-player video',
                '.video-player iframe',
                'mux-player',
                'video[controls]',
                'iframe[src*="youtube.com"]',
                'iframe[src*="vimeo.com"]',
                'iframe[src*="mux.com"]'
            ];

            for (const selector of selectors) {
                const found = document.querySelector(selector);
                if (found) {
                    videoElement = found;
                    console.log('Found video element with selector:', selector);
                    break;
                }
            }
        }

        if (!videoElement) {
            console.warn('No video element found yet. Will wait for mainVideoStarted event.');
            return;
        }

        // If tracker is already initialized, don't do it again
        if (typeof videoProgressTracker !== 'undefined' && videoProgressTracker !== null) {
            console.log('VideoProgressTracker already initialized');
            return;
        }

        console.log('Video element found:', {
            tagName: videoElement.tagName,
            src: videoElement.src || videoElement.getAttribute('src'),
            type: videoElement.getAttribute('type') || 'iframe'
        });

        // Initialize tracker with proper error handling
        try {
            const lessonData = {
                id: lessonId,
                title: lessonTitle,
                subject: lessonSubject,
                level: lessonLevel,
                level_group: lessonLevelGroup
            };

            videoProgressTracker = new VideoProgressTracker(
                videoElement,
                lessonId,
                lessonData,
                totalDuration  // Pass actual duration here
            );
            videoProgressTracker.init();
            console.log('VideoProgressTracker initialized successfully');
        } catch (error) {
            console.error('Failed to initialize VideoProgressTracker:', error);
        }
    }

    class VideoProgressTracker {
        constructor(videoElement, lessonId, lessonData, providedDuration) {
            this.videoElement = videoElement || null;
            this.lessonId = lessonId;
            this.lessonData = lessonData;
            this.watchTime = 0;
            this.lastUpdateTime = null;
            this.totalDuration = providedDuration || 300; // Use provided duration
            this.progressInterval = null;
            this.youtubeInterval = null;
            this.isTracking = false;
            this.isPlaying = false;
            this.lastReportedProgress = 0;
            this.csrfToken = this.getCsrfToken();
            this.reportThreshold = 10; // Report every 10 seconds
            this.lastReportTime = 0;
            this.youtubePlayer = null; // For YouTube API player instance
            this.vimeoPlayer = null; // For Vimeo Player API instance
            this.vimeoCurrentTime = 0;
            this.hasSentUnloadProgress = false;

            console.log('VideoProgressTracker constructor:', {
                videoElement: this.videoElement?.tagName,
                lessonId: this.lessonId,
                providedDuration: providedDuration,
                totalDuration: this.totalDuration,
                csrfTokenAvailable: !!this.csrfToken
            });
        }

        getCsrfToken() {
            const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
            if (!token) {
                console.warn('CSRF token not found in meta tags');
            }
            return token;
        }

        init() {
            console.log('Initializing VideoProgressTracker with duration:', this.totalDuration);

            if (this.videoElement.tagName === 'VIDEO' || this.videoElement.tagName === 'MUX-PLAYER') {
                console.log('Detected HTML5/Mux media element');
                this.initHTML5Video();
            } else if (this.videoElement.tagName === 'IFRAME') {
                console.log('Detected iframe element');
                this.initIframeVideo();
                // IMPORTANT: Don't call startPeriodicTracking() here!
                // It will be called only when video actually starts playing
            }

            // Track page visibility (bound so destroy() removes it on lesson switch)
            this.boundVisibilityHandler = () => {
                if (document.hidden) {
                    this.pauseTracking();
                } else if (this.isPlaying) {
                    this.resumeTracking();
                }
            };
            document.addEventListener('visibilitychange', this.boundVisibilityHandler);

            // Report progress reliably before unload / pagehide
            this.boundUnloadHandler = () => {
                if (this.hasSentUnloadProgress) return;
                if (this.watchTime >= 1) {
                    this.hasSentUnloadProgress = true;
                    this.reportProgress(true, true);
                }
            };
            window.addEventListener('pagehide', this.boundUnloadHandler);
            window.addEventListener('beforeunload', this.boundUnloadHandler);

            console.log('VideoProgressTracker initialization complete');
        }

        initHTML5Video() {
            console.log('Setting up HTML5 video tracking');

            this.videoElement.addEventListener('loadedmetadata', () => {
                const elementDuration = this.videoElement.duration;
                console.log('Video metadata loaded:', {
                    elementDuration: elementDuration,
                    providedDuration: this.totalDuration,
                    usingDuration: elementDuration || this.totalDuration
                });

                // Use element duration if available and different from provided
                if (elementDuration && elementDuration > 0) {
                    this.totalDuration = elementDuration;
                }
            });

            // ONLY track on actual play event
            this.videoElement.addEventListener('play', () => {
                console.log('✓ Video started playing - STARTING TRACKER');
                this.isPlaying = true;
                this.startTracking();
            });

            this.videoElement.addEventListener('pause', () => {
                console.log('Video paused - STOPPING TRACKER');
                this.isPlaying = false;
                this.pauseTracking();
                this.reportProgress();
            });

            this.videoElement.addEventListener('ended', () => {
                console.log('Video ended - reporting final progress');
                this.isPlaying = false;
                this.pauseTracking();
                this.reportProgress(true);
            });

            this.videoElement.addEventListener('timeupdate', () => {
                if (this.isTracking && this.isPlaying) {
                    const currentTime = Date.now();

                    if (this.lastUpdateTime) {
                        const timeDiff = Math.min((currentTime - this.lastUpdateTime) / 1000, 2.0);
                        this.watchTime += timeDiff;
                    }

                    this.lastUpdateTime = currentTime;

                    // Report periodically
                    if (currentTime - this.lastReportTime >= (this.reportThreshold * 1000)) {
                        this.reportProgress();
                        this.lastReportTime = currentTime;
                    }
                }
            });

            // Catch muted autoplay that already started before listeners attached
            if (!this.videoElement.paused && !this.videoElement.ended) {
                this.isPlaying = true;
                this.startTracking();
            }
        }

        initIframeVideo() {
            console.log('Setting up iframe video tracking with duration:', this.totalDuration);

            const iframeSrc = this.videoElement.getAttribute('src') || '';

            console.log('Iframe source detected:', iframeSrc);

            if (iframeSrc.includes('vimeo.com')) {
                this.initVimeoTracking();
            } else if (iframeSrc.includes('youtube.com') || iframeSrc.includes('youtu.be')) {
                this.initYouTubeTracking();
            } else if (iframeSrc.includes('mux.com')) {
                this.initMuxTracking();
            } else {
                console.warn('Unknown iframe video source, using periodic tracking');
                this.initGenericIframeTracking();
            }
        }

        initVimeoTracking() {
            console.log('Setting up Vimeo API tracking');

            try {
                // Use Vimeo Player API
                const player = new Vimeo.Player(this.videoElement);
                this.vimeoPlayer = player;

                player.on('play', () => {
                    console.log('✓ Vimeo video PLAYING - STARTING TRACKER');
                    this.isPlaying = true;
                    this.startTracking();
                });

                player.on('pause', () => {
                    console.log('Vimeo video PAUSED - STOPPING TRACKER');
                    this.isPlaying = false;
                    this.pauseTracking();
                    this.reportProgress();
                });

                player.on('ended', () => {
                    console.log('Vimeo video ENDED - reporting final progress');
                    this.isPlaying = false;
                    this.pauseTracking();
                    this.reportProgress(true);
                });

                player.on('timeupdate', (data) => {
                    this.vimeoCurrentTime = Number(data?.seconds) || 0;
                    if (this.isTracking && this.isPlaying) {
                        const currentTime = Date.now();

                        if (this.lastUpdateTime) {
                            const timeDiff = Math.min((currentTime - this.lastUpdateTime) / 1000, 2.0);
                            this.watchTime += timeDiff;
                        }

                        this.lastUpdateTime = currentTime;

                        // Report periodically
                        if (currentTime - this.lastReportTime >= (this.reportThreshold * 1000)) {
                            console.log('Vimeo timeupdate:', {
                                currentSeconds: data.seconds,
                                duration: data.duration,
                                watchTime: this.watchTime
                            });
                            this.reportProgress();
                            this.lastReportTime = currentTime;
                        }
                    }
                });

                // Catch muted Vimeo autoplay if playback already started before listener bound
                player.getPaused().then(paused => {
                    if (!paused && !this.isPlaying) {
                        this.isPlaying = true;
                        this.startTracking();
                    }
                }).catch(() => {});

                // Get actual duration from Vimeo
                player.getDuration().then(duration => {
                    console.log('Vimeo actual duration:', duration);
                    this.totalDuration = duration;
                }).catch(error => {
                    console.error('Error getting Vimeo duration:', error);
                });

            } catch (error) {
                console.error('Vimeo API initialization failed:', error);
                console.log('Falling back to periodic tracking');
                this.initGenericIframeTracking();
            }
        }

        initYouTubeTracking() {
            console.log('Setting up YouTube IFrame API tracking');

            // Wait for YouTube IFrame API to be ready
            const checkYTReady = () => {
                if (typeof YT !== 'undefined' && YT.Player) {
                    console.log('YouTube API ready, binding to existing iframe');
                    this.bindYouTubePlayer();
                } else {
                    console.log('Waiting for YouTube API...');
                    setTimeout(checkYTReady, 100);
                }
            };

            checkYTReady();
        }

        bindYouTubePlayer() {
            console.log('Binding YouTube player to iframe');

            try {
                // Ensure the iframe has an ID for the YT.Player constructor
                if (!this.videoElement.id) {
                    this.videoElement.id = 'yt-player-' + Date.now();
                }

                const player = new YT.Player(this.videoElement.id, {
                    events: {
                        'onReady': (event) => {
                            console.log('✓ YouTube player ready');
                            // Get actual duration
                            const duration = event.target.getDuration();
                            if (duration > 0) {
                                this.totalDuration = duration;
                                console.log('YouTube actual duration:', duration);
                            }
                            if (typeof event.target.getPlayerState === 'function' && event.target.getPlayerState() === YT.PlayerState.PLAYING) {
                                this.isPlaying = true;
                                this.startTracking();
                            }
                        },
                        'onStateChange': (event) => {
                            // -1 (unstarted), 0 (ended), 1 (playing), 2 (paused), 3 (buffering), 5 (cued)
                            const state = event.data;
                            const stateNames = {
                                '-1': 'unstarted',
                                '0': 'ended',
                                '1': 'playing',
                                '2': 'paused',
                                '3': 'buffering',
                                '5': 'cued'
                            };

                            console.log('YouTube state changed to:', stateNames[state] + ' (' + state + ')');

                            if (state === YT.PlayerState.PLAYING) {
                                console.log('✓ YouTube video PLAYING - STARTING TRACKER');
                                this.isPlaying = true;
                                this.startTracking();
                            } else if (state === YT.PlayerState.PAUSED) {
                                console.log('YouTube video PAUSED - STOPPING TRACKER');
                                this.isPlaying = false;
                                this.pauseTracking();
                                this.reportProgress();
                            } else if (state === YT.PlayerState.ENDED) {
                                console.log('YouTube video ENDED - reporting final progress');
                                this.isPlaying = false;
                                this.pauseTracking();
                                this.reportProgress(true);
                            }
                        },
                        'onError': (event) => {
                            console.error('YouTube player error:', event.data);
                            // Fallback to generic tracking on error
                            this.initGenericIframeTracking();
                        }
                    }
                });

                // Store player instance for periodic checks
                this.youtubePlayer = player;

                if (this.youtubeInterval) {
                    clearInterval(this.youtubeInterval);
                }

                // Add periodic progress check for YouTube
                this.youtubeInterval = setInterval(() => {
                    if (this.youtubePlayer && this.isPlaying && this.isTracking) {
                        try {
                            const currentTime = this.youtubePlayer.getCurrentTime();
                            const duration = this.youtubePlayer.getDuration();

                            if (duration > 0) {
                                this.totalDuration = duration;
                            }

                            const currentTime_Date = Date.now();

                            if (this.lastUpdateTime) {
                                const timeDiff = Math.min((currentTime_Date - this.lastUpdateTime) / 1000, 2.0);
                                this.watchTime += timeDiff;
                            }

                            this.lastUpdateTime = currentTime_Date;

                            // Report periodically
                            if (currentTime_Date - this.lastReportTime >= (this.reportThreshold * 1000)) {
                                console.log('YouTube progress:', {
                                    currentSeconds: Math.round(currentTime),
                                    duration: Math.round(duration),
                                    watchTime: this.watchTime,
                                    completion: ((this.watchTime / duration) * 100).toFixed(1) + '%'
                                });
                                this.reportProgress();
                                this.lastReportTime = currentTime_Date;
                            }
                        } catch (error) {
                            console.error('Error updating YouTube progress:', error);
                        }
                    }
                }, 1000); // Check every second

                console.log('YouTube player created successfully');

            } catch (error) {
                console.error('YouTube player initialization failed:', error);
                console.log('Falling back to generic iframe tracking');
                this.initGenericIframeTracking();
            }
        }

        initMuxTracking() {
            console.log('Setting up Mux tracking');

            // Mux uses standard video events if loaded correctly
            // Check if it has a video element inside
            const innerVideo = this.videoElement.querySelector('video');

            if (innerVideo) {
                // Use HTML5 tracking for the inner video
                this.videoElement = innerVideo;
                this.initHTML5Video();
            } else {
                console.log('Mux iframe without inner video, using periodic tracking');
                this.initGenericIframeTracking();
            }
        }

        initGenericIframeTracking() {
            console.log('Setting up generic iframe tracking (periodic method)');

            // For unknown iframe sources, use periodic tracking
            // but only when page is visible and user has interacted
            let isUserFocused = false;

            this.videoElement.addEventListener('mouseenter', () => {
                isUserFocused = true;
                if (!this.isPlaying) {
                    console.log('User focused on video iframe');
                    this.isPlaying = true;
                    this.startTracking();
                    this.startPeriodicTracking();
                }
            });

            this.videoElement.addEventListener('mouseleave', () => {
                isUserFocused = false;
            });

            // Detect via page focus (user clicking in iframe triggers focus)
            this.videoElement.addEventListener('focus', () => {
                if (!this.isPlaying) {
                    console.log('Video iframe gained focus - assuming playback');
                    this.isPlaying = true;
                    this.startTracking();
                    this.startPeriodicTracking();
                }
            });

            // Listen for visibility changes
            document.addEventListener('visibilitychange', () => {
                if (!document.hidden && this.isPlaying && !this.progressInterval) {
                    this.startPeriodicTracking();
                }
            });
        }

        startPeriodicTracking() {
            // Only start if we've confirmed the video is playing
            if (!this.isPlaying) {
                console.log('Not starting periodic tracking - video not playing yet');
                return;
            }

            console.log('Starting periodic tracking with duration:', this.totalDuration);
            this.progressInterval = setInterval(() => {
                if (!document.hidden && this.isPlaying) {
                    this.watchTime += 5;
                    console.log('Periodic watch time update:', {
                        watchTime: this.watchTime,
                        totalDuration: this.totalDuration,
                        isPlaying: this.isPlaying,
                        completion: ((this.watchTime / this.totalDuration) * 100).toFixed(1) + '%'
                    });
                    this.reportProgress();
                } else if (document.hidden) {
                    console.log('Page hidden, pausing periodic tracking');
                    if (this.progressInterval) {
                        clearInterval(this.progressInterval);
                        this.progressInterval = null;
                    }
                }
            }, 5000);
        }

        startTracking() {
            if (!this.isTracking && this.isPlaying) {
                this.isTracking = true;
                this.lastUpdateTime = Date.now();
                this.lastReportTime = Date.now();
                console.log('✓✓ Started tracking video progress with duration:', this.totalDuration);
            }
        }

        pauseTracking() {
            this.isTracking = false;
            console.log('Paused tracking video progress');
        }

        resumeTracking() {
            if (this.isPlaying && !this.isTracking) {
                this.startTracking();
                console.log('Resumed tracking video progress');
            }
        }

        async reportProgress(forceComplete = false, useKeepalive = false) {
            @guest
            return; // Progress is only persisted for authenticated users
            @endguest

            const wholeSeconds = Math.floor(this.watchTime);
            if (wholeSeconds < 1 && !forceComplete) {
                return; // Don't report if less than 1 second watched
            }

            try {
                const currentTime = Number(this.videoElement?.currentTime)
                    || (this.youtubePlayer && typeof this.youtubePlayer.getCurrentTime === 'function' ? this.youtubePlayer.getCurrentTime() : 0)
                    || this.vimeoCurrentTime
                    || 0;

                const progressData = {
                    watch_time: wholeSeconds,
                    current_timestamp: Math.floor(currentTime),
                    total_duration: this.totalDuration, // Use actual duration
                    lesson_data: this.lessonData
                };

                console.log('Reporting progress to backend:', progressData);

                const response = await fetch(`/dashboard/lesson/${this.lessonId}/progress`, {
                    method: 'POST',
                    keepalive: !!useKeepalive,
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': this.csrfToken,
                        'Accept': 'application/json'
                    },
                    body: JSON.stringify(progressData)
                });

                const result = await response.json();

                console.log('Progress report response:', result);

                if (result.success) {
                    this.lastReportedProgress = result.completion_percentage || 0;
                    this.watchTime = Math.max(0, this.watchTime - wholeSeconds); // Preserve sub-second remainder
                    this.lastUpdateTime = Date.now();

                    if (result.fully_completed) {
                        console.log('🎉 Lesson completed!');
                        if (typeof showSuccessMessage === 'function') {
                            showSuccessMessage('Lesson completed! 🎉');
                        }

                        // CRITICAL: Refresh progress dashboard after lesson completes
                        this.refreshProgressDashboard();
                    }
                } else {
                    console.error('Failed to report progress:', result);
                }
            } catch (error) {
                console.error('Error reporting progress:', error);
            }
        }

        // Add this new method to refresh the dashboard
        refreshProgressDashboard() {
            console.log('Refreshing progress dashboard...');

            // Send signal to parent window if in iframe
            if (window.parent !== window) {
                window.parent.postMessage({
                    type: 'PROGRESS_UPDATED',
                    lessonId: this.lessonId
                }, '*');
            }

            // Also try direct refresh of my-progress page if it's open
            try {
                fetch('/dashboard/my-progress/refresh', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': this.csrfToken,
                        'Accept': 'application/json'
                    }
                })
                    .then(response => response.json())
                    .then(data => {
                        console.log('Progress dashboard refresh successful');
                        // Trigger custom event for other pages to listen to
                        window.dispatchEvent(new CustomEvent('progressUpdated', { detail: data }));
                    })
                    .catch(error => console.error('Error refreshing dashboard:', error));
            } catch (error) {
                console.error('Dashboard refresh error:', error);
            }
        }

        destroy() {
            this.pauseTracking();
            this.isPlaying = false;
            if (this.progressInterval) {
                clearInterval(this.progressInterval);
                this.progressInterval = null;
            }
            if (this.youtubeInterval) {
                clearInterval(this.youtubeInterval);
                this.youtubeInterval = null;
            }
            if (this.boundVisibilityHandler) {
                document.removeEventListener('visibilitychange', this.boundVisibilityHandler);
                this.boundVisibilityHandler = null;
            }
            if (this.boundUnloadHandler) {
                window.removeEventListener('pagehide', this.boundUnloadHandler);
                window.removeEventListener('beforeunload', this.boundUnloadHandler);
                this.boundUnloadHandler = null;
            }
            if (this.youtubePlayer && typeof this.youtubePlayer.destroy === 'function') {
                try { this.youtubePlayer.destroy(); } catch (e) {}
                this.youtubePlayer = null;
            }
            if (this.vimeoPlayer && typeof this.vimeoPlayer.destroy === 'function') {
                try { this.vimeoPlayer.destroy(); } catch (e) {}
                this.vimeoPlayer = null;
            }
            if (!this.hasSentUnloadProgress && this.watchTime >= 1) {
                this.hasSentUnloadProgress = true;
                this.reportProgress(true, true);
            }
        }
    }

    // Enhanced Analytics Tracking for Related Lessons
    function trackLessonAnalytics(lessonId, eventType, metadata = {}) {
        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || (typeof VideoProgressTracker !== 'undefined' ? new VideoProgressTracker().csrfToken : '');

        fetch('/api/lessons/track-analytics', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrfToken,
                'Accept': 'application/json'
            },
            body: JSON.stringify({
                lesson_id: lessonId,
                event_type: eventType,
                metadata: metadata
            })
        }).catch(e => console.debug('Analytics ping failed (non-blocking)'));
    }

    // Initialize analytics on DOM ready
    document.addEventListener('DOMContentLoaded', function () {
        // Description Expand/Collapse Logic
        const descriptionContent = document.getElementById('lessonDescriptionContent');
        const descriptionToggle = document.getElementById('lessonDescriptionToggle');

        if (descriptionContent && descriptionToggle) {
            const checkOverflow = () => {
                const hasOverflow = descriptionContent.scrollHeight > descriptionContent.offsetHeight + 2;
                descriptionToggle.style.display = hasOverflow ? 'block' : 'none';
            };

            // Check multiple times as content might load (images, etc)
            [100, 500, 1500, 3000].forEach(delay => {
                setTimeout(checkOverflow, delay);
            });

            window.addEventListener('resize', checkOverflow);

            descriptionToggle.addEventListener('click', function () {
                descriptionContent.classList.toggle('expanded');
                if (descriptionContent.classList.contains('expanded')) {
                    descriptionToggle.textContent = 'Show less';
                } else {
                    descriptionToggle.textContent = 'Show more';
                }
            });
        }

        const currentLessonId = window.currentLessonContext?.id || '';
        if (currentLessonId) {
            // Silent view tracking
            trackLessonAnalytics(currentLessonId, 'view');
        }

        console.log('DOM Content Loaded - initializing video progress tracking');
        initializeVideoProgressTracking();
        initializeRelatedSaveButtons();
    });

    // Also try to initialize after a short delay
    window.addEventListener('load', function () {
        console.log('Window loaded - checking video progress tracking');
        if (!videoProgressTracker) {
            setTimeout(() => {
                initializeVideoProgressTracking();
            }, 1000);
        }
    });

    // Listen for dynamically created video players
    window.addEventListener('mainVideoStarted', function (e) {
        console.log('mainVideoStarted event received, ensuring progress tracking is initialized');
        if (typeof videoProgressTracker === 'undefined' || !videoProgressTracker) {
            initializeVideoProgressTracking(e.detail.element);
        }
    });

    // Add smooth scrolling for better UX
    document.querySelectorAll('a[href^="#"]').forEach(anchor => {
        anchor.addEventListener('click', function (e) {
            e.preventDefault();
            const target = document.querySelector(this.getAttribute('href'));
            if (target) {
                target.scrollIntoView({
                    behavior: 'smooth',
                    block: 'start'
                });
            }
        });
    });
</script>
@include('components.guest-tracking-prompt-modal')
@include('components.search-autocomplete')
@endsection