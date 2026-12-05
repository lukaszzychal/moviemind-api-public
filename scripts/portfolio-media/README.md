# Materiały do portfolio: zrzuty i filmy (panel admina i strona)

> **Dla:** autora, przy odświeżaniu materiałów na `lukaszzychal.dev/pl/od-wizytowki-do-saas/`
> **Gotowe materiały:** repo Portfolio360, `docs/hub/moviemind/`

Skrypty nagrywają **lokalny** panel admina (`http://localhost:8000`) i stronę dla użytkownika (`http://localhost:5173`, serwer Vite) na danych demo. Dane wrażliwe są zamazywane w przeglądarce od pierwszej klatki: e-maile, hasła, prefiksy i treść kluczy API, identyfikatory zadań i inne długie identyfikatory, także po odświeżeniu tabel przez Livewire.

## Pliki
| Plik | Co robi |
|---|---|
| `reseed-demo.sh` | Czyści **lokalną** bazę (`migrate:fresh --seed`), dokłada dane demo z `demo-data.php` i ustawia hasło admina. Odmawia, gdy kontener nie ma `APP_ENV=local`. |
| `demo-data.php` | Seriale, programy TV, zgłoszenia, opinie i historia zadań AI do zrzutów. |
| `screenshots.mjs` | Sprawdza 16 stron panelu (kod 200, brak błędów JS) i zapisuje zamazane zrzuty 2880×1800 oraz `check-report.txt`. |
| `walkthrough.mjs` | Film ok. 2:30: widoczny kursor, znaczniki kliknięć, podpisy (EN, opcjonalnie PL) i prawdziwe akcje (generowanie opisu AI, moderacja, opinie, feature flagi, nowy klucz API). |
| `record.sh` | Uruchamia `walkthrough.mjs` i zamienia nagranie na mp4 (H.264, `faststart`). |
| `overlay.mjs` | Wspólna nakładka: zamazywanie, kursor, znaczniki kliknięć i podpisy (stopka strony z publicznym kontaktem zostaje widoczna). |
| `prepare-site-demo.sh` + `site-demo-data.php` | Dane pod stronę: plan „public” z generowaniem dla klucza demo (jak na produkcji), prawdziwe opisy AI seriali i programów TV zamiast tekstu z fabryk, bez polskiego opisu „The Dark Knight” (film generuje go na żywo). |
| `site-screenshots.mjs` | 12 zrzutów strony (10 na komputer 2880×1800, 2 na telefon 1170×2532), z kontrolą błędów API i JS. |
| `site-walkthrough.mjs` + `record-site.sh` | Film ok. 1:40 po stronie: wyszukiwanie, film, biografia, generowanie opisu po polsku kluczem demo, status zadania, porównanie, serial, zmiana języka. |
| `favicon-png.mjs` | Renderuje `frontend/public/favicon.svg` do PNG (ikona Apple, podgląd). |

## Jak odświeżyć materiały
1. Lokalny stack działa (`docker compose up -d`), a w głównym `.env` jest ważny `OPENAI_API_KEY`. Generowanie w filmie idzie przez prawdziwe OpenAI (`AI_SERVICE=real`, ułamek centa); w trybie `mock` opis byłby stałym tekstem po angielsku.
2. Zależności (raz):
   ```bash
   cd scripts/portfolio-media && npm ci && npx playwright install chromium
   ```
3. Dane demo (czyści lokalną bazę):
   ```bash
   ADMIN_PASSWORD=<lokalne hasło> scripts/portfolio-media/reseed-demo.sh
   ```
4. Zrzuty i film (z katalogu `scripts/portfolio-media`):
   ```bash
   ADMIN_EMAIL=admin@moviemind.local ADMIN_PASSWORD=<lokalne hasło> node screenshots.mjs out/screenshots
   ADMIN_EMAIL=admin@moviemind.local ADMIN_PASSWORD=<lokalne hasło> ./record.sh out/video
   ```
   Film wykonuje akcje na danych, więc przed kolejnym nagraniem powtórz krok 3.
5. Obejrzyj wynik, zwłaszcza sceny Jobs Dashboard i tworzenia klucza API (zamazanie). Zrzuty do strony konwertuj do webp, np. `cwebp -q 82 -resize 1920 0 in.png -o out.webp`, i wgraj do Portfolio360 `docs/hub/moviemind/`.

## Strona dla użytkownika
1. Panel i dane jak wyżej (krok 3), potem:
   ```bash
   scripts/portfolio-media/prepare-site-demo.sh   # odczekaj ok. minuty na Horizon
   cd frontend && npm run dev                      # osobny terminal
   ```
2. Film, potem zrzuty (zrzut 04 pokazuje polski opis utworzony w filmie):
   ```bash
   cd scripts/portfolio-media
   ./record-site.sh out/site
   node site-screenshots.mjs out/site/shots
   ```
   Przed ponownym nagraniem filmu uruchom znowu `prepare-site-demo.sh`.
3. Zrzuty na telefon konwertuj z `-resize 780 0`, pozostałe jak w panelu.

Katalog `out/` i `node_modules/` nie trafiają do repo.
