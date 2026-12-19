# Lost & Found for TYPO3

> **Full documentation with screenshots and changelog:**
> [b13.com/typo3-extensions/lost-found/documentation](https://b13.com/typo3-extensions/lost-found/documentation?utm_source=readme&utm_medium=referral&utm_campaign=lost-found)

Track, analyze, and manage 404 errors across your TYPO3 websites.

A PSR-15 middleware captures every 404 response and stores it with URL,
referrer, site context, and a bot/human classification—no frontend changes
required.
Editors can review, filter, and clean up errors directly in the backend,
and a dashboard widget surfaces the most impactful broken links at a glance.

![The Lost & Found module with filters and the list of broken URLs](https://raw.githubusercontent.com/b13/lost-found/main/Documentation/Images/module-list.png)

## Documentation

Read it [on b13.com](https://b13.com/typo3-extensions/lost-found/documentation?utm_source=readme&utm_medium=referral&utm_campaign=lost-found) with screenshots and changelog,
or start at [Documentation/Index.md](Documentation/Index.md) in this repository.
Release notes are in [CHANGELOG.md](CHANGELOG.md).

## Requirements

- TYPO3 v13.4+ or v14.0+
- PHP 8.2+

## Installation

```bash
composer require b13/lost-found
```

Then set up the database tables:

```bash
vendor/bin/typo3 extension:setup -e lost_found
```

The extension's optional features depend on TYPO3 system extensions:

- The scheduled cleanup task requires `typo3/cms-scheduler`.
- The dashboard widget requires `typo3/cms-dashboard`.

Both are installed automatically when present in your project; if not,
the extension still works for tracking and the backend module.

## How It Works

1. A visitor requests a URL that does not exist
2. TYPO3 returns a 404 response
3. The `CaptureNotFoundMiddleware` intercepts the response after page resolution
4. Requests of logged-in backend users are never tracked
5. The request URL is normalized (UTM and other tracking parameters stripped,
   remaining query parameters sorted, fragment removed)
6. Bot traffic is either classified or excluded based on configuration
7. Repeated hits on the same URL within a short window are counted in one
   row, so 404 spikes do not flood the database
8. The request is stored in `tx_lostfound_entry`

## Backend Module

The **Lost & Found** module lives under **Link Management** in the TYPO3 backend
(alongside Redirects in v14; the group is registered automatically in v13).

Features:

- Paginated list of all recorded 404 hits, grouped by URL with hit counts
- Filter by site, period (24h / 7d / 30d / custom), referrer, minimum hits,
  and traffic type (humans only / bots only / all)
- Sort by hit count, last seen, first seen, URL, or site
- Drill down into the referrer breakdown of a URL with several referrers
- Mark URLs as ignored, restore them, or bulk-delete
- CSV export of the current filtered list
- Toggle to view ignored entries

## Dashboard Widget

A **Top 404 URLs** widget can be added to any TYPO3 dashboard. It shows
the most frequently requested 404 URLs above a configurable threshold,
with a configurable time window of 24 hours or 7 days. Bots and ignored
entries are excluded from the widget.

The widget links directly to the backend module so editors can act on
the issue in one click.

## Scheduled Cleanup

A scheduler task automatically removes entries older than the configured
retention period. Add the task in the TYPO3 Scheduler module — it picks up
its retention settings from the extension configuration.

The same logic is also exposed as a CLI command for cron-based deployments:

```bash
vendor/bin/typo3 lost-found:cleanup
```

| Option | Default | Description |
|---|---|---|
| `--retention-days` | extension config | Delete entries older than N days |
| `--dry-run` | — | Preview without deleting |
| `--include-ignored` | extension config | Also delete ignored entries |

## Configuration

All settings are managed through TYPO3's Extension Configuration: *Admin
Tools → Settings* in TYPO3 v13 or *System → Settings* in TYPO3 v14, then
*Extension Configuration → lost_found*.

| Setting | Default | Description |
|---|---|---|
| `retentionDays` | `30` | Days to keep entries before scheduled cleanup |
| `rateLimitSeconds` | `60` | Aggregation window: hits on the same URL within it share one row |
| `stripQueryParameters` | `utm_*,gclid,fbclid` | Comma-separated query parameters to strip during normalization |
| `botPatterns` | empty | User-agent substrings classifying bot traffic, one per line. Empty uses the built-in list, your own patterns replace it |
| `botHandling` | `classify` | `classify` records bot traffic with a flag; `exclude` discards it |
| `dashboardWidgetThreshold` | `5` | Min hits for a URL to appear in the widget |
| `dashboardWidgetTimeframe` | `7d` | Widget time window (`24h` or `7d`) |
| `cleanupIgnoredEntries` | `false` | Whether scheduled cleanup also deletes ignored entries |
| `storeUserAgent` | `false` | Persist the raw User-Agent header (for debugging only) |
| `storeFullReferrer` | `false` | Persist the referrer including query string and fragment |

## URL Normalization

Before storage and lookup the requested URL is normalized so logically
equivalent URLs deduplicate correctly:

- Tracking parameters (`utm_source`, `utm_medium`, `utm_campaign`, `utm_term`,
  `utm_content`, `gclid`, `fbclid` by default) are stripped — extend the list
  in extension configuration as needed.
- Remaining query parameters are sorted alphabetically.
- Fragment identifiers (`#…`) are always removed.

This means `/page?utm_source=newsletter&id=1` and `/page?id=1&utm_campaign=spring`
are tracked as the same URL with a combined hit count.

## Bot Filtering

Bot traffic is classified by a configurable list of user-agent substrings.
The default list covers the most common search-engine crawlers, monitoring
tools, and HTTP libraries.

In `botHandling = classify` mode (default), bot requests are stored and
flagged so editors can filter them out (or in) per query. In `exclude`
mode, bot requests are dropped at capture time and never written to the
database — useful when the volume of bot 404s would otherwise dwarf the
human traffic you actually want to triage.

## Multi-Site Support

The site identifier from TYPO3's site configuration is stored alongside each
entry. The backend module allows filtering by site, and editors only see the
sites whose root page is inside their web mounts.

## Events

A PSR-14 event `B13\LostFound\Event\NotFoundCapturedEvent` is dispatched
when a 404 creates a new open row. Hits added to an existing row within the
aggregation window and hits on ignored URLs do not fire the event.
Listen to it to integrate with Slack, monitoring, or external alerting:

```php
use B13\LostFound\Event\NotFoundCapturedEvent;

final class NotifySlackOn404Listener
{
    public function __invoke(NotFoundCapturedEvent $event): void
    {
        // $event->entry->url, ->referrer, ->siteIdentifier, ->isBot, ->userAgentCategory
    }
}
```

## Privacy

By default only technical request data is stored: the requested URL
(normalized, tracking parameters removed), the referrer reduced to scheme,
host, and path, the site identifier, and a bot/human classification. No
cookies, IP addresses, user-agent strings, names, or other personal data are
recorded.

Two settings widen this for debugging: `storeUserAgent` keeps the raw
User-Agent header, and `storeFullReferrer` keeps the referrer's query string
and fragment, which can contain search terms or session data. Enable them
only temporarily and keep `retentionDays` short while they are on.

The default 30-day retention plus the scheduled cleanup task keep storage
minimal; tighten `retentionDays` further if your privacy policy requires it.

## Related Extensions

- **[View Tracker](https://b13.com/typo3-extensions/view-tracker?utm_source=readme&utm_medium=referral&utm_campaign=lost-found)**—counts page views with a
  cache-safe tracking pixel. Where Lost & Found shows the requests that went
  nowhere, View Tracker shows which pages visitors actually read.
- **[Redirect Tracker](https://b13.com/typo3-extensions/redirect-tracker?utm_source=readme&utm_medium=referral&utm_campaign=lost-found)**—counts hits on
  redirects and QR codes. Lost & Found shows which redirects are missing,
  Redirect Tracker which ones are still used.

## Security

Please report security issues to security@b13.com, not to the public issue
tracker. [SECURITY.md](SECURITY.md) describes the process.

## License

GPL-2.0-or-later — see the [LICENSE](LICENSE) file for details.

## Credits

Lost & Found was created by David Steeb and is maintained by
[b13 GmbH](https://b13.com/?utm_source=readme&utm_medium=referral&utm_campaign=lost-found), Stuttgart, Germany.

[Read the Lost & Found documentation on b13.com](https://b13.com/typo3-extensions/lost-found/documentation?utm_source=readme&utm_medium=referral&utm_campaign=lost-found) or
[find more TYPO3 extensions we have developed](https://b13.com/typo3-extensions?utm_source=readme&utm_medium=referral&utm_campaign=lost-found)
that help us deliver value in client projects. As part of our work, we focus on
testing and best practices to ensure long-term performance, reliability, and
results in all our code.
