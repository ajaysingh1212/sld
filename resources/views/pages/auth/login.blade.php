<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('Log in') }} · {{ config('app.name') }} SLD Control Panel</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Orbitron:wght@500;700;900&display=swap" rel="stylesheet">

    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @fluxAppearance

    {{-- Poora CSS verbatim me hai taaki Blade usko compile na kare --}}
    @verbatim
    <style>
        :root {
            --bg: #04060c;
            --cyan: #22d3ee;
            --blue: #3b82f6;
            --amber: #f59e0b;
            --red: #ef4444;
            --green: #22c55e;
            --text: #e6f1ff;
            --muted: #8aa0bd;
            --line: rgba(148, 163, 184, .18);
        }

        .sld-body {
            margin: 0;
            min-height: 100vh;
            background: var(--bg);
            color: var(--text);
            font-family: 'Inter', system-ui, sans-serif;
            overflow-x: hidden;
        }

        .sld-stage {
            display: grid;
            grid-template-columns: 1.15fr 1fr;
            min-height: 100vh;
        }

        /* ============ LEFT : CINEMATIC HERO ============ */
        .sld-hero {
            position: relative;
            overflow: hidden;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: flex-start;
            padding: 32px 32px 0;
            background:
                radial-gradient(ellipse 80% 55% at 50% 100%, rgba(34, 211, 238, .22), transparent 70%),
                radial-gradient(ellipse 60% 40% at 50% 38%, rgba(59, 130, 246, .14), transparent 70%),
                linear-gradient(180deg, #02040a 0%, #060b16 60%, #0a1322 100%);
            border-right: 1px solid var(--line);
        }

        .sld-stars { position: absolute; inset: 0; pointer-events: none; }
        .sld-star {
            position: absolute;
            width: 2px; height: 2px;
            border-radius: 50%;
            background: #cfeaff;
            opacity: .2;
            animation: sld-twinkle var(--t, 4s) ease-in-out infinite;
            animation-delay: var(--d, 0s);
        }
        @keyframes sld-twinkle { 0%, 100% { opacity: .15; transform: scale(1); } 50% { opacity: .95; transform: scale(1.6); } }

        .sld-brand {
            position: relative; z-index: 3;
            display: flex; align-items: center; gap: 12px;
            align-self: flex-start;
        }
        .sld-brand-mark {
            width: 44px; height: 44px; border-radius: 12px;
            display: grid; place-items: center;
            background: linear-gradient(135deg, rgba(34, 211, 238, .25), rgba(59, 130, 246, .15));
            border: 1px solid rgba(34, 211, 238, .4);
            box-shadow: 0 0 24px rgba(34, 211, 238, .25), inset 0 0 12px rgba(34, 211, 238, .15);
        }
        .sld-brand-name { font-family: 'Orbitron', sans-serif; font-weight: 700; letter-spacing: .12em; font-size: 15px; }
        .sld-brand-sub { font-size: 11px; color: var(--muted); letter-spacing: .22em; text-transform: uppercase; }

        .sld-gauge-wrap {
            position: relative; z-index: 3;
            margin-top: 28px;
            width: min(340px, 70%, 38vh);
            aspect-ratio: 1;
            animation: sld-float 7s ease-in-out infinite;
        }
        @keyframes sld-float { 0%, 100% { transform: translateY(0); } 50% { transform: translateY(-8px); } }

        .sld-gauge { width: 100%; height: 100%; overflow: visible; }
        .sld-gauge .glow { transition: filter .3s; filter: drop-shadow(0 0 8px rgba(34, 211, 238, .8)); }
        .sld-gauge.is-limited .glow { filter: drop-shadow(0 0 12px rgba(239, 68, 68, .95)); }
        .sld-ring-spin { transform-origin: 150px 150px; animation: sld-spin 24s linear infinite; }
        @keyframes sld-spin { to { transform: rotate(360deg); } }

        .sld-readout {
            position: absolute; left: 0; right: 0; top: 50%;
            text-align: center; transform: translateY(-4%);
            pointer-events: none;
        }
        .sld-speed {
            font-family: 'Orbitron', monospace; font-weight: 900;
            font-size: clamp(44px, 6.4vw, 76px); line-height: 1;
            text-shadow: 0 0 22px rgba(34, 211, 238, .6);
            transition: color .25s, text-shadow .25s;
        }
        .sld-gauge-wrap.is-limited .sld-speed { color: #ffd7d7; text-shadow: 0 0 24px rgba(239, 68, 68, .85); }
        .sld-unit { font-size: 12px; letter-spacing: .4em; color: var(--muted); margin-top: 4px; }
        .sld-status {
            margin-top: 10px; display: inline-flex; align-items: center; gap: 8px;
            font-size: 11px; letter-spacing: .2em; text-transform: uppercase;
            padding: 5px 12px; border-radius: 999px;
            border: 1px solid rgba(34, 211, 238, .35); color: var(--cyan);
            background: rgba(34, 211, 238, .08); transition: all .25s;
        }
        .sld-status i { width: 7px; height: 7px; border-radius: 50%; background: currentColor; animation: sld-blink 1s infinite; }
        .sld-gauge-wrap.is-limited .sld-status { color: #ff8a8a; border-color: rgba(239, 68, 68, .6); background: rgba(239, 68, 68, .12); }
        @keyframes sld-blink { 50% { opacity: .25; } }

        /* Speed limit road-sign */
        .sld-sign {
            position: absolute; right: -4%; top: 4%;
            width: 92px; height: 92px; border-radius: 50%;
            background: #fff; border: 9px solid var(--red);
            display: grid; place-items: center;
            font-family: 'Orbitron', sans-serif; font-weight: 900; font-size: 30px; color: #0b0f19;
            box-shadow: 0 0 0 3px rgba(255, 255, 255, .06), 0 0 30px rgba(239, 68, 68, .55);
            animation: sld-sign-pulse 2.2s ease-in-out infinite;
        }
        .sld-sign small {
            position: absolute; bottom: -26px; left: 50%; transform: translateX(-50%);
            white-space: nowrap; font: 600 10px 'Inter', sans-serif; letter-spacing: .22em; color: var(--muted);
        }
        @keyframes sld-sign-pulse { 0%, 100% { box-shadow: 0 0 0 3px rgba(255,255,255,.06), 0 0 24px rgba(239,68,68,.45); } 50% { box-shadow: 0 0 0 3px rgba(255,255,255,.06), 0 0 46px rgba(239,68,68,.85); } }

        .sld-copy { position: relative; z-index: 3; text-align: center; margin-top: 26px; max-width: 520px; }
        .sld-copy h2 { font-family: 'Orbitron', sans-serif; font-size: clamp(20px, 2.2vw, 28px); margin: 0 0 8px; letter-spacing: .06em; }
        .sld-copy h2 span { background: linear-gradient(90deg, var(--cyan), var(--blue)); -webkit-background-clip: text; background-clip: text; color: transparent; }
        .sld-copy p { margin: 0; color: var(--muted); font-size: 14px; line-height: 1.6; }

        .sld-chips { position: relative; z-index: 3; display: flex; flex-wrap: wrap; gap: 10px; justify-content: center; margin-top: 18px; }
        .sld-chip {
            display: inline-flex; align-items: center; gap: 8px; font-size: 12px; color: #bcd0ea;
            padding: 7px 12px; border-radius: 10px; border: 1px solid var(--line);
            background: rgba(255, 255, 255, .03); backdrop-filter: blur(6px);
        }
        .sld-chip svg { width: 15px; height: 15px; color: var(--cyan); }

        /* Moving road */
        .sld-road {
            position: absolute; left: 0; right: 0; bottom: 0; height: 42%; z-index: 1;
            perspective: 420px; perspective-origin: 50% 0%;
            -webkit-mask-image: linear-gradient(to top, #000 35%, transparent 100%);
                    mask-image: linear-gradient(to top, #000 35%, transparent 100%);
        }
        .sld-plane {
            position: absolute; left: -60%; right: -60%; top: 0; bottom: -40%;
            transform-origin: 50% 0%; transform: rotateX(62deg);
            background: linear-gradient(180deg, #0a1424, #050810);
        }
        .sld-plane::before { /* center dashes */
            content: ''; position: absolute; left: 50%; top: 0; bottom: 0; width: 14px; margin-left: -7px;
            background: repeating-linear-gradient(180deg, var(--amber) 0 70px, transparent 70px 140px);
            box-shadow: 0 0 14px rgba(245, 158, 11, .6);
            animation: sld-road 1s linear infinite;
        }
        .sld-plane::after { /* side lines + grid */
            content: ''; position: absolute; inset: 0;
            background:
                linear-gradient(90deg, transparent calc(50% - 360px), var(--cyan) calc(50% - 358px), var(--cyan) calc(50% - 352px), transparent calc(50% - 350px)),
                linear-gradient(90deg, transparent calc(50% + 350px), var(--cyan) calc(50% + 352px), var(--cyan) calc(50% + 358px), transparent calc(50% + 360px)),
                repeating-linear-gradient(180deg, rgba(34, 211, 238, .12) 0 2px, transparent 2px 70px);
            animation: sld-grid 1s linear infinite;
            filter: drop-shadow(0 0 6px rgba(34, 211, 238, .7));
        }
        @keyframes sld-road { to { background-position-y: 140px; } }
        @keyframes sld-grid { to { background-position: 0 0, 0 0, 0 70px; } }

        .sld-streaks { position: absolute; inset: 0; z-index: 2; pointer-events: none; overflow: hidden; }
        .sld-streak {
            position: absolute; bottom: -10%; width: 2px; height: 90px; border-radius: 2px;
            background: linear-gradient(to top, transparent, var(--cyan));
            opacity: 0; animation: sld-streak var(--t, 3s) linear infinite; animation-delay: var(--d, 0s);
        }
        @keyframes sld-streak { 0% { transform: translateY(0); opacity: 0; } 15% { opacity: .8; } 100% { transform: translateY(-120vh); opacity: 0; } }

        /* ============ CINEMATIC ROAD SCENE (canvas) ============ */
        .sld-scene {
            position: absolute; left: 0; bottom: 0; width: 100%; height: 38%; z-index: 2; pointer-events: none; display: block;
            -webkit-mask-image: linear-gradient(to bottom, transparent 0, #000 16%);
                    mask-image: linear-gradient(to bottom, transparent 0, #000 16%);
        }

        /* ============ RIGHT : LOGIN PANEL ============ */
        .sld-panel {
            position: relative; display: grid; place-items: center; padding: 32px 20px;
            background:
                radial-gradient(ellipse 70% 50% at 50% 0%, rgba(59, 130, 246, .16), transparent 70%),
                #060a13;
        }
        .sld-panel::before { /* grid bg */
            content: ''; position: absolute; inset: 0; pointer-events: none;
            background-image: linear-gradient(var(--line) 1px, transparent 1px), linear-gradient(90deg, var(--line) 1px, transparent 1px);
            background-size: 44px 44px; opacity: .25;
            -webkit-mask-image: radial-gradient(ellipse at center, #000 20%, transparent 70%);
                    mask-image: radial-gradient(ellipse at center, #000 20%, transparent 70%);
        }

        .sld-card {
            position: relative; width: 100%; max-width: 430px; padding: 36px 32px 28px;
            border-radius: 20px; overflow: hidden;
            background: linear-gradient(160deg, rgba(18, 27, 46, .88), rgba(8, 13, 24, .92));
            border: 1px solid rgba(34, 211, 238, .22);
            backdrop-filter: blur(14px);
            box-shadow: 0 30px 80px rgba(0, 0, 0, .6), 0 0 60px rgba(34, 211, 238, .08), inset 0 1px 0 rgba(255, 255, 255, .06);
        }
        .sld-card::before { /* scan line */
            content: ''; position: absolute; left: 0; right: 0; top: -30%; height: 30%;
            background: linear-gradient(180deg, transparent, rgba(34, 211, 238, .1), transparent);
            animation: sld-scan 5s linear infinite; pointer-events: none;
        }
        @keyframes sld-scan { to { top: 130%; } }
        .sld-corner { position: absolute; width: 16px; height: 16px; border-color: var(--cyan); border-style: solid; opacity: .8; }
        .sld-corner.tl { top: 10px; left: 10px; border-width: 2px 0 0 2px; }
        .sld-corner.tr { top: 10px; right: 10px; border-width: 2px 2px 0 0; }
        .sld-corner.bl { bottom: 10px; left: 10px; border-width: 0 0 2px 2px; }
        .sld-corner.br { bottom: 10px; right: 10px; border-width: 0 2px 2px 0; }

        .sld-head { text-align: center; margin-bottom: 26px; }
        .sld-badge {
            width: 62px; height: 62px; margin: 0 auto 14px; border-radius: 18px; display: grid; place-items: center;
            background: linear-gradient(135deg, rgba(34, 211, 238, .22), rgba(59, 130, 246, .12));
            border: 1px solid rgba(34, 211, 238, .45);
            box-shadow: 0 0 30px rgba(34, 211, 238, .3), inset 0 0 16px rgba(34, 211, 238, .15);
            animation: sld-badge 3s ease-in-out infinite;
        }
        @keyframes sld-badge { 50% { box-shadow: 0 0 46px rgba(34, 211, 238, .55), inset 0 0 20px rgba(34, 211, 238, .25); } }
        .sld-badge svg { width: 30px; height: 30px; color: var(--cyan); }
        .sld-head h1 { margin: 0; font-family: 'Orbitron', sans-serif; font-size: 22px; letter-spacing: .08em; }
        .sld-head p { margin: 8px 0 0; font-size: 13px; color: var(--muted); }

        .sld-form { display: flex; flex-direction: column; gap: 18px; }
        .sld-label { display: block; font-size: 11px; letter-spacing: .18em; text-transform: uppercase; color: #9db3d0; margin-bottom: 7px; font-weight: 600; }
        .sld-field { position: relative; }
        .sld-field > svg.ico { position: absolute; left: 14px; top: 50%; transform: translateY(-50%); width: 18px; height: 18px; color: #6b819f; transition: color .2s; pointer-events: none; }
        .sld-input {
            width: 100%; box-sizing: border-box; height: 48px; padding: 0 44px 0 44px; border-radius: 12px;
            background: rgba(255, 255, 255, .04); border: 1px solid rgba(148, 163, 184, .22);
            color: var(--text); font-size: 14px; outline: none; transition: border-color .2s, box-shadow .2s, background .2s;
        }
        .sld-input::placeholder { color: #55687f; }
        .sld-input:focus { border-color: var(--cyan); background: rgba(34, 211, 238, .06); box-shadow: 0 0 0 3px rgba(34, 211, 238, .15), 0 0 22px rgba(34, 211, 238, .12); }
        .sld-field:focus-within > svg.ico { color: var(--cyan); }
        .sld-input.has-error { border-color: var(--red); }
        .sld-error { margin: 6px 0 0; font-size: 12px; color: #ff8b8b; }
        .sld-eye {
            position: absolute; right: 8px; top: 50%; transform: translateY(-50%); width: 34px; height: 34px;
            display: grid; place-items: center; background: none; border: 0; border-radius: 8px; color: #6b819f; cursor: pointer;
        }
        .sld-eye:hover { color: var(--cyan); background: rgba(255, 255, 255, .05); }
        .sld-eye svg { width: 18px; height: 18px; }

        .sld-row { display: flex; align-items: center; justify-content: space-between; font-size: 13px; }
        .sld-check { display: inline-flex; align-items: center; gap: 9px; cursor: pointer; color: #b3c4dc; user-select: none; }
        .sld-check input { position: absolute; opacity: 0; }
        .sld-check .box {
            width: 18px; height: 18px; border-radius: 5px; border: 1px solid rgba(148, 163, 184, .4);
            display: grid; place-items: center; transition: all .2s;
        }
        .sld-check .box svg { width: 12px; height: 12px; color: #04121a; opacity: 0; transform: scale(.5); transition: all .2s; }
        .sld-check input:checked + .box { background: var(--cyan); border-color: var(--cyan); box-shadow: 0 0 12px rgba(34, 211, 238, .6); }
        .sld-check input:checked + .box svg { opacity: 1; transform: scale(1); }
        .sld-check input:focus-visible + .box { outline: 2px solid var(--cyan); outline-offset: 2px; }
        .sld-link { color: var(--cyan); text-decoration: none; }
        .sld-link:hover { text-decoration: underline; }

        .sld-btn {
            position: relative; overflow: hidden; height: 50px; border: 0; border-radius: 12px; cursor: pointer;
            font: 700 14px 'Inter', sans-serif; letter-spacing: .14em; text-transform: uppercase; color: #02131c;
            background: linear-gradient(90deg, var(--cyan), var(--blue));
            box-shadow: 0 10px 30px rgba(34, 211, 238, .3);
            display: inline-flex; align-items: center; justify-content: center; gap: 10px;
            transition: transform .15s, box-shadow .2s;
        }
        .sld-btn:hover { transform: translateY(-1px); box-shadow: 0 14px 38px rgba(34, 211, 238, .45); }
        .sld-btn:active { transform: translateY(1px); }
        .sld-btn::after { content: ''; position: absolute; top: 0; bottom: 0; width: 60px; left: -80px; background: linear-gradient(90deg, transparent, rgba(255, 255, 255, .55), transparent); transform: skewX(-20deg); animation: sld-shine 3.2s ease-in-out infinite; }
        @keyframes sld-shine { 0%, 60% { left: -80px; } 100% { left: 120%; } }
        .sld-btn svg { width: 18px; height: 18px; }
        .sld-btn .spin { display: none; width: 18px; height: 18px; border: 2px solid rgba(2, 19, 28, .3); border-top-color: #02131c; border-radius: 50%; animation: sld-rot .7s linear infinite; }
        .sld-btn.is-loading { pointer-events: none; opacity: .85; }
        .sld-btn.is-loading .spin { display: inline-block; }
        .sld-btn.is-loading .arrow { display: none; }
        @keyframes sld-rot { to { transform: rotate(360deg); } }

        .sld-foot { margin-top: 22px; padding-top: 16px; border-top: 1px solid var(--line); display: flex; justify-content: center; align-items: center; gap: 8px; font-size: 11px; color: #6f86a5; letter-spacing: .08em; }
        .sld-foot svg { width: 14px; height: 14px; color: var(--green); }

        .sld-alert { margin-bottom: 16px; font-size: 13px; }

        /* entry animation */
        .sld-rise { opacity: 0; transform: translateY(16px); animation: sld-rise .7s cubic-bezier(.2, .8, .2, 1) forwards; animation-delay: var(--d, 0s); }
        @keyframes sld-rise { to { opacity: 1; transform: none; } }

        /* ============ RESPONSIVE ============ */
        @media (max-width: 1023px) {
            .sld-stage { grid-template-columns: 1fr; }
            .sld-hero { display: none; }
            .sld-panel { min-height: 100vh; }
            .sld-mini-brand { display: flex !important; }
        }
        .sld-mini-brand { display: none; align-items: center; justify-content: center; gap: 10px; margin-bottom: 18px; font-family: 'Orbitron', sans-serif; letter-spacing: .12em; font-size: 13px; color: var(--muted); }

        @media (max-height: 820px) { .sld-scene { height: 33%; } }
        @media (max-height: 760px) { .sld-copy p { display: none; } }

        @media (prefers-reduced-motion: reduce) {
            *, *::before, *::after { animation-duration: .001s !important; animation-iteration-count: 1 !important; }
        }
    </style>
    @endverbatim
</head>

<body class="sld-body">
<div class="sld-stage">

    {{-- ================= LEFT : CINEMATIC HERO ================= --}}
    <section class="sld-hero" aria-hidden="true">
        <div class="sld-stars" id="sldStars"></div>

        <div class="sld-brand sld-rise">
            <div class="sld-brand-mark">
                <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="#22d3ee" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3l8 3v6c0 4.5-3.2 8-8 9-4.8-1-8-4.5-8-9V6l8-3z"/><path d="M12 8v4l3 2"/></svg>
            </div>
            <div>
                <div class="sld-brand-name">{{ config('app.name') }}</div>
                <div class="sld-brand-sub">SLD · Control Panels</div>
            </div>
        </div>

        {{-- Animated speedometer --}}
        <div class="sld-gauge-wrap sld-rise" style="--d:.15s" id="sldGaugeWrap">
            <svg class="sld-gauge" id="sldGauge" viewBox="0 0 300 300">
                <defs>
                    <linearGradient id="gArc" x1="0" y1="1" x2="1" y2="0">
                        <stop offset="0%" stop-color="#22d3ee"/>
                        <stop offset="60%" stop-color="#3b82f6"/>
                        <stop offset="100%" stop-color="#a855f7"/>
                    </linearGradient>
                    <radialGradient id="gFace" cx="50%" cy="50%" r="50%">
                        <stop offset="0%" stop-color="#0d1a30"/>
                        <stop offset="100%" stop-color="#050913"/>
                    </radialGradient>
                </defs>

                <circle cx="150" cy="150" r="146" fill="url(#gFace)" stroke="rgba(34,211,238,.25)" stroke-width="1.5"/>
                <g class="sld-ring-spin">
                    <circle cx="150" cy="150" r="140" fill="none" stroke="rgba(34,211,238,.35)" stroke-width="1" stroke-dasharray="2 10"/>
                </g>

                {{-- background arc --}}
                <path d="M46.08 210 A120 120 0 1 1 253.92 210" fill="none" stroke="rgba(148,163,184,.14)" stroke-width="12" stroke-linecap="round"/>
                {{-- progress arc --}}
                <path id="sldArc" class="glow" d="M46.08 210 A120 120 0 1 1 253.92 210" fill="none" stroke="url(#gArc)" stroke-width="12" stroke-linecap="round" stroke-dasharray="502.65" stroke-dashoffset="502.65"/>

                {{-- ticks (JS se banenge) --}}
                <g id="sldTicks"></g>

                {{-- limit marker --}}
                <g id="sldLimit">
                    <line x1="150" y1="22" x2="150" y2="42" stroke="#ef4444" stroke-width="4" stroke-linecap="round"/>
                    <path d="M144 14 L156 14 L150 24 Z" fill="#ef4444"/>
                </g>

                {{-- needle --}}
                <g id="sldNeedle">
                    <line x1="150" y1="150" x2="150" y2="48" stroke="#fff" stroke-width="3" stroke-linecap="round" class="glow"/>
                    <line x1="150" y1="150" x2="150" y2="178" stroke="#fff" stroke-width="3" stroke-linecap="round" opacity=".5"/>
                </g>
                <circle cx="150" cy="150" r="9" fill="#0b1426" stroke="#22d3ee" stroke-width="2.5"/>
                <circle cx="150" cy="150" r="3" fill="#22d3ee"/>
            </svg>

            <div class="sld-readout">
                <div class="sld-speed" id="sldSpeed">0</div>
                <div class="sld-unit">KM/H</div>
                <div class="sld-status"><i></i><span id="sldStatus">Monitoring</span></div>
            </div>

            <div class="sld-sign">
                <span id="sldSign">80</span>
                <small>SPEED LIMIT</small>
            </div>
        </div>

        <div class="sld-copy sld-rise" style="--d:.3s">
            <h2>Control <span>Every Kilometre</span></h2>
            <p>{{ __('Set, monitor and enforce speed limits on every vehicle from one secure command centre.') }}</p>
        </div>

        <div class="sld-chips sld-rise" style="--d:.45s">
            <span class="sld-chip"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 21s-7-6.2-7-11a7 7 0 0114 0c0 4.8-7 11-7 11z"/><circle cx="12" cy="10" r="2.5"/></svg>Live GPS Tracking</span>
            <span class="sld-chip"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 9v4m0 4h.01M10.3 3.9L2.4 18a2 2 0 001.7 3h15.8a2 2 0 001.7-3L13.7 3.9a2 2 0 00-3.4 0z"/></svg>Overspeed Alerts</span>
            <span class="sld-chip"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12a7 7 0 0114 0M8.5 12a3.5 3.5 0 017 0M12 12h.01M4 20h16"/></svg>Remote Limit Set</span>
        </div>

        <div class="sld-streaks" id="sldStreaks"></div>
        <canvas id="sldScene" class="sld-scene" aria-hidden="true"></canvas>
    </section>

    {{-- ================= RIGHT : LOGIN ================= --}}
    <main class="sld-panel">
        <div class="sld-card sld-rise">
            <span class="sld-corner tl"></span><span class="sld-corner tr"></span>
            <span class="sld-corner bl"></span><span class="sld-corner br"></span>

            <div class="sld-mini-brand">
                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="#22d3ee" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3l8 3v6c0 4.5-3.2 8-8 9-4.8-1-8-4.5-8-9V6l8-3z"/><path d="M12 8v4l3 2"/></svg>
                {{ config('app.name') }} · SLD
            </div>

            <div class="sld-head">
                <div class="sld-badge">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 14l3.5-5"/><path d="M3.3 17a9.5 9.5 0 1117.4 0"/><circle cx="12" cy="14" r="1.2" fill="currentColor"/></svg>
                </div>
                <h1>{{ __('Log in to your account') }}</h1>
                <p>{{ __('Enter your email and password below to log in') }}</p>
            </div>

            <!-- Session Status -->
            <x-auth-session-status class="text-center sld-alert" :status="session('status')" />

            @if ($teamInvitation)
                <div class="sld-alert">
                    <x-team-invitation-alert :invitation="$teamInvitation" :action="__('Log in')" />
                </div>
            @endif

            <form method="POST" action="{{ route('login.store') }}" class="sld-form" id="sldForm">
                @csrf

                <!-- Email Address -->
                <div class="sld-rise" style="--d:.2s">
                    <label class="sld-label" for="email">{{ __('Email address') }}</label>
                    <div class="sld-field">
                        <svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 7l9 6 9-6"/></svg>
                        <input id="email" name="email" type="email" class="sld-input @error('email') has-error @enderror"
                               value="{{ old('email') }}" required autofocus autocomplete="email" placeholder="email@example.com">
                    </div>
                    @error('email') <p class="sld-error">{{ $message }}</p> @enderror
                </div>

                <!-- Password -->
                <div class="sld-rise" style="--d:.3s">
                    <label class="sld-label" for="password">{{ __('Password') }}</label>
                    <div class="sld-field">
                        <svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V8a4 4 0 118 0v3"/></svg>
                        <input id="password" name="password" type="password" class="sld-input @error('password') has-error @enderror"
                               required autocomplete="current-password" placeholder="{{ __('Password') }}">
                        <button type="button" class="sld-eye" id="sldEye" aria-label="Show / hide password">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg>
                        </button>
                    </div>
                    @error('password') <p class="sld-error">{{ $message }}</p> @enderror
                </div>

                <!-- Remember + Forgot -->
                <div class="sld-row sld-rise" style="--d:.4s">
                    <label class="sld-check">
                        <input type="checkbox" name="remember" @checked(old('remember'))>
                        <span class="box"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3.5" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12l5 5 9-10"/></svg></span>
                        {{ __('Remember me') }}
                    </label>

                    @if (Route::has('password.request'))
                        <a class="sld-link" href="{{ route('password.request') }}" wire:navigate>{{ __('Forgot your password?') }}</a>
                    @endif
                </div>

                <button type="submit" class="sld-btn sld-rise" style="--d:.5s" id="sldBtn" data-test="login-button">
                    <span class="spin"></span>
                    <span id="sldBtnText">{{ __('Log in') }}</span>
                    <svg class="arrow" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
                </button>
            </form>

            <div class="sld-foot">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3l8 3v6c0 4.5-3.2 8-8 9-4.8-1-8-4.5-8-9V6l8-3z"/><path d="M9 12l2 2 4-4"/></svg>
                SECURE · ENCRYPTED SESSION
            </div>
        </div>
    </main>
</div>

@verbatim
<script>
(function () {
    // ---------- Password show/hide ----------
    var eye = document.getElementById('sldEye');
    var pwd = document.getElementById('password');
    if (eye && pwd) {
        eye.addEventListener('click', function () {
            pwd.type = pwd.type === 'password' ? 'text' : 'password';
            eye.style.color = pwd.type === 'text' ? '#22d3ee' : '';
        });
    }

    // ---------- Submit pe loading state ----------
    var form = document.getElementById('sldForm');
    var btn = document.getElementById('sldBtn');
    if (form && btn) {
        form.addEventListener('submit', function () {
            btn.classList.add('is-loading');
            document.getElementById('sldBtnText').textContent = 'Authenticating…';
        });
    }

    // ---------- Hero elements ----------
    var gauge = document.getElementById('sldGauge');
    if (!gauge) return;

    // ===================== CINEMATIC ROAD SCENE (Canvas 2D, perspective) =====================
    // Road + traffic ek hi camera se project hote hain, isliye perspective asli lagta hai
    function initScene(S) {
        var cv = document.getElementById('sldScene');
        if (!cv || !cv.getContext) return null;
        var ctx = cv.getContext('2d');
        var W = 1, H = 1, DPR = 1, CX = 0, Y0 = 0, F = 1;
        var CAMH = 3.4, CAMX = 1.8, ZH = 16;
        var HAZE = [8, 17, 31];
        var T = 0, scroll = 0, V = null, rnd = Math.random;

        function clamp(v, a, b) { return v < a ? a : (v > b ? b : v); }
        function resize() {
            var r = cv.getBoundingClientRect();
            DPR = Math.min(window.devicePixelRatio || 1, 2);
            W = Math.max(1, r.width); H = Math.max(1, r.height);
            cv.width = Math.round(W * DPR); cv.height = Math.round(H * DPR);
            CX = W * 0.5; Y0 = H * 0.30;
            F = (H * 0.6 / CAMH) * ZH;
        }
        function P(x, y, z) { var k = F / z; return [CX + (x - CAMX) * k, Y0 + (CAMH - y) * k]; }
        function K(c, k, a) {
            var f = V ? V.fog : 0;
            var r = Math.min(255, c[0] * k) * (1 - f) + HAZE[0] * f;
            var g = Math.min(255, c[1] * k) * (1 - f) + HAZE[1] * f;
            var b = Math.min(255, c[2] * k) * (1 - f) + HAZE[2] * f;
            return 'rgba(' + (r | 0) + ',' + (g | 0) + ',' + (b | 0) + ',' + (a == null ? 1 : a) + ')';
        }
        function pt(p) { return P(V.x + p[0], p[1] + V.bob, V.z + p[2]); }
        function sc() { return F / V.z; }
        function path(pts) {
            ctx.beginPath();
            for (var i = 0; i < pts.length; i++) { var q = pt(pts[i]); if (i) ctx.lineTo(q[0], q[1]); else ctx.moveTo(q[0], q[1]); }
            ctx.closePath();
        }
        function bounds(pts) {
            var b = { u0: 1e9, u1: -1e9, v0: 1e9, v1: -1e9 };
            for (var i = 0; i < pts.length; i++) {
                var q = pt(pts[i]);
                if (q[0] < b.u0) b.u0 = q[0]; if (q[0] > b.u1) b.u1 = q[0];
                if (q[1] < b.v0) b.v0 = q[1]; if (q[1] > b.v1) b.v1 = q[1];
            }
            return b;
        }
        function stops(g, st) { for (var i = 0; i < st.length; i++) g.addColorStop(st[i][0], st[i][1]); return g; }
        function vg(pts, st) { var b = bounds(pts); return stops(ctx.createLinearGradient(0, b.v0, 0, b.v1 + 0.01), st); }
        function hg(pts, st) { var b = bounds(pts); return stops(ctx.createLinearGradient(b.u0, 0, b.u1 + 0.01, 0), st); }
        function zg(x, y, z0, z1, st) {
            var a = pt([x, y, z0]), b = pt([x, y, z1]);
            return stops(ctx.createLinearGradient(a[0], a[1], b[0] + 0.01, b[1] + 0.01), st);
        }
        function rectZ(x0, x1, y0, y1, z) { return [[x0, y0, z], [x1, y0, z], [x1, y1, z], [x0, y1, z]]; }
        function rectX(x, y0, y1, z0, z1) { return [[x, y0, z0], [x, y0, z1], [x, y1, z1], [x, y1, z0]]; }
        function rectY(y, x0, x1, z0, z1) { return [[x0, y, z0], [x1, y, z0], [x1, y, z1], [x0, y, z1]]; }
        function rr(x0, x1, y0, y1, z, r) {
            var p = [], n = 3, cs = [[x1 - r, y1 - r, 0], [x0 + r, y1 - r, 90], [x0 + r, y0 + r, 180], [x1 - r, y0 + r, 270]];
            for (var c = 0; c < 4; c++) for (var i = 0; i <= n; i++) {
                var a = (cs[c][2] + i * 90 / n) * Math.PI / 180;
                p.push([cs[c][0] + Math.cos(a) * r, cs[c][1] + Math.sin(a) * r, z]);
            }
            return p;
        }
        // wet-road reflection: polygon ulta hokar road ke neeche, distance ke saath fade
        function mirror(pts, c) {
            var g = stops(ctx.createLinearGradient(0, V.gv, 0, V.gv + V.hp * 0.9), [[0, K(c, 0.9, 0.17)], [1, K(c, 0.9, 0)]]);
            ctx.beginPath();
            for (var i = 0; i < pts.length; i++) {
                var q = P(V.x + pts[i][0], -pts[i][1], V.z + pts[i][2]);
                if (i) ctx.lineTo(q[0], q[1]); else ctx.moveTo(q[0], q[1]);
            }
            ctx.closePath(); ctx.fillStyle = g; ctx.fill();
        }
        function face(pts, fill, mc) {
            path(pts); ctx.fillStyle = fill; ctx.fill();
            if (mc && V.refl) mirror(pts, mc);
        }
        function line(a, b, style, w) {
            var p = pt(a), q = pt(b);
            ctx.beginPath(); ctx.moveTo(p[0], p[1]); ctx.lineTo(q[0], q[1]);
            ctx.strokeStyle = style; ctx.lineWidth = Math.max(0.4, w); ctx.stroke();
        }
        function disc(cx, cy, r, z, fill) {
            var q = pt([cx, cy, z]), s = F / (V.z + z);
            ctx.beginPath(); ctx.arc(q[0], q[1], Math.max(0.3, r * s), 0, 6.2832);
            ctx.fillStyle = fill; ctx.fill();
        }
        function text(str, cx, cy, z, size, color, weight, style) {
            var q = pt([cx, cy, z]), px = size * F / (V.z + z);
            if (px < 3) return;
            ctx.font = (style || '') + ' ' + (weight || 700) + ' ' + px.toFixed(1) + 'px Inter, Arial, sans-serif';
            ctx.textAlign = 'center'; ctx.textBaseline = 'middle'; ctx.fillStyle = color;
            ctx.fillText(str, q[0], q[1]);
        }
        function shadow(hw, z0, z1) {
            ctx.save();
            ctx.shadowColor = 'rgba(0,0,0,.9)'; ctx.shadowBlur = Math.max(3, sc() * 0.35);
            ctx.fillStyle = 'rgba(0,0,0,.6)';
            path([[-hw, 0, z0], [hw, 0, z0], [hw, 0, z1], [-hw, 0, z1]]); ctx.fill();
            ctx.restore();
        }
        function tyre(x0, x1, hgt, z) {
            var p = rectZ(x0, x1, 0, hgt, z), c = [20, 22, 27];
            face(p, vg(p, [[0, K(c, 1.7)], [1, K(c, 0.6)]]));
            var n = 6, s = sc();
            for (var i = 1; i < n; i++) line([x0, hgt * i / n, z], [x1, hgt * i / n, z], 'rgba(0,0,0,.5)', s * 0.012);
        }
        function tape(x0, x1, y0, y1, z) {
            var n = Math.max(2, Math.round((x1 - x0) / 0.22));
            for (var i = 0; i < n; i++) {
                var a = x0 + (x1 - x0) * i / n, b = x0 + (x1 - x0) * (i + 1) / n;
                face(rectZ(a, b, y0, y1, z), i % 2 ? K([232, 234, 238], 0.85 * V.lit) : K([196, 24, 38], 0.9));
            }
        }
        function tapeX(x, y0, y1, z0, z1) {
            var n = Math.max(2, Math.round((z1 - z0) / 0.5));
            for (var i = 0; i < n; i++) {
                var a = z0 + (z1 - z0) * i / n, b = z0 + (z1 - z0) * (i + 1) / n;
                face(rectX(x, y0, y1, a, b), i % 2 ? K([232, 234, 238], 0.6) : K([196, 24, 38], 0.65));
            }
        }
        // tail light: dark housing + red lens + LED bar, glow baad me flush hota hai
        function tailLamp(x0, x1, y0, y1, z, rad) {
            var h = rr(x0, x1, y0, y1, z, Math.min(rad, (y1 - y0) / 2.2));
            face(h, K([22, 6, 8], 1));
            var l = rr(x0 + 0.015, x1 - 0.015, y0 + 0.015, y1 - 0.015, z - 0.005, Math.min(rad, (y1 - y0) / 2.4));
            var b = V.brake ? 1 : 0.62;
            face(l, hg(l, [[0, K([120, 8, 16], 1)], [0.5, K([255, 40, 52], b * 1.1)], [1, K([140, 10, 20], 1)]]));
            var my = (y0 + y1) / 2;
            line([x0 + 0.04, my, z - 0.01], [x1 - 0.04, my, z - 0.01], K([255, 190, 190], 1, 0.6 * b), sc() * 0.014);
            V.lamps.push([(x0 + x1) / 2, my, z, Math.max(0.1, (y1 - y0) * 0.7), [255, 36, 48], b]);
        }
        // additive glow + wet-road streak
        function flushLamps() {
            var i, L, q, s, r, g, len, w, a, fv = 1 - V.fog * 0.6;
            ctx.save(); ctx.globalCompositeOperation = 'lighter';
            for (i = 0; i < V.lamps.length; i++) {
                L = V.lamps[i]; q = pt(L); s = F / (V.z + L[2]); r = L[3] * s; a = L[5] * fv;
                g = ctx.createRadialGradient(q[0], q[1], 0, q[0], q[1], r * 5);
                g.addColorStop(0, 'rgba(' + L[4][0] + ',' + L[4][1] + ',' + L[4][2] + ',' + (0.55 * a) + ')');
                g.addColorStop(1, 'rgba(' + L[4][0] + ',' + L[4][1] + ',' + L[4][2] + ',0)');
                ctx.fillStyle = g; ctx.fillRect(q[0] - r * 5, q[1] - r * 5, r * 10, r * 10);
                g = ctx.createRadialGradient(q[0], q[1], 0, q[0], q[1], r);
                g.addColorStop(0, 'rgba(255,235,235,' + (0.9 * a) + ')');
                g.addColorStop(1, 'rgba(255,60,70,0)');
                ctx.fillStyle = g; ctx.fillRect(q[0] - r, q[1] - r, r * 2, r * 2);
                if (V.refl && L[1] < 2) {
                    len = Math.min(110, (V.gv - q[1]) * 0.9 + 22); w = Math.max(2, r * 1.4);
                    g = ctx.createLinearGradient(0, V.gv, 0, V.gv + len);
                    g.addColorStop(0, 'rgba(' + L[4][0] + ',' + L[4][1] + ',' + L[4][2] + ',' + (0.32 * a) + ')');
                    g.addColorStop(1, 'rgba(' + L[4][0] + ',' + L[4][1] + ',' + L[4][2] + ',0)');
                    ctx.fillStyle = g; ctx.fillRect(q[0] - w / 2, V.gv, w, len);
                }
            }
            ctx.restore();
        }

        // ---------- MODEL: container truck / mini cargo truck ----------
        function modelBox() {
            var o = V.o, w = o.w / 2, y0 = o.y0, top = y0 + o.h, L = o.L, sd = V.sd, c = V.col, lit = V.lit, s = sc();
            var dk = [16, 18, 24], m, i, p, x;
            shadow(w + 0.3, -0.3, L + 0.5);
            // under-body darkness + bogie tyres
            p = rectZ(-w, w, y0 - 0.5, y0, 0.2); face(p, K(dk, 0.5));
            for (m = -1; m <= 1; m += 2) {
                tyre(Math.min(m * (w - 0.01), m * (w - 0.3)), Math.max(m * (w - 0.01), m * (w - 0.3)), o.ty, o.tz[0]);
                if (o.big) tyre(Math.min(m * (w - 0.34), m * (w - 0.63)), Math.max(m * (w - 0.34), m * (w - 0.63)), o.ty, o.tz[0]);
            }
            if (sd) {
                x = sd * w;
                for (i = 0; i < o.tz.length; i++) {
                    p = rectX(x, 0, o.ty, o.tz[i] - 0.5, o.tz[i] + 0.5);
                    face(p, zg(x, 0.5, o.tz[i] - 0.5, o.tz[i] + 0.5, [[0, K(dk, 1.6)], [1, K(dk, 0.7)]]));
                }
                // side panel
                p = rectX(x, y0, top, 0, L);
                face(p, zg(x, y0, 0, L, [[0, K(c, 0.72)], [0.45, K(c, 0.55)], [1, K(c, 0.34)]]), c);
                face(p, vg(p, [[0, 'rgba(255,255,255,.10)'], [0.4, 'rgba(0,0,0,0)'], [1, 'rgba(0,0,0,.45)']]));
                for (i = 0.4; i < L; i += 0.4) line([x, y0, i], [x, top, i], 'rgba(0,0,0,.09)', s * 0.01);
                if (o.big) {
                    p = rectX(x, y0 + 0.95, y0 + 1.5, 1.2, L - 1.2);
                    face(p, zg(x, 0, 1.2, L - 1.2, [[0, K([30, 78, 190], 0.75)], [1, K([20, 50, 140], 0.45)]]));
                    face(rectX(x, y0 + 0.9, y0 + 0.95, 1.2, L - 1.2), K([245, 158, 11], 0.6));
                    tapeX(x, y0 + 0.12, y0 + 0.24, 0.1, L - 0.1);
                }
                face(rectX(x, y0 - 0.4, y0, 0, L), K(dk, 0.7));
                line([x, y0, 0], [x, top, 0], 'rgba(34,211,238,.55)', s * 0.03);
            }
            // roof visible (low trucks)
            if (CAMH > top) face(rectY(top, -w, w, 0, L), vg(rectY(top, -w, w, 0, L), [[0, K(c, 1.1)], [1, K(c, 0.9)]]), c);
            // under-chassis rear + tail lamps
            if (o.big) {
                face(rectZ(-w, w, 0.82, y0, 0.05), K(dk, 0.6));
                for (m = -1; m <= 1; m += 2) {
                    var a = m * (w - 0.34), b = m * (w - 0.02);
                    tailLamp(Math.min(a, b), Math.max(a, b), 0.86, 1.22, 0.04, 0.04);
                }
            }
            // mud flaps
            for (m = -1; m <= 1; m += 2) {
                var fa = m * (o.big ? 0.62 : 0.5), fb = m * (w - 0.02), fp = rectZ(Math.min(fa, fb), Math.max(fa, fb), 0.1, o.big ? 0.86 : 0.55, 1.0);
                face(fp, K([14, 15, 18], 1)); face(rectZ(Math.min(fa, fb) + 0.03, Math.max(fa, fb) - 0.03, o.big ? 0.8 : 0.5, o.big ? 0.84 : 0.53, 0.99), K([225, 228, 235], 0.5));
            }
            // ---- rear face (doors) ----
            p = rectZ(-w, w, y0, top, 0);
            face(p, vg(p, [[0, K(c, 1.12 * lit)], [0.55, K(c, 0.92 * lit)], [1, K(c, 0.52 * lit)]]), c);
            // rain-grime streaks
            for (i = 0; i < V.grime.length; i++) {
                var gx = (V.grime[i] * 2 - 1) * (w - 0.1);
                line([gx, top - 0.05, 0], [gx, top - 0.5 - V.grime[i] * 1.4, 0], 'rgba(40,46,58,.16)', s * 0.03);
            }
            // rib texture
            for (x = -w + 0.14; x < w - 0.05; x += 0.16) line([x, y0 + 0.05, 0], [x, top - 0.05, 0], 'rgba(0,0,0,.07)', s * 0.012);
            // door outlines + split
            if (o.big) {
                for (m = -1; m <= 1; m += 2) {
                    var da = m * 0.06, db = m * (w - 0.1), q = rectZ(Math.min(da, db), Math.max(da, db), y0 + 0.14, top - 0.14, 0);
                    path(q); ctx.strokeStyle = 'rgba(0,0,0,.22)'; ctx.lineWidth = Math.max(0.5, s * 0.016); ctx.stroke();
                }
                line([0, y0, 0], [0, top, 0], 'rgba(20,24,32,.75)', s * 0.035);
                line([0.025, y0, 0], [0.025, top, 0], 'rgba(255,255,255,.35)', s * 0.01);
                // locking bars (chrome)
                var bars = [-1.0, -0.2, 0.2, 1.0];
                for (i = 0; i < 4; i++) {
                    var bp = rectZ(bars[i] - 0.03, bars[i] + 0.03, y0 + 0.1, top - 0.1, -0.03);
                    face(bp, hg(bp, [[0, K([70, 80, 96], lit)], [0.45, K([235, 240, 248], lit)], [1, K([60, 70, 86], lit)]]));
                    face(rectZ(bars[i] - 0.06, bars[i] + 0.06, y0 + 1.05, y0 + 1.14, -0.05), K([40, 46, 58], 1));
                    face(rectZ(bars[i] - 0.05, bars[i] + 0.05, top - 0.28, top - 0.2, -0.04), K([40, 46, 58], 1));
                    face(rectZ(bars[i] - 0.05, bars[i] + 0.05, y0 + 0.2, y0 + 0.28, -0.04), K([40, 46, 58], 1));
                }
                for (m = -1; m <= 1; m += 2) for (i = 0; i < 3; i++) face(rectZ(m * w - 0.025, m * w + 0.025, y0 + 0.4 + i * 0.95, y0 + 0.62 + i * 0.95, -0.02), K([30, 34, 44], 1));
                // brand band + wordmark
                var bb = rectZ(-w, w, y0 + 0.62, y0 + 0.92, -0.01);
                face(bb, hg(bb, [[0, K([24, 56, 160], 0.9 * lit)], [0.5, K([40, 96, 220], 0.95 * lit)], [1, K([20, 48, 140], 0.9 * lit)]]));
                face(rectZ(-w, w, y0 + 0.57, y0 + 0.61, -0.01), K([245, 158, 11], 0.9));
                text('EXPRESS CARGO', 0, y0 + 0.77, -0.02, 0.2, 'rgba(255,255,255,.95)', 800, 'italic');
                text('PAN INDIA LOGISTICS', 0, y0 + 1.5, -0.02, 0.085, K([40, 56, 84], 1), 700);
                // speed-limited sticker
                disc(0.72, y0 + 1.95, 0.17, -0.02, K([236, 238, 242], 1)); disc(0.72, y0 + 1.95, 0.135, -0.025, K([246, 248, 250], 1));
                ctx.save(); var sq = pt([0.72, y0 + 1.95, -0.02]); ctx.beginPath(); ctx.arc(sq[0], sq[1], 0.15 * F / V.z, 0, 6.2832); ctx.lineWidth = Math.max(0.8, 0.04 * F / V.z); ctx.strokeStyle = K([210, 28, 40], 1); ctx.stroke(); ctx.restore();
                text('80', 0.72, y0 + 1.95, -0.03, 0.15, K([14, 16, 22], 1), 900);
                tape(-w + 0.02, w - 0.02, y0 + 0.06, y0 + 0.16, -0.01);
                // roof edge + marker lights
                face(rectZ(-w, w, top - 0.12, top, -0.02), K([110, 120, 136], 0.9 * lit));
                for (i = -1; i <= 1; i++) { disc(i * 0.55, top - 0.06, 0.035, -0.03, K([255, 170, 40], 1.2)); V.lamps.push([i * 0.55, top - 0.06, -0.03, 0.06, [255, 160, 30], 0.5]); }
                // underride beam + number plate
                var ub = rectZ(-w + 0.05, w - 0.05, 0.5, 0.78, 0.38);
                face(ub, vg(ub, [[0, K([130, 140, 156], lit)], [1, K([36, 42, 54], lit)]]));
                tape(-w + 0.05, -w + 0.7, 0.54, 0.62, 0.37); tape(w - 0.7, w - 0.05, 0.54, 0.62, 0.37);
                face(rectZ(-0.27, 0.27, 0.55, 0.73, 0.35), K([246, 196, 24], 0.95 * lit));
                text(V.plate, 0, 0.64, 0.34, 0.1, 'rgba(15,15,15,.95)', 800);
            } else {
                // mini truck rear
                line([0, y0, 0], [0, top, 0], 'rgba(20,24,32,.7)', s * 0.03);
                face(rectZ(-w, w, y0 + 0.5, y0 + 0.75, -0.01), K(V.col2, 0.9 * lit));
                face(rectZ(-0.24, 0.24, y0 - 0.2, y0 - 0.05, 0.02), K([246, 196, 24], 0.95 * lit));
                for (m = -1; m <= 1; m += 2) tailLamp(Math.min(m * (w - 0.3), m * (w - 0.04)), Math.max(m * (w - 0.3), m * (w - 0.04)), y0 - 0.32, y0 - 0.02, 0.03, 0.03);
            }
            // sheen sweep on rear face
            var sw = ((T * 0.18 + V.ph) % 1.6) - 0.3, sx = -w + sw * o.w;
            if (sx > -w - 0.3 && sx < w) {
                ctx.save(); path(rectZ(-w, w, y0, top, 0)); ctx.clip();
                var sp = pt([sx, y0, 0]), sq2 = pt([sx + 0.5, top, 0]);
                var gg = stops(ctx.createLinearGradient(sp[0], 0, sq2[0], 0), [[0, 'rgba(255,255,255,0)'], [0.5, 'rgba(210,235,255,' + (0.16 * (1 - V.fog)) + ')'], [1, 'rgba(255,255,255,0)']]);
                ctx.fillStyle = gg; ctx.fillRect(sp[0] - 4, Math.min(sp[1], sq2[1]), sq2[0] - sp[0] + 8, Math.abs(sp[1] - sq2[1]));
                ctx.restore();
            }
            // mirror reflection of main box
            if (V.refl) mirror(rectZ(-w, w, y0, top, 0), c);
            if (V.refl && sd) mirror(rectX(sd * w, y0, top, 0, L), c);
        }

        // ---------- MODEL: tanker ----------
        function modelTanker() {
            var R = 1.2, cy = 2.15, L = 10, sd = V.sd, c = V.col, lit = V.lit, s = sc(), dk = [16, 18, 24], x, i, p;
            shadow(1.4, -0.3, L + 0.5);
            tyre(-1.27, -0.97, 1.0, 1.4); tyre(0.97, 1.27, 1.0, 1.4); tyre(-0.93, -0.63, 1.0, 1.4); tyre(0.63, 0.93, 1.0, 1.4);
            face(rectZ(-1.2, 1.2, 0.8, 1.0, 0.15), K(dk, 0.5));
            if (sd) {
                x = sd * R; p = rectX(x, cy - R, cy + R, 0, L);
                face(p, zg(x, cy, 0, L, [[0, K(c, 0.85)], [0.5, K(c, 0.6)], [1, K(c, 0.36)]]), c);
                face(p, vg(p, [[0, 'rgba(255,255,255,.18)'], [0.3, 'rgba(255,255,255,.0)'], [1, 'rgba(0,0,0,.5)']]));
                for (i = 1.4; i < L; i += 2.4) line([x, cy - R, i], [x, cy + R, i], 'rgba(0,0,0,.28)', s * 0.015);
                face(rectX(x, cy - 0.15, cy + 0.15, 0.6, L - 0.6), K([200, 40, 40], 0.7));
            }
            // top deck + manhole
            if (CAMH > cy + R) face(rectY(cy + R, -0.5, 0.5, 0, L), K(c, 1.1));
            // rear circular head
            var q = pt([0, cy, 0]), r = R * s, g = ctx.createRadialGradient(q[0] - r * 0.35, q[1] - r * 0.4, r * 0.1, q[0], q[1], r);
            g.addColorStop(0, K(c, 1.35 * lit)); g.addColorStop(0.6, K(c, 0.85 * lit)); g.addColorStop(1, K(c, 0.35 * lit));
            ctx.beginPath(); ctx.arc(q[0], q[1], r, 0, 6.2832); ctx.fillStyle = g; ctx.fill();
            ctx.lineWidth = Math.max(1, s * 0.05); ctx.strokeStyle = K([210, 218, 230], 0.6 * lit); ctx.stroke();
            if (V.refl) { var mg = stops(ctx.createLinearGradient(0, V.gv, 0, V.gv + V.hp * 0.6), [[0, K(c, 0.9, 0.16)], [1, K(c, 0.9, 0)]]); ctx.beginPath(); var mq = P(V.x, -cy, V.z); ctx.arc(mq[0], mq[1], r, 0, 6.2832); ctx.fillStyle = mg; ctx.fill(); }
            disc(0, cy + 0.55, 0.28, -0.04, K([60, 68, 82], lit)); disc(0, cy + 0.55, 0.2, -0.05, K([150, 160, 176], lit));
            disc(0, cy - 0.2, 0.55, -0.02, 'rgba(0,0,0,.08)');
            // ladder rails + rungs
            line([-0.32, 0.9, -0.04], [-0.32, 3.2, -0.04], K([30, 34, 44], 1), s * 0.04); line([0.32, 0.9, -0.04], [0.32, 3.2, -0.04], K([30, 34, 44], 1), s * 0.04);
            for (i = 1.0; i < 3.2; i += 0.28) line([-0.32, i, -0.05], [0.32, i, -0.05], K([60, 68, 82], 1), s * 0.02);
            // valve cabinet, bumper, plate, lamps
            face(rectZ(-0.6, 0.6, 0.85, 1.45, -0.1), K([40, 46, 58], lit)); face(rectZ(-0.55, 0.55, 0.9, 1.4, -0.12), K([70, 78, 94], lit));
            p = rectZ(-1.2, 1.2, 0.5, 0.78, 0.4); face(p, vg(p, [[0, K([130, 140, 156], lit)], [1, K([36, 42, 54], lit)]]));
            tape(-1.15, -0.5, 0.55, 0.64, 0.39); tape(0.5, 1.15, 0.55, 0.64, 0.39);
            face(rectZ(-0.27, 0.27, 0.56, 0.74, 0.37), K([246, 196, 24], 0.95 * lit)); text(V.plate, 0, 0.65, 0.36, 0.1, 'rgba(15,15,15,.95)', 800);
            tailLamp(-1.18, -0.82, 0.86, 1.2, 0.02, 0.04); tailLamp(0.82, 1.18, 0.86, 1.2, 0.02, 0.04);
            // hazard placard
            face(rectZ(-0.17, 0.17, cy - 0.95, cy - 0.61, -0.03), K([245, 158, 11], 0.95)); text('1203', 0, cy - 0.78, -0.04, 0.1, 'rgba(10,10,10,.9)', 800);
        }

        // ---------- MODEL: car (sedan / SUV / hatch), rear view ----------
        function modelCar() {
            var o = V.o, w = o.w / 2, c = V.col, lit = V.lit, s = sc(), dk = [14, 16, 20], m, i, p, x;
            var by = 0.42, bt = o.beltH, rt = o.roofH, cab = o.cabW / 2, gl = o.glassTop;
            shadow(w + 0.2, -0.2, o.L + 0.3);
            // tyres (rear)
            tyre(-w - 0.02, -w + 0.24, 0.68, 0.7); tyre(w - 0.24, w + 0.02, 0.68, 0.7);
            // side body
            if (V.sd) {
                x = V.sd * w;
                p = rectX(x, by, bt, 0, o.L);
                face(p, zg(x, bt, 0, o.L, [[0, K(c, 0.85)], [1, K(c, 0.42)]]), c);
                line([x, bt - 0.12, 0], [x, bt - 0.12, o.L], 'rgba(255,255,255,.22)', s * 0.012);
                // glasshouse side
                var gp = [[V.sd * cab, bt, 0.25], [V.sd * cab, bt, o.L * 0.8], [V.sd * (cab - 0.06), rt, o.L * 0.55], [V.sd * (cab - 0.06), rt, 0.45]];
                face(gp, K([14, 20, 32], 0.8));
                line([x, by, 0], [x, bt, 0], 'rgba(34,211,238,.5)', s * 0.02);
                for (i = 0; i < 2; i++) {
                    var wz = i ? o.L - 0.95 : 0.95, wp = rectX(x, 0.02, 0.66, wz - 0.36, wz + 0.36);
                    face(wp, K([12, 13, 17], 1));
                    face(rectX(x + V.sd * 0.01, 0.2, 0.48, wz - 0.2, wz + 0.2), K([120, 128, 142], 0.8));
                }
            }
            // roof / trunk deck (camera sees it from above)
            var dk2 = [[-w, bt, 0], [w, bt, 0], [w, bt, 0.9], [-w, bt, 0.9]];
            face(dk2, vg(dk2, [[0, K(c, 1.1)], [1, K(c, 0.95)]]), c);
            face(rectY(rt, -cab + 0.1, cab - 0.1, 0.4, o.L * 0.55), K(c, 0.95), c);
            // rear body shell
            var rb = rr(-w, w, by, bt, 0, 0.16);
            face(rb, vg(rb, [[0, K(c, 1.35 * lit)], [0.5, K(c, 1.0 * lit)], [1, K(c, 0.5 * lit)]]), c);
            // reflection line + trunk shut line
            line([-w + 0.1, bt - 0.16, -0.01], [w - 0.1, bt - 0.16, -0.01], 'rgba(255,255,255,.28)', s * 0.014);
            line([-w + 0.12, 0.68, -0.01], [w - 0.12, 0.68, -0.01], 'rgba(0,0,0,.28)', s * 0.012);
            // rear glass (slanted)
            var gg = [[-cab + 0.08, bt - 0.04, 0.06], [cab - 0.08, bt - 0.04, 0.06], [cab - 0.2, rt - 0.04, 0.5], [-cab + 0.2, rt - 0.04, 0.5]];
            face(gg, vg(gg, [[0, K([12, 18, 30], 1)], [1, K([34, 52, 82], 1)]]), [20, 30, 50]);
            line(pt(gg[3]).concat([]) && gg[3], gg[2], 'rgba(255,255,255,.16)', s * 0.012);
            // side mirrors
            for (m = -1; m <= 1; m += 2) face(rectZ(m * cab - 0.1 + (m > 0 ? 0.08 : -0.08), m * cab + 0.1 + (m > 0 ? 0.08 : -0.08), bt + 0.02, bt + 0.2, 0.8), K(c, 0.8));
            // 3rd brake light
            face(rectZ(-0.28, 0.28, rt - 0.12, rt - 0.06, 0.45), K([255, 50, 60], V.brake ? 1.3 : 0.7));
            if (V.brake) V.lamps.push([0, rt - 0.09, 0.45, 0.09, [255, 40, 50], 0.7]);
            // tail lamps (wraparound LED)
            if (o.tail === 'bar') {
                tailLamp(-w + 0.02, -0.14, bt - 0.34, bt - 0.12, -0.01, 0.04); tailLamp(0.14, w - 0.02, bt - 0.34, bt - 0.12, -0.01, 0.04);
                var lb = rectZ(-0.14, 0.14, bt - 0.26, bt - 0.2, -0.015); face(lb, K([255, 40, 52], (V.brake ? 1.1 : 0.7)));
            } else {
                tailLamp(-w + 0.02, -w + 0.4, bt - 0.45, bt - 0.1, -0.01, 0.05); tailLamp(w - 0.4, w - 0.02, bt - 0.45, bt - 0.1, -0.01, 0.05);
            }
            // plate + badge
            face(rectZ(-0.25, 0.25, 0.5, 0.67, -0.02), K([238, 240, 244], lit)); text(V.plate, 0, 0.585, -0.03, 0.085, 'rgba(14,14,18,.95)', 800);
            disc(0, bt - 0.12, 0.05, -0.02, K([200, 206, 216], lit));
            // bumper + diffuser + exhaust
            var bp = rr(-w + 0.02, w - 0.02, 0.2, 0.46, -0.04, 0.1);
            face(bp, vg(bp, [[0, K(c, 0.7)], [1, K(dk, 1.4)]]));
            face(rectZ(-0.5, 0.5, 0.22, 0.36, -0.05), K(dk, 0.9));
            for (m = -1; m <= 1; m += 2) { disc(m * 0.38, 0.28, 0.06, -0.06, K([30, 32, 38], 1)); disc(m * 0.38, 0.28, 0.04, -0.07, K([150, 156, 168], 1)); }
            // fog lamp
            V.lamps.push([0.7, 0.3, -0.06, 0.05, [255, 40, 50], 0.45 + (V.brake ? 0.2 : 0)]);
            if (V.refl) { mirror(rb, c); }
        }

        // ---------- MODEL: auto-rickshaw (tuk-tuk) ----------
        function modelAuto() {
            var w = 0.75, c = V.col, lit = V.lit, s = sc(), dk = [16, 18, 24], hh = 1.5;
            shadow(0.9, -0.2, 2.6);
            tyre(-0.12, 0.12, 0.62, 0.2);
            // canvas rear + body
            var body = rr(-w, w, 0.38, 1.35, 0, 0.35);
            face(body, vg(body, [[0, K([255, 214, 40], 1.25 * lit)], [1, K([240, 160, 10], 0.65 * lit)]]), [255, 200, 40]);
            var roof = rectY(1.95, -w + 0.08, w - 0.08, 0, 1.6);
            face(roof, K([25, 28, 34], 0.9));
            face(rectZ(-w + 0.05, w - 0.05, 1.3, 1.95, 0.02), vg(rectZ(-w + 0.05, w - 0.05, 1.3, 1.95, 0), [[0, K([36, 40, 50], 1.0)], [1, K([20, 22, 28], 1.0)]]));
            face(rectZ(-0.38, 0.38, 1.38, 1.72, -0.01), K([14, 20, 32], 0.9));
            tailLamp(-w + 0.06, -w + 0.3, 0.55, 0.9, -0.02, 0.04); tailLamp(w - 0.3, w - 0.06, 0.55, 0.9, -0.02, 0.04);
            face(rectZ(-0.22, 0.22, 0.46, 0.6, -0.03), K([246, 196, 24], lit)); text(V.plate, 0, 0.53, -0.04, 0.08, 'rgba(15,15,15,.95)', 800);
            if (V.sd) face(rectX(V.sd * w, 0.38, 1.4, 0, 1.6), zg(V.sd * w, 0.8, 0, 1.6, [[0, K([220, 170, 20], 0.7)], [1, K([120, 90, 8], 0.4)]]));
            if (V.refl) mirror(body, [255, 200, 40]);
        }

        // ======================= ENVIRONMENT =======================
        var skyline = [], bx = 0, bi, bw, wi;
        while (bx < 1) {
            bw = 0.012 + rnd() * 0.03;
            var bd = { x: bx, w: bw, h: rnd(), win: [] };
            for (wi = 0; wi < 14; wi++) bd.win.push([rnd(), rnd(), rnd() < 0.7 ? 0 : 1, rnd()]);
            skyline.push(bd); bx += bw + rnd() * 0.008;
        }
        var LANES = [-1.8, 1.8, 5.4], XL = -3.6, XR = 7.2, BAR = -4.3, RAIL = 7.9, PERIOD = 12;
        var onc = [];
        for (bi = 0; bi < 5; bi++) onc.push({ z: 40 + bi * 38 + rnd() * 20, x: bi % 2 ? -8.4 : -11.4, v: 26 + rnd() * 10 });

        function quad(a, b, c, d) {
            ctx.beginPath(); ctx.moveTo(a[0], a[1]); ctx.lineTo(b[0], b[1]); ctx.lineTo(c[0], c[1]); ctx.lineTo(d[0], d[1]); ctx.closePath();
        }
        function zfade(z, a0, z0, z1) { return a0 * (1 - clamp((z - z0) / (z1 - z0), 0, 1)); }

        function skylineDraw() {
            var g = ctx.createRadialGradient(CX, Y0, 0, CX, Y0, W * 0.75);
            g.addColorStop(0, 'rgba(34,211,238,.22)'); g.addColorStop(0.35, 'rgba(59,130,246,.10)'); g.addColorStop(1, 'rgba(0,0,0,0)');
            ctx.fillStyle = g; ctx.fillRect(0, 0, W, H);
            var i, j, b, x, w, h, wn;
            for (i = 0; i < skyline.length; i++) {
                b = skyline[i]; x = b.x * W; w = Math.max(3, b.w * W); h = (0.03 + 0.085 * b.h) * H;
                ctx.fillStyle = 'rgba(7,13,26,.96)'; ctx.fillRect(x, Y0 - h, w, h + 1);
                for (j = 0; j < b.win.length; j++) {
                    wn = b.win[j];
                    ctx.fillStyle = wn[2] ? 'rgba(245,190,90,' + (0.35 + 0.3 * Math.sin(T * 0.7 + wn[3] * 9)) + ')' : 'rgba(110,210,235,' + (0.3 + 0.25 * Math.sin(T * 0.5 + wn[3] * 7)) + ')';
                    ctx.fillRect(x + wn[0] * (w - 2), Y0 - h + 3 + wn[1] * (h - 6), 1.6, 1.6);
                }
            }
        }

        function roadDraw() {
            var g, z, za, zb, i, a, p, q, k;
            // ground
            g = ctx.createLinearGradient(0, Y0, 0, H);
            g.addColorStop(0, 'rgba(8,17,31,0)'); g.addColorStop(0.07, 'rgba(8,17,31,1)'); g.addColorStop(1, 'rgba(3,6,12,1)');
            ctx.fillStyle = g; ctx.fillRect(0, Y0, W, H - Y0);
            // asphalt
            g = ctx.createLinearGradient(0, Y0, 0, H);
            g.addColorStop(0, 'rgba(14,26,44,0)'); g.addColorStop(0.08, 'rgba(14,26,44,1)'); g.addColorStop(0.5, 'rgba(9,15,26,1)'); g.addColorStop(1, 'rgba(5,8,15,1)');
            ctx.fillStyle = g; quad(P(XL, 0, 400), P(XR, 0, 400), P(XR, 0, 11), P(XL, 0, 11)); ctx.fill();
            // wet sheen (sky reflection)
            ctx.save(); ctx.globalCompositeOperation = 'lighter';
            g = ctx.createLinearGradient(0, Y0, 0, H);
            g.addColorStop(0, 'rgba(34,211,238,0)'); g.addColorStop(0.12, 'rgba(34,211,238,.10)'); g.addColorStop(1, 'rgba(59,130,246,.03)');
            ctx.fillStyle = g; quad(P(0.2, 0, 400), P(3.4, 0, 400), P(3.4, 0, 11), P(0.2, 0, 11)); ctx.fill();
            ctx.restore();
            // edge lines (solid) : left amber, right white
            g = ctx.createLinearGradient(0, Y0, 0, H);
            g.addColorStop(0, 'rgba(245,158,11,0)'); g.addColorStop(0.15, 'rgba(245,158,11,.85)'); g.addColorStop(1, 'rgba(245,158,11,.95)');
            ctx.fillStyle = g; quad(P(XL + 0.1, 0, 400), P(XL + 0.3, 0, 400), P(XL + 0.3, 0, 11), P(XL + 0.1, 0, 11)); ctx.fill();
            g = ctx.createLinearGradient(0, Y0, 0, H);
            g.addColorStop(0, 'rgba(230,240,255,0)'); g.addColorStop(0.15, 'rgba(230,240,255,.8)'); g.addColorStop(1, 'rgba(230,240,255,.95)');
            ctx.fillStyle = g; quad(P(XR - 0.3, 0, 400), P(XR - 0.1, 0, 400), P(XR - 0.1, 0, 11), P(XR - 0.3, 0, 11)); ctx.fill();
            // dashed lane lines
            var off = scroll % PERIOD, lx = [0, 3.6], dash = 3.2;
            for (k = 0; k < 2; k++) for (z = 11 - off - PERIOD; z < 230; z += PERIOD) {
                za = Math.max(z, 11.5); zb = z + dash; if (zb <= 11.5) continue;
                a = zfade(za, 0.9, 20, 190); if (a < 0.02) continue;
                ctx.fillStyle = 'rgba(225,238,255,' + a.toFixed(3) + ')';
                quad(P(lx[k] - 0.075, 0, za), P(lx[k] + 0.075, 0, za), P(lx[k] + 0.075, 0, zb), P(lx[k] - 0.075, 0, zb)); ctx.fill();
            }
            // median barrier (concrete) + amber reflectors
            g = ctx.createLinearGradient(0, Y0, 0, H);
            g.addColorStop(0, 'rgba(60,72,92,0)'); g.addColorStop(0.2, 'rgba(70,84,108,.9)'); g.addColorStop(1, 'rgba(34,42,58,.95)');
            ctx.fillStyle = g; quad(P(BAR, 0, 300), P(BAR, 0.85, 300), P(BAR, 0.85, 11), P(BAR, 0, 11)); ctx.fill();
            ctx.fillStyle = 'rgba(120,136,160,.55)'; quad(P(BAR - 0.45, 0.85, 300), P(BAR, 0.85, 300), P(BAR, 0.85, 11), P(BAR - 0.45, 0.85, 11)); ctx.fill();
            off = scroll % 9;
            for (z = 11 - off - 9; z < 200; z += 9) {
                za = Math.max(z, 11.5); zb = z + 0.5; if (zb <= 11.5) continue;
                a = zfade(za, 0.95, 25, 150); if (a < 0.03) continue;
                ctx.fillStyle = 'rgba(255,170,40,' + a.toFixed(3) + ')';
                quad(P(BAR, 0.5, za), P(BAR, 0.5, zb), P(BAR, 0.62, zb), P(BAR, 0.62, za)); ctx.fill();
            }
            // right guard rail
            g = ctx.createLinearGradient(0, Y0, 0, H);
            g.addColorStop(0, 'rgba(150,164,186,0)'); g.addColorStop(0.2, 'rgba(150,164,186,.65)'); g.addColorStop(1, 'rgba(170,184,206,.7)');
            ctx.fillStyle = g; quad(P(RAIL, 0.55, 300), P(RAIL, 0.8, 300), P(RAIL, 0.8, 11), P(RAIL, 0.55, 11)); ctx.fill();
            off = scroll % 4;
            for (z = 11 - off - 4; z < 120; z += 4) {
                za = Math.max(z, 11.5); if (za + 0.1 <= 11.5) continue;
                a = zfade(za, 0.8, 20, 110); if (a < 0.03) continue;
                p = P(RAIL, 0, za); q = P(RAIL, 0.8, za);
                ctx.strokeStyle = 'rgba(40,50,68,' + a.toFixed(3) + ')'; ctx.lineWidth = Math.max(0.6, 0.12 * F / za);
                ctx.beginPath(); ctx.moveTo(p[0], p[1]); ctx.lineTo(q[0], q[1]); ctx.stroke();
            }
        }

        function oncomingDraw(dt) {
            var i, o, k, y, a, r, g, s;
            ctx.save(); ctx.globalCompositeOperation = 'lighter';
            for (i = 0; i < onc.length; i++) {
                o = onc[i]; o.z -= (o.v + ego * 0.15) * dt; if (o.z < 20) { o.z = 190 + rnd() * 40; o.v = 26 + rnd() * 10; }
                a = zfade(o.z, 1, 40, 200); if (a < 0.02) continue;
                for (s = -1; s <= 1; s += 2) {
                    var q = P(o.x + s * 0.75, 0.75, o.z); r = Math.max(1.2, 0.45 * F / o.z);
                    g = ctx.createRadialGradient(q[0], q[1], 0, q[0], q[1], r * 5);
                    g.addColorStop(0, 'rgba(255,244,214,' + (0.6 * a) + ')'); g.addColorStop(0.2, 'rgba(255,225,160,' + (0.2 * a) + ')'); g.addColorStop(1, 'rgba(255,200,120,0)');
                    ctx.fillStyle = g; ctx.fillRect(q[0] - r * 5, q[1] - r * 5, r * 10, r * 10);
                }
            }
            ctx.restore();
        }

        function lightPoles() {
            var sides = [[RAIL + 0.9, -2.6, 0], [BAR - 0.5, 2.8, 12]], n, st, z, x, dx, ph, i, p, q, a, k, g, r, hgt = 7;
            for (n = 0; n < 2; n++) {
                x = sides[n][0]; dx = sides[n][1]; ph = sides[n][2];
                var off = (scroll + ph) % 24;
                for (z = 300; z >= 0; z -= 24) {
                    var zz = z - off + 0; // door se paas
                }
                for (i = 12; i >= 0; i--) {
                    z = 14 + i * 24 - off; if (z < 11.5) continue;
                    a = zfade(z, 1, 40, 230); if (a < 0.03) continue;
                    k = F / z; p = P(x, 0, z); q = P(x, hgt, z);
                    ctx.strokeStyle = 'rgba(78,92,116,' + (a * 0.55).toFixed(3) + ')'; ctx.lineWidth = Math.max(1, 0.15 * k);
                    ctx.beginPath(); ctx.moveTo(p[0], p[1]); ctx.lineTo(q[0], q[1]); ctx.stroke();
                    var lh = P(x + dx, hgt, z);
                    ctx.lineWidth = Math.max(0.8, 0.09 * k); ctx.beginPath(); ctx.moveTo(q[0], q[1]); ctx.lineTo(lh[0], lh[1]); ctx.stroke();
                    ctx.save(); ctx.globalCompositeOperation = 'lighter';
                    // light pool on road (flattened ellipse)
                    var pc = P(x + dx, 0, z), rx = 4.4 * k, sy = Math.max(0.02, CAMH * 0.62 / z);
                    ctx.translate(pc[0], pc[1]); ctx.scale(1, sy);
                    g = ctx.createRadialGradient(0, 0, 0, 0, 0, rx);
                    g.addColorStop(0, 'rgba(255,214,140,' + (0.30 * a) + ')'); g.addColorStop(0.5, 'rgba(255,190,110,' + (0.10 * a) + ')'); g.addColorStop(1, 'rgba(255,190,110,0)');
                    ctx.fillStyle = g; ctx.fillRect(-rx, -rx, rx * 2, rx * 2);
                    ctx.setTransform(DPR, 0, 0, DPR, 0, 0);
                    // lamp bloom
                    r = Math.max(2, 1.1 * k);
                    g = ctx.createRadialGradient(lh[0], lh[1], 0, lh[0], lh[1], r * 3.5);
                    g.addColorStop(0, 'rgba(255,240,200,' + (0.95 * a) + ')'); g.addColorStop(0.25, 'rgba(255,200,120,' + (0.4 * a) + ')'); g.addColorStop(1, 'rgba(255,170,80,0)');
                    ctx.fillStyle = g; ctx.fillRect(lh[0] - r * 3.5, lh[1] - r * 3.5, r * 7, r * 7);
                    ctx.restore();
                }
            }
        }

        // ======================= TRAFFIC =======================
        var BIG = { w: 2.5, h: 2.95, y0: 1.0, L: 8, ty: 1.0, tz: [1.3], big: true };
        var MINI = { w: 1.9, h: 1.55, y0: 0.78, L: 3.6, ty: 0.75, tz: [1.0], big: false };
        var SED = { w: 1.82, L: 4.6, beltH: 1.06, roofH: 1.46, cabW: 1.5, glassTop: 1.35, tail: 'bar' };
        var SUV = { w: 1.94, L: 4.7, beltH: 1.3, roofH: 1.78, cabW: 1.68, glassTop: 1.6, tail: 'split' };
        var HAT = { w: 1.72, L: 3.9, beltH: 1.1, roofH: 1.5, cabW: 1.46, glassTop: 1.38, tail: 'split' };
        function mk(t, lane, z, vi, o, col, plate, extra) {
            var v = { t: t, lane: lane, x: LANES[lane], tx: LANES[lane], base: z, z: z, vi: vi, o: o, col: col, col2: [32, 104, 196], plate: plate,
                grime: [rnd(), rnd(), rnd(), rnd(), rnd()], ph: rnd() * 6.28, brakeT: 0, lcT: 6 + rnd() * 8, lc: false, hero: false, lo: -2, hi: 8 };
            if (extra) for (var k in extra) v[k] = extra[k];
            return v;
        }
        var cars = [
            mk('box', 1, 16.5, 80, BIG, [228, 234, 244], 'BR 01 GA 4821', { hero: true, lo: -1.2, hi: 9 }),
            mk('car', 0, 24, 96, SED, [150, 22, 34], 'DL 8C AF 2210', { lc: true }),
            mk('car', 2, 22, 92, HAT, [28, 78, 168], 'MH 12 KT 7781', { lc: true }),
            mk('tank', 0, 47, 72, null, [202, 210, 222], 'GJ 05 BX 3302', { lo: -1.5, hi: 7 }),
            mk('auto', 2, 41, 42, null, [255, 200, 40], 'UP 32 RT 9041', { lo: -1, hi: 5 }),
            mk('box', 2, 68, 70, BIG, [196, 204, 218], 'HR 38 AA 5516', { lo: -1.5, hi: 7 }),
            mk('mini', 1, 46, 62, MINI, [242, 244, 248], 'KA 03 MN 6624', { col2: [30, 110, 200], lo: -1.5, hi: 6 }),
            mk('car', 0, 82, 100, SUV, [26, 30, 38], 'TN 09 CZ 1187', { lc: true }),
            mk('car', 1, 100, 98, SED, [222, 226, 234], 'RJ 14 CE 4409', { lc: true })
        ];
        cars[0].plate = 'BR 01 GA 4821';

        function halfW(v) { return v.t === 'tank' ? 1.4 : (v.t === 'auto' ? 0.78 : v.o.w / 2); }
        function laneBusy(lx, z, self) {
            for (var i = 0; i < cars.length; i++) {
                var c = cars[i]; if (c === self) continue;
                if (Math.abs(c.tx - lx) < 1.2 && Math.abs(c.z - z) < 15) return true;
            }
            return false;
        }
        function stepTraffic(dt) {
            var i, v, tz, lane, ni, ls;
            for (i = 0; i < cars.length; i++) {
                v = cars[i];
                tz = v.base + clamp((v.vi - ego) * 0.1, v.lo, v.hi) + Math.sin(T * 0.22 + v.ph) * 1.1;
                v.z += (tz - v.z) * (1 - Math.exp(-dt * 0.9));
                v.x += (v.tx - v.x) * (1 - Math.exp(-dt * 1.6));
                v.brakeT = Math.max(0, v.brakeT - dt);
                if (!v.hero && rnd() < dt * 0.05) v.brakeT = 0.9 + rnd();
                if (v.lc) {
                    v.lcT -= dt;
                    if (v.lcT < 0) {
                        v.lcT = 8 + rnd() * 9;
                        lane = 0; while (lane < 3 && Math.abs(LANES[lane] - v.tx) > 0.1) lane++;
                        ls = []; if (lane > 0) ls.push(lane - 1); if (lane < 2) ls.push(lane + 1);
                        ni = ls[(rnd() * ls.length) | 0];
                        if (ni != null && !laneBusy(LANES[ni], v.z, v)) v.tx = LANES[ni];
                    }
                }
            }
        }

        function drawVeh(v) {
            var hw = halfW(v), d = CAMX - v.x, o = v.o, top, hgt, mdl;
            top = v.t === 'tank' ? 3.6 : (v.t === 'auto' ? 1.95 : (o.roofH ? o.roofH : o.y0 + o.h));
            var fog = clamp((v.z - 24) / 105, 0, 0.82);
            V = {
                x: v.x, z: v.z, o: o || {}, col: v.col, col2: v.col2, plate: v.plate, sd: d > hw ? 1 : (d < -hw ? -1 : 0),
                fog: fog, lit: 1 - fog * 0.25, bob: Math.sin(T * 9 + v.ph) * 0.012 + Math.sin(T * 5.3 + v.ph * 2) * 0.01,
                brake: v.hero ? brakeFlag : v.brakeT > 0, refl: v.z < 115, lamps: [], grime: v.grime, ph: v.ph, gv: 0, hp: 0
            };
            V.gv = P(V.x, V.bob, V.z)[1]; V.hp = sc() * top;
            mdl = v.t === 'box' || v.t === 'mini' ? modelBox : (v.t === 'tank' ? modelTanker : (v.t === 'car' ? modelCar : modelAuto));
            mdl(); flushLamps(); V = null;
        }

        // ======================= FRAME LOOP =======================
        var ego = 0, brakeFlag = false, last = 0, running = false, raf = 0;
        function render(dt) {
            T += dt; scroll += Math.max(0, ego) / 3.6 * 0.6 * dt;
            CX = W * 0.5 + Math.sin(T * 0.4) * W * 0.003; Y0 = H * 0.30 + Math.sin(T * 8.5) * 0.35 * clamp(ego / 90, 0, 1);
            stepTraffic(dt);
            ctx.setTransform(DPR, 0, 0, DPR, 0, 0); ctx.clearRect(0, 0, W, H);
            skylineDraw(); roadDraw(); oncomingDraw(dt); lightPoles();
            var order = cars.slice().sort(function (a, b) { return b.z - a.z; });
            for (var i = 0; i < order.length; i++) drawVeh(order[i]);
            // atmospheric haze over the far field
            var g = ctx.createLinearGradient(0, Y0 - 4, 0, Y0 + H * 0.14);
            g.addColorStop(0, 'rgba(8,17,31,.55)'); g.addColorStop(1, 'rgba(8,17,31,0)');
            ctx.fillStyle = g; ctx.fillRect(0, Y0 - 4, W, H * 0.14 + 4);
        }
        function tick(now) {
            if (!running) return;
            var dt = Math.min(0.05, Math.max(0.001, (now - last) / 1000)); last = now;
            render(dt); raf = requestAnimationFrame(tick);
        }
        resize(); window.addEventListener('resize', function () { resize(); if (!running) render(0); });
        return {
            set: function (speed, lim, braking) { ego = speed; brakeFlag = !!braking; },
            once: function () { render(0); },
            start: function () { if (running) return; running = true; last = performance.now(); raf = requestAnimationFrame(tick); }
        };
    }

    var scene = null;
    try { scene = initScene(); } catch (e) { if (window.console) console.error("SLD scene:", e); }

    // Stars
    var starBox = document.getElementById('sldStars');
    for (var i = 0; i < 70; i++) {
        var s = document.createElement('span');
        s.className = 'sld-star';
        s.style.left = Math.random() * 100 + '%';
        s.style.top = Math.random() * 62 + '%';
        s.style.setProperty('--t', (2 + Math.random() * 4) + 's');
        s.style.setProperty('--d', (Math.random() * 4) + 's');
        starBox.appendChild(s);
    }

    // Light streaks
    var stBox = document.getElementById('sldStreaks');
    for (var j = 0; j < 14; j++) {
        var k = document.createElement('span');
        k.className = 'sld-streak';
        k.style.left = (8 + Math.random() * 84) + '%';
        k.style.setProperty('--t', (2.2 + Math.random() * 2.6) + 's');
        k.style.setProperty('--d', (Math.random() * 4) + 's');
        stBox.appendChild(k);
    }

    // ---------- Gauge ticks ----------
    var MAX = 140, ARC = 502.65;
    var NS = 'http://www.w3.org/2000/svg';
    var ticks = document.getElementById('sldTicks');
    function polar(r, deg) {
        var a = deg * Math.PI / 180;
        return { x: 150 + r * Math.sin(a), y: 150 - r * Math.cos(a) };
    }
    for (var v = 0; v <= MAX; v += 10) {
        var deg = -120 + (v / MAX) * 240;
        var major = v % 20 === 0;
        var p1 = polar(major ? 98 : 102, deg), p2 = polar(110, deg);
        var ln = document.createElementNS(NS, 'line');
        ln.setAttribute('x1', p1.x); ln.setAttribute('y1', p1.y);
        ln.setAttribute('x2', p2.x); ln.setAttribute('y2', p2.y);
        ln.setAttribute('stroke', major ? '#9fb6d6' : '#4a5d7a');
        ln.setAttribute('stroke-width', major ? 2 : 1.2);
        ticks.appendChild(ln);
        if (major) {
            var pt = polar(82, deg);
            var tx = document.createElementNS(NS, 'text');
            tx.setAttribute('x', pt.x); tx.setAttribute('y', pt.y + 4);
            tx.setAttribute('text-anchor', 'middle');
            tx.setAttribute('fill', '#8aa0bd');
            tx.setAttribute('font-size', '11');
            tx.setAttribute('font-family', 'Orbitron, monospace');
            tx.textContent = v;
            ticks.appendChild(tx);
        }
    }

    // ---------- Animated speedometer logic ----------
    var arc = document.getElementById('sldArc');
    var needle = document.getElementById('sldNeedle');
    var limitG = document.getElementById('sldLimit');
    var speedEl = document.getElementById('sldSpeed');
    var signEl = document.getElementById('sldSign');
    var statusEl = document.getElementById('sldStatus');
    var wrap = document.getElementById('sldGaugeWrap');

    var limits = [40, 60, 80, 100];
    var li = 2;               // start 80 se
    var speed = 0, limAngle = -120 + (limits[li] / MAX) * 240;
    var t0 = performance.now();
    var CYCLE = 9500, PUSH = 6200;

    function ease(x) { return x < .5 ? 2 * x * x : 1 - Math.pow(-2 * x + 2, 2) / 2; }

    function paint(sp, limitHit, lim) {
        var ang = -120 + (sp / MAX) * 240;
        needle.setAttribute('transform', 'rotate(' + ang.toFixed(2) + ' 150 150)');
        arc.setAttribute('stroke-dashoffset', (ARC * (1 - Math.min(sp, MAX) / MAX)).toFixed(2));
        limitG.setAttribute('transform', 'rotate(' + (limAngle + 0).toFixed(2) + ' 150 150)');
        speedEl.textContent = Math.round(sp);
        signEl.textContent = lim;
        gauge.classList.toggle('is-limited', limitHit);
        wrap.classList.toggle('is-limited', limitHit);
        statusEl.textContent = limitHit ? 'Limit Enforced' : (sp < 3 ? 'Monitoring' : 'Within Limit');
        arc.setAttribute('stroke', limitHit ? '#ef4444' : 'url(#gArc)');
    }

    var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    if (reduce) {
        limAngle = -120 + (60 / MAX) * 240;
        paint(60, true, 60);
        if (scene) scene.once();
        return;
    }

    function loop(now) {
        var t = (now - t0) % CYCLE;
        var cycleNo = Math.floor((now - t0) / CYCLE);
        li = (2 + cycleNo) % limits.length;
        var lim = limits[li];
        var target = lim * 1.0;
        var wish = lim + 30; // driver zyada bhagana chahta hai

        var desired;
        if (t < PUSH) {
            desired = wish * (1 - Math.pow(1 - t / PUSH, 2.2));
        } else {
            var q = ease((t - PUSH) / (CYCLE - PUSH));
            desired = wish * (1 - q) + 12 * q;
        }

        var hit = desired >= lim;
        var actual = Math.min(desired, lim);
        if (hit) actual += Math.sin(now / 85) * 0.7 - 0.7; // limiter ka halka jitter

        speed += (actual - speed) * 0.14;
        var wantLim = -120 + (lim / MAX) * 240;
        limAngle += (wantLim - limAngle) * 0.08;

        paint(Math.max(0, speed), hit && speed > lim - 3, lim);
        // Speed girti hai to truck ki brake lights tez jalti hain
        if (scene) scene.set(speed, lim, t >= PUSH);
        requestAnimationFrame(loop);
    }
    if (scene) scene.start();
    requestAnimationFrame(loop);
})();
</script>
@endverbatim

@fluxScripts
</body>
</html>