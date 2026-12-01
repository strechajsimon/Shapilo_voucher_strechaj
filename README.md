# Darčekové poukážky pre Shapilo

Malé API a verejný formulár pre darčekové poukážky. Jedna aplikácia, jedna databáza, veľa obchodov.

Laravel 13 (zadanie: 12 alebo novší), PHP 8.4, PostgreSQL 17.

## 1. Ako to spustiť

```bash
docker compose up --build
```

Aplikácia beží na http://localhost:8000. Pri štarte sa sama nainštaluje (composer), vytvorí `.env` s vlastným `APP_KEY` a spustí migrácie.

**Testovací obchod** (v druhom termináli):

```bash
docker compose exec app php artisan shop:create "Kvetinárstvo Ruža" --slug=ruza
```

```
Shop created: Kvetinárstvo Ruža
Voucher form: http://localhost:8000/ruza/poukazka
API key:      shp_...
The key is shown only now. Only its hash is stored, it cannot be recovered.
```

Kľúč sa zobrazí **iba raz**. Keď sa stratí alebo unikne: `php artisan shop:rotate-key ruza` (starý kľúč okamžite prestane fungovať).

**Testy:**

```bash
docker compose exec app php artisan test
```

Testy bežia vždy na SQLite v pamäti (`force="true"` v `phpunit.xml`), takže nikdy nezmažú dáta v Postgrese.

**E2E test formulára (Playwright, mimo Dockeru):** `npm install`, `npx playwright install chromium`, `npm run test:e2e`. Spustí vlastný server na `:8001` s oddelenou `database/e2e.sqlite`, takže nezasiahne vývojovú DB. Formulár skúša na desktope aj mobile (platná, zablokovaná, vypršaná, vyčerpaná poukážka, preklep, cudzí obchod, rozloženie). S nainštalovaným Edge/Chrome netreba sťahovať prehliadač: `PW_CHANNEL=msedge npm run test:e2e`.

Bez Dockeru: `composer install`, `cp .env.example .env`, `php artisan key:generate`, `php artisan migrate`, `php artisan serve`. Funguje aj so SQLite.

## 2. API

Všetky požiadavky idú s hlavičkou `Authorization: Bearer <API kľúč obchodu>` a `Accept: application/json`.

**Sumy sú v centoch (integer)**, mena je vždy EUR. `2500` = 25,00 €. Desatinné čísla API odmietne. Tak nevznikajú chyby zaokrúhľovania ani nedorozumenie „eurá alebo centy?“.

Kód sa dá posielať s pomlčkami aj bez, malými aj veľkými písmenami: `ab12-cd34…` = `AB12CD34…`.

| Kto | Metóda | Endpoint | Čo robí |
|---|---|---|---|
| Obchodník | `POST` | `/api/vouchers` | vytvorí poukážku |
| Obchodník | `GET` | `/api/vouchers/{code}` | detail + história použitia |
| Obchodník | `POST` | `/api/vouchers/{code}/block` | zablokuje poukážku |
| Pokladňa | `POST` | `/api/vouchers/{code}/redeem` | uplatní poukážku na objednávku |
| Pokladňa | `POST` | `/api/vouchers/{code}/refund` | vráti peniaze zrušenej objednávky |
| Zákazník | `GET/POST` | `/{obchod}/poukazka` | web formulár so zostatkom |

### Vytvoriť poukážku

```bash
curl -X POST http://localhost:8000/api/vouchers \
  -H "Authorization: Bearer $KEY" -H "Accept: application/json" \
  -d amount=5000 -d expires_on=2027-12-31
```

```json
{
  "code": "4VX2-YEJP-F6R8-65U7",
  "status": "active",
  "currency": "EUR",
  "initial_amount": 5000,
  "balance": 5000,
  "expires_on": "2027-12-31",
  "blocked_at": null,
  "blocked_reason": null,
  "created_at": "2026-11-30T15:59:22+00:00"
}
```

`expires_on` je voliteľný (`YYYY-MM-DD`). Poukážka platí **vrátane** toho dňa (čas Europe/Bratislava). `amount` je 1 až 1 000 000 (10 000 €).

### Detail a história

```bash
curl http://localhost:8000/api/vouchers/4VX2-YEJP-F6R8-65U7 -H "Authorization: Bearer $KEY" -H "Accept: application/json"
```

