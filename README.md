# Link Monitor for TYPO3

Track, analyze, and manage 404 errors across your TYPO3 websites.

A PSR-15 middleware captures every 404 response and stores it with URL,
referrer, user agent, and site context — no frontend changes required.
Editors can review, filter, and clean up errors directly in the backend.

For redirect creation, pattern rules, and advanced bot filtering, see
[Link Monitor Pro](https://b13.com).

## Requirements

- TYPO3 v13.4+
- PHP 8.2+

## Installation

```bash
composer require b13/link-monitor
```

Then set up the database tables:

```bash
vendor/bin/typo3 extension:setup -e link_monitor
```

## How It Works

1. A visitor requests a URL that does not exist
2. TYPO3 returns a 404 response
3. The `CaptureNotFoundMiddleware` intercepts the response after page resolution
4. Bot traffic is filtered out automatically (basic user agent detection)
5. Backend users browsing the site are never tracked
6. The request URL, referrer, user agent, and site identifier are stored in
   `tx_link_monitor_entry`

## Backend Module

The **Link Monitor** module is located under **Site** in the TYPO3 backend
(alongside Redirects and Site Configuration).

Features:
- Paginated list of all recorded 404 hits
- Filter by site and date range
- Select and bulk-delete individual entries
- Delete all entries at once (optionally scoped to a site)

No TSconfig or access configuration required — standard backend user access
to the Site module is sufficient.

## Bot Filtering

A basic set of known bot user agent patterns is applied on every request.
Entries from crawlers, monitoring tools, and headless clients are discarded
before they reach the database.

The following pattern groups are matched (case-insensitive):

`bot`, `crawl`, `spider`, `slurp`, `mediapartners`, `fetcher`,
`lighthouse`, `pingdom`, `monitor`, `checker`, `wget`, `curl`,
`python-requests`, `go-http-client`, `facebookexternalhit`,
`twitterbot`, `linkedinbot`

For manageable, editor-controlled filter lists, see **Link Monitor Pro**.

## Cleanup

Remove entries older than the default retention period (90 days):

```bash
vendor/bin/typo3 link-monitor:cleanup
```

Options:

| Option | Default | Description |
|---|---|---|
| `--retention-days` | `90` | Delete entries older than N days |
| `--dry-run` | — | Preview without deleting |

Add this command to the TYPO3 scheduler (recommended: once per day).

For per-site retention configuration, see **Link Monitor Pro**.

## Multi-Site Support

The site identifier from TYPO3's site configuration is stored alongside each
entry. The backend module allows filtering by site, and the cleanup command
can be scoped per site in the Pro version.

## Privacy

Only technical request data is stored: the requested URL, the referrer header,
the raw user agent string, and the site identifier. No cookies, IP addresses,
or personal data are recorded.

Depending on your jurisdiction, the user agent string may be considered
personal data. Use the cleanup scheduler to enforce a short retention period
where required.

## License

GPL-2.0-or-later — see the [LICENSE](LICENSE) file for details.

## Related Extensions

- **[Link Monitor Pro](https://b13.com)** — redirect creation with URL similarity
  suggestions, pattern-based rules, error page grouping, advanced bot filtering,
  and per-site retention configuration
- **[Transparent Redirects](https://github.com/b13/transparent_redirects)** — manage
  TYPO3 redirects with full transparency

## Background, authors & maintenance

This extension was created by David Steeb in 2026 for [b13 GmbH, Stuttgart](https://b13.com).

[Find more TYPO3 extensions we have developed](https://b13.com/useful-typo3-extensions-from-b13-to-you)
that help us deliver value in client projects. As part of our work, we focus on
testing and best practices to ensure long-term performance, reliability, and
results in all our code.
