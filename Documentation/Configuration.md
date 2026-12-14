# Configuration

All settings live in the extension configuration:
*Admin Tools → Settings* in TYPO3 v13 or *System → Settings* in TYPO3 v14,
then *Extension Configuration → lost_found*.

![The extension configuration of lost_found in the Settings module, with the tabs basic, privacy, dashboard and cleanup; the basic tab shows retention days, the aggregation window, the query parameters to strip, the bot handling and the bot user-agent patterns.](Images/extension-configuration.png)

## General

| Setting | Default | Description |
|---|---|---|
| `retentionDays` | `30` | Days to keep entries before the cleanup deletes them |
| `rateLimitSeconds` | `60` | Aggregation window: hits on the same URL, site, referrer, traffic type and stored user agent within it share one database row |
| `stripQueryParameters` | `utm_source,utm_medium,utm_campaign,utm_term,utm_content,gclid,fbclid` | Query parameters removed before storage |
| `botHandling` | `classify` | `classify` stores bot hits with a flag, `exclude` drops them |
| `botPatterns` | empty (built-in list) | User-agent substrings that mark a request as bot traffic, one per line. Empty uses the built-in list, your own patterns replace it |

## Privacy

| Setting | Default | Description |
|---|---|---|
| `storeUserAgent` | `0` | Store the raw User-Agent header |
| `storeFullReferrer` | `0` | Store the referrer including query string and fragment |

See [Privacy](Privacy.md) before enabling either.

## Dashboard

| Setting | Default | Description |
|---|---|---|
| `dashboardWidgetThreshold` | `5` | Minimum hits for a URL to appear in the widget |
| `dashboardWidgetTimeframe` | `7d` | `24h` or `7d` |

## Cleanup

| Setting | Default | Description |
|---|---|---|
| `cleanupIgnoredEntries` | `0` | Whether the cleanup also deletes ignored entries |

## URL Normalization

Before storage, the requested URL is normalized so equivalent URLs are counted
together:

- Parameters from `stripQueryParameters` are removed.
- The remaining query parameters are sorted alphabetically.
- The fragment (`#…`) is always removed.

## Bot Detection

A request counts as bot traffic when its user agent contains one of the
`botPatterns` (case-insensitive), or when it sends no user agent at all. The
built-in list, used while `botPatterns` is empty, covers common search engine
crawlers, monitoring services, and HTTP libraries: `bot`, `crawl`, `spider`,
`slurp`, `mediapartners`, `fetcher`, `lighthouse`, `pingdom`, `monitor`,
`checker`, `wget`, `curl`, `scrapy`, `python-requests`, `go-http-client`,
`facebookexternalhit`, `twitterbot`, `linkedinbot`.

Your own patterns replace the built-in list rather than extend it. To add a
crawler, copy the list above into the field and append your pattern.

## Aggregation Window

Every hit is counted. To keep the table small during 404 spikes, hits on the
same URL, site, referrer, traffic type, and stored user agent within
`rateLimitSeconds` are
added to one database row instead of creating a row each: the first hit
inserts the row, every further hit in the window increments its hit counter.
After the window, the next hit starts a new row.

As a consequence, "first seen" and "last seen" are accurate to the length of
the window. With `storeUserAgent` enabled, each user agent gets its own row.
Set the window to `0` to store one row per hit.

Hits on a URL that is ignored on its site are added to its latest ignored row
with the same referrer, traffic type and user agent, whatever the window. The
row then shows the time of the last hit. An ignored URL therefore does not add
rows, however often it is requested.

Whether two URLs count as the same depends on the database. SQLite and
PostgreSQL compare them case-sensitively. MariaDB and MySQL with their usual
case-insensitive collation treat `/Foo` and `/foo` as one URL: hits share a
row, and ignoring or deleting one affects both.

The extension uses no cache for this, so it works the same on setups with
several web servers.
