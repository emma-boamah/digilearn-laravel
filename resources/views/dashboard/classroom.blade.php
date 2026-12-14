<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>Virtual Classroom: {{ $virtualClass->topic ?? 'Live Session' }} - DigiLearn</title>

    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <!-- Google Fonts Inter -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">

    <!-- Fabric.js for HTML5 Vector Whiteboard Canvas -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/fabric.js/5.3.1/fabric.min.js"></script>
    <!-- KaTeX for Real-time LaTeX Math Formulas -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/katex@0.16.9/dist/katex.min.css">
    <script src="https://cdn.jsdelivr.net/npm/katex@0.16.9/dist/katex.min.js"></script>
    <!-- PDF.js for Slide & Lesson Document Presentation -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.min.js"></script>
    <script nonce="{{ request()->attributes->get('csp_nonce') }}">
        if (window.pdfjsLib) {
            window.pdfjsLib.GlobalWorkerOptions.workerSrc = 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.worker.min.js';
        }
    </script>


    <!-- Vite Assets -->
    @vite(['resources/css/app.css', 'resources/js/app.js', 'resources/js/classroom/classroom.js'])

    <style nonce="{{ request()->attributes->get('csp_nonce') }}">
        :root {
            --bg-dark-base: #090d16;
            --bg-dark-surface: #0f172a;
            --bg-dark-elevated: #1e293b;
            --bg-dark-border: #334155;
            --primary-blue: #2677B8;
            --primary-blue-hover: #1e649e;
            --primary-red: #E11E2D;
            --primary-green: #10b981;
            --text-light-main: #f8fafc;
            --text-light-muted: #94a3b8;
        }

        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        body {
            font-family: 'Inter', sans-serif;
            background-color: var(--bg-dark-base);
            color: var(--text-light-main);
            height: 100vh;
            overflow: hidden;
            user-select: none;
        }

        .classroom-root {
            display: flex;
            flex-direction: column;
            height: 100vh;
            width: 100vw;
            background: var(--bg-dark-base);
        }

        /* Top Header Bar */
        .classroom-header {
            height: 60px;
            background: var(--bg-dark-surface);
            border-bottom: 1px solid var(--bg-dark-border);
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 0 1.25rem;
            flex-shrink: 0;
            z-index: 50;
        }

        .header-left {
            display: flex;
            align-items: center;
            gap: 1rem;
        }

        .room-logo {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            text-decoration: none;
            color: var(--text-light-main);
            font-weight: 800;
            font-size: 1.1rem;
        }

        .room-info-pill {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            background: var(--bg-dark-elevated);
            border: 1px solid var(--bg-dark-border);
            padding: 0.35rem 0.75rem;
            border-radius: 8px;
            font-size: 0.8rem;
        }

        .room-topic-title {
            font-weight: 700;
            color: var(--text-light-main);
        }

        .room-id-tag {
            color: var(--text-light-muted);
            font-family: monospace;
            background: rgba(255, 255, 255, 0.06);
            padding: 0.1rem 0.4rem;
            border-radius: 4px;
        }

        /* Stage Selector Center Tabs */
        .stage-tabs {
            display: flex;
            align-items: center;
            gap: 0.35rem;
            background: var(--bg-dark-elevated);
            border: 1px solid var(--bg-dark-border);
            padding: 0.25rem;
            border-radius: 10px;
        }

        .stage-tab-btn {
            display: inline-flex;
            align-items: center;
            gap: 0.45rem;
            background: transparent;
            border: none;
            color: var(--text-light-muted);
            padding: 0.35rem 0.85rem;
            border-radius: 7px;
            font-size: 0.82rem;
            font-weight: 700;
            cursor: pointer;
            transition: all 0.15s ease;
        }

        .stage-tab-btn.active {
            background: var(--primary-blue);
            color: #ffffff;
            box-shadow: 0 2px 6px rgba(38, 119, 184, 0.3);
        }

        .stage-tab-btn:hover:not(.active) {
            color: #ffffff;
            background: rgba(255, 255, 255, 0.05);
        }

        .header-right {
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }

        .live-status-badge {
            display: inline-flex;
            align-items: center;
            gap: 0.4rem;
            background: rgba(225, 30, 45, 0.15);
            border: 1px solid rgba(225, 30, 45, 0.3);
            color: var(--primary-red);
            padding: 0.3rem 0.65rem;
            border-radius: 20px;
            font-size: 0.75rem;
            font-weight: 800;
            letter-spacing: 0.04em;
        }

        .pulse-dot {
            width: 7px;
            height: 7px;
            background: var(--primary-red);
            border-radius: 50%;
            animation: pulseAnimation 1.5s infinite;
        }

        @keyframes pulseAnimation {
            0% { transform: scale(0.9); opacity: 0.7; }
            50% { transform: scale(1.3); opacity: 1; }
            100% { transform: scale(0.9); opacity: 0.7; }
        }

        .btn-leave-room {
            background: var(--primary-red);
            color: #ffffff;
            border: none;
            padding: 0.45rem 0.95rem;
            border-radius: 8px;
            font-size: 0.82rem;
            font-weight: 700;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 0.4rem;
            transition: all 0.15s ease;
        }

        .btn-leave-room:hover {
            background: #b91c1c;
            transform: translateY(-1px);
        }

        /* Classroom Body: Main Stage + Right Drawer */
        .classroom-body {
            display: flex;
            flex: 1;
            height: calc(100vh - 60px - 70px);
            overflow: hidden;
            position: relative;
        }

        .main-stage-area {
            flex: 1;
            display: flex;
            flex-direction: column;
            background: var(--bg-dark-base);
            position: relative;
            overflow: hidden;
        }

        /* Stage 1: Interactive Whiteboard */
        .whiteboard-stage-wrapper {
            flex: 1;
            position: relative;
            display: flex;
            background: #1e293b;
            overflow: hidden;
        }

        .whiteboard-floating-toolbar {
            position: absolute;
            top: 1rem;
            left: 1rem;
            background: var(--bg-dark-surface);
            border: 1px solid var(--bg-dark-border);
            border-radius: 12px;
            padding: 0.5rem;
            display: flex;
            flex-direction: column;
            gap: 0.4rem;
            z-index: 40;
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.4);
            backdrop-filter: blur(8px);
        }

        .wb-tool-btn {
            width: 38px;
            height: 38px;
            border-radius: 8px;
            background: transparent;
            border: none;
            color: var(--text-light-muted);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1rem;
            cursor: pointer;
            transition: all 0.15s ease;
        }

        .wb-tool-btn:hover {
            background: var(--bg-dark-elevated);
            color: #ffffff;
        }

        .wb-tool-btn.active {
            background: var(--primary-blue);
            color: #ffffff;
        }

        .wb-divider-h {
            height: 1px;
            background: var(--bg-dark-border);
            margin: 0.25rem 0;
        }

        /* Color Palette Popover / Strip */
        .color-palette-strip {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 0.35rem;
            padding: 0.25rem 0;
        }

        .color-dot-choice {
            width: 16px;
            height: 16px;
            border-radius: 50%;
            border: 2px solid transparent;
            cursor: pointer;
            transition: transform 0.15s ease;
        }

        .color-dot-choice.active {
            border-color: #ffffff;
            transform: scale(1.2);
        }

        #whiteboard-container {
            flex: 1;
            width: 100%;
            height: 100%;
            background: #ffffff;
            cursor: crosshair;
            overflow: hidden;
            position: relative;
        }

        /* Stage 2: Video Grid Gallery */
        .video-grid-stage {
            flex: 1;
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(320px, 1fr));
            gap: 1rem;
            padding: 1rem;
            background: var(--bg-dark-base);
            overflow-y: auto;
            align-content: center;
        }

        .video-feed-card {
            background: var(--bg-dark-surface);
            border: 1px solid var(--bg-dark-border);
            border-radius: 14px;
            aspect-ratio: 16 / 9;
            position: relative;
            overflow: hidden;
            display: flex;
            align-items: center;
            justify-content: center;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.3);
        }

        .video-feed-element {
            width: 100%;
            height: 100%;
            object-fit: cover;
            background: #000000;
        }

        .video-avatar-fallback {
            width: 72px;
            height: 72px;
            border-radius: 50%;
            background: var(--primary-blue);
            color: #ffffff;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.8rem;
            font-weight: 800;
        }

        .video-user-badge {
            position: absolute;
            bottom: 0.75rem;
            left: 0.75rem;
            background: rgba(15, 23, 42, 0.85);
            backdrop-filter: blur(4px);
            border: 1px solid rgba(255, 255, 255, 0.1);
            color: #ffffff;
            padding: 0.25rem 0.65rem;
            border-radius: 6px;
            font-size: 0.75rem;
            font-weight: 700;
            display: flex;
            align-items: center;
            gap: 0.4rem;
        }

        /* Stage 3: Screen Share Stage */
        .screen-share-stage {
            flex: 1;
            display: flex;
            align-items: center;
            justify-content: center;
            background: #000000;
            position: relative;
        }

        #screen-video-feed {
            max-width: 100%;
            max-height: 100%;
            object-fit: contain;
        }

        /* Right Drawer / Sidebar */
        .classroom-sidebar-drawer {
            width: 360px;
            background: var(--bg-dark-surface);
            border-left: 1px solid var(--bg-dark-border);
            display: flex;
            flex-direction: column;
            flex-shrink: 0;
            z-index: 40;
            transition: width 0.2s ease;
        }

        .sidebar-nav-tabs {
            height: 48px;
            border-bottom: 1px solid var(--bg-dark-border);
            display: flex;
            align-items: center;
            padding: 0 0.5rem;
            background: var(--bg-dark-elevated);
        }

        .sidebar-tab-btn {
            flex: 1;
            background: transparent;
            border: none;
            color: var(--text-light-muted);
            font-size: 0.78rem;
            font-weight: 700;
            padding: 0.6rem 0.25rem;
            border-radius: 6px;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 0.35rem;
            transition: all 0.15s ease;
        }

        .sidebar-tab-btn.active {
            background: var(--bg-dark-surface);
            color: var(--primary-blue);
        }

        .sidebar-tab-content-area {
            flex: 1;
            overflow-y: auto;
            padding: 1rem;
            display: flex;
            flex-direction: column;
        }

        /* Chat Panel */
        .chat-messages-scroll {
            flex: 1;
            overflow-y: auto;
            display: flex;
            flex-direction: column;
            gap: 0.75rem;
            padding-right: 0.25rem;
        }

        .chat-bubble {
            background: var(--bg-dark-elevated);
            border: 1px solid var(--bg-dark-border);
            border-radius: 10px;
            padding: 0.65rem 0.85rem;
            font-size: 0.84rem;
            line-height: 1.4;
            animation: chatBubblePop 0.18s cubic-bezier(0.22, 1, 0.36, 1);
        }

        @keyframes chatBubblePop {
            from { opacity: 0; transform: translateY(6px) scale(0.98); }
            to { opacity: 1; transform: translateY(0) scale(1); }
        }

        .chat-msg-emoji-only {
            font-size: 1.85rem;
            line-height: 1.25;
            letter-spacing: 0.04em;
        }

        .chat-bubble-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 0.25rem;
            font-size: 0.75rem;
        }

        .chat-sender-name {
            font-weight: 700;
            color: var(--primary-blue);
        }

        .chat-time {
            color: var(--text-light-muted);
            font-size: 0.7rem;
        }

        .chat-system-msg {
            text-align: center;
            font-size: 0.75rem;
            color: var(--text-light-muted);
            background: rgba(255, 255, 255, 0.04);
            padding: 0.35rem 0.6rem;
            border-radius: 6px;
            margin: 0.2rem 0;
        }

        .chat-composer-wrap {
            position: relative;
            margin-top: 0.75rem;
            padding-top: 0.75rem;
            border-top: 1px solid var(--bg-dark-border);
        }

        .chat-input-row {
            display: flex;
            align-items: center;
            gap: 0.45rem;
        }

        .chat-text-input {
            flex: 1;
            min-width: 0;
            background: var(--bg-dark-elevated);
            border: 1px solid var(--bg-dark-border);
            border-radius: 8px;
            padding: 0.55rem 0.75rem;
            color: var(--text-light-main);
            font-size: 0.85rem;
            outline: none;
        }

        .chat-text-input:focus {
            border-color: var(--primary-blue);
        }

        .btn-chat-emoji {
            background: var(--bg-dark-elevated);
            color: var(--text-light-muted);
            border: 1px solid var(--bg-dark-border);
            border-radius: 8px;
            width: 36px;
            height: 36px;
            flex-shrink: 0;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1rem;
            cursor: pointer;
            transition: all 0.15s ease;
        }

        .btn-chat-emoji:hover,
        .btn-chat-emoji.active {
            color: #fbbf24;
            border-color: rgba(251, 191, 36, 0.5);
            background: rgba(251, 191, 36, 0.1);
        }

        .btn-chat-send {
            background: var(--primary-blue);
            color: #ffffff;
            border: none;
            border-radius: 8px;
            width: 36px;
            height: 36px;
            flex-shrink: 0;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
        }

        .emoji-picker-popover {
            position: absolute;
            bottom: calc(100% + 0.5rem);
            right: 0;
            left: 0;
            background: var(--bg-dark-elevated);
            border: 1px solid #334155;
            border-radius: 12px;
            padding: 0.65rem;
            box-shadow: 0 14px 32px rgba(0, 0, 0, 0.45);
            z-index: 60;
        }

        .emoji-picker-tabs {
            display: flex;
            gap: 0.35rem;
            margin-bottom: 0.5rem;
            padding-bottom: 0.45rem;
            border-bottom: 1px solid var(--bg-dark-border);
        }

        .emoji-picker-tab {
            flex: 1;
            background: transparent;
            border: none;
            color: var(--text-light-muted);
            font-size: 0.72rem;
            font-weight: 700;
            padding: 0.3rem 0.4rem;
            border-radius: 6px;
            cursor: pointer;
            transition: all 0.15s ease;
        }

        .emoji-picker-tab.active {
            background: rgba(38, 119, 184, 0.25);
            color: #93c5fd;
        }

        .emoji-picker-grid {
            display: grid;
            grid-template-columns: repeat(6, minmax(0, 1fr));
            gap: 0.25rem;
        }

        .emoji-picker-cell {
            background: transparent;
            border: none;
            border-radius: 8px;
            height: 36px;
            font-size: 1.2rem;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            transition: transform 0.12s ease, background-color 0.12s ease;
        }

        .emoji-picker-cell:hover {
            background: rgba(255, 255, 255, 0.08);
            transform: scale(1.16);
        }

        /* Floating Live Classroom Reactions Overlay */
        .floating-reactions-layer {
            position: absolute;
            left: 1.25rem;
            bottom: 1rem;
            width: 240px;
            height: 240px;
            pointer-events: none;
            overflow: visible;
            z-index: 45;
        }

        .floating-reaction-bubble {
            position: absolute;
            bottom: 0;
            display: inline-flex;
            align-items: center;
            gap: 0.35rem;
            background: rgba(15, 23, 42, 0.85);
            border: 1px solid rgba(148, 163, 184, 0.25);
            backdrop-filter: blur(8px);
            -webkit-backdrop-filter: blur(8px);
            padding: 0.3rem 0.65rem 0.3rem 0.45rem;
            border-radius: 9999px;
            box-shadow: 0 8px 20px rgba(0, 0, 0, 0.35);
            animation: floatReactionUp 2.1s cubic-bezier(0.22, 1, 0.36, 1) forwards;
            white-space: nowrap;
        }

        .floating-reaction-emoji {
            font-size: 1.3rem;
            line-height: 1;
        }

        .floating-reaction-sender {
            font-size: 0.72rem;
            font-weight: 700;
            color: #e2e8f0;
            max-width: 110px;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        @keyframes floatReactionUp {
            0% {
                opacity: 0;
                transform: translateY(10px) scale(0.7);
            }
            15% {
                opacity: 1;
                transform: translateY(-20px) scale(1.08);
            }
            75% {
                opacity: 1;
                transform: translateY(-130px) scale(1);
            }
            100% {
                opacity: 0;
                transform: translateY(-185px) scale(0.92);
            }
        }

        .dock-reaction-wrap {
            position: relative;
            display: inline-flex;
        }

        .reaction-tray-popover {
            position: absolute;
            bottom: calc(100% + 0.65rem);
            left: 50%;
            transform: translateX(-50%);
            background: var(--bg-dark-elevated);
            border: 1px solid #334155;
            border-radius: 9999px;
            padding: 0.35rem 0.5rem;
            display: flex;
            align-items: center;
            gap: 0.25rem;
            box-shadow: 0 12px 28px rgba(0, 0, 0, 0.45);
            z-index: 65;
        }

        .reaction-tray-btn {
            background: transparent;
            border: none;
            width: 38px;
            height: 38px;
            border-radius: 50%;
            font-size: 1.28rem;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            transition: transform 0.14s ease, background-color 0.14s ease;
        }

        .reaction-tray-btn:hover {
            background: rgba(255, 255, 255, 0.1);
            transform: scale(1.22) translateY(-2px);
        }

        @media (prefers-reduced-motion: reduce) {
            .chat-bubble {
                animation: none;
            }
            .floating-reaction-bubble {
                animation: none;
                bottom: 0.5rem;
            }
        }

        @media (max-width: 720px) {
            .classroom-control-dock {
                justify-content: flex-start;
                overflow-x: auto;
                gap: 0.5rem;
                padding: 0 0.75rem;
                scrollbar-width: none;
            }
            .classroom-control-dock::-webkit-scrollbar {
                display: none;
            }
            .dock-btn {
                min-width: 60px;
                padding: 0.4rem 0.65rem;
                flex-shrink: 0;
            }
            .reaction-tray-popover {
                position: fixed;
                bottom: 78px;
                left: 50%;
            }
        }

        /* Participants Panel */
        .participant-card-item {
            display: flex;
            align-items: center;
            justify-content: space-between;
            background: var(--bg-dark-elevated);
            border: 1px solid var(--bg-dark-border);
            padding: 0.65rem 0.85rem;
            border-radius: 8px;
            margin-bottom: 0.5rem;
        }

        .participant-left {
            display: flex;
            align-items: center;
            gap: 0.6rem;
        }

        .participant-avatar-initial {
            width: 30px;
            height: 30px;
            border-radius: 50%;
            background: var(--primary-blue);
            color: #ffffff;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 700;
            font-size: 0.78rem;
        }

        .participant-name-txt {
            font-size: 0.84rem;
            font-weight: 700;
            color: var(--text-light-main);
        }

        .participant-role-tag {
            font-size: 0.68rem;
            background: rgba(38, 119, 184, 0.15);
            color: var(--primary-blue);
            padding: 0.1rem 0.35rem;
            border-radius: 4px;
            margin-left: 0.3rem;
        }

        /* Math & Formulas Tool Panel */
        .math-tool-box {
            display: flex;
            flex-direction: column;
            gap: 0.75rem;
        }

        .math-input-area {
            width: 100%;
            background: var(--bg-dark-elevated);
            border: 1px solid var(--bg-dark-border);
            border-radius: 8px;
            padding: 0.65rem;
            color: var(--text-light-main);
            font-family: monospace;
            font-size: 0.85rem;
            resize: vertical;
            outline: none;
        }

        .math-preview-card {
            background: #ffffff;
            color: #0f172a;
            border-radius: 8px;
            padding: 1rem;
            min-height: 60px;
            display: flex;
            align-items: center;
            justify-content: center;
            overflow-x: auto;
        }

        .btn-insert-formula {
            background: var(--primary-blue);
            color: #ffffff;
            border: none;
            padding: 0.6rem 1rem;
            border-radius: 8px;
            font-weight: 700;
            font-size: 0.82rem;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 0.45rem;
        }

        /* Bottom Control Dock */
        .classroom-control-dock {
            height: 70px;
            background: var(--bg-dark-surface);
            border-top: 1px solid var(--bg-dark-border);
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 0.85rem;
            padding: 0 1rem;
            flex-shrink: 0;
            z-index: 50;
        }

        .dock-btn {
            display: inline-flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            gap: 0.25rem;
            background: var(--bg-dark-elevated);
            border: 1px solid var(--bg-dark-border);
            color: var(--text-light-main);
            padding: 0.45rem 0.95rem;
            border-radius: 10px;
            font-size: 0.72rem;
            font-weight: 700;
            cursor: pointer;
            transition: all 0.15s ease;
            min-width: 68px;
        }

        .dock-btn i {
            font-size: 1.15rem;
        }

        .dock-btn:hover {
            background: #273549;
            border-color: #475569;
            transform: translateY(-1px);
        }

        .dock-btn.btn-active-danger {
            background: var(--primary-red);
            border-color: var(--primary-red);
            color: #ffffff;
        }

        .dock-btn.btn-active-blue {
            background: var(--primary-blue);
            border-color: var(--primary-blue);
            color: #ffffff;
        }

        .dock-btn.btn-active-green {
            background: var(--primary-green);
            border-color: var(--primary-green);
            color: #ffffff;
        }

        @media (max-width: 900px) {
            .classroom-sidebar-drawer {
                position: absolute;
                right: 0;
                top: 0;
                bottom: 0;
                width: 320px;
                box-shadow: -10px 0 25px rgba(0, 0, 0, 0.5);
            }
        }
    </style>
</head>
@php
    $classroomConfig = [
        'roomId' => $virtualClass->room_id,
        'user' => [
            'id' => auth()->id(),
            'name' => auth()->user()->name,
            'role' => $isHost ? 'tutor' : (auth()->user()->role ?? (auth()->user()->tutorProfile ? 'tutor' : 'student')),
        ],
        'isTutor' => (bool) $isHost,
        'topic' => $virtualClass->topic ?? 'Interactive Session',
        'gradeLevel' => $virtualClass->grade_level ?? 'All Grades',
        'isLocked' => (bool) $virtualClass->is_locked,
        'isEnded' => $virtualClass->isEnded(),
        'startedAt' => ($virtualClass->started_at ?? $virtualClass->start_time ?? now())->toIso8601String(),
        'leaveRedirectUrl' => auth()->user()->tutorProfile ? route('tutors.classroom.hub') : route('dashboard.join-class'),
        'iceServers' => $iceServers ?? [],
        'initialMessages' => $initialMessages ?? [],
        'initialMaterials' => $initialMaterials ?? [],
        'whiteboardState' => $whiteboardState ?? null,
    ];
@endphp
<script type="application/json" id="classroom-config">@json($classroomConfig, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT)</script>
<body x-data="virtualClassroom(JSON.parse(document.getElementById('classroom-config').textContent))">
    <div class="classroom-root">
        <!-- Session Ended Overlay -->
        <div x-show="isEnded" style="position: fixed; inset: 0; background: rgba(9, 13, 22, 0.94); z-index: 100; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 1rem; text-align: center; padding: 2rem;">
            <div style="width: 72px; height: 72px; border-radius: 50%; background: rgba(225, 30, 45, 0.15); display: flex; align-items: center; justify-content: center;">
                <i class="fa-solid fa-flag-checkered" style="font-size: 1.8rem; color: var(--primary-red);"></i>
            </div>
            <h2 style="font-size: 1.45rem; font-weight: 800; color: #ffffff;">This Classroom Session Has Ended</h2>
            <p style="color: var(--text-light-muted); max-width: 420px; font-size: 0.92rem;">The host closed this meeting room. You can return to your dashboard or bookings to review upcoming sessions.</p>
            <a :href="leaveRedirectUrl" style="background: var(--primary-blue); color: #ffffff; padding: 0.7rem 1.4rem; border-radius: 10px; font-weight: 700; text-decoration: none;">
                Return to Classroom Hub
            </a>
        </div>

        <!-- 1. Top Header -->
        <header class="classroom-header">
            <div class="header-left">
                <a :href="leaveRedirectUrl" class="room-logo">
                    <img src="{{ asset('images/shoutoutgh-logo.png') }}" alt="DigiLearn" style="height: 28px;">
                </a>
                <div class="room-info-pill">
                    <i class="fa-solid fa-graduation-cap" style="color: var(--primary-blue);"></i>
                    <span class="room-topic-title" x-text="topic"></span>
                    <span class="room-id-tag">#<span x-text="roomId"></span></span>
                </div>
            </div>

            <!-- Stage View Selector Tabs -->
            <div class="stage-tabs">
                <button type="button" class="stage-tab-btn" :class="{ 'active': activeStage === 'whiteboard' }" @click="setStage('whiteboard')">
                    <i class="fa-solid fa-chalkboard"></i>
                    <span>Whiteboard</span>
                </button>
                <button type="button" class="stage-tab-btn" :class="{ 'active': activeStage === 'video-grid' }" @click="setStage('video-grid')">
                    <i class="fa-solid fa-table-cells"></i>
                    <span>Video Gallery</span>
                </button>
                <button type="button" class="stage-tab-btn" :class="{ 'active': activeStage === 'screen-share' }" @click="setStage('screen-share')">
                    <i class="fa-solid fa-display"></i>
                    <span>Shared Screen</span>
                </button>
            </div>

            <div class="header-right" style="display: flex; align-items: center; gap: 0.6rem;">
                <span style="font-size: 0.78rem; font-family: monospace; color: var(--text-light-muted); background: var(--bg-dark-elevated); padding: 0.3rem 0.6rem; border-radius: 6px;" x-text="sessionElapsed"></span>
                <div class="live-status-badge" :style="connectionStatus === 'offline' ? 'opacity: 0.65;' : ''">
                    <span class="pulse-dot" :style="connectionStatus === 'connected' ? 'background: #10b981;' : (connectionStatus === 'offline' ? 'background: #ef4444;' : 'background: #f59e0b;')"></span>
                    <span x-text="connectionStatus === 'connected' ? 'LIVE' : (connectionStatus === 'offline' ? 'OFFLINE' : 'SYNCING')"></span>
                </div>
                <button type="button" @click="copyInviteLink()" title="Copy Invite Link" style="background: var(--bg-dark-elevated); color: var(--text-light-main); border: 1px solid var(--bg-dark-border); padding: 0.42rem 0.7rem; border-radius: 8px; font-size: 0.78rem; font-weight: 700; cursor: pointer;">
                    <i class="fa-regular fa-copy"></i> Invite
                </button>
                <template x-if="isTutor">
                    <button type="button" @click="toggleRoomLock()" :title="isLocked ? 'Unlock Room' : 'Lock Room'" style="background: var(--bg-dark-elevated); color: var(--text-light-main); border: 1px solid var(--bg-dark-border); padding: 0.42rem 0.7rem; border-radius: 8px; font-size: 0.78rem; font-weight: 700; cursor: pointer;">
                        <i class="fa-solid" :class="isLocked ? 'fa-lock text-amber-400' : 'fa-lock-open'"></i>
                        <span x-text="isLocked ? 'Locked' : 'Lock'"></span>
                    </button>
                </template>
                <template x-if="isTutor">
                    <button type="button" @click="endSessionForAll()" style="background: var(--primary-red); color: #ffffff; border: none; padding: 0.44rem 0.85rem; border-radius: 8px; font-size: 0.78rem; font-weight: 700; cursor: pointer;">
                        <i class="fa-solid fa-power-off"></i> End Class
                    </button>
                </template>
                <button type="button" class="btn-leave-room" @click="leaveClassroom()">
                    <i class="fa-solid fa-right-from-bracket"></i>
                    <span>Leave</span>
                </button>
            </div>
        </header>

        <!-- Media Permission / Fallback Notice -->
        <div x-show="mediaNotice" style="background: rgba(245, 158, 11, 0.14); border-bottom: 1px solid rgba(245, 158, 11, 0.35); color: #fde68a; padding: 0.45rem 1.25rem; font-size: 0.82rem; display: flex; align-items: center; justify-content: space-between; gap: 1rem;">
            <span><i class="fa-solid fa-triangle-exclamation" style="margin-right: 0.4rem;"></i> <span x-text="mediaNotice"></span></span>
            <button type="button" @click="retryLocalMedia()" style="background: #f59e0b; color: #0f172a; border: none; padding: 0.25rem 0.75rem; border-radius: 6px; font-weight: 700; font-size: 0.75rem; cursor: pointer;">Retry Mic / Camera</button>
        </div>

        <!-- 2. Main Body (Stage + Sidebar) -->
        <div class="classroom-body">
            <!-- Stage Center -->
            <main class="main-stage-area">
                <!-- STAGE A: Interactive Whiteboard -->
                <div class="whiteboard-stage-wrapper" x-show="activeStage === 'whiteboard'">
                    <!-- Floating Whiteboard Toolbar -->
                    <div class="whiteboard-floating-toolbar">
                        <button type="button" class="wb-tool-btn" :class="{ 'active': activeWhiteboardTool === 'select' }" @click="selectTool('select')" title="Select / Move">
                            <i class="fa-solid fa-arrow-pointer"></i>
                        </button>
                        <button type="button" class="wb-tool-btn" :class="{ 'active': activeWhiteboardTool === 'pen' }" @click="selectTool('pen')" title="Draw Pen">
                            <i class="fa-solid fa-pencil"></i>
                        </button>
                        <button type="button" class="wb-tool-btn" :class="{ 'active': activeWhiteboardTool === 'highlighter' }" @click="selectTool('highlighter')" title="Highlighter">
                            <i class="fa-solid fa-highlighter"></i>
                        </button>
                        <button type="button" class="wb-tool-btn" :class="{ 'active': activeWhiteboardTool === 'rect' }" @click="selectTool('rect')" title="Rectangle">
                            <i class="fa-regular fa-square"></i>
                        </button>
                        <button type="button" class="wb-tool-btn" :class="{ 'active': activeWhiteboardTool === 'circle' }" @click="selectTool('circle')" title="Circle">
                            <i class="fa-regular fa-circle"></i>
                        </button>
                        <button type="button" class="wb-tool-btn" :class="{ 'active': activeWhiteboardTool === 'line' }" @click="selectTool('line')" title="Line">
                            <i class="fa-solid fa-minus"></i>
                        </button>
                        <button type="button" class="wb-tool-btn" :class="{ 'active': activeWhiteboardTool === 'text' }" @click="selectTool('text')" title="Add Text">
                            <i class="fa-solid fa-font"></i>
                        </button>
                        <button type="button" class="wb-tool-btn" :class="{ 'active': activeWhiteboardTool === 'eraser' }" @click="selectTool('eraser')" title="Eraser">
                            <i class="fa-solid fa-eraser"></i>
                        </button>

                        <div class="wb-divider-h"></div>

                        <!-- Color Palette -->
                        <div class="color-palette-strip">
                            <div class="color-dot-choice" style="background: #2677B8;" :class="{ 'active': whiteboardColor === '#2677B8' }" @click="setWhiteboardColor('#2677B8')"></div>
                            <div class="color-dot-choice" style="background: #E11E2D;" :class="{ 'active': whiteboardColor === '#E11E2D' }" @click="setWhiteboardColor('#E11E2D')"></div>
                            <div class="color-dot-choice" style="background: #10b981;" :class="{ 'active': whiteboardColor === '#10b981' }" @click="setWhiteboardColor('#10b981')"></div>
                            <div class="color-dot-choice" style="background: #f59e0b;" :class="{ 'active': whiteboardColor === '#f59e0b' }" @click="setWhiteboardColor('#f59e0b')"></div>
                            <div class="color-dot-choice" style="background: #7c3aed;" :class="{ 'active': whiteboardColor === '#7c3aed' }" @click="setWhiteboardColor('#7c3aed')"></div>
                            <div class="color-dot-choice" style="background: #0f172a;" :class="{ 'active': whiteboardColor === '#0f172a' }" @click="setWhiteboardColor('#0f172a')"></div>
                        </div>

                        <div class="wb-divider-h"></div>

                        <!-- Undo / Redo / Clear -->
                        <button type="button" class="wb-tool-btn" @click="undoWhiteboard()" title="Undo">
                            <i class="fa-solid fa-rotate-left"></i>
                        </button>
                        <button type="button" class="wb-tool-btn" @click="redoWhiteboard()" title="Redo">
                            <i class="fa-solid fa-rotate-right"></i>
                        </button>
                        <button type="button" class="wb-tool-btn" @click="clearWhiteboard()" title="Clear Canvas" style="color: var(--primary-red);">
                            <i class="fa-solid fa-trash-can"></i>
                        </button>

                        <template x-if="hasPdfLoaded">
                            <div style="display: flex; align-items: center; gap: 0.25rem;">
                                <div class="wb-divider-h"></div>
                                <button type="button" class="wb-tool-btn" @click="prevPdfPage()" :disabled="pdfCurrentPage <= 1" title="Previous Slide">
                                    <i class="fa-solid fa-chevron-left"></i>
                                </button>
                                <span style="font-size: 0.72rem; font-weight: 700; color: var(--text-light-main); padding: 0 0.3rem;" x-text="`${pdfCurrentPage}/${pdfTotalPages}`"></span>
                                <button type="button" class="wb-tool-btn" @click="nextPdfPage()" :disabled="pdfCurrentPage >= pdfTotalPages" title="Next Slide">
                                    <i class="fa-solid fa-chevron-right"></i>
                                </button>
                            </div>
                        </template>
                    </div>

                    <!-- Canvas Container -->
                    <div id="whiteboard-container">
                        <canvas id="whiteboard-canvas"></canvas>
                    </div>
                </div>

                <!-- STAGE B: Video Grid Gallery -->
                <div class="video-grid-stage" x-show="activeStage === 'video-grid'" id="remote-videos-grid">
                    <!-- Local Self Preview Tile -->
                    <div class="video-feed-card">
                        <video id="local-video-preview" autoplay playsinline muted class="video-feed-element" x-show="!isVideoMuted"></video>
                        <div class="video-avatar-fallback" x-show="isVideoMuted">
                            <span x-text="(currentUser.name || 'U').charAt(0).toUpperCase()"></span>
                        </div>
                        <div class="video-user-badge">
                            <i class="fa-solid" :class="isAudioMuted ? 'fa-microphone-slash text-red-500' : 'fa-microphone text-green-500'"></i>
                            <span>You (<span x-text="currentUser.name"></span>)</span>
                            <template x-if="isHandRaised">
                                <span style="color: #fbbf24;">&#9995;</span>
                            </template>
                        </div>
                    </div>

                    <!-- Remote Participant Video Tiles -->
                    <template x-for="peer in remoteParticipants" :key="peer.id">
                        <div class="video-feed-card" :id="'peer-video-wrap-' + peer.id">
                            <video :id="'peer-video-' + peer.id" autoplay playsinline class="video-feed-element" x-show="remoteStreams[peer.id] && !isUserVideoMuted(peer.id)"></video>
                            <div class="video-avatar-fallback" x-show="!remoteStreams[peer.id] || isUserVideoMuted(peer.id)">
                                <span x-text="(peer.avatar_initial || (peer.name || 'P').charAt(0)).toUpperCase()"></span>
                            </div>
                            <div class="video-user-badge">
                                <i class="fa-solid" :class="isUserAudioMuted(peer.id) ? 'fa-microphone-slash text-red-500' : 'fa-microphone text-green-500'"></i>
                                <span x-text="peer.name"></span>
                                <template x-if="peer.is_tutor">
                                    <span style="background: rgba(38, 119, 184, 0.35); color: #93c5fd; padding: 0.1rem 0.35rem; border-radius: 4px; font-size: 0.65rem;">HOST</span>
                                </template>
                                <template x-if="hasRaisedHand(peer.id)">
                                    <span style="color: #fbbf24;">&#9995;</span>
                                </template>
                            </div>
                        </div>
                    </template>
                </div>

                <!-- STAGE C: Screen Share Stage -->
                <div class="screen-share-stage" x-show="activeStage === 'screen-share'">
                    <!-- Active screen share feed (local or remote presenter) -->
                    <video id="screen-video-feed" autoplay playsinline x-show="isScreenSharing || remotePresenterId" style="max-width: 100%; max-height: 100%; object-fit: contain;"></video>

                    <!-- Empty state: no one is sharing yet -->
                    <div x-show="!isScreenSharing && !remotePresenterId" style="display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 1.25rem; text-align: center; padding: 2rem;">
                        <div style="width: 80px; height: 80px; border-radius: 50%; background: rgba(38, 119, 184, 0.12); display: flex; align-items: center; justify-content: center;">
                            <i class="fa-solid fa-display" style="font-size: 2rem; color: var(--primary-blue);"></i>
                        </div>
                        <div>
                            <p style="font-size: 1.1rem; font-weight: 700; color: var(--text-light-main); margin-bottom: 0.35rem;">No Screen Being Shared</p>
                            <p style="font-size: 0.85rem; color: var(--text-light-muted); max-width: 340px;">Share your screen to present slides, demonstrate software, or show your browser to other participants.</p>
                        </div>
                        <button type="button" @click="toggleScreenShare()" style="background: var(--primary-blue); color: #fff; border: none; padding: 0.65rem 1.5rem; border-radius: 10px; font-weight: 700; font-size: 0.88rem; cursor: pointer; display: flex; align-items: center; gap: 0.5rem; transition: background 0.15s ease;">
                            <i class="fa-solid fa-arrow-up-from-bracket"></i>
                            <span>Start Sharing Your Screen</span>
                        </button>
                    </div>
                </div>

                <!-- Live Floating Reactions Overlay -->
                <div class="floating-reactions-layer" aria-live="polite">
                    <template x-for="rx in floatingReactions" :key="rx.id">
                        <div class="floating-reaction-bubble" :style="'left: ' + rx.offsetPct + '%;'">
                            <span class="floating-reaction-emoji" x-text="rx.emoji"></span>
                            <span class="floating-reaction-sender" x-text="rx.senderName"></span>
                        </div>
                    </template>
                </div>
            </main>

            <!-- Right Drawer / Sidebar -->
            <aside class="classroom-sidebar-drawer" x-show="isSidebarOpen">
                <div class="sidebar-nav-tabs">
                    <button type="button" class="sidebar-tab-btn" :class="{ 'active': activeSidebarTab === 'chat' }" @click="activeSidebarTab = 'chat'">
                        <i class="fa-regular fa-comments"></i>
                        <span>Chat</span>
                    </button>
                    <button type="button" class="sidebar-tab-btn" :class="{ 'active': activeSidebarTab === 'participants' }" @click="activeSidebarTab = 'participants'">
                        <i class="fa-solid fa-users"></i>
                        <span>Class (<span x-text="participants.length"></span>)</span>
                    </button>
                    <button type="button" class="sidebar-tab-btn" :class="{ 'active': activeSidebarTab === 'materials' }" @click="activeSidebarTab = 'materials'">
                        <i class="fa-solid fa-file-pdf"></i>
                        <span>Materials</span>
                    </button>
                    <button type="button" class="sidebar-tab-btn" :class="{ 'active': activeSidebarTab === 'math' }" @click="activeSidebarTab = 'math'">
                        <i class="fa-solid fa-square-root-variable"></i>
                        <span>Math</span>
                    </button>
                </div>

                <div class="sidebar-tab-content-area">
                    <!-- Tab 1: Live Chat -->
                    <div x-show="activeSidebarTab === 'chat'" style="display: flex; flex-direction: column; height: 100%;">
                        <div class="chat-messages-scroll" id="chat-messages-container">
                            <div class="chat-system-msg">
                                <i class="fa-solid fa-shield-halved"></i> Welcome to the classroom session.
                            </div>
                            <template x-for="msg in messages" :key="msg.id">
                                <div>
                                    <template x-if="msg.is_system">
                                        <div class="chat-system-msg" x-text="msg.content"></div>
                                    </template>
                                    <template x-if="!msg.is_system">
                                        <div class="chat-bubble">
                                            <div class="chat-bubble-header">
                                                <span class="chat-sender-name" x-text="msg.user_name"></span>
                                                <span class="chat-time" x-text="msg.created_at"></span>
                                            </div>
                                            <div style="color: var(--text-light-main);" :class="{ 'chat-msg-emoji-only': isEmojiOnlyMessage(msg.content) }" x-text="msg.content"></div>
                                        </div>
                                    </template>
                                </div>
                            </template>
                        </div>
                        <div class="chat-composer-wrap" @click.outside="showChatEmojiPicker = false">
                            <div class="emoji-picker-popover" x-show="showChatEmojiPicker" x-transition.opacity.duration.150ms>
                                <div class="emoji-picker-tabs">
                                    <button type="button" class="emoji-picker-tab" :class="{ 'active': activeEmojiCategory === 'classroom' }" @click="activeEmojiCategory = 'classroom'">Classroom</button>
                                    <button type="button" class="emoji-picker-tab" :class="{ 'active': activeEmojiCategory === 'expressions' }" @click="activeEmojiCategory = 'expressions'">Faces</button>
                                    <button type="button" class="emoji-picker-tab" :class="{ 'active': activeEmojiCategory === 'study' }" @click="activeEmojiCategory = 'study'">Study</button>
                                </div>
                                <div class="emoji-picker-grid">
                                    <template x-for="emoji in (emojiCategories[activeEmojiCategory] || [])" :key="emoji">
                                        <button type="button" class="emoji-picker-cell" @click="insertEmojiToChat(emoji)" x-text="emoji"></button>
                                    </template>
                                </div>
                            </div>
                            <div class="chat-input-row">
                                <input type="text" class="chat-text-input" x-ref="chatInput" placeholder="Type message..." x-model="newMessage" @keydown.enter="sendMessage()">
                                <button type="button" class="btn-chat-emoji" :class="{ 'active': showChatEmojiPicker }" @click="toggleChatEmojiPicker()" title="Insert Emoji" aria-label="Insert Emoji">
                                    <i class="fa-regular fa-face-smile"></i>
                                </button>
                                <button type="button" class="btn-chat-send" @click="sendMessage()" title="Send Message" aria-label="Send Message">
                                    <i class="fa-solid fa-paper-plane"></i>
                                </button>
                            </div>
                        </div>
                    </div>

                    <!-- Tab 2: Participants -->
                    <div x-show="activeSidebarTab === 'participants'">
                        <template x-if="isTutor && remoteParticipants.length > 0">
                            <div style="margin-bottom: 0.75rem; display: flex; justify-content: flex-end;">
                                <button type="button" @click="muteAllParticipants()" style="background: var(--bg-dark-elevated); color: var(--text-light-main); border: 1px solid var(--bg-dark-border); padding: 0.35rem 0.7rem; border-radius: 6px; font-size: 0.74rem; font-weight: 700; cursor: pointer;">
                                    <i class="fa-solid fa-microphone-slash"></i> Mute All Students
                                </button>
                            </div>
                        </template>
                        <template x-for="user in participants" :key="user.id">
                            <div class="participant-card-item">
                                <div class="participant-left">
                                    <div class="participant-avatar-initial" x-text="user.avatar_initial || user.name.charAt(0)"></div>
                                    <div>
                                        <span class="participant-name-txt" x-text="user.name"></span>
                                        <span class="participant-role-tag" x-text="user.is_tutor ? 'Host / Tutor' : user.role"></span>
                                    </div>
                                </div>
                                <div style="display: flex; align-items: center; gap: 0.45rem;">
                                    <template x-if="hasRaisedHand(user.id)">
                                        <span title="Hand Raised" style="color: #fbbf24; font-size: 0.85rem;">&#9995;</span>
                                    </template>
                                    <i class="fa-solid" :class="isUserAudioMuted(user.id) ? 'fa-microphone-slash text-red-500' : 'fa-microphone text-green-500'" style="font-size: 0.85rem;"></i>
                                    <template x-if="isTutor && Number(user.id) !== Number(currentUser.id)">
                                        <div style="display: flex; gap: 0.25rem;">
                                            <button type="button" @click="muteParticipant(user.id)" title="Mute Participant" style="background: transparent; border: 1px solid var(--bg-dark-border); color: var(--text-light-muted); border-radius: 4px; padding: 0.15rem 0.35rem; font-size: 0.7rem; cursor: pointer;">
                                                <i class="fa-solid fa-volume-xmark"></i>
                                            </button>
                                            <button type="button" @click="kickParticipant(user)" title="Remove from Room" style="background: transparent; border: 1px solid rgba(225, 30, 45, 0.4); color: #fca5a5; border-radius: 4px; padding: 0.15rem 0.35rem; font-size: 0.7rem; cursor: pointer;">
                                                <i class="fa-solid fa-user-slash"></i>
                                            </button>
                                        </div>
                                    </template>
                                </div>
                            </div>
                        </template>
                    </div>

                    <!-- Tab 3: Materials & PDF Slide Dropper -->
                    <div x-show="activeSidebarTab === 'materials'">
                        <div style="margin-bottom: 1rem;">
                            <label style="display: block; font-size: 0.8rem; font-weight: 700; margin-bottom: 0.4rem;">Upload Lesson Slide / PDF</label>
                            <input type="file" accept=".pdf,.png,.jpg,.jpeg" @change="uploadMaterial($event)" style="font-size: 0.78rem; color: var(--text-light-muted);">
                        </div>
                        <template x-for="mat in uploadedMaterials" :key="mat.url">
                            <div class="participant-card-item">
                                <span x-text="mat.filename" style="font-size: 0.82rem; overflow: hidden; text-overflow: ellipsis;"></span>
                                <div style="display: flex; align-items: center; gap: 0.45rem;">
                                    <button type="button" @click="openMaterialOnBoard(mat)" title="Present on Whiteboard" style="background: var(--primary-blue); color: #fff; border: none; border-radius: 5px; padding: 0.2rem 0.45rem; font-size: 0.7rem; cursor: pointer;">
                                        Present
                                    </button>
                                    <a :href="mat.url" target="_blank" style="color: var(--primary-blue); font-size: 0.8rem;"><i class="fa-solid fa-arrow-up-right-from-square"></i></a>
                                </div>
                            </div>
                        </template>
                    </div>

                    <!-- Tab 4: LaTeX Math Formula Helper -->
                    <div x-show="activeSidebarTab === 'math'">
                        <div class="math-tool-box">
                            <label style="font-size: 0.8rem; font-weight: 700;">LaTeX Equation Editor</label>
                            <textarea class="math-input-area" rows="3" x-model="mathInput" @input="updateMathPreview()"></textarea>

                            <label style="font-size: 0.75rem; color: var(--text-light-muted);">Live KaTeX Rendered Preview:</label>
                            <div class="math-preview-card" x-html="mathPreviewHtml"></div>

                            <button type="button" class="btn-insert-formula" @click="insertMathOntoWhiteboard()">
                                <i class="fa-solid fa-stamp"></i>
                                <span>Place on Whiteboard</span>
                            </button>
                        </div>
                    </div>
                </div>
            </aside>
        </div>

        <!-- 3. Bottom Control Dock -->
        <footer class="classroom-control-dock">
            <!-- Mute Audio -->
            <button type="button" class="dock-btn" :class="{ 'btn-active-danger': isAudioMuted }" @click="toggleAudio()">
                <i class="fa-solid" :class="isAudioMuted ? 'fa-microphone-slash' : 'fa-microphone'"></i>
                <span x-text="isAudioMuted ? 'Unmute' : 'Mute'"></span>
            </button>

            <!-- Video Camera -->
            <button type="button" class="dock-btn" :class="{ 'btn-active-danger': isVideoMuted }" @click="toggleVideo()">
                <i class="fa-solid" :class="isVideoMuted ? 'fa-video-slash' : 'fa-video'"></i>
                <span x-text="isVideoMuted ? 'Start Video' : 'Stop Video'"></span>
            </button>

            <!-- Screen Share -->
            <button type="button" class="dock-btn" :class="{ 'btn-active-blue': isScreenSharing }" @click="toggleScreenShare()">
                <i class="fa-solid fa-display"></i>
                <span x-text="isScreenSharing ? 'Stop Share' : 'Share Screen'"></span>
            </button>

            <!-- Whiteboard Toggle -->
            <button type="button" class="dock-btn" :class="{ 'btn-active-blue': activeStage === 'whiteboard' }" @click="setStage('whiteboard')">
                <i class="fa-solid fa-chalkboard"></i>
                <span>Whiteboard</span>
            </button>

            <!-- Live Reactions -->
            <div class="dock-reaction-wrap" @click.outside="showReactionPicker = false">
                <div class="reaction-tray-popover" x-show="showReactionPicker" x-transition.opacity.duration.150ms>
                    <template x-for="rxEmoji in quickReactions" :key="rxEmoji">
                        <button type="button" class="reaction-tray-btn" @click="sendQuickReaction(rxEmoji)" x-text="rxEmoji" :title="'React with ' + rxEmoji"></button>
                    </template>
                </div>
                <button type="button" class="dock-btn" :class="{ 'btn-active-blue': showReactionPicker }" @click="toggleReactionPicker()">
                    <i class="fa-regular fa-face-smile-beam"></i>
                    <span>React</span>
                </button>
            </div>

            <!-- Raise Hand -->
            <button type="button" class="dock-btn" :class="{ 'btn-active-green': isHandRaised }" @click="toggleHandRaise()">
                <i class="fa-solid fa-hand"></i>
                <span x-text="isHandRaised ? 'Hand Raised' : 'Raise Hand'"></span>
            </button>

            <!-- Toggle Drawer -->
            <button type="button" class="dock-btn" @click="isSidebarOpen = !isSidebarOpen">
                <i class="fa-solid fa-bars-staggered"></i>
                <span x-text="isSidebarOpen ? 'Hide Panel' : 'Show Panel'"></span>
            </button>
        </footer>
    </div>
</body>
</html>
