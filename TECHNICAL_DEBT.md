# Technical Debt

Last updated: 2026-11-30 (po `/audit-project`, 2 kolá, 8 prechodov)

## Summary
**Total Issues**: 34 | Critical: 0 | High: 1 | Medium: 3 | Low: 30

## High Issues
- `phpunit.xml:26` Testy bežia len na SQLite v pamäti. Tam `lockForUpdate()` nerobí nič a CHECK constrainty sa nevytvoria, takže súbežné uplatnenie a poistka `0 <= balance <= initial_amount` nie sú nikdy overené. Fix: `phpunit.pgsql.xml` alebo CI job proti `postgres:17` z docker-compose; test, že priamy `UPDATE vouchers SET balance = initial_amount + 1` aj `-1` padne na `QueryException`, a test dvoch súbežných uplatnení cez dve spojenia. Effort: medium

## Medium Issues
- `database/migrations/2026_11_30_000000_create_voucher_tables.php:52` CHECK constrainty existujú len na pgsql. Fix: deklarovať ich priamo v `CREATE TABLE`, aby ich vynucovalo aj SQLite (súvisí s High vyššie). Effort: small
- `app/Models/Voucher.php:160` Refund objednávky, ktorá ešte nebola uplatnená, vráti 404, ale trvalo zapíše značku zrušenia; neskoršie uplatnenie tej objednávky na tejto poukážke vždy dostane 409 a značka sa nedá zrušiť. Fix: vracať 200 `{"refunded":0,"status":"cancel_recorded"}` (zmena kontraktu, rozhodnutie produktu) a v README uviesť, že refund je pre dvojicu poukážka + objednávka konečný. Effort: small
- `docker-compose.yml:18` `CACHE_STORE=file` pri 4 workeroch: `FileStore::increment` nie je atomický, pri náraze rate limit podpočíta. Fix: služba redis + `CACHE_STORE=redis` (phpredis alebo predis). Effort: medium

## Low Issues
Kód a API
- `routes/api.php:7` Poradie middleware v route klame: throttle reálne beží pred `AuthenticateShop` (priorita frameworku). Fix: zapísať `['throttle:voucher-api', AuthenticateShop::class]`. Effort: small
- `app/Providers/AppServiceProvider.php:31` Každý náhodný/neplatný kľúč dostane vlastný bucket, záplavu kľúčov drží len strop 6000/min na IP a ten nie je otestovaný. Fix: test na strop IP; prípadne nižší limit pre neautentifikované požiadavky. Effort: small
- `app/Http/Controllers/VoucherController.php:41` Pravidlo „suma 0 = značka zrušenia“ je v controlleri. Fix: `Voucher::history()` alebo scope na modeli. Effort: small
- `app/Http/Controllers/VoucherController.php:41` História poukážky v `GET /api/vouchers/{code}` nie je stránkovaná. Fix: limit + kurzor. Effort: medium
- `app/Http/Controllers/VoucherController.php:68` Odpovede redeem/refund sa skladajú v controlleri, `'EUR'` je na troch miestach. Fix: `Redemption::toRedeemApi()` / konštanta meny. Effort: small
- `app/Http/Controllers/VoucherController.php:61` Strop sumy pri uplatnení je magické číslo `100000000`. Fix: pomenovaná konštanta ako `MAX_AMOUNT`. Effort: small
- `app/Http/Controllers/VoucherController.php:61` Pravidlo `integer` prijme JSON `true` (ako 1) a `12.0`. Fix: pridať `numeric` + vlastnú kontrolu typu `is_int`. Effort: small
- `app/Http/Controllers/VoucherController.php:32` Zbytočný `refresh()` (SELECT navyše) po vytvorení poukážky. Fix: nastaviť defaulty v modeli. Effort: small
- `app/Http/Controllers/VoucherController.php:25` Vytvorenie poukážky nie je idempotentné, retry po timeoute vytvorí druhú. Fix: voliteľný `Idempotency-Key` alebo `external_id`. Effort: medium
- `app/Models/Redemption.php:22` Rovnaká hodnota má rôzne mená (`deducted` v redeem, `amount` v histórii). Fix: zjednotiť pri ďalšej verzii API. Effort: small
- `app/Models/Voucher.php:84` Opakovaný pokus (retry) berie zámok riadku skôr, než zistí, že už je hotový. Fix: lacný predbežný SELECT bez zámku. Effort: small
- `app/Models/Voucher.php:84` Na SQLite (default mimo Dockeru) zámok nič nerobí, súbežné uplatnenie dostane 500. Fix: `busy_timeout` a `transaction_mode` IMMEDIATE v `config/database.php`. Effort: small
- `app/Http/Middleware/AuthenticateShop.php:18` Odpoveď 401 nemá hlavičku `WWW-Authenticate: Bearer`. Effort: small
- `routes/api.php:7` API nemá verziu (`/api/v1`). Effort: medium

Web a infra
- `resources/views/errors/429.blade.php:16` Globálna stránka 429 má text pre formulár a natvrdo „10-krát za minútu“. Fix: všeobecný text alebo hodnota z limiteru. Effort: small
- `routes/web.php:10` GET stránka formulára nemá throttle a pri `SESSION_DRIVER=database` zapisuje session. Effort: small
- `.env.example:40` Mimo Dockeru `CACHE_STORE=database`, každá API požiadavka robí dotazy na tabuľku cache. Effort: small
- `docker/entrypoint.sh:5` `composer install` bez `--optimize-autoloader` a bez `php artisan optimize`. Effort: small

Databáza
- `database/migrations/2026_11_30_000000_create_voucher_tables.php:54` `requested_amount` a `balance_after` nemajú CHECK (na Postgrese je `unsignedBigInteger` obyčajný bigint). Effort: small
- `database/migrations/2026_11_30_000000_create_voucher_tables.php:45` Časy sú `timestamp(0)`, poradie histórie v tej istej sekunde závisí od ID. Effort: small

Testy
- `database/migrations/2026_11_30_000000_create_voucher_tables.php:24` `restrictOnDelete` nie je otestované. Effort: small
- `resources/views/voucher-balance.blade.php:72` Formulár nemá testy pre stavy zablokovaná, vypršaná, vyčerpaná. Effort: small
- `routes/console.php:31` `shop:rotate-key` nie je otestovaný cez príkaz. Effort: small

Bezpečnosť (iba súbor a závažnosť, detaily u autora)
- `docker/entrypoint.sh` low
- `config/session.php` low
- `database/migrations/2026_11_30_000000_create_voucher_tables.php` low
- `routes/api.php` low
- `app/Http/Controllers/VoucherController.php` low
- `resources/views/partials/shapilo-styles.blade.php` low
- `Dockerfile` low

## Progress Tracking
- [ ] Testy na PostgreSQL (CHECK + súbežnosť)
- [ ] CHECK constrainty aj na SQLite
- [ ] Rozhodnúť kontrakt refundu pred uplatnením (404 vs `cancel_recorded`)
- [ ] Redis pre rate limit
- [ ] Nízke položky vyššie
