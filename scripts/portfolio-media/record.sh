#!/usr/bin/env bash
# Records the admin walkthrough and converts it to an H.264 mp4 for the web.
# Usage: ADMIN_EMAIL=... ADMIN_PASSWORD=... [CAPTIONS=en|pl] scripts/portfolio-media/record.sh <output dir>
set -euo pipefail
out=${1:?usage: record.sh <output dir>}
cd "$(dirname "$0")"
webm=$(node walkthrough.mjs "$out" | tail -1)
ffmpeg -loglevel error -y -i "$webm" -c:v libx264 -pix_fmt yuv420p -crf 23 -preset slow -movflags +faststart "${webm%.webm}.mp4"
echo "${webm%.webm}.mp4"