```json
{
  "code": "4VX2-YEJP-F6R8-65U7", "status": "active", "balance": 3000, "...": "...",
  "redemptions": [
    {"order_number": "OBJ-1001", "amount": 3000, "redeemed_at": "2026-11-30T15:59:22+00:00", "refunded_at": "2026-11-30T15:59:23+00:00"},
    {"order_number": "OBJ-1002", "amount": 2000, "redeemed_at": "2026-11-30T15:59:23+00:00", "refunded_at": null}
  ]
}
```

`status`: `active` | `used_up` (zostatok 0) | `expired` | `blocked`.

### Zablokovať

```bash
curl -X POST http://localhost:8000/api/vouchers/4VX2-YEJP-F6R8-65U7/block \
  -H "Authorization: Bearer $KEY" -H "Accept: application/json" -d reason="Zákazník stratil kartičku"
```

Opakované zablokovanie nič nezmení (vráti aktuálny stav).

### Uplatniť na objednávku (pokladňa)

```bash
curl -X POST http://localhost:8000/api/vouchers/4VX2-YEJP-F6R8-65U7/redeem \
  -H "Authorization: Bearer $KEY" -H "Accept: application/json" \
  -d order_number=OBJ-1002 -d amount=4000
```

```json
{"order_number": "OBJ-1002", "currency": "EUR", "requested_amount": 4000, "deducted": 2000, "balance": 0, "redeemed_at": "..."}
```

Odpočíta sa `min(suma, zostatok)`. Zvyšok (`requested_amount - deducted`) doplatí zákazník inak.

| HTTP | `error` | Kedy |
|---|---|---|
| 201 | – | odpočítané |
| 200 | – | opakovaná požiadavka pre tú istú objednávku a sumu, vráti pôvodný výsledok a **nič neodpočíta znova** |
| 404 | `voucher_not_found` | kód neexistuje (alebo patrí inému obchodu) |
| 409 | `order_conflict` | objednávka už bola uplatnená s inou sumou |
| 409 | `order_refunded` | objednávka už bola zrušená a peniaze vrátené |
| 422 | `voucher_blocked` / `voucher_expired` / `voucher_used_up` | poukážka sa nedá použiť |
| 422 | `validation_failed` | zlé telo požiadavky, detail v `errors` (opraviť požiadavku, nie pýtať inú platbu) |
| 429 | `rate_limited` | prekročený limit, počkať podľa hlavičky `Retry-After` |
| 500 | `server_error` | chyba na našej strane (napr. DB nedostupná), bezpečné zopakovať s rovnakým číslom objednávky |

Každá chyba API má rovnaký tvar `{"error": "...", "message": "..."}`, takže pokladňa sa rozhoduje podľa `error`, nie podľa textu.

### Vrátiť peniaze pri zrušení objednávky (pokladňa)

```bash
curl -X POST http://localhost:8000/api/vouchers/4VX2-YEJP-F6R8-65U7/refund \
  -H "Authorization: Bearer $KEY" -H "Accept: application/json" -d order_number=OBJ-1001
```

```json
{"order_number": "OBJ-1001", "currency": "EUR", "refunded": 3000, "balance": 3000, "refunded_at": "..."}
```

Vráti celú sumu, ktorá sa z poukážky na túto objednávku stiahla. Opakované volanie nič nevráti druhýkrát. `404 redemption_not_found`, ak poukážka na objednávke nebola. Zrušenie sa však zapamätá: ak neskôr dorazí oneskorené uplatnenie tej istej objednávky (napr. po timeoute), dostane `409 order_refunded` a nič sa nestiahne.

Pri opakovanom uplatnení (`200`) je `balance` zostatok **po pôvodnom** uplatnení, nie aktuálny. Aktuálny zostatok vráti `GET /api/vouchers/{code}`.

### Formulár pre zákazníka

`http://localhost:8000/{slug-obchodu}/poukazka`. Zákazník zadá kód a uvidí zostatok, pôvodnú hodnotu, dátum platnosti a stav. Vzhľad drží štýl shapilo.com (Manrope, tmavomodrá + mätová).

## 3. Moje rozhodnutia

