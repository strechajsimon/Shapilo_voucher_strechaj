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
    <title>Darčeková poukážka · {{ $shop->name }}</title>
    @include('partials.shapilo-styles')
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
                       value="{{ $typedCode ?? '' }}"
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
                    <span class="code" aria-label="Kód končiaci na {{ substr($voucher->code, -4) }}"><span aria-hidden="true">••••-••••-••••-{{ substr($voucher->code, -4) }}</span></span>
                    <span class="status is-{{ $status }}">{{ $statusLabels[$status] }}</span>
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
                @elseif ($status === 'expired')
                    <p class="note">Platnosť skončila {{ $voucher->expires_on->format('j. n. Y') }}, poukážku už nie je možné použiť.</p>
                @elseif ($status === 'used_up')
                    <p class="note">Celá hodnota poukážky už bola minutá.</p>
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
