# Cloudflare R2: konfiguracja kopii zapasowych

Instrukcja jednorazowa: od pustego konta R2 do połączenia z serwera VPS.
Jak działają same kopie i odzyskiwanie: [BACKUP.md](BACKUP.md).

> Tokenu, hasła ani soli nie wklejaj do czatu, repozytorium ani zrzutów ekranu.
> Jeśli klucz wycieknie, usuń token w Cloudflare i utwórz nowy.

## Stan (2026-11-29)

| Krok | Stan |
|---|---|
| Subskrypcja R2, bucket, reguły | zrobione (reguły potwierdzone przez właściciela) |
| Token R2 | zrobione (potwierdzone przez właściciela) |
| `rclone` 1.60.1 na `portfolio-demo` | zrobione |
| `rclone.conf` na serwerze (prawa `600`) | zrobione |
| Plik testowy: wysyłka, odczyt, zgodność treści, szyfrowanie | zrobione |
| Bucket lock: usunięcie kluczem z serwera odrzucone (`ObjectLockedByBucketPolicy`) | zrobione |
| Wysyłka i odzyskanie prawdziwej kopii bazy | do zrobienia |
| Cron | do zrobienia, po wdrożeniu MovieMind na VPS |

## 1. Bucket

Cloudflare → Storage & databases → R2 Object Storage → Create bucket.

| Pole | Wartość |
|---|---|
| Nazwa | `moviemind-backups` |
| Lokalizacja | Specify jurisdiction → European Union (EU); później nie można jej zmienić |
| Default storage class | Standard (tylko ona ma darmowy limit 10 GB) |
| Public Development URL, Custom Domains | wyłączone |

## 2. Reguły (bucket → Settings)

| Sekcja | Nazwa | Prefix | Ustawienie |
|---|---|---|---|
| Object Lifecycle Rules | `Default Multipart Abort Rule` | brak | domyślna, zostaje |
| Object Lifecycle Rules | `delete-after-30-days` | brak | Delete uploaded objects after 30 days |
| Bucket Lock Rules | `lock-14-days` | brak | 14 dni, nie Indefinite |

Retencja (bucket lock): przez 14 dni od wysłania kopii nie da się jej usunąć ani nadpisać, nawet kluczami
z serwera. Kto przejmie konto Cloudflare, może usunąć samą regułę, dlatego konto powinno mieć 2FA.

Nie są potrzebne: Workers Paid, On Demand Migration, CORS, Local Uploads.

## 3. Token

R2 → Manage API tokens → Create Account API token.

| Pole | Wartość |
|---|---|
| Nazwa | `moviemind-vps-backup` |
| Permissions | Object Read & Write |
| Buckets | tylko `moviemind-backups` |
| TTL | Forever |
| Client IP filtering | puste na start; po udanej wysyłce można ograniczyć do adresu VPS |

W menedżerze haseł zapisz Access Key ID, Secret Access Key (widoczny tylko raz) i endpoint
`https://<ACCOUNT_ID>.eu.r2.cloudflarestorage.com`. „Token value” nie jest używany.

## 4. Połączenie z serwera

1. W menedżerze haseł wygeneruj **dwa różne** losowe hasła (np. po 40 znaków) i zapisz je jako
   `R2 crypt password` i `R2 crypt salt`. **Bez nich kopii nie da się odczytać.**
2. Na serwerze: `sudo apt-get install --no-install-recommends rclone`.
3. W zwykłym terminalu, jako użytkownik crona (`deploy`), uruchom [`scripts/setup-r2.sh`](../../scripts/setup-r2.sh):

   ```bash
   scp scripts/setup-r2.sh portfolio-demo:setup-r2.sh
   ssh -t portfolio-demo ./setup-r2.sh
   ```

Skrypt pyta o endpoint, klucze, hasło i sól (wpisywanie ukryte), sprawdza ich format i tworzy
`~/.config/rclone/rclone.conf` z prawami `600`. Istniejącego pliku nie nadpisuje. Na końcu sprawdza
połączenie, tylko odczytem. W pliku powstają dwa remote:

- `r2`: bucket `moviemind-backups` (S3, provider Cloudflare),
- `r2crypt`: szyfrowany folder `r2:moviemind-backups/db`.

Hasło i sól są w pliku tylko zaciemnione (`rclone obscure`), nie zaszyfrowane: kto odczyta plik, odczyta też je.

## 5. Sprawdzenie

```bash
rclone lsf r2:moviemind-backups   # działają klucze (pusty wynik jest poprawny)
rclone listremotes                # r2: i r2crypt:
```

Cron, wysyłka i test odzyskania: [BACKUP.md](BACKUP.md). Plik wysłany do testu zostanie w buckecie co najmniej
14 dni (bucket lock).

## Znany problem

Na `rclone` 1.60.1 z Ubuntu 24.04 pierwsza próba wysyłki zgłosiła `NotImplemented` (501), a ponowienie zakończyło
się sukcesem: plik był w R2 i jego treść się zgadzała. Przyczyna nie jest potwierdzona. Domyślne ponowienia
`rclone` (3) to obsługują, więc nie ustawiaj `--retries 1`. Duży plik (wysyłka wieloczęściowa) nie był testowany.
