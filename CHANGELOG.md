# Changelog

All notable changes to `b13/link-monitor` are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project follows [Semantic Versioning](https://semver.org/).

## [Unreleased]

### Added

- **Extension Configuration** (`ext_conf_template.txt`) for retention, rate
  limiting, query-parameter stripping, bot patterns, bot handling, dashboard
  widget threshold and timeframe, and ignored-entry cleanup behavior. All
  previously hardcoded values are now configurable.
- **Dashboard Widget** (`Top404UrlsWidget`) showing the top 10 404 URLs above
  a configurable threshold for a configurable time window (24h or 7d). Bots
  and ignored entries are excluded.
- **Scheduler Task** (`CleanUpNotFoundEntriesTask`) for periodic cleanup;
  reuses the existing CLI cleanup logic via a new `CleanupService`.
- **URL normalization service** (`UrlNormalizer`) that strips configurable
  tracking query parameters (UTM, gclid, fbclid by default) and sorts
  remaining parameters alphabetically before storage. Replaces the previous
  blunt "strip all query parameters" behavior.
- **Bot classify mode** (`botHandling = classify`): bot traffic is now
  recorded with an `is_bot` flag instead of being silently dropped. The
  legacy `exclude` mode remains available via configuration.
- **Min-hits filter** in the backend module — narrow the list to URLs with
  at least N hits.
- **Traffic-type filter** in the backend module — show humans only, bots
  only, or all traffic.
- New columns `is_bot` and `user_agent_category` on
  `tx_link_monitor_entry` (TYPO3 Doctrine schema migrator picks them up
  via `extension:setup` or Install Tool → Analyze database).
- New module group `link_management` registered in v13 (and merged with
  the v14 core registration). The Link Monitor module now lives under
  Link Management instead of Site.
- Tests for the new services, plus extended coverage for the existing
  middleware and command (now 70+ tests across unit and functional).

### Changed

- Default retention period reduced from 90 to 30 days, matching the PRD.
- `BotDetector` patterns are now read from extension configuration; the
  hardcoded list serves as a fallback when no patterns are configured.
- `DatabaseStorage::deleteOlderThan()` accepts an `includeIgnored` flag
  to optionally skip ignored entries during cleanup.
- The CLI command `link-monitor:cleanup` defaults its retention from
  extension configuration when `--retention-days` is not given.

### Soft dependencies

- `typo3/cms-scheduler` (suggested) — required for the cleanup task.
- `typo3/cms-dashboard` (suggested) — required for the dashboard widget.

## [0.1.0] – 2026-04

Initial alpha release.

- PSR-15 middleware (`CaptureNotFoundMiddleware`) capturing 404 responses.
- `tx_link_monitor_entry` schema with URL, referrer, user agent,
  site identifier, status.
- Backend module with paginated list view, filters (site, period,
  referrer, URL), sorting, ignore/restore actions, bulk delete, CSV export,
  and grouped-by-referrer drill-down.
- Bot detection via hardcoded user-agent substring list.
- 60-second cache-backed rate limit per URL+site combination.
- CLI command `link-monitor:cleanup` with `--retention-days` and
  `--dry-run` options.
- PSR-14 event `NotFoundCapturedEvent` dispatched after capture.
- 46 unit + 14 functional tests.
