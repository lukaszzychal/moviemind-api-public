# Wdrożenie na VPS

> **Dla:** właściciela serwera / DevOps
> **Powiązane:** [BACKUP.md](BACKUP.md), `compose.vps.yml`

Stos: API (Nginx + PHP-FPM + Horizon + scheduler), serwer MCP, PostgreSQL 17, Redis.
Żaden kontener nie publikuje portów. Ruch wpuszcza reverse proxy (Caddy), które już działa na serwerze.

**SPOF:** jeden serwer, jedna baza. To świadomy kompromis kosztowy; chroni nas kopia poza serwerem.

## 1. Przygotowanie serwera

1. Architektura musi być `x86_64` (`uname -m`). CI buduje obrazy tylko na amd64.
2. Docker Compose ≥ 2.24 (zmienna `COMPOSE_ENV_FILES`).
3. Repozytorium w `/srv/apps/moviemind` (potrzebne są `compose.vps.yml` i `scripts/`).
4. Nazwa sieci Dockera, do której należy Caddy: `docker network ls`.
5. `rclone` oraz katalog kopii: `sudo install -d -m 700 -o deploy -g deploy /var/backups/moviemind`.
6. Zalecane 2 GB swapu, bo serwer dzielą inne aplikacje.
7. Pakiety GHCR są publiczne. Gdyby stały się prywatne, wykonaj `docker login ghcr.io` z tokenem `read:packages`.

## 2. Konfiguracja

Plik `api/.env` na serwerze (`chmod 600`), na podstawie `env/production.env.example`. Nie trafia do repo.

| Zmienna | Uwagi |
|---|---|
| `APP_KEY` | **ta sama** wartość co na Railway, inaczej nie odszyfrujesz istniejących danych |
| `APP_URL` | `https://moviemind-api.lukaszzychal.dev` |
| `CACHE_STORE`, `SESSION_DRIVER`, `QUEUE_CONNECTION` | `redis` |
| `APP_NAME`, `REDIS_PREFIX`, `CACHE_PREFIX` | jak na Railway |
| `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | nowe, własne; hasło losowe, bez znaku `$` |
| `PROXY_NETWORK` | sieć Dockera, w której jest Caddy (u nas: `proxy`) |
| `MCP_AUTH_TOKEN` | wartość `AUTH_TOKEN` usługi MCP |
| `MCP_LARAVEL_API_KEY`, `MCP_LARAVEL_ADMIN_TOKEN` | jak w usłudze MCP |
| `HORIZON_MAX_PROCESSES` | opcjonalnie, domyślnie `3` (limit RAM kontenera to 1,5 GB) |
| `IMAGE_TAG` | opcjonalnie, domyślnie `staging`; pełny `sha-…` przypina wersję |

Pozostałe sekrety (OpenAI, TMDb, admin, Horizon) skopiuj z Railway. Adresy bazy i Redisa z Railway
są ignorowane: `compose.vps.yml` je nadpisuje. Wartości ze znakiem `$` weź w pojedyncze cudzysłowy.

## 3. Uruchomienie

```bash
cd /srv/apps/moviemind
export COMPOSE_ENV_FILES=api/.env
docker compose -f compose.vps.yml pull   # po zerwanym połączeniu z GHCR ponów
docker compose -f compose.vps.yml up -d
docker compose -f compose.vps.yml ps
```

Caddy wczytuje pliki z `/srv/proxy/sites/*.caddy`. Utwórz `moviemind.caddy`, sprawdź `caddy validate`
i dopiero potem wykonaj `caddy reload`:

```caddyfile
moviemind-api.lukaszzychal.dev {
    reverse_proxy moviemind-api:80
}

moviemind-mcp.lukaszzychal.dev {
    reverse_proxy moviemind-mcp:8080
}
```

## 4. Próba przed przełączeniem

Użyj tymczasowej subdomeny i **kopii** bazy. W `api/.env` wyłącz wychodzące powiadomienia i webhooki,
bo scheduler i Horizon działają także na próbie.

## 5. Przełączenie danych

1. Dzień wcześniej obniż TTL rekordów DNS.
2. Zatrzymaj API i MCP na Railway (koniec zapisów).
3. Zrób dump. Klient `pg_dump` musi być w wersji 17 lub nowszej:
   `pg_dump --no-owner --no-acl "$RAILWAY_DATABASE_URL" > moviemind.sql`
   Adres bazy podaj przez zmienną środowiskową, nie wpisuj go w historię powłoki.
4. Na VPS zatrzymaj aplikację, odtwórz pustą bazę i wczytaj dump:

   ```bash
   C="docker compose -f compose.vps.yml"
   $C stop php mcp
   $C exec -T db sh -c 'dropdb --force -U "$POSTGRES_USER" "$POSTGRES_DB" && createdb -U "$POSTGRES_USER" "$POSTGRES_DB"'
   $C exec -T db sh -c 'psql -v ON_ERROR_STOP=1 --single-transaction -U "$POSTGRES_USER" -d "$POSTGRES_DB"' < moviemind.sql
   $C up -d
   ```

   Uwaga: `dropdb` kasuje bazę na VPS. Uruchamiaj tylko przed wpuszczeniem ruchu.
5. Porównaj liczbę wierszy (`movies`, `people`, `api_keys`) ze źródłem.
6. Przełącz DNS i sprawdź `https://moviemind-api.lukaszzychal.dev/api/v1/health`.

Redisa nie przenosimy: cache się odbuduje. Przed krokiem 2 poczekaj, aż kolejka w Horizonie będzie pusta.
Użytkownicy z sesją w Redisie zalogują się ponownie.

**Powrót:** do czasu przełączenia DNS wystarczy uruchomić usługi na Railway. Później trzeba też
przenieść z powrotem zapisy wykonane na VPS.

## 6. Kopie zapasowe

Cron użytkownika z dostępem do Dockera:

```cron
0 2 * * * cd /srv/apps/moviemind && BACKUP_RCLONE_REMOTE=r2crypt: ./scripts/backup-db.sh compose.vps.yml /var/backups/moviemind 14
0 4 * * 0 cd /srv/apps/moviemind && ./scripts/verify-restore-db.sh compose.vps.yml /var/backups/moviemind
```

Kopia na tym samym serwerze nie chroni przed jego awarią, dlatego zaszyfrowane kopie bazy trafiają też do
**Cloudflare R2**. Konfiguracja i odzysk: [BACKUP.md](BACKUP.md#kopia-poza-serwerem-cloudflare-r2).
Przed anulowaniem Railway wykonaj jedno pełne odtworzenie z R2.

## 7. Aktualizacja i wycofanie

```bash
export COMPOSE_ENV_FILES=api/.env
docker compose -f compose.vps.yml pull && docker compose -f compose.vps.yml up -d
```

Wycofanie: ustaw `IMAGE_TAG=sha-<pełny commit>` w `api/.env` i powtórz `up -d`.
Migracje bazy nie cofają się same.