**Peniaze**
- **Centy ako integer** v DB aj v API. Žiadne floaty.
- **Zámok riadku (`SELECT … FOR UPDATE`) pri každej zmene zostatku.** Dve pokladne s tou istou kartičkou v tej istej sekunde sa spracujú jedna po druhej, zostatok nikdy nejde do mínusu.
- **Číslo objednávky = idempotency kľúč.** Pokladňa volá cez internet, timeouty a retry sú bežné. Unikátny index `(voucher_id, order_number)` + vrátenie pôvodnej odpovede zaručia, že retry nestiahne peniaze dvakrát. Nemusí sa posielať extra `Idempotency-Key` hlavička, pokladňa číslo objednávky pozná vždy.
- **Čiastočné uplatnenie.** Keď je objednávka drahšia ako zostatok, stiahne sa, čo ostalo, a pokladňa dostane `deducted` aj `requested_amount`.
- **Refund vždy celej objednávky.** Je prirodzene idempotentný. Čiastočný refund (vrátenie jednej položky) by potreboval vlastný idempotency kľúč, viď bod 4.
- **Refund ide aj na zablokovanú/expirovanú poukážku.** Sú to peniaze zákazníka a blok ostáva platný.
- **História = tabuľka `redemptions`**, z ktorej sa dá zostatok kedykoľvek prepočítať (`initial - sum(nerefundované)`). Test to overuje. `balance` na poukážke je cache pod zámkom.
- **CHECK constrainty v Postgrese** (`0 <= balance <= initial_amount`, `0 <= amount <= requested_amount`; nula je značka zrušenej objednávky). Posledná poistka, keby chyba v kóde prešla.
- **História sa nedá zmazať kaskádou.** Cudzie kľúče `vouchers.shop_id` a `redemptions.voucher_id` sú `RESTRICT`: zmazanie obchodu alebo poukážky s pohybmi databáza odmietne, audit peňazí nezmizne omylom.

**Bezpečnosť a oddelenie obchodov**
- **API kľúč sa ukladá iba ako SHA-256 hash.** Plný kľúč uvidí len ten, kto spustí `shop:create` (alebo `shop:rotate-key`), a to iba raz. V DB, v odpovediach API, v logoch ani v gite nie je. `api_key_hash` je v modeli `$hidden`. Testy overujú, že odpoveď na vytvorenie poukážky kľúč ani hash neobsahuje, že sa v DB ukladá iba hash a že rotácia starý kľúč zneplatní.
- **Obchod sa určuje z API kľúča, nie z URL.** Každý dotaz ide cez `$shop->vouchers()`. Kód iného obchodu vráti rovnakú 404 ako neexistujúci kód, takže sa nedá ani zistiť, že existuje.
- **Kódy sú unikátne v rámci obchodu**, formulár je per obchod (`/{obchod}/poukazka`).
- **Kód poukážky = peniaze na doručiteľa.** Preto 16 znakov z abecedy bez 0/O/1/I (80 bitov, neuhádnuteľné, dobre sa opisuje z kartičky). Formulár je `POST` (kód nie je v URL, logoch servera ani histórii prehliadača), má rate limit 10/min na IP a celý kód nikdy nevypíše späť (len `••••-…-65U7`).
- **Rate limity** 600/min na API kľúč (každý obchod má vlastné počítadlo, aj keď pokladne viacerých obchodov bežia z jednej IP) plus voľný strop 6000/min na IP proti záplave náhodných kľúčov, a 10/min na formulár. Vyťažená pokladňa jedného obchodu tak nezablokuje iné obchody ani formulár zákazníkom.
- **Docker publikuje port iba na `127.0.0.1`**, lebo lokálne beží `APP_DEBUG=true` a debug stránka by inak bola dostupná zo siete.

**Ostatné**
- Laravel 13 namiesto 12: `composer create-project` dnes nainštaluje 13, zadanie hovorí „12 alebo novší“.
- Platnosť do konca dňa v čase Europe/Bratislava, nie UTC. Inak by poukážka s platnosťou „do 31. 12.“ prestala platiť o 1:00 v noci.
- `shop:rotate-key`: kľúč, ktorý sa nedá obnoviť, potrebuje spôsob výmeny.

## 4. Čo som vedome vynechal

