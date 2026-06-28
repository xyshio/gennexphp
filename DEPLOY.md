# gennex — deployment guide

Krok po kroku, jak wrzucić apkę na hosting OVH (Hosting Perso lub
podobny shared-PHP). Cała aplikacja to statyczna SPA + parę plików
PHP — bez Node, bez Dockera.

## 0. Wymagania hostingu

- PHP **8.0+** (8.1+ rekomendowane — działa na nowszym kodzie z PHP 8.5)
- Rozszerzenia: `fileinfo`, `mbstring` (oba standardowe w OVH)
- Apache z `mod_rewrite` i `mod_headers` (oba standardowe)
- Możliwość zapisu do podfolderu hostingu (`data/`) — w OVH jest to
  default, ale na egzotycznych hostingach sprawdź uprawnienia po
  wgraniu

## 1. Build u siebie

```bash
cd c:/work/gennexphp/frontend
npm install        # tylko za pierwszym razem
npm run build      # produkuje dist/ — ~650 KB JS + 40 KB CSS
```

Po tym katalog `frontend/dist/` zawiera gotowy do wysłania bundle:
```
dist/
├── index.html
├── assets/
│   ├── index-<hash>.js
│   └── index-<hash>.css
```

## 2. Struktura paczki do wgrania

Zbierz to w jeden folder (np. `c:/work/gennexphp/deploy/`):

```
deploy/
├── index.html              ← z dist/
├── assets/                 ← z dist/
├── api/                    ← cały folder z gennexphp/
│   ├── config.php          ← !!! sprawdź credentials przed wgraniem
│   ├── _*.php              (helpery — chronione przez .htaccess)
│   ├── auth.php, people.php, ... (wszystkie endpointy)
├── data/                   ← gennexphp/data/
│   ├── family.json
│   ├── photos/             (puste lub Twoje zdjęcia)
│   └── archive-scans/
└── .htaccess               ← z gennexphp/
```

Komenda PowerShell do zebrania (jeśli wolisz CLI):
```powershell
cd c:\work\gennexphp
mkdir deploy -Force
Copy-Item -Recurse frontend\dist\* deploy\
Copy-Item -Recurse api deploy\
Copy-Item -Recurse data deploy\
Copy-Item .htaccess deploy\
```

## 3. Edytuj `deploy/api/config.php`

Otwórz w edytorze i zmień:

```php
return [
    'username' => 'twoja_nazwa',
    'password' => 'twoje_silne_haslo',
    'session_secret' => '<wygeneruj nowy losowy ciąg>',
    ...
];
```

Aby wygenerować świeży session_secret:
```bash
php -r "echo bin2hex(random_bytes(32));"
```

⚠ **NIGDY** nie commituj prawdziwych credentialów do repo. Edytuj
plik tylko w paczce `deploy/`.

## 4. Wgranie na hosting przez FTP / SFTP

W OVH Manager → swój hosting → otwórz **FTP-SSH** → notuj host,
login i hasło.

Polecane klienty FTP:
- **FileZilla** (Windows / macOS / Linux, darmowy)
- **WinSCP** (Windows, darmowy, obsługa SFTP)

Połącz się i:
1. Przejdź do `/public_html/` (lub innego docelowego katalogu na
   Twoim hostingu — często `/www/` lub `/htdocs/`)
2. Utwórz podkatalog np. `gennex/` (jeśli chcesz że apka będzie pod
   `https://twoja-domena.pl/gennex/`) — albo upload bezpośrednio do
   roota jeśli chcesz `https://twoja-domena.pl/`
3. Skopiuj zawartość `deploy/*` (NIE sam folder `deploy`, jego zawartość)

Po wgraniu sprawdź uprawnienia katalogów `data/`, `data/photos/`,
`data/archive-scans/`: muszą być **0755** (zapisywalne dla właściciela).
Większość klientów FTP ustawia to domyślnie poprawnie, ale niektóre
hostingi wymagają jawnego `chmod`.

## 5. Pierwsze uruchomienie

Otwórz w przeglądarce:
```
https://twoja-domena.pl/gennex/
```

Powinno zrobić redirect do `/gennex/login`. Zaloguj się
credentialami z config.php. Po sukcesie wjeżdżasz na `/tree`.

## 6. Jeśli coś nie działa

| Objaw | Co sprawdzić |
|---|---|
| 500 na każdym `/api/*` | Sprawdź wersję PHP na hostingu (musi być ≥8.0). Sprawdź `error_log` w panelu hostingu. |
| Brak HTTPS / SSL warnings | Włącz darmowy Let's Encrypt w panelu OVH (zwykle pod "Hosting → SSL") |
| "Method Not Allowed" / 405 | Sprawdź czy `.htaccess` został wgrany (kropka na początku, klienty FTP czasem ukrywają) |
| Upload zdjęć: HTTP 413 | Zwiększ `upload_max_filesize` / `post_max_size` w `.htaccess` (już są ustawione na 50/60 MB — niektóre hostingi blokują takie wartości w `.htaccess` i wymagają zmiany w panelu) |
| 404 na podstronach po refresh | Sprawdź czy `mod_rewrite` działa (`.htaccess` musi działać) i czy reguła SPA-fallback jest aktywna |
| Nie zapisuje danych | Sprawdź uprawnienia `data/` — musi być pisalny dla user-a apache |

## 7. Aktualizacje (rebuild + replace)

Po każdej zmianie w kodzie:

```bash
cd c:/work/gennexphp/frontend
npm run build
```

Skopiuj **tylko** zaktualizowane pliki na hosting:
- `dist/index.html` → nadpisz na hostingu
- `dist/assets/*` → nowe hashe — usuń stare, wgraj nowe (lub po prostu
  nadpisz cały folder `assets/`)
- `api/*.php` → nadpisz pliki które się zmieniły

**NIE** nadpisuj:
- `data/family.json` (Twoje dane!)
- `data/photos/`, `data/archive-scans/` (binarki)
- `api/config.php` (Twoje credentials)

## 8. Backup

Najprostsze: raz na tydzień zedytuj zip-em folder `data/` przez FTP i
ściągnij na lokalny dysk. Albo komenda CLI z OVH SSH (jeśli masz):
```bash
tar czf gennex-data-$(date +%F).tar.gz data/
```

GEDCOM export też się przydaje jako "portable" backup — `gennex →
/export → Download .ged` raz na miesiąc i masz drugą warstwę
zabezpieczenia.
