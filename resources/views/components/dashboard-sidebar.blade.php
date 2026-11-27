<style nonce="{{ request()->attributes->get('csp_nonce') }}">
    /* Ensure the sidebar container has proper fixed bounds */
    .youtube-sidebar {
        display: flex !important;
        flex-direction: column !important;
        height: 100vh !important;
        height: 100dvh !important;
        max-height: 100dvh !important;
        overflow: hidden !important;
    }

    /* Scrollable content container */
    .youtube-sidebar .sidebar-content {
        flex: 1 1 auto !important;
        height: 100% !important;
        max-height: 100% !important;
        min-height: 0 !important;
        overflow-y: auto !important;
        overflow-x: hidden !important;
        -webkit-overflow-scrolling: touch !important;
        touch-action: pan-y !important;
        overscroll-behavior-y: contain !important;
        box-sizing: border-box !important;
        padding-top: calc(env(safe-area-inset-top, 0px) + 0.5rem) !important;
        padding-bottom: calc(env(safe-area-inset-bottom, 20px) + 4rem) !important;
        scrollbar-width: thin !important;
        scrollbar-color: transparent transparent !important;
        transition: scrollbar-color 0.3s ease !important;
    }

    .youtube-sidebar:hover .sidebar-content,
    .youtube-sidebar:hover {
        scrollbar-color: var(--gray-400, #94a3b8) transparent !important;
    }

    .youtube-sidebar::-webkit-scrollbar,
    .youtube-sidebar .sidebar-content::-webkit-scrollbar {
        width: 6px !important;
        background: transparent !important;
    }

    .youtube-sidebar::-webkit-scrollbar-track,
    .youtube-sidebar .sidebar-content::-webkit-scrollbar-track {
        background: transparent !important;
    }

    /* Scrollbar thumb disappears when cursor is away from sidebar */
    .youtube-sidebar::-webkit-scrollbar-thumb,
    .youtube-sidebar .sidebar-content::-webkit-scrollbar-thumb {
        background-color: transparent !important;
        border-radius: 9999px !important;
        transition: background-color 0.3s ease !important;
    }

    /* Scrollbar thumb nicely appears when cursor is on sidebar */
    .youtube-sidebar:hover::-webkit-scrollbar-thumb,
    .youtube-sidebar:hover .sidebar-content::-webkit-scrollbar-thumb {
        background-color: var(--gray-400, #94a3b8) !important;
    }

    .youtube-sidebar::-webkit-scrollbar-thumb:hover,
    .youtube-sidebar .sidebar-content::-webkit-scrollbar-thumb:hover {
        background-color: var(--gray-500, #64748b) !important;
    }

    [data-theme="dark"] .youtube-sidebar:hover .sidebar-content,
    [data-theme="dark"] .youtube-sidebar:hover {
        scrollbar-color: rgba(148, 163, 184, 0.4) transparent !important;
    }

    [data-theme="dark"] .youtube-sidebar:hover::-webkit-scrollbar-thumb,
    [data-theme="dark"] .youtube-sidebar:hover .sidebar-content::-webkit-scrollbar-thumb {
        background-color: rgba(148, 163, 184, 0.4) !important;
    }

    [data-theme="dark"] .youtube-sidebar::-webkit-scrollbar-thumb:hover,
    [data-theme="dark"] .youtube-sidebar .sidebar-content::-webkit-scrollbar-thumb:hover {
        background-color: rgba(203, 213, 225, 0.7) !important;
    }

    /* Flex wrapper must expand to fit all items (not clip at 100%) */
    .sidebar-scrollable {
        display: flex !important;
        flex-direction: column !important;
        height: auto !important;
        min-height: min-content !important;
        flex: 1 0 auto !important;
        gap: 0.5rem !important;
        width: 100% !important;
        overflow: visible !important;
        box-sizing: border-box !important;
        transition: width 0.3s cubic-bezier(0.4, 0, 0.2, 1);
    }

    /* Collapse the inner content width with the sidebar on desktop */
    .youtube-sidebar.collapsed .sidebar-scrollable {
        width: var(--sidebar-width-collapsed, 80px);
        overflow-x: hidden !important;
    }

    /* Ensure the last section does not get cut off by bottom bars */
    .sidebar-section:last-child {
        padding-bottom: 2rem !important;
        margin-bottom: 1.5rem !important;
    }

    /* Mobile drawer scrolling and touch fixes */
    @media (max-width: 768px) {
        .youtube-sidebar {
            width: min(260px, 78vw) !important;
            height: 100dvh !important;
            max-height: 100dvh !important;
            top: 0 !important;
            bottom: 0 !important;
            overflow: hidden !important;
        }

        .youtube-sidebar.collapsed,
        .youtube-sidebar.mobile-open.collapsed {
            width: min(260px, 78vw) !important;
        }

        .youtube-sidebar .sidebar-content {
            height: 100% !important;
            max-height: 100% !important;
            overflow-y: scroll !important;
            -webkit-overflow-scrolling: touch !important;
            touch-action: pan-y !important;
            padding-bottom: calc(env(safe-area-inset-bottom, 20px) + 5rem) !important;
        }

        .youtube-sidebar.mobile-open {
            touch-action: pan-y !important;
        }
    }
</style>

<!-- YouTube-style Sidebar -->
<aside class="youtube-sidebar" id="youtubeSidebar">
    <div class="sidebar-content">
        <!-- A wrapper for scrollable content -->
        <div class="sidebar-scrollable">
            <div class="sidebar-section">
                <div class="sidebar-section-title">Main</div>
                <a href="{{ route('dashboard.main') }}"
                    class="sidebar-menu-item {{ request()->routeIs('dashboard.main') ? 'active' : '' }}">
                    <svg class="sidebar-menu-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M3 7v10a2 2 0 002 2h14a2 2 0 002-2V9a2 2 0 00-2-2H5a2 2 0 00-2-2z" />
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M8 5a2 2 0 012-2h2a2 2 0 012 2v2M8 5a2 2 0 000 4h8a2 2 0 000-4M8 5v0" />
                    </svg>
                    <span class="sidebar-menu-text">
                        <span class="full-label">Learning Hub</span>
                        <span class="short-label">Home</span>
                    </span>
                    <div class="tooltip">Learning Hub</div>
                </a>
                <a href="{{ route('guided-learning.index') }}"
                    class="sidebar-menu-item {{ request()->routeIs('guided-learning*') ? 'active' : '' }}">
                    <svg class="sidebar-menu-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                    </svg>
                    <span class="sidebar-menu-text">
                        <span class="full-label">Courses</span>
                        <span class="short-label">Courses</span>
                    </span>
                    <div class="tooltip">Guided Learning</div>
                </a>
                <a href="{{ route('dashboard.digilearn') }}"
                    class="sidebar-menu-item {{ request()->routeIs('dashboard.digilearn') ? 'active' : '' }}">
                    <svg class="sidebar-menu-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M15 10l4.553-2.276A1 1 0 0121 8.618v6.764a1 1 0 01-1.447.894L15 14M5 18h8a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v8a2 2 0 002 2z" />
                    </svg>
                    <span class="sidebar-menu-text">Lesson Videos</span>
                    <div class="tooltip">Lessons</div>
                </a>
                <a href="{{ route('dashboard.library') }}"
                    class="sidebar-menu-item {{ request()->routeIs('dashboard.library*') || request()->routeIs('dashboard.documents*') ? 'active' : '' }}">
                    <svg class="sidebar-menu-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253" />
                    </svg>
                    <span class="sidebar-menu-text">Library</span>
                    <div class="tooltip">Library</div>
                </a>
                <a href="{{ route('quiz.index') }}"
                    class="sidebar-menu-item {{ request()->routeIs('quiz.index') ? 'active' : '' }}">
                    <svg class="sidebar-menu-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                    </svg>
                    <span class="sidebar-menu-text">Quizzes</span>
                    <div class="tooltip">Quiz</div>
                </a>
            </div>

            <div class="sidebar-section">
                <div class="sidebar-section-title">Learning</div>
                <a href="/dashboard/my-progress"
                    class="sidebar-menu-item {{ request()->is('dashboard/my-progress') ? 'active' : '' }}">
                    <svg class="sidebar-menu-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z" />
                    </svg>
                    <span class="sidebar-menu-text">
                        <span class="full-label">My Progress</span>
                        <span class="short-label">Progress</span>
                    </span>
                    <div class="tooltip">My Progress</div>
                </a>
                <a href="/dashboard/saved-lessons"
                    class="sidebar-menu-item {{ request()->is('dashboard/saved-lessons') ? 'active' : '' }}">
                    <svg class="sidebar-menu-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M5 5a2 2 0 012-2h10a2 2 0 012 2v16l-7-3.5L5 21V5z" />
                    </svg>
                    <span class="sidebar-menu-text">
                        <span class="full-label">Saved Lessons</span>
                        <span class="short-label">Saved</span>
                    </span>
                    <div class="tooltip">Saved Lessons</div>
                </a>
                <a href="/dashboard/my-projects"
                    class="sidebar-menu-item {{ request()->is('dashboard/my-projects') ? 'active' : '' }}">
                    <svg class="sidebar-menu-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z" />
                    </svg>
                    <span class="sidebar-menu-text">
                        <span class="full-label">My Projects</span>
                        <span class="short-label">Projects</span>
                    </span>
                    <div class="tooltip">My Projects</div>
                </a>
                <a href="{{ route('dashboard.notes') }}"
                    class="sidebar-menu-item {{ request()->routeIs('dashboard.notes') ? 'active' : '' }}">
                    <svg class="sidebar-menu-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                    </svg>
                    <span class="sidebar-menu-text">
                        <span class="full-label">My Notes</span>
                        <span class="short-label">Notes</span>
                    </span>
                    <div class="tooltip">My Notes</div>
                </a>
                <a href="{{ route('dashboard.agent') }}"
                    class="sidebar-menu-item ai-tutor-premium {{ request()->routeIs('dashboard.agent') ? 'active' : '' }}">
                    <svg class="sidebar-menu-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M9.663 17h4.673M12 3v1m6.364 1.636l-.707.707M21 12h-1M4 12H3m3.343-5.657l-.707-.707m2.828 9.9a5 5 0 117.072 0l-.548.547A3.374 3.374 0 0014 18.469V19a2 2 0 11-4 0v-.531c0-.895-.356-1.754-.988-2.386l-.548-.547z" />
                    </svg>
                    <span class="sidebar-menu-text">AI Tutor</span>
                    <div class="tooltip">AI Tutor</div>
                </a>
                <a href="{{ route('dashboard.join-class') }}"
                    class="sidebar-menu-item {{ request()->routeIs('dashboard.join-class') ? 'active' : '' }}">
                    <!-- Classroom SVG Icon -->
                    <svg xmlns="http://www.w3.org/2000/svg" class="sidebar-menu-icon" viewBox="0 0 24 24" fill="none"
                        stroke="currentColor">
                        <rect x="3" y="5" width="18" height="12" rx="2" stroke-width="2" stroke="currentColor"
                            fill="none" />
                        <circle cx="8" cy="15" r="1.5" stroke-width="2" stroke="currentColor" fill="none" />
                        <circle cx="12" cy="15" r="1.5" stroke-width="2" stroke="currentColor" fill="none" />
                        <circle cx="16" cy="15" r="1.5" stroke-width="2" stroke="currentColor" fill="none" />
                        <path d="M8 11v-2a2 2 0 1 1 4 0v2" stroke-width="2" stroke="currentColor" fill="none" />
                    </svg>
                    <span class="sidebar-menu-text">
                        <span class="full-label">Join Your Class</span>
                        <span class="short-label">Classes</span>
                    </span>
                    <span class="badge bg-red-500" id="classAlertBadge"></span>
                    <div class="tooltip">Join Your Class</div>
                </a>
                <a href="{{ route('dashboard.change-level') }}"
                    class="sidebar-menu-item {{ request()->routeIs('dashboard.change-level') ? 'active' : '' }}">
                    <svg class="sidebar-menu-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10" />
                    </svg>
                    <span class="sidebar-menu-text">
                        <span class="full-label">Change Level</span>
                        <span class="short-label">Level</span>
                    </span>
                    <div class="tooltip">Change Level</div>
                </a>
            </div>

            <div class="sidebar-section">
                <div class="sidebar-section-title">Account</div>
                <a href="{{ route('dashboard.notifications') }}"
                    class="sidebar-menu-item {{ request()->routeIs('dashboard.notifications') ? 'active' : '' }}">
                    <svg class="sidebar-menu-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9" />
                    </svg>
                    <span class="sidebar-menu-text">
                        <span class="full-label">Notifications</span>
                        <span class="short-label">Alerts</span>
                    </span>
                    <div class="tooltip">Notifications</div>
                </a>
                @if(\App\Models\PlatformSetting::isSubscriptionEnabled())
                <a href="{{ route('settings.billing') }}"
                    class="sidebar-menu-item {{ request()->routeIs('settings.billing') ? 'active' : '' }}">
                    <svg class="sidebar-menu-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z" />
                    </svg>
                    <span class="sidebar-menu-text">
                        <span class="full-label">Subscription &amp; Billing</span>
                        <span class="short-label">Billing</span>
                    </span>
                    <div class="tooltip">Subscription &amp; Billing</div>
                </a>
                @endif
            </div>
        </div>
    </div>
</aside>
