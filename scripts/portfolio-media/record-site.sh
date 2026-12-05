#!/usr/bin/env bash
# Records the public site walkthrough and converts it to an H.264 mp4 for the web.
# Needs the frontend dev server (cd frontend && npm run dev) and prepare-site-demo.sh first.
# Usage: [SITE_URL=http://localhost:5173] scripts/portfolio-media/record-site.sh <output dir>
set -euo pipefail
out=${1:?usage: record-site.sh <output dir>}
cd "$(dirname "$0")"
webm=$(node site-walkthrough.mjs "$out" | tail -1)
ffmpeg -loglevel error -y -i "$webm" -c:v libx264 -pix_fmt yuv420p -crf 23 -preset slow -movflags +faststart "${webm%.webm}.mp4"
echo "${webm%.webm}.mp4"
