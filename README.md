# aMule / eMule Stats (`known.met`)

> **English** · [Leer en español](README.es.md)

Zero-dependency PHP application to parse eMule / aMule binary `known.met` files and provide richer statistics and powerful string filtering over your shared file library.

## Features

- **Full binary `known.met` parser**: supports `0x0E`, `0x0F`, `0xE0`, and `0xE1` headers, 64-bit file sizes and upload counters (`HI+LO` and `UINT64`), MD4 & AICH hashes, upload priorities (including `PowerShare`), alternate filenames, Kad publish timestamps, and copyable `ed2k://` links.
- **Instant string filtering** (press `/` in the web UI):
  - Multiple terms (AND): `documentary 1080p`
  - Exact phrases: `"linux iso"`
  - Exclusions: `documentary 1080p -x265`
  - Alternatives (OR): `mkv | avi`
  - Optional **PCRE Regex** mode
  - Accent- and case-insensitive search across filename, alternate names, and MD4 hash
- **Combinable faceted filters**: upload activity presets (with uploads, cold/0 B uploaded, ratio ≥ 1x, super-seeded ≥ 5x, requested with 0 uploaded, ≥ 1 GiB, ≥ 4 GiB), category, extension, priority, year, minimum ratio, and minimum uploaded MiB.
- **Dynamic statistics on any filtered subset**:
  - Weighted global share ratio, plus average and median size and ratio
  - Filtered subset share of total library size and total uploaded bytes
  - Request acceptance rate and average bytes uploaded per accepted request
  - "Cold" space occupied by unshared files (0 B uploaded)
  - **Pareto concentration** (Top 1%, 5%, 10%, 20%; file count for 50% and 80% of uploads) and **Gini index**
  - Interactive breakdowns by category, extension, ratio buckets, size buckets, year, and upload priority
  - **Top 10 Rankings**: most uploaded, highest ratio, most requested, high demand with ratio < 1x (ideal candidates for PowerShare / higher priority), and largest cold files
- **Exports**: download the currently filtered view as **CSV** (UTF-8 with BOM) or **JSON**.
- **Localization**: available in **English (`en`)**, **Spanish (`es`)**, **French (`fr`)**, and **European Portuguese (`pt`)** with locale-aware number formatting.

## Requirements

- PHP 8.1+ (64-bit recommended for files and upload totals larger than 4 GiB).

## Setup (`known.met`)

Before running the app, create a symbolic link to your `known.met` file in the project root directory:

**Linux / macOS (aMule):**
```bash
ln -s ~/.aMule/known.met known.met
```

**Windows (eMule, in Command Prompt as Administrator or with Developer Mode enabled):**
```cmd
mklink known.met "%APPDATA%\eMule\config\known.met"
```

You can also copy `known.met` directly into the project root or pass a custom path via the `KNOWN_MET_PATH` environment variable (e.g. `KNOWN_MET_PATH=/path/to/known.met php -S 127.0.0.1:8080 router.php`). `known.met` is listed in `.gitignore` so it is never committed by mistake.

## Web Usage

```bash
php -S 127.0.0.1:8080 router.php
```

Open `http://127.0.0.1:8080` in your browser.

Language is automatically detected from the browser `Accept-Language` header (falling back to English) and can be switched anytime from the top bar (`ES` / `EN` / `FR` / `PT`) or with `?lang=en` (`es`, `en`, `fr`, `pt`).

## CLI Usage

```bash
php cli.php --help
php cli.php --breakdowns --top --no-list
php cli.php -q "documentary 1080p -x265"
php cli.php -l pt -e mkv --activity ratio_1 -s ratio -n 20
php cli.php -q '\.(epub|pdf)$' -r --csv > books.csv
```

The CLI detects `AMULE_STATS_LANG`, `LC_ALL`, `LC_MESSAGES`, or `LANG` automatically when `-l` / `--lang` is not passed.

## Security & Privacy

- **Keep it local**: always bind to `127.0.0.1` (`php -S 127.0.0.1:8080 router.php`), never expose the dashboard publicly (`0.0.0.0`) without authentication, since `known.met` contains your full shared-file history.
- **Direct file download protection**:
  - For PHP's built-in server, pass `router.php` so `*.met`, dotfiles, `src/`, `lang/`, `templates/`, `tests/`, and `cli.php` return `403 Forbidden`.
  - For Apache, `.htaccess` is included and blocks those paths automatically.
  - For Nginx, block direct access to `*.met` and internal folders:
    ```nginx
    location ~* (\.met$|/\.) { deny all; }
    location ~* ^/(src|lang|templates|tests)/ { deny all; }
    location ~* ^/(cli|router)\.php$ { deny all; }
    ```

## Tests & Synthetic Demo Data

Run the automated test suite (generates a synthetic binary `known.met` and verifies parsing, 64-bit sizes/transfers, filtering, analytics, i18n parity, and `router.php` security rules):

```bash
php tests/run_tests.php
```

You can also generate a sample synthetic `known.met` to preview the web dashboard without using real data:

```bash
php tests/run_tests.php --generate /tmp/demo-known.met
KNOWN_MET_PATH=/tmp/demo-known.met php -S 127.0.0.1:8080 router.php
```

## License

[GNU General Public License v3.0](LICENSE)
