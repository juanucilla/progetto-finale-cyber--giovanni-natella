# Cyber Blog - Progetto Finale Hackademy

## Panoramica

Applicazione web **Cyber Blog** costruita con Laravel 11 e Fortify. Il progetto simula un'architettura di rete con:

- **Internet** → Client che accedono al blog
- **DMZ** → Cyber Blog (Laravel app su `cyber.blog`)
- **Rete interna** → Financial App (PHP nativo su `internal.finance:8001`)

Il progetto richiedeva di identificare e correggere 6 vulnerabilità di sicurezza presenti nel codice.

---

## Challenge 1 — Rate Limiting (DoS Prevention)

**Vulnerabilità:** Nessun rate limiting sulle rotte, esponendo l'applicazione ad attacchi DoS/brute-force.

**Scenario di attacco:** Uno script bash con curl lancia migliaia di richieste sulla stessa rotta causando un Denial of Service.

**Fix implementato:**
- Creato middleware `RateLimit` globale (60 request/min per utente/IP) in `app/Http/Middleware/RateLimit.php`
- Abilitato il middleware globalmente in `bootstrap/app.php`
- Aggiunto rate limiter specifico per la ricerca articoli (`throttle:search`, 10 req/min) in `FortifyServiceProvider`
- Fortify gestisce già il rate limiting del login (5 tentativi/min)

**File modificati:**
- `app/Http/Middleware/RateLimit.php` (nuovo)
- `bootstrap/app.php`
- `app/Providers/FortifyServiceProvider.php`
- `routes/web.php`

---

## Challenge 2 — CSRF Protection

**Vulnerabilità:** Le rotte di assegnazione ruoli admin usavano il metodo **GET** (`/admin/{user}/set-admin`, ecc.), permettendo attacchi CSRF tramite link o tag `<img>` malevoli, con conseguente vertical escalation of privileges.

**Scenario di attacco:** Un server PHP malevolo serve una pagina HTML che in background esegue una chiamata AJAX alla rotta `/admin/{user}/set-admin`. Poiché l'utente admin è autenticato, il browser invia automaticamente i cookie di sessione.

**Fix implementato:**
- Cambiate le rotte da `Route::get` a `Route::patch`
- Sostituiti i link `<a href>` nella vista con form POST contenenti `@csrf` e `@method('PATCH')`

**File modificati:**
- `routes/web.php`
- `resources/views/components/requests-table.blade.php`

---

## Challenge 3 — Security Logging (Accountability)

**Vulnerabilità:** Nessun logging delle operazioni critiche, impossibilità di tracciare chi ha fatto cosa (violazione dei principi di accountability e non-repudiation).

**Scenario:** Dopo un attacco DoS o un'escalation di privilegi, non si può risalire al colpevole né ricostruire la timeline dell'incidente.

**Fix implementato:**
- Logging delle assegnazioni ruolo in `AdminController` (setAdmin, setRevisor, setWriter)
- Logging delle operazioni CRUD sugli articoli in `ArticleController` (create, update, delete)
- Event listener per eventi di autenticazione in `AppServiceProvider`:
  - Login, Logout, Registrazione, Tentativi di login falliti
- Tutti i log includono: user_id, dettagli azione, indirizzo IP

**File modificati:**
- `app/Http/Controllers/AdminController.php`
- `app/Http/Controllers/ArticleController.php`
- `app/Providers/AppServiceProvider.php`

---

## Challenge 4 — SSRF Prevention

**Vulnerabilità:** Il componente Livewire `LatestNews` accettava qualsiasi URL valida dall'utente e la inoltrava al server tramite `HttpService`. Un attaccante poteva manipolare l'input (via ispeziona elemento sul `<select>`) per accedere a risorse interne.

**Scenario di attacco:** L'utente modifica il valore del `<select>` cambiando l'URL in `http://internal.finance:8001/user-data.php`, facendo sì che il server recuperi dati finanziari riservati dalla rete interna.

**Fix implementato:**
- `LatestNews`: sostituita la validazione URL generica con una **whitelist** di API consentite
- `HttpService`: aggiunta validazione del path per ogni dominio consentito
- `HttpService`: aggiunto controllo porte (solo 80, 443, 8001)
- `HttpService`: disabilitati i redirect automatici per prevenire SSRF via redirect chain
- `HttpService`: aggiunto timeout (5s) per prevenire resource exhaustion
- Aggiunto logging dei tentativi SSRF bloccati

**File modificati:**
- `app/Livewire/LatestNews.php`
- `app/Services/HttpService.php`

---

## Challenge 5 — Stored XSS Prevention

**Vulnerabilità:** Il body degli articoli veniva salvato senza sanitizzazione. La vista usa `{!! !!}` (unescaped output) per renderizzare il contenuto HTML. Combinato con una misconfiguration CORS (`allowed_origins: *`), il rischio è amplificato.

**Scenario di attacco:** Usando BurpSuite in modalità proxy, si intercetta la richiesta POST di creazione articolo e si inietta `<script>alert('XSS')</script>` nel body, bypassando l'auto-escape di TinyMCE. Lo script viene memorizzato e eseguito quando qualsiasi utente visualizza l'articolo.

**Fix implementato:**
- Aggiunta sanitizzazione server-side con `strip_tags()` nel `ArticleController`
- Consentiti solo tag HTML sicuri: `<p>`, `<br>`, `<strong>`, `<em>`, `<ul>`, `<ol>`, `<li>`, heading, `<a>`, `<blockquote>`, `<pre>`, `<code>`
- Rimossi tag pericolosi: `<script>`, `<iframe>`, `<img>` (con onerror), `<svg>`, ecc.
- Applicato sia a `store()` che a `update()`

**File modificati:**
- `app/Http/Controllers/ArticleController.php`

---

## Challenge 6 — Mass Assignment Prevention

**Vulnerabilità:** Il model `User` aveva `is_admin`, `is_revisor`, `is_writer` nell'array `$fillable`. Un attaccante poteva auto-assegnarsi ruoli privilegiati.

**Scenario di attacco:** Durante la registrazione, l'attaccante altera il form dal browser aggiungendo campi nascosti `is_admin=1`, `is_writer=1`, ecc. Poiché questi campi sono in `$fillable`, Laravel li assegna automaticamente.

**Fix implementato:**
- Rimossi `is_admin`, `is_revisor`, `is_writer` da `$fillable`
- I ruoli possono essere assegnati solo tramite i metodi dedicati dell'`AdminController`

**File modificati:**
- `app/Models/User.php`

---

## Setup

```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate --seed
php artisan serve
```

Per simulare l'architettura di rete, aggiungere al file hosts:
```
127.0.0.1 cyber.blog
127.0.0.1 internal.finance
127.0.0.1 internal.admin
```

## Autore

Giovanni Natella — Hackademy Aulab
