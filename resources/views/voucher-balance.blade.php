@php
    $eur = fn (int $cents) => number_format($cents / 100, 2, ',', ' ').' €';
    $statusLabels = [
        'active' => 'Platná',
        'used_up' => 'Vyčerpaná',
        'expired' => 'Platnosť vypršala',
        'blocked' => 'Zablokovaná',
    ];
@endphp
<!DOCTYPE html>
<html lang="sk">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Darčeková poukážka – {{ $shop->name }}</title>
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
            --bg: #f1faf6;
            --line: #e1ece8;
            --danger: #b4322b;
            --danger-bg: #fdecea;
        }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            font-family: Manrope, Arial, sans-serif;
            font-weight: 500;
            font-size: 17px;
            line-height: 1.55;
            color: var(--ink);
            background: linear-gradient(180deg, var(--bg) 0%, #fff 70%);
            min-height: 100vh;
        }
        header {
            background: #fff;
            border-bottom: 1px solid var(--line);
        }
        .wrap { max-width: 640px; margin: 0 auto; padding: 0 20px; }
        header .wrap { display: flex; align-items: center; justify-content: space-between; height: 72px; }
        .shop-name { font-weight: 800; font-size: 20px; letter-spacing: -0.01em; }
        main .wrap { padding-top: 56px; padding-bottom: 72px; }
        .eyebrow {
            margin: 0 0 14px;
            color: var(--green);
            font-size: 12px;
            font-weight: 700;
            letter-spacing: 0.12em;
            text-transform: uppercase;
        }
        h1 {
            margin: 0 0 18px;
            font-size: clamp(34px, 7vw, 48px);
            font-weight: 800;
            line-height: 1.08;
            letter-spacing: -0.02em;
        }
        h1 span { color: var(--green); }
        .lead { margin: 0 0 32px; color: var(--ink-soft); }
        label { display: block; margin-bottom: 8px; font-size: 15px; font-weight: 700; }
        .field {
            display: flex;
            gap: 8px;
            padding: 6px;
            background: #fff;
            border: 1px solid var(--line);
            border-radius: 14px;
            box-shadow: 0 6px 24px rgba(10, 53, 67, 0.06);
        }
        .field:focus-within { border-color: var(--green); }
        input {
            flex: 1;
            min-width: 0;
            padding: 10px 12px;
            border: 0;
            outline: none;
            background: transparent;
            font: inherit;
            font-weight: 700;
            letter-spacing: 0.08em;
            text-transform: uppercase;
            color: var(--ink);
        }
        input::placeholder { color: #9fb3b9; letter-spacing: 0.08em; font-weight: 500; }
        button {
            padding: 12px 18px;
            border: 0;
            border-radius: 10px;
            background: var(--mint);
            color: var(--ink);
            font: inherit;
            font-size: 15px;
            font-weight: 700;
            cursor: pointer;
            white-space: nowrap;
        }
        button:hover { background: var(--mint-hover); }
        button:focus-visible { outline: 2px solid var(--green); outline-offset: 2px; }
        .error { margin: 10px 0 0; color: var(--danger); font-size: 15px; }
        .result {
            margin-top: 32px;
            padding: 28px;
            background: #fff;
            border: 1px solid var(--line);
            border-radius: 16px;
            box-shadow: 0 6px 24px rgba(10, 53, 67, 0.06);
        }
        .result-head { display: flex; justify-content: space-between; align-items: center; gap: 12px; margin-bottom: 18px; }
        .code { font-size: 14px; color: var(--ink-soft); letter-spacing: 0.06em; }
        .badge {
            padding: 4px 10px;
            border-radius: 999px;
            font-size: 13px;
            font-weight: 700;
            background: #dcf8ec;
            color: #00704f;
        }
        .badge.is-blocked, .badge.is-expired { background: var(--danger-bg); color: var(--danger); }
        .badge.is-used_up { background: #eef2f3; color: var(--ink-soft); }
        .balance-label { margin: 0; font-size: 14px; color: var(--ink-soft); }
        .balance { margin: 2px 0 20px; font-size: 44px; font-weight: 800; letter-spacing: -0.02em; line-height: 1.1; }
        dl { margin: 0; display: grid; grid-template-columns: auto 1fr; gap: 8px 20px; padding-top: 18px; border-top: 1px solid var(--line); font-size: 15px; }
        dt { color: var(--ink-soft); }
        dd { margin: 0; font-weight: 700; text-align: right; }
        .note { margin: 16px 0 0; font-size: 14px; color: var(--ink-soft); }
        .not-found {
            margin-top: 24px;
            padding: 16px 18px;
            border-radius: 12px;
            background: var(--danger-bg);
            color: var(--danger);
            font-size: 15px;
        }
        footer { padding: 24px 0 40px; text-align: center; font-size: 13px; color: var(--ink-soft); }
        footer strong { color: var(--ink); }
        @media (max-width: 480px) {
            .field { flex-direction: column; }
            button { width: 100%; }
            .result { padding: 22px; }
        }
    </style>
</head>
<body>
<header>
    <div class="wrap">
        <span class="shop-name">{{ $shop->name }}</span>
    </div>
</header>

<main>
    <div class="wrap">
        <p class="eyebrow">Darčeková poukážka</p>
        <h1>Koľko vám ešte<br><span>zostáva na poukážke?</span></h1>
        <p class="lead">Zadajte kód z darčekovej kartičky alebo z e-mailu. Ukážeme vám zostatok a dátum platnosti.</p>

        <form method="post" action="{{ route('voucher.balance', $shop) }}" novalidate>
            @csrf
            <label for="code">Kód poukážky</label>
            <div class="field">
                <input id="code" name="code" type="text" required maxlength="64"
                       placeholder="XXXX-XXXX-XXXX-XXXX"
                       autocomplete="off" autocapitalize="characters" spellcheck="false"
                       @error('code') aria-invalid="true" aria-describedby="code-error" @enderror>
                <button type="submit">Overiť zostatok</button>
            </div>
            @error('code')
                <p class="error" id="code-error">Zadajte kód poukážky.</p>
            @enderror
        </form>

        @if (!empty($notFound))
            <div class="not-found" role="alert">
                Poukážku s týmto kódom sme nenašli. Skontrolujte, prosím, či ste kód opísali správne.
            </div>
        @endif

        @isset($voucher)
            @php $status = $voucher->status(); @endphp
            <section class="result" aria-live="polite">
                <div class="result-head">
                    <span class="code">••••-••••-••••-{{ substr($voucher->code, -4) }}</span>
                    <span class="badge is-{{ $status }}">{{ $statusLabels[$status] }}</span>
                </div>
                <p class="balance-label">Zostatok</p>
                <p class="balance">{{ $eur($voucher->balance) }}</p>
                <dl>
                    <dt>Pôvodná hodnota</dt>
                    <dd>{{ $eur($voucher->initial_amount) }}</dd>
                    <dt>Platná do</dt>
                    <dd>{{ $voucher->expires_on ? $voucher->expires_on->format('j. n. Y') : 'bez obmedzenia' }}</dd>
                </dl>
                @if ($status === 'blocked')
                    <p class="note">Poukážka je zablokovaná a nedá sa použiť. Ak ide o omyl, kontaktujte obchod.</p>
                @elseif ($status === 'active')
                    <p class="note">Poukážku môžete míňať na viac nákupov, kým ju celú nevyčerpáte.</p>
                @endif
            </section>
        @endisset
    </div>
</main>

<footer>Poháňa <strong>Shapilo</strong></footer>
</body>
</html>
