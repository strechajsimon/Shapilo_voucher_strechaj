@php $wait = (int) ($exception->getHeaders()['Retry-After'] ?? 60); @endphp
<!DOCTYPE html>
<html lang="sk">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Príliš veľa pokusov · Shapilo</title>
    @include('partials.shapilo-styles')
</head>
<body>
<main>
    <div class="wrap">
        <p class="eyebrow">Darčeková poukážka</p>
        <h1>Príliš veľa<br><span>pokusov naraz</span></h1>
        <p class="lead">Kvôli ochrane poukážok môžete zostatok overiť najviac 10-krát za minútu. Skúste to znova o {{ $wait }} s.</p>
        <a class="back" href="{{ url()->current() }}">Späť na overenie zostatku</a>
    </div>
</main>
<footer>Poháňa <strong>Shapilo</strong></footer>
</body>
</html>
