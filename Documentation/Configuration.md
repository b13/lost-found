# Configuration

All settings live in the extension configuration:
*Admin Tools → Settings → Extension Configuration → link_monitor*.

## General

| Setting | Default | Description |
|---|---|---|
| `retentionDays` | `30` | Days to keep entries before the cleanup deletes them |
| `rateLimitSeconds` | `60` | Minimum interval between two stored hits for the same URL and site |
| `stripQueryParameters` | `utm_source,utm_medium,utm_campaign,utm_term,utm_content,gclid,fbclid` | Query parameters removed before storage |
| `botHandling` | `classify` | `classify` stores bot hits with a flag, `exclude` drops them |
| `botPatterns` | built-in list | Newline-separated user-agent substrings that mark a request as bot traffic |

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
built-in list covers common search engine crawlers, monitoring services, and
HTTP libraries. Bot traffic changes faster than releases do; extend the list
when you see crawlers among the human hits.

## Rate Limit

Within `rateLimitSeconds`, repeated hits on the same URL and site are not
stored. This protects the database during 404 spikes, for example when a bot
scans hundreds of paths. The limit uses the `link_monitor_rate_limit` cache,
which runs on the file cache backend by default. On setups with several web
servers, move it to a shared backend such as Redis, otherwise each server
counts on its own.
