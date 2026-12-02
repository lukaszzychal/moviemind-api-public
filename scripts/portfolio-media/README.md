# Materiały do portfolio: zrzuty i film panelu admina

> **Dla:** autora, przy odświeżaniu materiałów na `lukaszzychal.dev/pl/od-wizytowki-do-saas/`
> **Gotowe materiały:** repo Portfolio360, `docs/hub/moviemind/`

Skrypty nagrywają **lokalny** panel admina (`http://localhost:8000`) na danych demo. Dane wrażliwe są zamazywane w przeglądarce od pierwszej klatki: e-maile, hasła, prefiksy i treść kluczy API, identyfikatory zadań i inne długie identyfikatory, także po odświeżeniu tabel przez Livewire.

## Pliki
| Plik | Co robi |
|---|---|
| `reseed-demo.sh` | Czyści **lokalną** bazę (`migrate:fresh --seed`), dokłada dane demo z `demo-data.php` i ustawia hasło admina. Odmawia, gdy kontener nie ma `APP_ENV=local`. |
| `demo-data.php` | Seriale, programy TV, zgłoszenia, opinie i historia zadań AI do zrzutów. |
| `screenshots.mjs` | Sprawdza 16 stron panelu (kod 200, brak błędów JS) i zapisuje zamazane zrzuty 2880×1800 oraz `check-report.txt`. |
| `walkthrough.mjs` | Film ok. 2:30: widoczny kursor, znaczniki kliknięć, podpisy (EN, opcjonalnie PL) i prawdziwe akcje (generowanie opisu AI, moderacja, opinie, feature flagi, nowy klucz API). |
| `record.sh` | Uruchamia `walkthrough.mjs` i zamienia nagranie na mp4 (H.264, `faststart`). |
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

Katalog `out/` i `node_modules/` nie trafiają do repo.
