<?php
/**
 * EduSync – Interactive PowerPoint-Style Academic Management System Homepage
 * Complete 21-slide presentation implemented in a single PHP file (index.php).
 */
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/middleware/auth.php';

if (extension_loaded('zlib') && !ini_get('zlib.output_compression') && !headers_sent()) {
    ob_start('ob_gzhandler');
}

// Preserve existing role-based redirect for authenticated users (allow ?preview=1 to inspect deck)
if (isLoggedIn() && empty($_GET['preview'])) {
    $user = getCurrentUser();
    $role = strtolower($user['role_name'] ?? 'student');
    header("Location: " . APP_BASE_PATH . "/{$role}/dashboard.php");
    exit;
}

$pageTitle = 'EduSync – Integrated Smart Academic Management System';

$slideTitles = [
    1  => 'Welcome to EduSync',
    2  => 'About EduSync',
    3  => 'Traditional Academic Challenges',
    4  => 'The EduSync Solution',
    5  => 'User Roles & Permissions',
    6  => 'Academic Structure',
    7  => 'Student Dashboard Preview',
    8  => 'Smart Attendance Management',
    9  => 'Live Interactive Classroom',
    10 => 'GPS-Based Classroom Verification',
    11 => 'Three-Strike Classroom Monitoring',
    12 => 'Classroom Booking Management',
    13 => 'Mentor & Mentee Management',
    14 => 'Study Notes & Old Question Papers',
    15 => 'Staff Dashboard Preview',
    16 => 'HOD Administration Dashboard',
    17 => 'System Architecture',
    18 => 'Security & Reliability',
    19 => 'Benefits of EduSync',
    20 => 'Future Enhancements',
    21 => 'Thank You & Get Started',
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($pageTitle) ?></title>
    <link rel="preconnect" href="https://cdn.jsdelivr.net" crossorigin>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" media="print" onload="this.media='all'">
    <noscript><link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css"></noscript>
    <style>
        :root {
            --bg-primary: #F1F5F9;
            --bg-secondary: #FFFFFF;
            --bg-card: #FFFFFF;
            --bg-glass: #FFFFFF;
            --border-glass: #CBD5E1;
            --white: #0F172A;
            --gold: #B45309;
            --gold-soft: rgba(245, 158, 11, 0.14);
            --teal: #0F766E;
            --teal-soft: rgba(13, 148, 136, 0.12);
            --danger: #DC2626;
            --danger-soft: rgba(220, 38, 38, 0.1);
            --text-secondary: #475569;
            --light-bg: #F8FAFC;
            --shadow-stage: 0 20px 50px rgba(15, 23, 42, 0.10);
            --radius-lg: 20px;
            --radius-md: 14px;
            --radius-sm: 10px;
            --transition: 0.22s cubic-bezier(0.22, 1, 0.36, 1);
        }

        *, *::before, *::after { box-sizing: border-box; }

        html, body {
            margin: 0;
            padding: 0;
            width: 100%;
            height: 100%;
            background: radial-gradient(circle at 18% 15%, #E0E7FF 0%, #F1F5F9 55%, #E2E8F0 100%);
            color: var(--white);
            font-family: 'Segoe UI', system-ui, -apple-system, BlinkMacSystemFont, Roboto, sans-serif;
            overflow: hidden;
            -webkit-font-smoothing: antialiased;
        }

        .deck-shell {
            display: flex;
            flex-direction: column;
            width: 100vw;
            height: 100vh;
            height: 100dvh;
            position: relative;
        }

        /* Lightweight static background (no continuous GPU blur animation) */

        /* Top Presentation Header */
        .pres-header {
            position: relative;
            z-index: 20;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            padding: 10px 22px;
            background: rgba(255, 255, 255, 0.96);
            border-bottom: 1px solid var(--border-glass);
            flex-shrink: 0;
        }
        .brand-wrap {
            display: flex;
            align-items: center;
            gap: 10px;
            text-decoration: none;
            color: var(--white);
        }
        .brand-logo {
            width: 36px; height: 36px;
            border-radius: 10px;
            background: linear-gradient(135deg, #0D9488, #4F46E5);
            display: grid; place-items: center;
            color: #FFFFFF;
            font-size: 1.15rem;
            box-shadow: 0 4px 14px rgba(13, 148, 136, 0.28);
            flex-shrink: 0;
        }
        .brand-text strong { font-size: 1.08rem; letter-spacing: 0.01em; display: block; line-height: 1.1; }
        .brand-text span { font-size: 0.72rem; color: var(--text-secondary); display: block; }

        .header-actions {
            display: flex;
            align-items: center;
            gap: 8px;
            flex-wrap: wrap;
        }

        .btn-pres {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 7px 14px;
            border-radius: 9px;
            font-size: 0.84rem;
            font-weight: 600;
            text-decoration: none;
            cursor: pointer;
            border: 1px solid transparent;
            transition: all 0.2s ease;
            white-space: nowrap;
            font-family: inherit;
        }
        .btn-pres:focus-visible { outline: 2px solid var(--gold); outline-offset: 2px; }
        .btn-ghost {
            background: #FFFFFF;
            color: #0F172A;
            border-color: #CBD5E1;
        }
        .btn-ghost:hover { background: #F1F5F9; border-color: #94A3B8; }
        .btn-gold {
            background: linear-gradient(135deg, #F59E0B, #D97706);
            color: #FFFFFF;
            font-weight: 700;
        }
        .btn-gold:hover { filter: brightness(1.06); transform: translateY(-1px); }
        .btn-teal {
            background: linear-gradient(135deg, #0D9488, #0F766E);
            color: #FFFFFF;
            font-weight: 700;
        }
        .btn-teal:hover { filter: brightness(1.08); transform: translateY(-1px); }

        .deck-shell.is-fullscreen .hide-in-fs { display: none; }

        /* Animated Progress Bar */
        .progress-track {
            position: relative;
            z-index: 20;
            width: 100%;
            height: 4px;
            background: #E2E8F0;
            flex-shrink: 0;
        }
        .progress-fill {
            height: 100%;
            width: 4.76%;
            background: linear-gradient(90deg, #0D9488, #4F46E5, #D97706);
            transition: width 0.4s cubic-bezier(0.22, 1, 0.36, 1);
        }

        /* 16:9 Stage Viewport */
        .stage-viewport {
            position: relative;
            z-index: 10;
            flex: 1 1 auto;
            min-height: 0;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 14px 20px;
            overflow: hidden;
        }
        .slide-stage {
            position: relative;
            width: 100%;
            max-width: 1220px;
            height: 100%;
            max-height: 686px;
            background: #FFFFFF;
            border: 1px solid var(--border-glass);
            border-radius: var(--radius-lg);
            box-shadow: var(--shadow-stage);
            overflow: hidden;
        }

        .slide {
            position: absolute;
            inset: 0;
            padding: 28px 36px;
            display: flex;
            flex-direction: column;
            justify-content: center;
            opacity: 0;
            visibility: hidden;
            transform: translateX(28px) scale(0.99);
            transition: opacity var(--transition), transform var(--transition), visibility 0s linear 0.22s;
            contain: layout style paint;
            overflow-y: auto;
            scrollbar-width: thin;
            scrollbar-color: rgba(15,23,42,0.2) transparent;
        }
        .slide.active {
            opacity: 1;
            visibility: visible;
            transform: translateX(0) scale(1);
            transition: opacity var(--transition), transform var(--transition), visibility 0s;
            will-change: transform, opacity;
            z-index: 2;
        }
        .slide.exit-left {
            opacity: 0;
            transform: translateX(-28px) scale(0.99);
            will-change: transform, opacity;
        }

        /* =========================================================
           GPU-ACCELERATED POWERPOINT ENTRANCE ANIMATIONS
           ========================================================= */
        @keyframes slideFadeUp {
            from { opacity: 0; transform: translate3d(0, 14px, 0); }
            to   { opacity: 1; transform: translate3d(0, 0, 0); }
        }
        @keyframes slideFadeDown {
            from { opacity: 0; transform: translate3d(0, -10px, 0); }
            to   { opacity: 1; transform: translate3d(0, 0, 0); }
        }
        @keyframes slidePopIn {
            from { opacity: 0; transform: translate3d(0, 16px, 0) scale(0.97); }
            to   { opacity: 1; transform: translate3d(0, 0, 0) scale(1); }
        }
        @keyframes livePulse {
            0%, 100% { transform: scale(1); opacity: 1; }
            50%      { transform: scale(1.04); opacity: 0.85; }
        }

        .slide.active .slide-kicker {
            animation: slideFadeDown 0.32s cubic-bezier(0.22, 1, 0.36, 1) both;
        }
        .slide.active .slide-title,
        .slide.active .hero-title {
            animation: slideFadeUp 0.36s cubic-bezier(0.22, 1, 0.36, 1) 0.05s both;
        }
        .slide.active .slide-subtitle,
        .slide.active .hero-tagline {
            animation: slideFadeUp 0.36s cubic-bezier(0.22, 1, 0.36, 1) 0.1s both;
        }
        .slide.active .glass-card,
        .slide.active .edu-window,
        .slide.active .flow-step {
            animation: slidePopIn 0.38s cubic-bezier(0.22, 1, 0.36, 1) both;
        }
        .slide.active .glass-card:nth-child(1),
        .slide.active .flow-step:nth-child(1) { animation-delay: 0.12s; }
        .slide.active .glass-card:nth-child(2),
        .slide.active .edu-window,
        .slide.active .flow-step:nth-child(3) { animation-delay: 0.18s; }
        .slide.active .glass-card:nth-child(3),
        .slide.active .flow-step:nth-child(5) { animation-delay: 0.24s; }
        .slide.active .glass-card:nth-child(4),
        .slide.active .flow-step:nth-child(7) { animation-delay: 0.30s; }
        .slide.active .flow-arrow {
            animation: slideFadeUp 0.3s ease 0.2s both;
        }
        .slide.active .edu-live-banner .edu-pin-box {
            animation: livePulse 2.4s ease-in-out infinite;
        }

        .flow-step, .edu-mod-card {
            transition: transform 0.2s ease, box-shadow 0.2s ease;
        }
        .flow-step:hover, .edu-mod-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 18px rgba(15, 23, 42, 0.08);
        }

        @media (prefers-reduced-motion: reduce) {
            .slide, .slide.active *, .progress-fill, .nav-dot {
                animation: none !important;
                transition: none !important;
            }
        }

        /* Slide Typography & Helpers */
        .slide-kicker {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            font-size: 0.76rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.1em;
            color: var(--gold);
            background: var(--gold-soft);
            border: 1px solid rgba(212, 175, 55, 0.3);
            padding: 4px 12px;
            border-radius: 999px;
            margin-bottom: 10px;
            width: fit-content;
        }
        .slide-title {
            font-size: clamp(1.45rem, 2.5vw, 2.25rem);
            font-weight: 800;
            color: var(--white);
            margin: 0 0 8px;
            line-height: 1.18;
        }
        .slide-subtitle {
            font-size: clamp(0.9rem, 1.2vw, 1.04rem);
            color: var(--text-secondary);
            margin: 0 0 18px;
            max-width: 78ch;
            line-height: 1.5;
        }

        .grid-2 { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 16px; }
        .grid-3 { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 14px; }
        .grid-4 { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 12px; }

        .glass-card {
            background: var(--bg-glass);
            border: 1px solid var(--border-glass);
            border-radius: var(--radius-md);
            padding: 16px 18px;
            transition: transform 0.22s ease, border-color 0.22s ease;
        }
        .glass-card:hover {
            transform: translateY(-2px);
            border-color: rgba(20, 184, 166, 0.45);
        }
        .glass-card h4, .glass-card h5 {
            margin: 0 0 8px;
            color: var(--white);
            font-size: 1rem;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .glass-card p, .glass-card li {
            color: var(--text-secondary);
            font-size: 0.85rem;
            line-height: 1.48;
            margin: 0;
        }
        .clean-list {
            list-style: none;
            padding: 0;
            margin: 0;
            display: flex;
            flex-direction: column;
            gap: 6px;
        }
        .clean-list li {
            display: flex;
            align-items: flex-start;
            gap: 8px;
            font-size: 0.84rem;
            color: var(--text-secondary);
        }
        .clean-list li i { margin-top: 2px; flex-shrink: 0; }

        .icon-badge {
            width: 38px; height: 38px;
            border-radius: 10px;
            display: inline-grid;
            place-items: center;
            font-size: 1.15rem;
            flex-shrink: 0;
        }
        .ic-teal { background: var(--teal-soft); color: var(--teal); border: 1px solid rgba(20,184,166,0.3); }
        .ic-gold { background: var(--gold-soft); color: var(--gold); border: 1px solid rgba(212,175,55,0.3); }
        .ic-red  { background: var(--danger-soft); color: #f87171; border: 1px solid rgba(239,68,68,0.3); }

        .flow-row {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 8px;
        }
        .flow-step {
            flex: 1 1 130px;
            background: rgba(255,255,255,0.05);
            border: 1px solid var(--border-glass);
            border-radius: var(--radius-sm);
            padding: 10px 12px;
            text-align: center;
        }
        .flow-step strong { display: block; font-size: 0.82rem; color: var(--white); margin-top: 4px; }
        .flow-step span { font-size: 0.74rem; color: var(--text-secondary); }
        .flow-arrow { color: var(--gold); font-size: 1.1rem; flex-shrink: 0; }

        .pill-tag {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 4px 10px;
            border-radius: 999px;
            font-size: 0.76rem;
            font-weight: 600;
            background: rgba(255,255,255,0.08);
            border: 1px solid var(--border-glass);
            color: var(--white);
        }
        .pill-teal { background: var(--teal-soft); border-color: rgba(20,184,166,0.35); color: #5eead4; }
        .pill-gold { background: var(--gold-soft); border-color: rgba(212,175,55,0.35); color: #fde047; }
        .pill-red  { background: var(--danger-soft); border-color: rgba(239,68,68,0.35); color: #fca5a5; }

        /* Mockup Shell for Slides 7, 9, 15, 16 */
        .ui-mockup {
            background: #0d1527;
            border: 1px solid rgba(255,255,255,0.16);
            border-radius: var(--radius-md);
            overflow: hidden;
        }
        .ui-mockup-bar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 8px 14px;
            background: rgba(255,255,255,0.05);
            border-bottom: 1px solid var(--border-glass);
            font-size: 0.76rem;
            color: var(--text-secondary);
        }
        .ui-dots { display: flex; gap: 5px; }
        .ui-dots i { width: 9px; height: 9px; border-radius: 50%; display: inline-block; }

        /* Hero Specific */
        .hero-grid {
            display: grid;
            grid-template-columns: 1.25fr 0.9fr;
            gap: 28px;
            align-items: center;
        }
        .hero-title {
            font-size: clamp(2.2rem, 4.2vw, 3.6rem);
            font-weight: 900;
            margin: 0 0 8px;
            background: linear-gradient(120deg, #0F172A 0%, #4F46E5 55%, #0D9488 100%);
            -webkit-background-clip: text;
            background-clip: text;
            color: transparent;
            line-height: 1.05;
        }
        .hero-tagline {
            font-style: italic;
            color: var(--gold);
            font-size: 1rem;
            font-weight: 600;
            margin: 12px 0 20px;
        }

        /* Bottom Navigation Bar */
        .pres-footer {
            position: relative;
            z-index: 20;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            padding: 10px 22px;
            background: rgba(255, 255, 255, 0.97);
            border-top: 1px solid var(--border-glass);
            flex-shrink: 0;
        }
        .nav-controls { display: flex; align-items: center; gap: 8px; }
        .slide-counter {
            font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
            font-size: 0.88rem;
            font-weight: 700;
            color: var(--gold);
            padding: 5px 11px;
            background: var(--gold-soft);
            border-radius: 8px;
            border: 1px solid rgba(212, 175, 55, 0.25);
        }
        .dots-wrap {
            display: flex;
            align-items: center;
            gap: 5px;
            flex-wrap: wrap;
            justify-content: center;
            max-width: 520px;
        }
        .nav-dot {
            width: 9px; height: 9px;
            border-radius: 50%;
            border: none;
            padding: 0;
            background: #CBD5E1;
            cursor: pointer;
            transition: all 0.2s ease;
        }
        .nav-dot:hover { background: #64748B; transform: scale(1.2); }
        .nav-dot.active {
            width: 22px;
            border-radius: 999px;
            background: linear-gradient(90deg, #0D9488, #4F46E5);
        }

        /* Slide Overview Overlay */
        .overview-modal {
            position: fixed;
            inset: 0;
            z-index: 50;
            background: rgba(241, 245, 249, 0.98);
            display: none;
            flex-direction: column;
            padding: 24px;
        }
        .overview-modal.open { display: flex; }
        .overview-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            max-width: 1200px;
            width: 100%;
            margin: 0 auto 16px;
        }
        .overview-grid {
            max-width: 1200px;
            width: 100%;
            margin: 0 auto;
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(220px, 1fr));
            gap: 12px;
            overflow-y: auto;
            padding-bottom: 20px;
        }
        .overview-item {
            text-align: left;
            background: var(--bg-secondary);
            border: 1px solid var(--border-glass);
            border-radius: var(--radius-sm);
            padding: 14px;
            color: var(--white);
            cursor: pointer;
            transition: all 0.2s ease;
            font-family: inherit;
        }
        .overview-item:hover, .overview-item.active {
            border-color: var(--teal);
            background: rgba(20, 184, 166, 0.14);
            transform: translateY(-2px);
        }
        .overview-item small {
            display: block;
            color: var(--gold);
            font-family: ui-monospace, monospace;
            font-weight: 700;
            margin-bottom: 4px;
        }

        /* =========================================================
           COLLEGE PRESENTATION ALTERNATING DARK & LIGHT SLIDE THEMES
           ========================================================= */
        .slide::before {
            content: '';
            position: absolute;
            top: 0; left: 0; right: 0;
            height: 5px;
            background: linear-gradient(90deg, var(--teal), var(--gold));
            z-index: 3;
        }

        /* Light College Themes (All Slides in Light Mode with Varied Color Accents) */
        .slide.theme-navy {
            background: radial-gradient(circle at 86% 14%, rgba(79, 70, 229, 0.12) 0%, transparent 45%),
                        radial-gradient(circle at 10% 85%, rgba(13, 148, 136, 0.10) 0%, transparent 42%),
                        linear-gradient(145deg, #FFFFFF 0%, #EEF2FF 100%);
        }
        .slide.theme-navy::before { background: linear-gradient(90deg, #4F46E5, #0D9488, #D97706); }

        .slide.theme-indigo {
            background: radial-gradient(circle at 88% 18%, rgba(99, 102, 241, 0.13) 0%, transparent 45%),
                        radial-gradient(circle at 12% 82%, rgba(245, 158, 11, 0.10) 0%, transparent 42%),
                        linear-gradient(145deg, #F5F3FF 0%, #EEF2FF 55%, #FFFFFF 100%);
        }
        .slide.theme-indigo::before { background: linear-gradient(90deg, #6366F1, #0284C7, #D97706); }

        .slide.theme-emerald {
            background: radial-gradient(circle at 85% 20%, rgba(16, 185, 129, 0.14) 0%, transparent 45%),
                        radial-gradient(circle at 14% 84%, rgba(245, 158, 11, 0.10) 0%, transparent 42%),
                        linear-gradient(145deg, #ECFDF5 0%, #F0FDF4 60%, #FFFFFF 100%);
        }
        .slide.theme-emerald::before { background: linear-gradient(90deg, #059669, #0D9488, #D97706); }

        .slide.theme-navy .glass-card,
        .slide.theme-indigo .glass-card,
        .slide.theme-emerald .glass-card {
            background: rgba(255, 255, 255, 0.94);
            border-color: #CBD5E1;
            box-shadow: 0 8px 22px rgba(15, 23, 42, 0.06);
        }
        .slide.theme-navy .flow-step,
        .slide.theme-indigo .flow-step,
        .slide.theme-emerald .flow-step {
            background: #FFFFFF;
            border-color: #CBD5E1;
            box-shadow: 0 4px 12px rgba(15, 23, 42, 0.05);
        }
        .slide.theme-navy .pill-tag,
        .slide.theme-indigo .pill-tag,
        .slide.theme-emerald .pill-tag {
            background: #E2E8F0;
            color: #0F172A;
            border-color: #CBD5E1;
        }
        .slide.theme-navy .pill-teal,
        .slide.theme-indigo .pill-teal,
        .slide.theme-emerald .pill-teal {
            background: #CCFBF1;
            color: #0F766E;
            border-color: #5EEAD4;
        }
        .slide.theme-navy .pill-gold,
        .slide.theme-indigo .pill-gold,
        .slide.theme-emerald .pill-gold {
            background: #FEF3C7;
            color: #B45309;
            border-color: #FCD34D;
        }
        .slide.theme-navy .pill-red,
        .slide.theme-indigo .pill-red,
        .slide.theme-emerald .pill-red {
            background: #FEE2E2;
            color: #B91C1C;
            border-color: #FCA5A5;
        }
        .slide.theme-navy .slide-kicker,
        .slide.theme-indigo .slide-kicker,
        .slide.theme-emerald .slide-kicker {
            background: #EEF2FF;
            color: #4338CA;
            border-color: #C7D2FE;
        }
        .slide.theme-navy .ic-red,
        .slide.theme-indigo .ic-red,
        .slide.theme-emerald .ic-red {
            color: #DC2626;
        }

        /* Light College Themes */
        .slide.theme-light,
        .slide.theme-sky,
        .slide.theme-mint {
            --white: #0F172A;
            --text-secondary: #475569;
            --bg-glass: #FFFFFF;
            --border-glass: #CBD5E1;
            --gold: #B45309;
            --gold-soft: rgba(245, 158, 11, 0.14);
            --teal: #0F766E;
            --teal-soft: rgba(13, 148, 136, 0.12);
            --danger: #DC2626;
            --danger-soft: rgba(220, 38, 38, 0.1);
            color: #0F172A;
            scrollbar-color: rgba(15, 23, 42, 0.22) transparent;
        }
        .slide.theme-light {
            background: radial-gradient(circle at 90% 10%, rgba(99, 102, 241, 0.08) 0%, transparent 45%),
                        linear-gradient(145deg, #FFFFFF 0%, #F1F5F9 100%);
        }
        .slide.theme-light::before { background: linear-gradient(90deg, #4F46E5, #0D9488, #D97706); }

        .slide.theme-sky {
            background: radial-gradient(circle at 88% 14%, rgba(14, 165, 233, 0.14) 0%, transparent 45%),
                        linear-gradient(145deg, #F0F9FF 0%, #E0F2FE 100%);
        }
        .slide.theme-sky::before { background: linear-gradient(90deg, #0284C7, #4F46E5); }

        .slide.theme-mint {
            background: radial-gradient(circle at 86% 16%, rgba(16, 185, 129, 0.12) 0%, transparent 45%),
                        linear-gradient(145deg, #F0FDF4 0%, #ECFDF5 60%, #FFFFFF 100%);
        }
        .slide.theme-mint::before { background: linear-gradient(90deg, #059669, #0284C7); }

        .slide.theme-light .glass-card,
        .slide.theme-sky .glass-card,
        .slide.theme-mint .glass-card {
            background: rgba(255, 255, 255, 0.94);
            border-color: #CBD5E1;
            box-shadow: 0 8px 22px rgba(15, 23, 42, 0.06);
        }
        .slide.theme-light .flow-step,
        .slide.theme-sky .flow-step,
        .slide.theme-mint .flow-step {
            background: #FFFFFF;
            border-color: #CBD5E1;
            box-shadow: 0 4px 12px rgba(15, 23, 42, 0.05);
        }
        .slide.theme-light .pill-tag,
        .slide.theme-sky .pill-tag,
        .slide.theme-mint .pill-tag {
            background: #E2E8F0;
            color: #0F172A;
            border-color: #CBD5E1;
        }
        .slide.theme-light .pill-teal,
        .slide.theme-sky .pill-teal,
        .slide.theme-mint .pill-teal {
            background: #CCFBF1;
            color: #0F766E;
            border-color: #5EEAD4;
        }
        .slide.theme-light .pill-gold,
        .slide.theme-sky .pill-gold,
        .slide.theme-mint .pill-gold {
            background: #FEF3C7;
            color: #B45309;
            border-color: #FCD34D;
        }
        .slide.theme-light .pill-red,
        .slide.theme-sky .pill-red,
        .slide.theme-mint .pill-red {
            background: #FEE2E2;
            color: #B91C1C;
            border-color: #FCA5A5;
        }
        .slide.theme-light .slide-kicker,
        .slide.theme-sky .slide-kicker,
        .slide.theme-mint .slide-kicker {
            background: #EEF2FF;
            color: #4338CA;
            border-color: #C7D2FE;
        }
        .slide.theme-light .ic-red,
        .slide.theme-sky .ic-red,
        .slide.theme-mint .ic-red {
            color: #DC2626;
        }

        /* =========================================================
           REALISTIC EDUSYNC WEBSITE UI FRAMES
           ========================================================= */
        .edu-window {
            background: #F8FAFC;
            border: 1px solid rgba(148, 163, 184, 0.35);
            border-radius: 14px;
            overflow: hidden;
            box-shadow: 0 18px 40px rgba(2, 6, 23, 0.28);
            color: #0F172A;
            text-align: left;
        }
        .edu-win-chrome {
            background: #0F172A;
            color: #E2E8F0;
            padding: 7px 14px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            font-size: 0.72rem;
            border-bottom: 1px solid rgba(255,255,255,0.1);
        }
        .edu-url {
            background: rgba(255,255,255,0.08);
            padding: 2px 10px;
            border-radius: 999px;
            font-family: ui-monospace, monospace;
            font-size: 0.68rem;
            color: #94A3B8;
        }
        .edu-portal-grid {
            display: grid;
            grid-template-columns: 165px 1fr;
            min-height: 255px;
        }
        .edu-sidebar {
            background: #0B1020;
            color: #CBD5E1;
            padding: 12px 10px;
            display: flex;
            flex-direction: column;
            gap: 4px;
            font-size: 0.72rem;
        }
        .edu-sb-brand {
            display: flex;
            align-items: center;
            gap: 6px;
            font-weight: 800;
            color: #FFFFFF;
            padding: 4px 6px 10px;
            border-bottom: 1px solid rgba(255,255,255,0.1);
            margin-bottom: 4px;
            font-size: 0.8rem;
        }
        .edu-sb-item {
            padding: 6px 8px;
            border-radius: 7px;
            display: flex;
            align-items: center;
            gap: 7px;
            color: #94A3B8;
        }
        .edu-sb-item.active {
            background: linear-gradient(90deg, #4F46E5, #6366F1);
            color: #FFFFFF;
            font-weight: 600;
        }
        .edu-main {
            padding: 12px 14px;
            background: #F1F5F9;
        }
        .edu-kpi-row {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 8px;
            margin-bottom: 10px;
        }
        .edu-kpi {
            background: #FFFFFF;
            border: 1px solid #E2E8F0;
            border-radius: 9px;
            padding: 8px 10px;
        }
        .edu-kpi small { display: block; font-size: 0.65rem; color: #64748B; font-weight: 600; }
        .edu-kpi strong { font-size: 0.96rem; color: #0F172A; }
        .edu-mod-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 8px;
        }
        .edu-mod-card {
            background: #FFFFFF;
            border: 1px solid #E2E8F0;
            border-radius: 9px;
            padding: 9px 11px;
        }
        .edu-mod-card h6 {
            margin: 0 0 3px;
            font-size: 0.76rem;
            color: #0F172A;
            display: flex;
            align-items: center;
            gap: 6px;
        }
        .edu-mod-card p {
            margin: 0;
            font-size: 0.69rem;
            color: #475569;
            line-height: 1.35;
        }
        /* Live Classroom Console Frame */
        .edu-live-banner {
            background: linear-gradient(90deg, #0B1020, #1E1B4B);
            color: #FFFFFF;
            padding: 10px 14px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            flex-wrap: wrap;
        }
        .edu-pin-box {
            background: rgba(255,255,255,0.08);
            border: 1px solid rgba(255,255,255,0.18);
            border-radius: 8px;
            padding: 4px 10px;
            text-align: center;
        }
        .edu-pin-box small { display: block; font-size: 0.56rem; color: #94A3B8; letter-spacing: 0.08em; }
        .edu-pin-box strong { font-size: 0.95rem; color: #FACC15; font-family: ui-monospace, monospace; letter-spacing: 2px; }
        .edu-mini-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 0.68rem;
            background: #FFFFFF;
            border-radius: 8px;
            overflow: hidden;
        }
        .edu-mini-table th {
            background: #F8FAFC;
            color: #475569;
            font-weight: 700;
            text-align: left;
            padding: 6px 8px;
            border-bottom: 1px solid #E2E8F0;
        }
        .edu-mini-table td {
            padding: 6px 8px;
            border-bottom: 1px solid #F1F5F9;
            color: #0F172A;
        }

        /* Responsive Breakpoints (Tablet & Mobile) */
        @media (max-width: 992px) {
            .hero-grid, .grid-4 { grid-template-columns: repeat(2, minmax(0, 1fr)); }
            .grid-3 { grid-template-columns: repeat(2, minmax(0, 1fr)); }
            .edu-portal-grid { grid-template-columns: 1fr; }
            .edu-sidebar { display: none; }
            .edu-kpi-row { grid-template-columns: repeat(2, minmax(0, 1fr)); }
            .slide { padding: 20px 22px; justify-content: flex-start; }
            .dots-wrap { display: none; }
        }
        @media (max-width: 640px) {
            .pres-header { padding: 8px 12px; }
            .brand-text span { display: none; }
            .btn-pres .btn-label { display: none; }
            .btn-pres.keep-label .btn-label { display: inline; }
            .stage-viewport { padding: 8px; }
            .slide { padding: 16px; }
            .hero-grid, .grid-2, .grid-3, .grid-4 { grid-template-columns: 1fr; }
            .flow-arrow { transform: rotate(90deg); align-self: center; }
            .flow-row { flex-direction: column; align-items: stretch; }
            .pres-footer { padding: 8px 12px; }
        }

        @media (prefers-reduced-motion: reduce) {
            *, *::before, *::after {
                animation-duration: 0.01ms !important;
                animation-iteration-count: 1 !important;
                transition-duration: 0.01ms !important;
            }
        }
    </style>
</head>
<body>
<div class="deck-shell" id="deckShell">
    <!-- Header -->
    <header class="pres-header">
        <a href="<?= APP_BASE_PATH ?>/" class="brand-wrap" aria-label="EduSync Home">
            <div class="brand-logo"><i class="bi bi-mortarboard-fill"></i></div>
            <div class="brand-text">
                <strong>EduSync</strong>
                <span>Academic Management Presentation</span>
            </div>
        </a>

        <div class="header-actions">
            <button type="button" class="btn-pres btn-ghost" id="btnOverview" onclick="toggleOverview(true)" aria-label="Open Slide Overview">
                <i class="bi bi-grid-3x3-gap-fill"></i><span class="btn-label">Slides</span>
            </button>
            <button type="button" class="btn-pres btn-ghost" id="btnFullscreen" onclick="toggleFullscreen()" aria-label="Toggle Fullscreen">
                <i class="bi bi-arrows-fullscreen" id="fsIcon"></i><span class="btn-label" id="fsLabel">Fullscreen</span>
            </button>
            <a href="<?= APP_BASE_PATH ?>/login.php" class="btn-pres btn-ghost keep-label hide-in-fs">
                <i class="bi bi-box-arrow-in-right"></i><span class="btn-label">Login</span>
            </a>
            <a href="<?= APP_BASE_PATH ?>/register.php" class="btn-pres btn-gold keep-label hide-in-fs">
                <i class="bi bi-person-plus-fill"></i><span class="btn-label">Register</span>
            </a>
        </div>
    </header>

    <!-- Progress Bar -->
    <div class="progress-track" role="progressbar" aria-valuemin="1" aria-valuemax="21" aria-valuenow="1" id="progressTrack">
        <div class="progress-fill" id="progressFill"></div>
    </div>

    <!-- Main 16:9 Presentation Stage -->
    <main class="stage-viewport" id="stageViewport">
        <div class="slide-stage" id="slideStage" aria-live="polite">

            <!-- SLIDE 01: Welcome / Hero -->
            <section class="slide active theme-navy" data-slide="1">
                <div class="hero-grid">
                    <div>
                        <span class="slide-kicker"><i class="bi bi-stars"></i> Slide 01 &bull; Welcome</span>
                        <h1 class="hero-title">EduSync</h1>
                        <h2 style="margin:0 0 10px; font-size:1.3rem; color:var(--white); font-weight:700;">Integrated Smart Academic Management System</h2>
                        <p class="slide-subtitle" style="margin-bottom:8px;">
                            A centralized digital platform connecting students, faculty, and academic administrators through academic management, secure attendance, collaborative classrooms, and organized learning resources.
                        </p>
                        <div class="hero-tagline">&ldquo;Connecting Learning, Simplifying Academics.&rdquo;</div>
                        <div style="display:flex; flex-wrap:wrap; gap:10px;">
                            <button type="button" class="btn-pres btn-teal keep-label" onclick="startPresentation()">
                                <i class="bi bi-play-circle-fill"></i><span class="btn-label">Start Presentation</span>
                            </button>
                            <button type="button" class="btn-pres btn-ghost keep-label" onclick="goToSlide(1)">
                                <i class="bi bi-compass-fill"></i><span class="btn-label">Explore Platform</span>
                            </button>
                            <a href="<?= APP_BASE_PATH ?>/login.php" class="btn-pres btn-ghost keep-label">
                                <i class="bi bi-box-arrow-in-right"></i><span class="btn-label">Login</span>
                            </a>
                            <a href="<?= APP_BASE_PATH ?>/register.php" class="btn-pres btn-gold keep-label">
                                <i class="bi bi-person-plus-fill"></i><span class="btn-label">Register</span>
                            </a>
                        </div>
                    </div>
                    <div class="edu-window" style="box-shadow:0 22px 48px rgba(0,0,0,0.45);">
                        <div class="edu-win-chrome">
                            <div class="ui-dots"><i style="background:#ef4444;"></i><i style="background:#f59e0b;"></i><i style="background:#10b981;"></i></div>
                            <span class="edu-url">localhost/student/dashboard.php</span>
                            <span style="color:#5EEAD4; font-weight:700;"><i class="bi bi-broadcast"></i> LIVE</span>
                        </div>
                        <div class="edu-live-banner" style="padding:12px 14px;">
                            <div>
                                <div style="display:flex; gap:6px; align-items:center; margin-bottom:4px;">
                                    <span style="background:#10B981; color:#fff; font-size:0.62rem; font-weight:700; padding:2px 7px; border-radius:999px;">● Live Broadcasting</span>
                                    <span style="background:rgba(255,255,255,0.12); font-size:0.62rem; padding:2px 7px; border-radius:999px;">CS504 • CSE-A</span>
                                </div>
                                <div style="font-weight:800; font-size:0.95rem;">Text to Speech Report</div>
                                <div style="font-size:0.68rem; color:#CBD5E1;">Registered Room: CS-LAB1 • GPS 50m</div>
                            </div>
                            <div class="edu-pin-box">
                                <small>JOIN PIN</small>
                                <strong>543350</strong>
                            </div>
                        </div>
                        <div style="padding:12px 14px; background:#F8FAFC;">
                            <div style="display:grid; grid-template-columns:repeat(3,1fr); gap:8px; margin-bottom:10px;">
                                <div class="edu-kpi"><small>Student Portal</small><strong style="color:#4F46E5;">92% Att.</strong></div>
                                <div class="edu-kpi"><small>GPS Status</small><strong style="color:#059669;">Verified</strong></div>
                                <div class="edu-kpi"><small>Violations</small><strong style="color:#0F172A;">0 / 3</strong></div>
                            </div>
                            <div style="display:flex; justify-content:center; gap:6px; flex-wrap:wrap;">
                                <span style="background:#EEF2FF; color:#4338CA; border:1px solid #C7D2FE; padding:3px 9px; border-radius:999px; font-size:0.68rem; font-weight:700;">Student</span>
                                <span style="background:#CCFBF1; color:#0F766E; border:1px solid #5EEAD4; padding:3px 9px; border-radius:999px; font-size:0.68rem; font-weight:700;">Staff</span>
                                <span style="background:#FEF3C7; color:#B45309; border:1px solid #FCD34D; padding:3px 9px; border-radius:999px; font-size:0.68rem; font-weight:700;">HOD</span>
                                <span style="background:#E2E8F0; color:#0F172A; padding:3px 9px; border-radius:999px; font-size:0.68rem; font-weight:700;">21 Slides</span>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            <!-- SLIDE 02: About EduSync -->
            <section class="slide theme-light" data-slide="2">
                <span class="slide-kicker"><i class="bi bi-info-circle-fill"></i> Slide 02 &bull; About EduSync</span>
                <h2 class="slide-title">Unified Academic Operations for Campuses</h2>
                <p class="slide-subtitle">
                    EduSync was developed to replace fragmented paper registers, scattered study files, and manual attendance with one secure, role-governed academic portal connecting Students, Staff, and HODs.
                </p>
                <div class="grid-3">
                    <div class="glass-card">
                        <div class="icon-badge ic-teal" style="margin-bottom:10px;"><i class="bi bi-mortarboard-fill"></i></div>
                        <h4>Student</h4>
                        <p>Tracks real-time attendance, joins approved live classrooms via 6-digit PIN, views mentor guidance, and downloads approved study notes &amp; question papers.</p>
                    </div>
                    <div class="glass-card">
                        <div class="icon-badge ic-gold" style="margin-bottom:10px;"><i class="bi bi-person-workspace"></i></div>
                        <h4>Staff / Faculty</h4>
                        <p>Conducts GPS/QR/PIN attendance, launches interactive live classes, approves student entry/re-entry, manages bookings, mentors students, and shares course materials.</p>
                    </div>
                    <div class="glass-card">
                        <div class="icon-badge ic-teal" style="margin-bottom:10px;"><i class="bi bi-shield-check"></i></div>
                        <h4>HOD / Administrator</h4>
                        <p>Configures programs, academic years, semesters, subjects, and timetables while monitoring institution-wide attendance, classrooms, and compliance audits.</p>
                    </div>
                </div>
            </section>

            <!-- SLIDE 03: Traditional Problems -->
            <section class="slide theme-indigo" data-slide="3">
                <span class="slide-kicker"><i class="bi bi-exclamation-diamond-fill"></i> Slide 03 &bull; Problem Statement</span>
                <h2 class="slide-title">Problems in Traditional Academic Management</h2>
                <p class="slide-subtitle">Manual workflows slow down faculty, obscure attendance accuracy, and scatter academic records.</p>
                <div class="grid-2">
                    <div class="glass-card" style="border-color: rgba(239,68,68,0.35);">
                        <h5><i class="bi bi-x-circle-fill text-danger" style="color:#f87171;"></i> Traditional Challenges</h5>
                        <ul class="clean-list">
                            <li><i class="bi bi-dash-circle" style="color:#f87171;"></i><span>Manual attendance registers prone to proxy marking &amp; calculation errors</span></li>
                            <li><i class="bi bi-dash-circle" style="color:#f87171;"></i><span>Paper-based academic information &amp; delayed reporting</span></li>
                            <li><i class="bi bi-dash-circle" style="color:#f87171;"></i><span>Difficult classroom scheduling &amp; room conflict tracking</span></li>
                            <li><i class="bi bi-dash-circle" style="color:#f87171;"></i><span>Disorganized study materials &amp; limited mentor–mentee visibility</span></li>
                            <li><i class="bi bi-dash-circle" style="color:#f87171;"></i><span>Lack of centralized monitoring &amp; live classroom participation tracking</span></li>
                        </ul>
                    </div>
                    <div class="glass-card" style="border-color: rgba(20,184,166,0.4);">
                        <h5><i class="bi bi-check-circle-fill" style="color:var(--teal);"></i> EduSync Advantage</h5>
                        <ul class="clean-list">
                            <li><i class="bi bi-check2" style="color:var(--teal);"></i><span>Automated QR, PIN &amp; Haversine GPS geofenced attendance verification</span></li>
                            <li><i class="bi bi-check2" style="color:var(--teal);"></i><span>Centralized MySQL academic database with instant CSV/PDF reports</span></li>
                            <li><i class="bi bi-check2" style="color:var(--teal);"></i><span>Structured classroom booking workflow with approval tracking</span></li>
                            <li><i class="bi bi-check2" style="color:var(--teal);"></i><span>Access-controlled Study Materials, Midterm &amp; Semester question banks</span></li>
                            <li><i class="bi bi-check2" style="color:var(--teal);"></i><span>Live classroom participation logs, 3-strike monitoring &amp; HOD oversight</span></li>
                        </ul>
                    </div>
                </div>
            </section>

            <!-- SLIDE 04: EduSync Solution -->
            <section class="slide theme-sky" data-slide="4">
                <span class="slide-kicker"><i class="bi bi-layers-fill"></i> Slide 04 &bull; Platform Overview</span>
                <h2 class="slide-title">The Complete EduSync Solution</h2>
                <p class="slide-subtitle">Nine tightly integrated academic modules operating on one unified student–staff–HOD ecosystem.</p>
                <div class="grid-3">
                    <div class="glass-card"><h5><i class="bi bi-speedometer2" style="color:var(--teal);"></i> Centralized Dashboard</h5><p>Role-tailored summaries for Students, Staff, and HODs.</p></div>
                    <div class="glass-card"><h5><i class="bi bi-qr-code-scan" style="color:var(--gold);"></i> Attendance Management</h5><p>Timetable-linked QR, PIN &amp; manual registers with audit logs.</p></div>
                    <div class="glass-card"><h5><i class="bi bi-geo-alt-fill" style="color:var(--teal);"></i> GPS Classroom Verification</h5><p>Server-side Haversine validation within registered room radius.</p></div>
                    <div class="glass-card"><h5><i class="bi bi-broadcast" style="color:var(--gold);"></i> Live Classroom</h5><p>6-digit PIN entry, slide sync, polls, doubts, chat &amp; whiteboard.</p></div>
                    <div class="glass-card"><h5><i class="bi bi-calendar-check" style="color:var(--teal);"></i> Classroom Booking</h5><p>Request, conflict check, review &amp; approval workflow.</p></div>
                    <div class="glass-card"><h5><i class="bi bi-people-fill" style="color:var(--gold);"></i> Mentor &amp; Mentee</h5><p>Dedicated staff mentors supporting 5–20 assigned mentees.</p></div>
                    <div class="glass-card"><h5><i class="bi bi-journal-richtext" style="color:var(--teal);"></i> Study Materials</h5><p>Approval-gated notes, Midterm &amp; Semester question papers.</p></div>
                    <div class="glass-card"><h5><i class="bi bi-shield-exclamation" style="color:var(--gold);"></i> Academic Monitoring</h5><p>Three-strike classroom monitoring &amp; HOD department oversight.</p></div>
                    <div class="glass-card"><h5><i class="bi bi-bar-chart-fill" style="color:var(--teal);"></i> Reports &amp; Analytics</h5><p>Attendance percentages, marks registers &amp; exportable analytics.</p></div>
                </div>
            </section>

            <!-- SLIDE 05: User Roles and Permissions -->
            <section class="slide theme-emerald" data-slide="5">
                <span class="slide-kicker"><i class="bi bi-person-badge-fill"></i> Slide 05 &bull; Role-Based Access</span>
                <h2 class="slide-title">User Roles &amp; Permissions</h2>
                <p class="slide-subtitle">Strict role separation ensures every action is authorized and auditable.</p>
                <div class="grid-3">
                    <div class="glass-card">
                        <h4><span class="icon-badge ic-teal"><i class="bi bi-person-fill"></i></span> Student</h4>
                        <ul class="clean-list">
                            <li><i class="bi bi-check2" style="color:var(--teal);"></i><span>View personal dashboard &amp; timetable</span></li>
                            <li><i class="bi bi-check2" style="color:var(--teal);"></i><span>View attendance history &amp; percentages</span></li>
                            <li><i class="bi bi-check2" style="color:var(--teal);"></i><span>Join live classrooms &amp; request re-entry</span></li>
                            <li><i class="bi bi-check2" style="color:var(--teal);"></i><span>Request &amp; view approved study materials</span></li>
                            <li><i class="bi bi-check2" style="color:var(--teal);"></i><span>View assigned mentor details</span></li>
                        </ul>
                    </div>
                    <div class="glass-card">
                        <h4><span class="icon-badge ic-gold"><i class="bi bi-person-workspace"></i></span> Staff</h4>
                        <ul class="clean-list">
                            <li><i class="bi bi-check2" style="color:var(--gold);"></i><span>Create QR/PIN/GPS attendance sessions</span></li>
                            <li><i class="bi bi-check2" style="color:var(--gold);"></i><span>Start live classrooms &amp; approve entry/re-entry</span></li>
                            <li><i class="bi bi-check2" style="color:var(--gold);"></i><span>Manage classroom bookings &amp; mentor mentees</span></li>
                            <li><i class="bi bi-check2" style="color:var(--gold);"></i><span>Upload &amp; approve study material requests</span></li>
                            <li><i class="bi bi-check2" style="color:var(--gold);"></i><span>Monitor student participation &amp; violations</span></li>
                        </ul>
                    </div>
                    <div class="glass-card">
                        <h4><span class="icon-badge ic-teal"><i class="bi bi-building-gear"></i></span> HOD / Admin</h4>
                        <ul class="clean-list">
                            <li><i class="bi bi-check2" style="color:var(--teal);"></i><span>Configure programs, years, semesters &amp; subjects</span></li>
                            <li><i class="bi bi-check2" style="color:var(--teal);"></i><span>Monitor students, staff &amp; department attendance</span></li>
                            <li><i class="bi bi-check2" style="color:var(--teal);"></i><span>Monitor bookings &amp; live classrooms</span></li>
                            <li><i class="bi bi-check2" style="color:var(--teal);"></i><span>Monitor mentor assignments &amp; materials</span></li>
                            <li><i class="bi bi-check2" style="color:var(--teal);"></i><span>View institution-wide reports &amp; audit logs</span></li>
                        </ul>
                    </div>
                </div>
            </section>

            <!-- SLIDE 06: Academic Structure -->
            <section class="slide theme-light" data-slide="6">
                <span class="slide-kicker"><i class="bi bi-diagram-3-fill"></i> Slide 06 &bull; Academic Hierarchy</span>
                <h2 class="slide-title">Structured Academic Organization</h2>
                <p class="slide-subtitle">Dynamic mapping from University down to Section ensures students only see their authorized courses and classrooms.</p>
                <div class="flow-row" style="margin-bottom:16px;">
                    <div class="flow-step"><i class="bi bi-bank" style="color:var(--gold);"></i><strong>University</strong></div>
                    <i class="bi bi-arrow-right flow-arrow"></i>
                    <div class="flow-step"><i class="bi bi-building" style="color:var(--teal);"></i><strong>Department</strong></div>
                    <i class="bi bi-arrow-right flow-arrow"></i>
                    <div class="flow-step"><i class="bi bi-mortarboard" style="color:var(--gold);"></i><strong>Program</strong></div>
                    <i class="bi bi-arrow-right flow-arrow"></i>
                    <div class="flow-step"><i class="bi bi-calendar-range" style="color:var(--teal);"></i><strong>Year</strong></div>
                    <i class="bi bi-arrow-right flow-arrow"></i>
                    <div class="flow-step"><i class="bi bi-layers" style="color:var(--gold);"></i><strong>Semester</strong></div>
                    <i class="bi bi-arrow-right flow-arrow"></i>
                    <div class="flow-step"><i class="bi bi-book" style="color:var(--teal);"></i><strong>Subject</strong></div>
                    <i class="bi bi-arrow-right flow-arrow"></i>
                    <div class="flow-step"><i class="bi bi-people" style="color:var(--gold);"></i><strong>Section</strong></div>
                </div>
                <div class="grid-2">
                    <div class="glass-card">
                        <h5><i class="bi bi-award-fill" style="color:var(--gold);"></i> Supported Programs</h5>
                        <div style="display:flex; flex-wrap:wrap; gap:8px; margin-top:8px;">
                            <span class="pill-tag pill-teal">B.E. Computer Science &amp; Engineering</span>
                            <span class="pill-tag pill-teal">B.E. Data Science</span>
                            <span class="pill-tag pill-teal">B.E. AI &amp; Machine Learning</span>
                            <span class="pill-tag pill-gold">M.E.</span>
                            <span class="pill-tag pill-gold">Ph.D.</span>
                        </div>
                    </div>
                    <div class="glass-card">
                        <h5><i class="bi bi-sliders" style="color:var(--teal);"></i> Configurable Curriculum</h5>
                        <ul class="clean-list">
                            <li><i class="bi bi-check2" style="color:var(--teal);"></i><span>Undergraduate Year 1 to Year 4 &amp; Semester 1 to Semester 8</span></li>
                            <li><i class="bi bi-check2" style="color:var(--teal);"></i><span>Configurable academic years &amp; semesters for M.E. and Ph.D.</span></li>
                            <li><i class="bi bi-check2" style="color:var(--teal);"></i><span>Dynamic subjects mapped per program, year, semester &amp; section</span></li>
                        </ul>
                    </div>
                </div>
            </section>

            <!-- SLIDE 07: Student Dashboard Preview -->
            <section class="slide theme-mint" data-slide="7">
                <span class="slide-kicker"><i class="bi bi-layout-text-window-reverse"></i> Slide 07 &bull; Student Portal</span>
                <h2 class="slide-title">Student Dashboard Preview</h2>
                <p class="slide-subtitle">Illustrative preview of the EduSync Student Portal with live attendance, classroom PIN join, mentor &amp; study notes.</p>
                <div class="edu-window">
                    <div class="edu-win-chrome">
                        <div class="ui-dots"><i style="background:#ef4444;"></i><i style="background:#f59e0b;"></i><i style="background:#10b981;"></i></div>
                        <span class="edu-url">localhost/student/dashboard.php</span>
                        <span style="color:#A7F3D0; font-weight:600;">Alex Johnson &bull; REG2026001</span>
                    </div>
                    <div class="edu-portal-grid">
                        <aside class="edu-sidebar">
                            <div class="edu-sb-brand"><i class="bi bi-mortarboard-fill" style="color:#14B8A6;"></i> EduSync</div>
                            <div class="edu-sb-item active"><i class="bi bi-grid-1x2-fill"></i> Dashboard</div>
                            <div class="edu-sb-item"><i class="bi bi-qr-code-scan"></i> Mark Attendance</div>
                            <div class="edu-sb-item"><i class="bi bi-broadcast"></i> Join Live Class</div>
                            <div class="edu-sb-item"><i class="bi bi-calendar-check"></i> Room Booking</div>
                            <div class="edu-sb-item"><i class="bi bi-person-heart"></i> Mentee &amp; Mentor</div>
                            <div class="edu-sb-item"><i class="bi bi-folder2-open"></i> Study Notes</div>
                        </aside>
                        <div class="edu-main">
                            <div class="edu-kpi-row">
                                <div class="edu-kpi"><small>Overall Attendance</small><strong style="color:#059669;">92.4%</strong></div>
                                <div class="edu-kpi"><small>Active Live Class</small><strong style="color:#4F46E5;">CS504 LIVE</strong></div>
                                <div class="edu-kpi"><small>Mentor Check-ins</small><strong>4 Logged</strong></div>
                                <div class="edu-kpi"><small>Approved Notes</small><strong style="color:#B45309;">18 Files</strong></div>
                            </div>
                            <div class="edu-mod-grid">
                                <div class="edu-mod-card">
                                    <h6><i class="bi bi-check2-circle" style="color:#059669;"></i> 1. Attendance &amp; Dashboard</h6>
                                    <p>Scan period QR/PIN with GPS verification and track subject-wise attendance %.</p>
                                </div>
                                <div class="edu-mod-card">
                                    <h6><i class="bi bi-broadcast-pin" style="color:#4F46E5;"></i> 2. Classroom Booking &amp; Live Class</h6>
                                    <p>Join live classrooms with 6-digit PIN, synced PDF/PPT slides, and polls.</p>
                                </div>
                                <div class="edu-mod-card">
                                    <h6><i class="bi bi-person-heart" style="color:#0D9488;"></i> 3. Mentee &amp; Mentor</h6>
                                    <p>View assigned faculty mentor, counseling notes, and academic progress.</p>
                                </div>
                                <div class="edu-mod-card">
                                    <h6><i class="bi bi-file-earmark-pdf-fill" style="color:#D97706;"></i> 4. Study Notes &amp; Old Papers</h6>
                                    <p>Browse Midterm, Semester &amp; Study Materials; request &amp; download files.</p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            <!-- SLIDE 08: Smart Attendance Management -->
            <section class="slide theme-navy" data-slide="8">
                <span class="slide-kicker"><i class="bi bi-qr-code-scan"></i> Slide 08 &bull; Attendance Workflow</span>
                <h2 class="slide-title">Smart Attendance Management</h2>
                <p class="slide-subtitle">Multi-factor attendance verification governed by configurable session policies.</p>
                <div class="flow-row" style="margin-bottom:16px;">
                    <div class="flow-step"><i class="bi bi-plus-square" style="color:var(--gold);"></i><strong>1. Staff Creates Session</strong><span>Timetable &amp; Policy</span></div>
                    <i class="bi bi-arrow-right flow-arrow"></i>
                    <div class="flow-step"><i class="bi bi-phone" style="color:var(--teal);"></i><strong>2. Student Verifies</strong><span>GPS + QR / 4-Digit PIN</span></div>
                    <i class="bi bi-arrow-right flow-arrow"></i>
                    <div class="flow-step"><i class="bi bi-cpu" style="color:var(--gold);"></i><strong>3. PHP Backend Checks</strong><span>Radius, Token &amp; Time</span></div>
                    <i class="bi bi-arrow-right flow-arrow"></i>
                    <div class="flow-step"><i class="bi bi-database-check" style="color:var(--teal);"></i><strong>4. Record Saved</strong><span>Duplicate-Protected</span></div>
                    <i class="bi bi-arrow-right flow-arrow"></i>
                    <div class="flow-step"><i class="bi bi-eye" style="color:var(--gold);"></i><strong>5. HOD Monitors</strong><span>Live Audit &amp; Reports</span></div>
                </div>
                <div class="grid-3">
                    <div class="glass-card"><h5><i class="bi bi-clock-history" style="color:var(--teal);"></i> Time-Limited Credentials</h5><p>Dynamic rotating QR tokens and time-bound PIN codes prevent sharing outside the class window.</p></div>
                    <div class="glass-card"><h5><i class="bi bi-geo-alt" style="color:var(--gold);"></i> GPS Geofencing</h5><p>Validates student coordinates against the registered classroom coordinates and allowed radius.</p></div>
                    <div class="glass-card"><h5><i class="bi bi-sliders2" style="color:var(--teal);"></i> Policy Controlled</h5><p>Grace periods, late actions, minimum attendance %, and permitted radius follow configured HOD/staff policy.</p></div>
                </div>
            </section>

            <!-- SLIDE 09: Live Classroom -->
            <section class="slide theme-indigo" data-slide="9">
                <span class="slide-kicker"><i class="bi bi-easel2-fill"></i> Slide 09 &bull; Live Classroom</span>
                <h2 class="slide-title">Live Interactive Classroom Command Console</h2>
                <p class="slide-subtitle">Synchronized slide broadcasting, digital whiteboard, live polls, doubts, and PIN-protected student access.</p>
                <div class="grid-2" style="align-items:stretch;">
                    <div class="glass-card">
                        <h4><i class="bi bi-person-video3" style="color:var(--gold);"></i> Staff Controls</h4>
                        <ul class="clean-list">
                            <li><i class="bi bi-check2" style="color:var(--gold);"></i><span>Select Program, Year, Semester, Subject &amp; Registered Classroom</span></li>
                            <li><i class="bi bi-check2" style="color:var(--gold);"></i><span>Generate 6-digit joining PIN &amp; approve entry/re-entry requests</span></li>
                            <li><i class="bi bi-check2" style="color:var(--gold);"></i><span>Upload PPT, PPTX &amp; PDF decks per upload policy</span></li>
                            <li><i class="bi bi-check2" style="color:var(--gold);"></i><span>Control slide navigation, polls, doubts, whiteboard &amp; session end</span></li>
                        </ul>
                    </div>
                    <div class="edu-window">
                        <div class="edu-win-chrome">
                            <div class="ui-dots"><i style="background:#ef4444;"></i><i style="background:#f59e0b;"></i><i style="background:#10b981;"></i></div>
                            <span class="edu-url">localhost/faculty/live-classroom.php</span>
                            <span style="background:#DC2626; color:#fff; padding:2px 7px; border-radius:5px; font-size:0.65rem; font-weight:700;">End Session</span>
                        </div>
                        <div class="edu-live-banner">
                            <div>
                                <div style="font-size:0.64rem; color:#5EEAD4; font-weight:700;">● Live Broadcasting &bull; CS504 &bull; Sec CSE-A</div>
                                <div style="font-weight:800; font-size:0.9rem;">Text to Speech Report</div>
                            </div>
                            <div style="display:flex; gap:6px; align-items:center;">
                                <div class="edu-pin-box"><small>STUDENT PIN</small><strong>543350</strong></div>
                                <div class="edu-pin-box"><small>CONNECTED</small><strong style="color:#34D399;">42</strong></div>
                            </div>
                        </div>
                        <div style="background:#DBEAFE; color:#1E40AF; padding:5px 12px; font-size:0.68rem; font-weight:600; border-bottom:1px solid #BFDBFE;">
                            <i class="bi bi-qr-code"></i> Period Attendance Session Linked &amp; Active (Haversine Geo-Fencing + PIN)
                        </div>
                        <div style="display:grid; grid-template-columns:1.35fr 0.85fr; gap:8px; padding:10px; background:#F8FAFC;">
                            <div style="background:#0B1020; border-radius:8px; padding:10px; text-align:center; color:#fff;">
                                <div style="display:flex; justify-content:space-between; font-size:0.62rem; color:#94A3B8; margin-bottom:6px;">
                                    <span style="background:#2563EB; color:#fff; padding:1px 6px; border-radius:4px;">Slide 1 / 14</span>
                                    <span>Report.pdf</span>
                                </div>
                                <div style="background:#FFFFFF; color:#0F172A; border-radius:5px; padding:10px 8px; width:74%; margin:0 auto; font-size:0.62rem; font-weight:700; box-shadow:0 4px 10px rgba(0,0,0,0.35);">
                                    ANNAMALAI UNIVERSITY<br>
                                    <span style="font-size:0.55rem; color:#475569; font-weight:500;">Dept. of Computer Science &bull; Live Deck</span>
                                </div>
                            </div>
                            <div style="background:#FFFFFF; border:1px solid #E2E8F0; border-radius:8px; padding:8px; font-size:0.66rem;">
                                <div style="font-weight:700; color:#4F46E5; border-bottom:1px solid #E2E8F0; padding-bottom:4px; margin-bottom:6px;">Doubts &bull; Polls &bull; Students</div>
                                <div style="color:#475569; margin-bottom:6px;">Students synced to Slide 1/14 with GPS &amp; Fullscreen active.</div>
                                <span style="background:#CCFBF1; color:#0F766E; padding:2px 6px; border-radius:999px; font-size:0.6rem; font-weight:700;">Whiteboard Ready</span>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            <!-- SLIDE 10: GPS-Based Classroom Verification -->
            <section class="slide theme-mint" data-slide="10">
                <span class="slide-kicker"><i class="bi bi-geo-alt-fill"></i> Slide 10 &bull; Location Verification</span>
                <h2 class="slide-title">GPS-Based Classroom Verification</h2>
                <p class="slide-subtitle">Server-side Haversine distance calculation compares student browser coordinates against registered classroom coordinates and accuracy thresholds.</p>
                <div class="grid-2" style="align-items:stretch;">
                    <div class="edu-window">
                        <div class="edu-win-chrome">
                            <div class="ui-dots"><i style="background:#ef4444;"></i><i style="background:#f59e0b;"></i><i style="background:#10b981;"></i></div>
                            <span class="edu-url">Student Live Status Bar</span>
                            <span style="color:#34D399; font-weight:700;">Connected</span>
                        </div>
                        <div style="background:#0F172A; padding:12px 14px; color:#fff;">
                            <div style="font-size:0.72rem; color:#CBD5E1; margin-bottom:8px;">B.E. Computer Science &amp; Engineering &bull; Sem 5, Sec CSE-A</div>
                            <div style="display:flex; flex-wrap:wrap; gap:6px;">
                                <span style="background:#DCFCE7; color:#166534; font-size:0.68rem; font-weight:700; padding:3px 9px; border-radius:7px;"><i class="bi bi-arrows-fullscreen"></i> Fullscreen Locked</span>
                                <span style="background:#16A34A; color:#fff; font-size:0.68rem; font-weight:700; padding:3px 9px; border-radius:7px;"><i class="bi bi-shield-check"></i> Violations: 0/3</span>
                                <span style="background:#0D9488; color:#fff; font-size:0.68rem; font-weight:700; padding:3px 9px; border-radius:7px;"><i class="bi bi-geo-alt-fill"></i> GPS Verified (18.4m / 50m)</span>
                            </div>
                        </div>
                        <div style="padding:12px 14px; background:#FEF3C7; border-top:1px solid #FDE68A; font-size:0.74rem; color:#78350F;">
                            <strong><i class="bi bi-qr-code-scan"></i> Period Attendance is Now Open!</strong>
                            <div style="font-size:0.68rem; margin-top:2px;">Haversine check runs on PHP backend; outside-radius or denied readings are flagged for review.</div>
                        </div>
                    </div>
                    <div class="glass-card">
                        <h5><i class="bi bi-shield-check" style="color:var(--teal);"></i> Verification Statuses</h5>
                        <div style="display:flex; flex-direction:column; gap:8px; margin-top:10px;">
                            <div><span class="pill-tag pill-teal">Location Verified</span> <small style="color:var(--text-secondary);">Within configured radius &amp; accuracy</small></div>
                            <div><span class="pill-tag pill-red">Outside Classroom Radius</span> <small style="color:var(--text-secondary);">Distance exceeds allowed perimeter</small></div>
                            <div><span class="pill-tag pill-gold">Permission Denied</span> <small style="color:var(--text-secondary);">Browser location access not granted</small></div>
                            <div><span class="pill-tag">Location Unavailable</span> <small style="color:var(--text-secondary);">Device GPS signal unavailable</small></div>
                            <div><span class="pill-tag pill-gold">Pending Review</span> <small style="color:var(--text-secondary);">Unresolved GPS flagged for staff check</small></div>
                        </div>
                    </div>
                </div>
            </section>

            <!-- SLIDE 11: Three-Strike Classroom Monitoring -->
            <section class="slide theme-emerald" data-slide="11">
                <span class="slide-kicker"><i class="bi bi-shield-exclamation"></i> Slide 11 &bull; Activity Monitoring</span>
                <h2 class="slide-title">Three-Strike Classroom Monitoring</h2>
                <p class="slide-subtitle">Monitors supported fullscreen exits, tab visibility changes, and window focus loss with event deduplication and server-side exit timestamps.</p>
                <div class="grid-3" style="margin-bottom:14px;">
                    <div class="glass-card" style="border-color:rgba(212,175,55,0.45);">
                        <h4 style="color:var(--gold);"><i class="bi bi-exclamation-triangle-fill"></i> Strike 1 &ndash; Warning 1/3</h4>
                        <p>Records 1st exit timestamp and prompts student to return to fullscreen / classroom immediately.</p>
                    </div>
                    <div class="glass-card" style="border-color:rgba(245,158,11,0.55);">
                        <h4 style="color:#fbbf24;"><i class="bi bi-exclamation-octagon-fill"></i> Strike 2 &ndash; Final Warning 2/3</h4>
                        <p>Records 2nd exit timestamp, notifies responsible staff, and issues final warning.</p>
                    </div>
                    <div class="glass-card" style="border-color:rgba(239,68,68,0.5);">
                        <h4 style="color:#f87171;"><i class="bi bi-lock-fill"></i> Strike 3 &ndash; Re-entry Required</h4>
                        <p>Temporarily blocks classroom access; student must submit a re-entry request for staff approval/rejection.</p>
                    </div>
                </div>
                <div class="glass-card" style="padding:12px 16px;">
                    <p><strong style="color:var(--gold);">Scope Notice:</strong> Live classroom activity monitoring applies strictly to classroom participation and <strong>never</strong> submits examinations or modifies academic marks.</p>
                </div>
            </section>

            <!-- SLIDE 12: Classroom Booking Management -->
            <section class="slide theme-light" data-slide="12">
                <span class="slide-kicker"><i class="bi bi-calendar2-check-fill"></i> Slide 12 &bull; Room Reservations</span>
                <h2 class="slide-title">Classroom Booking Management</h2>
                <p class="slide-subtitle">Streamlined room reservation workflow with designated approver review and HOD visibility.</p>
                <div class="flow-row" style="margin-bottom:16px;">
                    <div class="flow-step"><i class="bi bi-pencil-square" style="color:var(--teal);"></i><strong>1. Staff Requests</strong><span>Room, Date &amp; Time</span></div>
                    <i class="bi bi-arrow-right flow-arrow"></i>
                    <div class="flow-step"><i class="bi bi-card-text" style="color:var(--gold);"></i><strong>2. Booking Purpose</strong><span>Conflict Validation</span></div>
                    <i class="bi bi-arrow-right flow-arrow"></i>
                    <div class="flow-step"><i class="bi bi-person-check" style="color:var(--teal);"></i><strong>3. Designated Review</strong><span>Approve or Reject</span></div>
                    <i class="bi bi-arrow-right flow-arrow"></i>
                    <div class="flow-step"><i class="bi bi-eye-fill" style="color:var(--gold);"></i><strong>4. HOD Monitoring</strong><span>Full Booking Audit</span></div>
                </div>
                <div class="grid-2">
                    <div class="glass-card"><h5><i class="bi bi-check2-square" style="color:var(--teal);"></i> Conflict-Free Scheduling</h5><p>Prevents overlapping reservations for the same classroom, date, and time slot.</p></div>
                    <div class="glass-card"><h5><i class="bi bi-shield-lock" style="color:var(--gold);"></i> Authorized Approval</h5><p>Designated approval staff review pending requests with reasons recorded in booking audit logs.</p></div>
                </div>
            </section>

            <!-- SLIDE 13: Mentor & Mentee Management -->
            <section class="slide theme-sky" data-slide="13">
                <span class="slide-kicker"><i class="bi bi-people-fill"></i> Slide 13 &bull; Student Mentorship</span>
                <h2 class="slide-title">Mentor &amp; Mentee Management</h2>
                <p class="slide-subtitle">Each faculty mentor supports 5&ndash;20 assigned students with structured academic tracking and direct guidance.</p>
                <div class="grid-2">
                    <div class="glass-card" style="text-align:center;">
                        <div class="pill-tag pill-gold" style="margin-bottom:12px;"><i class="bi bi-person-workspace"></i> 1 Faculty Mentor</div>
                        <div style="font-size:1.3rem; color:var(--teal); margin-bottom:10px;"><i class="bi bi-diagram-3-fill"></i></div>
                        <div style="display:flex; flex-wrap:wrap; justify-content:center; gap:8px;">
                            <span class="pill-tag pill-teal">Mentee 1</span>
                            <span class="pill-tag pill-teal">Mentee 2</span>
                            <span class="pill-tag pill-teal">Mentee 3</span>
                            <span class="pill-tag">...</span>
                            <span class="pill-tag pill-teal">Mentee 5&ndash;20</span>
                        </div>
                    </div>
                    <div class="glass-card">
                        <h5><i class="bi bi-chat-dots-fill" style="color:var(--gold);"></i> Mentorship Capabilities</h5>
                        <ul class="clean-list">
                            <li><i class="bi bi-check2" style="color:var(--teal);"></i><span>Assigned mentor details visible on student dashboard</span></li>
                            <li><i class="bi bi-check2" style="color:var(--teal);"></i><span>Monitor mentee attendance, internal marks &amp; academic progress</span></li>
                            <li><i class="bi bi-check2" style="color:var(--teal);"></i><span>Structured mentor&ndash;mentee communication &amp; counseling notes</span></li>
                            <li><i class="bi bi-check2" style="color:var(--teal);"></i><span>HOD visibility across all mentor assignments</span></li>
                        </ul>
                    </div>
                </div>
            </section>

            <!-- SLIDE 14: Study Notes and Old Question Papers -->
            <section class="slide theme-navy" data-slide="14">
                <span class="slide-kicker"><i class="bi bi-folder-fill"></i> Slide 14 &bull; Learning Resources</span>
                <h2 class="slide-title">Study Notes &amp; Old Question Papers</h2>
                <p class="slide-subtitle">Three organized academic resource categories with staff-controlled access approval and HOD monitoring.</p>
                <div class="grid-3" style="margin-bottom:14px;">
                    <div class="glass-card">
                        <div class="icon-badge ic-gold" style="margin-bottom:8px;"><i class="bi bi-file-earmark-text-fill"></i></div>
                        <h4>1. Midterm Questions</h4>
                        <p>Previous internal assessment and midterm question papers organized by subject and semester.</p>
                    </div>
                    <div class="glass-card">
                        <div class="icon-badge ic-teal" style="margin-bottom:8px;"><i class="bi bi-file-earmark-ruled-fill"></i></div>
                        <h4>2. Semester Questions</h4>
                        <p>University end-semester question banks curated by course instructors for exam preparation.</p>
                    </div>
                    <div class="glass-card">
                        <div class="icon-badge ic-gold" style="margin-bottom:8px;"><i class="bi bi-journal-bookmark-fill"></i></div>
                        <h4>3. Study Materials</h4>
                        <p>Unit lecture notes, reference PDFs, and supplementary handouts uploaded by staff.</p>
                    </div>
                </div>
                <div class="glass-card" style="padding:12px 16px;">
                    <p><strong style="color:var(--teal);">Protected Access Flow:</strong> Staff uploads resource &rarr; Student requests access &rarr; Uploading staff approves or rejects &rarr; Approved students download protected files &rarr; HOD monitors materials &amp; requests.</p>
                </div>
            </section>

            <!-- SLIDE 15: Staff Dashboard Preview -->
            <section class="slide theme-indigo" data-slide="15">
                <span class="slide-kicker"><i class="bi bi-person-workspace"></i> Slide 15 &bull; Staff Portal</span>
                <h2 class="slide-title">Staff Dashboard &amp; Attendance Reports</h2>
                <p class="slide-subtitle">Fast classroom execution, period QR/PIN attendance, student monitoring, and CSV/PDF audit logs.</p>
                <div class="edu-window" style="margin-bottom:10px;">
                    <div class="edu-win-chrome">
                        <div class="ui-dots"><i style="background:#ef4444;"></i><i style="background:#f59e0b;"></i><i style="background:#10b981;"></i></div>
                        <span class="edu-url">localhost/faculty/attendance.php</span>
                        <span style="color:#A5B4FC; font-weight:600;">Dr. Alan Turing &bull; Faculty</span>
                    </div>
                    <div style="padding:10px 14px; background:#F8FAFC;">
                        <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:8px; margin-bottom:10px;">
                            <div style="font-size:0.75rem; font-weight:700; color:#0F172A;">
                                <i class="bi bi-calendar3" style="color:#4F46E5;"></i> Scheduled Teaching Periods &bull; <span style="color:#059669;">Active: 1</span> &bull; <span style="color:#2563EB;">Completed: 1</span>
                            </div>
                            <div style="display:flex; gap:6px;">
                                <span style="background:#2563EB; color:#fff; padding:3px 9px; border-radius:6px; font-size:0.66rem; font-weight:700;">Attendance Verification Logs</span>
                                <span style="background:#FFFFFF; border:1px solid #CBD5E1; color:#0F172A; padding:3px 8px; border-radius:6px; font-size:0.66rem;">CSV</span>
                                <span style="background:#FFFFFF; border:1px solid #FCA5A5; color:#DC2626; padding:3px 8px; border-radius:6px; font-size:0.66rem;">PDF</span>
                            </div>
                        </div>
                        <div class="edu-mod-grid">
                            <div class="edu-mod-card">
                                <h6><i class="bi bi-qr-code" style="color:#0D9488;"></i> 1. Create Attendance &amp; Dashboard</h6>
                                <p>Launch timetable QR/PIN attendance, view class completion stats, and audit period logs.</p>
                            </div>
                            <div class="edu-mod-card">
                                <h6><i class="bi bi-broadcast" style="color:#D97706;"></i> 2. Classroom Booking &amp; Live Class</h6>
                                <p>Book rooms, launch live classrooms with registered GPS, and review student logs.</p>
                            </div>
                            <div class="edu-mod-card">
                                <h6><i class="bi bi-people" style="color:#4F46E5;"></i> 3. Mentee &amp; Mentor</h6>
                                <p>Track assigned mentees&rsquo; attendance, internal marks, and counseling records.</p>
                            </div>
                            <div class="edu-mod-card">
                                <h6><i class="bi bi-cloud-arrow-up" style="color:#059669;"></i> 4. Study Notes &amp; Old Papers</h6>
                                <p>Upload Midterm, Semester &amp; Study Materials and approve student access requests.</p>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="glass-card" style="padding:10px 14px; border-color:rgba(212,175,55,0.5);">
                    <p style="font-size:0.82rem;"><i class="bi bi-shield-check" style="color:var(--gold);"></i> <strong>Classroom Approval:</strong> <span class="pill-tag pill-gold">Designated Approval Staff Only</span> Visible exclusively to designated approval staff to approve/reject room bookings.</p>
                </div>
            </section>

            <!-- SLIDE 16: HOD Dashboard -->
            <section class="slide theme-emerald" data-slide="16">
                <span class="slide-kicker"><i class="bi bi-building-check"></i> Slide 16 &bull; HOD Administration</span>
                <h2 class="slide-title">HOD Scope &amp; Institution Control Center</h2>
                <p class="slide-subtitle">Comprehensive academic governance, live classroom monitoring across all classes, and institution-wide reports.</p>
                <div class="edu-window" style="margin-bottom:12px;">
                    <div class="edu-win-chrome">
                        <div class="ui-dots"><i style="background:#ef4444;"></i><i style="background:#f59e0b;"></i><i style="background:#10b981;"></i></div>
                        <span class="edu-url">localhost/hod/live-classroom-monitoring.php</span>
                        <span style="background:#2563EB; color:#fff; padding:2px 7px; border-radius:999px; font-size:0.62rem; font-weight:700;">HOD SCOPE (MONITOR ALL CLASSES)</span>
                    </div>
                    <div style="padding:10px 14px; background:#FFFFFF;">
                        <div style="display:flex; gap:6px; flex-wrap:wrap; margin-bottom:8px;">
                            <span style="background:#FEF3C7; color:#92400E; border:1px solid #FCD34D; padding:2px 8px; border-radius:6px; font-size:0.66rem; font-weight:700;">Pending Re-entry Approvals: 0</span>
                            <span style="background:#DCFCE7; color:#166534; border:1px solid #86EFAC; padding:2px 8px; border-radius:6px; font-size:0.66rem; font-weight:700;">Active Students: 42</span>
                            <span style="background:#E0F2FE; color:#075985; border:1px solid #7DD3FC; padding:2px 8px; border-radius:6px; font-size:0.66rem; font-weight:700;">With Violations: 1</span>
                        </div>
                        <table class="edu-mini-table">
                            <thead><tr><th>Student &amp; Reg No</th><th>Subject &amp; PIN</th><th>1st / 2nd / 3rd Exit</th><th>Violations</th><th>Status</th></tr></thead>
                            <tbody>
                                <tr><td><strong>Alex Johnson</strong> &bull; REG2026001</td><td>CS504 &bull; PIN 543350</td><td>1st: 10:54 AM</td><td><span style="background:#DCFCE7; color:#166534; padding:1px 6px; border-radius:4px; font-weight:700;">0/3</span></td><td><span style="background:#059669; color:#fff; padding:1px 6px; border-radius:4px; font-weight:700;">ACTIVE</span></td></tr>
                                <tr><td><strong>Priya Nair</strong> &bull; REG2026014</td><td>CS504 &bull; PIN 543350</td><td>1st: 11:02 AM</td><td><span style="background:#FEF3C7; color:#92400E; padding:1px 6px; border-radius:4px; font-weight:700;">1/3 BLUR</span></td><td><span style="background:#059669; color:#fff; padding:1px 6px; border-radius:4px; font-weight:700;">ACTIVE</span></td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>
                <div class="grid-3">
                    <div class="glass-card" style="padding:11px 14px;"><h5><i class="bi bi-sliders" style="color:var(--gold);"></i> Academic Setup</h5><p>Students, Staff, Programs, Semesters, Subjects &amp; Timetables.</p></div>
                    <div class="glass-card" style="padding:11px 14px;"><h5><i class="bi bi-eye-fill" style="color:var(--teal);"></i> Live &amp; GPS Monitoring</h5><p>Department attendance, GPS policy, &amp; room booking approvals.</p></div>
                    <div class="glass-card" style="padding:11px 14px;"><h5><i class="bi bi-graph-up-arrow" style="color:var(--gold);"></i> Oversight &amp; Reports</h5><p>Mentor assignments, material requests, &amp; academic analytics.</p></div>
                </div>
            </section>

            <!-- SLIDE 17: System Architecture -->
            <section class="slide theme-light" data-slide="17">
                <span class="slide-kicker"><i class="bi bi-cpu-fill"></i> Slide 17 &bull; Technology Stack</span>
                <h2 class="slide-title">System Architecture</h2>
                <p class="slide-subtitle">Built on a reliable, maintainable LAMP/XAMPP architecture powering EduSync&rsquo;s real-time APIs and portals.</p>
                <div class="flow-row" style="margin-bottom:16px;">
                    <div class="flow-step"><i class="bi bi-people-fill" style="color:var(--gold);"></i><strong>Users</strong><span>Student / Staff / HOD</span></div>
                    <i class="bi bi-arrow-right flow-arrow"></i>
                    <div class="flow-step"><i class="bi bi-window-desktop" style="color:var(--teal);"></i><strong>Web Interface</strong><span>HTML5, CSS3, JS, Bootstrap</span></div>
                    <i class="bi bi-arrow-right flow-arrow"></i>
                    <div class="flow-step"><i class="bi bi-filetype-php" style="color:var(--gold);"></i><strong>PHP Backend</strong><span>Middleware, Services &amp; APIs</span></div>
                    <i class="bi bi-arrow-right flow-arrow"></i>
                    <div class="flow-step"><i class="bi bi-database-fill" style="color:var(--teal);"></i><strong>MySQL Database</strong><span>Relational Schema &amp; Audit Logs</span></div>
                </div>
                <div class="grid-3">
                    <div class="glass-card"><h5><i class="bi bi-braces" style="color:var(--teal);"></i> Frontend</h5><p>HTML5, CSS3, JavaScript, and Bootstrap 5 responsive components.</p></div>
                    <div class="glass-card"><h5><i class="bi bi-server" style="color:var(--gold);"></i> Backend</h5><p>Modular PHP services, role middleware, and JSON REST APIs.</p></div>
                    <div class="glass-card"><h5><i class="bi bi-hdd-stack" style="color:var(--teal);"></i> Database</h5><p>MySQL InnoDB tables with foreign keys, transactions, and unique constraints.</p></div>
                </div>
            </section>

            <!-- SLIDE 18: Security & Reliability -->
            <section class="slide theme-sky" data-slide="18">
                <span class="slide-kicker"><i class="bi bi-shield-lock-fill"></i> Slide 18 &bull; Security &amp; Integrity</span>
                <h2 class="slide-title">Security &amp; Reliability</h2>
                <p class="slide-subtitle">Implemented security controls verified across EduSync&rsquo;s authentication, APIs, and database layer.</p>
                <div class="grid-3">
                    <div class="glass-card">
                        <ul class="clean-list">
                            <li><i class="bi bi-shield-check" style="color:var(--teal);"></i><span>Session-based authentication &amp; BCRYPT password hashing</span></li>
                            <li><i class="bi bi-shield-check" style="color:var(--teal);"></i><span>Strict role-based access control (Student / Faculty / Admin)</span></li>
                            <li><i class="bi bi-shield-check" style="color:var(--teal);"></i><span>PDO prepared SQL statements against injection</span></li>
                            <li><i class="bi bi-shield-check" style="color:var(--teal);"></i><span>CSRF token validation on state-changing requests</span></li>
                        </ul>
                    </div>
                    <div class="glass-card">
                        <ul class="clean-list">
                            <li><i class="bi bi-shield-check" style="color:var(--gold);"></i><span>HTML output escaping (`htmlspecialchars`) for XSS prevention</span></li>
                            <li><i class="bi bi-shield-check" style="color:var(--gold);"></i><span>Server-side GPS &amp; PIN validation (never trusting frontend)</span></li>
                            <li><i class="bi bi-shield-check" style="color:var(--gold);"></i><span>Protected presentation &amp; study material access checks</span></li>
                            <li><i class="bi bi-shield-check" style="color:var(--gold);"></i><span>Transaction locking &amp; unique indexes preventing duplicate attendance</span></li>
                        </ul>
                    </div>
                    <div class="glass-card">
                        <ul class="clean-list">
                            <li><i class="bi bi-shield-check" style="color:var(--teal);"></i><span>Immutable attendance &amp; violation audit logs</span></li>
                            <li><i class="bi bi-shield-check" style="color:var(--teal);"></i><span>Staff approval gates for re-entry, bookings &amp; notes</span></li>
                            <li><i class="bi bi-shield-check" style="color:var(--teal);"></i><span>Section enrollment isolation on every classroom API</span></li>
                            <li><i class="bi bi-shield-check" style="color:var(--teal);"></i><span>Students blocked from editing attendance or violation logs</span></li>
                        </ul>
                    </div>
                </div>
            </section>

            <!-- SLIDE 19: Benefits of EduSync -->
            <section class="slide theme-mint" data-slide="19">
                <span class="slide-kicker"><i class="bi bi-trophy-fill"></i> Slide 19 &bull; Impact &amp; Value</span>
                <h2 class="slide-title">Benefits of EduSync</h2>
                <p class="slide-subtitle">Measurable daily benefits for every stakeholder in the academic ecosystem.</p>
                <div class="grid-3">
                    <div class="glass-card">
                        <h4><span class="icon-badge ic-teal"><i class="bi bi-mortarboard"></i></span> Student Benefits</h4>
                        <ul class="clean-list">
                            <li><i class="bi bi-check2" style="color:var(--teal);"></i><span>Easier attendance tracking &amp; transparency</span></li>
                            <li><i class="bi bi-check2" style="color:var(--teal);"></i><span>Organized Midterm, Semester &amp; Study notes</span></li>
                            <li><i class="bi bi-check2" style="color:var(--teal);"></i><span>Better live classroom access &amp; sync</span></li>
                            <li><i class="bi bi-check2" style="color:var(--teal);"></i><span>Improved academic communication</span></li>
                            <li><i class="bi bi-check2" style="color:var(--teal);"></i><span>Easy mentor information access</span></li>
                        </ul>
                    </div>
                    <div class="glass-card">
                        <h4><span class="icon-badge ic-gold"><i class="bi bi-person-workspace"></i></span> Staff Benefits</h4>
                        <ul class="clean-list">
                            <li><i class="bi bi-check2" style="color:var(--gold);"></i><span>Faster, automated attendance management</span></li>
                            <li><i class="bi bi-check2" style="color:var(--gold);"></i><span>Simplified live classroom broadcasting</span></li>
                            <li><i class="bi bi-check2" style="color:var(--gold);"></i><span>Organized, approval-based study resources</span></li>
                            <li><i class="bi bi-check2" style="color:var(--gold);"></i><span>Improved participation &amp; exit monitoring</span></li>
                            <li><i class="bi bi-check2" style="color:var(--gold);"></i><span>Centralized academic workflows</span></li>
                        </ul>
                    </div>
                    <div class="glass-card">
                        <h4><span class="icon-badge ic-teal"><i class="bi bi-building-check"></i></span> HOD Benefits</h4>
                        <ul class="clean-list">
                            <li><i class="bi bi-check2" style="color:var(--teal);"></i><span>Centralized department administration</span></li>
                            <li><i class="bi bi-check2" style="color:var(--teal);"></i><span>Real-time department-level monitoring</span></li>
                            <li><i class="bi bi-check2" style="color:var(--teal);"></i><span>Accurate academic &amp; attendance reporting</span></li>
                            <li><i class="bi bi-check2" style="color:var(--teal);"></i><span>Improved staff &amp; classroom coordination</span></li>
                            <li><i class="bi bi-check2" style="color:var(--teal);"></i><span>Complete visibility into academic activities</span></li>
                        </ul>
                    </div>
                </div>
            </section>

            <!-- SLIDE 20: Future Enhancements -->
            <section class="slide theme-light" data-slide="20">
                <span class="slide-kicker"><i class="bi bi-rocket-takeoff-fill"></i> Slide 20 &bull; Planned Roadmap (Future Enhancements)</span>
                <h2 class="slide-title">Future Enhancements</h2>
                <p class="slide-subtitle">Planned future capabilities (not yet implemented in the current release) to further elevate campus intelligence.</p>
                <div class="grid-3">
                    <div class="glass-card"><h5><i class="bi bi-cpu" style="color:var(--gold);"></i> AI Academic Analytics</h5><p><span class="pill-tag pill-gold">Planned</span> AI-powered trend discovery across attendance &amp; assessments.</p></div>
                    <div class="glass-card"><h5><i class="bi bi-graph-up" style="color:var(--teal);"></i> Predictive Attendance Insights</h5><p><span class="pill-tag pill-teal">Planned</span> Early-warning alerts for students at risk of shortage.</p></div>
                    <div class="glass-card"><h5><i class="bi bi-file-earmark-bar-graph" style="color:var(--gold);"></i> Advanced Reporting</h5><p><span class="pill-tag pill-gold">Planned</span> Custom accreditation &amp; multi-semester analytics exports.</p></div>
                    <div class="glass-card"><h5><i class="bi bi-phone" style="color:var(--teal);"></i> Dedicated Mobile App</h5><p><span class="pill-tag pill-teal">Planned</span> Native Android &amp; iOS companion apps for students and staff.</p></div>
                    <div class="glass-card"><h5><i class="bi bi-bell" style="color:var(--gold);"></i> Advanced Notifications</h5><p><span class="pill-tag pill-gold">Planned</span> Real-time push &amp; SMS/email academic alerts.</p></div>
                    <div class="glass-card"><h5><i class="bi bi-lightbulb" style="color:var(--teal);"></i> Smart Recommendations</h5><p><span class="pill-tag pill-teal">Planned</span> Personalized learning performance &amp; resource suggestions.</p></div>
                </div>
            </section>

            <!-- SLIDE 21: Thank You / Get Started -->
            <section class="slide theme-navy" data-slide="21">
                <div style="text-align:center; max-width:740px; margin:0 auto;">
                    <div class="brand-logo" style="width:64px; height:64px; font-size:2rem; margin:0 auto 14px;"><i class="bi bi-mortarboard-fill"></i></div>
                    <span class="slide-kicker" style="margin:0 auto 12px;"><i class="bi bi-check-circle-fill"></i> Slide 21 &bull; Get Started</span>
                    <h1 class="hero-title" style="font-size:clamp(2.2rem, 4vw, 3.4rem);">Thank You!</h1>
                    <h3 style="margin:0 0 10px; color:var(--white); font-weight:700;">Experience Smarter Academic Management with EduSync.</h3>
                    <p class="slide-subtitle" style="margin:0 auto 12px;">
                        Connecting Students, Faculty, and Academic Administration in One Platform.
                    </p>
                    <div class="hero-tagline">&ldquo;Connecting Learning, Simplifying Academics.&rdquo;</div>
                    <div style="display:flex; flex-wrap:wrap; gap:12px; justify-content:center; margin-top:16px;">
                        <a href="<?= APP_BASE_PATH ?>/login.php" class="btn-pres btn-teal keep-label">
                            <i class="bi bi-rocket-takeoff-fill"></i><span class="btn-label">Get Started</span>
                        </a>
                        <a href="<?= APP_BASE_PATH ?>/login.php" class="btn-pres btn-ghost keep-label">
                            <i class="bi bi-box-arrow-in-right"></i><span class="btn-label">Login</span>
                        </a>
                        <a href="<?= APP_BASE_PATH ?>/register.php" class="btn-pres btn-gold keep-label">
                            <i class="bi bi-person-plus-fill"></i><span class="btn-label">Register</span>
                        </a>
                        <button type="button" class="btn-pres btn-ghost keep-label" onclick="goToSlide(0)">
                            <i class="bi bi-arrow-counterclockwise"></i><span class="btn-label">Explore Platform</span>
                        </button>
                    </div>
                </div>
            </section>

        </div>
    </main>

    <!-- Bottom Navigation Controls -->
    <footer class="pres-footer">
        <div class="nav-controls">
            <button type="button" class="btn-pres btn-ghost keep-label" id="btnPrev" onclick="prevSlide()" aria-label="Previous Slide">
                <i class="bi bi-chevron-left"></i><span class="btn-label">Prev</span>
            </button>
            <span class="slide-counter" id="slideCounter">01 / 21</span>
            <button type="button" class="btn-pres btn-teal keep-label" id="btnNext" onclick="nextSlide()" aria-label="Next Slide">
                <span class="btn-label">Next</span><i class="bi bi-chevron-right"></i>
            </button>
        </div>

        <div class="dots-wrap" id="dotsContainer" aria-label="Slide Navigation Dots"></div>

        <div class="nav-controls">
            <button type="button" class="btn-pres btn-ghost" onclick="toggleOverview(true)" aria-label="Slide Overview Menu">
                <i class="bi bi-list-ul"></i><span class="btn-label">Overview</span>
            </button>
            <button type="button" class="btn-pres btn-ghost" id="btnExitFs" onclick="exitFullscreenOnly()" style="display:none;" aria-label="Exit Fullscreen">
                <i class="bi bi-fullscreen-exit"></i><span class="btn-label">Exit</span>
            </button>
        </div>
    </footer>
</div>

<!-- Slide Overview Modal -->
<div class="overview-modal" id="overviewModal" role="dialog" aria-modal="true" aria-label="Slide Overview">
    <div class="overview-head">
        <div>
            <h3 style="margin:0; color:var(--white);">EduSync Presentation Overview (21 Slides)</h3>
            <small style="color:var(--text-secondary);">Select any slide to jump directly</small>
        </div>
        <button type="button" class="btn-pres btn-ghost keep-label" onclick="toggleOverview(false)" aria-label="Close Overview">
            <i class="bi bi-x-lg"></i><span class="btn-label">Close</span>
        </button>
    </div>
    <div class="overview-grid" id="overviewGrid">
        <?php foreach ($slideTitles as $num => $title): ?>
            <button type="button" class="overview-item" data-overview-index="<?= $num - 1 ?>" onclick="selectOverviewSlide(<?= $num - 1 ?>)">
                <small>SLIDE <?= str_pad((string)$num, 2, '0', STR_PAD_LEFT) ?></small>
                <strong><?= htmlspecialchars($title) ?></strong>
            </button>
        <?php endforeach; ?>
    </div>
</div>

<script>
(function() {
    const slides = Array.from(document.querySelectorAll('#slideStage .slide'));
    const totalSlides = slides.length;
    let currentIndex = 0;

    const progressFill = document.getElementById('progressFill');
    const progressTrack = document.getElementById('progressTrack');
    const slideCounter = document.getElementById('slideCounter');
    const dotsContainer = document.getElementById('dotsContainer');
    const btnPrev = document.getElementById('btnPrev');
    const btnNext = document.getElementById('btnNext');
    const overviewModal = document.getElementById('overviewModal');
    const deckShell = document.getElementById('deckShell');
    const fsIcon = document.getElementById('fsIcon');
    const fsLabel = document.getElementById('fsLabel');
    const btnExitFs = document.getElementById('btnExitFs');
    const stage = document.getElementById('slideStage');

    // Build 21 navigation dots
    slides.forEach((_, idx) => {
        const dot = document.createElement('button');
        dot.type = 'button';
        dot.className = 'nav-dot' + (idx === 0 ? ' active' : '');
        dot.setAttribute('aria-label', `Go to slide ${idx + 1}`);
        dot.addEventListener('click', () => goToSlide(idx));
        dotsContainer.appendChild(dot);
    });
    const dots = Array.from(dotsContainer.querySelectorAll('.nav-dot'));
    const overviewItems = Array.from(document.querySelectorAll('#overviewGrid .overview-item'));

    function pad2(n) {
        return String(n).padStart(2, '0');
    }

    function updateUI() {
        slides.forEach((s, i) => {
            s.classList.remove('active', 'exit-left');
            if (i === currentIndex) {
                s.classList.add('active');
                s.scrollTop = 0;
            } else if (i < currentIndex) {
                s.classList.add('exit-left');
            }
        });

        dots.forEach((d, i) => d.classList.toggle('active', i === currentIndex));
        overviewItems.forEach((item, i) => item.classList.toggle('active', i === currentIndex));

        const num = currentIndex + 1;
        slideCounter.textContent = `${pad2(num)} / ${pad2(totalSlides)}`;
        progressFill.style.width = `${(num / totalSlides) * 100}%`;
        progressTrack.setAttribute('aria-valuenow', String(num));

        btnPrev.disabled = (currentIndex === 0);
        btnNext.disabled = (currentIndex === totalSlides - 1);
    }

    window.goToSlide = function(index) {
        if (index < 0 || index >= totalSlides) return;
        currentIndex = index;
        updateUI();
    };

    window.nextSlide = function() {
        if (currentIndex < totalSlides - 1) {
            currentIndex++;
            updateUI();
        }
    };

    window.prevSlide = function() {
        if (currentIndex > 0) {
            currentIndex--;
            updateUI();
        }
    };

    window.toggleOverview = function(open) {
        overviewModal.classList.toggle('open', !!open);
    };

    window.selectOverviewSlide = function(idx) {
        goToSlide(idx);
        toggleOverview(false);
    };

    // Fullscreen API (only on direct user gesture)
    function isFullscreenActive() {
        return !!(document.fullscreenElement || document.webkitFullscreenElement);
    }

    function syncFullscreenState() {
        const active = isFullscreenActive();
        deckShell.classList.toggle('is-fullscreen', active);
        if (fsIcon) fsIcon.className = active ? 'bi bi-fullscreen-exit' : 'bi bi-arrows-fullscreen';
        if (fsLabel) fsLabel.textContent = active ? 'Exit Fullscreen' : 'Fullscreen';
        if (btnExitFs) btnExitFs.style.display = active ? 'inline-flex' : 'none';
    }

    window.toggleFullscreen = async function() {
        if (!isFullscreenActive()) {
            const el = document.documentElement;
            try {
                if (el.requestFullscreen) await el.requestFullscreen();
                else if (el.webkitRequestFullscreen) el.webkitRequestFullscreen();
            } catch (e) {}
        } else {
            await exitFullscreenOnly();
        }
    };

    window.exitFullscreenOnly = async function() {
        try {
            if (document.exitFullscreen) await document.exitFullscreen();
            else if (document.webkitExitFullscreen) document.webkitExitFullscreen();
        } catch (e) {}
    };

    window.startPresentation = async function() {
        await toggleFullscreen();
        goToSlide(1);
    };

    document.addEventListener('fullscreenchange', syncFullscreenState);
    document.addEventListener('webkitfullscreenchange', syncFullscreenState);

    // Keyboard Navigation
    document.addEventListener('keydown', (e) => {
        const tag = (e.target && e.target.tagName) ? e.target.tagName.toUpperCase() : '';
        if (tag === 'INPUT' || tag === 'TEXTAREA' || tag === 'SELECT' || (e.target && e.target.isContentEditable)) {
            return;
        }
        if (e.key === 'Escape') {
            if (overviewModal.classList.contains('open')) {
                toggleOverview(false);
            } else if (isFullscreenActive()) {
                exitFullscreenOnly();
            }
            return;
        }
        if (overviewModal.classList.contains('open')) return;

        if (e.key === 'ArrowRight' || e.key === ' ') {
            if (e.key === ' ' && tag === 'BUTTON') return;
            e.preventDefault();
            nextSlide();
        } else if (e.key === 'ArrowLeft') {
            e.preventDefault();
            prevSlide();
        } else if (e.key === 'Home') {
            e.preventDefault();
            goToSlide(0);
        } else if (e.key === 'End') {
            e.preventDefault();
            goToSlide(totalSlides - 1);
        }
    });

    // Touch / Swipe Navigation
    let touchStartX = 0;
    let touchStartY = 0;
    stage.addEventListener('touchstart', (e) => {
        if (!e.changedTouches || !e.changedTouches.length) return;
        touchStartX = e.changedTouches[0].clientX;
        touchStartY = e.changedTouches[0].clientY;
    }, { passive: true });

    stage.addEventListener('touchend', (e) => {
        if (!e.changedTouches || !e.changedTouches.length) return;
        const dx = e.changedTouches[0].clientX - touchStartX;
        const dy = e.changedTouches[0].clientY - touchStartY;
        if (Math.abs(dx) >= 48 && Math.abs(dx) > Math.abs(dy) * 1.25) {
            if (dx < 0) nextSlide();
            else prevSlide();
        }
    }, { passive: true });

    updateUI();
})();
</script>
</body>
</html>
