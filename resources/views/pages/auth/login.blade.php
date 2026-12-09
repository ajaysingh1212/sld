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
            padding: 48px 32px 0;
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
            width: min(400px, 78%);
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

        /* ============ TRAFFIC : LOGISTICS TRUCK ============ */
        .sld-traffic { position: absolute; left: 0; right: 0; bottom: 0; height: 42%; z-index: 2; pointer-events: none; }
        .sld-veh { position: absolute; left: 50%; }
        .sld-veh svg { display: block; width: 100%; height: auto; overflow: visible; animation: sld-bounce .9s ease-in-out infinite; }
        .sld-veh--near { width: min(260px, 36%); margin-left: 12px; bottom: 1.5%; filter: drop-shadow(0 0 22px rgba(34, 211, 238, .12)); }
        .sld-veh--far { width: 96px; margin-left: -95px; bottom: 30%; opacity: .8; filter: brightness(.65) saturate(.8) blur(.4px); }
        .sld-veh--far svg { animation-duration: 1.3s; }
        .sld-sway { animation: sld-sway 11s ease-in-out infinite; }
        .sld-veh--far .sld-sway { animation-duration: 15s; animation-direction: reverse; }
        @keyframes sld-sway { 0%, 100% { transform: translateX(-6px); } 50% { transform: translateX(6px); } }
        @keyframes sld-bounce {
            0%, 100% { transform: translateY(0) rotate(0); }
            25% { transform: translateY(-1.4px) rotate(.18deg); }
            60% { transform: translateY(.7px) rotate(-.14deg); }
        }
        .tl-glow { opacity: .55; transition: opacity .25s; }
        .tl-lamp { opacity: .6; transform-box: fill-box; transform-origin: center; transition: opacity .2s, transform .2s; }
        .is-braking .tl-glow { opacity: 1; }
        .is-braking .tl-lamp { opacity: 1; transform: scale(1.45); }
        .tl-flap { transform-box: fill-box; transform-origin: 50% 0; animation: sld-flap .45s ease-in-out infinite alternate; }
        @keyframes sld-flap { from { transform: skewX(-2.5deg); } to { transform: skewX(2.5deg); } }
        .tl-sheen { transform: translateX(-140px) skewX(-18deg); animation: sld-sheen 7s ease-in-out infinite; }
        @keyframes sld-sheen { 0%, 45% { transform: translateX(-140px) skewX(-18deg); } 100% { transform: translateX(400px) skewX(-18deg); } }
        .tl-led { animation: sld-blink 1.4s infinite; }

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
                <div class="sld-brand-sub">SLD · Control Panel</div>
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
        <div class="sld-road"><div class="sld-plane"></div></div>

        {{-- ===== Road pe chalta hua logistics truck (rear view, realistic SVG) ===== --}}
        <svg width="0" height="0" style="position:absolute" aria-hidden="true" focusable="false">
            <defs>
                <linearGradient id="tBody" x1="0" x2="1" y1="0" y2="0"><stop offset="0" stop-color="#aab6c6"/><stop offset=".28" stop-color="#eef3f8"/><stop offset=".72" stop-color="#dde5ee"/><stop offset="1" stop-color="#8f9cb0"/></linearGradient>
                <linearGradient id="tShade" x1="0" x2="0" y1="0" y2="1"><stop offset="0" stop-color="#fff" stop-opacity=".2"/><stop offset=".45" stop-color="#000" stop-opacity="0"/><stop offset="1" stop-color="#050913" stop-opacity=".6"/></linearGradient>
                <linearGradient id="tChrome" x1="0" x2="1" y1="0" y2="0"><stop offset="0" stop-color="#586375"/><stop offset=".45" stop-color="#e6ecf4"/><stop offset="1" stop-color="#454f61"/></linearGradient>
                <linearGradient id="tRoof" x1="0" x2="1" y1="0" y2="0"><stop offset="0" stop-color="#7d8a9e"/><stop offset=".5" stop-color="#cdd6e2"/><stop offset="1" stop-color="#707d92"/></linearGradient>
                <linearGradient id="tBumper" x1="0" x2="0" y1="0" y2="1"><stop offset="0" stop-color="#8a95a6"/><stop offset=".5" stop-color="#3a4252"/><stop offset="1" stop-color="#171b23"/></linearGradient>
                <linearGradient id="tBrand" x1="0" x2="1" y1="0" y2="0"><stop offset="0" stop-color="#1e40af"/><stop offset=".5" stop-color="#2563eb"/><stop offset="1" stop-color="#1e3a8a"/></linearGradient>
                <linearGradient id="tSheen" x1="0" x2="1" y1="0" y2="0"><stop offset="0" stop-color="#fff" stop-opacity="0"/><stop offset=".5" stop-color="#fff" stop-opacity=".5"/><stop offset="1" stop-color="#fff" stop-opacity="0"/></linearGradient>
                <pattern id="tTape" width="24" height="7" patternUnits="userSpaceOnUse"><rect width="12" height="7" fill="#dc1c2e"/><rect x="12" width="12" height="7" fill="#f3f4f6"/></pattern>
                <pattern id="tRib" width="12" height="12" patternUnits="userSpaceOnUse"><rect width="1.6" height="12" fill="#000" opacity=".1"/><rect x="1.6" width="1.2" height="12" fill="#fff" opacity=".4"/></pattern>
                <pattern id="tTread" width="4" height="6" patternUnits="userSpaceOnUse"><rect width="4" height="1.5" fill="#222a35"/></pattern>
                <radialGradient id="tGlow"><stop offset="0" stop-color="#ff2a3a" stop-opacity=".8"/><stop offset=".55" stop-color="#ff1a2a" stop-opacity=".28"/><stop offset="1" stop-color="#ff1a2a" stop-opacity="0"/></radialGradient>
                <radialGradient id="tLamp"><stop offset="0" stop-color="#ff5a66" stop-opacity=".95"/><stop offset=".4" stop-color="#ff1a2a" stop-opacity=".45"/><stop offset="1" stop-color="#ff1a2a" stop-opacity="0"/></radialGradient>
                <filter id="tBlur" x="-20%" y="-150%" width="140%" height="400%"><feGaussianBlur stdDeviation="5"/></filter>
                <clipPath id="tClip"><rect x="60" y="34" width="240" height="196" rx="5"/></clipPath>
            </defs>
        </svg>

        <div class="sld-traffic" id="sldTraffic">
            <div class="sld-veh sld-veh--near"><div class="sld-sway">
                <svg viewBox="0 0 360 290" aria-hidden="true" focusable="false">
                    <!-- road shadow + tail-light spill -->
                    <ellipse cx="180" cy="276" rx="160" ry="13" fill="#000" opacity=".7" filter="url(#tBlur)"/>
                    <ellipse class="tl-glow" cx="180" cy="282" rx="190" ry="20" fill="url(#tGlow)"/>

                    <!-- side mirrors -->
                    <g fill="#0d1016"><rect x="36" y="94" width="24" height="52" rx="7"/><rect x="300" y="94" width="24" height="52" rx="7"/></g>
                    <g fill="#222b38"><rect x="39" y="98" width="5" height="44" rx="2"/><rect x="316" y="98" width="5" height="44" rx="2"/></g>

                    <!-- axle + dual tyres -->
                    <rect x="92" y="246" width="176" height="9" fill="#12151b"/>
                    <g fill="#090b0f">
                        <rect x="68" y="214" width="25" height="58" rx="7"/><rect x="95" y="214" width="25" height="58" rx="7"/>
                        <rect x="240" y="214" width="25" height="58" rx="7"/><rect x="267" y="214" width="25" height="58" rx="7"/>
                    </g>
                    <g fill="url(#tTread)">
                        <rect x="68" y="214" width="25" height="58" rx="7"/><rect x="95" y="214" width="25" height="58" rx="7"/>
                        <rect x="240" y="214" width="25" height="58" rx="7"/><rect x="267" y="214" width="25" height="58" rx="7"/>
                    </g>
                    <g fill="#39424f" opacity=".7">
                        <rect x="72" y="222" width="3" height="46" rx="1.5"/><rect x="99" y="222" width="3" height="46" rx="1.5"/>
                        <rect x="244" y="222" width="3" height="46" rx="1.5"/><rect x="271" y="222" width="3" height="46" rx="1.5"/>
                    </g>

                    <!-- cargo box -->
                    <rect x="60" y="34" width="240" height="196" rx="5" fill="url(#tBody)"/>
                    <g clip-path="url(#tClip)">
                        <rect x="60" y="34" width="240" height="196" fill="url(#tRib)"/>
                        <rect x="72" y="54" width="100" height="160" rx="3" fill="none" stroke="#000" stroke-opacity=".14" stroke-width="1.5"/>
                        <rect x="188" y="54" width="100" height="160" rx="3" fill="none" stroke="#000" stroke-opacity=".14" stroke-width="1.5"/>
                        <rect x="178.5" y="38" width="3" height="190" fill="#778398"/>
                        <rect x="181.5" y="38" width="1" height="190" fill="#fff" opacity=".55"/>
                        <!-- brand stripe -->
                        <rect x="60" y="88" width="240" height="26" fill="url(#tBrand)"/>
                        <rect x="60" y="114" width="240" height="3" fill="#f59e0b"/>
                        <rect x="60" y="86" width="240" height="1.5" fill="#fff" opacity=".45"/>
                        <rect x="60" y="34" width="240" height="196" fill="url(#tShade)"/>
                        <!-- moving light sheen -->
                        <rect class="tl-sheen" x="0" y="30" width="46" height="210" fill="url(#tSheen)"/>
                        <!-- rim lights -->
                        <rect x="294" y="34" width="6" height="196" fill="#22d3ee" opacity=".38"/>
                        <rect x="60" y="34" width="4" height="196" fill="#f59e0b" opacity=".22"/>
                    </g>

                    <!-- roof lip + marker lights -->
                    <rect x="56" y="28" width="248" height="13" rx="4" fill="url(#tRoof)"/>
                    <rect x="60" y="41" width="240" height="5" fill="#000" opacity=".2"/>
                    <g fill="#f59e0b"><circle cx="120" cy="34" r="3"/><circle cx="180" cy="34" r="3"/><circle cx="240" cy="34" r="3"/></g>
                    <circle class="tl-led" cx="288" cy="34" r="2.2" fill="#22d3ee"/>

                    <!-- hinges -->
                    <g fill="#2b3340"><rect x="57" y="68" width="6" height="12" rx="1.5"/><rect x="57" y="130" width="6" height="12" rx="1.5"/><rect x="57" y="190" width="6" height="12" rx="1.5"/>
                    <rect x="297" y="68" width="6" height="12" rx="1.5"/><rect x="297" y="130" width="6" height="12" rx="1.5"/><rect x="297" y="190" width="6" height="12" rx="1.5"/></g>

                    <!-- locking bars -->
                    <g>
                        <rect x="80" y="46" width="5" height="176" fill="url(#tChrome)"/><rect x="163" y="46" width="5" height="176" fill="url(#tChrome)"/>
                        <rect x="192" y="46" width="5" height="176" fill="url(#tChrome)"/><rect x="275" y="46" width="5" height="176" fill="url(#tChrome)"/>
                    </g>
                    <g fill="#394252">
                        <rect x="78" y="58" width="9" height="7" rx="1.5"/><rect x="78" y="196" width="9" height="7" rx="1.5"/>
                        <rect x="161" y="58" width="9" height="7" rx="1.5"/><rect x="161" y="196" width="9" height="7" rx="1.5"/>
                        <rect x="190" y="58" width="9" height="7" rx="1.5"/><rect x="190" y="196" width="9" height="7" rx="1.5"/>
                        <rect x="273" y="58" width="9" height="7" rx="1.5"/><rect x="273" y="196" width="9" height="7" rx="1.5"/>
                    </g>
                    <g fill="url(#tChrome)" stroke="#222a36" stroke-width=".8">
                        <rect x="152" y="140" width="16" height="7" rx="2"/><rect x="192" y="140" width="16" height="7" rx="2"/>
                    </g>

                    <!-- brand text -->
                    <text x="180" y="106" text-anchor="middle" font-family="Orbitron, Inter, sans-serif" font-weight="800" font-style="italic" font-size="14" letter-spacing="2.4" fill="#fff">EXPRESS CARGO</text>
                    <text x="180" y="130" text-anchor="middle" font-family="Inter, sans-serif" font-weight="700" font-size="7" letter-spacing="3" fill="#3c4b62">PAN INDIA LOGISTICS</text>

                    <!-- speed limited sticker -->
                    <circle cx="258" cy="172" r="15" fill="#fff" stroke="#dc1c2e" stroke-width="3.6"/>
                    <text x="258" y="177" text-anchor="middle" font-family="Orbitron, Inter, sans-serif" font-weight="900" font-size="13" fill="#0b0f19">80</text>
                    <text x="258" y="196" text-anchor="middle" font-family="Inter, sans-serif" font-weight="700" font-size="5.5" letter-spacing=".6" fill="#3c4b62">SPEED LIMITED</text>

                    <!-- number plate -->
                    <rect x="150" y="190" width="20" height="3" fill="#fff6c4" opacity=".9"/>
                    <rect x="140" y="194" width="80" height="17" rx="2" fill="#f5c518" stroke="#111" stroke-width="1.4"/>
                    <text x="180" y="206.5" text-anchor="middle" font-family="Inter, monospace" font-weight="800" font-size="10" letter-spacing=".8" fill="#111">BR 01 GA 4821</text>

                    <!-- reflective conspicuity tape -->
                    <g transform="translate(0,214)"><rect x="60" width="240" height="7" fill="url(#tTape)"/></g>

                    <!-- tail lights (left + right) -->
                    <g>
                        <rect x="61" y="146" width="14" height="56" rx="4" fill="#2b0709" stroke="#000" stroke-opacity=".5"/>
                        <circle cx="68" cy="158" r="5" fill="#ff2a36"/><circle cx="68" cy="174" r="5" fill="#ffa21a" opacity=".55"/><circle cx="68" cy="190" r="5" fill="#d9e6f2" opacity=".4"/>
                        <circle class="tl-lamp" cx="68" cy="158" r="17" fill="url(#tLamp)"/>
                        <rect x="285" y="146" width="14" height="56" rx="4" fill="#2b0709" stroke="#000" stroke-opacity=".5"/>
                        <circle cx="292" cy="158" r="5" fill="#ff2a36"/><circle cx="292" cy="174" r="5" fill="#ffa21a" opacity=".55"/><circle cx="292" cy="190" r="5" fill="#d9e6f2" opacity=".4"/>
                        <circle class="tl-lamp" cx="292" cy="158" r="17" fill="url(#tLamp)"/>
                    </g>

                    <!-- underride bumper -->
                    <rect x="64" y="228" width="232" height="12" rx="2" fill="url(#tBumper)"/>
                    <g transform="translate(0,230)"><rect x="64" width="38" height="7" fill="url(#tTape)"/><rect x="258" width="38" height="7" fill="url(#tTape)"/></g>

                    <!-- mud flaps -->
                    <g fill="#0f1217">
                        <rect class="tl-flap" x="74" y="242" width="40" height="32" rx="3"/>
                        <rect class="tl-flap" x="246" y="242" width="40" height="32" rx="3"/>
                    </g>
                    <g fill="#e4e8ee" opacity=".55"><rect x="78" y="246" width="32" height="2"/><rect x="250" y="246" width="32" height="2"/></g>
                </svg>
            </div></div>
        </div>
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

    // Door wala truck: ek chhota duur wala truck bhi (depth ke liye)
    var traffic = document.getElementById('sldTraffic');
    var nearVeh = traffic && traffic.querySelector('.sld-veh--near');
    if (nearVeh) {
        var farVeh = nearVeh.cloneNode(true);
        farVeh.className = 'sld-veh sld-veh--far';
        traffic.insertBefore(farVeh, nearVeh);
    }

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
        if (traffic) traffic.classList.toggle('is-braking', t >= PUSH);
        requestAnimationFrame(loop);
    }
    requestAnimationFrame(loop);
})();
</script>
@endverbatim

@fluxScripts
</body>
</html>