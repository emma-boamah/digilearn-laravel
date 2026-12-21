<!DOCTYPE html>
@php
    $currentLevelGroup = $selectedLevelGroup ?? session('selected_level_group', Auth::user()?->current_level_group ?? 'primary-lower');
    $hasFilterBar = trim($__env->yieldContent('filter-bar')) !== '';
    $hasSubjectsFilter = trim($__env->yieldContent('subjects-filter')) !== '';
    $subjectsFilterTopOffset = $hasFilterBar ? '116px' : '60px';
    $mainContentTopOffset = (!$hasFilterBar && $hasSubjectsFilter) ? '118px' : '145px';
    $context = $context ?? 'all';
@endphp
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ config('app.name', 'ShoutOutGh') }}</title>

    <!-- Fonts -->
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=inter:400,500,600,700&display=swap" rel="stylesheet" />
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">

    <!-- Vimeo Player API for hover-to-play functionality -->
    <script nonce="{{ request()->attributes->get('csp_nonce') }}" src="https://player.vimeo.com/api/player.js"></script>

    <!-- Video Facade Manager for optimized video loading -->
    @vite('resources/js/video-facade.js')

    <style nonce="{{ request()->attributes->get('csp_nonce') }}">
        :root,
        [data-theme="light"] {
            --primary-red: #E11E2D;
            --primary-red-hover: #c41e2a;
            --secondary-blue: #2677B8;
            --secondary-blue-hover: #1e5a8a;
            --white: #ffffff;
            --gray-25: #fcfcfd;
            --gray-50: #f9fafb;
            --gray-100: #f3f4f6;
            --gray-200: #e5e7eb;
            --gray-300: #d1d5db;
            --gray-400: #9ca3af;
            --gray-500: #6b7280;
            --gray-600: #4b5563;
            --gray-700: #374151;
            --gray-800: #1f2937;
            --gray-900: #111827;

            /* Semantic Light Mode Variables */
            --bg-main: #fcfcfd;
            /* match gray-25 */
            --bg-surface: #ffffff;
            --text-main: #111827;
            /* gray-900 */
            --text-muted: #6b7280;
            /* gray-500 */
            --border-color: #e5e7eb;
            /* gray-200 */
            --header-bg: rgba(255, 255, 255, 0.8);
            --filter-bg: rgba(255, 255, 255, 0.75);
            --accent: #E11E2D;

            --shadow-sm: 0 1px 2px 0 rgb(0 0 0 / 0.05);
            --shadow-md: 0 4px 6px -1px rgb(0 0 0 / 0.1), 0 2px 4px -2px rgb(0 0 0 / 0.1);
            --shadow-lg: 0 10px 15px -3px rgb(0 0 0 / 0.1), 0 4px 6px -4px rgb(0 0 0 / 0.1);
            --shadow-xl: 0 20px 25px -5px rgb(0 0 0 / 0.1), 0 8px 10px -6px rgb(0 0 0 / 0.1);
            --sidebar-width-expanded: 240px;
            --sidebar-width-collapsed: 80px;
            --safe-area-inset-top: env(safe-area-inset-top, 0px);
        }

        [data-theme="dark"] {
            --bg-main: #000000;
            --bg-surface: #16181c;
            --text-main: #ffffff;
            --text-muted: #71767b;
            --border-color: #2f3336;
            --header-bg: rgba(22, 24, 28, 0.8);
            --filter-bg: rgba(22, 24, 28, 0.75);
            --accent: #E11E2D;
            color-scheme: dark;

            /* Overrides for hardcoded grays used across the huge file */
            --gray-25: #000000;
            --gray-50: #16181c;
            --gray-100: #202327;
            --gray-200: #2f3336;
            --gray-300: #3e4144;
            --gray-400: #71767b;
            --gray-500: #8b98a5;
            --gray-600: #a4b1cd;
            --gray-700: #e2e8f0;
            --gray-800: #f1f5f9;
            --gray-900: #ffffff;
            --white: #16181c;
        }

        [data-theme="dark"] .lesson-duration {
            color: #ffffff !important;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif;
            background-color: var(--bg-main);
            color: var(--text-main);
            line-height: 1.6;
            overflow: hidden;
            transition: background-color var(--transition-duration) ease, color var(--transition-duration) ease;
        }

        /* Main Layout Container */
        .main-container {
            height: 100vh;
            display: flex;
            flex-direction: column;
        }

        /* YouTube-style Sidebar */
        .youtube-sidebar {
            position: fixed !important;
            top: 0 !important;
            left: 0 !important;
            width: var(--sidebar-width-expanded) !important;
            height: 100vh !important;
            max-height: 100vh !important;
            background-color: var(--bg-surface);
            border-right: 1px solid var(--border-color);
            z-index: 2000;
            transition: width 0.3s cubic-bezier(0.4, 0, 0.2, 1) !important;
            overflow-y: scroll;
            display: flex;
            flex-direction: column;
            padding-top: var(--safe-area-inset-top);
        }

        .youtube-sidebar.collapsed {
            width: var(--sidebar-width-collapsed) !important;
        }

        .sidebar-header {
            display: flex;
            align-items: center;
            padding: 1rem 1.5rem;
            border-bottom: 1px solid var(--border-color);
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
            flex: 1;
            /* takes all available space */
            overflow-y: auto !important;
            /* force scrollbar */
            overflow-x: hidden;
            display: flex;
            flex-direction: column;
            scrollbar-width: thin;
            scrollbar-color: transparent transparent;
            transition: scrollbar-color 0.3s ease;
            scroll-behavior: smooth;
            max-height: calc(100vh - (64px + var(--safe-area-inset-top))) !important;
        }

        .youtube-sidebar:hover .sidebar-content,
        .sidebar-content:hover {
            scrollbar-color: var(--gray-400) transparent;
        }

        /* Custom scrollbar for sidebar content */
        .sidebar-content::-webkit-scrollbar {
            width: 6px;
            background: transparent;
        }

        .sidebar-content::-webkit-scrollbar-track {
            background: transparent;
            margin: 8px 0;
        }

        /* Disappear when cursor is moved from sidebar */
        .sidebar-content::-webkit-scrollbar-thumb {
            background: transparent;
            border-radius: 9999px;
            transition: background 0.3s ease, background-color 0.3s ease;
        }

        /* Nicely appear when cursor is on sidebar */
        .youtube-sidebar:hover .sidebar-content::-webkit-scrollbar-thumb,
        .sidebar-content:hover::-webkit-scrollbar-thumb {
            background: var(--gray-400);
        }

        .sidebar-content::-webkit-scrollbar-thumb:hover {
            background: var(--gray-500);
        }

        [data-theme="dark"] .youtube-sidebar:hover .sidebar-content,
        [data-theme="dark"] .sidebar-content:hover {
            scrollbar-color: rgba(148, 163, 184, 0.4) transparent;
        }

        [data-theme="dark"] .youtube-sidebar:hover .sidebar-content::-webkit-scrollbar-thumb,
        [data-theme="dark"] .sidebar-content:hover::-webkit-scrollbar-thumb {
            background: rgba(148, 163, 184, 0.4);
        }

        [data-theme="dark"] .sidebar-content::-webkit-scrollbar-thumb:hover {
            background: rgba(203, 213, 225, 0.7);
        }

        /* Ensure sidebar sections distribute space properly */
        .sidebar-section {
            margin-bottom: 0.75rem;
            flex-shrink: 0;
            /* Prevents sections from shrinking */
        }

        /* Account section should stick to the bottom */
        .sidebar-section:last-of-type {
            position: relative;
            margin-top: 0;
            /* Pushes account section to the bottom */
            margin-bottom: 1rem;
            /* Add some bottom spacing */
            padding-top: 0.75rem;
            /* Add subtle separation */
            border-top: 1px solid var(--gray-100);
            /* Visual Separator */
        }

        .sidebar-section:nth-last-of-type(2)::after {
            content: '';
            display: block;
            flex-grow: 1;
            min-height: 1rem;
            /* Minimum spacing */
            max-height: 3rem;
            /* Maximim spacing to prevent excessive gap */
        }

        .sidebar-section:last-child {
            padding-bottom: 0.75rem;
        }

        .sidebar-section-title {
            font-size: 0.75rem;
            font-weight: 600;
            line-height: 1.2;
            color: var(--gray-500);
            padding: 0.5rem 1.5rem;
            margin-bottom: 0.5rem;
            text-transform: uppercase;
            letter-spacing: 0.1em;
            transition: opacity 0.3s ease;
        }

        .youtube-sidebar.collapsed .sidebar-section-title {
            opacity: 0;
            height: 0;
            padding: 0;
            margin: 0;
            overflow: hidden;
        }

        .youtube-sidebar.collapsed .sidebar-section {
            margin-bottom: 0.5rem;
        }

        .sidebar-menu-item {
            display: flex;
            align-items: center;
            gap: 1rem;
            padding: 0.75rem 1.5rem;
            color: var(--text-main);
            text-decoration: none;
            transition: all 0.2s ease;
            cursor: pointer;
            border-left: 3px solid transparent;
            position: relative;
        }

        .youtube-sidebar.collapsed .sidebar-menu-item {
            padding: 0.75rem;
            justify-content: center;
            gap: 0;
            margin: 0.25rem 0.5rem;
            border-radius: 0.5rem;
            border-left: none;
        }

        .sidebar-menu-item:hover {
            background-color: var(--border-color);
            color: var(--text-main);
            border-left-color: var(--border-color);
        }

        .youtube-sidebar.collapsed .sidebar-menu-item:hover {
            border-left-color: transparent;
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

        /* AI Tutor Premium Sidebar — Rotating Border Animation */
        .sidebar-menu-item.ai-tutor-premium {
            position: relative;
            overflow: hidden;
            z-index: 1;
            margin: 0.25rem 0.75rem;
            border-radius: 0.5rem;
            border-left: none !important;
            padding: 0.75rem 1.25rem;
            background: transparent !important;
        }

        .sidebar-menu-item.ai-tutor-premium::before {
            content: '';
            position: absolute;
            z-index: -2;
            top: -150%;
            left: -150%;
            width: 400%;
            height: 400%;
            background: conic-gradient(
                transparent,
                #2677B8,
                transparent 30%,
                #1a508b,
                transparent 50%
            );
            animation: rotate-border 4s linear infinite;
        }

        .sidebar-menu-item.ai-tutor-premium::after {
            content: '';
            position: absolute;
            z-index: -1;
            inset: 1.5px;
            background: var(--bg-surface);
            border-radius: calc(0.5rem - 1.5px);
            transition: background 0.2s;
        }

        .sidebar-menu-item.ai-tutor-premium:hover::after {
            background: var(--gray-100);
        }

        .sidebar-menu-item.ai-tutor-premium.active {
            background-color: transparent !important;
            color: #2677B8;
            font-weight: 600;
        }

        .sidebar-menu-item.ai-tutor-premium.active::after {
            background: #f0f7fc;
        }

        [data-theme="dark"] .sidebar-menu-item.ai-tutor-premium.active::after {
            background: #152433;
        }

        @keyframes rotate-border {
            from {
                transform: rotate(0deg);
            }

            to {
                transform: rotate(360deg);
            }
        }


        .sidebar-menu-icon {
            width: 20px;
            height: 20px;
            flex-shrink: 0;
        }

        .sidebar-menu-text {
            font-size: 0.875rem;
            font-weight: 500;
            white-space: nowrap;
            transition: opacity 0.3s ease;
        }

        .youtube-sidebar.collapsed .sidebar-menu-text {
            opacity: 0;
            width: 0;
            overflow: hidden;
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
            width: calc(100vw - var(--sidebar-width-expanded)) !important;
            max-width: calc(100vw - var(--sidebar-width-expanded)) !important;
            margin-left: var(--sidebar-width-expanded) !important;
            margin-top: calc({{ $mainContentTopOffset }} + var(--safe-area-inset-top)) !important;
            /* Adjusted for dual-pill filter bar */
            /* padding-top: 1rem !important; Internal padding */
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            box-sizing: border-box;
            overflow-x: hidden;
            overflow-y: auto;
            height: calc(100vh - ({{ $mainContentTopOffset }} + var(--safe-area-inset-top))) !important;
            /* Full height minus headers */
        }

        .youtube-sidebar.collapsed~.main-content {
            width: calc(100vw - var(--sidebar-width-collapsed)) !important;
            max-width: calc(100vw - var(--sidebar-width-collapsed)) !important;
            margin-left: var(--sidebar-width-collapsed) !important;
        }

        .youtube-sidebar {
            will-change: transform, width, margin-left;
        }
        .main-content {
            will-change: width, margin-left;
        }

        /* Top Header */
        /* Updated top header to span full width and have enhanced glassmorphism */
        .top-header {
            position: fixed !important;
            top: 0 !important;
            left: 0 !important;
            width: 100vw !important;
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 0.75rem;
            padding-right: 1rem;
            padding-left: var(--sidebar-width-expanded);
            background: var(--header-bg);
            backdrop-filter: blur(12px) saturate(180%);
            -webkit-backdrop-filter: blur(12px) saturate(180%);
            border-bottom: 1px solid var(--border-color);
            z-index: 999 !important;
            transition: padding-left 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            height: calc(60px + var(--safe-area-inset-top)) !important;
            padding-top: calc(0.75rem + var(--safe-area-inset-top)) !important;
        }

        .youtube-sidebar.collapsed~.top-header {
            padding-left: var(--sidebar-width-collapsed) !important;
        }

        .header-left {
            display: flex;
            align-items: center;
            gap: 1rem;
        }

        .header-right {
            display: flex;
            align-items: center;
            gap: 1rem;
        }

        .notification-btn {
            position: relative;
            background: none;
            border: none;
            cursor: pointer;
            padding: 0.75rem;
            border-radius: 0.5rem;
            transition: all 0.2s ease;
        }

        .notification-btn:hover {
            background-color: var(--gray-100);
        }

        .notification-dropdown {
            position: relative;
        }

        .notification-dropdown-menu {
            position: absolute;
            top: calc(100% + 8px);
            right: 0;
            background: var(--bg-surface);
            border-radius: 0.75rem;
            box-shadow: var(--shadow-xl);
            border: 1px solid var(--border-color);
            width: 380px;
            max-width: 90vw;
            z-index: 1000;
            opacity: 0;
            visibility: hidden;
            transform: translateY(-10px);
            transition: all 0.3s ease;
        }

        .notification-dropdown-menu.active {
            opacity: 1;
            visibility: visible;
            transform: translateY(0);
        }

        .dropdown-header {
            padding: 1rem;
            border-bottom: 1px solid var(--gray-200);
        }

        .notification-dropdown-menu .dropdown-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 1rem 1.5rem;
            border-bottom: 1px solid var(--gray-200);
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
            font-size: 0.875rem;
            cursor: pointer;
            font-weight: 500;
        }

        .notification-list {
            max-height: 400px;
            overflow-y: auto;
        }

        .notification-item {
            display: flex;
            gap: 1rem;
            padding: 1rem 1.5rem;
            border-bottom: 1px solid var(--gray-100);
            transition: background-color 0.2s ease;
        }

        .notification-item:hover {
            background: var(--gray-50);
        }

        .notification-item.unread {
            background: rgba(59, 130, 246, 0.05);
        }

        .notification-item.unread:hover {
            background: rgba(59, 130, 246, 0.08);
        }

        .notification-content {
            flex: 1;
        }

        .notification-content p {
            margin: 0 0 0.25rem 0;
            font-size: 0.875rem;
            color: var(--gray-800);
            line-height: 1.4;
        }

        .notification-time {
            font-size: 0.75rem;
            color: var(--gray-500);
        }

        .notification-icon {
            width: 20px;
            height: 20px;
            stroke-width: 2;
            border-radius: 50%;
            background: var(--gray-100);
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
            color: var(--gray-600);
        }

        .notification-badge {
            position: absolute;
            top: 2px;
            right: 2px;
            background: var(--primary-red);
            color: var(--white);
            border-radius: 50%;
            width: 18px;
            height: 18px;
            font-size: 0.75rem;
            font-weight: 600;
            display: flex;
            align-items: center;
            justify-content: center;
            border: 2px solid var(--white);
        }

        .dropdown-footer {
            padding: 1rem 1.5rem;
            border-top: 1px solid var(--gray-200);
            text-align: center;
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

        /* Search/Filter Bar */
        /* Updated filter bar to span full width with glassmorphism and proper positioning */
        .filter-bar {
            position: fixed !important;
            top: calc(60px + var(--safe-area-inset-top)) !important;
            left: 0;
            width: 100vw;
            padding-left: calc(var(--sidebar-width-expanded) + 0.75rem);
            padding-right: 0.75rem;
            padding-top: 0.75rem;
            padding-bottom: 0.75rem;
            z-index: 998 !important;
            display: flex;
            align-items: center;
            gap: 0.75rem;
            background-color: var(--filter-bg);
            backdrop-filter: blur(10px) saturate(160%);
            -webkit-backdrop-filter: blur(10px) saturate(160%);
            border-bottom: 1px solid var(--border-color);
            flex-wrap: nowrap;
            overflow-x: hidden;
            overflow-y: hidden;
            max-width: 100%;
            box-sizing: border-box;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.04);
            transition: padding-left 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            pointer-events: none;
        }

        .filter-bar * {
            pointer-events: auto;
            /* Restore pointer events for interactive elements */
        }

        .youtube-sidebar.collapsed~.filter-bar {
            padding-left: calc(var(--sidebar-width-collapsed) + 0.75rem);
        }

        .search-box {
            position: relative;
            flex: 1;
            min-width: 200px;
            display: flex;
            transition: all 0.3s ease;
        }

        .search-box.searching,
        #mobileSearchBox.searching {
            border-color: var(--primary-red);
            box-shadow: 0 0 0 2px rgba(225, 30, 45, 0.2);
        }

        .search-box.searching::after,
        #mobileSearchBox.searching::after {
            content: '';
            position: absolute;
            bottom: 0;
            left: 0;
            right: 0;
            height: 2px;
            background: linear-gradient(90deg, var(--primary-red), var(--secondary-blue));
            animation: searchProgress 1.5s ease-in-out infinite;
        }

        @keyframes searchProgress {
            0% {
                transform: translateX(-100%);
            }

            50% {
                transform: translateX(0%);
            }

            100% {
                transform: translateX(100%);
            }
        }

        .search-close {
            display: none;
            /* Changed: hidden by default */
            align-items: center;
            justify-content: center;
            position: absolute;
            right: 52px;
            /* Increased spacing from search button */
            top: 50%;
            transform: translateY(-50%);
            background: none;
            border: none;
            width: 32px;
            height: 32px;
            border-radius: 50%;
            cursor: pointer;
            color: var(--gray-600);
            transition: all 0.2s ease;
            z-index: 21;
        }

        .search-close:hover {
            background-color: var(--gray-100);
            color: var(--gray-900);
        }

        .search-close:active {
            background-color: var(--gray-200);
            transform: translateY(-50%) scale(0.95);
        }

        .search-input {
            padding: 0.75rem 1rem;
            border: 1px solid var(--gray-300);
            border-radius: 0.5rem;
            width: 100%;
            font-size: 0.875rem;
            padding-right: 5.5rem;
            /* Increased to accommodate the close button + search button */
            background: var(--white);
            color: var(--gray-700);
        }

        .search-input:focus {
            outline: none;
            border-color: var(--secondary-blue);
            box-shadow: 0 0 0 3px rgba(38, 119, 184, 0.1);
        }

        .search-button {
            position: absolute;
            right: 1px;
            top: 1px;
            height: calc(100% - 2px);
            width: calc(2.5rem - 1px);
            background-color: var(--secondary-blue);
            border: none;
            border-top-right-radius: 0.375rem;
            border-bottom-right-radius: 0.375rem;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            z-index: 20;
            /* Ensure it's above other elements */
            pointer-events: auto;
            /* Ensure it receives click events */
        }

        .search-button:hover {
            background-color: var(--secondary-blue-hover);
        }

        .search-icon {
            color: white;
            stroke: currentColor;
        }

        /* Custom Dropdown Styles */
        .custom-dropdown {
            position: relative;
            min-width: 120px;
        }

        .dropdown-toggle {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 0.75rem 1rem;
            border: 1px solid var(--gray-300);
            border-radius: 0.5rem;
            background-color: var(--white);
            color: var(--grey-600);
            font-size: 0.875rem;
            cursor: pointer;
            width: 100%;
            text-align: left;
        }

        .dropdown-toggle:focus {
            outline: none;
            border-color: var(--primary-red);
            box-shadow: 0 0 0 3px rgba(225, 30, 45, 0.1);
        }

        .dropdown-chevron {
            width: 16px;
            height: 16px;
            color: var(--grey-600);
            transition: transform 0.2s ease;
        }

        .dropdown-menu {
            position: absolute;
            top: calc(100% + 8px);
            left: 0;
            right: 0;
            background-color: var(--white);
            border-radius: 0.5rem;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.15);
            z-index: 1100;
            opacity: 0;
            visibility: hidden;
            transform: translateY(-10px);
            transition: all 0.3s ease;
            max-height: 60vh;
            /* Limit height for long dropdowns */
            overflow-y: auto;
        }

        /* Horizontal Subjects Filter */
        .subjects-filter-container {
            position: fixed !important;
            left: 0 !important;
            top: calc({{ $subjectsFilterTopOffset }} + var(--safe-area-inset-top)) !important;
            width: 100vw !important;
            background-color: var(--white);
            border-bottom: 1px solid var(--gray-200);
            padding-left: var(--sidebar-width-expanded);
            padding-right: 1rem;
            padding-top: 0.5rem;
            padding-bottom: 0.5rem;
            overflow: hidden;
            /* Hide overflow on container */
            box-sizing: border-box;
            /* Ensure padding is included in width */
            z-index: 997 !important;
            /* box-shadow: 0 2px 4px var(--white); */
            transition: padding-left 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            display: flex;
            flex-direction: column;
            gap: 0.25rem;
        }

        .youtube-sidebar.collapsed~.subjects-filter-container {
            padding-left: calc(var(--sidebar-width-collapsed) + 0.75rem);
        }

        .subjects-filter {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            overflow-x: auto;
            overflow-y: hidden;
            padding: 0.5rem 0;
            scrollbar-width: none;
            /* Firefox */
            -ms-overflow-style: none;
            /* IE and Edge */
            scroll-behavior: smooth;
            width: 100%;
        }

        .subjects-filter::-webkit-scrollbar {
            display: none;
            /* Chrome, Safari, Opera */
        }

        .filter-label {
            font-size: 0.875rem;
            font-weight: 600;
            color: var(--gray-700);
            white-space: nowrap;
            flex-shrink: 0;
            display: flex;
            align-items: center;
            padding: 0.5rem;
        }

        .subject-chip {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            padding: 0.5rem 1rem;
            background-color: var(--white);
            border: 2px solid var(--gray-200);
            border-radius: 2rem;
            font-size: 0.875rem;
            font-weight: 500;
            color: var(--gray-700);
            cursor: pointer;
            transition: all 0.2s ease;
            white-space: nowrap;
            flex-shrink: 0;
        }

        .subject-chip:hover {
            border-color: var(--secondary-blue);
            background-color: rgba(38, 119, 184, 0.05);
            color: var(--secondary-blue);
        }

        .subject-chip.active {
            background: rgba(38, 119, 184, 0.05);
            border-color: var(--secondary-blue);
            color: var(--secondary-blue);
            box-shadow: 0 4px 12px rgba(38, 119, 184, 0.2);
        }

        .subject-chip.active:hover {
            background-color: rgba(38, 119, 184, 0.05);
            border-color: var(--secondary-blue-hover);
        }

        .custom-dropdown.open .dropdown-menu {
            opacity: 1;
            visibility: visible;
            transform: translateY(0);
            z-index: 1100;
            /* Ensure dropdown is above other content */
        }

        .custom-dropdown.open .dropdown-chevron {
            transform: rotate(180deg);
        }

        .dropdown-section {
            padding: 0.5rem 0;
            border-bottom: 1px solid var(--gray-100);
        }

        .dropdown-section:last-child {
            border-bottom: none;
        }

        .section-header {
            padding: 0.5rem 1rem;
            font-size: 0.75rem;
            font-weight: 600;
            text-transform: uppercase;
            color: var(--gray-500);
            letter-spacing: 0.5px;
        }

        .dropdown-option {
            display: flex;
            align-items: center;
            color: var(--gray-700);
            padding: 0.75rem 1rem;
            cursor: pointer;
            transition: background-color 0.2s ease;
        }

        .dropdown-option:hover {
            background-color: var(--gray-50);
        }

        .subject-icon {
            width: 18px;
            height: 18px;
            margin-right: 0.75rem;
            color: var(--gray-600);
        }

        .filter-button {
            padding: 0.75rem 1.5rem;
            border: none;
            border-radius: 0.5rem;
            font-size: 0.875rem;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.2s ease;
        }

        .filter-button.question {
            border: 2px solid var(--secondary-blue);
            background-color: var(--white);
            color: var(--grey-600);
        }

        .filter-button.question:hover {
            background-color: rgba(38, 119, 184, 0.1);
            color: var(--secondary-blue);
        }

        .filter-button.quiz {
            border: 2px solid var(--primary-red);
            color: var(--grey-600);
            text-decoration: none;
        }

        .filter-button.quiz:hover {
            background-color: rgba(225, 30, 45, 0.1);
            color: var(--primary-red);
        }

        .filter-button:hover {
            opacity: 0.9;
        }

        .level-container {
            /* Left on desktop */
        }

        .search-container {
            flex: 1;
            min-width: 200px;
        }

        .current-level-display {
            display: inline-flex;
            align-items: center;
            gap: 1.25rem;
            margin-left: 0.5rem;
            overflow-x: auto;
            scrollbar-width: none;
            -ms-overflow-style: none;
            padding: 2px 4px;
        }

        .current-level-display::-webkit-scrollbar {
            display: none;
        }

        .grade-tab {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 0.5rem;
            padding: 0.5rem 1rem;
            background: var(--bg-main);
            border: 2px solid var(--gray-200);
            border-radius: 2rem;
            font-size: 0.875rem;
            font-weight: 600;
            color: var(--gray-700);
            text-decoration: none;
            white-space: nowrap;
            transition: all 0.2s ease;
            height: 40px;
            box-sizing: border-box;
        }

        .grade-tab:hover:not(.locked) {
            border-color: var(--secondary-blue);
            color: var(--secondary-blue);
            background: rgba(38, 119, 184, 0.05);
        }

        .grade-tab.active {
            background: rgba(38, 119, 184, 0.05);
            border-color: var(--secondary-blue);
            color: var(--secondary-blue);
            box-shadow: 0 4px 12px rgba(38, 119, 184, 0.2);
        }

        .grade-tab.locked {
            opacity: 0.6;
            background-color: var(--gray-50);
            cursor: not-allowed;
            pointer-events: none;
        }

        .grade-tab i {
            font-size: 0.75rem;
        }

        .grade-tab.locked i {
            color: var(--gray-400);
        }

        /* Responsive grade name handling */
        .grade-full-name {
            display: inline;
        }

        .grade-short-name {
            display: none;
        }

        /* Right on desktop */

        .level-indicator {
            display: inline-flex;
            align-items: center;
            padding: 0.5rem 1rem;
            background-color: var(--secondary-blue);
            color: var(--white);
            border-radius: 2rem;
            font-size: 0.875rem;
            font-weight: 500;
            cursor: default;
            transition: all 0.2s ease;
            border: none;
            white-space: nowrap;
            text-decoration: none;
        }



        .level-modal {
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background-color: rgba(0, 0, 0, 0.5);
            display: flex;
            align-items: center;
            justify-content: center;
            z-index: 1000;
            opacity: 0;
            visibility: hidden;
            transition: all 0.3s ease;
            pointer-events: none;
        }

        #level-modal-toggle:checked~.level-modal {
            opacity: 1;
            visibility: visible;
        }

        .modal-overlay {
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
        }

        .level-modal .modal-overlay {
            position: absolute;
            inset: 0;
            background: rgba(0, 0, 0, 0.4);
        }

        .modal-content {
            position: relative;
            background: var(--white);
            border-radius: 0.5rem;
            padding: 1.5rem;
            max-width: 300px;
            width: 90%;
            box-shadow: var(--shadow-xl);
        }

        .level-modal .modal-content {
            pointer-events: auto;
        }

        .modal-content h3 {
            margin: 0 0 1rem 0;
            font-size: 1.125rem;
            color: var(--gray-900);
        }

        .level-option {
            display: block;
            padding: 0.75rem 1rem;
            color: var(--gray-700);
            text-decoration: none;
            border-radius: 0.375rem;
            transition: background-color 0.2s ease;
        }

        .level-option:hover {
            background-color: var(--gray-50);
        }

        .level-option+.level-option {
            margin-top: 0.5rem;
        }

        /* Hero Section */
        .hero-section {
            position: relative;
            height: clamp(180px, 22vh, 280px);
            /* Responsive height instead of fixed 300px */
            min-height: 180px;
            overflow: hidden;
            width: 100%;
            max-width: 100%;
            box-sizing: border-box;
        }

        .hero-background {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
        }

        .hero-background video {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .hero-overlay {
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: linear-gradient(135deg, rgba(0, 0, 0, 0.6), rgba(0, 0, 0, 0.3));
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 0 2rem;
        }

        .hero-content h1 {
            font-size: 3rem;
            font-weight: 400;
            color: var(--white);
            line-height: 1.2;
        }

        [data-theme="dark"] .hero-content h1,
        [data-theme="dark"] .hero-content p {
            color: var(--gray-900);
        }

        .hero-content p {
            font-size: 1.5rem;
            color: var(--white);
            margin-top: 0.5rem;
            opacity: 0.9;
        }

        /* Content Section */
        .content-section {
            flex: 1;
            min-height: 50vh;
            /* Replaced rigid calc */
            padding: 2rem 1rem 3rem;
            width: 100%;
            max-width: 100%;
            box-sizing: border-box;
        }

        .content-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
            gap: 2rem 1rem;
            min-height: 400px;
            padding-bottom: 2rem;
            align-items: start;
        }

        .lesson-card {
            display: flex;
            flex-direction: column;
            background-color: var(--white);
            border-radius: 0.75rem;
            overflow: hidden;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.1);
            transition: all 0.2s ease;
            cursor: pointer;
            transition: transform 0.3s ease, box-shadow 0.3s ease;
        }

        .lesson-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 8px 25px rgba(0, 0, 0, 0.15);
        }

        .lesson-thumbnail {
            position: relative;
            aspect-ratio: 16/9;
            overflow: hidden;
            flex: 1;
        }

        .lesson-video {
            width: 100%;
            height: 100%;
            object-fit: cover;
            transition: opacity 0.3s ease;
            pointer-events: none;
        }

        .lesson-iframe {
            width: 100%;
            height: 100%;
            border: none;
            position: absolute;
            top: 0;
            left: 0;
            z-index: 1;
            pointer-events: none;
        }

        .lesson-fallback-image {
            width: 100%;
            height: 100%;
            object-fit: cover;
            position: absolute;
            top: 0;
            left: 0;
        }

        .video-preview {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            z-index: 2;
            pointer-events: none !important;
            /* CRITICAL: Allow clicks to pass through to the card */
        }

        .csp-facade-player {
            width: 100% !important;
            height: 100% !important;
            border: none !important;
            position: absolute;
            top: 0;
            left: 0;
            pointer-events: none !important;
            /* CRITICAL: Prevent iframe from stealing clicks */
        }

        .video-thumb {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .lesson-duration {
            position: absolute;
            bottom: 0.5rem;
            right: 0.5rem;
            background-color: var(--bg-main);
            color: var(--text-main);
            padding: 0.25rem 0.5rem;
            border-radius: 0.25rem;
            font-size: 0.75rem;
            font-weight: 500;
        }

        .play-overlay {
            position: absolute;
            inset: 0;
            display: flex;
            align-items: center;
            justify-content: center;
            background-color: rgba(0, 0, 0, 0.3);
            opacity: 1;
            transition: opacity 0.3s ease;
            pointer-events: none;
        }

        .lesson-card.playing .play-overlay,
        .lesson-card.playing .video-thumb,
        .lesson-card.playing .lesson-fallback-image {
            opacity: 0;
        }

        .lesson-card:not(.playing):hover .play-overlay {
            opacity: 1;
            background-color: rgba(0, 0, 0, 0.5);
        }

        .play-button {
            width: 60px;
            height: 60px;
            background-color: var(--white);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--primary-red);
            transition: all 0.3s ease;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.2);
        }

        .lesson-card:hover .play-button {
            background-color: var(--primary-red);
            color: var(--white);
            transform: scale(1.1);
        }

        /* Update the lesson card hover effect to show level badge more prominently */
        .lesson-card:hover .lesson-level-badge {
            background-color: var(--primary-red);
            transform: scale(1.05);
            transition: all 0.2s ease;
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
        }

        .video-loading {
            position: absolute;
            inset: 0;
            display: flex;
            align-items: center;
            justify-content: center;
            background-color: rgba(0, 0, 0, 0.7);
        }

        .loading-spinner {
            width: 40px;
            height: 40px;
            border: 3px solid rgba(255, 255, 255, 0.3);
            border-top: 3px solid var(--white);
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

        .lesson-card.video-error .lesson-video {
            display: none;
        }

        .lesson-card.video-error .lesson-fallback-image {
            display: block;
        }

        .lesson-info {
            flex: 1;
            padding: 1rem;
            display: flex;
            flex-direction: column;
            justify-content: space-evenly;
        }

        .lesson-title {
            font-size: 1.125rem;
            font-weight: 600;
            color: var(--gray-900);
            margin-bottom: 0.5rem;
            line-height: 1.4;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .lesson-meta {
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            align-items: baseline;
            color: var(--gray-500);
            font-size: 0.875rem;
        }

        .lesson-subject {
            color: var(--secondary-blue);
            font-weight: 500;
        }

        /* Course-specific styles */
        .course-description {
            font-size: 0.875rem;
            color: var(--gray-600);
            margin: 0.5rem 0;
            line-height: 1.4;
        }

        .course-lessons-count {
            font-size: 0.75rem;
            color: var(--secondary-blue);
            font-weight: 500;
            margin: 0.25rem 0;
        }

        .lesson-actions {
            display: flex;
            justify-content: flex-end;
            margin-top: auto;
            padding-top: 0.1rem;
            position: relative;
            z-index: 100;
            /* Ensure actions are on top of previews */
        }

        .action-icons-group {
            display: flex;
            gap: 0.5rem;
            align-items: center;
            width: 100%;
            justify-content: space-between;
        }

        .quiz-primary-btn {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            padding: 0.5rem 1rem;
            background-color: var(--white);
            color: var(--gray-700);
            border-radius: 9999px;
            font-size: 0.75rem;
            font-weight: 600;
            text-decoration: none;
            transition: all 0.2s cubic-bezier(0.4, 0, 0.2, 1);
            border: 1px solid var(--gray-200);
            white-space: nowrap;
        }

        .quiz-primary-btn:hover {
            background-color: white;
            color: var(--secondary-blue);
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(30, 64, 175, 0.15);
        }

        .quiz-primary-btn svg {
            transition: transform 0.2s;
        }

        .quiz-primary-btn:hover svg {
            transform: scale(1.1);
        }

        .success-message {
            position: fixed;
            top: 2rem;
            right: 2rem;
            display: flex;
            align-items: center;
            gap: 0.75rem;
            padding: 1rem 1.5rem;
            background-color: #10b981;
            color: white;
            border-radius: 0.75rem;
            font-size: 0.875rem;
            font-weight: 600;
            box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.1);
            z-index: 9999;
            animation: slideInRight 0.3s cubic-bezier(0.16, 1, 0.3, 1);
        }

        @keyframes slideInRight {
            from {
                transform: translateX(100%);
                opacity: 0;
            }

            to {
                transform: translateX(0);
                opacity: 1;
            }
        }

        .loading-spinner {
            width: 1.25rem;
            height: 1.25rem;
            border: 2px solid rgba(255, 255, 255, 0.3);
            border-top-color: white;
            border-radius: 50%;
            animation: spin 0.8s linear infinite;
        }

        @keyframes spin {
            to {
                transform: rotate(360deg);
            }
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

        .action-icon-btn.quiz-btn:hover {
            background-color: #dbeafe;
            color: var(--secondary-blue);
            border-color: #3b82f6;
        }

        .action-icon-btn svg {
            transition: transform 0.2s ease;
        }

        .action-icon-btn:active {
            transform: translateY(0) scale(0.95);
        }

        .mobile-search-toggle {
            display: flex;
            /* Shown by default, hidden on desktop */
            background: var(--secondary-blue);
            border: none;
            border-radius: 0.5rem;
            padding: 0.75rem;
            cursor: pointer;
            transition: all 0.2s ease;
            color: var(--white);
        }

        .mobile-search-toggle:hover {
            background-color: var(--secondary-blue-hover);
        }

        /* Shared Responsive Utilities for Tutor Views */
        .tutor-page-container {
            padding: 2rem;
            max-width: 1200px;
            margin: 0 auto;
            width: 100%;
            box-sizing: border-box;
        }

        .tutor-page-container--wide {
            max-width: 1300px;
        }

        .tutor-filter-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 0.75rem;
            width: 100%;
            min-width: 0;
        }

        .tutor-filter-header-title {
            margin: 0;
            font-size: 1.25rem;
            font-weight: 700;
            color: var(--gray-900);
            min-width: 0;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        .tutor-grid-2 {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 1.5rem;
        }

        .tutor-grid-3 {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 1.25rem;
        }

        .tutor-grid-sidebar {
            display: grid;
            grid-template-columns: minmax(0, 2fr) minmax(0, 1fr);
            gap: 1.5rem;
        }

        .tutor-grid-sidebar-left {
            display: grid;
            grid-template-columns: minmax(0, 1fr) minmax(0, 2fr);
            gap: 1.5rem;
        }

        .tutor-tab-strip {
            display: flex;
            gap: 0.75rem;
            margin-bottom: 1.5rem;
            border-bottom: 1px solid var(--border-color);
            padding-bottom: 0.75rem;
            overflow-x: auto;
            -webkit-overflow-scrolling: touch;
            scrollbar-width: none;
        }

        .tutor-tab-strip::-webkit-scrollbar {
            display: none;
        }

        .tutor-tab-strip > * {
            flex-shrink: 0;
            white-space: nowrap;
        }

        .tutor-table-scroll {
            width: 100%;
            overflow-x: auto;
            -webkit-overflow-scrolling: touch;
        }

        @media (max-width: 1024px) {
            .tutor-grid-3 {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }

            .tutor-grid-sidebar,
            .tutor-grid-sidebar-left {
                grid-template-columns: minmax(0, 1fr);
            }
        }

        /* Mobile Layout Reset - Fix left gap issue */
        @media (max-width: 768px) {

            * {
                -webkit-tap-highlight-color: transparent;
            }

            body {
                width: 100%;
                max-width: 100vw;
                overflow-x: hidden;
                margin: 0;
                padding: 0;
                font-family: system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
                background-color: var(--white);
                font-size: 16px;
                /* Prevents iOS zoom on input focus */
                line-height: 1.5;
                -webkit-font-smoothing: antialiased;
                -moz-osx-font-smoothing: grayscale;
                /* Enable smooth scrolling */
                scroll-behavior: smooth;

            }

            button:not(.tutor-compact-btn),
            input:not([type="checkbox"]):not([type="radio"]):not([type="range"]),
            select {
                min-height: 44px;
                /* Apple's recommended touch target */
            }

            .tutor-compact-btn {
                min-height: 28px !important;
                min-width: 28px !important;
            }

            input[type="checkbox"],
            input[type="radio"] {
                min-width: 18px;
                min-height: 18px;
            }

            /* Prevent iOS Safari automatic zoom when focusing form controls */
            input:not([type="checkbox"]):not([type="radio"]):not([type="range"]):not([type="file"]),
            select,
            textarea {
                font-size: 16px !important;
            }

            .top-header {
                padding-left: 0.5rem !important;
                padding-right: 0.5rem !important;
                width: 100vw !important;
                box-sizing: border-box !important;
            }

            .main-content {
                width: 100vw !important;
                max-width: 100vw !important;
                margin-left: 0 !important;
                padding-bottom: calc(1.5rem + var(--safe-area-inset-bottom)) !important;
                height: calc(100dvh - ({{ $mainContentTopOffset }} + var(--safe-area-inset-top))) !important;
            }

            .filter-bar {
                left: 0 !important;
                width: 100vw !important;
                justify-content: flex-start !important;
                flex-wrap: nowrap !important;
                height: 56px !important;
                padding: 0 0.75rem !important;
                gap: 0.5rem !important;
                overflow: hidden !important;
                background-color: var(--white) !important;
                backdrop-filter: none !important;
                -webkit-backdrop-filter: none !important;
                top: calc(60px + var(--safe-area-inset-top)) !important;
            }

            .tutor-page-container {
                padding: 1rem;
            }

            .tutor-filter-header-title {
                font-size: 1rem !important;
            }

            .tutor-filter-header > a,
            .tutor-filter-header > button,
            .tutor-filter-header > span,
            .tutor-filter-badge {
                flex-shrink: 0;
                white-space: nowrap;
                min-height: 36px;
                font-size: 0.8rem !important;
                padding: 0.35rem 0.75rem !important;
            }

            .tutor-grid-2,
            .tutor-grid-3,
            .tutor-grid-sidebar,
            .tutor-grid-sidebar-left {
                grid-template-columns: minmax(0, 1fr);
                gap: 1rem;
            }

            .current-level-display {
                flex: 1 !important;
                min-width: 0 !important;
                overflow-x: auto !important;
                white-space: nowrap !important;
                display: flex !important;
                align-items: center !important;
                gap: 0.5rem !important;
                padding: 0 !important;
                height: 100% !important;
                -webkit-overflow-scrolling: touch;
            }

            .current-level-display::-webkit-scrollbar {
                display: none;
            }

            .grade-tab {
                padding: 0.5rem 0.75rem;
                /* Smaller padding for mobile */
            }

            .grade-full-name {
                display: none;
            }

            .grade-short-name {
                display: inline;
                font-weight: 600;
            }


            .subjects-filter-container {
                left: 0 !important;
                width: 100vw !important;
                padding: 0.5rem 0 !important;
                height: auto !important;
                display: flex !important;
                flex-direction: column !important;
                align-items: flex-start !important;
                top: calc({{ $subjectsFilterTopOffset }} + var(--safe-area-inset-top)) !important;
                z-index: 997 !important;
                gap: 0 !important;
                background-color: var(--white);
            }

            .subjects-filter {
                display: flex !important;
                flex-wrap: nowrap !important;
                align-items: center !important;
                gap: 0.75rem !important;
                overflow-x: auto !important;
                padding: 0.5rem 1rem !important;
                width: 100% !important;
                height: auto !important;
                -webkit-overflow-scrolling: touch;
                scrollbar-width: none;
                -ms-overflow-style: none;
            }

            .subjects-filter::-webkit-scrollbar {
                display: none;
            }

            .subject-chip {
                flex-shrink: 0 !important;
                padding: 0.5rem 1.25rem !important;
                font-size: 0.875rem !important;
                white-space: nowrap !important;
            }

            .youtube-sidebar {
                width: min(260px, 78vw) !important;
                /* Adjusted drawer width on mobile */
                transform: translateX(-100%);
                transition: transform 0.3s ease, width 0.3s ease;
            }

            .youtube-sidebar.mobile-open {
                transform: translateX(0);
            }

            /* Larger scrollbar on mobile for better touch */
            .sidebar-content::-webkit-scrollbar {
                width: 6px;
            }

            /* Ensure mobile sidebar does not overflow viewport */
            .sidebar-content {
                padding-bottom: env(safe-area-inset-bottom, 1rem);
                /* Account for mobile notches */
            }
        }

        @media (max-height: 600px) {
            .sidebar-content {
                padding: 0.5rem 0;
            }

            .sidebar-menu-item {
                padding: 0.5rem 1.25rem;
                min-height: 40px;
            }

            .youtube-sidebar.collapsed .sidebar-menu-item {
                padding: 0.625rem;
            }

            .sidebar-section {
                margin-bottom: 0.5rem;
            }

            .sidebar-section-title {
                padding: 0.375rem 1.5rem;
                margin-bottom: 0.25rem;
                font-size: 0.6875rem;
            }

            .sidebar-menu-icon {
                width: 18px;
                height: 18px;
            }

            /* Minimal spacing on short screens */
            .sidebar-section:nth-last-of-type(2)::after {
                min-height: 0.5rem;
                max-height: 1.5rem;
            }

            .sidebar-section:last-of-type {
                padding-top: 0.5rem;
            }
        }

        /* Ultra-small screens (foldable phones, small heights) */
        @media (max-height: 500px) {
            .sidebar-menu-item {
                padding: 0.375rem 1rem;
                min-height: 36px;
                /* Minimum touch target */
            }

            .sidebar-menu-icon {
                width: 18px;
                height: 18px;
            }

            .sidebar-menu-text {
                font-size: 0.8125rem;
            }

            .sidebar-section-title {
                font-size: 0.6875rem;
                padding: 0.25rem 1.25rem;
            }

            /* Remove spacer on ultra-short screens */
            .sidebar-section:nth-last-of-type(2)::after {
                display: none;
            }

            .sidebar-section:last-of-type {
                border-top: none;
                padding-top: 0.25rem;
            }
        }

        /* Responsive Design */
        @media (max-width: 768px) {

            /* Mobile design logic consolidated from previous redundant blocks */
            .level-container {
                display: flex;
                flex-shrink: 0;
            }

            .current-level-label {
                display: none;
            }

            .mobile-search-toggle {
                display: flex;
                flex-shrink: 0;
            }

            .quiz-container {
                flex-shrink: 0;
            }

            .search-container {
                display: none;
            }

            #filterBar.search-active .search-container {
                display: flex;
                position: absolute;
                inset: 0;
                z-index: 10;
                background: var(--white);
                padding: 0.5rem 0.75rem;
                align-items: center;
            }

            #filterBar.search-active .search-box {
                background: var(--gray-100);
                border-radius: 0.5rem;
                width: 100%;
                display: flex;
            }

            #filterBar.search-active .level-container,
            #filterBar.search-active .current-level-display,
            #filterBar.search-active .mobile-search-toggle,
            #filterBar.search-active .quiz-container {
                display: none;
            }

            .search-close {
                display: none;
            }

            .main-container {
                flex-direction: column;
                overflow-y: auto;
                overflow-x: hidden;
                width: 100vw;
            }

            .youtube-sidebar {
                height: 100vh;
                height: 100dvh;
                /* Dynamic viewport height for mobile browsers */
                transform: translateX(-100%);
                transition: transform 0.3s ease, width 0.3s ease;
                width: min(260px, 78vw) !important;
                padding-top: calc(60px + var(--safe-area-inset-top)) !important;
            }

            .youtube-sidebar.mobile-open {
                transform: translateX(0);
            }

            .main-content {
                margin-left: 0 !important;
                width: 100vw !important;
                max-width: 100vw !important;
                background-color: var(--white) !important;
            }

            .youtube-sidebar.collapsed~.main-content {
                margin-left: 0;
                width: 100vw;
                max-width: 100vw;
            }

            /* Show mobile header */
            .mobile-header {
                display: flex;
                padding: 10px 15px;
            }

            /* Fixed heights for mobile compatibility */
            .content-section {
                min-height: calc(100vh - 124px);
                padding: 1rem 0.75rem 2rem;
            }

            /* Ensure sidebar toggle is visible and tappable on mobile */
            .sidebar-toggle-btn {
                display: flex !important;
                min-width: 44px;
                min-height: 44px;
                padding: 10px;
                z-index: 2002;
                position: relative;
                touch-action: manipulation;
                -webkit-tap-highlight-color: transparent;
            }

            .hamburger-icon {
                width: 24px;
                height: 24px;
            }

            .sidebar-logo {
                justify-content: center;
            }

            /* Search box initially hidden on mobile */

            .content-section {
                min-height: calc(100vh - 60px - 120px -
                        152px
                    );
                padding: 1rem 0.75rem 2rem;
            }

            /* Adjust hero section for mobile */
            /* Removed fixed 200px hero height override, clamp() handles this responsively */

            .hero-content h1 {
                font-size: 24px;
                margin-bottom: 8px;
            }

            .hero-content p {
                font-size: 16px;
                margin-bottom: 16px;
            }

            .content-section {
                min-height: calc(100vh - 172px - 200px);
                padding: 1rem 0.75rem 2rem;
            }

            .content-grid {
                grid-template-columns: 1fr;
                gap: 20px;
                padding-bottom: 1.5rem;
            }

            /* Mobile overlay - Now outside main-container */
            .sidebar-overlay {
                position: fixed;
                top: 0;
                left: 0;
                right: 0;
                bottom: 0;
                background-color: rgba(0, 0, 0, 0.6);
                z-index: 1999;
                /* BELOW sidebar (2000) but ABOVE content */
                opacity: 0;
                visibility: hidden;
                transition: all 0.3s ease;
                pointer-events: none;
                touch-action: none;
            }

            /* Ensure header stays above overlay so hamburger can close sidebar */
            .top-header {
                z-index: 2001 !important;
            }

            /* Ensure sidebar sections are well-spaced on mobile */
            .sidebar-section {
                margin-bottom: 0.75rem;
            }

            .sidebar-section:nth-last-of-type(2)::after {
                max-height: 2.5rem;
            }

            .sidebar-overlay.active {
                opacity: 1;
                visibility: visible;
                pointer-events: auto;
            }

            /* Prevent body scrolling when sidebar is open */
            body.sidebar-open {
                overflow: hidden;
            }

            .sidebar-logo img {
                height: 28px;
            }

            .custom-dropdown {
                min-width: calc(50% - 0.25rem);
            }

            /* Buttons row */
            .filter-buttons {
                display: flex;
                gap: 12px;
                width: 100%;
            }

            .filter-button {
                min-width: calc(50% - 6px);
                /* Two columns with gap */
                text-align: center;
                padding: 0.75rem;
                font-size: 0.8rem;
            }

            /* Make all filter elements flexible */
            .search-box,
            .custom-dropdown,
            .filter-button {
                flex: 1 1 auto;
                min-width: calc(50% - 6px);
                /* Two columns with gap */
            }

            .hero-overlay {
                padding: 0 20px;
                flex-direction: column;
                justify-content: center;
                text-align: center;
            }

            .lesson-card {
                border-radius: 12px;
                overflow: hidden;
                box-shadow: 0 2px 8px rgba(0, 0, 0, 0.08);
            }
        }

        /* CRITICAL FIX: On mobile, overlay should NOT cover sidebar area */
        @media (max-width: 768px) {
            .sidebar-overlay {
                left: var(--sidebar-width-expanded);
                /* 280px - don't block sidebar */
            }
        }

        /* Hide overlay on desktop */
        @media (min-width: 1024px) {
            .sidebar-overlay {
                display: none !important;
            }
        }

        @media (min-width: 640px) {

            /* Two column layout for small tablets */
            .content-grid {
                grid-template-columns: repeat(2, 1fr);
            }

            .dropdowns-row .custom-dropdown {
                flex: 1 1 calc(33.333% - 0.5rem);
            }
        }

        @media (min-width: 768px) {

            /* Show desktop layout on tablets and above */
            .filter-bar {
                gap: 0.75rem;
                /* padding: 0.75rem; */
                overflow-x: visible;
            }

            .mobile-search-toggle {
                display: none;
            }

            .level-container {
                display: flex;
            }

            .search-container {
                display: flex;
            }

            .search-box {
                position: relative;
                visibility: visible;
                transform: none;
                padding: 0;
                box-shadow: none;
            }

            .dropdowns-row {
                flex-wrap: nowrap;
            }

            .dropdowns-row .custom-dropdown {
                flex: 0 0 auto;
                min-width: 120px;
            }

            .content-grid {
                grid-template-columns: repeat(2, 1fr);
            }

            .notification-dropdown-menu {
                right: 0;
                width: 380px;
            }
        }

        @media (min-width: 1024px) {
            .content-grid {
                grid-template-columns: repeat(3, 1fr);
                gap: 2rem 1rem;
            }
        }

        @media (min-width: 1280px) {

            /* Three column layout for large screens to prioritize thumbnail visibility */
            .content-grid {
                grid-template-columns: repeat(3, 1fr);
                gap: 2rem 1rem;
            }
        }

        @media (min-width: 1400px) and (min-height: 800px) {
            .sidebar-content {
                padding: 1.5rem 0;
            }

            .sidebar-menu-item {
                padding: 0.875rem 2rem;
            }

            .sidebar-menu-text {
                font-size: 0.9375rem;
            }
        }

        /* Mobile Header */
        .mobile-header {
            display: none;
            position: sticky;
            top: 0;
            z-index: 1000;
            background: var(--white);
            padding: 12px 16px;
            border-bottom: 1px solid var(--gray-200);
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.05);
            color: var(--gray-900);
            /* Ensure text color contrast */
        }

        .mobile-header-left {
            display: flex;
            align-items: center;
            gap: 16px;
        }

        .mobile-header-right {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .mobile-header-content {
            gap: 10px;
        }

        .mobile-hamburger {
            background: none;
            border: none;
            cursor: pointer;
            padding: 8px;
            border-radius: 0.5rem;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: background-color 0.2s;
        }

        .mobile-hamburger:hover {
            background-color: var(--gray-100);
        }

        /* Mobile hamburger styling */
        .mobile-hamburger svg {
            stroke: var(--gray-700);
            width: 24px;
            height: 24px;
        }

        .mobile-logo {
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }

        .mobile-logo img {
            height: 24px;
        }

        .mobile-logo .sidebar-brand {
            font-size: 18px;
            font-weight: 700;
            color: var(--primary-red);
        }

        /* Adjust user avatar for mobile */
        .user-avatar {
            width: 32px;
            height: 32px;
            font-size: 0.75rem;
        }

        /* Notification icon sizing for mobile */
        .notification-btn {
            padding: 0.5rem;
        }

        /* Better tap targets for mobile */
        .sidebar-menu-item,
        .dropdown-option,
        .filter-button {
            cursor: pointer;
            -webkit-tap-highlight-color: transparent;
        }

        @media (min-height: 700px) and (max-height: 900px) {
            .sidebar-content {
                padding: 0.75rem 0;
            }

            .sidebar-section {
                margin-bottom: 0.5rem;
            }

            .sidebar-section-title {
                padding: 0.375rem 1.5rem;
                margin-bottom: 0.375rem;
                font-size: 0.7rem;
            }

            .sidebar-menu-item {
                padding: 0.625rem 1.5rem;
            }

            /* Reduce max spacing between sections */
            .sidebar-section:nth-last-of-type(2)::after {
                max-height: 2rem;
            }
        }

        /* Tall screens - allow more breathing room */
        @media (min-height: 900px) {
            .sidebar-section {
                margin-bottom: 1rem;
            }

            .sidebar-section-title {
                padding: 0.5rem 1.5rem;
                margin-bottom: 0.5rem;
            }

            .sidebar-menu-item {
                padding: 0.875rem 1.5rem;
            }

            /* Allow slightly more space on tall screens */
            .sidebar-section:nth-last-of-type(2)::after {
                max-height: 4rem;
            }
        }

        /* Fix for Safari mobile to prevent overscroll */
        .sidebar-content {
            -webkit-overflow-scrolling: touch;
        }
    </style>
    <!-- Theme Selection Script (Before Body to prevent FOUC) -->
    <script nonce="{{ request()->attributes->get('csp_nonce') }}">
        (function () {
            try {
                var theme = localStorage.getItem('theme');
                if (theme === 'dark' || (!theme && window.matchMedia('(prefers-color-scheme: dark)').matches)) {
                    document.documentElement.setAttribute('data-theme', 'dark');
                } else {
                    document.documentElement.setAttribute('data-theme', 'light');
                }
            } catch (e) { }
        })();
    </script>
</head>

<body>
<!-- Sidebar Overlay for Mobile -->
<div class="sidebar-overlay" id="sidebarOverlay"></div>

<div class="main-container">
    @yield('sidebar')
    @include('components.dashboard-header')

    @if($hasFilterBar)
    <!-- Search/Filter Bar -->
    <div class="filter-bar" id="filterBar">
        @yield('filter-bar')
    </div>
    @endif

    @if($hasSubjectsFilter)
    <div class="subjects-filter-container">
        @yield('subjects-filter')
    </div>
    @endif

    <!-- Main Content -->
    <main class="main-content">
        @yield('content')
    </main>
</div>
@stack('modals')
<script nonce="{{ request()->attributes->get('csp_nonce') }}">
        

        document.addEventListener('DOMContentLoaded', function () {
            // Initialize all functionality
            initializeMobileUI();
            initializeSidebar();
            initializeDropdowns();
            initializeSubjectFilter();
        });

        // Add this new function to prevent scrolling on body when sidebar is open
        function preventBodyScroll() {
            const youtubeSidebar = document.getElementById('youtubeSidebar');
            const sidebarOverlay = document.getElementById('sidebarOverlay');

            // Disable body scroll when mobile sidebar is open
            if (youtubeSidebar && sidebarOverlay) {
                youtubeSidebar.addEventListener('mouseenter', function () {
                    if (window.innerWidth <= 768 && this.classList.contains('mobile-open')) {
                        document.body.style.overflow = 'hidden';
                    }
                });

                youtubeSidebar.addEventListener('mouseleave', function () {
                    document.body.style.overflow = '';
                });

                sidebarOverlay.addEventListener('click', function () {
                    document.body.style.overflow = '';
                });
            }
        }

        // Call the new function
        preventBodyScroll();


        // Infinite Scroll Implementation
        let currentPage = 1;
        let isLoading = false;
        let hasMore = {{ ($totalLessons ?? 0) > count($lessons ?? []) ? 'true' : 'false' }};

        function initializeInfiniteScroll() {
            const sentinel = document.getElementById('scroll-sentinel');
            const loader = document.getElementById('infinite-loader');

            if (!sentinel) return;

            const observer = new IntersectionObserver((entries) => {
                if (entries[0].isIntersecting && hasMore && !isLoading && !isSearching) {
                    loadMoreLessons();
                }
            }, {
                rootMargin: '200px'
            });

            observer.observe(sentinel);
        }

        function loadMoreLessons() {
            if (isLoading || !hasMore) return;

            isLoading = true;
            currentPage++;

            const loader = document.getElementById('infinite-loader');
            if (loader) loader.style.display = 'block';

            // Get current filters
            const activeGrade = document.querySelector('.grade-tab.active');
            const gradeTitle = activeGrade ? activeGrade.querySelector('.grade-full-name').textContent.trim() : null;

            const activeSubjectChip = document.querySelector('.subject-chip.active');
            const subjectSlug = activeSubjectChip ? activeSubjectChip.getAttribute('data-subject') : 'all';

            const url = new URL('{{ route('dashboard.load-more-lessons') }}', window.location.origin);
            url.searchParams.append('page', currentPage);
            if (gradeTitle) url.searchParams.append('grade', gradeTitle);
            if (subjectSlug !== 'all') url.searchParams.append('subject', subjectSlug);

            fetch(url)
                .then(response => response.json())
                .then(data => {
                    if (data.html) {
                        const contentGrid = document.querySelector('.content-grid');
                        // Use insertAdjacentHTML instead of innerHTML += to preserve existing event listeners/elements
                        contentGrid.insertAdjacentHTML('beforeend', data.html);

                        // If we are currently filtering client-side, we need to hide the new elements that don't match
                        if (subjectSlug !== 'all') {
                            const newElements = contentGrid.querySelectorAll('.content-grid > *:nth-last-child(-n+' + data.count + ')');
                            newElements.forEach(el => {
                                if (el.getAttribute('data-subject') !== subjectSlug) {
                                    el.style.display = 'none';
                                }
                            });
                        }
                    }

                    hasMore = data.hasMore;
                    if (!hasMore) {
                        const loader = document.getElementById('infinite-loader');
                        if (loader) loader.style.display = 'none';
                        // Also hide the sentinel container itself
                        const sentinel = document.getElementById('scroll-sentinel');
                        if (sentinel) sentinel.style.display = 'none';
                    }

                    isLoading = false;
                })
                .catch(error => {
                    console.error('Error loading more lessons:', error);
                    isLoading = false;
                    currentPage--; // Reset page on error
                });
        }

        // Reset infinite scroll when filters change
        function resetInfiniteScroll() {
            currentPage = 1;
            hasMore = true;
            isLoading = false;
            const loader = document.getElementById('infinite-loader');
            if (loader) loader.style.display = 'block';
        }

        // Add event listeners to subject chips to reset infinite scroll
        document.querySelectorAll('.subject-chip').forEach(chip => {
            chip.addEventListener('click', () => {
                // If we want to truly re-fetch filtered results for infinite scroll, 
                // we'd clear the grid and reset page. 
                // But for now, we'll keep the client-side hide logic for already loaded items.
                // However, 'loadMoreLessons' handles the subject parameter so it works correctly for new items.
            });
        });
        function initializeMobileUI() {
            const mobileSearchToggle = document.getElementById('mobileSearchToggle');
            const mobileSearchBox = document.getElementById('mobileSearchBox');
            const searchInput = mobileSearchBox ? mobileSearchBox.querySelector('.search-input') : null;
            const searchClose = document.getElementById('searchClose');
            const filterBar = document.getElementById('filterBar');

            if (mobileSearchToggle && filterBar && searchInput) {
                mobileSearchToggle.addEventListener('click', function () {
                    filterBar.classList.add('search-active');
                    setTimeout(() => {
                        searchInput.focus();
                    }, 100);
                });
            }

            if (searchClose && searchInput && filterBar) {
                // Initial state check
                searchClose.style.display = searchInput.value ? 'flex' : 'none';

                // Listen for typing
                searchInput.addEventListener('input', function () {
                    searchClose.style.display = searchInput.value ? 'flex' : 'none';
                });

                searchClose.addEventListener('click', function () {
                    if (searchInput.value) {
                        // Clear input if it has content
                        searchInput.value = '';
                        searchClose.style.display = 'none'; // Hide button after clearing
                        searchInput.focus();
                    } else {
                        // Close search if input is empty
                        filterBar.classList.remove('search-active');
                    }
                });
            }

            // Optional: Enter key to close search
            if (searchInput && filterBar) {
                searchInput.addEventListener('keydown', function (e) {
                    if (e.key === 'Enter') {
                        // Close search on Enter
                        filterBar.classList.remove('search-active');
                    }
                });
            }

            // Close search when pressing Escape
            document.addEventListener('keydown', function (e) {
                if (e.key === 'Escape' && filterBar && filterBar.classList.contains('search-active')) {
                    if (searchInput && searchInput.value) {
                        searchInput.value = '';
                        searchInput.focus();
                    } else {
                        filterBar.classList.remove('search-active');
                    }
                }
            });
        }

        // YouTube-style sidebar functionality
        function initializeSidebar() {
            const sidebarToggle = document.getElementById('sidebarToggle');
            const youtubeSidebar = document.getElementById('youtubeSidebar');
            const sidebarOverlay = document.getElementById('sidebarOverlay');
            const body = document.body;
            const sidebarContent = document.querySelector('.sidebar-content');


            function toggleSidebar(e) {
                if (e) {
                    e.preventDefault();
                    e.stopPropagation();
                }

                if (window.innerWidth <= 768) {
                    // Mobile behavior - overlay only, no layout changes
                    youtubeSidebar.classList.toggle('mobile-open');
                    if (sidebarOverlay) {
                        sidebarOverlay.classList.toggle('active');
                    }
                    body.classList.toggle('sidebar-open');

                    // Reset scroll position when opening sidebar
                    if (youtubeSidebar.classList.contains('mobile-open') && sidebarContent) {
                        sidebarContent.scrollTop = 0;
                    }
                } else {
                    // Desktop behavior - CSS sibling selectors adjust header, filters, and main content
                    youtubeSidebar.classList.toggle('collapsed');

                    if (typeof updateHeaderPosition === 'function') {
                        updateHeaderPosition();
                    }

                    // Reset scroll position when collapsing/expanding
                    if (sidebarContent) {
                        sidebarContent.scrollTop = 0;
                    }
                }
            }
            window.toggleSidebar = toggleSidebar;

            if (sidebarToggle) {
                sidebarToggle.addEventListener('click', toggleSidebar);
            }

            // Close sidebar when clicking overlay
            if (sidebarOverlay) {
                sidebarOverlay.addEventListener('click', function (e) {
                    youtubeSidebar.classList.remove('mobile-open');
                    sidebarOverlay.classList.remove('active');
                    body.classList.remove('sidebar-open');
                });
            }


            // Handle window resize - ensure proper state transitions
            function handleResize() {
                if (window.innerWidth > 768) {
                    // Switching to desktop
                    youtubeSidebar.classList.remove('mobile-open');
                    sidebarOverlay.classList.remove('active');
                    body.classList.remove('sidebar-open');

                    // Reset scroll position
                    if (sidebarContent) {
                        sidebarContent.scrollTop = 0;
                    }
                } else {
                    // Switching to Mobile
                    youtubeSidebar.classList.remove('collapsed');
                    youtubeSidebar.classList.remove('mobile-open');
                    sidebarOverlay.classList.remove('active');
                    body.classList.remove('sidebar-open');
                }

                // Adjust sidebar content height
                if (sidebarContent && window.innerWidth <= 768) {
                    const viewportHeight = window.innerHeight;
                    sidebarContent.style.maxHeight = `${viewportHeight - 64}px`; // Subtract header if exists
                }
            }

            window.addEventListener('resize', handleResize);

            // Initialize adjustment
            handleResize();

            // Keyboard shortcuts
            document.addEventListener('keydown', function (e) {
                if (e.key === 'Escape' && youtubeSidebar.classList.contains('mobile-open')) {
                    youtubeSidebar.classList.remove('mobile-open');
                    sidebarOverlay.classList.remove('active');
                    document.body.style.overflow = '';
                }
            });

            // Prevent body scroll when sidebar is open on mobile
            if (sidebarOverlay) {
                sidebarOverlay.addEventListener('pointermove', function (e) {
                    if (this.classList.contains('active') && e.pointerType === 'touch') {
                        e.preventDefault();
                    }
                });
            }
        }


        // Custom dropdown functionality
        function initializeDropdowns() {
            const dropdownToggles = document.querySelectorAll('.dropdown-toggle');

            dropdownToggles.forEach(toggle => {
                toggle.addEventListener('click', function (e) {
                    e.stopPropagation();
                    const dropdown = this.closest('.custom-dropdown');
                    dropdown.classList.toggle('open');
                });
            });

            // Handle option selection
            document.querySelectorAll('.dropdown-option').forEach(option => {
                option.addEventListener('click', function () {
                    const text = this.querySelector('span') ? this.querySelector('span').textContent : this.textContent;
                    const toggle = this.closest('.custom-dropdown').querySelector('.dropdown-toggle span');
                    toggle.textContent = text;
                    this.closest('.custom-dropdown').classList.remove('open');

                    console.log('Selected option:', text);
                });
            });

            // Close dropdowns when clicking outside
            document.addEventListener('click', function (e) {
                if (!e.target.closest('.custom-dropdown')) {
                    document.querySelectorAll('.custom-dropdown').forEach(dropdown => {
                        dropdown.classList.remove('open');
                    });
                }
            });
        }

        // Subject filter functionality
        function initializeContextFilter() {
            const contextChips = document.querySelectorAll('.context-filter .subject-chip');
            contextChips.forEach(chip => {
                chip.addEventListener('click', function () {
                    const context = this.getAttribute('data-context');
                    const url = new URL(window.location.href);

                    if (context === 'all') {
                        url.searchParams.delete('context');
                    } else {
                        url.searchParams.set('context', context);
                    }

                    // Keep level_group if it exists
                    // url.searchParams.delete('grade'); // Remove specific grade when switching context?

                    // Reset subject filter when context changes
                    url.searchParams.delete('subject');
                    window.location.href = url.toString();
                });
            });
        }

        function initializeSubjectFilter() {
            // Only targets chips with data-subject attribute (Row 2)
            const subjectChips = document.querySelectorAll('.subjects-filter:not(.context-filter) .subject-chip');

            subjectChips.forEach(chip => {
                chip.addEventListener('click', function () {
                    const selectedSubject = this.getAttribute('data-subject');

                    // Update active state
                    subjectChips.forEach(c => c.classList.remove('active'));
                    this.classList.add('active');

                    // Filter lessons - query cards at click time to handle lazy loading
                    const lessonCards = document.querySelectorAll('.lesson-card');
                    lessonCards.forEach(card => {
                        const cardSubject = card.getAttribute('data-subject');

                        if (selectedSubject === 'all' || cardSubject === selectedSubject) {
                            card.style.display = 'block';
                            // Add fade-in animation
                            card.style.opacity = '0';
                            setTimeout(() => {
                                card.style.opacity = '1';
                            }, 100);
                        } else {
                            card.style.display = 'none';
                        }
                    });

                    console.log('Filtered by subject:', selectedSubject);
                });
            });
        }



        // Handle Lesson Card and Icon Clicks (Global Delegation)
        document.addEventListener('click', function (e) {
            const actionIcon = e.target.closest('.action-icon-btn');
            // Support .lesson-card, .video-facade-card, and .related-video-item
            const lessonCard = e.target.closest('.lesson-card') || e.target.closest('.video-facade-card') || e.target.closest('.related-video-item');

            console.log('Global click detected. Target:', e.target);
            if (lessonCard) console.log('Click is inside lesson card:', lessonCard.dataset.title);

            if (actionIcon) {
                console.log('Action icon clicked:', actionIcon.className);
                // Prevent card click bubbling, but only prevent default if not a link
                e.stopPropagation();

                if (actionIcon.classList.contains('save-btn')) {
                    e.preventDefault();
                    const lessonId = actionIcon.dataset.lessonId || actionIcon.dataset.lessonid || actionIcon.dataset.courseId || actionIcon.dataset.courseid;
                    console.log('Extracted ID for saving:', lessonId);
                    if (lessonId) {
                        handleSaveLesson(lessonId, actionIcon);
                    } else {
                        console.error('No ID found on save button:', actionIcon);
                    }
                }
                return;
            }

            if (lessonCard && !e.target.closest('.action-icon-btn')) {
                // Check for restricted access
                if (lessonCard.dataset.accessLevel === 'preview') {
                    console.log('Restricted access detected in global listener');
                    if (window.videoFacadeManager && window.videoFacadeManager.handleRestrictedAccess) {
                        window.videoFacadeManager.handleRestrictedAccess(lessonCard);
                    } else if (window.openUpgradeModal) {
                        const upgradePrompt = lessonCard.dataset.upgradePrompt ? JSON.parse(lessonCard.dataset.upgradePrompt) : null;
                        const planSlug = (upgradePrompt && upgradePrompt.required_plan_slug) ? upgradePrompt.required_plan_slug : 'essential';
                        window.openUpgradeModal(planSlug);
                    } else {
                        window.location.href = '/pricing';
                    }
                    return;
                }

                const lessonId = lessonCard.dataset.lessonId;
                const courseId = lessonCard.dataset.courseId;

                console.log('Navigating to lesson:', lessonId);

                if (lessonId && lessonId !== 'null' && lessonId !== 'undefined') {
                    // Correct build for URL - matching lesson-view patterns
                    let url = `/dashboard/lesson/${lessonId}`;
                    if (courseId && courseId !== 'null' && courseId !== 'undefined') {
                        url += `?course_id=${courseId}`;
                    }
                    window.location.href = url;
                } else {
                    console.log('No valid lessonId found for card click:', lessonCard);
                    const firstLink = lessonCard.querySelector('a');
                    if (firstLink) window.location.href = firstLink.href;
                }
            }
        });

        async function handleSaveLesson(id, btn) {
            console.log('handleSaveLesson triggered for ID:', id);
            const card = btn.closest('.video-facade-card') || btn.closest('.lesson-card') || btn.closest('.related-video-item');
            if (!card) {
                console.error('Could not find parent card for save button');
                return;
            }

            // Check for restricted access
            if (card.dataset.accessLevel === 'preview') {
                console.log('Restricted access detected in save handler');
                const upgradePrompt = card.dataset.upgradePrompt ? JSON.parse(card.dataset.upgradePrompt) : null;
                const planSlug = (upgradePrompt && upgradePrompt.required_plan_slug) ? upgradePrompt.required_plan_slug : 'essential';

                if (window.openUpgradeModal) {
                    window.openUpgradeModal(planSlug);
                } else {
                    alert('Failed to save: please upgrade your current plan to save this lesson.');
                }
                return;
            }

            console.log('Parent card found:', card.className, card.dataset.title);

            const isSaved = btn.dataset.saved === 'true';
            const originalHTML = btn.innerHTML;

            // UI feedback early
            btn.innerHTML = '<div class="loading-spinner"></div>';
            btn.disabled = true;

            const url = isSaved ? `/dashboard/lesson/${id}/unsave` : `/dashboard/lesson/${id}/save`;
            const method = isSaved ? 'DELETE' : 'POST';

            // Gather metadata required by DashboardController.saveLesson
            // Support both data-title and data-lesson-title patterns if they exist
            const lessonData = isSaved ? {} : {
                lesson_title: card.dataset.title || 'Untitled',
                lesson_subject: card.dataset.subject || 'General',
                lesson_instructor: card.dataset.instructor || 'Unknown',
                lesson_year: card.dataset.year || new Date().getFullYear().toString(),
                lesson_duration: card.dataset.duration || '0:00',
                lesson_thumbnail: card.dataset.thumbnail || '',
                lesson_video_url: card.dataset.videoUrl || card.dataset.videourl || '',
                selected_level: card.dataset.selectedLevel || card.dataset.selectedlevel || 'primary-lower'
            };

            console.log('Sending save request to:', url, 'with data:', lessonData);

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
                    btn.innerHTML = originalHTML;
                    btn.disabled = false;
                    return;
                }

                if (data.success) {
                    updateSaveButtonState(btn, data.saved);
                    showSuccessMessage(data.message);
                } else {
                    btn.innerHTML = originalHTML;
                    btn.disabled = false;
                    if (data.message) alert(data.message);
                    console.error('Save failed:', data.message);
                }
            } catch (error) {
                console.error('Save error:', error);
                btn.innerHTML = originalHTML;
                btn.disabled = false;
                alert('Connection error. Please try again.');
            }
        }

        function updateSaveButtonState(btn, isSaved) {
            btn.innerHTML = `
                <svg width="20" height="20" fill="${isSaved ? 'currentColor' : 'none'}" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path d="M5 5a2 2 0 012-2h10a2 2 0 012 2v16l-7-3.5L5 21V5z"/>
                </svg>
            `;
            btn.dataset.saved = isSaved ? 'true' : 'false';
            btn.style.color = isSaved ? 'var(--secondary-blue)' : ''; // Blue if saved
            btn.style.backgroundColor = isSaved ? '#dbeafe' : '';
            btn.title = isSaved ? 'Remove from Watch Later' : 'Save for later';
            btn.disabled = false;
        }

        function showSuccessMessage(message) {
            const el = document.createElement('div');
            el.className = 'success-message';
            el.innerHTML = `<i class="fas fa-check-circle"></i> ${message}`;
            document.body.appendChild(el);
            setTimeout(() => {
                el.style.opacity = '0';
                el.style.transform = 'translateX(20px)';
                el.style.transition = 'all 0.3s ease';
                setTimeout(() => el.remove(), 300);
            }, 3000);
        }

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

        // Enhanced search functionality
        function initializeSearch() {
            // Check search container first
            console.log('Initializing search...');
            const searchContainer = document.querySelector('.search-container');
            console.log('Search container found:', searchContainer);
            if (searchContainer) {
                console.log('Search container display:', window.getComputedStyle(searchContainer).display);
                console.log('Search container visibility:', window.getComputedStyle(searchContainer).visibility);
            }

            // Try desktop search first, then mobile
            let searchBox = document.querySelector('.search-container .search-box');
            let searchInput = document.querySelector('.search-container .search-input');
            let searchButton = document.querySelector('.search-container .search-button');

            // If desktop search not found, try mobile search
            if (!searchInput) {
                searchBox = document.querySelector('#mobileSearchBox');
                searchInput = document.querySelector('#mobileSearchBox .search-input');
                searchButton = document.querySelector('#mobileSearchBox .search-button');
                console.log('Using mobile search');
            } else {
                console.log('Using desktop search');
            }

            console.log('Search box found:', searchBox);
            console.log('Search input found:', searchInput);
            console.log('Search button found:', searchButton);

            if (searchButton) {
                const rect = searchButton.getBoundingClientRect();
                console.log('Search button position:', {
                    top: rect.top,
                    left: rect.left,
                    width: rect.width,
                    height: rect.height,
                    visible: rect.width > 0 && rect.height > 0
                });
                console.log('Search button computed style:', window.getComputedStyle(searchButton));
            }

            // Add global click listener for debugging
            document.addEventListener('click', function (e) {
                if (e.target.classList.contains('search-button')) {
                    console.log('Search button clicked globally');
                }
            });

            // Screen size debugging removed - search now works on both desktop and mobile
            let searchTimeout;
            let originalLessonsHTML = ''; // Store original grid content
            

            // Store original content on page load
            document.addEventListener('DOMContentLoaded', function () {
                const grid = document.querySelector('.content-grid');
                if (grid) {
                    originalLessonsHTML = grid.innerHTML;
                }
            });

            // Handle input changes (debounced search)
            if (searchInput) {
                console.log('Adding input event listener');
                searchInput.addEventListener('input', function () {
                    console.log('Input event triggered, value:', this.value);
                    const query = this.value.trim();

                    if (query.length === 0) {
                        // Restore original content immediately when cleared
                        restoreOriginalLessons();
                    }

                    // Note: Automatic search-as-you-type removed for scalability.
                    // Search now only triggers via Enter key or Search button click.
                });

                // Handle Enter key
                searchInput.addEventListener('keydown', function (e) {
                    console.log('Keydown event:', e.key);
                    if (e.key === 'Enter') {
                        e.preventDefault();
                        clearTimeout(searchTimeout);
                        const query = this.value.trim();
                        console.log('Enter pressed with query:', query);
                        if (query.length === 0) {
                            restoreOriginalLessons();
                        } else if (query.length >= 2) {
                            performSearch(query);
                        }
                    }
                });
            }

            // Handle search button click
            if (searchButton) {
                console.log('Adding search button click listener');
                searchButton.addEventListener('click', function (e) {
                    e.preventDefault();
                    console.log('Search button clicked');
                    clearTimeout(searchTimeout);
                    const query = searchInput ? searchInput.value.trim() : '';
                    console.log('Search query:', query);
                    if (query.length === 0) {
                        restoreOriginalLessons();
                    } else {
                        // Allow any length for button click (for testing)
                        performSearch(query);
                    }
                });
            } else {
                console.log('Search button not found, cannot attach listener');
            }
        }


    </script>
</body>

</html>