| Vynechané | Prečo / čo by som doplnil pred produkciou |
|---|---|
| Odblokovanie, výmena kartičky | Zadanie chce len blok. Reálne by obchodník chcel „zablokovať a preniesť zostatok na novú kartičku“. To je ďalší endpoint nad tým istým zámkom. |
| Čiastočný refund | Potrebuje vlastný idempotency kľúč (napr. `refund_id`), inak retry vráti peniaze dvakrát. |
| Idempotencia pri vytváraní poukážky | Retry `POST /api/vouchers` vytvorí druhú poukážku. Doplnil by som hlavičku `Idempotency-Key`. |
| Oddelené kľúče pre obchodníka a pokladňu | Zadanie hovorí o jednom kľúči na obchod. V produkcii by som chcel, aby kľúč pokladne nemohol **vytvárať** poukážky (= tlačiť peniaze). Stačí stĺpec `abilities` a kontrola v middleware. |
| Kódy poukážok v DB v čitateľnej podobe | Únik DB = dajú sa míňať. Riešenie: ukladať HMAC kódu + posledné 4 znaky na zobrazenie. |
| Test súbežnosti na reálnom Postgrese | Testy bežia na SQLite (jeden proces, zámky sú tam no-op). Doplnil by som test s dvoma paralelnými spojeniami proti Postgresu v CI. |
| Viac mien, časové pásmo per obchod | Zadanie hovorí o eurách. Časové pásmo je zatiaľ konštanta `Voucher::TIMEZONE`. |
| Audit log blokovaní, notifikácie, export pre účtovníctvo | Predaná poukážka je účtovne záväzok. Účtovník bude chcieť prehľad nevyčerpaných zostatkov. |
| Rate limit formulára za proxy | Limit 10/min je na IP. Za load balancerom bez nastaveného `trustProxies` by všetci zákazníci zdieľali IP proxy a spolu mali 10 pokusov za minútu. Pred nasadením treba nastaviť dôveryhodné proxy podľa infraštruktúry. |
| Kód poukážky v URL API | `/api/vouchers/{code}` znamená, že kód skončí v access logoch servera. Formulár to rieši cez POST, API kvôli čitateľnosti nie. V produkcii by som kód z access logov maskoval alebo ho presunul do tela požiadavky. |
| Overenie Docker cesty | Na mojom stroji Docker nebol, `docker compose up` som nespustil. Audit našiel a opravil chybu (`artisan serve` bez `--no-reload` zahadzoval `DB_*` premenné). Na Linuxe navyše súbory vytvorené v kontajneri patria rootovi. |
| Produkčný Docker image | `php artisan serve` (4 workery, OPcache, limity v `file` cache mimo DB) stačí na lokál. Do produkcie FPM + nginx, `APP_DEBUG=false` (debug stránka by inak ukázala hlavičky vrátane `Authorization`). |
| OpenAPI špecifikácia | Pre integrátorov pokladní by bola užitočná, tu stačí README. |

Kompletný zoznam otvorených nálezov z auditu (s prioritou a návrhom riešenia) je v [TECHNICAL_DEBT.md](TECHNICAL_DEBT.md).

## 5. Ako som pracoval s AI

Celé som to robil s Claude Code (Claude Opus) v desktop aplikácii. Postup:

1. Zadanie som dal AI celé a nechal ho navrhnúť dátový model a API. Potom som prešiel rozhodnutia, ktoré v zadaní nie sú (idempotencia, centy, zámky, oddelenie obchodov).
2. Počas práce som doplnil požiadavky: formulár má vizuálne sedieť so shapilo.com (AI si cez prehliadač prečítalo fonty a farby z webu) a API kľúče má vidieť iba ten, kto ich vidieť má.
3. AI napísalo kód a testy, overilo API cez `curl` a formulár v prehliadači a skontrolovalo, že do gitu nejde `.env`, databáza ani žiadny kľúč.
4. Potom som nechal hotovú prácu kontrolovať samostatnými AI revíziami: viacagentový audit kódu (bezpečnosť, súbežnosť, API kontrakt, testy), revíziu dizajnu formulára a kontrolu prístupnosti. Nálezy som prechádzal a rozhodol, čo opraviť. Opravy majú testy, ktoré bez opravy padajú (overené cez `git stash`). Čo ostalo otvorené, je v [TECHNICAL_DEBT.md](TECHNICAL_DEBT.md).
5. Nakoniec Playwright E2E test formulára a ručné otestovanie API aj formulára podľa krokového návodu.

AI som nebral ako autoritu: pri každom rozhodnutí nad rámec zadania (idempotencia cez číslo objednávky, refund pred uplatnením, rate limit podľa kľúča) som chcel vidieť dôvod a test.

Export konverzácie poskytnem na požiadanie.

## 6. Koľko času som reálne strávil

Približne 6 hodín: 30. 11. popoludní a večer (návrh, implementácia, audit a opravy; commity 17:05 až 22:02) a 1. 12. dopoludnia (ručné testovanie, E2E test, finálne úpravy README).
