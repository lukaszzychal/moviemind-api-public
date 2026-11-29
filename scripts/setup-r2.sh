#!/usr/bin/env bash
# Creates the rclone remotes for the MovieMind backups. Secrets are read hidden
# and never passed as command arguments, so they stay out of history and ps.
set -euo pipefail
umask 077
conf="${RCLONE_CONFIG:-$HOME/.config/rclone/rclone.conf}"
export RCLONE_CONFIG="$conf"
bucket=moviemind-backups

if [ -s "$conf" ]; then echo "Plik $conf juz istnieje - przerywam, niczego nie zmieniam."; exit 1; fi

ask_hidden() { # prompt, variable name
  local v=''
  IFS= read -rsp "$1: " v; echo
  v="${v//$'\r'/}"; v="${v#"${v%%[![:space:]]*}"}"; v="${v%"${v##*[![:space:]]}"}"
  [ -n "$v" ] || { echo "Puste pole - przerywam."; exit 1; }
  printf -v "$2" '%s' "$v"
}

# Reports only the length and kind of mistake, never the value itself.
ask_hex() { # label, expected length, variable name
  local value attempt
  for attempt in 1 2 3; do
    ask_hidden "$1 ($2 znaki, ukryte)" value
    if [[ "$value" =~ ^[0-9a-f]+$ ]] && [ "${#value}" -eq "$2" ]; then printf -v "$3" '%s' "$value"; return; fi
    echo "  To nie jest $1: wklejono ${#value} znakow, oczekiwano $2 (tylko 0-9 i a-f)."
    if [ "${#value}" -eq 32 ] && [ "$2" -eq 64 ]; then echo "  Wyglada na Access Key ID zamiast Secret."
    elif [ "${#value}" -eq 64 ] && [ "$2" -eq 32 ]; then echo "  Wyglada na Secret zamiast Access Key ID."
    elif [[ "$value" == https://* ]]; then echo "  Wyglada na endpoint."
    elif [[ ! "$value" =~ ^[0-9a-f]+$ ]]; then echo "  Sa tu inne znaki: to moze byc Token value albo inny tekst ze schowka."
    fi
  done
  echo "Trzy nieudane proby - przerywam, niczego nie zapisalem."; exit 1
}

IFS= read -rp "Endpoint R2 (https://...eu.r2.cloudflarestorage.com): " endpoint
endpoint="${endpoint//[[:space:]]/}"; endpoint="${endpoint%/}"; endpoint="${endpoint%/"$bucket"}"
[[ "$endpoint" =~ ^https://[0-9a-f]{32}\.eu\.r2\.cloudflarestorage\.com$ ]] || { echo "Niepoprawny endpoint (ma konczyc sie na .eu.r2.cloudflarestorage.com)."; exit 1; }
ask_hex "Access Key ID" 32 key
ask_hex "Secret Access Key" 64 secret
ask_hidden "Haslo crypt (ukryte)" p1
ask_hidden "Haslo crypt ponownie" p1b
[ "$p1" = "$p1b" ] || { echo "Hasla sa rozne."; exit 1; }
ask_hidden "Sol crypt (ukryte)" p2
ask_hidden "Sol crypt ponownie" p2b
[ "$p2" = "$p2b" ] || { echo "Sole sa rozne."; exit 1; }
[ "$p1" != "$p2" ] || { echo "Haslo i sol musza byc rozne."; exit 1; }
[ "${#p1}" -ge 20 ] && [ "${#p2}" -ge 20 ] || { echo "Haslo i sol: minimum 20 znakow."; exit 1; }

o1="$(printf '%s\n' "$p1" | rclone obscure -)"
o2="$(printf '%s\n' "$p2" | rclone obscure -)"

mkdir -p "$(dirname "$conf")"; chmod 700 "$(dirname "$conf")"
cat > "$conf" <<CONF
[r2]
type = s3
provider = Cloudflare
access_key_id = $key
secret_access_key = $secret
region = auto
endpoint = $endpoint
no_check_bucket = true

[r2crypt]
type = crypt
remote = r2:$bucket/db
password = $o1
password2 = $o2
CONF
chmod 600 "$conf"
echo "Zapisano $conf"

if [ "${SKIP_CHECK:-}" = 1 ]; then exit 0; fi
if rclone --retries 1 --low-level-retries 2 lsf "r2:$bucket" >/dev/null; then echo "OK: polaczenie z R2 dziala."
else echo "BLAD polaczenia. Usun plik ($conf) i uruchom skrypt ponownie."; exit 1; fi
