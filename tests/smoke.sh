#!/usr/bin/env bash
set -euo pipefail

base_url="${FROGFIND_SMOKE_URL:-http://127.0.0.1:8080}"
retro_agent='Mozilla/2.0 (Macintosh; I; 68K)'
modern_agent='Mozilla/5.0 (X11; Linux x86_64; rv:145.0) Gecko/20100101 Firefox/145.0'

curl --noproxy '*' -fsS "$base_url/health.php" | grep -x 'OK' >/dev/null
curl --noproxy '*' --http1.0 -A "$retro_agent" -fsS "$base_url/" | grep -F 'FrogFind!' >/dev/null
curl --noproxy '*' -A "$retro_agent" -fsS "$base_url/news/" | grep -F 'News' >/dev/null
curl --noproxy '*' -A "$retro_agent" -fsS "$base_url/weather/" | grep -F 'Weather' >/dev/null
curl --noproxy '*' -A "$retro_agent" -fsS "$base_url/options/" | grep -F 'Reading preferences' >/dev/null
curl --noproxy '*' -A "$retro_agent" -fsS "$base_url/?q=ci-fixture" | grep -F 'CI cached search result' >/dev/null
curl --noproxy '*' -A "$modern_agent" -fsS "$base_url/about.php" | grep -F 'MichaelTrip/FrogFind/issues' >/dev/null

for route in / '/?q=frog' '/read.php?a=https://example.com' '/image.php?i=https://example.com/image.jpg' '/image_compressed.php?i=https://example.com/image.jpg' /news/ /weather/ /options/; do
    code=$(curl --noproxy '*' -A "$modern_agent" -sS -o /dev/null -w '%{http_code}' "$base_url$route")
    if [[ "$code" != 403 ]]; then
        printf 'Expected HTTP 403 for %s, received %s\n' "$route" "$code" >&2
        exit 1
    fi
done

# The first request is refused by the outbound URL guard; the second reaches the IP limiter.
blocked_url="$base_url/read.php?a=http%3A%2F%2F127.0.0.1"
test "$(curl --noproxy '*' -A "$retro_agent" -sS -o /dev/null -w '%{http_code}' "$blocked_url")" = 502
test "$(curl --noproxy '*' -A "$retro_agent" -sS -o /dev/null -w '%{http_code}' "$blocked_url")" = 429
printf 'FrogFind container smoke tests passed.\n'
