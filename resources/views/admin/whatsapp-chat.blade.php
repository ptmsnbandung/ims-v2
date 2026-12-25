@extends('layouts.app')

@section('title', 'Live Chat WhatsApp Business - IMS')
@section('page_title', 'Live Chat WhatsApp Business')
@section('no_footer', true)

@section('content')
<style>
    [x-cloak] { display: none !important; }
    html, body {
        overflow: hidden !important;
        height: 100% !important;
    }
    .wa-shell {
        width: 100%;
        height: calc(100vh - var(--wa-nav-h, 64px));
        height: calc(100dvh - var(--wa-nav-h, 64px));
        max-height: calc(100dvh - var(--wa-nav-h, 64px));
        min-height: 0;
        background: #ffffff;
        border: 0;
        border-radius: 0;
        overflow: hidden;
        transition: all 0.22s cubic-bezier(0.16, 1, 0.3, 1);
    }
    .wa-shell.wa-fullscreen {
        position: fixed !important;
        inset: 0 !important;
        z-index: 60 !important;
        width: 100vw !important;
        height: 100vh !important;
        height: 100dvh !important;
        min-height: 100dvh !important;
        max-height: 100dvh !important;
        margin: 0 !important;
        border-radius: 0 !important;
        border: 0 !important;
    }
    @keyframes waThreadEnter {
        from { opacity: 0; transform: translateX(14px); }
        to   { opacity: 1; transform: translateX(0); }
    }
    .wa-thread-enter {
        animation: waThreadEnter 0.22s cubic-bezier(0.16, 1, 0.3, 1);
    }
    .dark .wa-shell {
        background: #111b21;
        border-color: #334155;
        box-shadow: 0 16px 40px rgba(0, 0, 0, 0.45);
    }

    /* Slim Custom Scrollbar (override global theme scrollbar) */
    .wa-scroll {
        scrollbar-width: auto !important;
        scrollbar-color: auto !important;
    }
    .wa-scroll::-webkit-scrollbar { width: 4px !important; height: 4px !important; }
    .wa-scroll::-webkit-scrollbar-track { background: transparent !important; }
    .wa-scroll::-webkit-scrollbar-thumb { background: rgba(16, 185, 129, 0.55) !important; border-radius: 999px !important; border: 0 !important; }
    .wa-scroll::-webkit-scrollbar-thumb:hover { background: rgba(16, 185, 129, 0.85) !important; }
    .wa-scroll::-webkit-scrollbar-button { display: none !important; width: 0 !important; height: 0 !important; }
    .wa-no-scrollbar { scrollbar-width: none; -ms-overflow-style: none; }
    .wa-no-scrollbar::-webkit-scrollbar { display: none !important; }

    /* Far-Left WhatsApp-Style Icon Rail (White on Desktop -> Teal Bottom Nav on Mobile) */
    .wa-rail {
        width: 64px;
        flex-shrink: 0;
        background: #ffffff;
        border-right: 1px solid #cbd5e1;
        padding: 14px 0 14px 0;
    }
    .dark .wa-rail {
        background: linear-gradient(180deg, #111b21 0%, #0b141a 100%);
        border-right-color: #222e35;
    }
    .wa-rail-items {
        display: flex;
        flex-direction: column;
        align-items: center;
        gap: 10px;
    }
    .wa-rail-btn {
        position: relative;
        width: 42px;
        height: 42px;
        border-radius: 13px;
        border: 1px solid transparent;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        color: #64748b;
        transition: all 0.18s cubic-bezier(0.16, 1, 0.3, 1);
    }
    .wa-rail-btn:hover {
        background: #f1f5f9;
        color: #0f172a;
    }
    .wa-rail-btn.wa-rail-active {
        background: #ecfdf5;
        border-color: #a7f3d0;
        color: #047857;
        box-shadow: 0 2px 8px rgba(16, 185, 129, 0.14);
    }
    .wa-rail-btn.wa-rail-active::before {
        content: "";
        position: absolute;
        left: -11px;
        top: 50%;
        transform: translateY(-50%);
        width: 3px;
        height: 20px;
        border-radius: 0 4px 4px 0;
        background: #10b981;
        box-shadow: 0 0 8px rgba(16, 185, 129, 0.45);
    }
    .dark .wa-rail-btn {
        color: #94a3b8;
    }
    .dark .wa-rail-btn:hover {
        background: rgba(255, 255, 255, 0.08);
        color: #f8fafc;
    }
    .dark .wa-rail-btn.wa-rail-active {
        background: rgba(16, 185, 129, 0.18);
        border-color: rgba(52, 211, 153, 0.4);
        color: #34d399;
    }
    .wa-rail-label {
        display: none;
        font-size: 10px;
        font-weight: 600;
        line-height: 1.1;
        margin-top: 3px;
        white-space: nowrap;
    }
    .wa-rail-profile {
        position: relative;
        width: 38px;
        height: 38px;
        border-radius: 9999px;
        overflow: hidden;
        border: 2px solid #10b981;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        background: linear-gradient(135deg, #0d9488 0%, #059669 100%);
        color: #ffffff;
        font-size: 11px;
        font-weight: 700;
        box-shadow: 0 2px 8px rgba(15, 23, 42, 0.12);
        transition: border-color 0.18s ease, transform 0.18s ease, box-shadow 0.18s ease;
        flex-shrink: 0;
    }
    .wa-rail-profile:hover {
        border-color: #059669;
        transform: scale(1.06);
        box-shadow: 0 4px 12px rgba(16, 185, 129, 0.28);
    }
    .wa-rail-profile-wrap {
        position: relative;
        display: inline-flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        text-decoration: none;
        color: #64748b;
        padding-top: 12px;
        border-top: 1px solid #e2e8f0;
        width: 40px;
    }
    .dark .wa-rail-profile-wrap {
        border-top-color: rgba(255, 255, 255, 0.10);
        color: #94a3b8;
    }
    .wa-rail-profile-wrap:hover {
        color: #0f172a;
    }
    .dark .wa-rail-profile-wrap:hover {
        color: #ffffff;
    }
    .wa-rail-badge {
        position: absolute;
        top: -6px;
        right: -8px;
        min-width: 18px;
        height: 18px;
        padding: 0 5px;
        border-radius: 999px;
        background: #25d366;
        color: #032b35;
        font-size: 10px;
        font-weight: 800;
        line-height: 18px;
        text-align: center;
        box-shadow: 0 2px 6px rgba(37, 211, 102, 0.45);
    }

    /* Left Sidebar */
    .wa-sidebar {
        width: 350px;
        flex-shrink: 0;
        background: #ffffff;
        border-right: 1px solid #cbd5e1;
    }
    @media (max-width: 1023px) {
        .wa-shell {
            position: fixed !important;
            top: var(--wa-nav-h, 58px) !important;
            left: 0 !important;
            right: 0 !important;
            bottom: 0 !important;
            width: 100vw !important;
            height: auto !important;
            max-height: none !important;
            flex-direction: column !important;
            z-index: 30;
        }
        .wa-shell.wa-fullscreen {
            top: 0 !important;
            z-index: 60 !important;
        }
        .wa-sidebar {
            order: 1;
            width: 100%;
            flex: 1 1 0%;
            min-width: 0;
            min-height: 0;
            border-right: 0;
        }
        .wa-canvas {
            order: 1;
            width: 100%;
            flex: 1 1 0%;
            min-height: 0;
        }
        .wa-sidebar-footer {
            display: none !important;
        }
        .wa-rail {
            order: 2;
            width: 100% !important;
            height: auto !important;
            min-height: 62px !important;
            padding: 6px 6px calc(6px + env(safe-area-inset-bottom, 0px)) 6px !important;
            flex-direction: row !important;
            justify-content: space-around !important;
            align-items: center !important;
            background: linear-gradient(180deg, #032b35 0%, #043845 55%, #03252e 100%);
            border-right: 0 !important;
            border-top: 1px solid rgba(255, 255, 255, 0.12);
            box-shadow: 0 -4px 16px rgba(3, 43, 53, 0.25);
            z-index: 20;
        }
        .dark .wa-rail {
            background: linear-gradient(180deg, #111b21 0%, #0b141a 100%);
            border-top-color: #222e35;
            box-shadow: 0 -4px 16px rgba(0, 0, 0, 0.45);
        }
        .wa-rail-items {
            display: contents !important;
        }
        .wa-rail-btn {
            width: auto !important;
            min-width: 58px;
            height: 48px !important;
            padding: 0 10px;
            border-radius: 12px !important;
            flex-direction: column;
            color: rgba(203, 213, 225, 0.8);
        }
        .wa-rail-btn:hover {
            background: rgba(255, 255, 255, 0.10);
            color: #ffffff;
        }
        .wa-rail-btn.wa-rail-active {
            background: linear-gradient(135deg, rgba(16, 185, 129, 0.28) 0%, rgba(20, 184, 166, 0.22) 100%);
            border-color: rgba(52, 211, 153, 0.45);
            color: #6ee7b7;
        }
        .wa-rail-btn.wa-rail-active::before {
            left: 50%;
            top: -5px;
            transform: translateX(-50%);
            width: 22px;
            height: 3px;
            border-radius: 0 0 4px 4px;
            background: #34d399;
        }
        .wa-rail-label {
            display: block !important;
        }
        .wa-rail-profile {
            width: 24px !important;
            height: 24px !important;
            font-size: 9px !important;
        }
        .wa-rail-profile-wrap {
            display: none !important;
        }
    }
    .dark .wa-sidebar {
        background: #111b21;
        border-right-color: #334155;
    }

    .wa-sidebar-header {
        height: 64px;
        background: linear-gradient(115deg, #032b35 0%, #054859 55%, #076c7e 100%);
        color: #ffffff;
    }
    .wa-sidebar-footer {
        background: #f8fafc;
        border-top: 1px solid #e2e8f0;
        color: #64748b;
    }
    .dark .wa-sidebar-footer {
        background: #0b141a !important;
        border-top-color: #222e35 !important;
        color: #94a3b8 !important;
    }

    .wa-brand-icon {
        background: linear-gradient(135deg, #25d366 0%, #059669 100%);
        color: #ffffff;
        box-shadow: 0 4px 14px rgba(37, 211, 102, 0.35);
    }

    .wa-chat-header {
        position: relative;
        z-index: 30;
        height: 64px;
        flex-shrink: 0;
        background: #ffffff;
        border-bottom: 1px solid #cbd5e1;
    }
    .dark .wa-chat-header {
        background: #182229;
        border-bottom-color: #334155;
    }

    .wa-avatar {
        background: linear-gradient(135deg, #0ea5e9 0%, #0284c7 100%);
        color: #ffffff;
        box-shadow: 0 2px 8px rgba(2, 132, 199, 0.22);
    }
    .wa-avatar-wa {
        background: linear-gradient(135deg, #10b981 0%, #047857 100%);
        color: #ffffff;
        box-shadow: 0 2px 8px rgba(5, 150, 105, 0.24);
    }

    .wa-search {
        background: #f1f5f9;
        border: 1px solid #e2e8f0;
        color: #0f172a;
        transition: all 0.18s ease;
    }
    .wa-search:focus {
        background: #ffffff;
        border-color: #10b981;
        box-shadow: 0 0 0 3px rgba(16, 185, 129, 0.14);
        outline: none;
    }
    .dark .wa-search {
        background: #202c33;
        border-color: #2a3942;
        color: #f1f5f9;
    }
    .dark .wa-search:focus {
        background: #182229;
        border-color: #10b981;
    }

    .wa-pill {
        background: #f1f5f9;
        color: #475569;
        border: 1px solid transparent;
        transition: all 0.15s ease;
    }
    .wa-pill:hover { background: #e2e8f0; }
    .wa-pill-active {
        background: #d1fae5;
        color: #065f46;
        border: 1px solid #a7f3d0;
    }
    .dark .wa-pill { background: #202c33; color: #94a3b8; }
    .dark .wa-pill:hover { background: #2a3942; }
    .dark .wa-pill-active {
        background: rgba(16, 185, 129, 0.18);
        color: #34d399;
        border-color: rgba(16, 185, 129, 0.35);
    }

    .wa-conv-item {
        border-left: 3px solid transparent;
        transition: background-color 0.14s ease;
        outline: none;
        -webkit-touch-callout: none;
        user-select: none;
    }
    .wa-conv-item:focus { outline: none; }
    .wa-conv-item:hover { background: #f8fafc; }
    .wa-conv-active {
        background: #ecfdf5 !important;
        border-left-color: #10b981 !important;
    }
    .dark .wa-conv-item:hover { background: #182229; }
    .dark .wa-conv-active {
        background: #202c33 !important;
        border-left-color: #10b981 !important;
    }
    .wa-conv-menu-trigger {
        opacity: 0;
        pointer-events: none;
        transition: opacity 0.14s ease, background-color 0.14s ease;
    }
    .wa-conv-row:hover .wa-conv-menu-trigger,
    .wa-conv-menu-trigger.is-open {
        opacity: 1;
        pointer-events: auto;
    }
    @media (hover: none), (max-width: 1023px) {
        .wa-conv-menu-trigger {
            display: none !important;
        }
    }

    /* Authentic WhatsApp-Style Subtle Doodle Wallpaper Texture */
    .wa-canvas {
        background-color: var(--wa-bg-light, #efeae2);
        background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='220' height='220' viewBox='0 0 220 220'%3E%3Cg fill='none' stroke='%230f172a' stroke-opacity='0.065' stroke-width='1.5' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='M24 28h22a6 6 0 0 1 6 6v12a6 6 0 0 1-6 6H33l-7 6v-6h-2a6 6 0 0 1-6-6V34a6 6 0 0 1 6-6z'/%3E%3Cpath d='M104 26l16 7-16 7 3-7-3-7z'/%3E%3Ccircle cx='178' cy='38' r='11'/%3E%3Cpath d='M174 36h.01M182 36h.01M174 42c2 2 6 2 8 0'/%3E%3Cpath d='M32 108c4-5 12-5 16 0M36 113c2-3 6-3 8 0M40 118h.01'/%3E%3Cpath d='M110 98l3 6 7 1-5 5 1 7-6-3-6 3 1-7-5-5 7-1 3-6z'/%3E%3Crect x='166' y='96' width='24' height='18' rx='3'/%3E%3Cpath d='M166 100l12 8 12-8'/%3E%3Cpath d='M28 176l7-7a5 5 0 0 1 7 7l-10 10a3 3 0 0 1-4-4l9-9'/%3E%3Cpath d='M98 174a10 10 0 0 1 20 0c0 6-10 14-10 14s-10-8-10-14z'/%3E%3Ccircle cx='108' cy='174' r='3'/%3E%3Cpath d='M168 178c0-6 5-11 11-11s11 5 11 11-5 11-11 11h-11v-11z'/%3E%3Cpath d='M175 178h8M175 182h5'/%3E%3Cpath d='M70 64l5 5M75 64l-5 5M144 68a4 4 0 1 0 0 .01M72 146a4 4 0 1 0 0 .01M146 142l5 5M151 142l-5 5'/%3E%3C/g%3E%3C/svg%3E");
        background-size: 220px 220px;
        transition: background-color 0.25s ease;
    }
    .dark .wa-canvas {
        background-color: var(--wa-bg-dark, #0b141a);
        background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='220' height='220' viewBox='0 0 220 220'%3E%3Cg fill='none' stroke='%23ffffff' stroke-opacity='0.055' stroke-width='1.5' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='M24 28h22a6 6 0 0 1 6 6v12a6 6 0 0 1-6 6H33l-7 6v-6h-2a6 6 0 0 1-6-6V34a6 6 0 0 1 6-6z'/%3E%3Cpath d='M104 26l16 7-16 7 3-7-3-7z'/%3E%3Ccircle cx='178' cy='38' r='11'/%3E%3Cpath d='M174 36h.01M182 36h.01M174 42c2 2 6 2 8 0'/%3E%3Cpath d='M32 108c4-5 12-5 16 0M36 113c2-3 6-3 8 0M40 118h.01'/%3E%3Cpath d='M110 98l3 6 7 1-5 5 1 7-6-3-6 3 1-7-5-5 7-1 3-6z'/%3E%3Crect x='166' y='96' width='24' height='18' rx='3'/%3E%3Cpath d='M166 100l12 8 12-8'/%3E%3Cpath d='M28 176l7-7a5 5 0 0 1 7 7l-10 10a3 3 0 0 1-4-4l9-9'/%3E%3Cpath d='M98 174a10 10 0 0 1 20 0c0 6-10 14-10 14s-10-8-10-14z'/%3E%3Ccircle cx='108' cy='174' r='3'/%3E%3Cpath d='M168 178c0-6 5-11 11-11s11 5 11 11-5 11-11 11h-11v-11z'/%3E%3Cpath d='M175 178h8M175 182h5'/%3E%3Cpath d='M70 64l5 5M75 64l-5 5M144 68a4 4 0 1 0 0 .01M72 146a4 4 0 1 0 0 .01M146 142l5 5M151 142l-5 5'/%3E%3C/g%3E%3C/svg%3E");
        background-size: 220px 220px;
    }
    .wa-canvas.wa-canvas-no-doodle,
    .dark .wa-canvas.wa-canvas-no-doodle {
        background-image: none !important;
    }

    .wa-date-pill {
        background: rgba(255, 255, 255, 0.92);
        backdrop-filter: blur(8px);
        color: #475569;
        border: 1px solid rgba(15, 23, 42, 0.06);
        box-shadow: 0 1px 4px rgba(15, 23, 42, 0.05);
    }
    .dark .wa-date-pill {
        background: rgba(24, 34, 41, 0.9);
        color: #cbd5e1;
        border-color: rgba(255, 255, 255, 0.06);
    }

    /* Bubbles with Speech Tail */
    .wa-bubble {
        position: relative;
        min-width: 74px;
        max-width: min(74%, 520px);
        padding: 7px 11px 5px 11px;
        font-size: 13.5px;
        line-height: 1.45;
        word-break: break-word;
    }
    .wa-msg-text {
        display: block;
        white-space: pre-wrap;
        text-align: left;
    }
    .wa-msg-meta {
        display: flex;
        align-items: center;
        justify-content: flex-end;
        gap: 4px;
        margin-top: 2px;
        font-size: 10px;
        line-height: 1;
    }
    .wa-bubble-in {
        background: #ffffff;
        color: #111b21;
        border: 1px solid #d5dde5;
        border-radius: 12px 12px 12px 12px;
        box-shadow: 0 1px 2px rgba(11, 20, 26, 0.08);
    }
    .wa-bubble-in.wa-tail {
        border-top-left-radius: 2px;
    }
    .wa-bubble-in.wa-tail::before {
        content: "";
        position: absolute;
        top: 0;
        left: -7px;
        width: 8px;
        height: 12px;
        background: #ffffff;
        clip-path: polygon(100% 0, 0 0, 100% 100%);
    }
    .dark .wa-bubble-in {
        background: #202c33;
        color: #e9edef;
        box-shadow: 0 1px 2px rgba(0, 0, 0, 0.28);
    }
    .dark .wa-bubble-in.wa-tail::before {
        background: #202c33;
    }

    .wa-bubble-out {
        background: var(--wa-bubble-light, #d9fdd3);
        color: #111b21;
        border-radius: 12px 12px 12px 12px;
        box-shadow: 0 1px 1.5px rgba(11, 20, 26, 0.12);
    }
    .wa-bubble-out.wa-tail {
        border-top-right-radius: 2px;
    }
    .wa-bubble-out.wa-tail::after {
        content: "";
        position: absolute;
        top: 0;
        right: -7px;
        width: 8px;
        height: 12px;
        background: var(--wa-bubble-light, #d9fdd3);
        clip-path: polygon(0 0, 100% 0, 0 100%);
    }
    .dark .wa-bubble-out {
        background: var(--wa-bubble-dark, #005c4b);
        color: #e9edef;
        box-shadow: 0 1px 2px rgba(0, 0, 0, 0.28);
    }
    .dark .wa-bubble-out.wa-tail::after {
        background: var(--wa-bubble-dark, #005c4b);
    }

    /* Floating WhatsApp-Style Composer */
    .wa-composer-bar {
        flex-shrink: 0;
        background: transparent;
        border-top: 0;
        padding: 4px 14px 12px 14px;
    }
    .dark .wa-composer-bar {
        background: transparent;
        border-top: 0;
    }

    .wa-composer-pill {
        background: #ffffff;
        border: 1px solid rgba(148, 163, 184, 0.45);
        border-radius: 26px;
        box-shadow: 0 4px 16px rgba(15, 23, 42, 0.09), 0 1px 3px rgba(15, 23, 42, 0.06);
        transition: all 0.16s ease;
    }
    .wa-composer-pill:focus-within {
        border-color: #10b981;
        box-shadow: 0 6px 20px rgba(16, 185, 129, 0.16), 0 0 0 3px rgba(16, 185, 129, 0.14);
    }
    .dark .wa-composer-pill {
        background: #202c33;
        border-color: #334155;
        box-shadow: 0 4px 16px rgba(0, 0, 0, 0.35);
    }
    .dark .wa-composer-pill:focus-within {
        border-color: #10b981;
    }

    .wa-composer-input {
        background: transparent !important;
        border: 0 !important;
        box-shadow: none !important;
        color: #111b21;
        outline: none !important;
    }
    .dark .wa-composer-input {
        background: transparent !important;
        color: #e9edef !important;
    }
    .dark .wa-composer-input {
        color: #f8fafc;
    }

    .wa-slash-popover {
        position: absolute;
        bottom: calc(100% + 10px);
        left: 0;
        right: 0;
        background: #ffffff;
        border: 1px solid #cbd5e1;
        border-radius: 16px;
        box-shadow: 0 12px 32px rgba(15, 23, 42, 0.16);
        z-index: 45;
        overflow: hidden;
    }
    .dark .wa-slash-popover {
        background: #202c33;
        border-color: #334155;
        box-shadow: 0 14px 36px rgba(0, 0, 0, 0.45);
    }

    .wa-emoji-popover {
        position: absolute;
        bottom: calc(100% + 10px);
        left: 0;
        width: min(310px, calc(100vw - 32px));
        background: #ffffff;
        border: 1px solid #cbd5e1;
        border-radius: 16px;
        box-shadow: 0 12px 32px rgba(15, 23, 42, 0.16);
        z-index: 40;
        overflow: hidden;
    }
    .dark .wa-emoji-popover {
        background: #202c33;
        border-color: #334155;
        box-shadow: 0 14px 36px rgba(0, 0, 0, 0.45);
    }
    .wa-media-grid {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 10px;
        padding: 12px;
    }

    .wa-emoji-grid {
        display: grid;
        grid-template-columns: repeat(7, minmax(0, 1fr));
        gap: 4px;
        padding: 10px;
        max-height: 200px;
        overflow-y: auto;
    }
    .wa-emoji-btn {
        width: 100%;
        height: 36px;
        border-radius: 8px;
        font-size: 20px;
        line-height: 1;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        transition: transform 0.1s ease, background-color 0.12s ease;
    }
    .wa-emoji-btn:hover {
        background: #f1f5f9;
        transform: scale(1.16);
    }
    .dark .wa-emoji-btn:hover {
        background: #2a3942;
    }

    .wa-modal-card {
        width: 100%;
        max-width: 720px;
        max-height: 90vh;
        display: flex;
        flex-direction: column;
    }
    .wa-modal-body {
        padding: 20px 24px;
        overflow-y: auto;
        flex: 1 1 auto;
    }
    .wa-modal-grid {
        display: grid;
        grid-template-columns: 220px minmax(0, 1fr);
        gap: 20px;
        align-items: start;
    }
    .wa-modal-row2 {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 12px;
    }
    @media (max-width: 767px) {
        .wa-modal-grid, .wa-modal-row2 {
            grid-template-columns: 1fr;
        }
    }

    .wa-attach-btn {
        color: #64748b;
        transition: color 0.14s ease, background-color 0.14s ease;
    }
    .wa-attach-btn:hover {
        color: #059669;
        background: rgba(16, 185, 129, 0.10);
    }
    .dark .wa-attach-btn {
        color: #94a3b8;
    }
    .dark .wa-attach-btn:hover {
        color: #34d399;
        background: rgba(16, 185, 129, 0.16);
    }

    .wa-send-btn {
        background: linear-gradient(135deg, #25d366 0%, #059669 100%);
        color: #ffffff;
        box-shadow: 0 4px 12px rgba(16, 185, 129, 0.32);
        transition: transform 0.12s ease, background 0.15s ease, color 0.15s ease, box-shadow 0.15s ease;
    }
    .wa-send-btn:hover:not(:disabled) {
        transform: translateY(-1px);
        box-shadow: 0 6px 16px rgba(16, 185, 129, 0.42);
    }
    .wa-send-btn:disabled {
        background: #e2e8f0;
        color: #94a3b8;
        cursor: not-allowed;
        box-shadow: none;
    }
    .dark .wa-send-btn:disabled {
        background: #1e293b;
        color: #64748b;
    }

    .wa-unread-badge {
        background: #25d366;
        color: #ffffff;
    }
    .wa-tick-muted { color: #667781; }
    .dark .wa-tick-muted { color: rgba(233, 237, 239, 0.65); }
    .wa-tick-read { color: #0284c7; }
    .dark .wa-tick-read { color: #53bdeb; }

    /* Auto-Reply Switch & Day Picker */
    .wa-switch {
        position: relative;
        width: 38px;
        height: 22px;
        border-radius: 9999px;
        background: #cbd5e1;
        transition: background-color 0.18s ease;
        cursor: pointer;
        flex-shrink: 0;
        border: none;
        padding: 0;
    }
    .dark .wa-switch { background: #334155; }
    .wa-switch-on { background: #10b981 !important; }
    .wa-switch-thumb {
        position: absolute;
        top: 2px;
        left: 2px;
        width: 18px;
        height: 18px;
        border-radius: 9999px;
        background: #ffffff;
        box-shadow: 0 1px 3px rgba(0, 0, 0, 0.2);
        transition: transform 0.18s ease;
    }
    .wa-switch-on .wa-switch-thumb { transform: translateX(16px); }

    .wa-day-grid {
        display: grid;
        grid-template-columns: repeat(7, minmax(0, 1fr));
        gap: 4px;
    }
    .wa-day-btn {
        height: 28px;
        border-radius: 8px;
        font-size: 10px;
        font-weight: 700;
        border: 1px solid #e2e8f0;
        background: #f8fafc;
        color: #64748b;
        cursor: pointer;
        transition: all 0.14s ease;
    }
    .dark .wa-day-btn {
        border-color: #334155;
        background: #1e293b;
        color: #94a3b8;
    }
    .wa-day-btn-on {
        background: #d1fae5 !important;
        color: #065f46 !important;
        border-color: #6ee7b7 !important;
    }
    .dark .wa-day-btn-on {
        background: rgba(16, 185, 129, 0.22) !important;
        color: #34d399 !important;
        border-color: rgba(16, 185, 129, 0.45) !important;
    }
    .wa-rail-dot {
        position: absolute;
        top: -2px;
        right: -3px;
        width: 9px;
        height: 9px;
        border-radius: 9999px;
        background: #10b981;
        border: 2px solid #ffffff;
        box-shadow: 0 0 6px rgba(16, 185, 129, 0.55);
    }
    @media (max-width: 1023px) {
        .wa-rail-dot { border-color: #043845; background: #34d399; }
    }
    .dark .wa-rail-dot { border-color: #111b21; }

    /* WhatsApp-Style Contact Info Drawer (Right Pane on Desktop / Fullscreen on Mobile) */
    .wa-info-pane {
        width: 0;
        flex-shrink: 0;
        background: #f0f2f5;
        border-left: 0 solid #cbd5e1;
        display: flex;
        flex-direction: column;
        height: 100%;
        min-height: 0;
        overflow: hidden;
        opacity: 0;
        transform: translateX(24px);
        pointer-events: none;
        transition: width 0.26s cubic-bezier(0.16, 1, 0.3, 1), opacity 0.2s ease, transform 0.26s cubic-bezier(0.16, 1, 0.3, 1), border-left-width 0.2s ease;
    }
    .wa-info-pane.wa-info-open {
        width: 340px;
        border-left-width: 1px;
        opacity: 1;
        transform: translateX(0);
        pointer-events: auto;
    }
    .wa-info-pane-inner {
        width: 340px;
        display: flex;
        flex-direction: column;
        height: 100%;
        min-height: 0;
    }
    .dark .wa-info-pane {
        background: #0b141a;
        border-left-color: #2a3942;
    }
    @media (max-width: 1023px) {
        .wa-info-pane {
            position: fixed !important;
            top: var(--wa-nav-h, 58px) !important;
            left: 0 !important;
            right: 0 !important;
            bottom: 0 !important;
            width: 100vw !important;
            height: auto !important;
            z-index: 75 !important;
            border-left: 0 !important;
            transform: translateX(100%);
            opacity: 0;
            pointer-events: none;
        }
        .wa-info-pane.wa-info-open {
            width: 100vw !important;
            transform: translateX(0);
            opacity: 1;
            pointer-events: auto;
        }
        .wa-info-pane-inner {
            width: 100%;
        }
        .wa-shell.wa-fullscreen .wa-info-pane {
            top: 0 !important;
        }
    }
    .wa-info-card {
        background: #ffffff;
        border-top: 1px solid rgba(15, 23, 42, 0.05);
        border-bottom: 1px solid rgba(15, 23, 42, 0.06);
    }
    .dark .wa-info-card {
        background: #111b21;
        border-color: #222e35;
    }
    .wa-info-media-grid {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 6px;
    }

    /* Template Pesan Cards */
    .wa-tpl-list {
        background: #f1f5f9;
        padding: 12px;
        display: flex;
        flex-direction: column;
        gap: 10px;
    }
    .dark .wa-tpl-list {
        background: #0b141a;
    }
    .wa-tpl-card {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 14px;
        padding: 12px;
        box-shadow: 0 1px 3px rgba(15, 23, 42, 0.04);
        transition: border-color 0.16s ease, box-shadow 0.16s ease, transform 0.16s ease;
    }
    .wa-tpl-card:hover {
        border-color: #10b981;
        box-shadow: 0 6px 16px rgba(16, 185, 129, 0.10);
    }
    .dark .wa-tpl-card {
        background: #111b21;
        border-color: #222e35;
        box-shadow: 0 1px 4px rgba(0, 0, 0, 0.25);
    }
    .dark .wa-tpl-card:hover {
        border-color: rgba(52, 211, 153, 0.45);
    }
    .wa-tpl-shortcut {
        background: #ecfdf5;
        color: #047857;
        border: 1px solid #a7f3d0;
    }
    .dark .wa-tpl-shortcut {
        background: rgba(16, 185, 129, 0.16);
        color: #34d399;
        border-color: rgba(52, 211, 153, 0.35);
    }
    .wa-tpl-preview {
        background: #f8fafc;
        border-left: 3px solid #10b981;
        border-radius: 8px;
        padding: 8px 10px;
    }
    .dark .wa-tpl-preview {
        background: #182229;
        border-left-color: #34d399;
    }
    .wa-tpl-icon-btn {
        width: 28px;
        height: 28px;
        border-radius: 8px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        border: 1px solid transparent;
        transition: all 0.14s ease;
        cursor: pointer;
    }

    /* Message Bubble 3-Dot Action Menu */
    .wa-msg-row-wrap .wa-msg-more-btn {
        width: 24px;
        height: 24px;
        border-radius: 9999px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        color: #64748b;
        background: rgba(255, 255, 255, 0.72);
        border: 1px solid rgba(15, 23, 42, 0.08);
        opacity: 0.55;
        transition: all 0.15s ease;
        cursor: pointer;
        flex-shrink: 0;
    }
    .wa-msg-row-wrap:hover .wa-msg-more-btn,
    .wa-msg-more-btn.wa-msg-more-open {
        opacity: 1;
        background: #ffffff;
        color: #0f172a;
        box-shadow: 0 2px 6px rgba(15, 23, 42, 0.1);
    }
    .dark .wa-msg-row-wrap .wa-msg-more-btn {
        background: rgba(32, 44, 51, 0.85);
        border-color: rgba(255, 255, 255, 0.08);
        color: #94a3b8;
    }
    .dark .wa-msg-row-wrap:hover .wa-msg-more-btn,
    .dark .wa-msg-more-btn.wa-msg-more-open {
        background: #202c33;
        color: #f8fafc;
    }
    .wa-msg-menu {
        position: absolute;
        top: 28px;
        min-width: 128px;
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 12px;
        padding: 4px;
        box-shadow: 0 10px 25px rgba(15, 23, 42, 0.14);
        z-index: 60;
    }
    .wa-msg-menu.wa-msg-menu-up {
        top: auto;
        bottom: 28px;
    }
    .dark .wa-msg-menu {
        background: #233138;
        border-color: #374248;
        box-shadow: 0 10px 28px rgba(0, 0, 0, 0.45);
    }
    .wa-msg-menu-item {
        width: 100%;
        display: flex;
        align-items: center;
        gap: 8px;
        padding: 7px 10px;
        border-radius: 8px;
        font-size: 11.5px;
        font-weight: 600;
        text-align: left;
        cursor: pointer;
        transition: background-color 0.12s ease;
    }
    .wa-msg-menu-item:hover {
        background: #f1f5f9;
    }
    .dark .wa-msg-menu-item:hover {
        background: #182229;
    }
</style>

<div x-data="waChatApp()" x-init="init()" x-cloak>

    @if(!$tableReady)
    <div class="rounded-xl border border-amber-300 bg-amber-50 dark:bg-amber-950/40 dark:border-amber-700/60 p-3.5 text-xs text-amber-800 dark:text-amber-300">
        Tabel <code class="font-mono font-bold">tb_wa_messages</code> belum ada di database. Jalankan <code class="font-mono font-bold">php artisan migrate</code> terlebih dahulu.
    </div>
    @endif

    @if(!$isConfigured)
    <div class="rounded-xl border border-rose-300 bg-rose-50 dark:bg-rose-950/40 dark:border-rose-700/60 p-3.5 text-xs text-rose-800 dark:text-rose-300">
        Kredensial Meta WhatsApp Cloud API (<code class="font-mono font-bold">META_WA_TOKEN</code> / <code class="font-mono font-bold">META_WA_PHONE_NUMBER_ID</code>) belum dikonfigurasi di <code class="font-mono">.env</code>.
    </div>
    @endif

    <!-- Main WhatsApp Business Inbox (Rail + Chat List + Active Thread) -->
    <div :class="isFullscreen ? 'wa-shell wa-fullscreen flex' : 'wa-shell flex'" :style="themeCssVars">

        <!-- Far-Left Vertical Icon Rail (Desktop) / Bottom Nav (Mobile, hidden inside active chat) -->
        <div :class="activeConv ? 'hidden lg:flex' : 'flex'"
             class="wa-rail flex-col items-center justify-between h-full">
            <div class="wa-rail-items">
                <!-- 1. Pesan / Chats -->
                <button type="button"
                        @click="activeRailTab = 'chats'; if (window.innerWidth < 1024) activeConv = null"
                        title="Pesan"
                        :class="activeRailTab === 'chats' ? 'wa-rail-btn wa-rail-active' : 'wa-rail-btn'"
                        class="cursor-pointer">
                    <span class="relative inline-flex items-center justify-center">
                        <svg class="w-5 h-5" viewBox="0 0 24 24" fill="currentColor">
                            <path d="M4.913 2.658c2.075-.27 4.19-.408 6.337-.408 2.147 0 4.262.139 6.337.408 1.922.25 3.291 1.861 3.405 3.727a4.403 4.403 0 0 0-1.032-.211 50.89 50.89 0 0 0-8.42 0c-2.358.196-4.04 2.19-4.04 4.434v4.286a4.47 4.47 0 0 0 2.433 3.984L7.28 21.53A.75.75 0 0 1 6 21v-4.03a48.527 48.527 0 0 1-1.087-.128C2.905 16.58 1.5 14.833 1.5 12.862V6.638c0-1.97 1.405-3.718 3.413-3.979Z" />
                            <path d="M15.75 7.5c-1.376 0-2.739.057-4.086.169C10.124 7.797 9 9.103 9 10.609v4.285c0 1.507 1.128 2.814 2.67 2.94 1.243.102 2.5.157 3.768.165l2.782 2.781a.75.75 0 0 0 1.28-.53v-2.39l.33-.026c1.542-.125 2.67-1.433 2.67-2.94v-4.286c0-1.505-1.125-2.811-2.664-2.94A49.392 49.392 0 0 0 15.75 7.5Z" />
                        </svg>
                        <template x-if="totalUnread > 0">
                            <span class="wa-rail-badge font-mono" x-text="totalUnread > 99 ? '99+' : totalUnread"></span>
                        </template>
                    </span>
                    <span class="wa-rail-label">Pesan</span>
                </button>

                <!-- 2. Template Pesan (/) -->
                <button type="button"
                        @click="activeRailTab = 'templates'; if (window.innerWidth < 1024) activeConv = null; fetchQuickReplies()"
                        title="Template Pesan (/)"
                        :class="activeRailTab === 'templates' ? 'wa-rail-btn wa-rail-active' : 'wa-rail-btn'"
                        class="cursor-pointer">
                    <span class="relative inline-flex items-center justify-center">
                        <svg class="w-5 h-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.9" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 0 0-3.375-3.375h-1.5A1.125 1.125 0 0 1 13.5 7.125v-1.5a3.375 3.375 0 0 0-3.375-3.375H8.25m0 12.75h7.5m-7.5 3H12M10.5 2.25H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 0 0-9-9Z" />
                        </svg>
                    </span>
                    <span class="wa-rail-label">Template</span>
                </button>

                <!-- 3. Galeri Media & Bukti Transfer -->
                <button type="button"
                        @click="activeRailTab = 'media'; if (window.innerWidth < 1024) activeConv = null; fetchMediaGallery()"
                        title="Galeri Media & Bukti Transfer"
                        :class="activeRailTab === 'media' ? 'wa-rail-btn wa-rail-active' : 'wa-rail-btn'"
                        class="cursor-pointer">
                    <span class="relative inline-flex items-center justify-center">
                        <svg class="w-5 h-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.9" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="m2.25 15.75 5.159-5.159a2.25 2.25 0 0 1 3.182 0l5.159 5.159m-1.5-1.5 1.409-1.409a2.25 2.25 0 0 1 3.182 0l2.909 2.909m-18 3.75h16.5a1.5 1.5 0 0 0 1.5-1.5V6a1.5 1.5 0 0 0-1.5-1.5H3.75A1.5 1.5 0 0 0 2.25 6v12a1.5 1.5 0 0 0 1.5 1.5Zm10.5-11.25h.008v.008h-.008V8.25Zm.375 0a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0Z" />
                        </svg>
                    </span>
                    <span class="wa-rail-label">Galeri</span>
                </button>

                <!-- 4. Pengaturan (Auto-Reply & Jam Operasional) -->
                <button type="button"
                        @click="activeRailTab = 'autoreply'; if (window.innerWidth < 1024) activeConv = null; fetchAutoReply()"
                        title="Pengaturan"
                        :class="activeRailTab === 'autoreply' ? 'wa-rail-btn wa-rail-active' : 'wa-rail-btn'"
                        class="cursor-pointer">
                    <span class="relative inline-flex items-center justify-center">
                        <svg class="w-5 h-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.9" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9.594 3.94c.09-.542.56-.94 1.11-.94h2.593c.55 0 1.02.398 1.11.94l.213 1.281c.063.374.313.686.645.87.074.04.147.083.22.127.325.196.72.257 1.075.124l1.217-.456a1.125 1.125 0 0 1 1.37.49l1.296 2.247a1.125 1.125 0 0 1-.26 1.431l-1.003.827c-.293.241-.438.613-.43.992a7.723 7.723 0 0 1 0 .255c-.008.378.137.75.43.991l1.004.827c.424.35.534.955.26 1.43l-1.298 2.247a1.125 1.125 0 0 1-1.369.491l-1.217-.456c-.355-.133-.75-.072-1.076.124a6.47 6.47 0 0 1-.22.128c-.331.183-.581.495-.644.869l-.213 1.281c-.09.543-.56.94-1.11.94h-2.594c-.55 0-1.019-.398-1.11-.94l-.213-1.281c-.062-.374-.312-.686-.644-.87a6.52 6.52 0 0 1-.22-.127c-.325-.196-.72-.257-1.076-.124l-1.217.456a1.125 1.125 0 0 1-1.369-.49l-1.297-2.247a1.125 1.125 0 0 1 .26-1.431l1.004-.827c.292-.24.437-.613.43-.991a6.932 6.932 0 0 1 0-.255c.007-.38-.138-.751-.43-.992l-1.004-.827a1.125 1.125 0 0 1-.26-1.43l1.297-2.247a1.125 1.125 0 0 1 1.37-.491l1.216.456c.356.133.751.072 1.076-.124.072-.044.146-.086.22-.128.332-.183.582-.495.644-.869l.214-1.28Z" />
                            <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z" />
                        </svg>
                        <template x-if="autoReply.welcome_enabled || autoReply.away_enabled">
                            <span class="wa-rail-dot"></span>
                        </template>
                    </span>
                    <span class="wa-rail-label">Pengaturan</span>
                </button>
            </div>

            <!-- Admin Profile Avatar (Bottom on Desktop Rail / Rightmost on Mobile Bottom Nav) -->
            <a href="{{ route('profile') }}"
               title="{{ auth()->user()?->nama ?? 'Profil Admin' }}"
               class="wa-rail-profile-wrap">
                <span class="wa-rail-profile">
                    @if(auth()->user()?->foto_url)
                        <img src="{{ auth()->user()->foto_url }}"
                             alt="{{ auth()->user()->nama }}"
                             class="w-full h-full object-cover"
                             onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';">
                        <span style="display:none;" class="w-full h-full items-center justify-center uppercase">
                            {{ strtoupper(substr(auth()->user()?->nama ?? 'AD', 0, 2)) }}
                        </span>
                    @else
                        <span class="uppercase">{{ strtoupper(substr(auth()->user()?->nama ?? 'AD', 0, 2)) }}</span>
                    @endif
                </span>
                <span class="wa-rail-label">Profil</span>
            </a>
        </div>

        <!-- Middle Pane: Conversations OR Template Manager -->
        <div :class="activeConv ? 'hidden lg:flex' : 'flex'"
             class="wa-sidebar flex-col h-full min-h-0">

            <!-- TAB 1: CONVERSATIONS -->
            <div x-show="activeRailTab === 'chats'" class="flex flex-col h-full min-h-0">

            <!-- Brand Header (Oceanic Teal matching IMS2) -->
            <div class="wa-sidebar-header px-4 py-3.5 flex items-center justify-between">
                <div class="flex items-center gap-3">
                    <div class="wa-brand-icon w-10 h-10 rounded-full flex items-center justify-center shrink-0">
                        <svg class="w-5 h-5" viewBox="0 0 24 24" fill="currentColor">
                            <path d="M12.031 2c-5.516 0-9.969 4.453-9.969 9.969 0 1.766.469 3.484 1.344 5l-1.406 5.156 5.281-1.375c1.469.797 3.109 1.219 4.75 1.219 5.516 0 9.969-4.453 9.969-9.969S17.547 2 12.031 2Zm5.813 14.125c-.25.703-1.438 1.344-2 1.422-.516.078-1.172.109-1.891-.125-.438-.141-.984-.328-1.688-.641-2.969-1.281-4.906-4.281-5.047-4.469-.141-.188-1.203-1.609-1.203-3.063 0-1.453.766-2.172 1.031-2.469.266-.297.594-.375.797-.375.203 0 .391 0 .563.016.188 0 .438-.078.688.531.25.609.859 2.109.938 2.266.078.156.125.344.016.547-.109.203-.156.328-.313.5-.156.172-.328.391-.469.516-.156.141-.313.297-.141.594.172.297.781 1.297 1.672 2.094 1.156 1.031 2.125 1.359 2.422 1.5.297.141.469.125.641-.078.172-.203.75-.875.953-1.172.203-.297.406-.25.672-.141.266.109 1.719.813 2.016.953.297.141.484.219.563.344.078.125.078.734-.172 1.438Z"/>
                        </svg>
                    </div>
                    <div>
                        <h2 class="text-sm font-bold text-white leading-tight tracking-wide">WhatsApp Business</h2>
                        <div class="flex items-center gap-1.5 text-[11px] text-emerald-300 font-medium mt-0.5">
                            <span class="w-2 h-2 rounded-full bg-emerald-400 animate-pulse"></span>
                            <span>Live • <span class="font-mono" x-text="conversations.length"></span> percakapan</span>
                        </div>
                    </div>
                </div>

                <!-- Actions: Notification + Fullscreen -->
                <div class="flex items-center gap-1.5 shrink-0">
                    <button type="button"
                            @click="enableBrowserNotif()"
                            :title="notifPermission === 'granted' ? 'Notifikasi Chrome Aktif (klik untuk tes)' : (notifPermission === 'denied' ? 'Notifikasi diblokir di pengaturan Chrome' : 'Klik untuk aktifkan notifikasi Chrome')"
                            class="px-2.5 py-1.5 rounded-lg text-[10px] font-semibold inline-flex items-center gap-1.5 transition cursor-pointer shrink-0"
                            :style="notifPermission === 'granted'
                                ? 'background: rgba(16,185,129,0.22); color: #6ee7b7; border: 1px solid rgba(52,211,153,0.4);'
                                : (notifPermission === 'denied'
                                    ? 'background: rgba(244,63,94,0.2); color: #fda4af; border: 1px solid rgba(251,113,133,0.4);'
                                    : 'background: rgba(255,255,255,0.14); color: #ffffff; border: 1px solid rgba(255,255,255,0.28);')">
                        <svg class="w-3.5 h-3.5 shrink-0" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M14.857 17.082a23.848 23.848 0 0 0 5.454-1.31A8.967 8.967 0 0 1 18 9.75V9A6 6 0 0 0 6 9v.75a8.967 8.967 0 0 1-2.312 6.022c1.733.64 3.56 1.085 5.455 1.31m5.714 0a24.255 24.255 0 0 1-5.714 0m5.714 0a3 3 0 1 1-5.714 0" />
                        </svg>
                        <span x-text="notifPermission === 'granted' ? 'Notif On' : (notifPermission === 'denied' ? 'Diblokir' : 'Aktifkan Notif')"></span>
                    </button>

                    <button type="button"
                            @click="toggleFullscreen()"
                            :title="isFullscreen ? 'Keluar Full Screen (Esc)' : 'Perbesar Full Screen'"
                            class="p-1.5 rounded-lg transition cursor-pointer shrink-0"
                            style="background: rgba(255,255,255,0.12); color: #e2e8f0; border: 1px solid rgba(255,255,255,0.22);">
                        <template x-if="!isFullscreen">
                            <svg class="w-3.5 h-3.5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 3.75v4.5m0-4.5h4.5m-4.5 0L9 9M3.75 20.25v-4.5m0 4.5h4.5m-4.5 0L9 15M20.25 3.75h-4.5m4.5 0v4.5m0-4.5L15 9m5.25 11.25h-4.5m4.5 0v-4.5m0 4.5L15 15" />
                            </svg>
                        </template>
                        <template x-if="isFullscreen">
                            <svg class="w-3.5 h-3.5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 9V4.5M9 9H4.5M9 9 3.75 3.75M9 15v4.5M9 15H4.5M9 15l-5.25 5.25M15 9h4.5M15 9V4.5M15 9l5.25-5.25M15 15h4.5M15 15v4.5m0-4.5 5.25 5.25" />
                            </svg>
                        </template>
                    </button>
                </div>
            </div>

            <!-- Search & Filters -->
            <div class="px-3.5 py-3 border-b border-slate-100 dark:border-slate-800/80 space-y-2.5">
                <div class="relative">
                    <input type="text"
                           x-model.debounce.300ms="searchQuery"
                           @input="fetchConversations()"
                           placeholder="Cari nama, nomor WA, atau ID pelanggan..."
                           class="wa-search w-full pl-9 pr-3 py-2 text-xs rounded-xl">
                    <svg class="w-4 h-4 text-slate-400 absolute left-3 top-2.5 pointer-events-none" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="m21 21-5.197-5.197m0 0A7.5 7.5 0 1 0 5.196 5.196a7.5 7.5 0 0 0 10.607 10.607Z" />
                    </svg>
                </div>
                <div class="flex items-center gap-2">
                    <button type="button" @click="filterMode = 'all'"
                            :class="filterMode === 'all' ? 'wa-pill-active' : 'wa-pill'"
                            class="px-3 py-1 rounded-full text-[11px] font-semibold cursor-pointer">
                        Semua
                    </button>
                    <button type="button" @click="filterMode = 'unread'"
                            :class="filterMode === 'unread' ? 'wa-pill-active' : 'wa-pill'"
                            class="px-3 py-1 rounded-full text-[11px] font-semibold cursor-pointer inline-flex items-center gap-1.5">
                        <span>Belum Dibaca</span>
                        <span x-show="totalUnread > 0" class="wa-unread-badge px-1.5 rounded-full text-[10px] font-bold" x-text="totalUnread"></span>
                    </button>
                </div>
            </div>

            <!-- Chat List -->
            <div class="wa-scroll flex-1 overflow-y-auto divide-y divide-slate-100 dark:divide-slate-800/70">
                <template x-if="filteredConversations.length === 0">
                    <div class="p-10 text-center text-xs text-slate-400 dark:text-slate-500">
                        <span x-text="filterMode === 'unread' ? 'Semua pesan sudah dibaca.' : 'Belum ada percakapan masuk.'"></span>
                    </div>
                </template>

                <template x-for="conv in filteredConversations" :key="conv.wa_number">
                    <div class="wa-conv-row relative" :class="convMenuOpen === conv.wa_number ? 'z-30' : ''">
                        <div role="button"
                             tabindex="0"
                             @click="selectConversation(conv)"
                             @keydown.enter.prevent="selectConversation(conv)"
                             @touchstart.passive="startConvLongPress(conv)"
                             @touchmove.passive="cancelConvLongPress()"
                             @touchend="cancelConvLongPress()"
                             @touchcancel="cancelConvLongPress()"
                             @contextmenu.prevent="if (isMobile && convMenuOpen !== conv.wa_number) { convLongPressTriggered = true; convLongPressActive = true; convMenuOpen = conv.wa_number; }"
                             :class="activeConv && activeConv.wa_number === conv.wa_number ? 'wa-conv-item wa-conv-active' : 'wa-conv-item'"
                             class="w-full text-left px-3.5 py-3 flex items-center gap-3 cursor-pointer">
                            <!-- Avatar -->
                            <div :class="conv.nomor_internet ? 'wa-avatar' : 'wa-avatar-wa'"
                                 class="w-11 h-11 rounded-full font-bold text-xs flex items-center justify-center shrink-0 uppercase">
                                <template x-if="conv.display_name && !conv.display_name.startsWith('+')">
                                    <span x-text="conv.display_name.substring(0, 2)"></span>
                                </template>
                                <template x-if="!conv.display_name || conv.display_name.startsWith('+')">
                                    <svg class="w-5 h-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.9" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 6a3.75 3.75 0 1 1-7.5 0 3.75 3.75 0 0 1 7.5 0ZM4.501 20.118a7.5 7.5 0 0 1 14.998 0A17.933 17.933 0 0 1 12 21.75c-2.676 0-5.216-.584-7.499-1.632Z" />
                                    </svg>
                                </template>
                            </div>

                            <!-- Contact Details -->
                            <div class="min-w-0 flex-1">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="text-[13px] font-bold text-slate-900 dark:text-slate-100 truncate" x-text="conv.display_name"></span>
                                    <span class="text-[10px] font-mono shrink-0"
                                          :class="conv.unread_count > 0 ? 'text-emerald-600 dark:text-emerald-400 font-bold' : 'text-slate-400'"
                                          x-text="conv.last_message_at"></span>
                                </div>

                                <template x-if="conv.nomor_internet || (conv.display_name && !conv.display_name.startsWith('+'))">
                                    <div class="flex items-center gap-1.5 mt-0.5">
                                        <span class="text-[10px] font-mono text-slate-400" x-text="'+' + conv.wa_number"></span>
                                        <template x-if="conv.nomor_internet">
                                            <span class="px-1.5 rounded bg-cyan-50 dark:bg-cyan-500/15 text-cyan-700 dark:text-cyan-300 text-[9px] font-mono font-semibold" x-text="'#' + conv.nomor_internet"></span>
                                        </template>
                                    </div>
                                </template>

                                <div class="flex items-center justify-between gap-2 mt-1">
                                    <p class="text-xs text-slate-500 dark:text-slate-400 truncate flex items-center gap-1">
                                        <template x-if="conv.last_direction === 'outbound'">
                                            <span class="shrink-0 inline-flex items-center" :class="conv.last_status === 'read' ? 'wa-tick-read' : 'wa-tick-muted'">
                                                <template x-if="conv.last_status === 'read' || conv.last_status === 'delivered'">
                                                    <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1.5 12.5 6.5 17.5 16 7.5"/><path d="M11.5 16.5 12.5 17.5 22 7.5"/></svg>
                                                </template>
                                                <template x-if="conv.last_status !== 'read' && conv.last_status !== 'delivered'">
                                                    <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg>
                                                </template>
                                            </span>
                                        </template>
                                        <span class="truncate" x-text="(conv.last_message || '').replace(/[*_~`]/g, '')"></span>
                                    </p>
                                    <div class="flex items-center gap-1 shrink-0">
                                        <template x-if="conv.is_muted">
                                            <span title="Notifikasi disenyapkan" class="text-slate-400 dark:text-slate-500 inline-flex items-center">
                                                <svg class="w-3.5 h-3.5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M17.25 9.75 19.5 12m0 0 2.25 2.25M19.5 12l2.25-2.25M19.5 12l-2.25 2.25m-10.5-6 4.72-4.72a.75.75 0 0 1 1.28.53v15.88a.75.75 0 0 1-1.28.53l-4.72-4.72H4.51c-.88 0-1.704-.507-1.938-1.354A9.009 9.009 0 0 1 2.25 12c0-.83.112-1.633.322-2.396C2.806 8.756 3.63 8.25 4.51 8.25H6.75Z" />
                                                </svg>
                                            </span>
                                        </template>
                                        <template x-if="conv.is_pinned">
                                            <span title="Chat disematkan" class="text-slate-400 dark:text-slate-500 inline-flex items-center">
                                                <svg class="w-3.5 h-3.5 rotate-45" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor">
                                                    <path d="M16 3a1 1 0 0 1 .707.293l4 4a1 1 0 0 1-.447 1.674l-3.035.759-3.5 3.5.708 3.536a1 1 0 0 1-1.688.884L9.414 14.31l-4.707 4.707a1 1 0 0 1-1.414-1.414l4.707-4.707-3.336-3.331a1 1 0 0 1 .884-1.688l3.536.708 3.5-3.5.759-3.035A1 1 0 0 1 15 3h1Z" />
                                                </svg>
                                            </span>
                                        </template>
                                        <template x-if="conv.unread_count > 0">
                                            <span class="wa-unread-badge px-1.5 min-w-[20px] h-[20px] rounded-full text-[10px] font-bold inline-flex items-center justify-center shrink-0" x-text="conv.unread_count"></span>
                                        </template>
                                        <button type="button"
                                                @click.stop="toggleConvMenu(conv.wa_number)"
                                                :class="convMenuOpen === conv.wa_number ? 'is-open bg-slate-200/80 dark:bg-slate-700/80' : ''"
                                                title="Menu obrolan"
                                                class="wa-conv-menu-trigger w-5 h-5 rounded-full flex items-center justify-center text-slate-500 dark:text-slate-300 hover:bg-slate-200 dark:hover:bg-slate-700 cursor-pointer">
                                            <svg class="w-3.5 h-3.5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.4" stroke="currentColor">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="m19.5 8.25-7.5 7.5-7.5-7.5" />
                                            </svg>
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- WhatsApp-style Hover Dropdown Menu -->
                        <div x-show="convMenuOpen === conv.wa_number"
                             @click.away="if (convMenuOpen === conv.wa_number && !convLongPressActive) convMenuOpen = null"
                             @click.stop
                             x-transition.opacity
                             style="display: none; top: calc(100% - 6px); right: 12px; z-index: 60;"
                             class="absolute w-56 rounded-xl bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 shadow-2xl py-1.5 text-xs">
                            <button type="button"
                                    @click="toggleMuteConv(conv)"
                                    class="w-full text-left px-3.5 py-2 hover:bg-slate-100 dark:hover:bg-slate-700/70 text-slate-700 dark:text-slate-200 flex items-center gap-2.5 cursor-pointer transition">
                                <svg class="w-4 h-4 text-slate-400 shrink-0" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M17.25 9.75 19.5 12m0 0 2.25 2.25M19.5 12l2.25-2.25M19.5 12l-2.25 2.25m-10.5-6 4.72-4.72a.75.75 0 0 1 1.28.53v15.88a.75.75 0 0 1-1.28.53l-4.72-4.72H4.51c-.88 0-1.704-.507-1.938-1.354A9.009 9.009 0 0 1 2.25 12c0-.83.112-1.633.322-2.396C2.806 8.756 3.63 8.25 4.51 8.25H6.75Z" />
                                </svg>
                                <span x-text="conv.is_muted ? 'Bunyikan notifikasi' : 'Senyapkan notifikasi'"></span>
                            </button>

                            <button type="button"
                                    @click="togglePinConv(conv)"
                                    class="w-full text-left px-3.5 py-2 hover:bg-slate-100 dark:hover:bg-slate-700/70 text-slate-700 dark:text-slate-200 flex items-center gap-2.5 cursor-pointer transition">
                                <svg class="w-4 h-4 text-slate-400 shrink-0" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M16.5 3.75V16.5L12 14.25 7.5 16.5V3.75m9 0H18A2.25 2.25 0 0 1 20.25 6v12A2.25 2.25 0 0 1 18 20.25H6A2.25 2.25 0 0 1 3.75 18V6A2.25 2.25 0 0 1 6 3.75h1.5m9 0h-9" />
                                </svg>
                                <span x-text="conv.is_pinned ? 'Lepas sematan chat' : 'Sematkan chat'"></span>
                            </button>

                            <button type="button"
                                    @click="toggleUnreadConv(conv)"
                                    class="w-full text-left px-3.5 py-2 hover:bg-slate-100 dark:hover:bg-slate-700/70 text-slate-700 dark:text-slate-200 flex items-center gap-2.5 cursor-pointer transition">
                                <svg class="w-4 h-4 text-slate-400 shrink-0" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M21.75 6.75v10.5a2.25 2.25 0 0 1-2.25 2.25h-15a2.25 2.25 0 0 1-2.25-2.25V6.75m19.5 0A2.25 2.25 0 0 0 19.5 4.5h-15a2.25 2.25 0 0 0-2.25 2.25m19.5 0v.243a2.25 2.25 0 0 1-1.07 1.916l-7.5 4.615a2.25 2.25 0 0 1-2.36 0L3.32 8.91a2.25 2.25 0 0 1-1.07-1.916V6.75" />
                                </svg>
                                <span x-text="conv.unread_count > 0 ? 'Tandai sudah dibaca' : 'Tandai belum dibaca'"></span>
                            </button>

                            <template x-if="!conv.nomor_internet || conv.is_manual_link">
                                <button type="button"
                                        @click="convMenuOpen = null; openLinkCustomerModal(conv)"
                                        class="w-full text-left px-3.5 py-2 hover:bg-slate-100 dark:hover:bg-slate-700/70 text-cyan-700 dark:text-cyan-300 flex items-center gap-2.5 cursor-pointer transition font-medium">
                                    <svg class="w-4 h-4 shrink-0" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M18 7.5v3m0 0v3m0-3h3m-3 0h-3m-2.25-4.125a3.375 3.375 0 1 1-6.75 0 3.375 3.375 0 0 1 6.75 0ZM3 19.235v-.11a6.375 6.375 0 0 1 12.75 0v.109A12.318 12.318 0 0 1 9.374 21c-2.331 0-4.512-.645-6.374-1.766Z" />
                                    </svg>
                                    <span x-text="conv.is_manual_link ? 'Edit Tanda User MSN' : 'Tandai sebagai User MSN'"></span>
                                </button>
                            </template>

                            <div class="my-1 border-t border-slate-100 dark:border-slate-700/80"></div>

                            <button type="button"
                                    @click="deleteConversation(conv)"
                                    class="w-full text-left px-3.5 py-2 hover:bg-rose-50 dark:hover:bg-rose-950/50 text-rose-600 dark:text-rose-400 flex items-center gap-2.5 cursor-pointer transition font-medium">
                                <svg class="w-4 h-4 shrink-0" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="m14.74 9-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 0 1-2.244 2.077H8.084a2.25 2.25 0 0 1-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 0 0-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 0 1 3.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 0 0-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 0 0-7.5 0" />
                                </svg>
                                <span>Hapus obrolan</span>
                            </button>
                        </div>
                    </div>
                </template>
            </div>

            <!-- Sidebar Footer -->
            <div class="wa-sidebar-footer shrink-0 px-4 py-2.5 flex items-center justify-between text-[11px]">
                <span>&copy; {{ date('Y') }} Media Solusi Network</span>
                <span class="font-mono text-[10px] text-slate-400 dark:text-slate-500">IMS-v2 &middot; WA Cloud</span>
            </div>
            </div>

            <!-- TAB 2: TEMPLATE BALASAN CEPAT (/) -->
            <div x-show="activeRailTab === 'templates'" style="display: none;" class="flex flex-col h-full min-h-0">
                <div class="wa-sidebar-header px-4 py-3.5 flex items-center justify-between shrink-0">
                    <div>
                        <h2 class="text-sm font-bold text-white leading-tight">Template Pesan (/)</h2>
                        <p class="text-[11px] text-emerald-200 mt-0.5"><span class="font-mono font-bold" x-text="quickReplyTemplates.length"></span> template &middot; ketik <span class="font-mono font-bold">/shortcut</span></p>
                    </div>
                    <button type="button"
                            @click="openNewTemplateForm()"
                            class="px-3 py-1.5 rounded-xl text-[11px] font-bold text-white cursor-pointer shrink-0 transition hover:opacity-90"
                            style="background: rgba(16,185,129,0.30); border: 1px solid rgba(52,211,153,0.5);">
                        + Tambah
                    </button>
                </div>

                <!-- Search Template -->
                <div class="px-3.5 py-2.5 border-b border-slate-100 dark:border-slate-800/80 shrink-0">
                    <div class="relative">
                        <input type="text"
                               x-model="tplSearch"
                               placeholder="Cari /shortcut, judul, atau isi pesan..."
                               class="wa-search w-full pl-9 pr-3 py-1.5 text-xs rounded-xl">
                        <svg class="w-4 h-4 text-slate-400 absolute left-3 top-2 pointer-events-none" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="m21 21-5.197-5.197m0 0A7.5 7.5 0 1 0 5.196 5.196a7.5 7.5 0 0 0 10.607 10.607Z" />
                        </svg>
                    </div>
                </div>

                <!-- Daftar Template -->
                <div class="wa-scroll wa-tpl-list flex-1 overflow-y-auto">
                    <template x-if="filteredTemplates.length === 0">
                        <div class="p-8 text-center text-xs text-slate-400">
                            <span x-text="tplSearch.trim() ? 'Template tidak ditemukan.' : 'Belum ada template. Klik + Tambah di atas.'"></span>
                        </div>
                    </template>
                    <template x-for="tpl in filteredTemplates" :key="tpl.id">
                        <div class="wa-tpl-card space-y-2.5">
                            <!-- Card Header -->
                            <div class="flex items-center justify-between gap-2">
                                <div class="flex items-center gap-2 min-w-0 flex-1">
                                    <span class="wa-tpl-shortcut px-2 py-0.5 rounded-lg text-[11px] font-mono font-bold shrink-0"
                                          x-text="'/' + tpl.shortcut"></span>
                                    <span class="text-xs font-bold text-slate-800 dark:text-slate-100 truncate"
                                          x-text="tpl.title"></span>
                                </div>
                                <div class="flex items-center gap-1 shrink-0">
                                    <template x-if="activeConv">
                                        <button type="button"
                                                @click="applyQuickReply(tpl); activeRailTab = 'chats';"
                                                title="Pakai template ini"
                                                class="wa-tpl-icon-btn"
                                                style="background: #ecfeff; color: #0e7490; border-color: #a5f3fc;">
                                            <svg class="w-3.5 h-3.5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.1" stroke="currentColor">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M6 12 3.269 3.125A59.769 59.769 0 0 1 21.485 12 59.768 59.768 0 0 1 3.27 20.875L5.999 12Zm0 0h7.5" />
                                            </svg>
                                        </button>
                                    </template>
                                    <button type="button"
                                            @click="editQuickReply(tpl)"
                                            title="Edit template"
                                            class="wa-tpl-icon-btn bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 text-slate-600 dark:text-slate-300">
                                        <svg class="w-3.5 h-3.5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="m16.862 4.487 1.687-1.688a1.875 1.875 0 1 1 2.652 2.652L10.582 16.07a4.5 4.5 0 0 1-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 0 1 1.13-1.897l8.932-8.931Zm0 0L19.5 7.125" />
                                        </svg>
                                    </button>
                                    <button type="button"
                                            @click="deleteQuickReply(tpl)"
                                            title="Hapus template"
                                            class="wa-tpl-icon-btn"
                                            style="background: #fff1f2; color: #e11d48; border-color: #fecdd3;">
                                        <svg class="w-3.5 h-3.5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="m14.74 9-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 0 1-2.244 2.077H8.084a2.25 2.25 0 0 1-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 0 0-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 0 1 3.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 0 0-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 0 0-7.5 0" />
                                        </svg>
                                    </button>
                                </div>
                            </div>

                            <!-- Message Preview Box -->
                            <div class="wa-tpl-preview flex items-start gap-2.5">
                                <template x-if="tpl.media_url">
                                    <img :src="tpl.media_url"
                                         @click="openLightbox(tpl.media_url)"
                                         class="w-11 h-11 rounded-lg object-cover border border-slate-200 dark:border-slate-700 cursor-pointer shrink-0"
                                         alt="Gambar template">
                                </template>
                                <p class="text-[11.5px] leading-relaxed text-slate-600 dark:text-slate-300 line-clamp-3 whitespace-pre-wrap flex-1"
                                   x-text="tpl.message || '(Hanya gambar)'"></p>
                            </div>
                        </div>
                    </template>
                </div>

                <!-- Sidebar Footer -->
                <div class="wa-sidebar-footer shrink-0 px-4 py-2.5 flex items-center justify-between text-[11px]">
                    <span>&copy; {{ date('Y') }} Media Solusi Network</span>
                    <span class="font-mono text-[10px] text-slate-400 dark:text-slate-500">IMS-v2 &middot; WA Cloud</span>
                </div>
            </div>

            <!-- TAB 3: GALERI MEDIA & BUKTI TRANSFER -->
            <div x-show="activeRailTab === 'media'" style="display: none;" class="flex flex-col h-full min-h-0">
                <div class="wa-sidebar-header px-4 py-3.5 flex items-center justify-between shrink-0">
                    <div>
                        <h2 class="text-sm font-bold text-white leading-tight">Galeri Media & Bukti</h2>
                        <p class="text-[11px] text-emerald-200 mt-0.5"><span class="font-mono" x-text="mediaGalleryItems.length"></span> foto & dokumen tersimpan</p>
                    </div>
                    <button type="button"
                            @click="fetchMediaGallery()"
                            title="Muat Ulang Galeri"
                            class="p-1.5 rounded-lg text-white/90 hover:text-white cursor-pointer shrink-0"
                            style="background: rgba(255,255,255,0.14); border: 1px solid rgba(255,255,255,0.22);">
                        <svg class="w-4 h-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M16.023 9.348h4.992v-.001M2.985 19.644v-4.992m0 0h4.992m-4.993 0 3.181 3.183a8.25 8.25 0 0 0 13.803-3.7M4.031 9.865a8.25 8.25 0 0 1 13.803-3.7l3.181 3.182" /></svg>
                    </button>
                </div>

                <!-- Search & Direction Filter -->
                <div class="px-3.5 py-2.5 border-b border-slate-100 dark:border-slate-800/80 space-y-2 shrink-0">
                    <input type="text"
                           x-model.debounce.300ms="mediaSearch"
                           @input="fetchMediaGallery()"
                           placeholder="Cari nama pelanggan / nomor..."
                           class="wa-search w-full px-3 py-1.5 text-xs rounded-xl">
                    <div class="flex items-center gap-1.5">
                        <button type="button" @click="mediaDirection = 'inbound'; fetchMediaGallery()"
                                :class="mediaDirection === 'inbound' ? 'wa-pill-active' : 'wa-pill'"
                                class="px-2.5 py-1 rounded-full text-[11px] font-semibold cursor-pointer">
                            Dari Pelanggan
                        </button>
                        <button type="button" @click="mediaDirection = 'all'; fetchMediaGallery()"
                                :class="mediaDirection === 'all' ? 'wa-pill-active' : 'wa-pill'"
                                class="px-2.5 py-1 rounded-full text-[11px] font-semibold cursor-pointer">
                            Semua
                        </button>
                        <button type="button" @click="mediaDirection = 'outbound'; fetchMediaGallery()"
                                :class="mediaDirection === 'outbound' ? 'wa-pill-active' : 'wa-pill'"
                                class="px-2.5 py-1 rounded-full text-[11px] font-semibold cursor-pointer">
                            Dari Admin
                        </button>
                    </div>
                </div>

                <!-- Media Grid -->
                <div class="wa-scroll flex-1 overflow-y-auto">
                    <template x-if="mediaLoading">
                        <div class="p-8 text-center text-xs text-slate-400">Memuat galeri media...</div>
                    </template>
                    <template x-if="!mediaLoading && mediaGalleryItems.length === 0">
                        <div class="p-8 text-center text-xs text-slate-400">Belum ada foto atau dokumen.</div>
                    </template>
                    <div x-show="!mediaLoading && mediaGalleryItems.length > 0" class="wa-media-grid">
                        <template x-for="item in mediaGalleryItems" :key="item.id">
                            <div class="rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800/80 overflow-hidden flex flex-col shadow-2xs">
                                <!-- Thumbnail -->
                                <div class="relative bg-slate-100 dark:bg-slate-900 flex items-center justify-center overflow-hidden" style="height: 112px;">
                                    <template x-if="item.message_type === 'image' || item.message_type === 'sticker'">
                                        <img :src="item.media_url"
                                             @click="openLightbox(item.media_url)"
                                             alt="Media"
                                             class="w-full h-full object-cover cursor-pointer hover:scale-105 transition duration-200">
                                    </template>
                                    <template x-if="item.message_type !== 'image' && item.message_type !== 'sticker'">
                                        <a :href="item.media_url" target="_blank" class="flex flex-col items-center justify-center p-2 text-center text-cyan-600 dark:text-cyan-400">
                                            <svg class="w-8 h-8 mb-1" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.6" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 0 0-3.375-3.375h-1.5A1.125 1.125 0 0 1 13.5 7.125v-1.5a3.375 3.375 0 0 0-3.375-3.375H8.25m2.25 0H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 0 0-9-9Z" /></svg>
                                            <span class="text-[10px] font-semibold uppercase" x-text="item.message_type"></span>
                                        </a>
                                    </template>
                                    <span class="absolute top-1.5 right-1.5 px-1.5 py-0.5 rounded text-[9px] font-mono font-bold text-white"
                                          :style="item.direction === 'inbound' ? 'background: rgba(15,23,42,0.72);' : 'background: rgba(5,150,105,0.85);'"
                                          x-text="item.time"></span>
                                </div>

                                <!-- Info + Actions -->
                                <div class="p-2 space-y-1.5 flex-1 flex flex-col justify-between">
                                    <div class="min-w-0">
                                        <p class="text-[11px] font-bold text-slate-800 dark:text-slate-100 truncate" x-text="item.display_name"></p>
                                        <p class="text-[10px] font-mono text-slate-400 truncate" x-text="item.nomor_internet ? ('#' + item.nomor_internet) : ('+' + item.wa_number)"></p>
                                    </div>
                                    <div class="flex items-center gap-1 pt-1">
                                        <button type="button"
                                                @click="openChatFromMedia(item)"
                                                class="flex-1 px-1.5 py-1 rounded-md bg-slate-100 dark:bg-slate-700 hover:bg-slate-200 text-slate-700 dark:text-slate-200 text-[10px] font-semibold cursor-pointer">
                                            Chat
                                        </button>
                                        <template x-if="item.direction === 'inbound' && (item.message_type === 'image' || item.message_type === 'document')">
                                            <button type="button"
                                                    @click="openProofFromMedia(item)"
                                                    class="flex-1 px-1.5 py-1 rounded-md text-[10px] font-semibold cursor-pointer"
                                                    style="background: #ecfdf5; color: #047857; border: 1px solid #a7f3d0;">
                                                Bukti
                                            </button>
                                        </template>
                                        <button type="button"
                                                @click="deleteMediaItem(item)"
                                                title="Hapus media"
                                                class="px-1.5 py-1 rounded-md inline-flex items-center justify-center cursor-pointer shrink-0 transition hover:opacity-85"
                                                style="background: #fff1f2; color: #e11d48; border: 1px solid #fecdd3;">
                                            <svg class="w-3.5 h-3.5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="m14.74 9-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 0 1-2.244 2.077H8.084a2.25 2.25 0 0 1-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 0 0-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 0 1 3.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 0 0-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 0 0-7.5 0" />
                                            </svg>
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </template>
                    </div>
                </div>

                <!-- Sidebar Footer -->
                <div class="wa-sidebar-footer shrink-0 px-4 py-2.5 flex items-center justify-between text-[11px]">
                    <span>&copy; {{ date('Y') }} Media Solusi Network</span>
                    <span class="font-mono text-[10px] text-slate-400 dark:text-slate-500">IMS-v2 &middot; WA Cloud</span>
                </div>
            </div>

            <!-- TAB 4: PENGATURAN (AUTO-REPLY & JAM OPERASIONAL) -->
            <div x-show="activeRailTab === 'autoreply'" x-cloak class="flex flex-col h-full min-h-0">
                <div class="wa-sidebar-header px-4 py-3.5 flex items-center justify-between">
                    <div>
                        <h2 class="text-sm font-bold text-white leading-tight tracking-wide">Pengaturan</h2>
                        <p class="text-[11px] text-emerald-300 mt-0.5 font-mono">
                            <span x-text="autoReplyMeta.server_time ? (autoReplyMeta.server_time + ' WIB') : 'Memuat...'"></span>
                            <span x-show="autoReplyMeta.server_time" x-text="autoReplyMeta.is_within_hours ? ' • Jam Kerja' : ' • Di Luar Jam Kerja'"></span>
                        </p>
                    </div>
                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold"
                          :style="(autoReply.welcome_enabled || autoReply.away_enabled)
                            ? 'background: rgba(16,185,129,0.22); color: #6ee7b7; border: 1px solid rgba(52,211,153,0.4);'
                            : 'background: rgba(255,255,255,0.12); color: #cbd5e1; border: 1px solid rgba(255,255,255,0.2);'"
                          x-text="(autoReply.welcome_enabled || autoReply.away_enabled) ? 'Auto-Reply On' : 'Auto-Reply Off'"></span>
                </div>

                <div class="wa-scroll flex-1 overflow-y-auto p-3.5 space-y-3.5">
                    <!-- Tema Obrolan Shortcut Card -->
                    <button type="button"
                            @click="openThemeModal()"
                            class="w-full text-left p-3 rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800/70 hover:border-emerald-400 dark:hover:border-emerald-500/60 flex items-center justify-between gap-3 cursor-pointer transition">
                        <div class="flex items-center gap-2.5 min-w-0">
                            <span class="w-8 h-8 rounded-lg flex items-center justify-center shrink-0"
                                  :style="`background: ${waTheme.bubbleDark}; color: #fff;`">
                                <svg class="w-4 h-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.9" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M4.098 19.902a3.75 3.75 0 0 0 5.304 0l6.401-6.402M6.75 21A3.75 3.75 0 0 1 3 17.25V4.125C3 3.504 3.504 3 4.125 3h5.25c.621 0 1.125.504 1.125 1.125v4.072M6.75 21a3.75 3.75 0 0 0 3.75-3.75V8.197M6.75 21h13.125c.621 0 1.125-.504 1.125-1.125v-5.25c0-.621-.504-1.125-1.125-1.125h-4.072M10.5 8.197l2.88-2.88c.438-.439 1.15-.439 1.59 0l3.712 3.713c.44.44.44 1.152 0 1.59l-2.879 2.88M6.75 17.25h.008v.008H6.75v-.008Z" />
                                </svg>
                            </span>
                            <div class="min-w-0">
                                <div class="text-xs font-bold text-slate-800 dark:text-slate-100">Tema Obrolan</div>
                                <div class="text-[10px] text-slate-500 dark:text-slate-400 truncate">Ubah warna gelembung &amp; wallpaper chat</div>
                            </div>
                        </div>
                        <svg class="w-4 h-4 text-slate-400 shrink-0" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="m8.25 4.5 7.5 7.5-7.5 7.5" /></svg>
                    </button>

                    <template x-if="autoReplyLoading">
                        <div class="p-8 text-center text-xs text-slate-400">Memuat pengaturan...</div>
                    </template>

                    <div x-show="!autoReplyLoading" class="space-y-2.5">
                        <!-- Dropdown 1: Pesan Sambutan -->
                        <div class="rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800/70 overflow-hidden">
                            <button type="button"
                                    @click="openSettingWelcome = !openSettingWelcome"
                                    class="w-full text-left p-3 flex items-center justify-between gap-2 hover:bg-slate-50 dark:hover:bg-slate-800 transition cursor-pointer">
                                <div class="min-w-0">
                                    <div class="flex items-center gap-2">
                                        <h3 class="text-xs font-bold text-slate-800 dark:text-slate-100">Pesan Sambutan</h3>
                                        <span class="px-1.5 py-0.5 rounded-full text-[9px] font-bold"
                                              :style="autoReply.welcome_enabled
                                                ? 'background: #d1fae5; color: #065f46;'
                                                : 'background: #f1f5f9; color: #64748b;'"
                                              x-text="autoReply.welcome_enabled ? 'Aktif' : 'Nonaktif'"></span>
                                    </div>
                                    <p class="text-[10px] text-slate-500 dark:text-slate-400 mt-0.5 truncate">Balas otomatis saat pelanggan chat pertama kali.</p>
                                </div>
                                <svg class="w-4 h-4 text-slate-400 shrink-0 transition-transform duration-200"
                                     :style="openSettingWelcome ? 'transform: rotate(180deg);' : ''"
                                     xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="m19.5 8.25-7.5 7.5-7.5-7.5" />
                                </svg>
                            </button>

                            <div x-show="openSettingWelcome" x-cloak class="px-3 pb-3 pt-2.5 space-y-2.5 border-t border-slate-100 dark:border-slate-700/70">
                                <div class="flex items-center justify-between">
                                    <span class="text-[11px] font-semibold text-slate-700 dark:text-slate-200">Aktifkan Pesan Sambutan</span>
                                    <button type="button"
                                            @click="autoReply.welcome_enabled = !autoReply.welcome_enabled"
                                            :class="autoReply.welcome_enabled ? 'wa-switch wa-switch-on' : 'wa-switch'"
                                            aria-label="Toggle Pesan Sambutan">
                                        <span class="wa-switch-thumb"></span>
                                    </button>
                                </div>
                                <div>
                                    <label class="block text-[10px] font-semibold text-slate-500 dark:text-slate-400 mb-1">Kirim ulang sambutan jika tidak chat selama</label>
                                    <select x-model.number="autoReply.welcome_cooldown_hours"
                                            class="wa-search w-full px-2.5 py-1.5 text-xs rounded-lg">
                                        <option value="0">Hanya 1x (Chat pertama selamanya)</option>
                                        <option value="12">12 Jam</option>
                                        <option value="24">24 Jam (1 Hari)</option>
                                        <option value="168">7 Hari</option>
                                    </select>
                                </div>
                                <div>
                                    <label class="block text-[10px] font-semibold text-slate-500 dark:text-slate-400 mb-1">
                                        Isi Pesan Sambutan <span class="font-mono text-emerald-600 dark:text-emerald-400">({nama})</span>
                                    </label>
                                    <textarea x-model="autoReply.welcome_message"
                                              rows="4"
                                              placeholder="Halo *{nama}*, selamat datang..."
                                              class="wa-search w-full px-2.5 py-2 text-xs rounded-lg resize-y"></textarea>
                                </div>
                                <button type="button"
                                        @click="saveAutoReply('welcome')"
                                        :disabled="autoReplySaving"
                                        class="wa-send-btn w-full py-2 rounded-xl text-xs font-bold cursor-pointer">
                                    <span x-text="autoReplySaving ? 'Menyimpan...' : 'Simpan & Jalankan'"></span>
                                </button>
                            </div>
                        </div>

                        <!-- Dropdown 2: Di Luar Jam Operasional -->
                        <div class="rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800/70 overflow-hidden">
                            <button type="button"
                                    @click="openSettingAway = !openSettingAway"
                                    class="w-full text-left p-3 flex items-center justify-between gap-2 hover:bg-slate-50 dark:hover:bg-slate-800 transition cursor-pointer">
                                <div class="min-w-0">
                                    <div class="flex items-center gap-2">
                                        <h3 class="text-xs font-bold text-slate-800 dark:text-slate-100">Di Luar Jam Operasional</h3>
                                        <span class="px-1.5 py-0.5 rounded-full text-[9px] font-bold"
                                              :style="autoReply.away_enabled
                                                ? 'background: #d1fae5; color: #065f46;'
                                                : 'background: #f1f5f9; color: #64748b;'"
                                              x-text="autoReply.away_enabled ? 'Aktif' : 'Nonaktif'"></span>
                                    </div>
                                    <p class="text-[10px] text-slate-500 dark:text-slate-400 mt-0.5 truncate">Balas otomatis saat malam hari / hari libur.</p>
                                </div>
                                <svg class="w-4 h-4 text-slate-400 shrink-0 transition-transform duration-200"
                                     :style="openSettingAway ? 'transform: rotate(180deg);' : ''"
                                     xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="m19.5 8.25-7.5 7.5-7.5-7.5" />
                                </svg>
                            </button>

                            <div x-show="openSettingAway" x-cloak class="px-3 pb-3 pt-2.5 space-y-2.5 border-t border-slate-100 dark:border-slate-700/70">
                                <div class="flex items-center justify-between">
                                    <span class="text-[11px] font-semibold text-slate-700 dark:text-slate-200">Aktifkan Di Luar Jam Kerja</span>
                                    <button type="button"
                                            @click="autoReply.away_enabled = !autoReply.away_enabled"
                                            :class="autoReply.away_enabled ? 'wa-switch wa-switch-on' : 'wa-switch'"
                                            aria-label="Toggle Auto-Reply Jam Operasional">
                                        <span class="wa-switch-thumb"></span>
                                    </button>
                                </div>

                                <div>
                                    <label class="block text-[10px] font-semibold text-slate-500 dark:text-slate-400 mb-1">Hari Kerja Aktif</label>
                                    <div class="wa-day-grid">
                                        <template x-for="d in dayOptions" :key="d.num">
                                            <button type="button"
                                                    @click="toggleWorkDay(d.num)"
                                                    :class="autoReply.work_days.includes(d.num) ? 'wa-day-btn wa-day-btn-on' : 'wa-day-btn'"
                                                    x-text="d.label"></button>
                                        </template>
                                    </div>
                                </div>

                                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 8px;">
                                    <div>
                                        <label class="block text-[10px] font-semibold text-slate-500 dark:text-slate-400 mb-1">Jam Buka (WIB)</label>
                                        <input type="time" x-model="autoReply.work_start"
                                               class="wa-search w-full px-2.5 py-1.5 text-xs font-mono rounded-lg">
                                    </div>
                                    <div>
                                        <label class="block text-[10px] font-semibold text-slate-500 dark:text-slate-400 mb-1">Jam Tutup (WIB)</label>
                                        <input type="time" x-model="autoReply.work_end"
                                               class="wa-search w-full px-2.5 py-1.5 text-xs font-mono rounded-lg">
                                    </div>
                                </div>

                                <div>
                                    <label class="block text-[10px] font-semibold text-slate-500 dark:text-slate-400 mb-1">Jeda antar balasan otomatis (anti-spam)</label>
                                    <select x-model.number="autoReply.away_cooldown_hours"
                                            class="wa-search w-full px-2.5 py-1.5 text-xs rounded-lg">
                                        <option value="1">1 Jam</option>
                                        <option value="3">3 Jam</option>
                                        <option value="6">6 Jam</option>
                                        <option value="12">12 Jam</option>
                                        <option value="24">24 Jam</option>
                                    </select>
                                </div>

                                <div>
                                    <label class="block text-[10px] font-semibold text-slate-500 dark:text-slate-400 mb-1">
                                        Isi Pesan Di Luar Jam Kerja <span class="font-mono text-emerald-600 dark:text-emerald-400">({nama}, {jam_operasional})</span>
                                    </label>
                                    <textarea x-model="autoReply.away_message"
                                              rows="4"
                                              placeholder="Saat ini kami sedang di luar jam operasional..."
                                              class="wa-search w-full px-2.5 py-2 text-xs rounded-lg resize-y"></textarea>
                                </div>

                                <button type="button"
                                        @click="saveAutoReply('away')"
                                        :disabled="autoReplySaving"
                                        class="wa-send-btn w-full py-2 rounded-xl text-xs font-bold cursor-pointer">
                                    <span x-text="autoReplySaving ? 'Menyimpan...' : 'Simpan & Jalankan'"></span>
                                </button>
                            </div>
                        </div>

                        <template x-if="autoReplyError">
                            <p class="text-[11px] text-rose-600 dark:text-rose-400 font-medium" x-text="autoReplyError"></p>
                        </template>
                    </div>
                </div>

                <!-- Sidebar Footer -->
                <div class="wa-sidebar-footer shrink-0 px-4 py-2.5 flex items-center justify-between text-[11px]">
                    <span>&copy; {{ date('Y') }} Media Solusi Network</span>
                    <span class="font-mono text-[10px] text-slate-400 dark:text-slate-500">IMS-v2 &middot; WA Cloud</span>
                </div>
            </div>
        </div>

        <!-- Right Pane: Active Thread -->
        <div :class="[activeConv ? 'flex' : 'hidden lg:flex', !waTheme.doodle ? 'wa-canvas-no-doodle' : '']"
             class="flex-1 min-w-0 flex-col h-full min-h-0 wa-canvas">

            <!-- Empty State -->
            <template x-if="!activeConv">
                <div class="flex-1 flex flex-col items-center justify-center p-8 text-center bg-slate-50/85 dark:bg-slate-900/75">
                    <div class="wa-brand-icon w-16 h-16 rounded-2xl flex items-center justify-center mb-4">
                        <svg class="w-8 h-8" viewBox="0 0 24 24" fill="currentColor">
                            <path d="M12.031 2c-5.516 0-9.969 4.453-9.969 9.969 0 1.766.469 3.484 1.344 5l-1.406 5.156 5.281-1.375c1.469.797 3.109 1.219 4.75 1.219 5.516 0 9.969-4.453 9.969-9.969S17.547 2 12.031 2Z"/>
                        </svg>
                    </div>
                    <h3 class="text-base font-bold text-slate-800 dark:text-slate-100">Live Chat WhatsApp Business</h3>
                    <p class="text-xs text-slate-500 dark:text-slate-400 mt-1.5 max-w-sm leading-relaxed">
                        Pilih salah satu percakapan di panel kiri untuk memantau pesan pelanggan dan membalas secara langsung dari IMS.
                    </p>
                </div>
            </template>

            <!-- Active Conversation -->
            <template x-if="activeConv">
                <div class="wa-thread-enter relative flex flex-col h-full min-h-0"
                     :key="activeConv.wa_number"
                     @dragenter.prevent="onDragEnter($event)"
                     @dragover.prevent
                     @dragleave.prevent="onDragLeave($event)"
                     @drop.prevent="onDropFile($event)">
                    <!-- Drag & Drop Overlay -->
                    <div x-show="isDraggingFile"
                         x-transition.opacity
                         style="display: none;"
                         class="absolute inset-0 z-40 bg-emerald-950/70 backdrop-blur-[2px] flex items-center justify-center p-6 pointer-events-none">
                        <div class="w-full max-w-sm rounded-2xl border-2 border-dashed border-emerald-400 bg-slate-900/90 px-6 py-8 text-center shadow-2xl">
                            <div class="w-12 h-12 mx-auto mb-3 rounded-full bg-emerald-500/20 text-emerald-400 flex items-center justify-center">
                                <svg class="w-6 h-6" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="m2.25 15.75 5.159-5.159a2.25 2.25 0 0 1 3.182 0l5.159 5.159m-1.5-1.5 1.409-1.409a2.25 2.25 0 0 1 3.182 0l2.909 2.909m-18 3.75h16.5a1.5 1.5 0 0 0 1.5-1.5V6a1.5 1.5 0 0 0-1.5-1.5H3.75A1.5 1.5 0 0 0 2.25 6v12a1.5 1.5 0 0 0 1.5 1.5Zm10.5-11.25h.008v.008h-.008V8.25Zm.375 0a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0Z" />
                                </svg>
                            </div>
                            <div class="text-sm font-bold text-white">Lepas file atau gambar di sini</div>
                            <div class="text-xs text-emerald-300/80 mt-1">Gambar atau dokumen akan langsung dilampirkan</div>
                        </div>
                    </div>
                    <!-- Chat Header -->
                    <div class="wa-chat-header px-3 sm:px-4 py-2.5 flex items-center justify-between gap-2">
                        <div class="flex items-center gap-2.5 min-w-0 flex-1">
                            <button type="button" @click="closeMobileThread()" class="lg:hidden p-1.5 -ml-1 rounded-full hover:bg-slate-100 dark:hover:bg-slate-800 text-slate-800 dark:text-slate-100 cursor-pointer shrink-0" title="Kembali">
                                <svg class="w-5 h-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.2" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M10.5 19.5 3 12m0 0 7.5-7.5M3 12h18" />
                                </svg>
                            </button>
                            <div @click="toggleContactInfo()"
                                 title="Klik untuk lihat info kontak"
                                 class="flex items-center gap-2.5 min-w-0 flex-1 cursor-pointer rounded-xl py-1 px-1.5 -mx-1.5 hover:bg-slate-100/80 dark:hover:bg-slate-800/70 transition">
                                <div :class="activeConv.nomor_internet ? 'wa-avatar' : 'wa-avatar-wa'"
                                     class="w-9 h-9 sm:w-10 sm:h-10 rounded-full font-bold text-xs flex items-center justify-center shrink-0 uppercase">
                                    <template x-if="activeConv.display_name && !activeConv.display_name.startsWith('+')">
                                        <span x-text="activeConv.display_name.substring(0, 2)"></span>
                                    </template>
                                    <template x-if="!activeConv.display_name || activeConv.display_name.startsWith('+')">
                                        <svg class="w-5 h-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.9" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 6a3.75 3.75 0 1 1-7.5 0 3.75 3.75 0 0 1 7.5 0ZM4.501 20.118a7.5 7.5 0 0 1 14.998 0A17.933 17.933 0 0 1 12 21.75c-2.676 0-5.216-.584-7.499-1.632Z" />
                                        </svg>
                                    </template>
                                </div>
                                <div class="min-w-0 flex-1">
                                    <div class="flex items-center gap-1.5 min-w-0">
                                        <h3 class="text-[13px] sm:text-sm font-bold text-slate-900 dark:text-slate-100 truncate" x-text="activeConv.display_name"></h3>
                                        <template x-if="activeConv.nomor_internet">
                                            <a :href="'{{ url('/finance/pelanggan') }}/' + encodeURIComponent(activeConv.nomor_internet)"
                                               @click.stop
                                               target="_blank"
                                               class="hidden sm:inline-flex px-1.5 py-0.5 rounded bg-cyan-50 dark:bg-cyan-500/15 text-cyan-700 dark:text-cyan-300 border border-cyan-200 dark:border-cyan-500/30 text-[10px] font-mono font-semibold hover:bg-cyan-100 transition shrink-0"
                                               x-text="'#' + activeConv.nomor_internet"></a>
                                        </template>
                                    </div>
                                    <div class="flex items-center gap-1.5 min-w-0 mt-0.5">
                                        <p class="text-[10px] sm:text-[11px] font-mono text-slate-500 dark:text-slate-400 truncate"
                                           x-text="activeConv.display_name && activeConv.display_name.startsWith('+') ? 'Info kontak' : ('+' + activeConv.wa_number)"></p>
                                        <span class="hidden sm:inline text-[10px] text-slate-400">&bull; klik info</span>
                                        <template x-if="activeConv.nomor_internet">
                                            <a :href="'{{ url('/finance/pelanggan') }}/' + encodeURIComponent(activeConv.nomor_internet)"
                                               @click.stop
                                               target="_blank"
                                               class="sm:hidden px-1.5 rounded bg-cyan-50 dark:bg-cyan-500/15 text-cyan-700 dark:text-cyan-300 border border-cyan-200 dark:border-cyan-500/30 text-[9.5px] font-mono font-semibold shrink-0"
                                               x-text="'#' + activeConv.nomor_internet"></a>
                                        </template>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="relative flex items-center gap-1.5 shrink-0" @click.away="headerMenuOpen = false">
                            <template x-if="activeConv.is_blocked">
                                <span class="px-2 py-0.5 rounded-full bg-rose-500/15 text-rose-500 border border-rose-500/30 text-[10px] font-semibold">Diblokir</span>
                            </template>
                            <button type="button"
                                    @click="headerMenuOpen = !headerMenuOpen"
                                    title="Menu obrolan"
                                    class="w-9 h-9 rounded-full flex items-center justify-center text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800 transition cursor-pointer">
                                <svg class="w-5 h-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 6.75a.75.75 0 1 1 0-1.5.75.75 0 0 1 0 1.5ZM12 12.75a.75.75 0 1 1 0-1.5.75.75 0 0 1 0 1.5ZM12 18.75a.75.75 0 1 1 0-1.5.75.75 0 0 1 0 1.5Z" />
                                </svg>
                            </button>

                            <!-- Header 3-Dot Dropdown Menu -->
                            <div x-show="headerMenuOpen"
                                 x-transition.opacity
                                 style="display: none; top: 100%; right: 0; margin-top: 6px; z-index: 60;"
                                 class="absolute w-56 rounded-xl bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 shadow-2xl py-1.5 text-xs">
                                <button type="button"
                                        @click="headerMenuOpen = false; if (!contactInfoOpen) toggleContactInfo()"
                                        class="w-full text-left px-3.5 py-2 hover:bg-slate-100 dark:hover:bg-slate-700/70 text-slate-700 dark:text-slate-200 flex items-center gap-2.5 cursor-pointer transition">
                                    <svg class="w-4 h-4 text-slate-400 shrink-0" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="m11.25 11.25.041-.02a.75.75 0 0 1 1.063.852l-.708 2.836a.75.75 0 0 0 1.063.853l.041-.021M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9-3.75h.008v.008H12V8.25Z" />
                                    </svg>
                                    <span>Info kontak</span>
                                </button>

                                <button type="button"
                                        @click="openChatSearch()"
                                        class="w-full text-left px-3.5 py-2 hover:bg-slate-100 dark:hover:bg-slate-700/70 text-slate-700 dark:text-slate-200 flex items-center gap-2.5 cursor-pointer transition">
                                    <svg class="w-4 h-4 text-slate-400 shrink-0" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="m21 21-5.197-5.197m0 0A7.5 7.5 0 1 0 5.196 5.196a7.5 7.5 0 0 0 10.607 10.607Z" />
                                    </svg>
                                    <span>Cari pesan</span>
                                </button>

                                <button type="button"
                                        @click="headerMenuOpen = false; openThemeModal()"
                                        class="w-full text-left px-3.5 py-2 hover:bg-slate-100 dark:hover:bg-slate-700/70 text-slate-700 dark:text-slate-200 flex items-center gap-2.5 cursor-pointer transition">
                                    <svg class="w-4 h-4 text-slate-400 shrink-0" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M4.098 19.902a3.75 3.75 0 0 0 5.304 0l6.401-6.402M6.75 21A3.75 3.75 0 0 1 3 17.25V4.125C3 3.504 3.504 3 4.125 3h5.25c.621 0 1.125.504 1.125 1.125v4.072M6.75 21a3.75 3.75 0 0 0 3.75-3.75V8.197M6.75 21h13.125c.621 0 1.125-.504 1.125-1.125v-5.25c0-.621-.504-1.125-1.125-1.125h-4.072M10.5 8.197l2.88-2.88c.438-.439 1.15-.439 1.59 0l3.712 3.713c.44.44.44 1.152 0 1.59l-2.879 2.88M6.75 17.25h.008v.008H6.75v-.008Z" />
                                    </svg>
                                    <span>Tema obrolan</span>
                                </button>

                                <template x-if="!activeConv.nomor_internet || activeConv.is_manual_link">
                                    <button type="button"
                                            @click="headerMenuOpen = false; openLinkCustomerModal(activeConv)"
                                            class="w-full text-left px-3.5 py-2 hover:bg-slate-100 dark:hover:bg-slate-700/70 text-cyan-700 dark:text-cyan-300 flex items-center gap-2.5 cursor-pointer transition font-medium">
                                        <svg class="w-4 h-4 shrink-0" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M18 7.5v3m0 0v3m0-3h3m-3 0h-3m-2.25-4.125a3.375 3.375 0 1 1-6.75 0 3.375 3.375 0 0 1 6.75 0ZM3 19.235v-.11a6.375 6.375 0 0 1 12.75 0v.109A12.318 12.318 0 0 1 9.374 21c-2.331 0-4.512-.645-6.374-1.766Z" />
                                        </svg>
                                        <span x-text="activeConv.is_manual_link ? 'Edit tanda user' : 'Tandai sebagai user'"></span>
                                    </button>
                                </template>

                                <button type="button"
                                        @click="exportConversation(activeConv)"
                                        class="w-full text-left px-3.5 py-2 hover:bg-slate-100 dark:hover:bg-slate-700/70 text-slate-700 dark:text-slate-200 flex items-center gap-2.5 cursor-pointer transition">
                                    <svg class="w-4 h-4 text-slate-400 shrink-0" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75V16.5M16.5 12 12 16.5m0 0L7.5 12m4.5 4.5V3" />
                                    </svg>
                                    <span>Export obrolan</span>
                                </button>

                                <button type="button"
                                        @click="closeActiveChat()"
                                        class="w-full text-left px-3.5 py-2 hover:bg-slate-100 dark:hover:bg-slate-700/70 text-slate-700 dark:text-slate-200 flex items-center gap-2.5 cursor-pointer transition">
                                    <svg class="w-4 h-4 text-slate-400 shrink-0" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
                                    </svg>
                                    <span>Tutup obrolan</span>
                                </button>

                                <div class="my-1 border-t border-slate-100 dark:border-slate-700/80"></div>

                                <button type="button"
                                        @click="toggleBlockConv(activeConv)"
                                        class="w-full text-left px-3.5 py-2 hover:bg-amber-50 dark:hover:bg-amber-950/40 text-amber-600 dark:text-amber-400 flex items-center gap-2.5 cursor-pointer transition font-medium">
                                    <svg class="w-4 h-4 shrink-0" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M18.364 18.364A9 9 0 0 0 5.636 5.636m12.728 12.728A9 9 0 0 1 5.636 5.636m12.728 12.728L5.636 5.636" />
                                    </svg>
                                    <span x-text="activeConv.is_blocked ? 'Buka blokir' : 'Blokir kontak'"></span>
                                </button>

                                <button type="button"
                                        @click="headerMenuOpen = false; deleteConversation(activeConv)"
                                        class="w-full text-left px-3.5 py-2 hover:bg-rose-50 dark:hover:bg-rose-950/50 text-rose-600 dark:text-rose-400 flex items-center gap-2.5 cursor-pointer transition font-medium">
                                    <svg class="w-4 h-4 shrink-0" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="m14.74 9-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 0 1-2.244 2.077H8.084a2.25 2.25 0 0 1-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 0 0-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 0 1 3.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 0 0-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 0 0-7.5 0" />
                                    </svg>
                                    <span>Hapus obrolan</span>
                                </button>
                            </div>
                        </div>
                    </div>

                    <!-- Inline Search Bar in Chat -->
                    <div x-show="chatSearchOpen"
                         x-transition.opacity
                         style="display: none;"
                         class="px-4 py-2 bg-slate-50 dark:bg-slate-900/90 border-b border-slate-200 dark:border-slate-800 flex items-center gap-2 shrink-0">
                        <svg class="w-4 h-4 text-slate-400 shrink-0" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="m21 21-5.197-5.197m0 0A7.5 7.5 0 1 0 5.196 5.196a7.5 7.5 0 0 0 10.607 10.607Z" />
                        </svg>
                        <input type="text"
                               x-ref="chatSearchInput"
                               x-model="chatSearchQuery"
                               @keydown.escape="closeChatSearch()"
                               placeholder="Cari pesan di obrolan ini..."
                               class="flex-1 bg-transparent text-xs text-slate-800 dark:text-slate-100 placeholder-slate-400 focus:outline-none">
                        <span x-show="chatSearchQuery.trim()" class="text-[11px] font-mono text-slate-400" x-text="displayedMessages.length + ' hasil'"></span>
                        <button type="button" @click="closeChatSearch()" class="p-1 rounded-full hover:bg-slate-200 dark:hover:bg-slate-800 text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 cursor-pointer" title="Tutup pencarian">
                            <svg class="w-4 h-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
                            </svg>
                        </button>
                    </div>

                    <!-- Message Thread -->
                    <div x-ref="chatScroll" class="wa-scroll flex-1 overflow-y-auto px-5 sm:px-10 pt-5" style="padding-bottom: 28px;">
                        <template x-if="loadingMessages && messages.length === 0">
                            <div class="h-full flex items-center justify-center">
                                <span class="wa-date-pill px-3.5 py-1.5 rounded-full text-[11px] font-medium inline-flex items-center gap-2">
                                    <span class="w-2 h-2 rounded-full bg-emerald-500 animate-ping"></span>
                                    <span>Memuat percakapan...</span>
                                </span>
                            </div>
                        </template>
                        <template x-for="(msg, idx) in displayedMessages" :key="msg.id">
                            <div>
                                <!-- Date Divider -->
                                <template x-if="idx === 0 || (msg.date_label && msg.date_label !== displayedMessages[idx - 1].date_label)">
                                    <div class="flex justify-center my-4">
                                        <span class="wa-date-pill px-3.5 py-1 rounded-full text-[11px] font-semibold tracking-wide" x-text="msg.date_label"></span>
                                    </div>
                                </template>

                                <!-- Message Bubble with Avatar -->
                                <div class="wa-msg-row-wrap relative"
                                     @touchstart.passive="onMsgTouchStart(msg, $event)"
                                     @touchmove.passive="onMsgTouchMove(msg, $event)"
                                     @touchend="onMsgTouchEnd(msg)"
                                     @touchcancel="onMsgTouchEnd(msg)"
                                     :style="swipeMsgId === msg.id ? ('transform: translateX(' + swipeOffset + 'px); transition: none;') : 'transform: translateX(0); transition: transform 0.18s ease;'"
                                     :class="[
                                        msg.direction === 'outbound' ? 'flex justify-end items-start gap-1.5' : 'flex justify-start items-start gap-1.5',
                                        (idx > 0 && displayedMessages[idx - 1].direction === msg.direction && msg.date_label === displayedMessages[idx - 1].date_label) ? 'mt-1' : 'mt-3'
                                     ]">
                                    <!-- Mobile Swipe-Right Reply Indicator -->
                                    <div x-show="swipeMsgId === msg.id && swipeOffset > 12"
                                         style="display: none; left: -34px;"
                                         :class="swipeOffset >= 52 ? 'bg-emerald-500 text-white scale-110' : 'bg-slate-200 dark:bg-slate-700 text-slate-600 dark:text-slate-200'"
                                         class="absolute top-1/2 -translate-y-1/2 w-7 h-7 rounded-full flex items-center justify-center shadow-sm transition-colors pointer-events-none">
                                        <svg class="w-3.5 h-3.5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.2" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 15 3 9m0 0 6-6M3 9h12a6 6 0 0 1 0 12h-3" />
                                        </svg>
                                    </div>
                                    <!-- Inbound Avatar (Left, shown on first bubble of group) -->
                                    <template x-if="msg.direction !== 'outbound'">
                                        <div class="w-7 h-7 shrink-0">
                                            <template x-if="idx === 0 || displayedMessages[idx - 1].direction !== msg.direction || msg.date_label !== displayedMessages[idx - 1].date_label">
                                                <div :class="activeConv && activeConv.nomor_internet ? 'wa-avatar' : 'wa-avatar-wa'"
                                                     class="w-7 h-7 rounded-full text-[10px] font-bold flex items-center justify-center uppercase shadow-xs">
                                                    <template x-if="activeConv && activeConv.display_name && !activeConv.display_name.startsWith('+')">
                                                        <span x-text="activeConv.display_name.substring(0, 2)"></span>
                                                    </template>
                                                    <template x-if="!activeConv || !activeConv.display_name || activeConv.display_name.startsWith('+')">
                                                        <svg class="w-3.5 h-3.5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                                            <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 6a3.75 3.75 0 1 1-7.5 0 3.75 3.75 0 0 1 7.5 0ZM4.501 20.118a7.5 7.5 0 0 1 14.998 0A17.933 17.933 0 0 1 12 21.75c-2.676 0-5.216-.584-7.499-1.632Z" />
                                                        </svg>
                                                    </template>
                                                </div>
                                            </template>
                                        </div>
                                    </template>

                                     <!-- Outbound 3-Dot Action Menu (Left of bubble) -->
                                     <template x-if="msg.direction === 'outbound'">
                                         <div class="relative self-center shrink-0" @click.away="if (openMsgMenuId === msg.id) openMsgMenuId = null">
                                             <button type="button"
                                                     @click.stop="toggleMsgMenu(msg.id, $event)"
                                                     :class="openMsgMenuId === msg.id ? 'wa-msg-more-btn wa-msg-more-open' : 'wa-msg-more-btn'"
                                                     title="Opsi pesan">
                                                 <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="currentColor">
                                                     <circle cx="12" cy="5" r="2"/><circle cx="12" cy="12" r="2"/><circle cx="12" cy="19" r="2"/>
                                                 </svg>
                                             </button>
                                             <div x-show="openMsgMenuId === msg.id" x-cloak :class="openMsgMenuUp ? 'wa-msg-menu wa-msg-menu-up' : 'wa-msg-menu'" style="right: 0;">
                                                 <button type="button" @click="startReplyTo(msg)" class="wa-msg-menu-item text-slate-700 dark:text-slate-200">
                                                     <svg class="w-3.5 h-3.5 text-emerald-500" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M9 15 3 9m0 0 6-6M3 9h12a6 6 0 0 1 0 12h-3" /></svg>
                                                     <span>Balas</span>
                                                 </button>
                                                 <template x-if="msg.body">
                                                     <button type="button" @click="copyMessageText(msg)" class="wa-msg-menu-item text-slate-700 dark:text-slate-200">
                                                         <svg class="w-3.5 h-3.5 text-slate-400" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M15.666 3.888A2.25 2.25 0 0 0 13.5 2.25h-3c-1.03 0-1.9.693-2.166 1.638m7.332 0c.055.194.084.4.084.612v0a.75.75 0 0 1-.75.75H9a.75.75 0 0 1-.75-.75v0c0-.212.03-.418.084-.612m7.332 0c.646.049 1.288.11 1.927.184 1.1.128 1.907 1.077 1.907 2.185V19.5a2.25 2.25 0 0 1-2.25 2.25H6.75A2.25 2.25 0 0 1 4.5 19.5V6.257c0-1.108.806-2.057 1.907-2.185a48.208 48.208 0 0 1 1.927-.184" /></svg>
                                                         <span>Salin</span>
                                                     </button>
                                                 </template>
                                                 <button type="button" @click="openEditMsgModal(msg)" class="wa-msg-menu-item text-slate-700 dark:text-slate-200">
                                                     <svg class="w-3.5 h-3.5 text-cyan-600" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="m16.862 4.487 1.687-1.688a1.875 1.875 0 1 1 2.652 2.652L10.582 16.07a4.5 4.5 0 0 1-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 0 1 1.13-1.897l8.932-8.931Zm0 0L19.5 7.125" /></svg>
                                                     <span>Edit</span>
                                                 </button>
                                                 <button type="button" @click="deleteChatMessage(msg)" class="wa-msg-menu-item text-rose-600 dark:text-rose-400">
                                                     <svg class="w-3.5 h-3.5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="m14.74 9-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 0 1-2.244 2.077H8.084a2.25 2.25 0 0 1-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 0 0-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 0 1 3.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 0 0-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 0 0-7.5 0" /></svg>
                                                     <span>Hapus</span>
                                                 </button>
                                             </div>
                                         </div>
                                     </template>

                                    <div :class="[
                                            msg.direction === 'outbound' ? 'wa-bubble wa-bubble-out' : 'wa-bubble wa-bubble-in',
                                            (idx === 0 || displayedMessages[idx - 1].direction !== msg.direction || msg.date_label !== displayedMessages[idx - 1].date_label) ? 'wa-tail' : '',
                                            msg.reaction_emoji ? 'mb-2.5' : ''
                                         ]">
                                        <template x-if="msg.reply_to">
                                            <div class="mb-1.5 px-2.5 py-1.5 rounded-lg bg-black/5 dark:bg-black/25 border-l-4 border-emerald-500 text-[11px] max-w-[260px]">
                                                <div class="font-bold text-emerald-700 dark:text-emerald-400 truncate" x-text="msg.reply_to.sender"></div>
                                                <div class="text-slate-600 dark:text-slate-300 truncate mt-0.5" x-text="msg.reply_to.body || '(Media)'"></div>
                                            </div>
                                        </template>
                                        <template x-if="msg.media_url && (msg.message_type === 'image' || msg.message_type === 'sticker')">
                                            <img :src="msg.media_url"
                                                 @click="openLightbox(msg.media_url)"
                                                 alt="Gambar WhatsApp"
                                                 class="rounded-lg max-h-64 w-auto object-cover cursor-pointer mb-1.5 shadow-2xs"
                                                 style="max-width: 260px;">
                                        </template>
                                        <template x-if="msg.media_url && msg.message_type === 'video'">
                                            <video :src="msg.media_url" controls class="rounded-lg max-h-64 mb-1.5" style="max-width: 260px;"></video>
                                        </template>
                                        <template x-if="msg.media_url && msg.message_type === 'audio'">
                                            <audio :src="msg.media_url" controls class="mb-1.5" style="max-width: 250px;"></audio>
                                        </template>
                                        <template x-if="msg.media_url && msg.message_type === 'document'">
                                            <a :href="msg.media_url" target="_blank" class="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg bg-slate-100 dark:bg-slate-800 text-xs font-semibold text-cyan-700 dark:text-cyan-300 mb-1.5">
                                                <span>Buka Dokumen</span>
                                            </a>
                                        </template>
                                        <template x-if="msg.body">
                                            <div class="wa-msg-text" x-html="formatWaText(msg.body)"></div>
                                        </template>
                                        <template x-if="msg.direction === 'inbound' && msg.media_url && (msg.message_type === 'image' || msg.message_type === 'document')">
                                            <div class="mt-2 pt-1.5 border-t border-slate-100 dark:border-slate-700/70">
                                                <button type="button"
                                                        @click="openBillingProofModal(msg)"
                                                        class="w-full inline-flex items-center justify-center gap-1.5 px-2.5 py-1.5 rounded-lg text-[11px] font-semibold transition cursor-pointer"
                                                        style="background: #ecfdf5; color: #047857; border: 1px solid #a7f3d0;">
                                                    <svg class="w-3.5 h-3.5 shrink-0" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75V16.5m-13.5-9L12 3m0 0 4.5 4.5M12 3v13.5" />
                                                    </svg>
                                                    <span>Jadikan Bukti Bayar</span>
                                                </button>
                                            </div>
                                        </template>
                                        <div class="wa-msg-meta font-mono"
                                             :class="msg.direction === 'outbound' ? 'wa-tick-muted' : 'text-slate-400'">
                                            <span x-text="msg.time"></span>
                                            <template x-if="msg.direction === 'outbound'">
                                                <span class="inline-flex items-center"
                                                      :class="msg.status === 'read' ? 'wa-tick-read' : (msg.status === 'failed' ? 'text-rose-500' : 'wa-tick-muted')">
                                                    <template x-if="msg.status === 'read' || msg.status === 'delivered'">
                                                        <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1.5 12.5 6.5 17.5 16 7.5"/><path d="M11.5 16.5 12.5 17.5 22 7.5"/></svg>
                                                    </template>
                                                    <template x-if="msg.status === 'sent'">
                                                        <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg>
                                                    </template>
                                                    <template x-if="msg.status === 'pending'">
                                                        <svg class="w-3 h-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>
                                                    </template>
                                                    <template x-if="msg.status === 'failed'">
                                                        <span class="font-bold">!</span>
                                                    </template>
                                                </span>
                                            </template>
                                        </div>
                                        <template x-if="msg.reaction_emoji">
                                            <span class="absolute -bottom-3 px-1.5 py-0.5 rounded-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 shadow-sm text-xs leading-none select-none"
                                                  :style="msg.direction === 'outbound' ? 'right: 8px;' : 'left: 8px;'"
                                                  x-text="msg.reaction_emoji"></span>
                                        </template>
                                    </div>

                                    <!-- Inbound 3-Dot Action Menu (Right of bubble) -->
                                    <template x-if="msg.direction !== 'outbound'">
                                        <div class="relative self-center shrink-0" @click.away="if (openMsgMenuId === msg.id) openMsgMenuId = null">
                                            <button type="button"
                                                    @click.stop="toggleMsgMenu(msg.id, $event)"
                                                    :class="openMsgMenuId === msg.id ? 'wa-msg-more-btn wa-msg-more-open' : 'wa-msg-more-btn'"
                                                    title="Opsi pesan">
                                                <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="currentColor">
                                                    <circle cx="12" cy="5" r="2"/><circle cx="12" cy="12" r="2"/><circle cx="12" cy="19" r="2"/>
                                                </svg>
                                            </button>
                                            <div x-show="openMsgMenuId === msg.id" x-cloak :class="openMsgMenuUp ? 'wa-msg-menu wa-msg-menu-up' : 'wa-msg-menu'" style="left: 0;">
                                                <button type="button" @click="startReplyTo(msg)" class="wa-msg-menu-item text-slate-700 dark:text-slate-200">
                                                    <svg class="w-3.5 h-3.5 text-emerald-500" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M9 15 3 9m0 0 6-6M3 9h12a6 6 0 0 1 0 12h-3" /></svg>
                                                    <span>Balas</span>
                                                </button>
                                                <template x-if="msg.body">
                                                    <button type="button" @click="copyMessageText(msg)" class="wa-msg-menu-item text-slate-700 dark:text-slate-200">
                                                        <svg class="w-3.5 h-3.5 text-slate-400" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M15.666 3.888A2.25 2.25 0 0 0 13.5 2.25h-3c-1.03 0-1.9.693-2.166 1.638m7.332 0c.055.194.084.4.084.612v0a.75.75 0 0 1-.75.75H9a.75.75 0 0 1-.75-.75v0c0-.212.03-.418.084-.612m7.332 0c.646.049 1.288.11 1.927.184 1.1.128 1.907 1.077 1.907 2.185V19.5a2.25 2.25 0 0 1-2.25 2.25H6.75A2.25 2.25 0 0 1 4.5 19.5V6.257c0-1.108.806-2.057 1.907-2.185a48.208 48.208 0 0 1 1.927-.184" /></svg>
                                                        <span>Salin</span>
                                                    </button>
                                                </template>
                                                <button type="button" @click="deleteChatMessage(msg)" class="wa-msg-menu-item text-rose-600 dark:text-rose-400">
                                                    <svg class="w-3.5 h-3.5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="m14.74 9-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 0 1-2.244 2.077H8.084a2.25 2.25 0 0 1-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 0 0-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 0 1 3.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 0 0-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 0 0-7.5 0" /></svg>
                                                    <span>Hapus</span>
                                                </button>
                                            </div>
                                        </div>
                                    </template>

                                    <!-- Outbound Avatar (Right, shown on first bubble of group) -->
                                    <template x-if="msg.direction === 'outbound'">
                                        <div class="w-7 h-7 shrink-0">
                                            <template x-if="idx === 0 || displayedMessages[idx - 1].direction !== msg.direction || msg.date_label !== displayedMessages[idx - 1].date_label">
                                                <div class="w-7 h-7 rounded-full text-[10px] font-bold flex items-center justify-center uppercase text-white shadow-xs"
                                                     style="background: linear-gradient(135deg, #075e54 0%, #128c7e 100%);"
                                                     :title="msg.sent_by || 'Admin'"
                                                     x-text="(msg.sent_by || 'AD').substring(0, 2)"></div>
                                            </template>
                                        </div>
                                    </template>
                                </div>
                            </div>
                        </template>
                    </div>

                    <!-- Composer -->
                    <div class="wa-composer-bar space-y-2">
                        <!-- 24h Window Expired / New Chat Banner: Send Official Meta Template -->
                        <template x-if="activeConv && !activeConv.window_open && !activeConv.is_blocked">
                            <div class="px-3.5 py-2 rounded-2xl bg-amber-50/95 dark:bg-amber-950/60 border border-amber-200 dark:border-amber-800/70 flex items-center justify-between gap-2.5 text-xs shadow-xs">
                                <span class="text-amber-800 dark:text-amber-200 text-[11px] leading-snug">
                                    Sesi 24 jam belum aktif. Gunakan <strong>Template Meta</strong> untuk memulai/membuka chat.
                                </span>
                                <button type="button"
                                        @click="openMetaTemplateModal()"
                                        class="px-3 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-[11px] font-bold shrink-0 cursor-pointer transition shadow-2xs">
                                    Kirim Template Meta
                                </button>
                            </div>
                        </template>

                        <!-- Reply Quote Preview -->
                        <template x-if="replyingTo">
                            <div class="flex items-center justify-between gap-2.5 px-3 py-2 rounded-2xl bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 border-l-4 border-l-emerald-500 shadow-sm">
                                <div class="min-w-0 flex-1">
                                    <p class="text-[11px] font-bold text-emerald-600 dark:text-emerald-400 truncate"
                                       x-text="replyingTo.direction === 'outbound' ? (replyingTo.sent_by || 'Admin') : (activeConv?.display_name || ('+' + activeConv?.wa_number))"></p>
                                    <p class="text-xs text-slate-500 dark:text-slate-300 truncate mt-0.5"
                                       x-text="replyingTo.body || (replyingTo.media_url ? '[' + (replyingTo.message_type || 'Media') + ']' : '')"></p>
                                </div>
                                <button type="button" @click="cancelReply()" class="p-1 rounded-full hover:bg-slate-100 dark:hover:bg-slate-700 text-slate-400 hover:text-rose-500 cursor-pointer shrink-0" title="Batal balas">
                                    <svg class="w-4 h-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
                                    </svg>
                                </button>
                            </div>
                        </template>

                        <!-- Attachment Preview Chip (File Upload OR Template Image) -->
                        <template x-if="selectedFile || selectedTemplateMedia">
                            <div class="flex items-center justify-between gap-2.5 px-3 py-2 rounded-2xl bg-white dark:bg-slate-800 border border-emerald-200 dark:border-emerald-700/60 shadow-sm">
                                <div class="flex items-center gap-2.5 min-w-0">
                                    <template x-if="selectedFilePreview || (selectedTemplateMedia && selectedTemplateMedia.url)">
                                        <img :src="selectedFilePreview || selectedTemplateMedia.url" @click="openLightbox(selectedFilePreview || selectedTemplateMedia.url)" class="w-10 h-10 rounded-lg object-cover border border-slate-200 dark:border-slate-700 cursor-pointer shrink-0" alt="Preview">
                                    </template>
                                    <template x-if="!selectedFilePreview && !selectedTemplateMedia">
                                        <div class="w-10 h-10 rounded-lg bg-emerald-50 dark:bg-emerald-500/15 text-emerald-600 dark:text-emerald-400 flex items-center justify-center shrink-0">
                                            <svg class="w-5 h-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 0 0-3.375-3.375h-1.5A1.125 1.125 0 0 1 13.5 7.125v-1.5a3.375 3.375 0 0 0-3.375-3.375H8.25m2.25 0H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 0 0-9-9Z" />
                                            </svg>
                                        </div>
                                    </template>
                                    <div class="min-w-0">
                                        <p class="text-xs font-semibold text-slate-800 dark:text-slate-100 truncate" x-text="selectedFile ? selectedFile.name : ('Gambar Template ' + selectedTemplateMedia.name)"></p>
                                        <p class="text-[10px] font-mono text-slate-400" x-text="selectedFile ? ((selectedFile.size / 1024).toFixed(1) + ' KB') : 'Otomatis ikut terkirim bersama pesan'"></p>
                                    </div>
                                </div>
                                <button type="button" @click="clearAttachment()" class="p-1 rounded-full hover:bg-slate-100 dark:hover:bg-slate-700 text-slate-400 hover:text-rose-500 cursor-pointer shrink-0" title="Hapus lampiran">
                                    <svg class="w-4 h-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
                                    </svg>
                                </button>
                            </div>
                        </template>

                        <template x-if="sendError">
                            <div class="px-3 py-1.5 rounded-xl bg-rose-50 dark:bg-rose-950/50 border border-rose-200 dark:border-rose-800 text-[11px] text-rose-700 dark:text-rose-300" x-text="sendError"></div>
                        </template>

                        <template x-if="activeConv.is_blocked">
                            <div class="px-4 py-3 rounded-2xl bg-slate-100 dark:bg-slate-800/90 border border-slate-200 dark:border-slate-700 flex items-center justify-between gap-3 text-xs">
                                <span class="text-slate-600 dark:text-slate-300">Kontak ini diblokir. Buka blokir untuk mengirim pesan.</span>
                                <button type="button"
                                        @click="toggleBlockConv(activeConv)"
                                        class="px-3 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white font-semibold cursor-pointer shrink-0 transition">
                                    Buka Blokir
                                </button>
                            </div>
                        </template>

                        <form x-show="!activeConv.is_blocked" @submit.prevent="sendMessage()" class="flex items-end gap-2.5">
                            <input type="file"
                                   x-ref="fileInput"
                                   @change="onFileSelected($event)"
                                   accept="image/*,.pdf,.doc,.docx,.xls,.xlsx,.txt,.zip"
                                   class="hidden">

                            <div class="wa-composer-pill relative flex-1 flex items-end gap-1.5" style="padding: 5px 7px; min-height: 46px;" @click.away="emojiOpen = false">
                                <!-- Slash (/) Command Quick Reply Picker -->
                                <div x-show="slashMenuOpen && filteredSlashTemplates.length > 0"
                                     x-transition.opacity
                                     style="display: none;"
                                     class="wa-slash-popover">
                                    <div class="px-3.5 py-2 border-b border-slate-100 dark:border-slate-700/80 bg-slate-50/80 dark:bg-slate-900/40 flex items-center justify-between text-[11px]">
                                        <span class="font-bold text-slate-700 dark:text-slate-200">Balasan Cepat (<span class="font-mono text-emerald-600">/</span>)</span>
                                        <span class="text-[10px] text-slate-400">↑↓ pilih • Enter pakai</span>
                                    </div>
                                    <div class="wa-scroll max-h-56 overflow-y-auto divide-y divide-slate-100 dark:divide-slate-700/70">
                                        <template x-for="(tpl, sIdx) in filteredSlashTemplates" :key="tpl.id">
                                            <button type="button"
                                                    @click="applyQuickReply(tpl)"
                                                    :class="sIdx === slashSelectedIndex ? 'bg-emerald-50 dark:bg-emerald-500/15' : 'hover:bg-slate-50 dark:hover:bg-slate-800/60'"
                                                    class="w-full text-left px-3.5 py-2.5 transition cursor-pointer block">
                                                <div class="flex items-center gap-2.5">
                                                    <template x-if="tpl.media_url">
                                                        <img :src="tpl.media_url" class="w-9 h-9 rounded-lg object-cover border border-slate-200 dark:border-slate-700 shrink-0" alt="">
                                                    </template>
                                                    <div class="min-w-0 flex-1">
                                                        <div class="flex items-center gap-2">
                                                            <span class="px-2 py-0.5 rounded bg-emerald-100 dark:bg-emerald-500/20 text-emerald-800 dark:text-emerald-300 text-[11px] font-mono font-bold shrink-0" x-text="'/' + tpl.shortcut"></span>
                                                            <span class="text-xs font-semibold text-slate-800 dark:text-slate-100 truncate" x-text="tpl.title"></span>
                                                        </div>
                                                        <p class="text-[11px] text-slate-500 dark:text-slate-400 truncate mt-1" x-text="tpl.message || '(Gambar)'"></p>
                                                    </div>
                                                </div>
                                            </button>
                                        </template>
                                    </div>
                                </div>

                                <!-- Emoji Picker Popover -->
                                <div x-show="emojiOpen"
                                     x-transition:enter="transition ease-out duration-150"
                                     x-transition:enter-start="opacity-0 translate-y-2 scale-95"
                                     x-transition:enter-end="opacity-100 translate-y-0 scale-100"
                                     x-transition:leave="transition ease-in duration-100"
                                     x-transition:leave-start="opacity-100 translate-y-0 scale-100"
                                     x-transition:leave-end="opacity-0 translate-y-2 scale-95"
                                     style="display: none;"
                                     class="wa-emoji-popover">
                                    <div class="flex items-center gap-1 px-2.5 py-2 border-b border-slate-100 dark:border-slate-700/80 bg-slate-50/70 dark:bg-slate-900/40">
                                        <template x-for="cat in emojiCategories" :key="cat.key">
                                            <button type="button"
                                                    @click="emojiTab = cat.key"
                                                    :class="emojiTab === cat.key ? 'wa-pill-active' : 'wa-pill'"
                                                    class="px-2.5 py-1 rounded-full text-[11px] font-semibold cursor-pointer"
                                                    x-text="cat.label"></button>
                                        </template>
                                    </div>
                                    <div class="wa-scroll wa-emoji-grid">
                                        <template x-for="em in activeEmojis" :key="em">
                                            <button type="button"
                                                    @click="insertEmoji(em)"
                                                    class="wa-emoji-btn cursor-pointer"
                                                    x-text="em"></button>
                                        </template>
                                    </div>
                                </div>

                                <!-- Emoji Button (Left) -->
                                <button type="button"
                                        @click="emojiOpen = !emojiOpen"
                                        title="Pilih Emoji"
                                        class="wa-attach-btn w-9 h-9 rounded-full flex items-center justify-center cursor-pointer shrink-0">
                                    <svg class="w-5 h-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M15.182 15.182a4.5 4.5 0 0 1-6.364 0M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0ZM9.75 9.75c0 .414-.168.75-.375.75S9 10.164 9 9.75 9.168 9 9.375 9s.375.336.375.75Zm-.375 0h.008v.015h-.008V9.75Zm5.625 0c0 .414-.168.75-.375.75s-.375-.336-.375-.75.168-.75.375-.75.375.336.375.75Zm-.375 0h.008v.015h-.008V9.75Z" />
                                    </svg>
                                </button>

                                <!-- Message Input (Center, Auto-Grow Upward) -->
                                <textarea x-ref="replyInput"
                                          x-model="replyText"
                                          @input="onReplyInput()"
                                          @keydown="onReplyKeydown($event)"
                                          @paste="onPasteReply($event)"
                                          rows="1"
                                          style="height: 36px; max-height: 150px; overflow-y: hidden; line-height: 20px; padding: 8px 4px;"
                                          :placeholder="selectedFile ? (isMobile ? 'Keterangan...' : 'Tambahkan keterangan (opsional)...') : (isMobile ? 'Ketik pesan...' : 'Ketik pesan balasan atau / untuk template...')"
                                          class="wa-composer-input wa-scroll flex-1 resize-none text-[13.5px] placeholder-slate-400"></textarea>

                                <!-- Attachment Button (Right inside pill, like WhatsApp) -->
                                <button type="button"
                                        @click="$refs.fileInput.click()"
                                        title="Lampirkan Foto atau File"
                                        class="wa-attach-btn w-9 h-9 rounded-full flex items-center justify-center cursor-pointer shrink-0">
                                    <svg class="w-5 h-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="m18.375 12.739-7.693 7.693a4.5 4.5 0 0 1-6.364-6.364l10.94-10.94A3 3 0 1 1 19.5 7.372L8.552 18.32m.009-.01-.01.01m5.699-9.941-7.81 7.81a1.5 1.5 0 0 0 2.112 2.13" />
                                    </svg>
                                </button>
                            </div>
                            <button type="submit"
                                    @pointerdown.prevent
                                    @mousedown.prevent
                                    :disabled="sending || (!replyText.trim() && !selectedFile && !selectedTemplateMedia)"
                                    title="Kirim Pesan"
                                    style="width: 46px; height: 46px; min-width: 46px;"
                                    class="wa-send-btn rounded-full flex items-center justify-center cursor-pointer shrink-0">
                                <svg class="w-4 h-4 translate-x-0.5" viewBox="0 0 24 24" fill="currentColor">
                                    <path d="M3.478 2.404a.75.75 0 0 0-.926.941l2.432 7.905H13.5a.75.75 0 0 1 0 1.5H4.984l-2.432 7.905a.75.75 0 0 0 .926.94 60.519 60.519 0 0 0 18.445-8.986.75.75 0 0 0 0-1.218A60.517 60.517 0 0 0 3.478 2.404Z" />
                                </svg>
                            </button>
                        </form>
                    </div>
                </div>
            </template>
        </div>

        <!-- WhatsApp-Style Contact Info Drawer (Right Pane) -->
        <div class="wa-info-pane" :class="contactInfoOpen && activeConv ? 'wa-info-open' : ''">
            <template x-if="activeConv">
                <div class="wa-info-pane-inner">
                    <!-- Info Header -->
                    <div class="wa-chat-header px-3.5 flex items-center justify-between gap-3">
                        <div class="flex items-center gap-2.5">
                            <button type="button"
                                    @click="contactInfoOpen = false"
                                    title="Tutup Info Kontak"
                                    class="p-1.5 -ml-1 rounded-full hover:bg-slate-100 dark:hover:bg-slate-800 text-slate-700 dark:text-slate-200 cursor-pointer inline-flex items-center justify-center">
                                <!-- Mobile Back Arrow -->
                                <svg class="lg:hidden w-5 h-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.2" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M10.5 19.5 3 12m0 0 7.5-7.5M3 12h18" />
                                </svg>
                                <!-- Desktop Close X -->
                                <svg class="hidden lg:block w-5 h-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.2" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
                                </svg>
                            </button>
                            <h3 class="text-sm font-bold text-slate-800 dark:text-slate-100">Info Kontak</h3>
                        </div>
                    </div>

                <!-- Scrollable Profile Content -->
                <div class="wa-scroll flex-1 overflow-y-auto space-y-2.5 pb-6">
                    <!-- Hero Avatar + Name + Phone -->
                    <div class="wa-info-card px-5 py-6 flex flex-col items-center text-center">
                        <div :class="activeConv.nomor_internet ? 'wa-avatar' : 'wa-avatar-wa'"
                             class="rounded-full font-bold text-2xl flex items-center justify-center uppercase mb-3 shadow-md"
                             style="width: 88px; height: 88px;">
                            <template x-if="activeConv.display_name && !activeConv.display_name.startsWith('+')">
                                <span x-text="activeConv.display_name.substring(0, 2)"></span>
                            </template>
                            <template x-if="!activeConv.display_name || activeConv.display_name.startsWith('+')">
                                <svg class="w-10 h-10" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.6" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 6a3.75 3.75 0 1 1-7.5 0 3.75 3.75 0 0 1 7.5 0ZM4.501 20.118a7.5 7.5 0 0 1 14.998 0A17.933 17.933 0 0 1 12 21.75c-2.676 0-5.216-.584-7.499-1.632Z" />
                                </svg>
                            </template>
                        </div>

                        <h4 class="text-base font-bold text-slate-900 dark:text-slate-100 leading-snug" x-text="activeConv.display_name"></h4>
                        <p class="text-xs font-mono text-slate-500 dark:text-slate-400 mt-0.5" x-text="'+' + activeConv.wa_number"></p>

                        <template x-if="contactProfile && contactProfile.wa_profile_name && contactProfile.wa_profile_name !== activeConv.display_name">
                            <p class="text-[11px] text-slate-400 dark:text-slate-500 mt-0.5" x-text="'~ ' + contactProfile.wa_profile_name"></p>
                        </template>

                        <!-- Badges -->
                        <div class="flex flex-wrap items-center justify-center gap-1.5 mt-3">
                            <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold"
                                  :style="activeConv.nomor_internet ? 'background: #ecfeff; color: #0e7490; border: 1px solid #a5f3fc;' : 'background: #f1f5f9; color: #475569; border: 1px solid #cbd5e1;'"
                                  x-text="activeConv.nomor_internet ? ('Pelanggan #' + activeConv.nomor_internet) : 'Kontak WhatsApp'"></span>
                            <template x-if="contactProfile && contactProfile.customer && contactProfile.customer.status">
                                <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold"
                                      style="background: #ecfdf5; color: #047857; border: 1px solid #a7f3d0;"
                                      x-text="contactProfile.customer.status"></span>
                            </template>
                            <template x-if="activeConv.is_manual_link || (contactProfile && contactProfile.is_manual_link)">
                                <div class="flex items-center gap-1.5">
                                    <button type="button"
                                            @click="openLinkCustomerModal()"
                                            class="px-2 py-0.5 rounded-full text-[10px] font-semibold cursor-pointer"
                                            style="background: #ecfeff; color: #0e7490; border: 1px solid #a5f3fc;">
                                        Edit Tanda
                                    </button>
                                    <button type="button"
                                            @click="unlinkCustomer()"
                                            class="px-2 py-0.5 rounded-full text-[10px] font-semibold cursor-pointer"
                                            style="background: #fff1f2; color: #e11d48; border: 1px solid #fecdd3;">
                                        Hapus Tanda
                                    </button>
                                </div>
                            </template>
                        </div>

                        <!-- Quick Actions -->
                        <div class="flex items-center justify-center gap-2 mt-4 w-full">
                            <button type="button"
                                    @click="copyPhone('+' + activeConv.wa_number)"
                                    class="flex-1 py-2 px-3 rounded-xl text-xs font-semibold bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 inline-flex items-center justify-center gap-1.5 cursor-pointer transition">
                                <svg class="w-3.5 h-3.5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M15.666 3.888A2.25 2.25 0 0 0 13.5 2.25h-3c-1.03 0-1.9.693-2.166 1.638m7.332 0c.055.194.084.4.084.612v0a.75.75 0 0 1-.75.75H9a.75.75 0 0 1-.75-.75v0c0-.212.03-.418.084-.612m7.332 0c.646.049 1.288.11 1.927.184 1.1.128 1.907 1.077 1.907 2.185V19.5a2.25 2.25 0 0 1-2.25 2.25H6.75A2.25 2.25 0 0 1 4.5 19.5V6.257c0-1.108.806-2.057 1.907-2.185a48.208 48.208 0 0 1 1.927-.184" /></svg>
                                <span>Salin Nomor</span>
                            </button>
                            <template x-if="!activeConv.nomor_internet">
                                <button type="button"
                                        @click="openLinkCustomerModal()"
                                        class="flex-1 py-2 px-3 rounded-xl text-xs font-bold inline-flex items-center justify-center gap-1.5 cursor-pointer transition"
                                        style="background: #ecfeff; color: #0e7490; border: 1px solid #a5f3fc;">
                                    <svg class="w-3.5 h-3.5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M18 7.5v3m0 0v3m0-3h3m-3 0h-3m-2.25-4.125a3.375 3.375 0 1 1-6.75 0 3.375 3.375 0 0 1 6.75 0ZM3 19.235v-.11a6.375 6.375 0 0 1 12.75 0v.109A12.318 12.318 0 0 1 9.374 21c-2.331 0-4.512-.645-6.374-1.766Z" /></svg>
                                    <span>Tandai User</span>
                                </button>
                            </template>
                            <template x-if="activeConv.nomor_internet">
                                <a :href="'{{ url('/finance/pelanggan') }}/' + encodeURIComponent(activeConv.nomor_internet)"
                                   target="_blank"
                                   class="flex-1 py-2 px-3 rounded-xl text-xs font-semibold inline-flex items-center justify-center gap-1.5 cursor-pointer transition"
                                   style="background: #ecfdf5; color: #047857; border: 1px solid #a7f3d0;">
                                    <svg class="w-3.5 h-3.5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M13.5 6H5.25A2.25 2.25 0 0 0 3 8.25v10.5A2.25 2.25 0 0 0 5.25 21h10.5A2.25 2.25 0 0 0 18 18.75V10.5m-10.5 6L21 3m0 0h-5.25M21 3v5.25" /></svg>
                                    <span>Profil IMS</span>
                                </a>
                            </template>
                        </div>
                    </div>

                    <template x-if="contactProfileLoading">
                        <div class="wa-info-card p-5 text-center text-xs text-slate-400">Memuat detail profil...</div>
                    </template>

                    <!-- Info Layanan (Registered Customer) -->
                    <template x-if="!contactProfileLoading && contactProfile && contactProfile.customer">
                        <div class="wa-info-card px-4 py-3.5 space-y-2.5">
                            <p class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Info Layanan</p>
                            <div class="space-y-2 text-xs">
                                <div class="flex items-start justify-between gap-3">
                                    <span class="text-slate-500 dark:text-slate-400 shrink-0">ID Internet</span>
                                    <span class="font-mono font-bold text-slate-800 dark:text-slate-100 text-right" x-text="contactProfile.customer.nomor_internet"></span>
                                </div>
                                <template x-if="contactProfile.customer.paket">
                                    <div class="flex items-start justify-between gap-3">
                                        <span class="text-slate-500 dark:text-slate-400 shrink-0">Paket</span>
                                        <span class="font-semibold text-slate-800 dark:text-slate-100 text-right" x-text="contactProfile.customer.paket"></span>
                                    </div>
                                </template>
                                <template x-if="contactProfile.customer.alamat">
                                    <div class="pt-1.5 border-t border-slate-100 dark:border-slate-800">
                                        <span class="block text-[11px] text-slate-500 dark:text-slate-400 mb-0.5">Alamat Pemasangan</span>
                                        <p class="text-xs text-slate-700 dark:text-slate-200 leading-relaxed" x-text="contactProfile.customer.alamat"></p>
                                    </div>
                                </template>
                            </div>
                        </div>
                    </template>

                    <!-- Ringkasan Tagihan -->
                    <template x-if="!contactProfileLoading && contactProfile && contactProfile.billing && contactProfile.billing.recent.length > 0">
                        <div class="wa-info-card px-4 py-3.5 space-y-2.5">
                            <div class="flex items-center justify-between">
                                <p class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Tagihan Terakhir</p>
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold"
                                      :style="contactProfile.billing.unpaid_count > 0
                                        ? 'background: #fef2f2; color: #b91c1c; border: 1px solid #fecaca;'
                                        : 'background: #ecfdf5; color: #047857; border: 1px solid #a7f3d0;'"
                                      x-text="contactProfile.billing.unpaid_count > 0 ? (contactProfile.billing.unpaid_count + ' Belum Bayar') : 'Semua Lunas'"></span>
                            </div>
                            <div class="space-y-1.5">
                                <template x-for="inv in contactProfile.billing.recent" :key="inv.kode_billing">
                                    <div class="p-2 rounded-lg bg-slate-50 dark:bg-slate-800/70 border border-slate-100 dark:border-slate-700/70 flex items-center justify-between gap-2">
                                        <div class="min-w-0">
                                            <p class="text-[11px] font-mono font-bold text-slate-800 dark:text-slate-100 truncate" x-text="inv.periode"></p>
                                            <p class="text-[10px] font-mono text-slate-400 truncate" x-text="inv.kode_billing"></p>
                                        </div>
                                        <div class="text-right shrink-0">
                                            <p class="text-[11px] font-mono font-bold text-slate-800 dark:text-slate-100" x-text="formatRupiah(inv.total)"></p>
                                            <span class="text-[9px] font-bold uppercase"
                                                  :class="inv.is_paid ? 'text-emerald-600 dark:text-emerald-400' : 'text-amber-600 dark:text-amber-400'"
                                                  x-text="inv.status_label"></span>
                                        </div>
                                    </div>
                                </template>
                            </div>
                        </div>
                    </template>

                    <!-- Media, Tautan & Dokumen -->
                    <template x-if="!contactProfileLoading && contactProfile && contactProfile.media">
                        <div class="wa-info-card px-4 py-3.5 space-y-2.5">
                            <div class="flex items-center justify-between">
                                <p class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Media &amp; Dokumen</p>
                                <span class="text-[11px] font-mono text-slate-400" x-text="contactProfile.media.total"></span>
                            </div>
                            <template x-if="contactProfile.media.items.length === 0">
                                <p class="text-xs text-slate-400">Belum ada media yang dibagikan.</p>
                            </template>
                            <div x-show="contactProfile.media.items.length > 0" class="wa-info-media-grid">
                                <template x-for="m in contactProfile.media.items" :key="m.id">
                                    <div class="rounded-lg overflow-hidden bg-slate-100 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 flex items-center justify-center" style="height: 82px;">
                                        <template x-if="m.message_type === 'image' || m.message_type === 'sticker'">
                                            <img :src="m.media_url"
                                                 @click="openLightbox(m.media_url)"
                                                 alt="Media"
                                                 class="w-full h-full object-cover cursor-pointer hover:scale-105 transition">
                                        </template>
                                        <template x-if="m.message_type !== 'image' && m.message_type !== 'sticker'">
                                            <a :href="m.media_url" target="_blank" class="flex flex-col items-center justify-center p-1 text-cyan-600 dark:text-cyan-400">
                                                <svg class="w-6 h-6" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.6" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 0 0-3.375-3.375h-1.5A1.125 1.125 0 0 1 13.5 7.125v-1.5a3.375 3.375 0 0 0-3.375-3.375H8.25m2.25 0H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 0 0-9-9Z" /></svg>
                                                <span class="text-[9px] font-bold uppercase mt-0.5" x-text="m.message_type"></span>
                                            </a>
                                        </template>
                                    </div>
                                </template>
                            </div>
                        </div>
                    </template>

                    <!-- Statistik Chat -->
                    <template x-if="!contactProfileLoading && contactProfile && contactProfile.stats">
                        <div class="wa-info-card px-4 py-3.5 space-y-2 text-xs">
                            <p class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Info Percakapan</p>
                            <div class="flex items-center justify-between">
                                <span class="text-slate-500 dark:text-slate-400">Total Pesan</span>
                                <span class="font-mono font-bold text-slate-700 dark:text-slate-200" x-text="contactProfile.stats.total_messages"></span>
                            </div>
                            <template x-if="contactProfile.stats.first_message_at">
                                <div class="flex items-center justify-between">
                                    <span class="text-slate-500 dark:text-slate-400">Pertama Chat</span>
                                    <span class="font-mono text-slate-700 dark:text-slate-200" x-text="contactProfile.stats.first_message_at"></span>
                                </div>
                            </template>
                        </div>
                    </template>
                </div>
                </div>
            </template>
        </div>
    </div>
    <!-- Modal: Kirim Template Resmi Meta -->
    <div x-show="metaTemplateModalOpen"
         x-transition.opacity
         style="display: none; z-index: 9993;"
         class="fixed inset-0 flex items-center justify-center bg-slate-950/70 backdrop-blur-xs p-4">
        <div @click.stop
             class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-700 shadow-2xl overflow-hidden flex flex-col w-full"
             style="max-width: 480px; max-height: 88vh;">
            <div class="px-5 py-3.5 flex items-center justify-between text-white shrink-0"
                 style="background: linear-gradient(135deg, #075e54 0%, #128c7e 60%, #00a884 100%);">
                <div class="min-w-0">
                    <h3 class="text-sm font-bold tracking-wide truncate">Kirim Template Resmi Meta</h3>
                    <p class="text-[11px] text-emerald-100 font-mono truncate" x-text="activeConv ? (activeConv.display_name + ' (+' + activeConv.wa_number + ')') : ''"></p>
                </div>
                <button type="button" @click="metaTemplateModalOpen = false" class="text-white/80 hover:text-white text-2xl leading-none cursor-pointer shrink-0 ml-3">&times;</button>
            </div>

            <div class="wa-scroll flex-1 overflow-y-auto p-4 space-y-3.5 text-xs">
                <template x-if="metaTemplatesLoading">
                    <div class="py-8 text-center text-slate-400">Mengambil daftar template disetujui dari Meta...</div>
                </template>

                <template x-if="!metaTemplatesLoading && metaTemplatesError">
                    <div class="px-3.5 py-2.5 rounded-xl bg-rose-50 dark:bg-rose-950/50 border border-rose-200 dark:border-rose-800 text-rose-700 dark:text-rose-300" x-text="metaTemplatesError"></div>
                </template>

                <template x-if="!metaTemplatesLoading && !metaTemplatesError && metaTemplates.length === 0">
                    <div class="py-8 text-center text-slate-400">Belum ada template berstatus Approved di Meta WhatsApp Manager.</div>
                </template>

                <template x-if="!metaTemplatesLoading && metaTemplates.length > 0">
                    <div class="space-y-3">
                        <div>
                            <label class="block text-[11px] font-bold text-slate-600 dark:text-slate-300 mb-1">Pilih Template</label>
                            <select x-model="selectedMetaTplName"
                                    @change="onMetaTplChange()"
                                    class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-800 dark:text-slate-100 text-xs focus:outline-none focus:border-emerald-500">
                                <template x-for="t in metaTemplates" :key="t.name + '_' + t.language">
                                    <option :value="t.name" x-text="t.name + ' (' + t.language + ')'"></option>
                                </template>
                            </select>
                        </div>

                        <template x-if="selectedMetaTplObj && selectedMetaTplObj.param_count > 0">
                            <div class="space-y-2">
                                <label class="block text-[11px] font-bold text-slate-600 dark:text-slate-300">Variabel Template</label>
                                <template x-for="n in selectedMetaTplObj.param_count" :key="n">
                                    <div class="flex items-center gap-2">
                                        <span class="px-2 py-1 rounded bg-slate-100 dark:bg-slate-800 font-mono text-[11px] text-slate-500 shrink-0" x-text="'@{{' + n + '}}'"></span>
                                        <input type="text"
                                               x-model="metaTplParams[n - 1]"
                                               :placeholder="'Isi parameter ' + n"
                                               class="flex-1 px-3 py-1.5 rounded-lg border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-800 dark:text-slate-100 text-xs focus:outline-none focus:border-emerald-500">
                                    </div>
                                </template>
                            </div>
                        </template>

                        <div>
                            <label class="block text-[11px] font-bold text-slate-600 dark:text-slate-300 mb-1">Preview Pesan</label>
                            <div class="p-3 rounded-xl bg-emerald-50/70 dark:bg-emerald-950/30 border border-emerald-200 dark:border-emerald-800/50 text-slate-700 dark:text-slate-200 whitespace-pre-wrap leading-relaxed"
                                 x-text="renderedMetaTplPreview"></div>
                        </div>
                    </div>
                </template>
            </div>

            <div class="px-5 py-3 bg-slate-50/80 dark:bg-slate-950/50 border-t border-slate-200 dark:border-slate-800 flex items-center justify-end gap-2 shrink-0">
                <button type="button" @click="metaTemplateModalOpen = false" class="px-4 py-2 rounded-xl text-xs font-semibold text-slate-600 dark:text-slate-300 hover:bg-slate-200/70 dark:hover:bg-slate-800 cursor-pointer">
                    Batal
                </button>
                <button type="button"
                        @click="submitMetaTemplate()"
                        :disabled="metaTplSending || !selectedMetaTplObj"
                        style="background: linear-gradient(135deg, #10b981 0%, #059669 100%);"
                        class="px-4 py-2 rounded-xl text-xs font-bold text-white cursor-pointer disabled:opacity-50 transition">
                    <span x-text="metaTplSending ? 'Mengirim...' : 'Kirim Template'"></span>
                </button>
            </div>
        </div>
    </div>

    <!-- Modal: Tema Obrolan (WhatsApp Style) -->
    <div x-show="themeModalOpen"
         x-transition.opacity
         style="display: none; z-index: 9992;"
         class="fixed inset-0 flex items-center justify-center bg-slate-950/70 backdrop-blur-xs p-4">
        <div @click.stop
             class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-700 shadow-2xl overflow-hidden flex flex-col w-full"
             style="max-width: 440px; max-height: 88vh;">
            <div class="px-4 py-3.5 flex items-center justify-between border-b border-slate-200 dark:border-slate-800 shrink-0">
                <div class="flex items-center gap-2.5">
                    <button type="button" @click="themeModalOpen = false" class="p-1.5 -ml-1 rounded-full hover:bg-slate-100 dark:hover:bg-slate-800 text-slate-600 dark:text-slate-300 cursor-pointer">
                        <svg class="w-4 h-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" /></svg>
                    </button>
                    <h3 class="text-sm font-bold text-slate-800 dark:text-slate-100">Tema obrolan</h3>
                </div>
                <button type="button"
                        @click="resetWaTheme()"
                        title="Reset ke tema default"
                        class="p-1.5 rounded-full hover:bg-slate-100 dark:hover:bg-slate-800 text-slate-500 dark:text-slate-400 hover:text-emerald-600 cursor-pointer transition">
                    <svg class="w-4 h-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M16.023 9.348h4.992v-.001M2.985 19.644v-4.992m0 0h4.992m-4.993 0 3.181 3.183a8.25 8.25 0 0 0 13.803-3.7M4.031 9.865a8.25 8.25 0 0 1 13.803-3.7l3.181 3.182m0-4.991v4.99" />
                    </svg>
                </button>
            </div>

            <div class="wa-scroll flex-1 overflow-y-auto p-4 space-y-5">
                <div>
                    <div class="text-xs font-bold text-slate-800 dark:text-slate-100">Tema</div>
                    <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">Warna dan wallpaper obrolan akan berubah.</p>

                    <div class="grid grid-cols-3 gap-2.5 mt-3">
                        <template x-for="p in themePresets" :key="p.id">
                            <button type="button"
                                    @click="selectThemePreset(p)"
                                    :class="waTheme.preset === p.id ? 'ring-2 ring-emerald-500 border-emerald-500' : 'border-slate-200 dark:border-slate-700 hover:border-slate-300 dark:hover:border-slate-600'"
                                    class="relative rounded-xl border p-2.5 flex flex-col justify-between cursor-pointer transition overflow-hidden"
                                    :style="`height: 82px; background: ${p.previewBg};`">
                                <div class="w-10 h-3.5 rounded-md self-start" style="background: rgba(255,255,255,0.22);"></div>
                                <div class="w-11 h-3.5 rounded-md self-end" :style="`background: ${p.bubbleDark};`"></div>
                                <div class="text-[10px] font-semibold text-white/90 text-left truncate mt-1 drop-shadow-xs" x-text="p.name"></div>
                                <template x-if="waTheme.preset === p.id">
                                    <span class="absolute top-1.5 right-1.5 w-4 h-4 rounded-full bg-white text-emerald-600 flex items-center justify-center shadow">
                                        <svg class="w-3 h-3" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="3" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5" /></svg>
                                    </span>
                                </template>
                            </button>
                        </template>
                    </div>
                </div>

                <!-- Sketsa WhatsApp Toggle -->
                <div class="flex items-center justify-between py-2.5 border-y border-slate-100 dark:border-slate-800">
                    <div class="flex items-center gap-2.5">
                        <svg class="w-4 h-4 text-slate-400 shrink-0" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9.813 15.904 9 18.75l-.813-2.846a4.5 4.5 0 0 0-3.09-3.09L2.25 12l2.846-.813a4.5 4.5 0 0 0 3.09-3.09L9 5.25l.813 2.846a4.5 4.5 0 0 0 3.09 3.09L15.75 12l-2.846.813a4.5 4.5 0 0 0-3.09 3.09Z" />
                        </svg>
                        <span class="text-xs font-semibold text-slate-700 dark:text-slate-200">Sketsa WhatsApp</span>
                    </div>
                    <button type="button"
                            @click="toggleThemeDoodle()"
                            :class="waTheme.doodle ? 'bg-emerald-500' : 'bg-slate-300 dark:bg-slate-700'"
                            class="relative inline-flex h-5 w-9 shrink-0 cursor-pointer rounded-full transition-colors duration-200">
                        <span :class="waTheme.doodle ? 'translate-x-4' : 'translate-x-0.5'"
                              class="inline-block h-4 w-4 transform rounded-full bg-white shadow transition duration-200 mt-0.5"></span>
                    </button>
                </div>

                <!-- Kustomisasikan -->
                <div class="space-y-3">
                    <div class="text-xs font-bold text-slate-800 dark:text-slate-100">Kustomisasikan</div>

                    <div>
                        <div class="text-[11px] font-semibold text-slate-500 dark:text-slate-400 mb-2">Gelembung obrolan</div>
                        <div class="flex flex-wrap items-center gap-2">
                            <template x-for="b in bubbleSwatches" :key="b.id">
                                <button type="button"
                                        @click="selectBubbleColor(b)"
                                        :title="b.name"
                                        :class="waTheme.bubbleDark === b.dark ? 'ring-2 ring-offset-2 ring-emerald-500 dark:ring-offset-slate-900 scale-110' : 'hover:scale-105'"
                                        class="w-7 h-7 rounded-full cursor-pointer transition border border-black/10"
                                        :style="`background: ${b.dark};`"></button>
                            </template>
                        </div>
                    </div>

                    <div>
                        <div class="text-[11px] font-semibold text-slate-500 dark:text-slate-400 mb-2">Wallpaper</div>
                        <div class="flex flex-wrap items-center gap-2">
                            <template x-for="w in wallpaperSwatches" :key="w.id">
                                <button type="button"
                                        @click="selectWallpaper(w)"
                                        :title="w.name"
                                        :class="waTheme.bgDark === w.dark ? 'ring-2 ring-offset-2 ring-emerald-500 dark:ring-offset-slate-900 scale-110' : 'hover:scale-105'"
                                        class="w-8 h-8 rounded-lg cursor-pointer transition border border-slate-300 dark:border-slate-600"
                                        :style="`background: ${w.preview};`"></button>
                            </template>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal: Custom Confirm & Alert (Pengganti confirm/alert bawaan browser) -->
    <div x-show="confirmModal.open"
         x-transition.opacity
         style="display: none; z-index: 9995;"
         class="fixed inset-0 flex items-center justify-center bg-slate-950/70 backdrop-blur-xs p-4">
        <div @click.stop
             class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-700 shadow-2xl overflow-hidden w-full"
             style="max-width: 380px;">
            <div class="p-5 flex items-start gap-3.5">
                <div class="w-10 h-10 rounded-xl flex items-center justify-center shrink-0"
                     :style="confirmModal.isDanger
                        ? 'background: #fff1f2; color: #e11d48; border: 1px solid #fecdd3;'
                        : 'background: #ecfdf5; color: #059669; border: 1px solid #a7f3d0;'">
                    <template x-if="confirmModal.isDanger">
                        <svg class="w-5 h-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126ZM12 15.75h.007v.008H12v-.008Z" />
                        </svg>
                    </template>
                    <template x-if="!confirmModal.isDanger">
                        <svg class="w-5 h-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="m11.25 11.25.041-.02a.75.75 0 0 1 1.063.852l-.708 2.836a.75.75 0 0 0 1.063.853l.041-.021M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9-3.75h.008v.008H12V8.25Z" />
                        </svg>
                    </template>
                </div>
                <div class="min-w-0 flex-1">
                    <h4 class="text-sm font-bold text-slate-900 dark:text-slate-100 leading-snug" x-text="confirmModal.title"></h4>
                    <p class="text-xs text-slate-600 dark:text-slate-300 mt-1.5 leading-relaxed" x-text="confirmModal.message"></p>
                </div>
            </div>
            <div class="px-4 py-3 bg-slate-50 dark:bg-slate-950/60 border-t border-slate-200 dark:border-slate-800 flex items-center justify-end gap-2">
                <template x-if="!confirmModal.alertOnly">
                    <button type="button"
                            @click="resolveConfirmModal(false)"
                            class="px-3.5 py-1.5 rounded-xl text-xs font-semibold text-slate-600 dark:text-slate-300 hover:bg-slate-200/70 dark:hover:bg-slate-800 cursor-pointer">
                        Batal
                    </button>
                </template>
                <button type="button"
                        @click="resolveConfirmModal(true)"
                        class="px-4 py-1.5 rounded-xl text-xs font-bold text-white cursor-pointer shadow-xs transition hover:opacity-90"
                        :style="confirmModal.isDanger
                            ? 'background: linear-gradient(135deg, #f43f5e 0%, #e11d48 100%);'
                            : 'background: linear-gradient(135deg, #10b981 0%, #059669 100%);'"
                        x-text="confirmModal.confirmText || 'OK'"></button>
            </div>
        </div>
    </div>

    <!-- Modal: Tandai Kontak sebagai Pelanggan MSN -->
    <div x-show="linkCustomerModalOpen"
         x-transition.opacity
         style="display: none; z-index: 9990;"
         class="fixed inset-0 flex items-center justify-center bg-slate-950/70 backdrop-blur-xs p-4">
        <div @click.stop
             class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-700 shadow-2xl overflow-hidden flex flex-col w-full"
             style="max-width: 460px; max-height: 85vh;">
            <div class="px-5 py-3.5 flex items-center justify-between text-white shrink-0"
                 style="background: linear-gradient(135deg, #075e54 0%, #128c7e 60%, #00a884 100%);">
                <div class="min-w-0">
                    <h3 class="text-sm font-bold tracking-wide truncate">Tandai sebagai Pelanggan MSN</h3>
                    <p class="text-[11px] text-emerald-100 font-mono truncate" x-text="(linkTargetConv || activeConv) ? ((linkTargetConv || activeConv).display_name + ' (+' + (linkTargetConv || activeConv).wa_number + ')') : ''"></p>
                </div>
                <button type="button" @click="linkCustomerModalOpen = false" class="text-white/80 hover:text-white text-2xl leading-none cursor-pointer shrink-0 ml-3">&times;</button>
            </div>

            <template x-if="(linkTargetConv || activeConv) && (linkTargetConv || activeConv).is_manual_link">
                <div class="px-4 py-2.5 bg-emerald-50/70 dark:bg-emerald-950/30 border-b border-emerald-100 dark:border-emerald-900/40 flex items-center justify-between gap-2 shrink-0">
                    <div class="min-w-0 text-[11px]">
                        <span class="text-slate-500 dark:text-slate-400">Saat ini ditandai:</span>
                        <span class="font-bold text-slate-800 dark:text-slate-100" x-text="(linkTargetConv || activeConv).display_name"></span>
                        <span class="font-mono text-cyan-700 dark:text-cyan-300 font-semibold" x-text="'#' + (linkTargetConv || activeConv).nomor_internet"></span>
                    </div>
                    <button type="button"
                            @click="unlinkCustomer()"
                            class="px-2.5 py-1 rounded-lg text-[10.5px] font-bold cursor-pointer shrink-0"
                            style="background: #fff1f2; color: #e11d48; border: 1px solid #fecdd3;">
                        Hapus Tanda
                    </button>
                </div>
            </template>

            <div class="p-4 border-b border-slate-100 dark:border-slate-800 shrink-0">
                <div class="relative">
                    <input type="text"
                           x-ref="linkCustSearchInput"
                           x-model="linkCustQuery"
                           @input.debounce.250ms="searchCustomersToLink()"
                           placeholder="Ketik nama pelanggan, #ID internet, atau nomor HP..."
                           class="wa-search w-full pl-9 pr-3 py-2 text-xs rounded-xl">
                    <svg class="w-4 h-4 text-slate-400 absolute left-3 top-2.5 pointer-events-none" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="m21 21-5.197-5.197m0 0A7.5 7.5 0 1 0 5.196 5.196a7.5 7.5 0 0 0 10.607 10.607Z" />
                    </svg>
                </div>
            </div>

            <div class="wa-scroll flex-1 overflow-y-auto p-3 space-y-1.5">
                <template x-if="linkCustSearching">
                    <div class="p-6 text-center text-xs text-slate-400">Mencari pelanggan MSN...</div>
                </template>
                <template x-if="!linkCustSearching && !linkCustQuery.trim()">
                    <div class="p-6 text-center text-xs text-slate-400">Ketik nama pelanggan atau nomor internet untuk mencari.</div>
                </template>
                <template x-if="!linkCustSearching && linkCustQuery.trim() && linkCustResults.length === 0">
                    <div class="p-6 text-center text-xs text-slate-400">Pelanggan tidak ditemukan.</div>
                </template>
                <template x-for="cust in linkCustResults" :key="cust.nomor_internet">
                    <button type="button"
                            @click="confirmLinkCustomer(cust)"
                            :disabled="linkCustSaving"
                            class="w-full text-left p-2.5 rounded-xl border border-slate-200 dark:border-slate-700 hover:border-emerald-500 bg-slate-50/70 dark:bg-slate-800/60 hover:bg-emerald-50/50 dark:hover:bg-slate-800 transition cursor-pointer flex items-center justify-between gap-2">
                        <div class="min-w-0">
                            <div class="flex items-center gap-1.5">
                                <span class="text-xs font-bold text-slate-800 dark:text-slate-100 truncate" x-text="cust.nama_pelanggan"></span>
                                <span class="px-1.5 py-0.5 rounded bg-cyan-50 dark:bg-cyan-500/15 text-cyan-700 dark:text-cyan-300 text-[10px] font-mono font-bold shrink-0" x-text="'#' + cust.nomor_internet"></span>
                            </div>
                            <p class="text-[10.5px] text-slate-500 dark:text-slate-400 truncate mt-0.5"
                               x-text="[cust.paket, cust.nomor_hp, cust.alamat].filter(Boolean).join(' • ')"></p>
                        </div>
                        <span class="px-2.5 py-1 rounded-lg text-[10px] font-bold shrink-0"
                              style="background: #ecfdf5; color: #047857; border: 1px solid #a7f3d0;">
                            Pilih
                        </span>
                    </button>
                </template>
            </div>
        </div>
    </div>

    <!-- Modal: Edit Pesan Chat -->
    <div x-show="editMsgModalOpen"
         x-transition.opacity
         style="display: none; z-index: 9990;"
         class="fixed inset-0 flex items-center justify-center bg-slate-950/70 backdrop-blur-xs p-4">
        <div @click.stop
             class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-700 shadow-2xl overflow-hidden flex flex-col w-full"
             style="max-width: 440px;">
            <div class="px-5 py-3.5 flex items-center justify-between text-white shrink-0"
                 style="background: linear-gradient(135deg, #075e54 0%, #128c7e 60%, #00a884 100%);">
                <div>
                    <h3 class="text-sm font-bold tracking-wide">Edit Pesan</h3>
                    <p class="text-[10.5px] text-emerald-100">Memperbarui catatan teks pesan di riwayat IMS</p>
                </div>
                <button type="button" @click="editMsgModalOpen = false" class="text-white/80 hover:text-white text-2xl leading-none cursor-pointer">&times;</button>
            </div>
            <div class="p-4 space-y-3">
                <textarea x-model="editMsgText"
                          rows="4"
                          placeholder="Ketik isi pesan..."
                          class="w-full px-3 py-2 text-xs rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-800 dark:text-slate-100 focus:outline-none focus:border-emerald-500 resize-y"></textarea>
            </div>
            <div class="px-4 py-3 bg-slate-50 dark:bg-slate-950/60 border-t border-slate-200 dark:border-slate-800 flex items-center justify-end gap-2">
                <button type="button" @click="editMsgModalOpen = false" class="px-3.5 py-1.5 rounded-xl text-xs font-semibold text-slate-600 dark:text-slate-300 hover:bg-slate-200/70 cursor-pointer">Batal</button>
                <button type="button" @click="saveEditedMessage()" :disabled="editMsgSaving || !editMsgText.trim()" class="px-4 py-1.5 rounded-xl text-xs font-bold text-white cursor-pointer disabled:opacity-50" style="background: linear-gradient(135deg, #10b981 0%, #059669 100%);">
                    <span x-text="editMsgSaving ? 'Menyimpan...' : 'Simpan'"></span>
                </button>
            </div>
        </div>
    </div>

    <!-- Modal: Tambah / Edit Template Pesan -->
    <div x-show="tplFormOpen"
         x-transition.opacity
         style="display: none; z-index: 9990;"
         class="fixed inset-0 flex items-center justify-center bg-slate-950/70 backdrop-blur-xs p-4">
        <div @click.stop
             class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-700 shadow-2xl overflow-hidden flex flex-col w-full"
             style="max-width: 500px; max-height: 90vh;">
            <!-- Header Hijau WhatsApp -->
            <div class="px-5 py-4 flex items-center justify-between text-white shrink-0"
                 style="background: linear-gradient(135deg, #075e54 0%, #128c7e 60%, #00a884 100%); border-bottom: 1px solid rgba(255,255,255,0.12);">
                <div class="flex items-center gap-3 min-w-0">
                    <div class="w-9 h-9 rounded-xl flex items-center justify-center text-white shrink-0"
                         style="background: rgba(255, 255, 255, 0.16); border: 1px solid rgba(255, 255, 255, 0.28);">
                        <svg class="w-5 h-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 0 0-3.375-3.375h-1.5A1.125 1.125 0 0 1 13.5 7.125v-1.5a3.375 3.375 0 0 0-3.375-3.375H8.25m0 12.75h7.5m-7.5 3H12M10.5 2.25H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 0 0-9-9Z" />
                        </svg>
                    </div>
                    <div class="min-w-0">
                        <h3 class="text-sm sm:text-base font-bold tracking-wide truncate"
                            x-text="tplForm.id ? 'Edit Template Pesan' : 'Tambah Template Baru'"></h3>
                        <p class="text-[11px] text-emerald-100">Gunakan <span class="font-mono font-bold">/shortcut</span> di kolom chat untuk memanggil</p>
                    </div>
                </div>
                <button type="button" @click="tplFormOpen = false" class="text-white/80 hover:text-white text-2xl leading-none cursor-pointer shrink-0 ml-3">&times;</button>
            </div>

            <!-- Body -->
            <div class="p-5 overflow-y-auto wa-scroll space-y-3.5">
                <div class="space-y-1">
                    <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300">Shortcut <span class="font-normal text-slate-400">(tanpa spasi)</span></label>
                    <div class="flex items-center rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 overflow-hidden focus-within:border-emerald-500">
                        <span class="px-3 py-2 text-xs font-mono font-bold text-emerald-600 bg-emerald-50 dark:bg-emerald-950/50 border-r border-slate-200 dark:border-slate-700">/</span>
                        <input type="text" x-model="tplForm.shortcut" placeholder="contoh: halo, rek, gangguan" class="flex-1 px-3 py-2 text-xs font-mono bg-transparent text-slate-800 dark:text-slate-100 focus:outline-none">
                    </div>
                </div>

                <div class="space-y-1">
                    <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300">Judul Template</label>
                    <input type="text" x-model="tplForm.title" placeholder="Contoh: Info Rekening BCA" class="w-full px-3 py-2 text-xs rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-800 dark:text-slate-100 focus:outline-none focus:border-emerald-500">
                </div>

                <div class="space-y-1">
                    <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300">Isi Pesan <span class="font-normal text-slate-400">(bisa pakai {nama}, {nomor_internet})</span></label>
                    <textarea x-model="tplForm.message" rows="5" placeholder="Ketik isi pesan template..." class="w-full px-3 py-2 text-xs rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-800 dark:text-slate-100 focus:outline-none focus:border-emerald-500 resize-y"></textarea>
                </div>

                <div class="space-y-1">
                    <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300">Gambar Template <span class="font-normal text-slate-400">(opsional, maks. 5 MB)</span></label>
                    <input type="file" x-ref="tplImageInput" @change="onTplImageSelected($event)" accept="image/*" class="hidden">
                    <template x-if="tplImagePreview">
                        <div class="flex items-center justify-between gap-2 p-2.5 rounded-xl bg-slate-50 dark:bg-slate-800 border border-emerald-200 dark:border-emerald-700/60">
                            <div class="flex items-center gap-2.5 min-w-0">
                                <img :src="tplImagePreview" @click="openLightbox(tplImagePreview)" class="w-12 h-12 rounded-lg object-cover border border-slate-200 cursor-pointer shrink-0" alt="Preview">
                                <span class="text-xs font-medium text-slate-600 dark:text-slate-300 truncate" x-text="tplImageFile ? tplImageFile.name : 'Gambar terpasang'"></span>
                            </div>
                            <button type="button" @click="removeTplImage()" class="px-2.5 py-1 rounded-lg bg-rose-50 text-rose-600 text-xs font-semibold hover:bg-rose-100 cursor-pointer shrink-0">Hapus</button>
                        </div>
                    </template>
                    <template x-if="!tplImagePreview">
                        <button type="button" @click="$refs.tplImageInput.click()" class="w-full px-3 py-2.5 rounded-xl border border-dashed border-slate-300 dark:border-slate-600 bg-slate-50 dark:bg-slate-800/60 hover:border-emerald-500 text-xs font-semibold text-slate-600 dark:text-slate-300 inline-flex items-center justify-center gap-2 cursor-pointer transition">
                            <svg class="w-4 h-4 text-emerald-600" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="m2.25 15.75 5.159-5.159a2.25 2.25 0 0 1 3.182 0l5.159 5.159m-1.5-1.5 1.409-1.409a2.25 2.25 0 0 1 3.182 0l2.909 2.909m-18 3.75h16.5a1.5 1.5 0 0 0 1.5-1.5V6a1.5 1.5 0 0 0-1.5-1.5H3.75A1.5 1.5 0 0 0 2.25 6v12a1.5 1.5 0 0 0 1.5 1.5Zm10.5-11.25h.008v.008h-.008V8.25Zm.375 0a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0Z" /></svg>
                            <span>Pilih Gambar (QRIS / Promo / Panduan)</span>
                        </button>
                    </template>
                </div>

                <template x-if="tplError">
                    <div class="px-3 py-2 rounded-xl bg-rose-50 text-rose-700 border border-rose-200 text-xs" x-text="tplError"></div>
                </template>
            </div>

            <!-- Footer -->
            <div class="px-5 py-3.5 bg-slate-50 dark:bg-slate-950/60 border-t border-slate-200 dark:border-slate-800 flex items-center justify-end gap-2 shrink-0">
                <button type="button" @click="tplFormOpen = false" class="px-4 py-2 rounded-xl text-xs font-semibold text-slate-600 dark:text-slate-300 hover:bg-slate-200/70 dark:hover:bg-slate-800 cursor-pointer">Batal</button>
                <button type="button" @click="saveQuickReply()" :disabled="tplSaving" class="px-5 py-2 rounded-xl text-xs font-bold text-white cursor-pointer disabled:opacity-50 shadow-sm" style="background: linear-gradient(135deg, #10b981 0%, #059669 100%);">
                    <span x-text="tplSaving ? 'Menyimpan...' : 'Simpan Template'"></span>
                </button>
            </div>
        </div>
    </div>

    <!-- Modal: Konfirmasi Bayar (Sama persis dengan Modal Billing Layanan) -->
    <div x-show="proofModalOpen"
         x-transition.opacity
         style="display: none; z-index: 9990;"
         class="fixed inset-0 flex items-center justify-center bg-slate-950/70 backdrop-blur-xs p-4">
        <div class="wa-modal-card bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-700 shadow-2xl overflow-hidden">
            <!-- Header Hijau WhatsApp -->
            <div class="px-6 py-4 flex items-center justify-between text-white shrink-0" style="background: linear-gradient(135deg, #075e54 0%, #128c7e 60%, #00a884 100%); border-bottom: 1px solid rgba(255,255,255,0.12);">
                <div class="flex items-center gap-3 min-w-0">
                    <div class="w-10 h-10 rounded-xl flex items-center justify-center text-white shrink-0" style="background: rgba(255, 255, 255, 0.16); border: 1px solid rgba(255, 255, 255, 0.28);">
                        <svg class="w-5 h-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75 11.25 15 15 9.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" />
                        </svg>
                    </div>
                    <div class="min-w-0">
                        <h3 class="text-sm sm:text-base font-bold tracking-wide truncate"
                            x-text="'Konfirmasi Bayar: ' + (proofMetode === 'cash' ? 'Cash To Collector' : 'Manual Transfer')"></h3>
                        <p class="text-[11px] text-emerald-100">Verifikasi pelunasan tagihan invoice pelanggan</p>
                    </div>
                </div>
                <button type="button" @click="proofModalOpen = false" class="text-white/80 hover:text-white text-2xl leading-none cursor-pointer shrink-0 ml-3">&times;</button>
            </div>

            <!-- Body -->
            <div class="wa-modal-body wa-scroll space-y-4">
                <!-- Cari Pelanggan & Pilih Tagihan Belum Dibayar -->
                <div class="wa-modal-row2">
                    <div class="space-y-1 relative" @click.away="proofSuggestionsOpen = false">
                        <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300">Cari Pelanggan</label>
                        <input type="text"
                               x-model="proofInvoiceSearch"
                               @input.debounce.250ms="searchProofCustomers()"
                               @focus="if (proofCustomerSuggestions.length) proofSuggestionsOpen = true"
                               placeholder="Ketik nama atau nomor internet..."
                               class="w-full px-3 py-2 text-xs rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-800 dark:text-slate-100 focus:outline-none focus:border-emerald-500">

                        <div x-show="proofSuggestionsOpen && proofCustomerSuggestions.length > 0"
                             style="display: none;"
                             class="wa-scroll absolute left-0 right-0 mt-1 bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl shadow-xl z-50 max-h-48 overflow-y-auto divide-y divide-slate-100 dark:divide-slate-700/70">
                            <template x-for="cust in proofCustomerSuggestions" :key="cust.nomor_internet">
                                <button type="button"
                                        @click="pickProofCustomer(cust)"
                                        class="w-full text-left px-3 py-2 hover:bg-emerald-50 dark:hover:bg-slate-700/70 transition flex items-center justify-between gap-2 cursor-pointer">
                                    <div class="min-w-0">
                                        <p class="text-xs font-bold text-slate-800 dark:text-slate-100 truncate" x-text="cust.nama_pelanggan"></p>
                                        <p class="text-[10px] font-mono text-slate-500 dark:text-slate-400" x-text="'#' + cust.nomor_internet + (cust.paket ? ' • ' + cust.paket : '')"></p>
                                    </div>
                                    <span class="text-[10px] font-semibold text-emerald-600 dark:text-emerald-400 shrink-0">Pilih</span>
                                </button>
                            </template>
                        </div>
                    </div>

                    <div class="space-y-1">
                        <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300">Pilih Tagihan Belum Dibayar</label>
                        <select x-model="proofSelectedKode"
                                @change="onProofInvoiceChange()"
                                :disabled="proofInvoices.length === 0"
                                class="w-full px-3 py-2 text-xs rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-800 dark:text-slate-100 focus:outline-none focus:border-emerald-500 disabled:opacity-60">
                            <option value="" x-text="proofLoadingInvoices ? 'Memuat daftar tagihan...' : (proofInvoices.length ? '-- Pilih Invoice Belum Bayar --' : (proofAllPaid ? 'Sudah Lunas Semua' : 'Tidak ada tagihan belum bayar'))"></option>
                            <template x-for="inv in proofInvoices" :key="inv.kode_billing">
                                <option :value="inv.kode_billing"
                                        x-text="inv.kode_billing + ' • ' + inv.periode + ' • Rp ' + Number(inv.total).toLocaleString('id-ID')"></option>
                            </template>
                        </select>
                    </div>
                </div>

                <!-- Banner jika semua tagihan sudah lunas -->
                <template x-if="!proofLoadingInvoices && proofAllPaid">
                    <div class="px-3.5 py-2.5 rounded-xl bg-emerald-50 dark:bg-emerald-950/50 border border-emerald-200 dark:border-emerald-700/60 text-xs text-emerald-800 dark:text-emerald-300 space-y-0.5">
                        <p class="font-bold">Semua tagihan pelanggan ini sudah dibayar (LUNAS).</p>
                        <template x-if="proofLatestPaid">
                            <p class="text-[11px] font-mono opacity-90"
                               x-text="'Terakhir: ' + proofLatestPaid.kode_billing + ' • ' + proofLatestPaid.periode + ' • Rp ' + Number(proofLatestPaid.total).toLocaleString('id-ID')"></p>
                        </template>
                    </div>
                </template>

                <!-- Row 1: Info Invoice & Nominal Diterima (Persis Billing Layanan) -->
                <div class="wa-modal-row2">
                    <div class="p-3.5 rounded-xl bg-slate-50 dark:bg-slate-950/60 border border-slate-200 dark:border-slate-800 space-y-1.5 text-xs">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-slate-500 dark:text-slate-400">No. Invoice:</span>
                            <span class="font-bold font-mono text-slate-900 dark:text-slate-100 truncate" x-text="proofSelectedKode || '-'"></span>
                        </div>
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-slate-500 dark:text-slate-400">Nama Pelanggan:</span>
                            <span class="font-bold text-blue-600 dark:text-cyan-400 truncate" x-text="proofSelectedCustomerName || '-'"></span>
                        </div>
                    </div>

                    <div class="space-y-1">
                        <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300">Nominal Diterima (Rp)</label>
                        <input type="number"
                               min="0"
                               x-model="proofNominal"
                               class="w-full px-3.5 py-2.5 text-base font-bold font-mono rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-950 text-slate-900 dark:text-white focus:outline-none focus:border-emerald-500">
                    </div>
                </div>

                <!-- Row 2: Metode Pembayaran (2 Radio Cards Persis Billing Layanan) -->
                <div class="space-y-1.5">
                    <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300">Metode Pembayaran</label>
                    <div class="wa-modal-row2">
                        <label @click="proofMetode = 'cash'; if (proofNotes === 'Pembayaran Transfer Terverifikasi') proofNotes = 'Pembayaran Cash To Collector Terverifikasi';"
                               class="flex items-center gap-3 p-3 rounded-xl border cursor-pointer transition"
                               :style="proofMetode === 'cash' ? 'background: #ecfdf5; border-color: #10b981;' : 'border-color: #cbd5e1;'">
                            <input type="radio" name="wa_metode" value="cash" x-model="proofMetode" class="accent-blue-600">
                            <div>
                                <p class="text-xs font-bold text-slate-800 dark:text-slate-100">Cash To Collector</p>
                                <p class="text-[11px] text-slate-500 dark:text-slate-400">Tunai / Kasir Lapangan</p>
                            </div>
                        </label>
                        <label @click="proofMetode = 'transfer'; if (proofNotes === 'Pembayaran Cash To Collector Terverifikasi') proofNotes = 'Pembayaran Transfer Terverifikasi';"
                               class="flex items-center gap-3 p-3 rounded-xl border cursor-pointer transition"
                               :style="proofMetode === 'transfer' ? 'background: #ecfdf5; border-color: #10b981;' : 'border-color: #cbd5e1;'">
                            <input type="radio" name="wa_metode" value="transfer" x-model="proofMetode" class="accent-blue-600">
                            <div>
                                <p class="text-xs font-bold text-slate-800 dark:text-slate-100">Manual Transfer</p>
                                <p class="text-[11px] text-slate-500 dark:text-slate-400">Transfer Bank Perusahaan</p>
                            </div>
                        </label>
                    </div>
                </div>

                <!-- Row 3: Rekening Bank Tujuan & No. Ref (Soft Blue Box Persis Billing Layanan) -->
                <div class="p-3.5 rounded-xl border border-blue-100 dark:border-slate-700" style="background: rgba(239, 246, 255, 0.7);">
                    <template x-if="proofMetode === 'transfer'">
                        <div class="wa-modal-row2">
                            <div class="space-y-1">
                                <div class="flex items-center justify-between text-xs font-semibold text-slate-700">
                                    <span>Rekening Bank Tujuan</span>
                                    <span class="text-[10px] text-blue-600 font-normal">(Terisi Otomatis)</span>
                                </div>
                                <select x-model="proofBank" class="w-full px-3 py-2 text-xs rounded-xl border border-slate-300 bg-white text-slate-800">
                                    <option value="BCA">BCA (PT Medianet)</option>
                                    <option value="Mandiri">Bank Mandiri</option>
                                    <option value="BRI">Bank BRI</option>
                                    <option value="BNI">Bank BNI</option>
                                    <option value="BSI">Bank Syariah Indonesia (BSI)</option>
                                    <option value="Permata">Bank Permata</option>
                                </select>
                            </div>
                            <div class="space-y-1">
                                <label class="block text-xs font-semibold text-slate-700">No. Ref Transfer / Rek Pengirim <span class="text-slate-400 font-normal">(Opsional)</span></label>
                                <input type="text" x-model="proofNoKwitansi" placeholder="Contoh: REF123456 / A.N Budi" class="w-full px-3 py-2 text-xs rounded-xl border border-slate-300 bg-white text-slate-800">
                            </div>
                        </div>
                    </template>

                    <template x-if="proofMetode === 'cash'">
                        <div class="wa-modal-row2">
                            <div class="space-y-1">
                                <label class="block text-xs font-semibold text-slate-700">Nama Kolektor / Penerima</label>
                                <input type="text" x-model="proofNamaKolektor" placeholder="Nama petugas penagih..." class="w-full px-3 py-2 text-xs rounded-xl border border-slate-300 bg-white text-slate-800">
                            </div>
                            <div class="space-y-1">
                                <label class="block text-xs font-semibold text-slate-700">No. Kwitansi <span class="text-slate-400 font-normal">(Opsional)</span></label>
                                <input type="text" x-model="proofNoKwitansi" placeholder="Contoh: KWT-001" class="w-full px-3 py-2 text-xs rounded-xl border border-slate-300 bg-white text-slate-800">
                            </div>
                        </div>
                    </template>
                </div>

                <!-- Row 4: Catatan Verifikasi & Bukti Transfer Pelanggan (Persis Billing Layanan) -->
                <div class="wa-modal-row2">
                    <div class="space-y-1">
                        <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300">Catatan Verifikasi</label>
                        <input type="text" x-model="proofNotes" placeholder="Pembayaran Transfer Terverifikasi" class="w-full px-3 py-2.5 text-xs rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-800 dark:text-slate-100">
                    </div>

                    <div class="space-y-1">
                        <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300">Bukti Transfer Pelanggan</label>
                        <div class="flex items-center justify-between gap-2.5 px-3 py-2 rounded-xl border border-emerald-200 dark:border-emerald-700/60" style="background: #ecfdf5;">
                            <div class="flex items-center gap-2 min-w-0">
                                <span class="w-6 h-6 rounded-full bg-emerald-100 text-emerald-600 flex items-center justify-center shrink-0">
                                    <svg class="w-4 h-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75 11.25 15 15 9.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" /></svg>
                                </span>
                                <div class="min-w-0">
                                    <p class="text-[11px] font-bold text-emerald-800 truncate">Bukti dari chat WA siap</p>
                                    <p class="text-[10px] text-emerald-700/80">Tidak perlu upload foto lagi.</p>
                                </div>
                            </div>
                            <button type="button"
                                    @click="proofTargetMsg && openLightbox(proofTargetMsg.media_url)"
                                    class="px-2.5 py-1.5 rounded-lg bg-white border border-emerald-300 text-emerald-700 hover:bg-emerald-50 text-[11px] font-semibold inline-flex items-center gap-1 shrink-0 cursor-pointer">
                                <svg class="w-3.5 h-3.5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="m2.25 15.75 5.159-5.159a2.25 2.25 0 0 1 3.182 0l5.159 5.159m-1.5-1.5 1.409-1.409a2.25 2.25 0 0 1 3.182 0l2.909 2.909m-18 3.75h16.5a1.5 1.5 0 0 0 1.5-1.5V6a1.5 1.5 0 0 0-1.5-1.5H3.75A1.5 1.5 0 0 0 2.25 6v12a1.5 1.5 0 0 0 1.5 1.5Zm10.5-11.25h.008v.008h-.008V8.25Zm.375 0a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0Z" /></svg>
                                <span>Lihat Bukti</span>
                            </button>
                        </div>
                    </div>
                </div>

                <template x-if="proofFeedback">
                    <div class="px-3.5 py-2 rounded-xl text-xs font-medium"
                         :class="proofFeedbackError ? 'bg-rose-50 text-rose-700 border border-rose-200 dark:bg-rose-950/50 dark:text-rose-300' : 'bg-emerald-50 text-emerald-700 border border-emerald-200 dark:bg-emerald-950/50 dark:text-emerald-300'"
                         x-text="proofFeedback"></div>
                </template>
            </div>

            <!-- Footer -->
            <div class="px-6 py-3.5 bg-slate-50/80 dark:bg-slate-950/50 border-t border-slate-200 dark:border-slate-800 flex items-center justify-end gap-2.5 shrink-0">
                <button type="button" @click="proofModalOpen = false" class="px-4 py-2 rounded-xl text-xs font-semibold text-slate-600 dark:text-slate-300 hover:bg-slate-200/70 dark:hover:bg-slate-800 cursor-pointer">
                    Batal
                </button>
                <button type="button"
                        @click="submitBillingProof()"
                        :disabled="proofSubmitting"
                        class="px-5 py-2.5 rounded-xl text-xs font-bold text-white inline-flex items-center gap-1.5 transition shadow-sm"
                        :style="`background: linear-gradient(135deg, #10b981 0%, #059669 100%); opacity: ${(proofSubmitting || !proofSelectedKode) ? '0.5' : '1'}; cursor: ${proofSubmitting ? 'wait' : (!proofSelectedKode ? 'not-allowed' : 'pointer')};`">
                    <svg class="w-4 h-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.3" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5" /></svg>
                    <span x-text="proofSubmitting ? 'Memproses...' : 'Konfirmasi & Approve Lunas'"></span>
                </button>
            </div>
        </div>
    </div>

    <!-- Toast Notifikasi Sukses Instan -->
    <div x-show="toastMessage"
         x-transition.opacity
         style="display: none; position: fixed; top: 20px; right: 20px; z-index: 9998; max-width: 380px;"
         class="px-4 py-3 rounded-xl bg-emerald-600 text-white text-xs font-semibold shadow-xl flex items-center gap-2.5 border border-emerald-400/40">
        <svg class="w-4 h-4 shrink-0" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5" /></svg>
        <span x-text="toastMessage"></span>
    </div>

    <!-- Image Lightbox Modal (WhatsApp Web Media Viewer Style) -->
    <div x-show="lightboxOpen"
         x-transition.opacity
         @click="lightboxOpen = false"
         style="display: none; z-index: 9999; background: rgba(11, 20, 26, 0.94); backdrop-filter: blur(10px); flex-direction: column;"
         class="fixed inset-0 flex">

        <!-- Top Toolbar (Never overlaps image) -->
        <div @click.stop
             style="height: 60px; flex-shrink: 0; padding: 0 20px; border-bottom: 1px solid rgba(255,255,255,0.08); background: rgba(17, 27, 33, 0.85);"
             class="w-full flex items-center justify-between gap-3">
            <div class="flex items-center gap-3 min-w-0">
                <div class="w-9 h-9 rounded-full flex items-center justify-center text-white text-xs font-bold shrink-0"
                     style="background: linear-gradient(135deg, #10b981 0%, #059669 100%);">
                    <span x-text="activeConv && activeConv.display_name ? activeConv.display_name.substring(0, 2).toUpperCase() : 'WA'"></span>
                </div>
                <div class="min-w-0">
                    <p class="text-sm font-semibold text-white truncate" x-text="activeConv ? activeConv.display_name : 'Media WhatsApp'"></p>
                    <p class="text-[11px] font-mono text-slate-400" x-text="activeConv ? ('+' + activeConv.wa_number) : 'Preview Gambar'"></p>
                </div>
            </div>

            <div class="flex items-center gap-2 shrink-0">
                <button type="button"
                        @click="lightboxZoom = Math.max(0.5, +(lightboxZoom - 0.25).toFixed(2))"
                        title="Perkecil"
                        class="w-9 h-9 rounded-full flex items-center justify-center text-slate-200 hover:text-white transition cursor-pointer"
                        style="background: rgba(255,255,255,0.10); border: 1px solid rgba(255,255,255,0.16);">
                    <svg class="w-4 h-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M5 12h14" /></svg>
                </button>
                <span class="text-[11px] font-mono text-slate-300 w-11 text-center select-none" x-text="Math.round(lightboxZoom * 100) + '%'"></span>
                <button type="button"
                        @click="lightboxZoom = Math.min(2.5, +(lightboxZoom + 0.25).toFixed(2))"
                        title="Perbesar"
                        class="w-9 h-9 rounded-full flex items-center justify-center text-slate-200 hover:text-white transition cursor-pointer"
                        style="background: rgba(255,255,255,0.10); border: 1px solid rgba(255,255,255,0.16);">
                    <svg class="w-4 h-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" /></svg>
                </button>
                <a :href="lightboxUrl"
                   download
                   title="Unduh Gambar"
                   class="w-9 h-9 rounded-full flex items-center justify-center text-slate-200 hover:text-white transition cursor-pointer"
                   style="background: rgba(255,255,255,0.10); border: 1px solid rgba(255,255,255,0.16);">
                    <svg class="w-4 h-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75V16.5M16.5 12 12 16.5m0 0L7.5 12m4.5 4.5V3" />
                    </svg>
                </a>
                <button type="button"
                        @click="lightboxOpen = false"
                        title="Tutup (Esc)"
                        class="w-9 h-9 rounded-full flex items-center justify-center text-white text-xl leading-none transition cursor-pointer"
                        style="background: rgba(244,63,94,0.22); border: 1px solid rgba(251,113,133,0.35);">&times;</button>
            </div>
        </div>

        <!-- Centered Image Stage -->
        <div class="flex-1 flex items-center justify-center overflow-auto wa-scroll" style="padding: 20px 24px 28px;">
            <img :src="lightboxUrl"
                 @click.stop="lightboxZoom = lightboxZoom > 1 ? 1 : 1.5"
                 alt="Preview Gambar"
                 class="rounded-xl shadow-2xl object-contain cursor-zoom-in"
                 :style="'max-width: 90vw; max-height: calc(100vh - 110px); transition: transform 0.18s ease; transform: scale(' + lightboxZoom + ');' + (lightboxZoom > 1 ? ' cursor: zoom-out;' : '')">
        </div>
    </div>
</div>

<script>
(() => {
    const rawFetch = window.fetch.bind(window);
    let activeCsrfToken = '{{ csrf_token() }}';

    window.fetch = async (input, init = undefined) => {
        const hasCsrf = init && init.headers && typeof init.headers === 'object' && !Array.isArray(init.headers) && ('X-CSRF-TOKEN' in init.headers);
        if (!hasCsrf) return rawFetch(input, init);

        const nextInit = { ...init, headers: { ...init.headers, 'X-CSRF-TOKEN': activeCsrfToken } };
        const res = await rawFetch(input, nextInit);
        if (res.status !== 419) return res;

        try {
            const tokenRes = await rawFetch(`{{ route('api.csrf-token') }}`, { headers: { 'Accept': 'application/json' } });
            if (tokenRes.ok) {
                const tokenData = await tokenRes.json();
                if (tokenData && tokenData.token) {
                    activeCsrfToken = tokenData.token;
                    const meta = document.querySelector('meta[name="csrf-token"]');
                    if (meta) meta.setAttribute('content', activeCsrfToken);
                    return rawFetch(input, { ...init, headers: { ...init.headers, 'X-CSRF-TOKEN': activeCsrfToken } });
                }
            }
        } catch (e) {}

        return res;
    };
})();

function waChatApp() {
    return {
        conversations: [],
        activeConv: null,
        messages: [],
        searchQuery: '',
        filterMode: 'all',
        activeRailTab: (() => {
            const saved = localStorage.getItem('ims_wa_active_rail_tab');
            return ['chats', 'templates', 'media', 'autoreply'].includes(saved) ? saved : 'chats';
        })(),
        replyText: '',
        replyingTo: null,
        swipeMsgId: null,
        swipeOffset: 0,
        swipeStartX: 0,
        swipeStartY: 0,
        swipeLocked: false,
        swipeVertical: false,
        swipeHapticDone: false,
        selectedFile: null,
        selectedFilePreview: null,
        selectedTemplateMedia: null,
        isDraggingFile: false,
        dragCounter: 0,
        emojiOpen: false,
        emojiTab: 'sering',
        emojiCategories: [
            { key: 'sering', label: 'Sering', items: ['😊','🙏','👍','✅','👋','😄','😁','😅','😂','🥰','🤝','👌','💪','🔥','❤️','✨','🎉','⚡','📶','🔧','📄'] },
            { key: 'ekspresi', label: 'Wajah', items: ['😀','😃','😄','😁','😆','😅','😂','🤣','😊','😇','🙂','😉','😌','😍','🥰','😘','😋','😎','🤩','🥳','😏','😔','😟','😢','😭','😤','🤔','🫡','🤗'] },
            { key: 'gestur', label: 'Gestur', items: ['👍','👎','👌','✌️','🤞','🤟','🤘','🤙','👏','🙌','👐','🤲','🤝','🙏','💪','👋','✋','🖐️','☝️','👆','👇','👈','👉'] },
            { key: 'simbol', label: 'Simbol', items: ['✅','❌','⚠️','ℹ️','📌','📍','⏰','📅','📞','💬','📧','💳','🧾','💰','📡','📶','💻','📱','🔧','🛠️','🚀','⭐','💯','❤️','💚','💙'] },
        ],
        sending: false,
        sendError: '',
        pollTimer: null,
        eventSource: null,
        liveConnected: false,
        lastKnownUnread: 0,
        lastNotifiedInboundId: 0,
        hasLoadedInitialConversations: false,
        isFullscreen: (() => {
            try { return localStorage.getItem('ims_wa_fullscreen') === 'true'; } catch (e) { return false; }
        })(),
        isMobile: window.innerWidth < 640,
        loadingMessages: false,
        lightboxOpen: false,
        lightboxUrl: '',
        lightboxZoom: 1,
        proofModalOpen: false,
        proofTargetMsg: null,
        proofInvoices: [],
        proofSelectedKode: '',
        proofInvoiceSearch: '',
        proofCustomerSuggestions: [],
        proofSuggestionsOpen: false,
        proofSelectedCustomerLabel: '',
        proofSelectedCustomerName: '',
        proofSelectedNomorInternet: '',
        proofAllPaid: false,
        proofLatestPaid: null,
        proofNominal: 0,
        proofMetode: 'transfer',
        proofBank: 'BCA',
        proofNoKwitansi: '',
        proofNamaKolektor: '',
        proofNotes: 'Pembayaran Transfer Terverifikasi',
        proofLoadingInvoices: false,
        proofSubmitting: false,
        proofFeedback: '',
        proofFeedbackError: false,
        toastMessage: '',
        quickReplyTemplates: [],
        tplSearch: '',
        slashMenuOpen: false,
        slashSelectedIndex: 0,
        tplFormOpen: false,
        tplSaving: false,
        tplError: '',
        tplForm: { id: null, shortcut: '', title: '', message: '' },
        tplImageFile: null,
        tplImagePreview: null,
        tplRemoveImage: false,
        mediaGalleryItems: [],
        mediaDirection: 'inbound',
        mediaSearch: '',
        mediaLoading: false,
        autoReplyLoading: false,
        autoReplySaving: false,
        autoReplyError: '',
        openSettingWelcome: false,
        openSettingAway: false,
        autoReplyMeta: { server_time: '', is_within_hours: true, schedule_label: '' },
        autoReply: {
            welcome_enabled: false,
            welcome_message: '',
            welcome_cooldown_hours: 24,
            away_enabled: false,
            away_message: '',
            work_days: [1, 2, 3, 4, 5, 6],
            work_start: '08:00',
            work_end: '17:00',
            away_cooldown_hours: 6,
        },
        dayOptions: [
            { num: 1, label: 'Sen' },
            { num: 2, label: 'Sel' },
            { num: 3, label: 'Rab' },
            { num: 4, label: 'Kam' },
            { num: 5, label: 'Jum' },
            { num: 6, label: 'Sab' },
            { num: 7, label: 'Min' },
        ],
        contactInfoOpen: false,
        contactProfileLoading: false,
        contactProfile: null,
        convMenuOpen: null,
        convLongPressActive: false,
        convLongPressTimer: null,
        convLongPressTriggered: false,
        headerMenuOpen: false,
        chatSearchOpen: false,
        chatSearchQuery: '',
        linkTargetConv: null,
        openMsgMenuId: null,
        openMsgMenuUp: false,
        editMsgModalOpen: false,
        editMsgId: null,
        editMsgText: '',
        editMsgSaving: false,
        linkCustomerModalOpen: false,
        linkCustQuery: '',
        linkCustResults: [],
        linkCustSearching: false,
        linkCustSaving: false,
        themeModalOpen: false,
        metaTemplateModalOpen: false,
        metaTemplatesLoading: false,
        metaTemplatesError: '',
        metaTemplates: [],
        selectedMetaTplName: '',
        metaTplParams: [],
        metaTplSending: false,
        waTheme: (() => {
            try {
                const raw = localStorage.getItem('ims_wa_chat_theme');
                if (raw) return JSON.parse(raw);
            } catch (e) {}
            return {
                preset: 'default',
                doodle: true,
                bgLight: '#efeae2',
                bgDark: '#0b141a',
                bubbleLight: '#d9fdd3',
                bubbleDark: '#005c4b',
            };
        })(),
        themePresets: [
            { id: 'default', name: 'WhatsApp', previewBg: '#0b141a', bgLight: '#efeae2', bgDark: '#0b141a', bubbleLight: '#d9fdd3', bubbleDark: '#005c4b' },
            { id: 'ocean', name: 'Ocean Blue', previewBg: '#081c2e', bgLight: '#e0f2fe', bgDark: '#081c2e', bubbleLight: '#bae6fd', bubbleDark: '#0369a1' },
            { id: 'lavender', name: 'Lavender', previewBg: '#1b1026', bgLight: '#f3e8ff', bgDark: '#1b1026', bubbleLight: '#e9d5ff', bubbleDark: '#6b21a8' },
            { id: 'rose', name: 'Rose', previewBg: '#220d14', bgLight: '#ffe4e6', bgDark: '#220d14', bubbleLight: '#fecdd3', bubbleDark: '#9f1239' },
            { id: 'amber', name: 'Amber Gold', previewBg: '#1f1709', bgLight: '#fef3c7', bgDark: '#1f1709', bubbleLight: '#fde68a', bubbleDark: '#92400e' },
            { id: 'slate', name: 'Minimal', previewBg: '#0f172a', bgLight: '#f1f5f9', bgDark: '#0f172a', bubbleLight: '#e2e8f0', bubbleDark: '#334155' },
        ],
        bubbleSwatches: [
            { id: 'emerald', name: 'Hijau WhatsApp', light: '#d9fdd3', dark: '#005c4b' },
            { id: 'blue', name: 'Biru Laut', light: '#bae6fd', dark: '#0369a1' },
            { id: 'purple', name: 'Ungu', light: '#e9d5ff', dark: '#6b21a8' },
            { id: 'rose', name: 'Merah Mawar', light: '#fecdd3', dark: '#9f1239' },
            { id: 'amber', name: 'Kuning Emas', light: '#fde68a', dark: '#92400e' },
            { id: 'teal', name: 'Teal', light: '#ccfbf1', dark: '#0f766e' },
            { id: 'slate', name: 'Abu-abu', light: '#e2e8f0', dark: '#334155' },
        ],
        wallpaperSwatches: [
            { id: 'default', name: 'Default', preview: '#efeae2', light: '#efeae2', dark: '#0b141a' },
            { id: 'mint', name: 'Mint', preview: '#d1fae5', light: '#ecfdf5', dark: '#062019' },
            { id: 'sky', name: 'Sky', preview: '#bae6fd', light: '#e0f2fe', dark: '#081c2e' },
            { id: 'lavender', name: 'Lavender', preview: '#e9d5ff', light: '#f3e8ff', dark: '#1b1026' },
            { id: 'rose', name: 'Rose', preview: '#fecdd3', light: '#ffe4e6', dark: '#220d14' },
            { id: 'sand', name: 'Sand', preview: '#fde68a', light: '#fef3c7', dark: '#1f1709' },
            { id: 'obsidian', name: 'Slate', preview: '#1e293b', light: '#f1f5f9', dark: '#0f172a' },
        ],
        confirmModal: {
            open: false,
            title: '',
            message: '',
            confirmText: 'OK',
            isDanger: false,
            alertOnly: false,
            resolver: null,
        },
        notifPermission: (typeof Notification !== 'undefined') ? Notification.permission : 'unsupported',

        get totalUnread() {
            return this.conversations.reduce((sum, c) => sum + (c.unread_count || 0), 0);
        },

        get filteredConversations() {
            if (this.filterMode === 'unread') {
                return this.conversations.filter(c => (c.unread_count || 0) > 0);
            }
            return this.conversations;
        },

        get activeEmojis() {
            const found = this.emojiCategories.find(c => c.key === this.emojiTab);
            return found ? found.items : [];
        },

        get filteredTemplates() {
            const q = this.tplSearch.trim().toLowerCase();
            if (!q) return this.quickReplyTemplates;
            return this.quickReplyTemplates.filter(t =>
                (t.shortcut || '').toLowerCase().includes(q)
                || (t.title || '').toLowerCase().includes(q)
                || (t.message || '').toLowerCase().includes(q)
            );
        },

        get filteredSlashTemplates() {
            if (!this.replyText.startsWith('/')) return [];
            const q = this.replyText.slice(1).trim().toLowerCase();
            if (!q) return this.quickReplyTemplates;
            return this.quickReplyTemplates.filter(t =>
                t.shortcut.toLowerCase().includes(q)
                || t.title.toLowerCase().includes(q)
                || t.message.toLowerCase().includes(q)
            );
        },

        autoResizeInput() {
            const el = this.$refs.replyInput;
            if (!el) return;
            if (el.value !== this.replyText) {
                el.value = this.replyText;
            }
            if (!this.replyText) {
                el.style.height = '36px';
                el.style.overflowY = 'hidden';
                return;
            }
            el.style.height = '36px';
            const nextH = Math.min(el.scrollHeight, 150);
            el.style.height = Math.max(nextH, 36) + 'px';
            el.style.overflowY = el.scrollHeight > 150 ? 'auto' : 'hidden';
        },

        onReplyInput() {
            this.autoResizeInput();
            if (this.replyText.startsWith('/')) {
                this.slashMenuOpen = true;
                this.slashSelectedIndex = 0;
            } else {
                this.slashMenuOpen = false;
            }
        },

        onReplyKeydown(e) {
            if (this.slashMenuOpen && this.filteredSlashTemplates.length > 0) {
                if (e.key === 'ArrowDown') {
                    e.preventDefault();
                    this.slashSelectedIndex = (this.slashSelectedIndex + 1) % this.filteredSlashTemplates.length;
                    return;
                }
                if (e.key === 'ArrowUp') {
                    e.preventDefault();
                    this.slashSelectedIndex = (this.slashSelectedIndex - 1 + this.filteredSlashTemplates.length) % this.filteredSlashTemplates.length;
                    return;
                }
                if (e.key === 'Enter' || e.key === 'Tab') {
                    e.preventDefault();
                    this.applyQuickReply(this.filteredSlashTemplates[this.slashSelectedIndex]);
                    return;
                }
                if (e.key === 'Escape') {
                    e.preventDefault();
                    this.slashMenuOpen = false;
                    return;
                }
            }
            if (e.key === 'Enter' && !e.shiftKey) {
                e.preventDefault();
                this.sendMessage();
            }
        },

        applyQuickReply(tpl) {
            if (!tpl) return;
            const nama = (this.activeConv && this.activeConv.display_name && !this.activeConv.display_name.startsWith('+'))
                ? this.activeConv.display_name
                : 'Pelanggan';
            const noInt = (this.activeConv && this.activeConv.nomor_internet) ? this.activeConv.nomor_internet : '-';
            this.replyText = String(tpl.message || '')
                .replace(/\{nama\}/gi, nama)
                .replace(/\{nomor_internet\}/gi, noInt);
            if (tpl.media_url && tpl.media_path) {
                this.clearAttachment();
                this.selectedTemplateMedia = {
                    path: tpl.media_path,
                    url: tpl.media_url,
                    name: '/' + tpl.shortcut,
                };
            }
            this.slashMenuOpen = false;
            this.$nextTick(() => {
                this.autoResizeInput();
                requestAnimationFrame(() => this.autoResizeInput());
                if (this.$refs.replyInput) this.$refs.replyInput.focus();
            });
        },

        async fetchQuickReplies() {
            try {
                const res = await fetch(`{{ route('admin.wa-chat.quick-replies.index') }}`, { headers: { 'Accept': 'application/json' } });
                if (!res.ok) return;
                const data = await res.json();
                this.quickReplyTemplates = data.templates || [];
            } catch (e) {}
        },

        openNewTemplateForm() {
            this.tplForm = { id: null, shortcut: '', title: '', message: '' };
            this.tplImageFile = null;
            this.tplImagePreview = null;
            this.tplRemoveImage = false;
            if (this.$refs.tplImageInput) this.$refs.tplImageInput.value = '';
            this.tplError = '';
            this.tplFormOpen = true;
        },

        editQuickReply(tpl) {
            this.tplForm = { id: tpl.id, shortcut: tpl.shortcut, title: tpl.title, message: tpl.message };
            this.tplImageFile = null;
            this.tplImagePreview = tpl.media_url || null;
            this.tplRemoveImage = false;
            if (this.$refs.tplImageInput) this.$refs.tplImageInput.value = '';
            this.tplError = '';
            this.tplFormOpen = true;
        },

        onTplImageSelected(event) {
            const file = event.target.files && event.target.files[0];
            if (!file) return;
            if (file.size > 5 * 1024 * 1024) {
                this.tplError = 'Ukuran gambar template maksimal 5 MB.';
                event.target.value = '';
                return;
            }
            this.tplError = '';
            this.tplImageFile = file;
            this.tplRemoveImage = false;
            this.tplImagePreview = URL.createObjectURL(file);
        },

        removeTplImage() {
            this.tplImageFile = null;
            this.tplImagePreview = null;
            this.tplRemoveImage = true;
            if (this.$refs.tplImageInput) this.$refs.tplImageInput.value = '';
        },

        async saveQuickReply() {
            if (this.tplSaving) return;
            this.tplSaving = true;
            this.tplError = '';
            try {
                const fd = new FormData();
                if (this.tplForm.id) fd.append('id', this.tplForm.id);
                fd.append('shortcut', this.tplForm.shortcut || '');
                fd.append('title', this.tplForm.title || '');
                fd.append('message', this.tplForm.message || '');
                if (this.tplImageFile) {
                    fd.append('image', this.tplImageFile);
                }
                if (this.tplRemoveImage) {
                    fd.append('remove_image', '1');
                }

                const res = await fetch(`{{ route('admin.wa-chat.quick-replies.store') }}`, {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}',
                    },
                    body: fd,
                });
                const data = await res.json();
                if (!res.ok || !data.success) {
                    this.tplError = data.message || 'Gagal menyimpan template.';
                } else {
                    this.tplFormOpen = false;
                    await this.fetchQuickReplies();
                    this.toastMessage = 'Template pesan berhasil disimpan!';
                    setTimeout(() => { this.toastMessage = ''; }, 3000);
                }
            } catch (e) {
                this.tplError = 'Terjadi kesalahan jaringan.';
            } finally {
                this.tplSaving = false;
            }
        },

        async deleteQuickReply(tpl) {
            const ok = await this.askConfirm({
                title: 'Hapus Template',
                message: `Hapus template /${tpl.shortcut} (${tpl.title})?`,
                confirmText: 'Hapus',
                isDanger: true,
            });
            if (!ok) return;
            try {
                const res = await fetch(`{{ url('/admin/whatsapp-chat/quick-replies') }}/${tpl.id}`, {
                    method: 'DELETE',
                    headers: {
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}',
                    },
                });
                if (res.ok) {
                    await this.fetchQuickReplies();
                    this.toastMessage = `Template /${tpl.shortcut} dihapus.`;
                    setTimeout(() => { this.toastMessage = ''; }, 2500);
                }
            } catch (e) {}
        },

        async fetchMediaGallery() {
            this.mediaLoading = true;
            try {
                const params = new URLSearchParams({
                    direction: this.mediaDirection,
                    q: this.mediaSearch.trim(),
                });
                const res = await fetch(`{{ route('admin.wa-chat.media-gallery') }}?${params.toString()}`, {
                    headers: { 'Accept': 'application/json' }
                });
                if (!res.ok) return;
                const data = await res.json();
                this.mediaGalleryItems = data.items || [];
            } finally {
                this.mediaLoading = false;
            }
        },

        async openChatFromMedia(item) {
            const conv = this.conversations.find(c => c.wa_number === item.wa_number);
            this.activeRailTab = 'chats';
            if (conv) {
                await this.selectConversation(conv);
            }
        },

        async openProofFromMedia(item) {
            const conv = this.conversations.find(c => c.wa_number === item.wa_number);
            if (conv) {
                this.activeConv = conv;
            } else {
                this.activeConv = {
                    wa_number: item.wa_number,
                    display_name: item.display_name,
                    nomor_internet: item.nomor_internet,
                    window_open: true,
                    window_expires: '',
                };
            }
            await this.openBillingProofModal({
                id: item.id,
                media_url: item.media_url,
                message_type: item.message_type,
                body: item.body,
            });
        },

        async deleteMediaItem(item) {
            const ok = await this.askConfirm({
                title: 'Hapus Media',
                message: `Hapus media dari ${item.display_name || item.wa_number}?`,
                confirmText: 'Hapus',
                isDanger: true,
            });
            if (!ok) return;
            try {
                const res = await fetch(`{{ url('/admin/whatsapp-chat/media-gallery') }}/${item.id}`, {
                    method: 'DELETE',
                    headers: {
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}',
                    },
                });
                if (res.ok) {
                    this.mediaGalleryItems = this.mediaGalleryItems.filter(m => m.id !== item.id);
                    if (this.activeConv && this.activeConv.wa_number === item.wa_number) {
                        this.fetchMessages(item.wa_number, false);
                    }
                    this.toastMessage = 'Media berhasil dihapus dari galeri.';
                    setTimeout(() => { this.toastMessage = ''; }, 2500);
                }
            } catch (e) {}
        },

        async fetchAutoReply() {
            this.autoReplyLoading = true;
            this.autoReplyError = '';
            try {
                const res = await fetch(`{{ route('admin.wa-chat.auto-reply.get') }}`, {
                    headers: { 'Accept': 'application/json' }
                });
                if (!res.ok) return;
                const data = await res.json();
                if (data.settings) {
                    this.autoReply = data.settings;
                }
                this.autoReplyMeta = {
                    server_time: data.server_time || '',
                    is_within_hours: !!data.is_within_hours,
                    schedule_label: data.schedule_label || '',
                };
            } finally {
                this.autoReplyLoading = false;
            }
        },

        toggleWorkDay(dayNum) {
            const idx = this.autoReply.work_days.indexOf(dayNum);
            if (idx >= 0) {
                this.autoReply.work_days.splice(idx, 1);
            } else {
                this.autoReply.work_days.push(dayNum);
                this.autoReply.work_days.sort((a, b) => a - b);
            }
        },

        async saveAutoReply(section = null) {
            this.autoReplySaving = true;
            this.autoReplyError = '';
            try {
                const res = await fetch(`{{ route('admin.wa-chat.auto-reply.save') }}`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}',
                    },
                    body: JSON.stringify(this.autoReply),
                });
                const data = await res.json();
                if (!res.ok) {
                    this.autoReplyError = data.message || 'Gagal menyimpan pengaturan Auto-Reply.';
                } else {
                    if (data.settings) this.autoReply = data.settings;
                    this.autoReplyMeta = {
                        server_time: data.server_time || '',
                        is_within_hours: !!data.is_within_hours,
                        schedule_label: data.schedule_label || '',
                    };
                    if (section === 'welcome') this.openSettingWelcome = false;
                    if (section === 'away') this.openSettingAway = false;
                    this.toastMessage = 'Pengaturan disimpan & dijalankan!';
                    setTimeout(() => { this.toastMessage = ''; }, 3000);
                }
            } catch (e) {
                this.autoReplyError = 'Terjadi kesalahan jaringan saat menyimpan.';
            } finally {
                this.autoReplySaving = false;
            }
        },

        formatWaText(text) {
            if (!text) return '';
            const escaped = String(text)
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#039;');

            return escaped
                .replace(/`([^`\n]+)`/g, '<code class="font-mono px-1 rounded bg-black/5">$1</code>')
                .replace(/\*([^\s*](?:[^*\n]*?[^\s*])?)\*/g, '<strong>$1</strong>')
                .replace(/_([^\s_](?:[^_\n]*?[^\s_])?)_/g, '<em>$1</em>')
                .replace(/~([^\s~](?:[^~\n]*?[^\s~])?)~/g, '<del>$1</del>');
        },

        insertEmoji(em) {
            const el = this.$refs.replyInput;
            if (el && typeof el.selectionStart === 'number') {
                const start = el.selectionStart;
                const end = el.selectionEnd;
                this.replyText = this.replyText.slice(0, start) + em + this.replyText.slice(end);
                this.$nextTick(() => {
                    this.autoResizeInput();
                    el.focus();
                    el.setSelectionRange(start + em.length, start + em.length);
                });
            } else {
                this.replyText += em;
                this.$nextTick(() => this.autoResizeInput());
            }
        },

        init() {
            const syncNavHeight = () => {
                this.isMobile = window.innerWidth < 640;
                const nav = document.querySelector('.ims-top-navbar');
                if (nav) {
                    const bottom = Math.round(nav.getBoundingClientRect().bottom) || nav.offsetHeight;
                    document.documentElement.style.setProperty('--wa-nav-h', bottom + 'px');
                }
            };
            syncNavHeight();
            window.addEventListener('resize', syncNavHeight);

            if ('serviceWorker' in navigator) {
                navigator.serviceWorker.register('/sw.js').catch(() => {});
            }
            this.$watch('activeRailTab', (val) => {
                try { localStorage.setItem('ims_wa_active_rail_tab', val); } catch (e) {}
            });
            this.$watch('isFullscreen', (val) => {
                try { localStorage.setItem('ims_wa_fullscreen', val ? 'true' : 'false'); } catch (e) {}
            });
            this.$watch('replyText', () => {
                this.$nextTick(() => requestAnimationFrame(() => this.autoResizeInput()));
            });
            this.fetchConversations(true).then(() => {
                this.lastKnownUnread = this.totalUnread;
                this.updateTabTitle();
                this.connectLiveStream();
                this.openFromQueryParams();
            });
            this.fetchQuickReplies();
            this.fetchAutoReply();
            if (this.activeRailTab === 'media') {
                this.fetchMediaGallery();
            }

            // Fallback polling setiap 5 detik jika SSE terputus/terjeda (penting untuk multi-device & mobile)
            this.pollTimer = setInterval(() => {
                if (!this.liveConnected) {
                    this.refreshAll();
                }
            }, 5000);

            document.addEventListener('visibilitychange', () => {
                if (!document.hidden) {
                    this.refreshAll();
                    if (!this.liveConnected) {
                        this.connectLiveStream();
                    }
                }
            });
            window.addEventListener('online', () => {
                this.refreshAll();
                this.connectLiveStream();
            });

            window.addEventListener('popstate', () => {
                if (this.lightboxOpen) {
                    this.lightboxOpen = false;
                    return;
                }
                if (this.contactInfoOpen) {
                    this.contactInfoOpen = false;
                    return;
                }
                if (this.activeConv && window.innerWidth < 1024) {
                    this.activeConv = null;
                    this.openMsgMenuId = null;
                }
            });

            window.addEventListener('beforeunload', () => {
                if (this.eventSource) this.eventSource.close();
            });
            window.addEventListener('keydown', (e) => {
                if (e.key === 'Escape') {
                    if (this.confirmModal.open) {
                        this.resolveConfirmModal(false);
                    } else if (this.lightboxOpen) {
                        this.lightboxOpen = false;
                    } else if (this.linkCustomerModalOpen) {
                        this.linkCustomerModalOpen = false;
                    } else if (this.editMsgModalOpen) {
                        this.editMsgModalOpen = false;
                    } else if (this.tplFormOpen) {
                        this.tplFormOpen = false;
                    } else if (this.contactInfoOpen) {
                        this.contactInfoOpen = false;
                    } else if (this.isFullscreen && !this.proofModalOpen) {
                        this.isFullscreen = false;
                    }
                }
            });
        },

        openLightbox(url) {
            if (!url) return;
            this.lightboxUrl = url;
            this.lightboxZoom = 1;
            this.lightboxOpen = true;
        },

        toggleFullscreen() {
            this.isFullscreen = !this.isFullscreen;
            this.$nextTick(() => {
                const el = this.$refs.chatScroll;
                if (el) el.scrollTop = el.scrollHeight;
            });
        },

        async openBillingProofModal(msg) {
            this.proofTargetMsg = msg;
            this.proofInvoices = [];
            this.proofSelectedKode = '';
            this.proofInvoiceSearch = '';
            this.proofCustomerSuggestions = [];
            this.proofSuggestionsOpen = false;
            this.proofSelectedCustomerLabel = '';
            this.proofSelectedCustomerName = this.activeConv ? (this.activeConv.display_name || '') : '';
            this.proofSelectedNomorInternet = (this.activeConv && this.activeConv.nomor_internet) ? this.activeConv.nomor_internet : '';
            this.proofAllPaid = false;
            this.proofLatestPaid = null;
            this.proofNominal = 0;
            this.proofMetode = 'transfer';
            this.proofBank = 'BCA';
            this.proofNoKwitansi = '';
            this.proofNamaKolektor = '';
            this.proofNotes = 'Pembayaran Transfer Terverifikasi';
            this.proofFeedback = '';
            this.proofFeedbackError = false;
            this.proofModalOpen = true;
            await this.loadCustomerInvoices();
        },

        onProofInvoiceChange() {
            const inv = this.proofInvoices.find(i => i.kode_billing === this.proofSelectedKode);
            if (inv) {
                this.proofNominal = inv.total || 0;
                this.proofSelectedCustomerName = inv.nama_pelanggan || this.proofSelectedCustomerName;
            }
        },

        async searchProofCustomers() {
            const q = this.proofInvoiceSearch.replace(/^#+/, '').trim();
            if (q.length < 2) {
                this.proofCustomerSuggestions = [];
                this.proofSuggestionsOpen = false;
                return;
            }
            const res = await fetch(`{{ route('admin.wa-chat.customer-invoices') }}?mode=customers&q=${encodeURIComponent(q)}`, {
                headers: { 'Accept': 'application/json' }
            });
            if (!res.ok) return;
            const data = await res.json();
            this.proofCustomerSuggestions = data.customers || [];
            this.proofSuggestionsOpen = this.proofCustomerSuggestions.length > 0;
        },

        async pickProofCustomer(cust) {
            this.proofSelectedNomorInternet = cust.nomor_internet;
            this.proofSelectedCustomerName = cust.nama_pelanggan;
            this.proofSelectedCustomerLabel = cust.nama_pelanggan + ' • #' + cust.nomor_internet;
            this.proofInvoiceSearch = cust.nama_pelanggan + ' (#' + cust.nomor_internet + ')';
            this.proofSuggestionsOpen = false;
            await this.loadCustomerInvoices();
        },

        async loadCustomerInvoices() {
            this.proofLoadingInvoices = true;
            this.proofAllPaid = false;
            this.proofLatestPaid = null;
            try {
                const params = new URLSearchParams();
                if (this.proofSelectedNomorInternet) {
                    params.set('nomor_internet', this.proofSelectedNomorInternet);
                } else if (this.proofInvoiceSearch.trim() !== '') {
                    params.set('q', this.proofInvoiceSearch.trim());
                } else {
                    this.proofLoadingInvoices = false;
                    return;
                }

                const res = await fetch(`{{ route('admin.wa-chat.customer-invoices') }}?${params.toString()}`, {
                    headers: { 'Accept': 'application/json' }
                });
                if (!res.ok) return;
                const data = await res.json();
                this.proofInvoices = data.invoices || [];
                this.proofAllPaid = Boolean(data.all_paid);
                this.proofLatestPaid = data.latest_paid || null;
                this.proofSelectedKode = this.proofInvoices[0] ? this.proofInvoices[0].kode_billing : '';
                if (this.proofInvoices[0]) {
                    this.proofNominal = this.proofInvoices[0].total || 0;
                    this.proofSelectedCustomerName = this.proofInvoices[0].nama_pelanggan || this.proofSelectedCustomerName;
                } else {
                    this.proofNominal = 0;
                }
            } finally {
                this.proofLoadingInvoices = false;
            }
        },

        async submitBillingProof() {
            if (this.proofSubmitting) return;
            if (!this.proofSelectedKode) {
                this.proofFeedbackError = true;
                this.proofFeedback = 'Silakan pilih invoice tagihan pelanggan terlebih dahulu.';
                return;
            }
            if (!this.proofTargetMsg) return;
            this.proofSubmitting = true;
            this.proofFeedback = '';
            this.proofFeedbackError = false;

            try {
                const res = await fetch(`{{ route('admin.wa-chat.attach-proof') }}`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}',
                    },
                    body: JSON.stringify({
                        message_id: this.proofTargetMsg.id,
                        kode_billing: this.proofSelectedKode,
                        nominal: this.proofNominal,
                        metode_bayar: this.proofMetode,
                        destination_bank: this.proofBank,
                        no_kwitansi: this.proofNoKwitansi,
                        nama_kolektor: this.proofNamaKolektor,
                        notes: this.proofNotes,
                    }),
                });
                const data = await res.json();
                if (!res.ok || !data.success) {
                    this.proofFeedbackError = true;
                    this.proofFeedback = data.message || 'Gagal menghubungkan bukti ke Billing Layanan.';
                } else {
                    this.proofModalOpen = false;
                    if (data.outbound_message && this.activeConv) {
                        this.messages.push(data.outbound_message);
                        this.$nextTick(() => {
                            const el = this.$refs.chatScroll;
                            if (el) el.scrollTop = el.scrollHeight;
                        });
                    }
                    this.toastMessage = data.message || 'Pembayaran berhasil diverifikasi LUNAS!';
                    setTimeout(() => { this.toastMessage = ''; }, 4000);
                    this.fetchConversations();
                }
            } catch (e) {
                this.proofFeedbackError = true;
                this.proofFeedback = 'Terjadi kesalahan jaringan.';
            } finally {
                this.proofSubmitting = false;
            }
        },

        connectLiveStream() {
            if (this.eventSource) {
                this.eventSource.close();
                this.eventSource = null;
            }
            if (this.pollTimer) {
                clearInterval(this.pollTimer);
                this.pollTimer = null;
            }

            this.liveVersion = '';
            this.pollInFlight = false;
            this.liveConnected = true;

            const pollOnce = async () => {
                if (document.hidden || this.pollInFlight) return;
                this.pollInFlight = true;
                try {
                    const params = new URLSearchParams({ mode: 'poll' });
                    if (this.liveVersion) params.set('v', this.liveVersion);
                    if (this.lastNotifiedInboundId) params.set('last_id', String(this.lastNotifiedInboundId));

                    const res = await fetch(`{{ route('admin.wa-chat.stream') }}?${params.toString()}`, {
                        headers: { 'Accept': 'application/json' },
                    });
                    if (!res.ok) {
                        this.liveConnected = false;
                        return;
                    }
                    this.liveConnected = true;
                    const payload = await res.json();
                    if (payload.version) {
                        this.liveVersion = payload.version;
                    }
                    if (payload.changed) {
                        const prevUnread = this.lastKnownUnread;
                        await this.refreshAll();
                        const inbound = payload.latest_inbound || null;
                        this.notifyIfNewInbound(inbound, (payload.unread || 0) > prevUnread || this.totalUnread > prevUnread);
                        this.lastKnownUnread = this.totalUnread;
                        this.updateTabTitle();
                    }
                } catch (e) {
                    this.liveConnected = false;
                } finally {
                    this.pollInFlight = false;
                }
            };

            pollOnce();
            this.pollTimer = setInterval(pollOnce, 4000);
        },

        notifyIfNewInbound(inbound, unreadIncreased = false) {
            if (inbound && inbound.id && inbound.id > (this.lastNotifiedInboundId || 0)) {
                this.lastNotifiedInboundId = inbound.id;
                this.playPing();
                this.showBrowserNotif(inbound);
                return true;
            }
            if (unreadIncreased) {
                this.playPing();
            }
            return false;
        },

        async refreshAll() {
            await this.fetchConversations();
            if (this.activeConv) {
                await this.fetchMessages(this.activeConv.wa_number, false);
            }
            this.updateTabTitle();
        },

        async enableBrowserNotif() {
            if (typeof Notification === 'undefined') {
                await this.showAlertModal('Tidak Didukung', 'Browser Anda tidak mendukung notifikasi.');
                return;
            }
            if (Notification.permission === 'denied') {
                await this.showAlertModal('Notifikasi Diblokir', 'Notifikasi diblokir oleh browser. Klik ikon gembok di samping URL Chrome lalu ubah Notifications menjadi Allow.');
                return;
            }
            const perm = Notification.permission === 'granted'
                ? 'granted'
                : await Notification.requestPermission();
            this.notifPermission = perm;
            if (perm === 'granted') {
                if (typeof window.imsSubscribeWebPush === 'function') {
                    const subRes = await window.imsSubscribeWebPush();
                    if (subRes && subRes.ok) {
                        try {
                            const testRes = await fetch(`{{ route('admin.wa-chat.push.test') }}`, {
                                method: 'POST',
                                headers: {
                                    'Accept': 'application/json',
                                    'X-CSRF-TOKEN': '{{ csrf_token() }}',
                                },
                            });
                            const testData = await testRes.json();
                            if (testRes.ok && testData.success) {
                                this.toastMessage = `Push background aktif (${testData.sent} device terdaftar)!`;
                                setTimeout(() => { this.toastMessage = ''; }, 3500);
                                return;
                            }
                            await this.showAlertModal('Tes Push Gagal', 'Device terdaftar, tetapi tes Push server gagal: ' + (testData.last_error || ('HTTP ' + testData.last_http)));
                            return;
                        } catch (e) {}
                    } else if (subRes && subRes.error) {
                        await this.showAlertModal('Gagal Mendaftarkan Push', 'Gagal mendaftarkan Push Background: ' + subRes.error);
                    }
                }
                await this.dispatchOsNotification('Notifikasi WhatsApp IMS Aktif', 'Tes notifikasi lokal aktif.', 'ims-wa-test-' + Date.now());
            }
        },

        async dispatchOsNotification(title, body, tag = 'ims-wa-chat', waMsgId = null) {
            if (typeof window.imsShowOsNotification === 'function') {
                return await window.imsShowOsNotification(title, body, tag, '{{ route("admin.wa-chat.index") }}', waMsgId);
            }
        },

        showBrowserNotif(inbound) {
            const conv = this.conversations.find(c => c.wa_number === inbound.wa_number);
            const sender = (conv && conv.display_name) || inbound.contact_name || ('+' + inbound.wa_number);
            const body = inbound.body || 'Mengirim media / pesan baru';
            this.dispatchOsNotification(`WhatsApp • ${sender}`, body, 'ims-wa-msg-' + (inbound.id || inbound.wa_number), inbound.id || null);
        },

        updateTabTitle() {
            const count = this.totalUnread;
            document.title = count > 0
                ? `(${count}) Live Chat WhatsApp Business - IMS`
                : 'Live Chat WhatsApp Business - IMS';
        },

        playPing() {
            try {
                const ctx = new (window.AudioContext || window.webkitAudioContext)();
                const osc = ctx.createOscillator();
                const gain = ctx.createGain();
                osc.type = 'sine';
                osc.frequency.setValueAtTime(880, ctx.currentTime);
                osc.frequency.exponentialRampToValueAtTime(1174.66, ctx.currentTime + 0.08);
                gain.gain.setValueAtTime(0.08, ctx.currentTime);
                gain.gain.exponentialRampToValueAtTime(0.001, ctx.currentTime + 0.22);
                osc.connect(gain);
                gain.connect(ctx.destination);
                osc.start();
                osc.stop(ctx.currentTime + 0.22);
            } catch (e) {}
        },

        async fetchConversations(isInitial = false) {
            const url = `{{ route('admin.wa-chat.conversations') }}?q=${encodeURIComponent(this.searchQuery)}`;
            const res = await fetch(url, { headers: { 'Accept': 'application/json' } });
            if (!res.ok) return;
            const data = await res.json();
            this.conversations = data.conversations || [];
            if (this.activeConv) {
                const updated = this.conversations.find(c => c.wa_number === this.activeConv.wa_number);
                if (updated) this.activeConv = updated;
            }
            if (data.latest_inbound && data.latest_inbound.id) {
                if (isInitial && !this.hasLoadedInitialConversations) {
                    this.lastNotifiedInboundId = data.latest_inbound.id;
                } else {
                    this.notifyIfNewInbound(data.latest_inbound, false);
                }
            }
            if (isInitial) {
                this.hasLoadedInitialConversations = true;
            }
        },

        async selectConversation(conv) {
            if (this.convLongPressTriggered) {
                this.convLongPressTriggered = false;
                return;
            }
            const isSame = this.activeConv && this.activeConv.wa_number === conv.wa_number;
            const wasClosed = !this.activeConv;
            this.activeConv = conv;
            this.sendError = '';
            if (!this.isMobile && !conv.is_blocked) {
                this.$nextTick(() => {
                    setTimeout(() => {
                        if (this.$refs.replyInput) this.$refs.replyInput.focus();
                    }, 30);
                });
            }
            if (window.innerWidth < 1024 && (wasClosed || (history.state && history.state.waChatView !== 'thread'))) {
                try {
                    history.pushState({ waChatView: 'thread', wa: conv.wa_number }, '', window.location.pathname + window.location.search);
                } catch (e) {}
            }
            if (!isSame) {
                this.headerMenuOpen = false;
                this.chatSearchOpen = false;
                this.chatSearchQuery = '';
                this.replyingTo = null;
                this.messages = [];
                this.loadingMessages = true;
                this.contactProfile = null;
                if (this.contactInfoOpen) {
                    this.fetchContactProfile(conv.wa_number);
                }
            }
            try {
                await this.fetchMessages(conv.wa_number, true);
                conv.unread_count = 0;
            } finally {
                this.loadingMessages = false;
            }
        },

        closeMobileThread() {
            this.contactInfoOpen = false;
            if (window.innerWidth < 1024 && history.state && history.state.waChatView === 'thread') {
                history.back();
                return;
            }
            this.activeConv = null;
            this.openMsgMenuId = null;
        },

        async toggleContactInfo() {
            if (!this.activeConv) return;
            this.contactInfoOpen = !this.contactInfoOpen;
            if (this.contactInfoOpen) {
                if (window.innerWidth < 1024 && (!history.state || history.state.waChatView !== 'info')) {
                    try {
                        history.pushState({ waChatView: 'info' }, '', window.location.pathname + window.location.search);
                    } catch (e) {}
                }
                await this.fetchContactProfile(this.activeConv.wa_number);
            }
        },

        async fetchContactProfile(waNumber) {
            this.contactProfileLoading = true;
            try {
                const url = `{{ url('/admin/whatsapp-chat/contact-profile') }}/${encodeURIComponent(waNumber)}`;
                const res = await fetch(url, { headers: { 'Accept': 'application/json' } });
                if (!res.ok) return;
                this.contactProfile = await res.json();
            } finally {
                this.contactProfileLoading = false;
            }
        },

        copyPhone(phone) {
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(phone).then(() => {
                    this.toastMessage = `Nomor ${phone} disalin!`;
                    setTimeout(() => { this.toastMessage = ''; }, 2500);
                }).catch(() => {});
            }
        },

        formatRupiah(num) {
            return 'Rp ' + Number(num || 0).toLocaleString('id-ID');
        },

        openLinkCustomerModal(conv = null) {
            const target = conv || this.activeConv;
            if (!target) return;
            this.linkTargetConv = target;
            this.linkCustQuery = '';
            this.linkCustResults = [];
            this.linkCustomerModalOpen = true;
            this.$nextTick(() => this.$refs.linkCustSearchInput && this.$refs.linkCustSearchInput.focus());
        },

        get selectedMetaTplObj() {
            return this.metaTemplates.find(t => t.name === this.selectedMetaTplName) || null;
        },

        get renderedMetaTplPreview() {
            const tpl = this.selectedMetaTplObj;
            if (!tpl || !tpl.body_text) return '';
            let txt = tpl.body_text;
            for (let i = 1; i <= (tpl.param_count || 0); i++) {
                const token = '{' + '{' + i + '}' + '}';
                const val = (this.metaTplParams[i - 1] || '').trim() || token;
                txt = txt.replaceAll(token, val);
            }
            return txt;
        },

        openFromQueryParams() {
            const params = new URLSearchParams(window.location.search);
            const rawWa = (params.get('wa') || '').replace(/[^0-9]/g, '');
            if (!rawWa) return;
            const cleanWa = rawWa.startsWith('0') ? ('62' + rawWa.slice(1)) : rawWa;
            const name = params.get('name') || '';
            const internet = params.get('internet') || '';

            this.activeRailTab = 'chats';
            let target = this.conversations.find(c => c.wa_number === cleanWa);
            if (!target) {
                target = {
                    wa_number: cleanWa,
                    display_name: name || ('+' + cleanWa),
                    contact_name: name || null,
                    nomor_internet: internet || null,
                    is_manual_link: false,
                    paket: null,
                    last_message: 'Percakapan baru',
                    last_direction: 'outbound',
                    last_status: '',
                    last_message_at: '',
                    unread_count: 0,
                    window_open: false,
                    is_pinned: false,
                    is_muted: false,
                    is_blocked: false,
                    marked_unread: false,
                    is_virtual: true,
                };
                this.conversations.unshift(target);
            }
            this.selectConversation(target);
        },

        async openMetaTemplateModal() {
            if (!this.activeConv) return;
            this.metaTemplateModalOpen = true;
            this.metaTemplatesError = '';
            if (this.metaTemplates.length === 0) {
                this.metaTemplatesLoading = true;
                try {
                    const res = await fetch(`{{ route('admin.wa-chat.meta-templates') }}`, { headers: { 'Accept': 'application/json' } });
                    const data = await res.json();
                    if (!res.ok || !data.success) {
                        this.metaTemplatesError = data.message || 'Gagal mengambil daftar template Meta.';
                    } else {
                        this.metaTemplates = data.templates || [];
                        if (this.metaTemplates.length > 0) {
                            this.selectedMetaTplName = this.metaTemplates[0].name;
                            this.onMetaTplChange();
                        }
                    }
                } catch (e) {
                    this.metaTemplatesError = 'Gagal terhubung ke server.';
                } finally {
                    this.metaTemplatesLoading = false;
                }
            } else {
                this.onMetaTplChange();
            }
        },

        onMetaTplChange() {
            const tpl = this.selectedMetaTplObj;
            if (!tpl) {
                this.metaTplParams = [];
                return;
            }
            const arr = new Array(tpl.param_count || 0).fill('');
            if (arr.length > 0 && this.activeConv && this.activeConv.display_name && !this.activeConv.display_name.startsWith('+')) {
                arr[0] = this.activeConv.display_name;
            }
            this.metaTplParams = arr;
        },

        async submitMetaTemplate() {
            if (!this.activeConv || !this.selectedMetaTplObj || this.metaTplSending) return;
            this.metaTplSending = true;
            this.metaTemplatesError = '';
            try {
                const res = await fetch(`{{ route('admin.wa-chat.send-template') }}`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}',
                    },
                    body: JSON.stringify({
                        wa_number: this.activeConv.wa_number,
                        template_name: this.selectedMetaTplObj.name,
                        language: this.selectedMetaTplObj.language || 'id',
                        params: this.metaTplParams,
                        rendered_text: this.renderedMetaTplPreview,
                    }),
                });
                const data = await res.json();
                if (!res.ok || !data.success) {
                    this.metaTemplatesError = data.message || 'Gagal mengirim template Meta.';
                } else {
                    this.metaTemplateModalOpen = false;
                    await this.fetchMessages(this.activeConv.wa_number, true);
                    await this.fetchConversations();
                    this.toastMessage = 'Template Meta berhasil dikirim!';
                    setTimeout(() => { this.toastMessage = ''; }, 3000);
                }
            } catch (e) {
                this.metaTemplatesError = 'Terjadi kesalahan jaringan.';
            } finally {
                this.metaTplSending = false;
            }
        },

        get themeCssVars() {
            const t = this.waTheme || {};
            return `--wa-bg-light: ${t.bgLight || '#efeae2'}; --wa-bg-dark: ${t.bgDark || '#0b141a'}; --wa-bubble-light: ${t.bubbleLight || '#d9fdd3'}; --wa-bubble-dark: ${t.bubbleDark || '#005c4b'};`;
        },

        openThemeModal() {
            this.themeModalOpen = true;
        },

        saveWaTheme() {
            try {
                localStorage.setItem('ims_wa_chat_theme', JSON.stringify(this.waTheme));
            } catch (e) {}
        },

        selectThemePreset(p) {
            this.waTheme.preset = p.id;
            this.waTheme.bgLight = p.bgLight;
            this.waTheme.bgDark = p.bgDark;
            this.waTheme.bubbleLight = p.bubbleLight;
            this.waTheme.bubbleDark = p.bubbleDark;
            this.saveWaTheme();
        },

        selectBubbleColor(b) {
            this.waTheme.preset = 'custom';
            this.waTheme.bubbleLight = b.light;
            this.waTheme.bubbleDark = b.dark;
            this.saveWaTheme();
        },

        selectWallpaper(w) {
            this.waTheme.preset = 'custom';
            this.waTheme.bgLight = w.light;
            this.waTheme.bgDark = w.dark;
            this.saveWaTheme();
        },

        toggleThemeDoodle() {
            this.waTheme.doodle = !this.waTheme.doodle;
            this.saveWaTheme();
        },

        resetWaTheme() {
            this.waTheme = {
                preset: 'default',
                doodle: true,
                bgLight: '#efeae2',
                bgDark: '#0b141a',
                bubbleLight: '#d9fdd3',
                bubbleDark: '#005c4b',
            };
            this.saveWaTheme();
        },

        get displayedMessages() {
            const q = this.chatSearchQuery.trim().toLowerCase();
            if (!this.chatSearchOpen || !q) return this.messages;
            return this.messages.filter(m => (m.body || '').toLowerCase().includes(q));
        },

        toggleConvMenu(waNumber) {
            this.convLongPressActive = false;
            this.convMenuOpen = (this.convMenuOpen === waNumber) ? null : waNumber;
        },

        startConvLongPress(conv) {
            this.cancelConvLongPress();
            this.convLongPressTriggered = false;
            this.convLongPressActive = false;
            this.convLongPressTimer = setTimeout(() => {
                this.convLongPressTriggered = true;
                this.convLongPressActive = true;
                this.convMenuOpen = conv.wa_number;
                if (navigator.vibrate) {
                    try { navigator.vibrate(25); } catch (e) {}
                }
            }, 450);
        },

        cancelConvLongPress() {
            if (this.convLongPressTimer) {
                clearTimeout(this.convLongPressTimer);
                this.convLongPressTimer = null;
            }
            if (this.convLongPressActive) {
                setTimeout(() => { this.convLongPressActive = false; }, 350);
            }
        },

        async toggleMuteConv(conv) {
            this.convMenuOpen = null;
            const res = await fetch(`{{ url('/admin/whatsapp-chat/conversations') }}/${encodeURIComponent(conv.wa_number)}/mute`, {
                method: 'POST',
                headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
            });
            if (res.ok) {
                const data = await res.json();
                conv.is_muted = Boolean(data.is_muted);
                this.toastMessage = conv.is_muted ? 'Notifikasi obrolan disenyapkan.' : 'Notifikasi obrolan diaktifkan.';
                setTimeout(() => { this.toastMessage = ''; }, 2500);
            }
        },

        async togglePinConv(conv) {
            this.convMenuOpen = null;
            const res = await fetch(`{{ url('/admin/whatsapp-chat/conversations') }}/${encodeURIComponent(conv.wa_number)}/pin`, {
                method: 'POST',
                headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
            });
            if (res.ok) {
                const data = await res.json();
                await this.fetchConversations();
                this.toastMessage = data.is_pinned ? 'Chat disematkan.' : 'Sematan chat dilepas.';
                setTimeout(() => { this.toastMessage = ''; }, 2500);
            }
        },

        async toggleUnreadConv(conv) {
            this.convMenuOpen = null;
            const res = await fetch(`{{ url('/admin/whatsapp-chat/conversations') }}/${encodeURIComponent(conv.wa_number)}/unread`, {
                method: 'POST',
                headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
            });
            if (res.ok) {
                await this.fetchConversations();
            }
        },

        openChatSearch() {
            this.headerMenuOpen = false;
            this.chatSearchOpen = true;
            this.$nextTick(() => this.$refs.chatSearchInput && this.$refs.chatSearchInput.focus());
        },

        closeChatSearch() {
            this.chatSearchOpen = false;
            this.chatSearchQuery = '';
        },

        closeActiveChat() {
            this.headerMenuOpen = false;
            this.chatSearchOpen = false;
            this.chatSearchQuery = '';
            this.contactInfoOpen = false;
            this.activeConv = null;
            this.messages = [];
            if (this.isMobile) {
                this.mobileShowThread = false;
            }
        },

        exportConversation(conv) {
            this.headerMenuOpen = false;
            if (!conv || !this.messages.length) {
                this.toastMessage = 'Tidak ada pesan untuk di-export.';
                setTimeout(() => { this.toastMessage = ''; }, 2500);
                return;
            }
            const lines = this.messages.map(m => {
                const sender = m.direction === 'outbound' ? (m.sent_by || 'Admin') : (conv.display_name || ('+' + conv.wa_number));
                const body = m.body || (m.media_url ? `[${m.message_type || 'Media'}]` : '');
                return `[${m.date_label || ''} ${m.time || ''}] ${sender}: ${body}`;
            });
            const blob = new Blob([lines.join('\n')], { type: 'text/plain;charset=utf-8' });
            const url = URL.createObjectURL(blob);
            const a = document.createElement('a');
            a.href = url;
            a.download = `chat-${(conv.display_name || conv.wa_number).replace(/[^a-z0-9_-]/gi, '_')}.txt`;
            document.body.appendChild(a);
            a.click();
            a.remove();
            URL.revokeObjectURL(url);
        },

        async toggleBlockConv(conv) {
            this.headerMenuOpen = false;
            if (!conv) return;
            if (!conv.is_blocked) {
                const ok = await this.askConfirm({
                    title: 'Blokir Kontak',
                    message: `Blokir ${conv.display_name || ('+' + conv.wa_number)}? Anda tidak akan menerima notifikasi atau bisa mengirim pesan sampai blokir dibuka.`,
                    confirmText: 'Blokir',
                    isDanger: true,
                });
                if (!ok) return;
            }
            const res = await fetch(`{{ url('/admin/whatsapp-chat/conversations') }}/${encodeURIComponent(conv.wa_number)}/block`, {
                method: 'POST',
                headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
            });
            if (res.ok) {
                const data = await res.json();
                conv.is_blocked = Boolean(data.is_blocked);
                if (this.activeConv && this.activeConv.wa_number === conv.wa_number) {
                    this.activeConv.is_blocked = conv.is_blocked;
                }
                this.toastMessage = conv.is_blocked ? 'Kontak diblokir.' : 'Blokir kontak dibuka.';
                setTimeout(() => { this.toastMessage = ''; }, 2500);
            }
        },

        async deleteConversation(conv) {
            this.convMenuOpen = null;
            const ok = await this.askConfirm({
                title: 'Hapus Obrolan',
                message: `Hapus semua riwayat obrolan dengan ${conv.display_name || ('+' + conv.wa_number)}?`,
                confirmText: 'Hapus Obrolan',
                isDanger: true,
            });
            if (!ok) return;
            const res = await fetch(`{{ url('/admin/whatsapp-chat/conversations') }}/${encodeURIComponent(conv.wa_number)}`, {
                method: 'DELETE',
                headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
            });
            if (res.ok) {
                if (this.activeConv && this.activeConv.wa_number === conv.wa_number) {
                    this.activeConv = null;
                    this.messages = [];
                }
                await this.fetchConversations();
                this.toastMessage = 'Obrolan berhasil dihapus.';
                setTimeout(() => { this.toastMessage = ''; }, 2500);
            }
        },

        async searchCustomersToLink() {
            const q = this.linkCustQuery.trim();
            if (!q) {
                this.linkCustResults = [];
                return;
            }
            this.linkCustSearching = true;
            try {
                const res = await fetch(`{{ route('admin.wa-chat.search-customers') }}?q=${encodeURIComponent(q)}`, {
                    headers: { 'Accept': 'application/json' }
                });
                if (!res.ok) return;
                const data = await res.json();
                this.linkCustResults = data.customers || [];
            } finally {
                this.linkCustSearching = false;
            }
        },

        async confirmLinkCustomer(cust) {
            const target = this.linkTargetConv || this.activeConv;
            if (!target || !cust || this.linkCustSaving) return;
            this.linkCustSaving = true;
            try {
                const res = await fetch(`{{ route('admin.wa-chat.link-customer') }}`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}',
                    },
                    body: JSON.stringify({
                        wa_number: target.wa_number,
                        nomor_internet: cust.nomor_internet,
                    }),
                });
                const data = await res.json();
                if (res.ok && data.success) {
                    this.linkCustomerModalOpen = false;
                    await this.fetchConversations();
                    if (this.contactInfoOpen && this.activeConv && this.activeConv.wa_number === target.wa_number) {
                        await this.fetchContactProfile(target.wa_number);
                    }
                    this.toastMessage = `Ditandai sebagai ${data.nama_pelanggan} (#${data.nomor_internet})`;
                    setTimeout(() => { this.toastMessage = ''; }, 3000);
                }
            } finally {
                this.linkCustSaving = false;
            }
        },

        askConfirm({ title = 'Konfirmasi', message = '', confirmText = 'Ya, Lanjutkan', isDanger = false, alertOnly = false } = {}) {
            return new Promise((resolve) => {
                this.confirmModal = {
                    open: true,
                    title,
                    message,
                    confirmText,
                    isDanger,
                    alertOnly,
                    resolver: resolve,
                };
            });
        },

        showAlertModal(title, message) {
            return this.askConfirm({
                title,
                message,
                confirmText: 'Mengerti',
                isDanger: false,
                alertOnly: true,
            });
        },

        resolveConfirmModal(result) {
            const resolver = this.confirmModal.resolver;
            this.confirmModal.open = false;
            this.confirmModal.resolver = null;
            if (typeof resolver === 'function') {
                resolver(Boolean(result));
            }
        },

        async unlinkCustomer() {
            const target = this.linkTargetConv || this.activeConv;
            if (!target) return;
            const ok = await this.askConfirm({
                title: 'Hapus Tanda Pelanggan',
                message: 'Hapus tanda pelanggan MSN untuk nomor WA ini?',
                confirmText: 'Hapus Tanda',
                isDanger: true,
            });
            if (!ok) return;
            const res = await fetch(`{{ url('/admin/whatsapp-chat/link-customer') }}/${encodeURIComponent(target.wa_number)}`, {
                method: 'DELETE',
                headers: {
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': '{{ csrf_token() }}',
                },
            });
            if (res.ok) {
                this.linkCustomerModalOpen = false;
                await this.fetchConversations();
                if (this.contactInfoOpen && this.activeConv && this.activeConv.wa_number === target.wa_number) {
                    await this.fetchContactProfile(target.wa_number);
                }
                this.toastMessage = 'Tanda pelanggan dihapus.';
                setTimeout(() => { this.toastMessage = ''; }, 2500);
            }
        },

        toggleMsgMenu(id, event = null) {
            if (this.openMsgMenuId === id) {
                this.openMsgMenuId = null;
                return;
            }
            this.openMsgMenuUp = false;
            if (event && event.currentTarget && this.$refs.chatScroll) {
                const btnRect = event.currentTarget.getBoundingClientRect();
                const scrollRect = this.$refs.chatScroll.getBoundingClientRect();
                if (scrollRect.bottom - btnRect.bottom < 190) {
                    this.openMsgMenuUp = true;
                }
            }
            this.openMsgMenuId = id;
        },

        startReplyTo(msg) {
            this.openMsgMenuId = null;
            if (!msg) return;
            this.replyingTo = msg;
            this.$nextTick(() => this.$refs.replyInput && this.$refs.replyInput.focus());
        },

        cancelReply() {
            this.replyingTo = null;
        },

        onMsgTouchStart(msg, event) {
            if (!this.isMobile || !event.touches || event.touches.length !== 1) return;
            this.swipeMsgId = msg.id;
            this.swipeOffset = 0;
            this.swipeStartX = event.touches[0].clientX;
            this.swipeStartY = event.touches[0].clientY;
            this.swipeLocked = false;
            this.swipeVertical = false;
            this.swipeHapticDone = false;
        },

        onMsgTouchMove(msg, event) {
            if (this.swipeMsgId !== msg.id || this.swipeVertical || !event.touches || event.touches.length !== 1) return;
            const dx = event.touches[0].clientX - this.swipeStartX;
            const dy = Math.abs(event.touches[0].clientY - this.swipeStartY);
            if (!this.swipeLocked && dy > 14 && dy > Math.abs(dx)) {
                this.swipeVertical = true;
                this.swipeMsgId = null;
                this.swipeOffset = 0;
                return;
            }
            if (dx > 8) {
                this.swipeLocked = true;
                this.swipeOffset = Math.min(72, dx * 0.85);
                if (this.swipeOffset >= 52 && !this.swipeHapticDone) {
                    this.swipeHapticDone = true;
                    if (navigator.vibrate) {
                        try { navigator.vibrate(15); } catch (e) {}
                    }
                }
            } else {
                this.swipeOffset = 0;
            }
        },

        onMsgTouchEnd(msg) {
            if (this.swipeMsgId === msg.id && this.swipeOffset >= 52) {
                this.startReplyTo(msg);
            }
            this.swipeMsgId = null;
            this.swipeOffset = 0;
            this.swipeLocked = false;
            this.swipeVertical = false;
            this.swipeHapticDone = false;
        },

        copyMessageText(msg) {
            this.openMsgMenuId = null;
            if (!msg || !msg.body) return;
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(msg.body).then(() => {
                    this.toastMessage = 'Pesan disalin!';
                    setTimeout(() => { this.toastMessage = ''; }, 2000);
                }).catch(() => {});
            }
        },

        openEditMsgModal(msg) {
            this.openMsgMenuId = null;
            this.editMsgId = msg.id;
            this.editMsgText = msg.body || '';
            this.editMsgModalOpen = true;
        },

        async saveEditedMessage() {
            if (!this.editMsgId || !this.editMsgText.trim() || this.editMsgSaving) return;
            this.editMsgSaving = true;
            try {
                const res = await fetch(`{{ url('/admin/whatsapp-chat/messages') }}/${this.editMsgId}`, {
                    method: 'PATCH',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}',
                    },
                    body: JSON.stringify({ body: this.editMsgText.trim() }),
                });
                const data = await res.json();
                if (res.ok && data.success) {
                    const target = this.messages.find(m => m.id === this.editMsgId);
                    if (target) target.body = data.body;
                    this.editMsgModalOpen = false;
                    this.fetchConversations();
                    this.toastMessage = 'Pesan berhasil diperbarui!';
                    setTimeout(() => { this.toastMessage = ''; }, 2500);
                }
            } finally {
                this.editMsgSaving = false;
            }
        },

        async deleteChatMessage(msg) {
            this.openMsgMenuId = null;
            if (!msg) return;
            const ok = await this.askConfirm({
                title: 'Hapus Pesan',
                message: 'Hapus pesan ini dari riwayat chat IMS?',
                confirmText: 'Hapus',
                isDanger: true,
            });
            if (!ok) return;
            try {
                const res = await fetch(`{{ url('/admin/whatsapp-chat/messages') }}/${msg.id}`, {
                    method: 'DELETE',
                    headers: {
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}',
                    },
                });
                if (res.ok) {
                    this.messages = this.messages.filter(m => m.id !== msg.id);
                    this.fetchConversations();
                    this.toastMessage = 'Pesan dihapus.';
                    setTimeout(() => { this.toastMessage = ''; }, 2000);
                }
            } catch (e) {}
        },

        async fetchMessages(waNumber, scrollBottom = true) {
            if (this._msgAbortController) {
                try { this._msgAbortController.abort(); } catch (e) {}
            }
            const controller = new AbortController();
            this._msgAbortController = controller;

            const url = `{{ url('/admin/whatsapp-chat/messages') }}/${encodeURIComponent(waNumber)}`;
            let res;
            try {
                res = await fetch(url, {
                    headers: { 'Accept': 'application/json' },
                    signal: controller.signal,
                });
            } catch (e) {
                if (e && e.name === 'AbortError') return;
                throw e;
            }
            if (!res.ok) return;
            const data = await res.json();
            if (!this.activeConv || this.activeConv.wa_number !== waNumber) return;

            const prevLen = this.messages.length;
            this.messages = data.messages || [];
            if (scrollBottom || this.messages.length > prevLen) {
                this.$nextTick(() => {
                    const el = this.$refs.chatScroll;
                    if (el) el.scrollTop = el.scrollHeight;
                });
            }
        },

        attachFile(file) {
            if (!file) return false;
            if (file.size > 16 * 1024 * 1024) {
                this.sendError = 'Ukuran file maksimal 16 MB.';
                return false;
            }
            this.sendError = '';
            this.selectedTemplateMedia = null;
            this.selectedFile = file;
            if (this.selectedFilePreview) {
                URL.revokeObjectURL(this.selectedFilePreview);
                this.selectedFilePreview = null;
            }
            if (file.type && file.type.startsWith('image/')) {
                this.selectedFilePreview = URL.createObjectURL(file);
            }
            this.$nextTick(() => this.$refs.replyInput && this.$refs.replyInput.focus());
            return true;
        },

        onFileSelected(event) {
            const file = event.target.files && event.target.files[0];
            if (!file) return;
            if (!this.attachFile(file)) {
                event.target.value = '';
            }
        },

        onDragEnter(event) {
            if (!event.dataTransfer || !Array.from(event.dataTransfer.types || []).includes('Files')) return;
            this.dragCounter++;
            this.isDraggingFile = true;
        },

        onDragLeave() {
            this.dragCounter = Math.max(0, this.dragCounter - 1);
            if (this.dragCounter === 0) {
                this.isDraggingFile = false;
            }
        },

        onDropFile(event) {
            this.dragCounter = 0;
            this.isDraggingFile = false;
            const file = event.dataTransfer?.files && event.dataTransfer.files[0];
            if (file) {
                this.attachFile(file);
            }
        },

        onPasteReply(event) {
            const items = Array.from(event.clipboardData?.items || []);
            const fileItem = items.find(i => i.kind === 'file' && i.type?.startsWith('image/'))
                || items.find(i => i.kind === 'file');
            let file = fileItem ? fileItem.getAsFile() : (event.clipboardData?.files?.[0] || null);
            if (!file) return;

            event.preventDefault();
            if ((!file.name || file.name === 'image.png') && file.type?.startsWith('image/')) {
                const ext = (file.type.split('/')[1] || 'png').replace(/[^a-z0-9]/gi, '');
                file = new File([file], `paste-${Date.now()}.${ext}`, { type: file.type });
            }
            this.attachFile(file);
        },

        clearAttachment() {
            this.selectedFile = null;
            this.selectedTemplateMedia = null;
            if (this.selectedFilePreview) {
                URL.revokeObjectURL(this.selectedFilePreview);
                this.selectedFilePreview = null;
            }
            if (this.$refs.fileInput) {
                this.$refs.fileInput.value = '';
            }
        },

        async sendMessage() {
            if (!this.activeConv || (!this.replyText.trim() && !this.selectedFile && !this.selectedTemplateMedia)) return;
            this.sendError = '';

            const targetConv = this.activeConv;
            const targetWa = targetConv.wa_number;
            const text = this.replyText.trim();
            const file = this.selectedFile;
            const tplMedia = this.selectedTemplateMedia;
            const replyTarget = this.replyingTo;
            const optimisticMediaUrl = (file && file.type && file.type.startsWith('image/'))
                ? URL.createObjectURL(file)
                : (tplMedia ? tplMedia.url : null);
            const optimisticType = file
                ? (file.type && file.type.startsWith('image/') ? 'image' : 'document')
                : (tplMedia ? 'image' : 'text');

            const now = new Date();
            const hh = String(now.getHours()).padStart(2, '0');
            const mm = String(now.getMinutes()).padStart(2, '0');
            const tempId = 'temp-' + Date.now() + '-' + Math.random().toString(36).slice(2, 7);
            const lastDateLabel = this.messages.length ? this.messages[this.messages.length - 1].date_label : 'Hari Ini';

            const optMsg = {
                id: tempId,
                direction: 'outbound',
                message_type: optimisticType,
                body: text || (file && optimisticType === 'document' ? file.name : ''),
                media_url: optimisticMediaUrl,
                status: 'pending',
                sent_by: @json(auth()->user()?->nama ?? auth()->user()?->username ?? 'Admin'),
                time: `${hh}:${mm}`,
                date_label: lastDateLabel,
                reply_to: replyTarget ? {
                    id: replyTarget.id,
                    direction: replyTarget.direction,
                    sender: replyTarget.direction === 'outbound' ? (replyTarget.sent_by || 'Admin') : (targetConv.display_name || 'Pelanggan'),
                    message_type: replyTarget.message_type,
                    body: replyTarget.body || (replyTarget.media_url ? `[${replyTarget.message_type || 'Media'}]` : ''),
                } : null,
            };

            // Optimistic UI: tampilkan langsung seperti WhatsApp tanpa menunggu API
            this.messages.push(optMsg);
            targetConv.last_message = optMsg.body || (optimisticType === 'image' ? '[Gambar]' : '[Dokumen]');
            targetConv.last_direction = 'outbound';
            targetConv.last_status = 'pending';

            this.replyText = '';
            this.replyingTo = null;
            this.clearAttachment();
            this.$nextTick(() => {
                this.autoResizeInput();
                const el = this.$refs.chatScroll;
                if (el) el.scrollTop = el.scrollHeight;
                if (this.$refs.replyInput) this.$refs.replyInput.focus();
            });

            try {
                let res;
                if (file) {
                    const formData = new FormData();
                    formData.append('wa_number', targetWa);
                    formData.append('message', text);
                    formData.append('attachment', file);
                    if (replyTarget && replyTarget.id) {
                        formData.append('reply_to_id', replyTarget.id);
                    }
                    res = await fetch(`{{ route('admin.wa-chat.send') }}`, {
                        method: 'POST',
                        headers: {
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': '{{ csrf_token() }}',
                        },
                        body: formData,
                    });
                } else {
                    res = await fetch(`{{ route('admin.wa-chat.send') }}`, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': '{{ csrf_token() }}',
                        },
                        body: JSON.stringify({
                            wa_number: targetWa,
                            message: text,
                            template_media_path: tplMedia ? tplMedia.path : null,
                            reply_to_id: replyTarget ? replyTarget.id : null,
                        }),
                    });
                }

                const data = await res.json();
                if (!res.ok || !data.success) {
                    const idx = this.messages.findIndex(m => m.id === tempId);
                    if (idx !== -1) this.messages[idx].status = 'failed';
                    this.sendError = data.message || 'Gagal mengirim pesan.';
                } else {
                    const idx = this.messages.findIndex(m => m.id === tempId);
                    if (idx !== -1) this.messages[idx].status = 'sent';
                    targetConv.last_status = 'sent';
                    if (this.activeConv && this.activeConv.wa_number === targetWa) {
                        this.fetchMessages(targetWa, false);
                    }
                    this.fetchConversations();
                }
            } catch (e) {
                const idx = this.messages.findIndex(m => m.id === tempId);
                if (idx !== -1) this.messages[idx].status = 'failed';
                this.sendError = 'Terjadi kesalahan jaringan saat mengirim pesan.';
            }
        }
    };
}
</script>
@endsection
