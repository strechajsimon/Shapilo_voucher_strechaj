    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Manrope:wght@500;700;800&display=swap" rel="stylesheet">
    <style>
        :root {
            --ink: #0a3543;
            --ink-soft: #3b5d68;
            --mint: #73efbb;
            --mint-hover: #5fe4ac;
            --green: #009775;
            --green-text: #00704f; /* 5.8:1 on --bg, for small text */
            --bg: #f1faf6;
            --line: #e1ece8;
            --danger: #b4322b;
            --danger-bg: #fdecea;
            /* 4px grid */
            --s-1: 4px; --s-2: 8px; --s-3: 12px; --s-4: 16px; --s-5: 24px; --s-6: 32px; --s-7: 48px; --s-8: 64px;
            /* type scale */
            --fs-xs: 12px; --fs-sm: 14px; --fs-md: 16px; --fs-lg: 20px; --fs-xl: 48px;
            /* control radius = surface radius - field padding, so corners stay concentric */
            --r-surface: 16px;
            --r-control: 8px;
            --shadow: 0 8px 32px rgba(10, 53, 67, 0.08);
        }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            font-family: Manrope, Arial, sans-serif;
            font-weight: 500;
            font-size: var(--fs-md);
            line-height: 1.55;
            color: var(--ink);
            background: linear-gradient(180deg, var(--bg) 0%, #fff 70%);
            min-height: 100vh;
        }
        header {
            background: #fff;
            border-bottom: 1px solid var(--line);
        }
        .wrap { max-width: 640px; margin: 0 auto; padding: 0 var(--s-5); }
        header .wrap { display: flex; align-items: center; justify-content: space-between; height: 72px; }
        .shop-name { font-weight: 800; font-size: var(--fs-lg); letter-spacing: -0.01em; }
        main .wrap { padding-top: var(--s-7); padding-bottom: var(--s-8); }
        .eyebrow {
            margin: 0 0 var(--s-4);
            color: var(--green-text);
            font-size: var(--fs-xs);
            font-weight: 700;
            letter-spacing: 0.12em;
            text-transform: uppercase;
        }
        h1 {
            margin: 0 0 var(--s-4);
            font-size: clamp(32px, 7vw, var(--fs-xl));
            font-weight: 800;
            line-height: 1.08;
            letter-spacing: -0.02em;
        }
        h1 span { color: var(--green); }
        .lead { margin: 0 0 var(--s-6); color: var(--ink-soft); }
        label { display: block; margin-bottom: var(--s-2); font-size: var(--fs-sm); font-weight: 700; }
        .field {
            display: flex;
            gap: var(--s-2);
            padding: var(--s-2);
            background: #fff;
            border: 1px solid var(--line);
            border-radius: var(--r-surface);
            box-shadow: var(--shadow);
        }
        .field:focus-within { border-color: var(--green); box-shadow: 0 0 0 3px rgba(0, 151, 117, 0.2), var(--shadow); }
        input {
            flex: 1;
            min-width: 0;
            padding: var(--s-3);
            border: 0;
            outline: none;
            background: transparent;
            font: inherit;
            font-weight: 700;
            letter-spacing: 0.08em;
            text-transform: uppercase;
            color: var(--ink);
        }
        input::placeholder { color: #7a9299; letter-spacing: 0.08em; font-weight: 500; }
        button {
            padding: var(--s-3) var(--s-5);
            border: 0;
            border-radius: var(--r-control);
            background: var(--mint);
            color: var(--ink);
            font: inherit;
            font-weight: 700;
            cursor: pointer;
            white-space: nowrap;
        }
        button:hover { background: var(--mint-hover); }
        button:focus-visible { outline: 2px solid var(--green); outline-offset: 2px; }
        .error { margin: var(--s-2) 0 0; color: var(--danger); font-size: var(--fs-sm); }
        .result {
            margin-top: var(--s-6);
            padding: var(--s-6);
            background: #fff;
            border-radius: var(--r-surface);
            box-shadow: var(--shadow);
        }
        .result-head { display: flex; justify-content: space-between; align-items: center; gap: var(--s-3); margin-bottom: var(--s-4); }
        .code { font-size: var(--fs-sm); color: var(--ink-soft); letter-spacing: 0.06em; }
        .status {
            display: inline-flex;
            align-items: center;
            gap: var(--s-2);
            font-size: var(--fs-sm);
            font-weight: 700;
            color: var(--green-text);
        }
        .status::before { content: ""; width: 8px; height: 8px; border-radius: 50%; background: currentColor; }
        .status.is-blocked, .status.is-expired { color: var(--danger); }
        .status.is-used_up { color: var(--ink-soft); }
        .balance-label { margin: 0; font-size: var(--fs-sm); color: var(--ink-soft); }
        .balance { margin: var(--s-1) 0 0; font-size: var(--fs-xl); font-weight: 800; letter-spacing: -0.02em; line-height: 1.1; }
        dl { margin: var(--s-5) 0 0; display: grid; grid-template-columns: auto 1fr; gap: var(--s-2) var(--s-5); }
        dt { color: var(--ink-soft); }
        dd { margin: 0; font-weight: 700; text-align: right; }
        .note { margin: var(--s-4) 0 0; font-size: var(--fs-sm); color: var(--ink-soft); }
        .not-found {
            margin-top: var(--s-5);
            padding: var(--s-4);
            border-radius: var(--r-surface);
            background: var(--danger-bg);
            color: var(--danger);
            font-size: var(--fs-sm);
        }
        footer { padding: var(--s-5) 0 var(--s-7); text-align: center; font-size: var(--fs-xs); color: var(--ink-soft); }
        footer strong { color: var(--ink); }
        .back { display: inline-block; margin-top: var(--s-5); color: var(--green-text); font-weight: 700; }
        @media (max-width: 480px) {
            .field { flex-direction: column; }
            button { width: 100%; }
            .result { padding: var(--s-5); }
        }
    </style>
