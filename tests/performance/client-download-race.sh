#!/usr/bin/env bash
# Downloads the game client N times in parallel from the host (/download/<os>/<version>, streamed by PHP) and N times
# from the CDN (<cdn>/storage/clients/<file>), and prints the time, speed and SHA-256 check of every download plus the
# wall-clock total of each batch. Files are thrown away after hashing; nothing on the server changes.
#
#   bash tests/performance/client-download-race.sh [version] [parallel] [os]
#   bash tests/performance/client-download-race.sh 1.0.10 10 standalone
#
# Run it from a PC (Git Bash on Windows works), not from the host itself. The CDN must already allow
# */storage/clients/* (Bunny edge rule), or every CDN download fails with 403. The CDN batch warms the file first,
# so it measures cached downloads (what players get after a release once the first one has pulled it).
# The host batch puts N parallel 10 MB downloads on the live site (about 100 MB): keep N small.
set -u

VERSION="${1:-1.0.10}"
N="${2:-10}"
OS="${3:-standalone}"
HOST="${HOST:-https://aragonrsps.com}"
CDN="${CDN:-https://cdn.aragonrsps.com}"
EXT=".jar"; [ "$OS" = "windows" ] && EXT=".exe"
FILE="client_${OS}_${VERSION}${EXT}"

HOST_URL="$HOST/download/$OS/$VERSION"
CDN_URL="$CDN/storage/clients/$FILE"

if command -v sha256sum >/dev/null; then HASH="sha256sum"; else HASH="shasum -a 256"; fi
WANT=$(curl -s "$HOST/manifest.json" | grep -A4 "\"version\": \"$VERSION\"" | grep -o '"hash": "[0-9a-f]*"' | grep -o '[0-9a-f]\{64\}')
[ -z "$WANT" ] && echo "Note: version $VERSION is not in $HOST/manifest.json; hashes are not checked."

TMP=$(mktemp -d)
trap 'rm -rf "$TMP"' EXIT

one() { # one download: <label> <index> <url>
    local out="$TMP/$1_$2"
    local stats
    stats=$(curl -s -L -o "$out" --max-time 300 -w '%{http_code} %{time_total} %{size_download} %{speed_download} %{time_starttransfer}' "$3")
    local got ok="-"
    got=$($HASH "$out" 2>/dev/null | cut -c1-64)
    if [ -n "$WANT" ]; then [ "$got" = "$WANT" ] && ok="ok" || ok="MISMATCH"; fi
    rm -f "$out"
    echo "$1 $2 $stats $ok" >> "$TMP/results"
}

batch() { # <label> <url>
    local start end
    start=$(date +%s.%N 2>/dev/null || date +%s)
    for i in $(seq 1 "$N"); do one "$1" "$i" "$2" & done
    wait
    end=$(date +%s.%N 2>/dev/null || date +%s)
    awk -v s="$start" -v e="$end" -v l="$1" 'BEGIN { printf "%-5s batch wall clock: %.1f s\n", l, e - s }' >> "$TMP/totals"
}

echo "File: $FILE   parallel downloads per batch: $N"
echo "Host: $HOST_URL"
echo "CDN:  $CDN_URL"
echo

echo "Warming the CDN copy..."
curl -s -o /dev/null -w "  warm-up: HTTP %{http_code}, %{time_total}s\n" "$CDN_URL"

echo "Downloading $N in parallel from the host..."
batch host "$HOST_URL"
echo "Downloading $N in parallel from the CDN..."
batch cdn "$CDN_URL"

echo
printf "%-5s %3s %5s %9s %10s %9s %10s %s\n" from "#" http "total s" "MB" "MB/s" "1st byte s" hash
sort -k1,1 -k2,2n "$TMP/results" | awk '{ printf "%-5s %3s %5s %9.2f %10.2f %9.2f %10.2f %s\n", $1, $2, $3, $4, $5/1048576, $6/1048576, $7, $8 }'
echo
cat "$TMP/totals"
awk '{ t[$1]+=$4; n[$1]++; if ($4>m[$1]) m[$1]=$4; if ($3!=200) bad[$1]++ }
     END { for (k in t) printf "%-5s average %.2f s, slowest %.2f s, failed %d of %d\n", k, t[k]/n[k], m[k], bad[k]+0, n[k] }' "$TMP/results" | sort
