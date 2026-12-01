<!-- Dashboard Header Styles -->
<style nonce="{{ request()->attributes->get('csp_nonce') }}">
    :root {
        --safe-area-inset-top: env(safe-area-inset-top, 0px);
    }

    body::-webkit-scrollbar {
        width: 8px;
        background: transparent;
    }

    body:hover::-webkit-scrollbar {
        background: var(--gray-100);
    }

    body::-webkit-scrollbar-thumb {
        background: transparent;
        border-radius: 4px;
    }

    body:hover::-webkit-scrollbar-thumb {
        background: var(--gray-300);
    }

    body::-webkit-scrollbar-thumb:hover {
        background: var(--gray-400);
    }

    /* Top Header */
    .top-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        height: 60px;
        background-color: var(--white);
        /* More transparent */
        backdrop-filter: blur(12px) saturate(180%);
        /* Enhanced glassmorphism */
        -webkit-backdrop-filter: blur(12px) saturate(180%);
        /* Safari support */
        border-bottom: 0.5px solid rgba(235, 237, 243, 0.6);
        position: fixed;
        top: 0;
        left: 0;
        /* Changed to 0 for full width */
        width: 100%;
        box-sizing: border-box;
        /* Full width */
        z-index: 1001 !important;
        transition: transform 0.3s cubic-bezier(0.4, 0, 0.2, 1), opacity 0.25s ease, left 0.3s cubic-bezier(0.4, 0, 0.2, 1), width 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        will-change: transform;
        /* padding-left handled in including files */
    }

    body.headers-scrolled-hidden .top-header {
        transform: translateY(-100%) !important;
        opacity: 0 !important;
        pointer-events: none !important;
    }

    .youtube-sidebar.collapsed~.top-header {
        padding-left: var(--sidebar-width-collapsed) !important;
    }

    .header-left {
        display: flex;
        align-items: center;
        padding: 0 1.5rem;
        border-right: 1px solid var(--gray-200);
        height: 100%;
        flex-shrink: 0;
        /* Prevent squashing on small screens */
    }

    .header-right {
        display: flex;
        align-items: center;
        justify-content: flex-end;
        padding: 0 1.5rem;
        gap: 1rem;
        flex-shrink: 0;
    }

    .header-center {
        flex: 1;
        display: flex;
        align-items: center;
        justify-content: center;
        gap: 1.5rem;
        padding: 0 2rem;
        max-width: 800px;
        margin: 0 auto;
    }

    /* Search Box in Header */
    .header-search {
        position: relative;
        flex: 1;
        max-width: 500px;
    }

    .header-search-icon {
        position: absolute;
        left: 1rem;
        top: 50%;
        transform: translateY(-50%);
        color: var(--gray-400);
        width: 16px;
        height: 16px;
        z-index: 1;
    }

    .header-search-input {
        width: 100%;
        padding: 0.625rem 1rem 0.625rem 2.5rem;
        border: 1.5px solid var(--gray-200);
        border-radius: 0.5rem;
        font-size: 0.875rem;
        background-color: var(--gray-50);
        transition: all 0.2s ease;
        font-weight: 500;
        height: 38px;
    }

    .header-search-input:focus {
        outline: none;
        border-color: var(--secondary-blue);
        background-color: var(--white);
        box-shadow: 0 0 0 3px rgba(38, 119, 184, 0.1);
    }

    /* Mobile Search Toggle */
    .mobile-search-toggle {
        display: none;
    }

    @media (max-width: 1024px) {
        .header-center {
            padding: 0 1rem;
            gap: 1rem;
        }
    }

    @media (max-width: 768px) {
        .header-center {
            display: none; /* Hide on mobile by default */
        }

        .header-center.mobile-active {
            display: flex;
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: var(--white);
            z-index: 1001;
            padding: 0 1rem;
            max-width: none;
        }

        .mobile-search-toggle {
            display: flex;
        }
        
        .header-left.hide-mobile, .header-right.hide-mobile {
            display: none;
        }
    }

    .sidebar-toggle-btn {
        background: none;
        border: none;
        cursor: pointer;
        padding: 0.75rem;
        border-radius: 0.5rem;
        display: flex;
        align-items: center;
        justify-content: center;
        transition: all 0.2s ease;
        margin-right: 1rem;
    }

    .sidebar-toggle-btn:hover {
        background-color: var(--gray-100);
    }

    .hamburger-icon {
        width: 20px;
        height: 20px;
        color: var(--gray-700);
    }

    .sidebar-logo {
        display: flex;
        align-items: center;
        gap: 0.75rem;
        transition: opacity 0.3s ease;
    }

    .sidebar-logo img {
        height: 32px;
        width: auto;
    }

    .notification-btn {
        position: relative;
        z-index: 10003;
        background: none;
        border: none;
        cursor: pointer;
        padding: 0.75rem;
        border-radius: 0.5rem;
        transition: all 0.2s ease;
        flex-shrink: 0;
        /* Prevent icons from disappearing */
    }

    .notification-btn:hover {
        background-color: var(--gray-100);
    }

    .notification-dropdown {
        position: relative;
        display: inline-flex;
        align-items: center;
        z-index: 10001;
    }

    .notification-btn-icon {
        width: 22px;
        height: 22px;
        display: block;
    }

    .notification-btn .notification-count-badge {
        position: absolute;
        top: 2px;
        right: 2px;
        background: #E11E2D;
        color: #ffffff;
        border-radius: 9999px;
        min-width: 16px;
        height: 16px;
        padding: 0 4px;
        font-size: 0.625rem;
        font-weight: 800;
        display: flex;
        align-items: center;
        justify-content: center;
        border: 1.5px solid var(--white);
        box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
        line-height: 1;
        z-index: 2;
    }

    .notification-backdrop {
        display: block !important;
        position: fixed !important;
        top: 0 !important;
        left: 0 !important;
        right: 0 !important;
        bottom: 0 !important;
        width: 100% !important;
        height: 100% !important;
        height: 100dvh !important;
        background: rgba(0, 0, 0, 0.3) !important;
        backdrop-filter: blur(2px) !important;
        -webkit-backdrop-filter: blur(2px) !important;
        z-index: 1000 !important;
        opacity: 0;
        visibility: hidden;
        pointer-events: none;
        transition: opacity 0.2s ease, visibility 0.2s ease;
    }

    .notification-backdrop.active {
        opacity: 1 !important;
        visibility: visible !important;
        pointer-events: auto !important;
    }

    .notification-dropdown-menu {
        position: absolute;
        top: calc(100% + 8px);
        right: 0;
        background: var(--white);
        border-radius: 0.75rem;
        box-shadow: var(--shadow-xl);
        border: 1px solid var(--gray-200);
        width: 380px;
        max-width: 90vw;
        z-index: 1000;
        opacity: 0;
        visibility: hidden;
        transform: translateY(-10px);
        transition: all 0.25s cubic-bezier(0.16, 1, 0.3, 1);
        display: flex;
        flex-direction: column;
        overflow: hidden;
    }

    .notification-dropdown-menu.active {
        opacity: 1;
        visibility: visible;
        transform: translateY(0);
        pointer-events: auto;
    }

    .dropdown-header {
        padding: 1rem;
        border-bottom: 1px solid var(--gray-200);
    }

    .notification-dropdown-menu .dropdown-header {
        display: flex;
        align-items: center;
        justify-content: space-between;
        padding: 0.875rem 1.25rem;
        border-bottom: 1px solid var(--gray-200);
        flex-shrink: 0;
    }

    .notification-dropdown-menu .dropdown-header h3 {
        font-size: 1rem;
        font-weight: 600;
        color: var(--gray-900);
        margin: 0;
    }

    .mark-all-read {
        background: none;
        border: none;
        color: var(--primary-red);
        font-size: 0.8125rem;
        cursor: pointer;
        font-weight: 600;
        padding: 0.25rem 0.5rem;
        border-radius: 0.375rem;
        transition: background-color 0.2s ease;
    }

    .mark-all-read:hover {
        background-color: rgba(225, 30, 45, 0.08);
    }

    .notification-list {
        max-height: 380px;
        overflow-y: auto;
        overflow-x: hidden;
        flex: 1 1 auto;
        overscroll-behavior: contain;
    }

    .notification-item {
        display: flex;
        align-items: flex-start;
        gap: 0.875rem;
        padding: 0.875rem 1.25rem;
        border-bottom: 1px solid var(--gray-100);
        transition: background-color 0.2s ease;
        min-width: 0;
        max-width: 100%;
        box-sizing: border-box;
        cursor: pointer;
    }

    .notification-item:hover {
        background: var(--gray-50);
    }

    .notification-item.unread {
        background: rgba(225, 30, 45, 0.04);
    }

    .notification-item.unread:hover {
        background: rgba(225, 30, 45, 0.08);
    }

    .notification-content {
        flex: 1;
        min-width: 0;
        overflow: hidden;
    }

    .notification-content p {
        margin: 0 0 0.25rem 0;
        font-size: 0.875rem;
        color: var(--gray-800);
        line-height: 1.4;
        word-break: break-word;
        overflow-wrap: anywhere;
    }

    .notification-time {
        font-size: 0.75rem;
        color: var(--gray-500);
    }

    /* Enhanced notification styles for different content types */
    .notification-header {
        display: flex;
        align-items: center;
        gap: 0.5rem;
        margin-bottom: 0.25rem;
    }

    .notification-badge {
        padding: 0.125rem 0.5rem;
        border-radius: 0.75rem;
        font-size: 0.625rem;
        font-weight: 600;
        text-transform: uppercase;
        letter-spacing: 0.025em;
    }

    .video-badge {
        background-color: var(--primary-red);
        color: var(--white);
    }

    .document-badge {
        background-color: var(--secondary-blue);
        color: var(--white);
    }

    .quiz-badge {
        background-color: var(--gray-600);
        color: var(--white);
    }

    .notification-subject {
        font-size: 0.75rem;
        color: var(--gray-500);
        font-weight: 500;
    }

    .notification-title {
        font-size: 0.875rem;
        font-weight: 600;
        color: var(--gray-900);
        margin: 0 0 0.25rem 0;
        line-height: 1.3;
        word-break: break-word;
        overflow-wrap: anywhere;
    }

    .notification-message {
        font-size: 0.8125rem;
        color: var(--gray-700);
        margin: 0 0 0.5rem 0;
        line-height: 1.4;
        word-break: break-word;
        overflow-wrap: anywhere;
    }

    .notification-meta {
        display: flex;
        gap: 0.75rem;
        font-size: 0.75rem;
        color: var(--gray-600);
        margin-bottom: 0.25rem;
    }

    .notification-instructor,
    .notification-lesson,
    .notification-questions,
    .notification-difficulty,
    .notification-duration,
    .notification-size {
        color: var(--gray-600);
    }

    .notification-item.unread .notification-title {
        color: var(--primary-red);
    }

    .notification-item .notification-icon {
        width: 36px;
        height: 36px;
        min-width: 36px;
        border-radius: 50%;
        background: var(--gray-100);
        display: flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
        color: var(--gray-600);
        font-size: 0.95rem;
        margin-top: 2px;
    }

    .notification-item.unread .notification-icon {
        background: rgba(225, 30, 45, 0.1);
        color: var(--primary-red);
    }

    .dropdown-footer {
        padding: 0.875rem 1.25rem;
        border-top: 1px solid var(--gray-200);
        text-align: center;
        flex-shrink: 0;
    }

    .view-all {
        color: var(--primary-red);
        text-decoration: none;
        font-size: 0.875rem;
        font-weight: 500;
    }

    .view-all:hover {
        text-decoration: underline;
    }

    /* User Avatar Dropdown */
    .user-dropdown {
        position: relative;
        z-index: 10001;
    }

    .user-avatar-btn {
        position: relative;
        z-index: 10003;
        background: none;
        border: none;
        cursor: pointer;
        padding: 0;
        border-radius: 0.5rem;
        transition: all 0.2s ease;
        flex-shrink: 0;
        /* Critical for mini screens */
    }

    .user-avatar-btn:hover {
        background-color: var(--gray-100);
    }

    .user-dropdown-menu {
        position: absolute;
        top: calc(100% + 8px);
        right: 0;
        background: var(--white);
        border-radius: 0.75rem;
        box-shadow: var(--shadow-xl);
        border: 1px solid var(--gray-200);
        width: 260px;
        min-width: 240px;
        max-width: calc(100vw - 24px);
        z-index: 10002;
        opacity: 0;
        visibility: hidden;
        transform: translateY(-10px);
        transition: all 0.3s ease;
        display: flex;
        flex-direction: column;
        flex-wrap: nowrap;
        margin: 0;
        box-sizing: border-box;
        overflow: hidden;
    }

    .user-dropdown-menu.active {
        opacity: 1;
        visibility: visible;
        transform: translateY(0);
    }

    .user-dropdown-header {
        padding: 1rem 1.25rem;
        border-bottom: 1px solid var(--gray-200);
        box-sizing: border-box;
    }

    .user-info .user-name {
        font-size: 0.95rem;
        font-weight: 600;
        color: var(--gray-900);
        margin-bottom: 0.25rem;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }

    .user-info .user-email {
        font-size: 0.8125rem;
        color: var(--gray-500);
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }

    .user-dropdown-body {
        padding: 0.5rem;
    }

    .dropdown-item {
        display: flex;
        align-items: center;
        gap: 0.75rem;
        padding: 0.75rem 1.25rem;
        color: var(--gray-700);
        text-decoration: none;
        transition: all 0.2s ease;
        font-size: 0.875rem;
        font-weight: 500;
        white-space: nowrap;
    }

    .dropdown-item:hover {
        background-color: var(--gray-50);
        color: var(--gray-900);
    }

    .dropdown-item-form {
        margin: 0;
        padding: 0;
        background: none;
        border: none;
    }

    .logout-btn {
        background: none;
        border: none;
        cursor: pointer;
        width: 100%;
        text-align: left;
        padding: 0;
        color: inherit;
        font: inherit;
    }

    .logout-btn:hover {
        background: none;
        color: inherit;
    }

    .dropdown-icon {
        width: 18px;
        height: 18px;
        flex-shrink: 0;
        color: var(--gray-500);
    }

    .user-avatar {
        width: 36px;
        height: 36px;
        border-radius: 50%;
        background: linear-gradient(135deg, var(--primary-red), var(--secondary-blue));
        display: flex;
        align-items: center;
        justify-content: center;
        color: var(--white);
        font-size: 0.875rem;
        font-weight: 600;
        cursor: pointer;
        transition: all 0.2s ease;
        box-shadow: var(--shadow-sm);
    }

    .user-avatar:hover {
        transform: scale(1.05);
        box-shadow: var(--shadow-md);
    }

    /* YouTube-style Sidebar */
    .youtube-sidebar {
        position: fixed;
        top: 0;
        left: 0;
        width: var(--sidebar-width-expanded);
        height: 100vh;
        background-color: var(--white);
        border-right: 1px solid var(--gray-200);
        z-index: 2001 !important;
        transition: width 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        overflow-y: auto;
        overflow-x: hidden;
    }

    /* YouTube-style auto-hiding scrollbar */
    .youtube-sidebar {
        scrollbar-width: thin;
        scrollbar-color: transparent transparent;
        transition: scrollbar-color 0.3s ease;
    }

    .youtube-sidebar:hover {
        scrollbar-color: var(--gray-400, #94a3b8) transparent;
    }

    .youtube-sidebar::-webkit-scrollbar {
        width: 6px;
        background: transparent;
    }

    .youtube-sidebar::-webkit-scrollbar-track {
        background: transparent;
    }

    .youtube-sidebar::-webkit-scrollbar-thumb {
        background-color: transparent;
        border-radius: 9999px;
        transition: background-color 0.3s ease;
    }

    .youtube-sidebar:hover::-webkit-scrollbar-thumb {
        background-color: var(--gray-400, #94a3b8);
    }

    .youtube-sidebar::-webkit-scrollbar-thumb:hover {
        background-color: var(--gray-500, #64748b);
    }

    .youtube-sidebar.collapsed {
        width: var(--sidebar-width-collapsed);
    }

    .sidebar-header {
        display: flex;
        align-items: center;
        padding: 1rem 1.5rem;
        border-bottom: 1px solid var(--gray-200);
        height: 64px;
        min-height: 64px;
    }

    .sidebar-toggle-btn {
        background: none;
        border: none;
        cursor: pointer;
        padding: 0.75rem;
        border-radius: 0.5rem;
        display: flex;
        align-items: center;
        justify-content: center;
        transition: all 0.2s ease;
        margin-right: 1rem;
    }

    .sidebar-toggle-btn:hover {
        background-color: var(--gray-100);
    }

    .hamburger-icon {
        width: 20px;
        height: 20px;
        color: var(--gray-700);
    }

    .sidebar-logo {
        display: flex;
        align-items: center;
        gap: 0.75rem;
        transition: opacity 0.3s ease;
    }

    .youtube-sidebar.collapsed .sidebar-logo {
        opacity: 0;
        pointer-events: none;
    }

    .sidebar-logo img {
        height: 32px;
        width: auto;
    }

    .sidebar-brand {
        font-size: 1.125rem;
        font-weight: 700;
        color: var(--primary-red);
        letter-spacing: -0.025em;
        white-space: nowrap;
    }

    .sidebar-content {
        padding: 1rem 0;
        overflow-y: auto;
        overflow-x: hidden;
        scrollbar-width: thin;
        scrollbar-color: transparent transparent;
        transition: scrollbar-color 0.3s ease;
        height: auto;
    }

    .youtube-sidebar:hover .sidebar-content,
    .sidebar-content:hover {
        scrollbar-color: var(--gray-400, #94a3b8) transparent;
    }

    .sidebar-content::-webkit-scrollbar {
        width: 6px;
        background: transparent;
    }

    .sidebar-content::-webkit-scrollbar-track {
        background: transparent;
    }

    .sidebar-content::-webkit-scrollbar-thumb {
        background-color: transparent;
        border-radius: 9999px;
        transition: background-color 0.3s ease;
    }

    .youtube-sidebar:hover .sidebar-content::-webkit-scrollbar-thumb,
    .sidebar-content:hover::-webkit-scrollbar-thumb {
        background-color: var(--gray-400, #94a3b8);
    }

    .sidebar-content::-webkit-scrollbar-thumb:hover {
        background-color: var(--gray-500, #64748b);
    }

    .sidebar-section {
        margin-bottom: 1.5rem;
    }

    .sidebar-section-title {
        font-size: 0.75rem;
        font-weight: 600;
        color: var(--gray-500);
        padding: 0.5rem 1.5rem;
        margin-bottom: 0.5rem;
        text-transform: uppercase;
        letter-spacing: 0.1em;
        transition: opacity 0.3s ease;
    }

    .youtube-sidebar.collapsed .sidebar-section {
        position: relative;
        margin-bottom: 0.5rem;
        padding-bottom: 0.5rem;
    }

    .youtube-sidebar.collapsed .sidebar-section:not(:last-child)::after {
        content: '';
        display: block;
        width: 36px;
        height: 1px;
        background-color: var(--gray-200, #e5e7eb);
        margin: 0.5rem auto 0.25rem auto;
    }

    .sidebar-menu-item {
        display: flex;
        align-items: center;
        gap: 1rem;
        padding: 0.75rem 1.5rem;
        color: var(--gray-700);
        text-decoration: none;
        transition: all 0.2s ease;
        cursor: pointer;
        border-left: 3px solid transparent;
        position: relative;
    }

    .youtube-sidebar.collapsed .sidebar-menu-item {
        padding: 0.65rem 0.25rem 0.5rem 0.25rem;
        flex-direction: column;
        justify-content: center;
        align-items: center;
        gap: 0.3rem;
        margin: 0.25rem 0.375rem;
        border-radius: 0.5rem;
        border-left: none;
        text-align: center;
    }

    .sidebar-menu-item:hover {
        background-color: var(--gray-50);
        color: var(--gray-900);
        border-left-color: var(--gray-300);
    }

    .youtube-sidebar.collapsed .sidebar-menu-item:hover {
        border-left-color: transparent;
        background-color: var(--gray-100, #f3f4f6);
    }

    .sidebar-menu-item.active {
        background-color: rgba(225, 30, 45, 0.1);
        color: var(--primary-red);
        border-left-color: var(--primary-red);
        font-weight: 600;
    }

    .youtube-sidebar.collapsed .sidebar-menu-item.active {
        border-left-color: transparent;
        background-color: rgba(225, 30, 45, 0.1);
        color: var(--primary-red);
    }

    .sidebar-menu-icon {
        width: 20px;
        height: 20px;
        flex-shrink: 0;
    }

    .youtube-sidebar.collapsed .sidebar-menu-icon {
        width: 20px;
        height: 20px;
        margin: 0 auto;
    }

    .sidebar-menu-text {
        font-size: 0.875rem;
        font-weight: 500;
        white-space: nowrap;
        transition: opacity 0.3s ease;
    }

    .sidebar-menu-text .short-label {
        display: none;
    }

    .sidebar-menu-text .full-label {
        display: inline;
    }

    .youtube-sidebar.collapsed .sidebar-menu-text {
        opacity: 1 !important;
        width: 100% !important;
        max-width: 100%;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: normal;
        font-size: 0.6875rem; /* 11px */
        font-weight: 500;
        line-height: 1.15;
        text-align: center;
        color: inherit;
        display: block !important;
    }

    .youtube-sidebar.collapsed .sidebar-menu-text .full-label {
        display: none;
    }

    .youtube-sidebar.collapsed .sidebar-menu-text .short-label {
        display: block;
        word-break: break-word;
    }

    /* Tooltip for collapsed state */
    .sidebar-menu-item .tooltip {
        position: absolute;
        left: calc(100% + 10px);
        top: 50%;
        transform: translateY(-50%);
        background-color: var(--gray-800);
        color: var(--white);
        padding: 0.5rem 0.75rem;
        border-radius: 0.375rem;
        font-size: 0.75rem;
        white-space: nowrap;
        opacity: 0;
        visibility: hidden;
        transition: all 0.2s ease;
        z-index: 1001;
        pointer-events: none;
    }

    .youtube-sidebar.collapsed .sidebar-menu-item:hover .tooltip {
        opacity: 1;
        visibility: visible;
    }

    /* Main Content Area */
    .main-content {
        flex: 1;
        width: calc(100% - var(--sidebar-width-expanded));
        max-width: calc(100% - var(--sidebar-width-expanded));
        margin-left: var(--sidebar-width-expanded);
        transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        box-sizing: border-box;
    }

    .youtube-sidebar.collapsed~.main-content {
        width: calc(100% - var(--sidebar-width-collapsed));
        max-width: calc(100% - var(--sidebar-width-collapsed));
        margin-left: var(--sidebar-width-collapsed);
    }

    [data-theme="dark"] .top-header {
        background-color: #000000;
        border: none;
    }

    [data-theme="dark"] .notification-dropdown-menu {
        background: #16181c;
        border-color: #2f3336;
        box-shadow: 0 16px 40px -8px rgba(0, 0, 0, 0.7), 0 4px 12px rgba(0, 0, 0, 0.4);
    }

    [data-theme="dark"] .notification-dropdown-menu .dropdown-header {
        border-bottom-color: #2f3336;
    }

    [data-theme="dark"] .notification-dropdown-menu .dropdown-header h3 {
        color: #ffffff;
    }

    [data-theme="dark"] .notification-dropdown-menu .notification-item {
        border-bottom-color: #202327;
    }

    [data-theme="dark"] .notification-dropdown-menu .notification-item:hover,
    [data-theme="dark"] .notification-dropdown-menu .notification-item:active {
        background-color: #202327;
    }

    [data-theme="dark"] .notification-dropdown-menu .notification-item.unread {
        background: rgba(225, 30, 45, 0.1);
    }

    [data-theme="dark"] .notification-dropdown-menu .notification-item.unread:hover,
    [data-theme="dark"] .notification-dropdown-menu .notification-item.unread:active {
        background: rgba(225, 30, 45, 0.16);
    }

    [data-theme="dark"] .notification-dropdown-menu .notification-title {
        color: #ffffff;
    }

    [data-theme="dark"] .notification-dropdown-menu .notification-item.unread .notification-title {
        color: #ff6b77;
    }

    [data-theme="dark"] .notification-dropdown-menu .notification-message {
        color: #a4b1cd;
    }

    [data-theme="dark"] .notification-dropdown-menu .notification-time {
        color: #71767b;
    }

    [data-theme="dark"] .notification-dropdown-menu .notification-item .notification-icon {
        background: #202327;
        color: #a4b1cd;
    }

    [data-theme="dark"] .notification-dropdown-menu .notification-item.unread .notification-icon {
        background: rgba(225, 30, 45, 0.2);
        color: #ff6b77;
    }

    [data-theme="dark"] .notification-dropdown-menu .dropdown-footer {
        border-top-color: #2f3336;
        background: #16181c;
    }

    [data-theme="dark"] .notification-btn .notification-count-badge {
        border-color: #16181c;
    }

    [data-theme="dark"] .user-dropdown-menu {
        background: #16181c;
        border-color: #2f3336;
        box-shadow: 0 16px 40px -8px rgba(0, 0, 0, 0.7), 0 4px 12px rgba(0, 0, 0, 0.4);
    }

    [data-theme="dark"] .user-dropdown-header {
        border-bottom-color: #2f3336;
    }

    [data-theme="dark"] .user-info .user-name {
        color: #ffffff;
    }

    [data-theme="dark"] .user-info .user-email {
        color: #71767b;
    }

    [data-theme="dark"] .dropdown-item {
        color: #e7e9ea;
    }

    [data-theme="dark"] .dropdown-item:hover,
    [data-theme="dark"] .dropdown-item:active {
        background-color: #202327;
        color: #ffffff;
    }

    /* Mobile adjustments */
    @media (max-width: 768px) {
        .top-header {
            position: fixed;
            top: 0;
            left: 0;
            width: 100% !important;
            max-width: 100vw !important;
            box-sizing: border-box !important;
            padding: calc(0.5rem + var(--safe-area-inset-top, 0px)) 0.5rem 0.5rem 0.5rem !important;
            min-height: calc(56px + var(--safe-area-inset-top, 0px));
            height: auto;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }

        .header-left {
            padding: 0 0.25rem 0 0 !important;
            border-right: none !important;
            gap: 0.25rem !important;
            flex-shrink: 1 !important;
            min-width: 0 !important;
        }

        .sidebar-logo {
            display: flex;
            align-items: center;
            min-width: 0;
        }

        .sidebar-logo a {
            display: flex;
            align-items: center;
        }

        .sidebar-logo img {
            height: 24px !important;
            max-width: 125px !important;
            width: auto;
            object-fit: contain;
        }

        .sidebar-toggle-btn {
            margin-right: 0.25rem !important;
            padding: 0.375rem !important;
            min-width: 36px !important;
            min-height: 36px !important;
            display: inline-flex !important;
            align-items: center !important;
            justify-content: center !important;
        }

        .sidebar-toggle-btn .hamburger-icon {
            width: 20px !important;
            height: 20px !important;
        }

        .header-right {
            display: flex !important;
            align-items: center !important;
            justify-content: flex-end !important;
            gap: 0.35rem !important;
            padding: 0 !important;
            margin-right: 0.25rem !important;
            flex-shrink: 0 !important;
        }

        .header-right .notification-btn {
            padding: 0.375rem !important;
            width: 34px !important;
            height: 34px !important;
            min-width: 34px !important;
            display: inline-flex !important;
            align-items: center !important;
            justify-content: center !important;
            border-radius: 0.5rem !important;
        }

        .header-right .notification-btn svg,
        .header-right .notification-btn-icon,
        .header-right #themeIconDark,
        .header-right #themeIconLight {
            width: 20px !important;
            height: 20px !important;
        }

        .user-dropdown {
            display: inline-flex !important;
            align-items: center !important;
            margin-left: 0.125rem !important;
            flex-shrink: 0 !important;
        }

        .user-avatar-btn {
            padding: 0 !important;
            margin: 0 !important;
            display: inline-flex !important;
            align-items: center !important;
            justify-content: center !important;
            min-width: 32px !important;
            min-height: 32px !important;
        }

        .user-avatar {
            width: 32px !important;
            height: 32px !important;
            min-width: 32px !important;
            min-height: 32px !important;
            font-size: 0.75rem !important;
        }

        .main-content,
        .youtube-sidebar.collapsed~.main-content {
            margin-left: 0 !important;
            width: 100% !important;
            max-width: 100% !important;
        }

        .top-header,
        .youtube-sidebar.collapsed~.top-header {
            padding-left: 0.5rem !important;
            padding-right: 0.5rem !important;
            width: 100% !important;
            max-width: 100% !important;
        }

        /* Mobile Notification Dropdown & Backdrop */
        .notification-backdrop {
            display: block;
        }

        .notification-backdrop.active {
            opacity: 1;
            visibility: visible;
            pointer-events: auto;
        }

        .notification-dropdown {
            position: static !important;
        }

        .notification-dropdown-menu {
            position: fixed !important;
            top: calc(60px + var(--safe-area-inset-top, 0px) + 6px) !important;
            left: 10px !important;
            right: 10px !important;
            width: auto !important;
            max-width: calc(100% - 20px) !important;
            margin: 0 auto !important;
            box-sizing: border-box !important;
            border-radius: 1rem !important;
            box-shadow: 0 16px 40px -8px rgba(0, 0, 0, 0.25), 0 4px 12px rgba(0, 0, 0, 0.1) !important;
            z-index: 10001 !important;
            max-height: calc(100dvh - 75px - var(--safe-area-inset-top, 0px)) !important;
            display: flex !important;
            flex-direction: column !important;
            overflow: hidden !important;
        }

        .notification-dropdown-menu:not(.active) {
            opacity: 0 !important;
            visibility: hidden !important;
            pointer-events: none !important;
            transform: translateY(-8px) !important;
        }

        .notification-dropdown-menu.active {
            opacity: 1 !important;
            visibility: visible !important;
            pointer-events: auto !important;
            transform: translateY(0) !important;
        }

        .notification-dropdown-menu .dropdown-header {
            padding: 0.875rem 1rem !important;
            border-bottom: 1px solid var(--gray-200) !important;
        }

        .notification-dropdown-menu .dropdown-header h3 {
            font-size: 1.05rem !important;
            font-weight: 700 !important;
        }

        .notification-dropdown-menu .mark-all-read {
            font-size: 0.8125rem !important;
            background-color: rgba(225, 30, 45, 0.08) !important;
            padding: 0.25rem 0.625rem !important;
            border-radius: 0.375rem !important;
        }

        .notification-dropdown-menu .mark-all-read:active {
            background-color: rgba(225, 30, 45, 0.18) !important;
        }

        .notification-dropdown-menu .notification-list {
            max-height: calc(100dvh - 190px - var(--safe-area-inset-top, 0px)) !important;
            -webkit-overflow-scrolling: touch !important;
            overscroll-behavior: contain !important;
        }

        .notification-dropdown-menu .notification-item {
            padding: 0.875rem 1rem !important;
            gap: 0.75rem !important;
        }

        .notification-dropdown-menu .notification-item .notification-icon {
            width: 32px !important;
            height: 32px !important;
            min-width: 32px !important;
            font-size: 0.875rem !important;
        }

        .notification-dropdown-menu .dropdown-footer {
            padding: 0.75rem 1rem !important;
            border-top: 1px solid var(--gray-200) !important;
        }
    }

    @media (max-width: 380px) {
        .header-right {
            gap: 0.25rem !important;
            padding: 0 !important;
        }

        .sidebar-logo img {
            height: 22px !important;
            max-width: 105px !important;
        }

        .header-right .notification-btn {
            padding: 0.25rem !important;
            width: 30px !important;
            height: 30px !important;
            min-width: 30px !important;
        }

        .user-avatar-btn,
        .user-avatar {
            width: 30px !important;
            height: 30px !important;
            min-width: 30px !important;
            min-height: 30px !important;
        }

        .notification-dropdown-menu {
            left: 6px !important;
            right: 6px !important;
            width: auto !important;
            max-width: calc(100% - 12px) !important;
        }

        .notification-dropdown-menu .dropdown-header {
            padding: 0.75rem 0.875rem !important;
        }

        .notification-dropdown-menu .notification-item {
            padding: 0.75rem 0.875rem !important;
        }
    }
</style>

<!-- Top Header -->
<div class="top-header">
    <div class="header-left">
        <button class="sidebar-toggle-btn" id="sidebarToggle" type="button" aria-label="Toggle Sidebar">
            <svg class="hamburger-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" />
            </svg>
        </button>
        <div class="sidebar-logo">
            <a href="{{ isset($logoRoute) ? (Route::has($logoRoute) ? route($logoRoute) : $logoRoute) : (request()->routeIs('dashboard.lesson.document.*', 'dashboard.document.*') ? route('dashboard.digilearn') : route('home', ['show_home' => 'true'])) }}">
                <img src="{{ secure_asset('images/shoutoutgh-logo.png') }}" alt="ShoutOutGh">
            </a>
        </div>
    </div>

    @if(request()->routeIs('dashboard.lesson.view'))
    @php
        $selectedLevel = $selectedLevel ?? $selectedLevelGroup ?? 'jhs'; // Default if not passed
    @endphp

    <div class="header-center" id="headerCenter">
        <!-- Level Indicator -->
        <x-level-indicator :selectedLevel="$selectedLevel" />

        <!-- Search Box -->
        <div class="header-search" data-search-domain="{{ $searchDomain ?? 'lesson' }}">
            <svg class="header-search-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
            </svg>
            <input type="text" class="header-search-input search-input" id="globalSearchInput" placeholder="Search lessons, subjects...">
        </div>
    </div>
    @endif

    <!-- Dark Mode Toggle Script -->
    <script nonce="{{ request()->attributes->get('csp_nonce') }}">
        document.addEventListener('DOMContentLoaded', function () {
            const toggleButton = document.getElementById('toggledarkmodebutton');
            const themeIcon = document.getElementById('themeIcon');

            // Read from document.documentElement which was seeded by the FOUC prevention script in head
            const currentTheme = document.documentElement.getAttribute('data-theme') || localStorage.getItem('theme') || 'light';
            setTheme(currentTheme);

            // Toggle theme on button click
            if (toggleButton) {
                toggleButton.addEventListener('click', function () {
                    const activeTheme = document.documentElement.getAttribute('data-theme') || 'light';
                    const newTheme = activeTheme === 'light' ? 'dark' : 'light';
                    setTheme(newTheme);
                    try {
                        localStorage.setItem('theme', newTheme);
                    } catch (e) { }
                });
            }

            function setTheme(theme) {
                const iconDark = document.getElementById('themeIconDark');
                const iconLight = document.getElementById('themeIconLight');

                if (theme === 'dark') {
                    document.documentElement.setAttribute('data-theme', 'dark');
                    if (iconDark) iconDark.style.display = 'none';
                    if (iconLight) iconLight.style.display = 'block';
                    if (toggleButton) {
                        toggleButton.setAttribute('title', 'Switch to Light Mode');
                    }
                } else {
                    document.documentElement.setAttribute('data-theme', 'light');
                    if (iconDark) iconDark.style.display = 'block';
                    if (iconLight) iconLight.style.display = 'none';
                    if (toggleButton) {
                        toggleButton.setAttribute('title', 'Switch to Dark Mode');
                    }
                }
            }

            // Dropdown elements
            const userDropdownToggle = document.getElementById('userDropdownToggle');
            const userDropdownMenu = document.getElementById('userDropdownMenu');
            const notificationButton = document.getElementById('notificationButton');
            const notificationDropdown = document.getElementById('notificationDropdown');
            const notificationBackdrop = document.getElementById('notificationBackdrop');
            const notificationList = document.getElementById('notificationList');
            const markAllReadButton = document.querySelector('.mark-all-read');
            const notificationBadge = document.getElementById('notificationCountBadge') || document.querySelector('.notification-count-badge') || document.querySelector('.notification-badge');

            function closeUserDropdown() {
                if (userDropdownMenu && userDropdownMenu.classList.contains('active')) {
                    userDropdownMenu.classList.remove('active');
                    if (userDropdownToggle) {
                        userDropdownToggle.setAttribute('aria-expanded', 'false');
                    }
                    if (notificationBackdrop && (!notificationDropdown || !notificationDropdown.classList.contains('active'))) {
                        notificationBackdrop.classList.remove('active');
                    }
                }
            }

            function openUserDropdown() {
                // Ensure headers are revealed if scrolled-hidden
                document.body.classList.remove('headers-scrolled-hidden');

                // Close notifications if open
                closeNotificationDropdown();

                if (userDropdownMenu) {
                    userDropdownMenu.classList.add('active');
                }
                if (userDropdownToggle) {
                    userDropdownToggle.setAttribute('aria-expanded', 'true');
                }
                if (notificationBackdrop) {
                    notificationBackdrop.classList.add('active');
                }
            }

            function toggleUserDropdown() {
                if (userDropdownMenu && userDropdownMenu.classList.contains('active')) {
                    closeUserDropdown();
                } else {
                    openUserDropdown();
                }
            }

            function closeNotificationDropdown() {
                if (notificationDropdown && notificationDropdown.classList.contains('active')) {
                    notificationDropdown.classList.remove('active');
                }
                if (notificationBackdrop && (!userDropdownMenu || !userDropdownMenu.classList.contains('active'))) {
                    notificationBackdrop.classList.remove('active');
                }
                if (notificationButton) {
                    notificationButton.setAttribute('aria-expanded', 'false');
                }
            }

            function openNotificationDropdown() {
                // Ensure headers are revealed if scrolled-hidden
                document.body.classList.remove('headers-scrolled-hidden');

                // Close user dropdown if open
                closeUserDropdown();

                if (notificationDropdown) {
                    notificationDropdown.classList.add('active');
                }
                if (notificationBackdrop) {
                    notificationBackdrop.classList.add('active');
                }
                if (notificationButton) {
                    notificationButton.setAttribute('aria-expanded', 'true');
                }

                if (!notificationsLoaded) {
                    loadNotifications(1);
                }
            }

            // User dropdown functionality - toggle on click/tap, reliable reopen
            if (userDropdownToggle && userDropdownMenu) {
                userDropdownToggle.addEventListener('click', function (event) {
                    event.preventDefault();
                    event.stopPropagation();
                    toggleUserDropdown();
                });

                // Close dropdowns on escape key
                document.addEventListener('keydown', function (event) {
                    if (event.key === 'Escape') {
                        closeUserDropdown();
                        closeNotificationDropdown();
                    }
                });
            }

            // Notification dropdown functionality
            let notificationsLoaded = false;
            let currentNotificationPage = 1;
            let isLoadingMoreNotifications = false;
            let hasMoreNotifications = true;

            if (notificationButton && notificationDropdown) {
                notificationButton.addEventListener('click', function (event) {
                    event.preventDefault();
                    event.stopPropagation();
                    const isActive = notificationDropdown.classList.contains('active');
                    if (isActive) {
                        closeNotificationDropdown();
                    } else {
                        openNotificationDropdown();
                    }
                });
            }

            // Touch-absorbing backdrop shield: intercepts any outside tap, protects underlying lesson cards
            if (notificationBackdrop) {
                const dismissBothDropdowns = function (event) {
                    event.preventDefault();
                    event.stopPropagation();
                    closeNotificationDropdown();
                    closeUserDropdown();
                };
                notificationBackdrop.addEventListener('click', dismissBothDropdowns);
                notificationBackdrop.addEventListener('touchstart', dismissBothDropdowns, { passive: false });
            }

            // Desktop outside click fallback
            document.addEventListener('click', function (event) {
                if (userDropdownToggle && userDropdownMenu && !userDropdownToggle.contains(event.target) && !userDropdownMenu.contains(event.target)) {
                    closeUserDropdown();
                }
                if (notificationButton && notificationDropdown && !notificationButton.contains(event.target) && !notificationDropdown.contains(event.target)) {
                    closeNotificationDropdown();
                }
            });

            // Mark all as read functionality
            if (markAllReadButton) {
                markAllReadButton.addEventListener('click', function (event) {
                    event.preventDefault();
                    markAllNotificationsAsRead();
                });
            }

            function loadNotifications(page = 1) {
                if (isLoadingMoreNotifications || (!hasMoreNotifications && page !== 1)) return;
                
                isLoadingMoreNotifications = true;
                
                // Add loading indicator at the bottom if loading more
                if (page > 1) {
                    notificationList.insertAdjacentHTML('beforeend', `
                        <div class="notification-item loading-more" style="justify-content: center; padding: 10px;">
                            <i class="fas fa-spinner fa-spin" style="color: var(--primary-red);"></i>
                        </div>
                    `);
                }

                fetch(`/api/notifications?per_page=5&page=${page}`, {
                    method: 'GET',
                    headers: {
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content'),
                        'Accept': 'application/json',
                    },
                })
                    .then(response => response.json())
                    .then(data => {
                        // Remove loading indicator
                        const loadingMore = document.querySelector('.loading-more');
                        if (loadingMore) loadingMore.remove();

                        if (data.success) {
                            hasMoreNotifications = data.notifications.next_page_url !== null;
                            renderNotifications(data.notifications.data, page > 1);
                            updateBadge(data.unread_count);
                            notificationsLoaded = true;
                            currentNotificationPage = page;
                        } else {
                            if (page === 1) showNotificationError('Failed to load notifications');
                        }
                        isLoadingMoreNotifications = false;
                    })
                    .catch(error => {
                        console.error('Error loading notifications:', error);
                        const loadingMore = document.querySelector('.loading-more');
                        if (loadingMore) loadingMore.remove();
                        if (page === 1) showNotificationError('Failed to load notifications');
                        isLoadingMoreNotifications = false;
                    });
            }

            // Scroll event for infinite scrolling in the dropdown
            if (notificationList) {
                notificationList.addEventListener('scroll', function() {
                    // Check if scrolled near bottom (within 20px)
                    if (this.scrollTop + this.clientHeight >= this.scrollHeight - 20) {
                        if (hasMoreNotifications && !isLoadingMoreNotifications) {
                            loadNotifications(currentNotificationPage + 1);
                        }
                    }
                });
            }

            function renderNotifications(notifications, append = false) {
                const loadingItem = document.getElementById('loadingNotifications');
                if (loadingItem) {
                    loadingItem.remove();
                }

                const footer = document.querySelector('.notification-dropdown-menu .dropdown-footer');
                const markAllReadBtn = document.querySelector('.notification-dropdown-menu .mark-all-read');

                if (notifications.length === 0 && !append) {
                    notificationList.innerHTML = `
                    <div class="notification-item">
                        <div class="notification-content">
                            <p>No notifications yet</p>
                        </div>
                    </div>
                `;
                    if (footer) footer.style.display = 'none';
                    if (markAllReadBtn) markAllReadBtn.style.display = 'none';
                    return;
                } else if (!append) {
                    if (footer) footer.style.display = 'block';
                    if (markAllReadBtn) markAllReadBtn.style.display = 'block';
                }

                const notificationHtml = notifications.map(notification => {
                    const isUnread = !notification.read_at;
                    const unreadClass = isUnread ? 'unread' : '';
                    const timeAgo = formatTimeAgo(new Date(notification.created_at));
                    const contentType = notification.data?.content_type || 'system';
                    const icon = getNotificationIcon(notification.type, contentType);

                    let notificationContent = '';

                    switch (contentType) {
                        case 'video':
                            notificationContent = renderVideoNotification(notification, timeAgo);
                            break;
                        case 'document':
                            notificationContent = renderDocumentNotification(notification, timeAgo);
                            break;
                        case 'quiz':
                            notificationContent = renderQuizNotification(notification, timeAgo);
                            break;
                        default:
                            notificationContent = renderSystemNotification(notification, timeAgo);
                    }

                    return `
                    <div class="notification-item ${unreadClass}" data-id="${notification.id}" data-url="${notification.data?.url || ''}" data-content-type="${contentType}">
                        <div class="notification-icon">
                            <i class="${icon}"></i>
                        </div>
                        ${notificationContent}
                    </div>
                `;
                }).join('');

                if (append) {
                    notificationList.insertAdjacentHTML('beforeend', notificationHtml);
                } else {
                    notificationList.innerHTML = notificationHtml;
                }

                // Add click handlers for individual notifications
                // Since we might be appending, let's remove old handlers by cloning or just use event delegation
                // To keep it simple and preserve existing logic, we'll re-bind to the specific newly added items
                // Actually, doing it for all .notification-item is fine if we remove the old ones first, or we can just bind to those that don't have it yet.
                // An easier way: Event delegation on notificationList
            }

            // Replace individual event listeners with event delegation on the container
            if (notificationList && !notificationList.dataset.delegated) {
                notificationList.dataset.delegated = "true";
                notificationList.addEventListener('click', function(event) {
                    const item = event.target.closest('.notification-item');
                    if (item) {
                        const notificationId = item.getAttribute('data-id');
                        const contentType = item.getAttribute('data-content-type');
                        const url = item.getAttribute('data-url');

                        if (notificationId && item.classList.contains('unread')) {
                            markAsRead(notificationId);
                            item.classList.remove('unread'); // Optimistic UI update
                        }

                        if (url) {
                            handleNotificationClick(url, contentType);
                        }
                    }
                });
            }

            function renderVideoNotification(notification, timeAgo) {
                const data = notification.data || {};
                return `
                <div class="notification-content">
                    <div class="notification-header">
                        <span class="notification-badge video-badge">Video</span>
                        <span class="notification-subject">${data.subject || 'General'}</span>
                    </div>
                    <p class="notification-title">${data.title}</p>
                    <p class="notification-message">${data.message}</p>
                    <div class="notification-meta">
                        <span class="notification-instructor">${data.instructor || 'DigiLearn Team'}</span>
                        <span class="notification-duration">${data.duration || ''}</span>
                    </div>
                    <span class="notification-time" title="${timeAgo.full || ''}">${timeAgo.label || timeAgo}</span>
                </div>
            `;
            }

            function renderDocumentNotification(notification, timeAgo) {
                const data = notification.data || {};
                return `
                <div class="notification-content">
                    <div class="notification-header">
                        <span class="notification-badge document-badge">${data.document_type || 'Document'}</span>
                        <span class="notification-subject">${data.subject || 'General'}</span>
                    </div>
                    <p class="notification-title">${data.title}</p>
                    <p class="notification-message">${data.message}</p>
                    <div class="notification-meta">
                        <span class="notification-lesson">${data.lesson_title || 'Related Lesson'}</span>
                        ${data.file_size ? `<span class="notification-size">${data.file_size}</span>` : ''}
                    </div>
                    <span class="notification-time" title="${timeAgo.full || ''}">${timeAgo.label || timeAgo}</span>
                </div>
            `;
            }

            function renderQuizNotification(notification, timeAgo) {
                const data = notification.data || {};
                return `
                <div class="notification-content">
                    <div class="notification-header">
                        <span class="notification-badge quiz-badge">Quiz</span>
                        <span class="notification-subject">${data.subject || 'General'}</span>
                    </div>
                    <p class="notification-title">${data.title}</p>
                    <p class="notification-message">${data.message}</p>
                    <div class="notification-meta">
                        <span class="notification-questions">${data.question_count || 0} questions</span>
                        <span class="notification-difficulty">${data.difficulty || 'Mixed'}</span>
                        <span class="notification-duration">${data.duration || 'No limit'}</span>
                    </div>
                    <span class="notification-time" title="${timeAgo.full || ''}">${timeAgo.label || timeAgo}</span>
                </div>
            `;
            }

            function renderSystemNotification(notification, timeAgo) {
                const data = notification.data || {};
                return `
                <div class="notification-content">
                    <p class="notification-title">${data.title}</p>
                    <p class="notification-message">${data.message}</p>
                    <span class="notification-time" title="${timeAgo.full || ''}">${timeAgo.label || timeAgo}</span>
                </div>
            `;
            }

            function handleNotificationClick(url, contentType) {
                // Check access before redirecting
                checkAccessAndRedirect(url, contentType);
            }

            function checkAccessAndRedirect(url, contentType) {
                // Check access based on content type
                switch (contentType) {
                    case 'video':
                    case 'document':
                    case 'quiz':
                        // Check if user has subscription or content is free
                        checkSubscriptionAccess(url, contentType);
                        break;
                    default:
                        // System notifications - always allow
                        window.location.href = url;
                }
            }

            function checkSubscriptionAccess(url, contentType) {
                // Check if user has active subscription
                fetch('/api/current-subscription', {
                    method: 'GET',
                    headers: {
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content'),
                        'Accept': 'application/json',
                    },
                })
                    .then(response => response.json())
                    .then(data => {
                        if (data.success && data.subscription && data.subscription.status === 'active') {
                            // User has active subscription - allow access
                            window.location.href = url;
                        } else {
                            // No active subscription - show upgrade prompt
                            showUpgradePrompt(url, contentType);
                        }
                    })
                    .catch(error => {
                        console.error('Error checking subscription:', error);
                        // On error, show upgrade prompt to be safe
                        showUpgradePrompt(url, contentType);
                    });
            }

            function showUpgradePrompt(url, contentType) {
                const contentName = contentType.charAt(0).toUpperCase() + contentType.slice(1);
                const confirmed = confirm(`${contentName} access requires an active subscription. Would you like to upgrade your plan to access this content?`);

                if (confirmed) {
                    // Redirect to pricing page
                    window.location.href = '/pricing';
                }
                // If cancelled, stay on current page
            }

            function markAsRead(notificationId) {
                fetch(`/api/notifications/${notificationId}/read`, {
                    method: 'PUT',
                    headers: {
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content'),
                        'Accept': 'application/json',
                    },
                })
                    .then(response => response.json())
                    .then(data => {
                        if (data.success) {
                            updateBadge(data.unread_count);
                            // Update UI
                            const item = document.querySelector(`[data-id="${notificationId}"]`);
                            if (item) {
                                item.classList.remove('unread');
                            }
                        }
                    })
                    .catch(error => {
                        console.error('Error marking notification as read:', error);
                    });
            }

            function markAllNotificationsAsRead() {
                fetch('/api/notifications/mark-all-read', {
                    method: 'PUT',
                    headers: {
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content'),
                        'Accept': 'application/json',
                    },
                })
                    .then(response => response.json())
                    .then(data => {
                        if (data.success) {
                            updateBadge(0);
                            // Update UI
                            document.querySelectorAll('.notification-item.unread').forEach(item => {
                                item.classList.remove('unread');
                            });
                        }
                    })
                    .catch(error => {
                        console.error('Error marking all notifications as read:', error);
                    });
            }

            function updateBadge(count) {
                if (notificationBadge) {
                    if (count > 0) {
                        notificationBadge.textContent = count > 99 ? '99+' : count;
                        notificationBadge.style.display = 'flex';
                    } else {
                        notificationBadge.style.display = 'none';
                    }
                }
            }

            function showNotificationError(message) {
                notificationList.innerHTML = `
                <div class="notification-item">
                    <div class="notification-content">
                        <p>${message}</p>
                    </div>
                </div>
            `;
            }

            function formatTimeAgo(dateInput) {
                if (!dateInput) return { label: '', full: '', toString() { return ''; } };
                const date = (dateInput instanceof Date) ? dateInput : new Date(dateInput);
                if (isNaN(date.getTime())) return { label: '', full: '', toString() { return ''; } };

                const now = new Date();
                const diffInSeconds = Math.floor((now - date) / 1000);
                const fullTimeStr = date.toLocaleString([], {
                    month: 'short',
                    day: 'numeric',
                    year: 'numeric',
                    hour: '2-digit',
                    minute: '2-digit'
                });

                if (diffInSeconds < 0 || diffInSeconds < 60) {
                    return { label: 'Just now', full: fullTimeStr, toString() { return this.label; } };
                }
                if (diffInSeconds < 3600) {
                    const mins = Math.floor(diffInSeconds / 60);
                    return { label: `${mins}m ago`, full: fullTimeStr, toString() { return this.label; } };
                }

                // Check if Today
                if (date.toDateString() === now.toDateString()) {
                    const hours = Math.floor(diffInSeconds / 3600);
                    return { label: `${hours}h ago`, full: fullTimeStr, toString() { return this.label; } };
                }

                // Check if Yesterday
                const yesterday = new Date(now);
                yesterday.setDate(now.getDate() - 1);
                if (date.toDateString() === yesterday.toDateString()) {
                    return { label: 'Yesterday', full: fullTimeStr, toString() { return this.label; } };
                }

                // 2 to 6 days
                const diffInDays = Math.floor(diffInSeconds / 86400);
                if (diffInDays < 7) {
                    return { label: `${diffInDays} days ago`, full: fullTimeStr, toString() { return this.label; } };
                }

                // 1 to 4 weeks
                const weeks = Math.floor(diffInDays / 7);
                if (weeks <= 4) {
                    return { label: weeks === 1 ? '1 week ago' : `${weeks} weeks ago`, full: fullTimeStr, toString() { return this.label; } };
                }

                // Older: Month + Day, e.g. Oct 14
                if (date.getFullYear() === now.getFullYear()) {
                    const monthDay = date.toLocaleDateString([], { month: 'short', day: 'numeric' });
                    return { label: monthDay, full: fullTimeStr, toString() { return this.label; } };
                }

                const fullDate = date.toLocaleDateString([], { month: 'short', day: 'numeric', year: 'numeric' });
                return { label: fullDate, full: fullTimeStr, toString() { return this.label; } };
            }

            function getNotificationIcon(type, contentType) {
                // First try content type specific icons
                switch (contentType) {
                    case 'video':
                        return 'fas fa-play-circle';
                    case 'document':
                        return 'fas fa-file-alt';
                    case 'quiz':
                        return 'fas fa-brain';
                }

                // Fallback to type-specific icons
                const iconMap = {
                    'App\\Notifications\\SystemAnnouncementNotification': 'fas fa-bullhorn',
                    'App\\Notifications\\PaymentSuccessfulNotification': 'fas fa-credit-card',
                    'App\\Notifications\\ClassStartedNotification': 'fas fa-chalkboard-teacher',
                    'App\\Notifications\\QuizCompletedNotification': 'fas fa-trophy',
                    'App\\Notifications\\LessonCompletedNotification': 'fas fa-check-circle',
                    'App\\Notifications\\MessageReceivedNotification': 'fas fa-envelope',
                    'App\\Notifications\\NewVideoNotification': 'fas fa-play-circle',
                    'App\\Notifications\\NewDocumentNotification': 'fas fa-file-alt',
                    'App\\Notifications\\NewQuizNotification': 'fas fa-brain',
                };
                return iconMap[type] || 'fas fa-bell';
            }

            // Global Search Logic
            const globalSearchInput = document.getElementById('globalSearchInput');
            if (globalSearchInput) {
                globalSearchInput.addEventListener('input', function(e) {
                    const query = e.target.value.toLowerCase();
                    // Dispatch a custom event that pages like lesson-view can listen to
                    window.dispatchEvent(new CustomEvent('global-search', { detail: { query: query } }));
                });
            }

            // Mobile Search Toggle Logic
            const mobileSearchTrigger = document.getElementById('mobileSearchTrigger');
            const headerCenter = document.getElementById('headerCenter');
            const headerLeft = document.querySelector('.header-left');
            const headerRight = document.getElementById('headerRight');

            if (mobileSearchTrigger && headerCenter) {
                mobileSearchTrigger.addEventListener('click', function() {
                    const isActive = headerCenter.classList.contains('mobile-active');
                    if (isActive) {
                        headerCenter.classList.remove('mobile-active');
                        headerLeft.classList.remove('hide-mobile');
                        headerRight.classList.remove('hide-mobile');
                        mobileSearchTrigger.innerHTML = `<svg width="22" height="22" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" /></svg>`;
                    } else {
                        headerCenter.classList.add('mobile-active');
                        headerLeft.classList.add('hide-mobile');
                        headerRight.classList.add('hide-mobile');
                        // Add close button to center container if it doesn't exist
                        if (!headerCenter.querySelector('.close-search-btn')) {
                            const closeBtn = document.createElement('button');
                            closeBtn.className = 'notification-btn close-search-btn';
                            closeBtn.innerHTML = `<svg width="22" height="22" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" /></svg>`;
                            closeBtn.style.marginLeft = '1rem';
                            closeBtn.addEventListener('click', () => mobileSearchTrigger.click());
                            headerCenter.appendChild(closeBtn);
                        }
                        globalSearchInput.focus();
                    }
                });
            }
        });
    </script>

    <!-- Sidebar and User Dropdown Scripts -->
    <!-- <script nonce="{{ request()->attributes->get('csp_nonce') }}">
    document.addEventListener('DOMContentLoaded', function() {
        // Sidebar toggle functionality
        const sidebar = document.querySelector('.youtube-sidebar');
        const sidebarToggle = document.getElementById('sidebarToggle');

        if (sidebar && sidebarToggle) {
            function toggleSidebar() {
                sidebar.classList.toggle('collapsed');
            }

            sidebarToggle.addEventListener('click', function(event) {
                event.stopPropagation();
                toggleSidebar();
            });

            // Close sidebar when clicking outside on mobile
            document.addEventListener('click', function(event) {
                if (window.innerWidth < 769 && !sidebar.classList.contains('collapsed')) {
                    if (!sidebar.contains(event.target) && !sidebarToggle.contains(event.target)) {
                        sidebar.classList.add('collapsed');
                    }
                }
            });
        }
    });
    </script> -->

    <div class="header-right" id="headerRight">
        @if(request()->routeIs('dashboard.lesson.view'))
        <!-- Mobile Search Trigger -->
        <button class="notification-btn mobile-search-toggle" id="mobileSearchTrigger">
            <svg width="22" height="22" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
            </svg>
        </button>
        @endif
        <!-- Dark Mode Toggle -->
        <button class="notification-btn" id="toggledarkmodebutton" title="Toggle Dark Mode">
            <svg id="themeIconDark" style="display: none; width: 22px; height: 22px;" fill="currentColor"
                viewBox="0 0 20 20">
                <path d="M17.293 13.293A8 8 0 016.707 2.707a8.001 8.001 0 1010.586 10.586z"></path>
            </svg>
            <svg id="themeIconLight" style="display: none; width: 22px; height: 22px;" fill="currentColor"
                viewBox="0 0 20 20">
                <path fill-rule="evenodd"
                    d="M10 2a1 1 0 011 1v1a1 1 0 11-2 0V3a1 1 0 011-1zm4.22 2.364a1 1 0 011.415 0l.707.707a1 1 0 01-1.414 1.415l-.707-.707a1 1 0 010-1.415zM18 10a1 1 0 01-1 1h-1a1 1 0 110-2h1a1 1 0 011 1zm-2.364 4.22a1 1 0 010 1.415l-.707.707a1 1 0 01-1.415-1.414l.707-.707a1 1 0 011.415 0zM10 16a1 1 0 011 1v1a1 1 0 11-2 0v-1a1 1 0 011-1zm-4.22-2.364a1 1 0 01-1.415 0l-.707-.707a1 1 0 011.414-1.415l.707.707a1 1 0 010 1.415zM2 10a1 1 0 011-1h1a1 1 0 110 2H3a1 1 0 01-1-1zm2.364-4.22a1 1 0 010-1.415l.707-.707a1 1 0 011.415 1.414l-.707.707a1 1 0 01-1.415 0zM10 14a4 4 0 100-8 4 4 0 000 8z"
                    clip-rule="evenodd"></path>
            </svg>
        </button>

        @auth
        <!-- Notification dropdown in the header -->
        <div class="notification-dropdown">
            <button class="notification-btn" id="notificationButton" aria-label="Notifications" aria-haspopup="true" aria-expanded="false">
                <svg class="notification-btn-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9" />
                </svg>
                <span class="notification-badge notification-count-badge" id="notificationCountBadge">{{ auth()->user()->unreadNotifications->count() }}</span>
            </button>

            <div class="notification-dropdown-menu" id="notificationDropdown" role="region" aria-label="Notifications list">
                <div class="dropdown-header">
                    <h3>Notifications</h3>
                    <button class="mark-all-read" type="button">Mark all as read</button>
                </div>
                <div class="notification-list" id="notificationList">
                    <!-- Notifications will be populated here via AJAX -->
                    <div class="notification-item" id="loadingNotifications">
                        <div class="notification-content">
                            <p>Loading notifications...</p>
                        </div>
                    </div>
                </div>
                <div class="dropdown-footer">
                    <a href="{{ route('dashboard.notifications') }}" class="view-all">View all notifications</a>
                </div>
            </div>
        </div>

        <!-- User Avatar Dropdown -->
        <div class="user-dropdown">
            <button class="user-avatar-btn" id="userDropdownToggle" aria-haspopup="true" aria-expanded="false">
                @if(auth()->user()->avatar_url)
                <img src="{{ auth()->user()->avatar_url }}" alt="Profile" class="user-avatar">
                @else
                <div class="user-avatar">
                    <span>{{ auth()->user()->getInitialsAttribute() }}</span>
                </div>
                @endif
            </button>

            <div class="user-dropdown-menu" id="userDropdownMenu">
                <div class="user-dropdown-header">
                    <div class="user-info">
                        <div class="user-name">{{ auth()->user()->name }}</div>
                        <div class="user-email">{{ auth()->user()->email }}</div>
                    </div>
                </div>
                <div class="user-dropdown-body">
                    <a href="{{ route('profile.show') }}" class="dropdown-item">
                        <svg class="dropdown-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" />
                        </svg>
                        Profile
                    </a>
                    <a href="{{ route('settings') }}" class="dropdown-item">
                        <svg class="dropdown-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z" />
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                        </svg>
                        Settings
                    </a>
                    <form action="{{ route('logout') }}" method="POST" class="dropdown-item-form">
                        @csrf
                        <button type="submit" class="dropdown-item logout-btn">
                            <svg class="dropdown-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1" />
                            </svg>
                            Logout
                        </button>
                    </form>
                </div>
            </div>
        </div>
        @else
        <!-- Guest Sign In Dropdown -->
        <div class="user-dropdown" style="position: relative;">
            <button class="user-avatar-btn" id="guestHeaderDropdownToggle" style="width: auto; height: 36px; padding: 0 12px; border-radius: 9999px; background: transparent; border: 1px solid var(--border-color, #e2e8f0); color: var(--text-main, #0f172a); font-size: 0.85rem; font-weight: 600; display: inline-flex; align-items: center; gap: 6px;">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M19 21v-2a4 4 0 0 0-4-4H9a4 4 0 0 0-4 4v2"></path>
                    <circle cx="12" cy="7" r="4"></circle>
                </svg>
                <span>Sign In</span>
            </button>

            <div class="user-dropdown-menu" id="guestHeaderDropdownMenu" style="min-width: 260px; right: 0; left: auto;">
                <div class="user-dropdown-header" style="background: rgba(0,0,0,0.02); padding: 12px 16px;">
                    <div class="user-name" style="font-size: 0.9rem;">Welcome, Guest!</div>
                    <div class="user-email" style="font-size: 0.78rem;">Sign in to save study notes &amp; track progress</div>
                </div>
                <div class="user-dropdown-body">
                    <a href="{{ route('login') }}" class="dropdown-item">
                        <svg class="dropdown-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M11 16l-4-4m0 0l4-4m-4 4h14m-5 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h7a3 3 0 013 3v1" />
                        </svg>
                        Log In
                    </a>
                    <a href="{{ route('signup') }}" class="dropdown-item" style="color: var(--secondary-blue, #2563eb); font-weight: 600;">
                        <svg class="dropdown-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24" style="color: var(--secondary-blue, #2563eb);">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M18 9v3m0 0v3m0-3h3m-3 0h-3m-2-5a4 4 0 11-8 0 4 4 0 018 0zM3 20a6 6 0 0112 0v1H3v-1z" />
                        </svg>
                        Create Free Account
                    </a>
                </div>
            </div>
        </div>
        <script nonce="{{ request()->attributes->get('csp_nonce') }}">
            document.addEventListener('DOMContentLoaded', function () {
                const gToggle = document.getElementById('guestHeaderDropdownToggle');
                const gMenu = document.getElementById('guestHeaderDropdownMenu');
                if (gToggle && gMenu) {
                    gToggle.addEventListener('click', function (e) {
                        e.stopPropagation();
                        gMenu.classList.toggle('active');
                    });
                    document.addEventListener('click', function (e) {
                        if (!gToggle.contains(e.target) && !gMenu.contains(e.target)) {
                            gMenu.classList.remove('active');
                        }
                    });
                }
            });
        </script>
        @endauth
    </div>
</div>

<!-- Touch-Absorbing Full-Screen Shield Backdrop (Placed outside top-header so backdrop-filter does NOT trap it) -->
<div class="notification-backdrop" id="notificationBackdrop"></div>