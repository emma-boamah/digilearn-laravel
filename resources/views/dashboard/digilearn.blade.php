<!DOCTYPE html>
@php
    $currentLevelGroup = $selectedLevelGroup ?? session('selected_level_group', Auth::user()?->current_level_group ?? 'primary-lower');
    $isPrimaryLevel = str_contains(strtolower($currentLevelGroup), 'primary') || str_contains(strtolower($currentLevelGroup), 'grade');
    $mainContentTopOffset = $isPrimaryLevel ? '205px' : '255px';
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

        html,
        body {
            width: 100%;
            max-width: 100%;
            overflow-x: clip !important;
            overflow-x: hidden !important;
            position: relative;
            touch-action: pan-y;
            overscroll-behavior-x: none;
        }

        body {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif;
            background-color: var(--bg-main);
            color: var(--text-main);
            line-height: 1.6;
            overflow: hidden;
            overflow-x: clip !important;
            overflow-x: hidden !important;
            transition: background-color var(--transition-duration) ease, color var(--transition-duration) ease;
        }

        /* Main Layout Container */
        .main-container {
            height: 100vh;
            height: 100dvh;
            display: flex;
            flex-direction: column;
            width: 100%;
            max-width: 100%;
            overflow-x: clip !important;
            overflow-x: hidden !important;
            touch-action: pan-y;
            overscroll-behavior-x: none;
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
            z-index: 2001 !important;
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

        /* Custom scrollbar for sidebar content - hides when cursor is away */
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
            width: calc(100% - var(--sidebar-width-expanded)) !important;
            max-width: calc(100% - var(--sidebar-width-expanded)) !important;
            margin-left: var(--sidebar-width-expanded) !important;
            margin-top: 0 !important;
            padding-top: calc({{ $mainContentTopOffset }} + var(--safe-area-inset-top)) !important;
            transition: width 0.3s cubic-bezier(0.4, 0, 0.2, 1), margin-left 0.3s cubic-bezier(0.4, 0, 0.2, 1) !important;
            box-sizing: border-box;
            overflow-x: clip !important;
            overflow-x: hidden !important;
            overflow-y: auto;
            height: 100vh !important;
            height: 100dvh !important;
            touch-action: pan-y;
            overscroll-behavior-x: none;
            /* Full viewport height with top padding for headers */
        }

        .youtube-sidebar.collapsed~.main-content {
            width: calc(100% - var(--sidebar-width-collapsed)) !important;
            max-width: calc(100% - var(--sidebar-width-collapsed)) !important;
            margin-left: var(--sidebar-width-collapsed) !important;
        }

        .youtube-sidebar,
        .main-content {
            will-change: transform, width, margin-left;
        }

        /* Top Header */
        /* Updated top header to span full width and have enhanced glassmorphism */
        .top-header {
            position: fixed !important;
            top: 0 !important;
            left: 0 !important;
            width: 100% !important;
            max-width: 100% !important;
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
            z-index: 1001 !important;
            transition: transform 0.3s cubic-bezier(0.4, 0, 0.2, 1), opacity 0.25s ease, padding-left 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            will-change: transform;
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

        /* Notification styles are centrally defined in components.dashboard-header */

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
            width: 100% !important;
            max-width: 100% !important;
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
            overflow-x: clip !important;
            overflow-x: hidden;
            overflow-y: hidden;
            box-sizing: border-box;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.04);
            transition: transform 0.3s cubic-bezier(0.4, 0, 0.2, 1), opacity 0.25s ease, padding-left 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            will-change: transform;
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
            top: calc(116px + var(--safe-area-inset-top)) !important;
            width: 100% !important;
            max-width: 100% !important;
            background-color: var(--white);
            border-bottom: 1px solid var(--gray-200);
            padding-left: calc(var(--sidebar-width-expanded) + 0.75rem);
            padding-right: 1rem;
            padding-top: 0.5rem;
            padding-bottom: 0.5rem;
            overflow: hidden;
            overflow-x: clip !important;
            box-sizing: border-box;
            /* Ensure padding is included in width */
            z-index: 997 !important;
            /* box-shadow: 0 2px 4px var(--white); */
            transition: transform 0.3s cubic-bezier(0.4, 0, 0.2, 1), opacity 0.25s ease, padding-left 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            will-change: transform;
            display: flex;
            flex-direction: column;
            gap: 0.25rem;
        }

        /* YouTube-style Auto Scroll-Away Rules */
        body.headers-scrolled-hidden .top-header {
            transform: translateY(-100%) !important;
            opacity: 0 !important;
            pointer-events: none !important;
        }

        body.headers-scrolled-hidden .filter-bar {
            transform: translateY(calc(-100% - 60px - var(--safe-area-inset-top, 0px))) !important;
            opacity: 0 !important;
            pointer-events: none !important;
        }

        body.headers-scrolled-hidden .subjects-filter-container {
            transform: translateY(calc(-100% - 116px - var(--safe-area-inset-top, 0px))) !important;
            opacity: 0 !important;
            pointer-events: none !important;
        }

        body.headers-scrolled-hidden .filter-bar *,
        body.headers-scrolled-hidden .subjects-filter-container * {
            pointer-events: none !important;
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

        /* Desktop: Close / Back buttons and overlays are strictly hidden */
        .search-close-btn,
        .search-back-btn,
        .search-backdrop-overlay {
            display: none !important;
        }

        .search-clear-btn {
            display: none;
            align-items: center;
            justify-content: center;
            position: absolute;
            right: 44px;
            top: 50%;
            transform: translateY(-50%);
            background: none;
            border: none;
            width: 28px;
            height: 28px;
            border-radius: 50%;
            cursor: pointer;
            color: var(--gray-400);
            transition: all 0.2s ease;
            z-index: 2;
            padding: 0;
        }

        .search-clear-btn:hover,
        .search-clear-btn:active {
            background-color: var(--gray-200);
            color: var(--gray-800);
        }

        .search-clear-btn.visible {
            display: flex !important;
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

        /* Mobile Layout Reset - Fix left gap issue (portrait only) */
        @media (max-width: 768px) and (orientation: portrait) {

            * {
                -webkit-tap-highlight-color: transparent;
            }

            html,
            body {
                width: 100% !important;
                max-width: 100% !important;
                overflow-x: clip !important;
                overflow-x: hidden !important;
                position: relative !important;
                touch-action: pan-y;
                overscroll-behavior-x: none;
            }

            body {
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

            button,
            a,
            input {
                min-height: 44px;
                /* Apple's recommended touch target */
                min-width: 44px;
            }

            .main-container {
                width: 100% !important;
                max-width: 100% !important;
                overflow-x: clip !important;
                overflow-x: hidden !important;
                touch-action: pan-y !important;
                overscroll-behavior-x: none !important;
            }

            .top-header {
                left: 0 !important;
                right: 0 !important;
                padding-left: 0.5rem !important;
                padding-right: 0.5rem !important;
                width: 100% !important;
                max-width: 100% !important;
                box-sizing: border-box !important;
            }

            .main-content {
                width: 100% !important;
                max-width: 100% !important;
                margin-left: 0 !important;
                box-sizing: border-box !important;
                overflow-x: clip !important;
                overflow-x: hidden !important;
                touch-action: pan-y !important;
                overscroll-behavior-x: none !important;
            }

            .filter-bar {
                left: 0 !important;
                right: 0 !important;
                width: 100% !important;
                max-width: 100% !important;
                justify-content: flex-start !important;
                flex-wrap: nowrap !important;
                height: 56px !important;
                padding: 0 0.75rem !important;
                gap: 0.5rem !important;
                overflow: hidden !important;
                overflow-x: clip !important;
                background-color: var(--white) !important;
                backdrop-filter: none !important;
                -webkit-backdrop-filter: none !important;
                top: calc(60px + var(--safe-area-inset-top)) !important;
                box-sizing: border-box !important;
            }

            /* Prevent desktop collapsed sidebar sibling offsets from shifting mobile content */
            .youtube-sidebar.collapsed~.top-header {
                padding-left: 0.75rem !important;
                margin-left: 0 !important;
                width: 100% !important;
                max-width: 100% !important;
            }

            .youtube-sidebar.collapsed~.filter-bar {
                padding-left: 0.75rem !important;
                margin-left: 0 !important;
                width: 100% !important;
                max-width: 100% !important;
            }

            .youtube-sidebar.collapsed~.subjects-filter-container {
                padding-left: 0 !important;
                margin-left: 0 !important;
                width: 100% !important;
                max-width: 100% !important;
            }

            .youtube-sidebar.collapsed~.main-content {
                margin-left: 0 !important;
                width: 100% !important;
                max-width: 100% !important;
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
                touch-action: pan-x !important;
                overscroll-behavior-x: contain !important;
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
                right: 0 !important;
                width: 100% !important;
                max-width: 100% !important;
                padding: 0.5rem 0 !important;
                height: auto !important;
                display: flex !important;
                flex-direction: column !important;
                align-items: flex-start !important;
                top: calc(116px + var(--safe-area-inset-top)) !important;
                z-index: 997 !important;
                gap: 0 !important;
                background-color: var(--white);
                box-sizing: border-box !important;
                overflow: hidden !important;
                overflow-x: clip !important;
            }

            .subjects-filter {
                display: flex !important;
                flex-wrap: nowrap !important;
                align-items: center !important;
                gap: 0.75rem !important;
                overflow-x: auto !important;
                padding: 0.5rem 1rem !important;
                width: 100% !important;
                max-width: 100% !important;
                height: auto !important;
                -webkit-overflow-scrolling: touch;
                scrollbar-width: none;
                -ms-overflow-style: none;
                box-sizing: border-box !important;
                touch-action: pan-x !important;
                overscroll-behavior-x: contain !important;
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
                transform: translateX(-100%) !important;
                transition: transform 0.3s ease, visibility 0.3s ease !important;
                visibility: hidden !important;
                pointer-events: none !important;
                z-index: 2001 !important;
            }

            .youtube-sidebar.mobile-open {
                transform: translateX(0) !important;
                visibility: visible !important;
                pointer-events: auto !important;
                z-index: 2001 !important;
            }

            .youtube-sidebar.mobile-open * {
                pointer-events: auto !important;
            }

            /* Larger scrollbar on mobile for better touch */
            .sidebar-content::-webkit-scrollbar {
                width: 6px;
            }

            /* Ensure mobile sidebar does not overflow viewport and scrolls freely */
            .youtube-sidebar .sidebar-content {
                height: 100% !important;
                max-height: 100% !important;
                overflow-y: scroll !important;
                -webkit-overflow-scrolling: touch !important;
                touch-action: pan-y !important;
                padding-bottom: calc(env(safe-area-inset-bottom, 20px) + 5rem) !important;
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

        /* Landscape Orientation Optimization (phones, tablets, and desktops in landscape: sidebar behaves like full desktop screen) */
        @media (orientation: landscape) {
            .youtube-sidebar {
                position: fixed !important;
                top: 0 !important;
                left: 0 !important;
                bottom: 0 !important;
                height: 100vh !important;
                height: 100dvh !important;
                transform: translateX(0) !important;
                visibility: visible !important;
                pointer-events: auto !important;
                z-index: 1000 !important;
                width: var(--sidebar-width-expanded) !important;
                transition: width 0.3s cubic-bezier(0.4, 0, 0.2, 1) !important;
                display: flex !important;
            }

            .youtube-sidebar.collapsed {
                width: var(--sidebar-width-collapsed, 80px) !important;
            }

            .youtube-sidebar.collapsed .sidebar-scrollable {
                width: var(--sidebar-width-collapsed, 80px) !important;
            }

            /* Disable mobile modal backdrop in landscape */
            .sidebar-overlay {
                display: none !important;
                opacity: 0 !important;
                pointer-events: none !important;
            }

            /* Content shifting - Expanded */
            .main-content,
            .youtube-sidebar:not(.collapsed) ~ .main-content {
                margin-left: var(--sidebar-width-expanded) !important;
                width: calc(100% - var(--sidebar-width-expanded)) !important;
                max-width: calc(100% - var(--sidebar-width-expanded)) !important;
                transition: width 0.3s cubic-bezier(0.4, 0, 0.2, 1), margin-left 0.3s cubic-bezier(0.4, 0, 0.2, 1) !important;
            }

            /* Content shifting - Collapsed */
            .youtube-sidebar.collapsed ~ .main-content {
                margin-left: var(--sidebar-width-collapsed, 80px) !important;
                width: calc(100% - var(--sidebar-width-collapsed, 80px)) !important;
                max-width: calc(100% - var(--sidebar-width-collapsed, 80px)) !important;
                transition: width 0.3s cubic-bezier(0.4, 0, 0.2, 1), margin-left 0.3s cubic-bezier(0.4, 0, 0.2, 1) !important;
            }

            /* Headers shifting - Expanded */
            .top-header,
            .youtube-sidebar:not(.collapsed) ~ .top-header {
                padding-left: var(--sidebar-width-expanded) !important;
                margin-left: 0 !important;
                width: 100% !important;
                max-width: 100% !important;
                transition: transform 0.3s cubic-bezier(0.4, 0, 0.2, 1), opacity 0.25s ease, padding-left 0.3s cubic-bezier(0.4, 0, 0.2, 1) !important;
            }

            .filter-bar,
            .youtube-sidebar:not(.collapsed) ~ .filter-bar {
                padding-left: calc(var(--sidebar-width-expanded) + 0.75rem) !important;
                margin-left: 0 !important;
                width: 100% !important;
                max-width: 100% !important;
                transition: transform 0.3s cubic-bezier(0.4, 0, 0.2, 1), opacity 0.25s ease, padding-left 0.3s cubic-bezier(0.4, 0, 0.2, 1) !important;
            }

            .subjects-filter-container,
            .youtube-sidebar:not(.collapsed) ~ .subjects-filter-container {
                padding-left: calc(var(--sidebar-width-expanded) + 0.75rem) !important;
                margin-left: 0 !important;
                width: 100% !important;
                max-width: 100% !important;
                transition: transform 0.3s cubic-bezier(0.4, 0, 0.2, 1), opacity 0.25s ease, padding-left 0.3s cubic-bezier(0.4, 0, 0.2, 1) !important;
            }

            /* Headers shifting - Collapsed */
            .youtube-sidebar.collapsed ~ .top-header {
                padding-left: var(--sidebar-width-collapsed, 80px) !important;
                margin-left: 0 !important;
                width: 100% !important;
                max-width: 100% !important;
            }

            .youtube-sidebar.collapsed ~ .filter-bar {
                padding-left: calc(var(--sidebar-width-collapsed, 80px) + 0.75rem) !important;
                margin-left: 0 !important;
                width: 100% !important;
                max-width: 100% !important;
            }

            .youtube-sidebar.collapsed ~ .subjects-filter-container {
                padding-left: calc(var(--sidebar-width-collapsed, 80px) + 0.75rem) !important;
                margin-left: 0 !important;
                width: 100% !important;
                max-width: 100% !important;
            }
        }

        /* Short-height landscape optimization (compact vertical sizing to preserve card viewing area) */
        @media (orientation: landscape) and (max-height: 550px) {
            .top-header {
                height: calc(44px + var(--safe-area-inset-top, 0px)) !important;
                padding-top: calc(0.25rem + var(--safe-area-inset-top, 0px)) !important;
                padding-bottom: 0.25rem !important;
                padding-right: 0.75rem !important;
            }

            .sidebar-logo img {
                max-height: 26px !important;
            }

            .user-avatar {
                width: 30px !important;
                height: 30px !important;
                font-size: 0.75rem !important;
            }

            .notification-btn {
                padding: 0.35rem !important;
            }

            .filter-bar {
                top: calc(44px + var(--safe-area-inset-top, 0px)) !important;
                height: 38px !important;
                padding-top: 0 !important;
                padding-bottom: 0 !important;
                padding-right: 0.75rem !important;
                gap: 0.35rem !important;
            }

            .grade-tab {
                padding: 0.2rem 0.5rem !important;
                font-size: 0.75rem !important;
                min-height: 28px !important;
                line-height: 1.2 !important;
            }

            .level-indicator-badge {
                font-size: 0.75rem !important;
                padding: 0.2rem 0.5rem !important;
            }

            .quiz-btn,
            .mobile-search-toggle {
                min-height: 30px !important;
                min-width: 30px !important;
                padding: 0.25rem !important;
            }

            .subjects-filter-container {
                top: calc(82px + var(--safe-area-inset-top, 0px)) !important;
                padding-top: 0.2rem !important;
                padding-bottom: 0.2rem !important;
                padding-right: 1rem !important;
                gap: 0.15rem !important;
            }

            .subjects-filter {
                padding: 0.15rem 0.75rem !important;
                gap: 0.35rem !important;
            }

            .subject-chip {
                padding: 0.2rem 0.55rem !important;
                font-size: 0.75rem !important;
                min-height: 26px !important;
                border-radius: 9999px !important;
            }

            .filter-label {
                font-size: 0.75rem !important;
                margin-right: 0.25rem !important;
            }

            .main-content {
                margin-top: 0 !important;
                padding-top: calc({{ $isPrimaryLevel ? '120px' : '155px' }} + var(--safe-area-inset-top, 0px)) !important;
                height: 100vh !important;
                height: 100dvh !important;
            }

            .hero-container-outer {
                padding: 0.25rem 0.75rem 0.15rem !important;
            }

            .hero-carousel-card {
                min-height: 120px !important;
            }

            .hero-slide-content {
                padding: 0.6rem 1rem !important;
            }

            .hero-slide-title {
                font-size: 1.1rem !important;
                margin-bottom: 0.2rem !important;
            }

            .hero-slide-subtitle {
                font-size: 0.75rem !important;
                margin-bottom: 0.35rem !important;
            }

            .content-section {
                padding: 0.5rem 0.75rem 1.5rem !important;
            }

            .content-grid {
                grid-template-columns: repeat(auto-fill, minmax(260px, 1fr)) !important;
                gap: 1rem 0.75rem !important;
            }

            /* Scroll-away transform adjustments for landscape */
            body.headers-scrolled-hidden .top-header {
                transform: translateY(-100%) !important;
            }

            body.headers-scrolled-hidden .filter-bar {
                transform: translateY(calc(-100% - 44px - var(--safe-area-inset-top, 0px))) !important;
            }

            body.headers-scrolled-hidden .subjects-filter-container {
                transform: translateY(calc(-100% - 82px - var(--safe-area-inset-top, 0px))) !important;
            }
        }

        /* Responsive Design (portrait phones only; landscape uses full desktop shifting) */
        @media (max-width: 768px) and (orientation: portrait) {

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
                display: flex !important;
                position: absolute !important;
                inset: 0 !important;
                z-index: 20 !important;
                background: var(--white) !important;
                padding: 0.375rem 0.625rem !important;
                align-items: center !important;
                gap: 0.5rem !important;
                width: 100% !important;
                box-sizing: border-box !important;
            }

            #filterBar.search-active .search-box {
                background: var(--gray-100) !important;
                border-radius: 0.5rem !important;
                flex: 1 !important;
                display: flex !important;
                align-items: center !important;
                position: relative !important;
                min-width: 0 !important;
            }

            #filterBar.search-active .level-container,
            #filterBar.search-active .current-level-display,
            #filterBar.search-active .mobile-search-toggle,
            #filterBar.search-active .quiz-container {
                display: none !important;
            }

            .search-close-btn,
            .search-back-btn {
                display: none;
                align-items: center;
                justify-content: center;
                background: none;
                border: none;
                width: 38px;
                height: 38px;
                min-width: 38px;
                min-height: 38px;
                border-radius: 50%;
                color: var(--gray-700);
                cursor: pointer;
                flex-shrink: 0;
                transition: background-color 0.2s ease, color 0.2s ease;
                padding: 0;
            }

            .search-close-btn:hover,
            .search-close-btn:active,
            .search-back-btn:hover,
            .search-back-btn:active {
                background-color: var(--gray-100);
                color: var(--primary-red);
            }

            #filterBar.search-active .search-close-btn,
            #filterBar.search-active .search-back-btn {
                display: flex !important;
            }

            .search-clear-btn {
                display: none;
                align-items: center;
                justify-content: center;
                position: absolute;
                right: 44px;
                top: 50%;
                transform: translateY(-50%);
                background: none;
                border: none;
                width: 28px;
                height: 28px;
                border-radius: 50%;
                cursor: pointer;
                color: var(--gray-400);
                transition: all 0.2s ease;
                z-index: 2;
                padding: 0;
            }

            .search-clear-btn:hover,
            .search-clear-btn:active {
                background-color: var(--gray-200);
                color: var(--gray-800);
            }

            .search-clear-btn.visible {
                display: flex !important;
            }

            .search-backdrop-overlay {
                display: none;
                position: fixed;
                inset: 0;
                top: 110px;
                background: rgba(0, 0, 0, 0.4);
                backdrop-filter: blur(2px);
                -webkit-backdrop-filter: blur(2px);
                z-index: 15;
                opacity: 0;
                transition: opacity 0.2s ease;
            }

            .search-backdrop-overlay.active {
                display: block;
                opacity: 1;
            }

            .main-container {
                flex-direction: column;
                overflow-y: auto;
                overflow-x: clip !important;
                overflow-x: hidden !important;
                touch-action: pan-y !important;
                overscroll-behavior-x: none !important;
                width: 100% !important;
                max-width: 100% !important;
            }

            .youtube-sidebar {
                height: 100vh;
                height: 100dvh;
                /* Dynamic viewport height for mobile browsers */
                transform: translateX(-100%) !important;
                transition: transform 0.3s ease, visibility 0.3s ease !important;
                width: min(260px, 78vw) !important;
                visibility: hidden !important;
                pointer-events: none !important;
                z-index: 2001 !important;
            }

            .youtube-sidebar.mobile-open {
                transform: translateX(0) !important;
                visibility: visible !important;
                pointer-events: auto !important;
                z-index: 2001 !important;
                touch-action: pan-y !important;
            }

            .youtube-sidebar.mobile-open * {
                pointer-events: auto !important;
            }

            .youtube-sidebar .sidebar-content {
                height: 100% !important;
                max-height: 100% !important;
                overflow-y: scroll !important;
                -webkit-overflow-scrolling: touch !important;
                touch-action: pan-y !important;
                padding-bottom: calc(env(safe-area-inset-bottom, 20px) + 5rem) !important;
            }

            .main-content {
                margin-left: 0 !important;
                width: 100% !important;
                max-width: 100% !important;
                background-color: var(--white) !important;
                box-sizing: border-box !important;
                overflow-x: clip !important;
                overflow-x: hidden !important;
                touch-action: pan-y !important;
                overscroll-behavior-x: none !important;
            }

            .youtube-sidebar.collapsed~.main-content {
                margin-left: 0 !important;
                width: 100% !important;
                max-width: 100% !important;
            }

            /* Show mobile header */
            .mobile-header {
                display: flex;
                padding: 10px 15px;
            }

            /* Fixed heights for mobile compatibility */
            .content-section {
                min-height: calc(100vh -
                        {{ $isPrimaryLevel ? '124px' : '172px' }}
                    );
                padding: 1rem 0.75rem 2rem;
                width: 100% !important;
                max-width: 100% !important;
                box-sizing: border-box !important;
                overflow-x: clip !important;
                overflow-x: hidden !important;
                touch-action: pan-y !important;
                overscroll-behavior-x: none !important;
            }

            /* Hide sidebar toggle in sidebar on mobile */
            .sidebar-toggle-btn {
                display: flex;
            }

            .sidebar-logo {
                justify-content: center;
            }

            .content-grid {
                width: 100% !important;
                max-width: 100% !important;
                grid-template-columns: 1fr;
                gap: 20px;
                padding-bottom: 1.5rem;
                box-sizing: border-box !important;
                overflow-x: clip !important;
            }

            /* Mobile overlay - Now outside main-container */
            .sidebar-overlay {
                position: fixed;
                top: 0;
                left: 0 !important;
                right: 0 !important;
                bottom: 0;
                width: 100% !important;
                background-color: rgba(0, 0, 0, 0.6);
                z-index: 2000 !important;
                /* BELOW sidebar (2001) but ABOVE top-header (1001) and content */
                opacity: 0;
                visibility: hidden;
                transition: all 0.3s ease;
                pointer-events: none;
                touch-action: none;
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
                z-index: 2000 !important;
            }

            /* Prevent body scrolling when sidebar is open */
            body.sidebar-open {
                overflow: hidden !important;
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



            .lesson-card {
                border-radius: 12px;
                overflow: hidden;
                box-shadow: 0 2px 8px rgba(0, 0, 0, 0.08);
            }
        }

        /* Mobile overlay covers full viewport behind sidebar (portrait only) */
        @media (max-width: 768px) and (orientation: portrait) {
            .sidebar-overlay {
                left: 0 !important;
                right: 0 !important;
                width: 100% !important;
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
    <x-skeleton-loader type="digilearn" />
    @php
        function abbreviateGrade($grade)
        {
            $gradeStr = strtolower((string) $grade);
            $parts = preg_split('/[- ]+/', $gradeStr); // Split on one or more hyphens or spaces
            $lastPart = trim(end($parts));

            if (str_contains($gradeStr, 'primary'))
                return 'P' . $lastPart;
            if (str_contains($gradeStr, 'jhs'))
                return 'JHS' . $lastPart;
            if (str_contains($gradeStr, 'shs'))
                return 'SHS' . $lastPart;
            if (str_contains($gradeStr, 'level'))
                return 'L' . $lastPart;
            if (str_contains($gradeStr, 'year'))
                return 'Y' . $lastPart;

            return $grade; // Fallback to original
        }

        $subjectIcons = [
            'all' => '<svg class="subject-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10" />
                                    </svg>',
            'mathematics' => '<svg class="subject-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M9 7h6m0 10v-3m-3 3h.01M9 17h.01M9 14h.01M12 14h.01M15 11h.01M12 11h.01M9 11h.01M7 21h10a2 2 0 002-2V5a2 2 0 00-2-2H7a2 2 0 00-2 2v14a2 2 0 002 2z" />
                                    </svg>',
            'science' => '<svg class="subject-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M19.428 15.428a2 2 0 00-1.022-.547l-2.387-.477a6 6 0 00-3.86.517l-.318.158a6 6 0 01-3.86.517L6.05 15.21a2 2 0 00-1.806.547M8 4h8l-1 1v5.172a2 2 0 00.586 1.414l5 5c1.26 1.26.367 3.414-1.415 3.414H4.828c-1.782 0-2.674-2.154-1.414-3.414l5-5A2 2 0 009 10.172V5L8 4z" />
                                    </svg>',
            'english' => '<svg class="subject-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M7 8h10M7 12h4m1 8l-4-4H5a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v8a2 2 0 01-2 2h-3l-4 4z" />
                                    </svg>',
            'social-studies' => '<svg class="subject-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z" />
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z" />
                                    </svg>',
            'history' => '<svg class="subject-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                                    </svg>',
            'chemistry' => '<svg class="subject-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M19.428 15.428a2 2 0 00-1.022-.547l-2.387-.477a6 6 0 00-3.86.517l-.318.158a6 6 0 01-3.86.517L6.05 15.21a2 2 0 00-1.806.547M8 4h8l-1 1v5.172a2 2 0 00.586 1.414l5 5c1.26 1.26.367 3.414-1.415 3.414H4.828c-1.782 0-2.674-2.154-1.414-3.414l5-5A2 2 0 009 10.172V5L8 4z" />
                                    </svg>',
            'physics' => '<svg class="subject-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z" />
                                    </svg>',
            'biology' => '<svg class="subject-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M4.318 6.318a4.5 4.5 0 000 6.364L12 20.364l7.682-7.682a4.5 4.5 0 00-6.364-6.364L12 7.636l-1.318-1.318a4.5 4.5 0 00-6.364 0z" />
                                    </svg>',
            'geography' => '<svg class="subject-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M3.055 11H5a2 2 0 012 2v1a2 2 0 002 2 2 2 0 012 2v2.945M8 3.935V5.5A2.5 2.5 0 0010.5 8h.5a2 2 0 012 2 2 2 0 104 0 2 2 0 012-2h1.064M15 20.488V18a2 2 0 012-2h3.064M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                                    </svg>',
            'art' => '<svg class="subject-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M7 21a4 4 0 01-4-4V5a2 2 0 012-2h4a2 2 0 012 2v12a4 4 0 01-4 4zM21 5a2 2 0 00-2-2h-4a2 2 0 00-2 2v12a4 4 0 004 4 4 4 0 004-4V5z" />
                                    </svg>',
            'music' => '<svg class="subject-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M9 19V6l12-3v13M9 19c0 1.105-1.343 2-3 2s-3-.895-3-2 1.343-2 3-2 3 .895 3 2zm12-3c0 1.105-1.343 2-3 2s-3-.895-3-2 1.343-2 3-2 3 .895 3 2zM9 10l12-3" />
                                    </svg>',
        ];
        $defaultIcon = '<svg class="subject-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.746 0 3.332.477 4.5 1.253v13C19.832 18.477 18.246 18 16.5 18c-1.746 0-3.332.477-4.5 1.253" />
                                    </svg>';
    @endphp
    <!-- Sidebar Overlay for Mobile - Moved outside main-container -->
    <div class="sidebar-overlay" id="sidebarOverlay"></div>

    <div class="main-container">
        @include('components.dashboard-sidebar')
        @include('components.dashboard-header')

        <!-- Search/Filter Bar -->
        <div class="filter-bar" id="filterBar">
            <x-level-indicator :selectedLevel="$selectedLevelGroup" />

            <div class="current-level-display">
                <a href="{{ route('dashboard.digilearn', array_filter(['context' => $context !== 'all' ? $context : null])) }}"
                    class="grade-tab {{ !$validSelectedGrade ? 'active' : '' }}">
                    <span class="grade-full-name">All</span>
                    <span class="grade-short-name">All</span>
                </a>
                @foreach($canonicalGrades as $grade)
                            @php
                                $isUnlocked = in_array($grade, $unlockedGrades);
                                $isActive = ($validSelectedGrade === $grade);
                            @endphp
                            <a href="{{ $isUnlocked ? route('dashboard.digilearn', array_filter(['grade' => $grade, 'context' => $context !== 'all' ? $context : null])) : '#' }}"
                                class="grade-tab {{ $isUnlocked ? '' : 'locked' }} {{ $isActive ? 'active' : '' }}" {!! $isUnlocked
                    ? '' : 'title="Complete current lessons to unlock ' . $grade . '"' !!}>
                                @if(!$isUnlocked)
                                    <i class="fas fa-lock"></i>
                                @endif
                                <span class="grade-full-name">{{ $grade }}</span>
                                <span class="grade-short-name">{{ abbreviateGrade($grade) }}</span>
                            </a>
                @endforeach
            </div>

            <!-- Mobile Search Toggle Button -->
            <button class="mobile-search-toggle" id="mobileSearchToggle">
                <svg width="20" height="20" viewBox="0 0 20 20" fill="none" xmlns="http://www.w3.org/2000/svg">
                    <path
                        d="M17.5 17.5L12.5001 12.5M14.1667 8.33333C14.1667 11.555 11.555 14.1667 8.33333 14.1667C5.11167 14.1667 2.5 11.555 2.5 8.33333C2.5 5.11167 5.11167 2.5 8.33333 2.5C11.555 2.5 14.1667 5.11167 14.1667 8.33333Z"
                        stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                </svg>
            </button>

            <div class="search-container" data-search-domain="lesson" data-level-group="{{ $currentLevelGroup ?? '' }}">
                <!-- Close Button to exit mobile search mode (strictly hidden on desktop) -->
                <button type="button" class="search-close-btn" id="searchCloseBtn" aria-label="Close search" title="Close search">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>

                <div class="search-box" id="mobileSearchBox">
                    <input type="text" class="search-input" placeholder="Search lessons, subjects..." autocomplete="off">
                    <!-- Clear text button (visible when query is entered) -->
                    <button type="button" class="search-clear-btn" id="searchClearBtn" aria-label="Clear text" title="Clear search">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>
                    <button type="button" class="search-button" aria-label="Search">
                        <svg class="search-icon" width="16" height="16" viewBox="0 0 24 24" fill="none"
                            stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                        </svg>
                    </button>
                </div>
            </div>
        </div>

        <!-- Search backdrop overlay for mobile -->
        <div class="search-backdrop-overlay" id="searchBackdropOverlay"></div>

        <!-- Separate Horizontal Filters (Context & Subjects) -->
        <div class="subjects-filter-container">
            <!-- Row 1: Context Filter -->
            @if(!$isPrimaryLevel)
                <div class="subjects-filter context-filter">
                    <span class="filter-label">Category:</span>
                    <div class="subject-chip {{ $context === 'all' ? 'active' : '' }}" data-context="all">
                        <i class="fas fa-th-large"></i> All
                    </div>
                    @foreach($categories as $category)
                        @php
                            $catSlug = strtolower($category->slug ?? '');
                            $isBece = str_contains($catSlug, 'bece');
                            $isWassce = str_contains($catSlug, 'wassce');
                            $levelGroup = $currentLevelGroup;
                        @endphp
                        @if(
                                $catSlug !== 'normal' && (($isBece && (str_contains(strtolower($levelGroup), 'jhs') || str_contains(strtolower($levelGroup), 'shs'))) || ($isWassce && str_contains(strtolower($levelGroup), 'shs')) ||
                                    (!$isBece && !$isWassce))
                            )
                            <div class="subject-chip {{ $context === $category->slug ? 'active' : '' }}"
                                data-context="{{ $category->slug }}">
                                <i
                                    class="{{ $catSlug === 'bece' ? 'fas fa-graduation-cap' : ($catSlug === 'wassce' ? 'fas fa-university' : 'fas fa-book') }}"></i>
                                {{ $category->name }}
                            </div>
                        @endif
                    @endforeach
                </div>
            @endif

            <!-- Row 2: Subjects Filter -->
            <div class="subjects-filter">
                <span class="filter-label">Subjects:</span>
                @foreach($subjects ?? [] as $subject)
                    <div class="subject-chip {{ ($subject['slug'] ?? '') === 'all' ? 'active' : '' }}"
                        data-subject="{{ $subject['slug'] ?? '' }}">
                        {!! $subjectIcons[$subject['slug'] ?? ''] ?? $defaultIcon !!}
                        {{ $subject['name'] ?? '' }}
                    </div>
                @endforeach
            </div>
        </div>

        <!-- Main Content -->
        <main class="main-content" id="mainContent">
           <x-hero-video title="Explore & Learn" subtitle="at your own pace." />

            <!-- Content Section with Lessons/Courses Grid -->
            <div class="content-section">
                <div class="content-grid">
                    @if(isset($universityCourses))
                        {{-- Display University Courses --}}
                        @forelse($universityCourses as $course)
                            @include('dashboard.partials.video-card', ['course' => $course, 'universityCourses' => true])
                        @empty
                            <div style="grid-column: 1 / -1; text-align: center; padding: 3rem;">
                                <h3 style="color: var(--gray-600); margin-bottom: 1rem;">No courses available</h3>
                                <p style="color: var(--gray-500);">University courses are coming soon!</p>
                            </div>
                        @endforelse
                    @else
                        {{-- Display Regular Lessons --}}
                        @forelse($lessons ?? [] as $lesson)
                            @include('dashboard.partials.video-card', ['lesson' => $lesson])
                        @empty
                                        <div style="grid-column: 1 / -1; text-align: center; padding: 3rem;">
                                            <h3 style="color: var(--gray-600); margin-bottom: 1rem;">No lessons available</h3>
                                            <p style="color: var(--gray-500);">Lessons for {{ ucwords(str_replace(
                                '-',
                                ' ',
                                $selectedLevelGroup
                            )) }} are coming soon!</p>
                                        </div>
                        @endforelse
                    @endif
                </div>

                {{-- Infinite Scroll Sentinel --}}
                <div id="scroll-sentinel"
                    style="height: 50px; display: flex; align-items: center; justify-content: center; margin-top: 2rem; {{ ($totalLessons ?? 0) <= count($lessons ?? []) ? 'display: none;' : '' }}">
                    <div class="loading-spinner" id="infinite-loader"
                        style="width: 30px; height: 30px; border-width: 2px; display: none;"></div>
                </div>
            </div>
        </main>
    </div>

    <script nonce="{{ request()->attributes->get('csp_nonce') }}">
        let isSearching = false;

        document.addEventListener('DOMContentLoaded', function () {
            // Initialize all functionality
            initializeMobileUI();
            initializeSidebar();
            initializeDropdowns();
            initializeContextFilter();
            initializeSubjectFilter();
            initializeSearch();
            initializeInfiniteScroll();
            initializeAutoScrollAway();

            // Initialize video facade manager with auto-play enabled for YouTube-like behavior
            if (typeof window.videoFacadeManager !== 'undefined') {
                console.log('Video facade manager already initialized');
            } else if (typeof VideoFacadeManager !== 'undefined') {
                window.videoFacadeManager = new VideoFacadeManager({ autoPlay: true });
                window.videoFacadeManager.initializeCards();
                console.log('Video facade manager initialized');
            }

            // Sync save status for all initial cards
            initializeAllSaveButtons();
        });

        async function initializeAllSaveButtons() {
            @guest
            return;
            @endguest

            const cards = document.querySelectorAll('.video-facade-card');
            for (const card of cards) {
                const lessonId = card.dataset.lessonId;
                if (!lessonId) continue;

                try {
                    const response = await fetch(`/dashboard/lesson/${lessonId}/check-saved`, {
                        headers: {
                            'Accept': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest'
                        }
                    });
                    const data = await response.json();
                    const saveBtn = card.querySelector('.save-btn');
                    if (saveBtn) {
                        updateSaveButtonState(saveBtn, data.saved);
                    }
                } catch (e) {
                    console.error('Failed to check save status for:', lessonId, e);
                }
            }
        }

        window.addEventListener('pageshow', function (event) {
            if (event.persisted) {
                // Page was loaded from bfcache, reset search state
                isSearching = false;

                const activeSearchBox = document.querySelector('.search-container .search-box') || document.querySelector('#mobileSearchBox');
                if (activeSearchBox) {
                    activeSearchBox.classList.remove('searching');
                }

                const searchInput = document.querySelector('.search-input');
                if (searchInput && searchInput.value) {
                    // If there was text in search, clear it to avoid confusion
                    searchInput.value = '';
                }

                restoreOriginalLessons();

                // Also reset subject filter to 'all'
                const subjectChips = document.querySelectorAll('.subject-chip');
                subjectChips.forEach(chip => {
                    const isAll = chip.getAttribute('data-subject') === 'all';
                    chip.classList.toggle('active', isAll);
                });
            }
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

        // YouTube-Style Smart Auto Scroll-Away for Fixed Headers
        function initializeAutoScrollAway() {
            const mainContent = document.getElementById('mainContent') || document.querySelector('.main-content');
            const mainContainer = document.querySelector('.main-container');

            let lastScrollTop = 0;
            const scrollThreshold = 10;
            let ticking = false;

            function shouldKeepVisible() {
                const isSearchActive = document.getElementById('filterBar')?.classList.contains('search-active');
                const isUserDropdownActive = document.getElementById('userDropdownMenu')?.classList.contains('active');
                const isNotificationActive = document.getElementById('notificationDropdown')?.classList.contains('active');
                const isSidebarOpen = document.getElementById('youtubeSidebar')?.classList.contains('mobile-open');

                return !!(isSearchActive || isUserDropdownActive || isNotificationActive || isSidebarOpen);
            }

            function getScrollTop(e) {
                if (e && e.target && typeof e.target.scrollTop === 'number' && e.target !== document && e.target !== window) {
                    return e.target.scrollTop;
                }
                if (mainContent && mainContent.scrollTop > 0) {
                    return mainContent.scrollTop;
                }
                if (mainContainer && mainContainer.scrollTop > 0) {
                    return mainContainer.scrollTop;
                }
                return window.pageYOffset || document.documentElement.scrollTop || document.body.scrollTop || 0;
            }

            function handleScrollAction(e) {
                if (shouldKeepVisible()) {
                    document.body.classList.remove('headers-scrolled-hidden');
                    return;
                }

                const currentScroll = getScrollTop(e);

                // Near the top of the container: always reveal headers
                if (currentScroll <= 25) {
                    document.body.classList.remove('headers-scrolled-hidden');
                    lastScrollTop = Math.max(0, currentScroll);
                    return;
                }

                const delta = currentScroll - lastScrollTop;

                if (Math.abs(delta) >= scrollThreshold) {
                    if (delta > 0 && currentScroll > 50) {
                        // Scrolling down -> hide headers smoothly
                        document.body.classList.add('headers-scrolled-hidden');
                    } else if (delta < 0) {
                        // Scrolling up -> reveal headers smoothly
                        document.body.classList.remove('headers-scrolled-hidden');
                    }
                    lastScrollTop = currentScroll;
                }
            }

            function onScroll(e) {
                if (!ticking) {
                    window.requestAnimationFrame(() => {
                        handleScrollAction(e);
                        ticking = false;
                    });
                    ticking = true;
                }
            }

            if (mainContent) {
                mainContent.addEventListener('scroll', onScroll, { passive: true });
            }
            if (mainContainer) {
                mainContainer.addEventListener('scroll', onScroll, { passive: true });
            }
            window.addEventListener('scroll', onScroll, { passive: true });

            window.addEventListener('orientationchange', function () {
                document.body.classList.remove('headers-scrolled-hidden');
                lastScrollTop = 0;
            }, { passive: true });

            window.addEventListener('resize', function () {
                if (shouldKeepVisible()) {
                    document.body.classList.remove('headers-scrolled-hidden');
                }
            }, { passive: true });
        }

        // Infinite Scroll Implementation
        let currentPage = 1;
        let isLoading = false;
        let hasMore = {{ ($totalLessons ?? 0) > count($lessons ?? []) ? 'true' : 'false' }};

        function initializeInfiniteScroll() {
            const sentinel = document.getElementById('scroll-sentinel');
            const mainContent = document.getElementById('mainContent') || document.querySelector('.main-content');

            if (!sentinel) return;

            // IntersectionObserver with mainContent container root
            if ('IntersectionObserver' in window) {
                const observer = new IntersectionObserver((entries) => {
                    if (entries[0].isIntersecting && hasMore && !isLoading && !isSearching) {
                        loadMoreLessons();
                    }
                }, {
                    root: mainContent || null,
                    rootMargin: '300px'
                });

                observer.observe(sentinel);
            }

            // Fallback: direct scroll listener on mainContent container
            if (mainContent) {
                mainContent.addEventListener('scroll', function () {
                    if (isLoading || !hasMore || isSearching) return;

                    const scrollRemaining = mainContent.scrollHeight - mainContent.scrollTop - mainContent.clientHeight;
                    if (scrollRemaining < 400) {
                        loadMoreLessons();
                    }
                }, { passive: true });
            }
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

            const activeSubjectChip = document.querySelector('.subjects-filter:not(.context-filter) .subject-chip.active');
            const subjectSlug = (activeSubjectChip && activeSubjectChip.getAttribute('data-subject')) ? activeSubjectChip.getAttribute('data-subject') : 'all';

            const activeContextChip = document.querySelector('.context-filter .subject-chip.active');
            const contextSlug = activeContextChip ? activeContextChip.getAttribute('data-context') : '{{ $context ?? "all" }}';

            const url = new URL('{{ route('dashboard.load-more-lessons') }}', window.location.origin);
            url.searchParams.append('page', currentPage);
            url.searchParams.append('level_group', '{{ $currentLevelGroup }}');

            if (contextSlug && contextSlug !== 'all') {
                url.searchParams.append('context', contextSlug);
            }
            if (gradeTitle && gradeTitle !== 'All') {
                url.searchParams.append('grade', gradeTitle);
            }
            if (subjectSlug && subjectSlug !== 'all') {
                url.searchParams.append('subject', subjectSlug);
            }

            fetch(url)
                .then(response => response.json())
                .then(data => {
                    if (data.html) {
                        const contentGrid = document.querySelector('.content-grid');
                        
                        // Parse incoming HTML to avoid inserting duplicates if already rendered
                        const tempContainer = document.createElement('div');
                        tempContainer.innerHTML = data.html;
                        const incomingCards = Array.from(tempContainer.children);

                        incomingCards.forEach(card => {
                            const videoId = card.getAttribute('data-video-id');
                            const lessonId = card.getAttribute('data-lesson-id');
                            
                            // Check if this card already exists in contentGrid
                            const exists = (videoId && contentGrid.querySelector(`[data-video-id="${videoId}"]`)) ||
                                           (lessonId && contentGrid.querySelector(`[data-lesson-id="${lessonId}"]`));
                            
                            if (!exists) {
                                // If subject filter is active, check visibility
                                if (subjectSlug && subjectSlug !== 'all') {
                                    if (card.getAttribute('data-subject') !== subjectSlug) {
                                        card.style.display = 'none';
                                    }
                                }
                                contentGrid.appendChild(card);
                            }
                        });

                        // Re-initialize video facades for newly added cards
                        if (window.videoFacadeManager && typeof window.videoFacadeManager.initializeCards === 'function') {
                            window.videoFacadeManager.initializeCards();
                        }

                        // Re-check save status for new cards
                        if (typeof initializeAllSaveButtons === 'function') {
                            initializeAllSaveButtons();
                        }
                    }

                    hasMore = data.hasMore;
                    if (!hasMore) {
                        if (loader) loader.style.display = 'none';
                        const sentinel = document.getElementById('scroll-sentinel');
                        if (sentinel) sentinel.style.display = 'none';
                    } else {
                        if (loader) loader.style.display = 'none';
                    }

                    isLoading = false;
                })
                .catch(error => {
                    console.error('Error loading more lessons:', error);
                    if (loader) loader.style.display = 'none';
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
            const searchCloseBtn = document.getElementById('searchCloseBtn') || document.getElementById('searchBackBtn');
            const searchClearBtn = document.getElementById('searchClearBtn');
            const searchBackdropOverlay = document.getElementById('searchBackdropOverlay');
            const filterBar = document.getElementById('filterBar');

            function openSearchMode() {
                if (!filterBar) return;
                document.body.classList.remove('headers-scrolled-hidden');
                filterBar.classList.add('search-active');
                if (searchBackdropOverlay) {
                    searchBackdropOverlay.classList.add('active');
                }
                setTimeout(() => {
                    if (searchInput) {
                        searchInput.focus();
                        if (searchClearBtn) {
                            searchClearBtn.classList.toggle('visible', searchInput.value.trim().length > 0);
                        }
                    }
                }, 100);
            }

            function closeSearchMode(restoreLessons = false) {
                if (!filterBar) return;
                filterBar.classList.remove('search-active');
                if (searchBackdropOverlay) {
                    searchBackdropOverlay.classList.remove('active');
                }
                document.querySelectorAll('.search-autocomplete-dropdown').forEach(d => d.classList.remove('active'));

                if (searchInput) {
                    if (restoreLessons || searchInput.value.trim() === '') {
                        searchInput.value = '';
                        if (typeof restoreOriginalLessons === 'function') {
                            restoreOriginalLessons();
                        }
                    }
                    if (searchClearBtn) {
                        searchClearBtn.classList.remove('visible');
                    }
                    searchInput.blur();
                }
            }

            window.closeMobileSearchMode = closeSearchMode;
            window.openMobileSearchMode = openSearchMode;

            if (mobileSearchToggle) {
                mobileSearchToggle.addEventListener('click', function (e) {
                    e.preventDefault();
                    e.stopPropagation();
                    openSearchMode();
                });
            }

            if (searchCloseBtn) {
                searchCloseBtn.addEventListener('click', function (e) {
                    e.preventDefault();
                    e.stopPropagation();
                    closeSearchMode(true);
                });
            }

            if (searchClearBtn && searchInput) {
                searchClearBtn.addEventListener('click', function (e) {
                    e.preventDefault();
                    e.stopPropagation();
                    searchInput.value = '';
                    searchClearBtn.classList.remove('visible');
                    searchInput.focus();
                    searchInput.dispatchEvent(new Event('input', { bubbles: true }));
                    if (typeof restoreOriginalLessons === 'function') {
                        restoreOriginalLessons();
                    }
                });

                searchInput.addEventListener('input', function () {
                    searchClearBtn.classList.toggle('visible', this.value.trim().length > 0);
                });
            }

            if (searchBackdropOverlay) {
                searchBackdropOverlay.addEventListener('click', function (e) {
                    e.stopPropagation();
                    closeSearchMode(false);
                });
                searchBackdropOverlay.addEventListener('touchstart', function (e) {
                    e.stopPropagation();
                    closeSearchMode(false);
                }, { passive: true });
            }

            document.addEventListener('keydown', function (e) {
                if (e.key === 'Escape' && filterBar && filterBar.classList.contains('search-active')) {
                    closeSearchMode(false);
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

            function isMobilePortrait() {
                // True ONLY for portrait mobile screens (narrow screens where height > width)
                return window.innerWidth <= 768 && window.innerHeight > window.innerWidth;
            }

            function toggleSidebar(e) {
                if (e) {
                    e.preventDefault();
                }
                if (!youtubeSidebar) return;

                if (isMobilePortrait()) {
                    // Mobile Portrait ONLY: slide-out drawer overlay with dark backdrop
                    youtubeSidebar.classList.toggle('mobile-open');
                    if (sidebarOverlay) sidebarOverlay.classList.toggle('active');
                    body.classList.toggle('sidebar-open');

                    if (youtubeSidebar.classList.contains('mobile-open') && sidebarContent) {
                        sidebarContent.scrollTop = 0;
                    }
                } else {
                    // Widescreen & Landscape: behave like full desktop screen
                    youtubeSidebar.classList.remove('mobile-open');
                    if (sidebarOverlay) sidebarOverlay.classList.remove('active');
                    body.classList.remove('sidebar-open');

                    youtubeSidebar.dataset.userToggled = 'true';
                    youtubeSidebar.classList.toggle('collapsed');

                    if (sidebarContent) {
                        sidebarContent.scrollTop = 0;
                    }
                }
            }

            window.toggleSidebar = toggleSidebar;

            if (sidebarToggle) {
                sidebarToggle.removeAttribute('onclick');
                sidebarToggle.removeEventListener('click', toggleSidebar);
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
                if (!isMobilePortrait()) {
                    // Widescreen / Landscape: clear mobile overlay classes
                    youtubeSidebar.classList.remove('mobile-open');
                    if (sidebarOverlay) sidebarOverlay.classList.remove('active');
                    body.classList.remove('sidebar-open');

                    // If rotated to landscape on mobile / short screen, default to collapsed (Screenshot 2)
                    // unless already toggled by user
                    if (window.innerHeight <= 550 && !youtubeSidebar.dataset.userToggled) {
                        youtubeSidebar.classList.add('collapsed');
                    }

                    if (sidebarContent) {
                        sidebarContent.style.maxHeight = '';
                    }
                } else {
                    // Mobile portrait: reset collapsed state
                    youtubeSidebar.classList.remove('collapsed');
                    youtubeSidebar.classList.remove('mobile-open');
                    if (sidebarOverlay) sidebarOverlay.classList.remove('active');
                    body.classList.remove('sidebar-open');

                    if (sidebarContent) {
                        const viewportHeight = window.innerHeight;
                        sidebarContent.style.maxHeight = `${viewportHeight - 64}px`;
                    }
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
                            card.style.display = '';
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
            @guest
            if (window.openGuestTrackingModal) {
                window.openGuestTrackingModal('Sign up for a free account to bookmark and organize your favorite lessons.');
            }
            return;
            @endguest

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
            let isSearching = false;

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

        async function performSearch(query) {
            if (isSearching) return; // Prevent multiple simultaneous searches

            const levelGroup = '{{ $selectedLevelGroup }}';
            const grid = document.querySelector('.content-grid');

            // Find the active search box (desktop or mobile)
            let searchBox = document.querySelector('.search-container .search-box');
            if (!searchBox) {
                searchBox = document.querySelector('#mobileSearchBox');
            }

            if (!grid) return;

            isSearching = true;
            console.log('Starting search for:', query);

            // Add searching indicator
            if (searchBox) {
                searchBox.classList.add('searching');
            }

            // Show loading state
            grid.innerHTML = `
                <div style="grid-column: 1 / -1; text-align: center; padding: 3rem;">
                    <div style="display: inline-block; width: 40px; height: 40px; border: 3px solid rgba(225, 30, 45, 0.3); border-top: 3px solid #E11E2D; border-radius: 50%; animation: spin 1s linear infinite;"></div>
                    <p style="color: var(--gray-600); margin-top: 1rem;">Searching lessons...</p>
                </div>
            `;

            try {
                console.log('Making API request...');
                const response = await fetch(`/api/dashboard/search-lessons?q=${encodeURIComponent(query)}&level_group=${levelGroup}`, {
                    headers: {
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                        'Accept': 'application/json'
                    }
                });

                console.log('API response received:', response.status);
                const data = await response.json();
                console.log('API data:', data);

                if (data.success) {
                    updateLessonGrid(data.lessons, query);
                } else {
                    showSearchError(data.message || 'Search failed. Please try again.');
                }
            } catch (error) {
                console.error('Search error:', error);
                showSearchError('Search failed. Please try again.');
            } finally {
                isSearching = false;
                // Remove searching indicator
                const activeSearchBox = document.querySelector('.search-container .search-box') || document.querySelector('#mobileSearchBox');
                if (activeSearchBox) {
                    activeSearchBox.classList.remove('searching');
                }
                const overlay = document.getElementById('searchBackdropOverlay');
                if (overlay) {
                    overlay.classList.remove('active');
                }
                document.querySelectorAll('.search-autocomplete-dropdown').forEach(d => d.classList.remove('active'));
                const searchClearBtn = document.getElementById('searchClearBtn');
                if (searchClearBtn) {
                    searchClearBtn.classList.toggle('visible', !!(query && query.length > 0));
                }
                console.log('Search completed');
            }
        }

        function escapeHTML(str) {
            if (!str) return '';
            const div = document.createElement('div');
            div.textContent = str;
            return div.innerHTML;
        }

        function updateLessonGrid(lessons, query) {
            const grid = document.querySelector('.content-grid');

            if (!grid) return;

            if (!lessons || lessons.length === 0) {
                grid.innerHTML = `
                    <div style="grid-column: 1 / -1; text-align: center; padding: 3rem;">
                        <svg width="64" height="64" viewBox="0 0 24 24" fill="none" stroke="currentColor" style="color: var(--gray-400); margin-bottom: 1rem;">
                            <circle cx="11" cy="11" r="8"></circle>
                            <path d="m21 21-4.35-4.35"></path>
                            <line x1="13" x2="9" y1="9" y2="13"></line>
                            <line x1="9" x2="13" y1="9" y2="13"></line>
                        </svg>
                        <h3 style="color: var(--gray-600); margin-bottom: 1rem;">No lessons found</h3>
                        <p style="color: var(--gray-500);">No lessons match "<strong>${escapeHTML(query)}</strong>" in your current level.</p>
                        <p style="color: var(--gray-500); margin-top: 1rem;">Try different keywords or check your level selection.</p>
                    </div>
                `;
                return;
            }

            // Render lessons
            let html = '';
            lessons.forEach(lesson => {
                const documentsHtml = lesson.documents_count > 0 ? `
                    <div class="lesson-documents" style="margin-top: 0.5rem; font-size: 0.75rem; color: var(--gray-500);">
                        📄 ${lesson.documents_count} document${lesson.documents_count !== 1 ? 's' : ''}
                    </div>
                ` : '';

                const escapedTitle = escapeHTML(lesson.title);
                const escapedSubject = escapeHTML(lesson.subject);
                const escapedInstructor = escapeHTML(lesson.instructor);

                html += `
                    <div class="lesson-card hover-video-card" 
                        data-lesson-id="${lesson.encoded_id}" 
                        data-video-id="${lesson.id}" 
                        data-subject="${escapedSubject}" 
                        data-title="${escapedTitle}" 
                        data-video-source="${lesson.video_source || 'local'}" 
                        data-vimeo-id="${lesson.vimeo_id || ''}" 
                        data-external-video-id="${lesson.external_video_id || ''}" 
                        data-mux-playback-id="${lesson.mux_playback_id || ''}" 
                        data-duration="${lesson.duration || ''}"
                        data-instructor="${escapedInstructor}"
                        data-year="${lesson.year || ''}"
                        data-video-url="${lesson.video_url || ''}"
                        data-selected-level="${lesson.selected_level || 'primary-lower'}"
                        data-access-level="${lesson.access_info ? lesson.access_info.level : 'full'}"
                        data-upgrade-prompt="${lesson.access_info && lesson.access_info.upgrade_prompt ? JSON.stringify(lesson.access_info.upgrade_prompt).replace(/"/g, '&quot;') : ''}"
                        data-loaded="false">
                        <div class="lesson-thumbnail">
                            <img
                                src="${lesson.thumbnail}"
                                alt="${escapedTitle}"
                                class="video-thumb"
                                loading="lazy"
                                decoding="async"
                            />

                            <div class="video-preview"></div>

                            <div class="lesson-duration">${lesson.duration}</div>

                            <div class="lesson-level-badge">${lesson.level_display}</div>

                            <div class="play-overlay">
                                <div class="play-button">
                                    <svg width="24" height="24" fill="currentColor" viewBox="0 0 24 24">
                                        <path d="M8 5v14l11-7z"/>
                                    </svg>
                                </div>
                            </div>
                        </div>
                        <div class="lesson-info">
                            <h3 class="lesson-title">${escapedTitle}</h3>
                            <div class="lesson-meta">
                                <span class="lesson-subject">(${escapedSubject})</span>
                                <span>${escapedInstructor} | ${lesson.year}</span>
                            </div>
                            ${documentsHtml}
                            <div class="lesson-actions">
                                <button class="action-icon-btn save-btn" title="Save for later" data-lesson-id="${lesson.encoded_id}">
                                    <svg width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                        <path d="M5 5a2 2 0 012-2h10a2 2 0 012 2v16l-7-3.5L5 21V5z"/>
                                    </svg>
                                </button>
                                <a href="${lesson.encoded_quiz_id ? `/quiz/${lesson.encoded_quiz_id}/instructions` : '/quiz'}" class="quiz-primary-btn" title="Take Quiz">
                                    <svg width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                        <path d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                                    </svg>
                                    <span>Take Quiz</span>
                                </a>
                            </div>
                        </div>
                    </div>
                `;
            });

            grid.innerHTML = html;

            // Re-initialize cards and save buttons for the new content
            if (window.videoFacadeManager) {
                window.videoFacadeManager.initializeCards();
            }
            initializeAllSaveButtons();
        }

        function restoreOriginalLessons() {
            const grid = document.querySelector('.content-grid');
            if (grid && originalLessonsHTML) {
                grid.innerHTML = originalLessonsHTML;
                // Re-initialize video cards and save buttons for restored content
                if (window.videoFacadeManager) {
                    window.videoFacadeManager.initializeCards();
                }
                initializeAllSaveButtons();
            }
        }

        function showSearchError(message) {
            const grid = document.querySelector('.content-grid');
            if (grid) {
                grid.innerHTML = `
                    <div style="grid-column: 1 / -1; text-align: center; padding: 3rem;">
                        <svg width="64" height="64" viewBox="0 0 24 24" fill="none" stroke="currentColor" style="color: var(--gray-400); margin-bottom: 1rem;">
                            <circle cx="12" cy="12" r="10"></circle>
                            <path d="m15 9-6 6"></path>
                            <path d="m9 9 6 6"></path>
                        </svg>
                        <h3 style="color: var(--gray-600); margin-bottom: 1rem;">Search Error</h3>
                        <p style="color: var(--gray-500);">${message}</p>
                    </div>
                `;
            }
        }
    </script>
    @include('partials._upgrade_modal')
    @include('components.guest-tracking-prompt-modal')
    @include('components.search-autocomplete')
</body>

</html>
