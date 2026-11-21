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
# Options (environment): RATE=1M caps each download's speed, which keeps N PHP processes busy on the host for the whole
# download like real players on slower lines do (a load test: the site may answer 503/508 while it runs);
# ONLY=host|cdn runs one batch; PROBE_URL is fetched once a second during each batch to show how the site answers.
# With CLIENT_CDN_URL on, /download/... redirects to the CDN, so the host batch is skipped: empty it on the server
# (and php artisan config:cache) to test the host.
#   RATE=1M ONLY=host bash tests/performance/client-download-race.sh 1.0.10 40 standalone
set -u

VERSION="${1:-1.0.10}"
N="${2:-10}"
OS="${3:-standalone}"
HOST="${HOST:-https://aragonrsps.com}"
CDN="${CDN:-https://cdn.aragonrsps.com}"
RATE="${RATE:-}"                       # e.g. RATE=1M caps each download at 1 MB/s, like a player on a slow line
ONLY="${ONLY:-both}"                   # host, cdn or both
PROBE_URL="${PROBE_URL:-$HOST/api/cache/patches/latest}"   # what the launcher asks first; shows whether the site still answers
EXT=".jar"; [ "$OS" = "windows" ] && EXT=".exe"
FILE="client_${OS}_${VERSION}${EXT}"

HOST_URL="$HOST/download/$OS/$VERSION"
CDN_URL="$CDN/storage/clients/$FILE"

if command -v sha256sum >/dev/null; then HASH="sha256sum"; else HASH="shasum -a 256"; fi
WANT=$(curl -s "$HOST/manifest.json" | grep -A4 "\"version\": \"$VERSION\"" | grep -o '"hash": "[0-9a-f]*"' | grep -o '[0-9a-f]\{64\}')
[ -z "$WANT" ] && echo "Note: version $VERSION is not in $HOST/manifest.json; hashes are not checked."

TMP=$(mktemp -d)
trap 'rm -rf "$TMP"' EXIT

RATE_ARGS=(); [ -n "$RATE" ] && RATE_ARGS=(--limit-rate "$RATE")

one() { # one download: <label> <index> <url>
    local out="$TMP/$1_$2"
    local stats
    stats=$(curl -s -L -o "$out" --max-time 300 "${RATE_ARGS[@]}" -w '%{http_code} %{time_total} %{size_download} %{speed_download} %{time_starttransfer}' "$3")
    local got ok="-"
    got=$($HASH "$out" 2>/dev/null | cut -c1-64)
    if [ -n "$WANT" ]; then [ "$got" = "$WANT" ] && ok="ok" || ok="MISMATCH"; fi
    rm -f "$out"
    echo "$1 $2 $stats $ok" >> "$TMP/results"
}

probe() { # <label>: hits PROBE_URL once a second until the batch's flag file is gone (the site seen by others)
    while [ -f "$TMP/running" ]; do
        curl -s -o /dev/null --max-time 15 -w "$1 %{http_code} %{time_total}\n" "$PROBE_URL" >> "$TMP/probes"
        sleep 1
    done
}

batch() { # <label> <url>
    local start end pids=()
    touch "$TMP/running"
    probe "$1" &
    local probe_pid=$!
    start=$(date +%s.%N 2>/dev/null || date +%s)
    for i in $(seq 1 "$N"); do one "$1" "$i" "$2" & pids+=($!); done
    wait "${pids[@]}"
    end=$(date +%s.%N 2>/dev/null || date +%s)
    rm -f "$TMP/running"
    wait "$probe_pid"
    awk -v s="$start" -v e="$end" -v l="$1" 'BEGIN { printf "%-5s batch wall clock: %.1f s\n", l, e - s }' >> "$TMP/totals"
}

echo "File: $FILE   parallel downloads per batch: $N${RATE:+   each capped at $RATE/s}"
echo "Host: $HOST_URL"
echo "CDN:  $CDN_URL"
echo "Site probe during each batch: $PROBE_URL (once a second)"
echo

if [ "$ONLY" != "cdn" ]; then
    where=$(curl -s -o /dev/null -w '%{http_code} %{redirect_url}' "$HOST_URL")
    if [ "${where%% *}" != "200" ]; then
        echo "The host address answers ${where} (CLIENT_CDN_URL is on), so a host batch would test the CDN."
        echo "Empty CLIENT_CDN_URL on the server and run php artisan config:cache to test the host. Skipping it."
        [ "$ONLY" = "host" ] && exit 1
        ONLY="cdn"
    fi
fi

if [ "$ONLY" != "host" ]; then
    echo "Warming the CDN copy..."
    curl -s -o /dev/null -w "  warm-up: HTTP %{http_code}, %{time_total}s\n" "$CDN_URL"
fi
if [ "$ONLY" != "cdn" ]; then
    echo "Downloading $N in parallel from the host..."
    batch host "$HOST_URL"
fi
if [ "$ONLY" != "host" ]; then
    echo "Downloading $N in parallel from the CDN..."
    batch cdn "$CDN_URL"
fi

echo
printf "%-5s %3s %5s %9s %10s %9s %10s %s\n" from "#" http "total s" "MB" "MB/s" "1st byte s" hash
sort -k1,1 -k2,2n "$TMP/results" | awk '{ printf "%-5s %3s %5s %9.2f %10.2f %9.2f %10.2f %s\n", $1, $2, $3, $4, $5/1048576, $6/1048576, $7, $8 }'
echo
cat "$TMP/totals"
awk '{ t[$1]+=$4; n[$1]++; if ($4>m[$1]) m[$1]=$4; if ($3!=200) bad[$1]++ }
     END { for (k in t) printf "%-5s average %.2f s, slowest %.2f s, failed %d of %d\n", k, t[k]/n[k], m[k], bad[k]+0, n[k] }' "$TMP/results" | sort
echo
echo "Site probe ($PROBE_URL) while each batch ran:"
[ -f "$TMP/probes" ] && awk '{ n[$1]++; t[$1]+=$3; if ($3>m[$1]) m[$1]=$3; if ($2!=200) { bad[$1]++; codes[$1]=codes[$1] " " $2 } }
     END { for (k in n) printf "%-5s %d requests, average %.2f s, slowest %.2f s, failed %d%s\n", k, n[k], t[k]/n[k], m[k], bad[k]+0, (bad[k] ? " (HTTP" codes[k] ")" : "") }' "$TMP/probes" | sort
