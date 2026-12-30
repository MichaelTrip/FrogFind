# FrogFind

A search engine and web reader for vintage computers, based on the original
FrogFind project by Action Retro. This fork brings the 2023 codebase forward
with a modern PHP backend and features inspired by the current FrogFind 2.0
site: weather, news and reading preferences.

Love the frog. Be the frog.

## Docker

Start FrogFind on port 8080:

```sh
docker compose up -d --build
```

Open [http://localhost:8080](http://localhost:8080). The container runs Apache
as a non-root user and has a health check at `/health.php`. A named volume
persists the SQLite cache, rate limits and upstream back-off state. Compose also starts a private SearXNG instance for fallback searches. The
Dockerfile supports Linux AMD64 and ARM64.

For a custom installation, copy `.env.example` to `.env`, edit the settings
and recreate the container with `docker compose up -d`. Example:

```dotenv
FROGFIND_NEWS_FEEDS='["https://feeds.bbci.co.uk/news/rss.xml"]'
FROGFIND_WEATHER_LOCATION='Amsterdam, Netherlands'
```

News supports RSS and Atom at `/news/`. Weather uses Open-Meteo at
`/weather/`, with a city or postal code search and a configurable default
location. Open-Meteo's free public API is for non-commercial use.
Images are shown inline by default. Reading preferences at `/options/` let visitors choose linked images,
article pagination and text size. Preferences use an optional cookie.

## Configuration

| Environment variable | Default | Description |
| --- | --- | --- |
| `FROGFIND_PORT` | 8080 | Compose host port |
| `FROGFIND_RETRO_ONLY` | 1 | Require a recognized classic browser for interactive features. Set to 0 for development or testing. |
| `FROGFIND_RETRO_ALLOW_AGENTS` | `[]` | JSON array of exact additional User-Agent strings |
| `FROGFIND_DATA_DIR` | `data/` (container: `/var/lib/frogfind`) | Writable state directory, outside the web root |
| `FROGFIND_USER_AGENTS` | Built-in browser list | JSON array of User-Agents, selected randomly per outbound request and reused across redirects |
| `FROGFIND_SEARXNG_URL` | `http://searxng:8080` in Compose | Trusted SearXNG base URL with JSON search enabled; empty disables the fallback |
| `FROGFIND_CACHE_TTL` | 900 | Search cache lifetime in seconds |
| `FROGFIND_UPSTREAM_INTERVAL_MS` | 1000 | Minimum start-to-start interval between DuckDuckGo searches |
| `FROGFIND_BACKOFF_INITIAL` | 60 | Initial back-off in seconds |
| `FROGFIND_BACKOFF_MAX` | 1800 | Maximum exponential back-off in seconds (longer Retry-After headers take precedence) |
| `FROGFIND_HTTP_TIMEOUT` | 15 | Outbound HTTP timeout in seconds |
| `FROGFIND_CONNECT_TIMEOUT` | 5 | Connection timeout in seconds |
| `FROGFIND_LIMIT_SEARCH` | 30 | Searches per IP per minute |
| `FROGFIND_LIMIT_READ` | 60 | Article and download requests per IP per minute |
| `FROGFIND_LIMIT_IMAGE` | 120 | Compressed image requests per IP per minute |
| `FROGFIND_LIMIT_NEWS` | 30 | News requests per IP per minute |
| `FROGFIND_LIMIT_WEATHER` | 30 | Weather requests per IP per minute |
| `FROGFIND_TRUSTED_PROXIES` | empty | Comma-separated exact proxy IP addresses |
| `FROGFIND_NEWS_FEEDS` | `[]` | JSON array of up to ten RSS/Atom URLs |
| `FROGFIND_WEATHER_LOCATION` | empty | Default city or postcode |

Classic-browser access is enabled by default on search, reader, image, news,
weather and options pages. The About page and health check remain public.
Recognized browsers include Netscape 1–9, Internet Explorer 1–8, Opera
through 12, Firefox through 52, Chrome/Chromium through 49, Safari and iCab
through 5, plus vintage-specific and text browsers such as IBrowse,
Voyager, NetSurf and Lynx. Modern Windows, macOS and mobile platform markers
are rejected for conventional browsers. This is a User-Agent compatibility
filter, so clients can impersonate an admitted browser; server-side rate
limiting continues to apply. Add an exact User-Agent to
`FROGFIND_RETRO_ALLOW_AGENTS` if a vintage client is not recognized.

A limit of zero disables the corresponding IP limit. Keep trusted proxies
restricted to addresses you control, and configure those proxies to append or
replace `X-Forwarded-For`. Without trusted proxies, FrogFind uses the
connection's IP address. Limits and caching work without JavaScript and
CAPTCHA. Search requests share the same upstream request budget across
processes. Cached results can be served for up to 24 hours during upstream
failures. DuckDuckGo may still reject searches from the server. If no cached DuckDuckGo
results are available, FrogFind uses SearXNG, with its own cached results and
request budget. The bundled SearXNG service uses Brave, Bing, Google and Mwmbl,
without enabling its DuckDuckGo engine. The service is accessible to FrogFind
over the Compose network. Its configuration and cache use separate persistent
volumes. For an existing SearXNG instance, set `FROGFIND_SEARXNG_URL` to its
trusted base URL and enable JSON under `search.formats`.

The shared HTTP client validates DNS addresses and each redirect, pins the
connection to a public address, verifies TLS certificates and limits response
sizes. Articles and downloads are limited to 8 MB, images to 8 MB and 12
megapixels. JPEG, PNG, GIF, WebP, AVIF and BMP images are resized proportionally and served as JPEG or PNG. Inline images fit within 160 × 120 pixels, and the image viewer fits within 300 × 200 pixels. Wikipedia articles retain headings, tables, infoboxes and captions. The data
directory must remain private. SQLite and the search lock are intended for
a single container with a local persistent volume.

## Published Docker images

The CI pipeline publishes both images to GitHub Container Registry after
the PHP and container checks pass:

- `ghcr.io/michaeltrip/frogfind`
- `ghcr.io/michaeltrip/frogfind-searxng`

Pushes to `main` publish `main`, `latest` and commit SHA tags. Version tags
such as `v2.0.0` publish the Git tag, semantic version and commit SHA tags.
Both images support `linux/amd64` and `linux/arm64`. Pull requests run
the checks without publishing.

To use the published images instead of building locally:

```sh
docker compose -f compose.yaml -f compose.release.yaml pull
docker compose -f compose.yaml -f compose.release.yaml up -d
```

Set `FROGFIND_IMAGE_TAG` in `.env` or the shell to select a matching
version of both images (default: `latest`). The override also accepts
`FROGFIND_IMAGE` and `FROGFIND_SEARXNG_IMAGE` to change the registry image
names. If the GHCR packages are private, authenticate with a token that
has permission to pull them.

## Local development

PHP 8.5 or newer (8.x) with cURL, DOM, GD (JPEG, PNG, WebP and AVIF), mbstring, PDO
SQLite, URI and Composer is required. Install dependencies and serve the
`public/` directory, which retains the original public URLs.

```sh
composer install
php -S 127.0.0.1:8080 -t public
composer test
composer analyse
composer style
composer audit
```

GitHub Actions runs lint, tests, static analysis, code style, dependency
audits, multi-architecture builds and a Compose integration smoke test on
pushes and pull requests. The integration test checks the private SearXNG
service, cached search results, the classic-browser filter and rate limiting.
The reusable publishing workflow runs after the checks pass on the default
branch or version tags. Dependabot checks for Composer, container and GitHub
Actions updates weekly.

## Reports and feedback

Report bugs and suggestions via [GitHub Issues](https://github.com/MichaelTrip/FrogFind/issues).

## Credits

Original FrogFind by [Action Retro](https://github.com/ActionRetro/FrogFind).
Search results by DuckDuckGo, article extraction by FiveFilters Readability,
fallback search by [SearXNG](https://docs.searxng.org/), weather data by [Open-Meteo](https://open-meteo.com/).
