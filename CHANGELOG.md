# Changelog

All notable changes to `b13/lost-found` are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [1.0.0] — Unreleased

First stable release.

### Upgrading from a development version

- Run the database schema update (`vendor/bin/typo3 extension:setup -e
  lost_found` or Install Tool → Analyze Database Structure). It adds the
  column `hits`, which starts at 1 for every existing row, so existing counts
  stay correct, and replaces the index `url` with the index `aggregation`.
- The extension configuration field *Bot user-agent patterns*
  (`botPatterns`) may still contain just `bot`, which earlier versions wrote
  there (see Fixed). That value is now treated like an empty field, so the
  full built-in list applies without any change.
- The cache `lost_found_rate_limit` is gone. Its leftover directory
  `var/cache/data/lost_found_rate_limit/` can be deleted.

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
  `tx_lostfound_entry` (TYPO3 Doctrine schema migrator picks them up
  via `extension:setup` or Install Tool → Analyze database).
- New module group `link_management` registered in v13 (and merged with
  the v14 core registration). The Lost & Found module now lives under
  Link Management instead of Site.
- Tests for the new services, plus extended coverage for the existing
  middleware and command.

### Changed

- **Editors only see their own sites.** The backend module, its actions, the
  CSV export, and the dashboard widget are limited to sites whose root page
  lies inside the editor's web mounts. Entries without a site are visible to
  administrators only. Write actions and the export check module access.
- `rateLimitSeconds` is now the aggregation window (see above);
  `NotFoundCapturedEvent` is dispatched when a hit creates a new row.
- `typo3/cms-backend` and `typo3/cms-frontend` are required explicitly.
- Extension state is `stable`; `composer.json` carries the version for
  TYPO3 v14's classic mode.
- **Ignore, restore, and delete act on one URL on one site.** A row of the
  module is a URL on a site, but the actions used to change the URL on every
  site the user could access.
- **Different user agents get their own rows** while `storeUserAgent` is
  enabled, so each stored user agent keeps its own hit count.
- In TYPO3 v14 the module provides its shortcut through the doc header
  instead of adding a shortcut button, which v14 deprecates.
- **The raw user agent is no longer stored by default.** The bot/human
  classification in `is_bot` and `user_agent_category` is all the module
  needs, so `user_agent` stays empty unless `storeUserAgent` is enabled.
  Rows recorded before the update keep their value until the retention
  cleanup removes them.
- **The referrer is stored without query string and fragment by default.**
  Only scheme, host, and path are kept, because query strings can carry
  search terms or session data. Enable `storeFullReferrer` to keep the full
  value.
- Default retention period reduced from 90 to 30 days.
- `BotDetector` patterns are now read from extension configuration; the
  hardcoded list serves as a fallback when no patterns are configured.
- `DatabaseStorage::deleteOlderThan()` accepts an `includeIgnored` flag
  to optionally skip ignored entries during cleanup.
- The CLI command `lost-found:cleanup` defaults its retention from
  extension configuration when `--retention-days` is not given.

### Fixed

- **Every 404 hit is counted.** Hits on a URL that had already been recorded
  were dropped by the rate limit instead of being counted. Because the rate
  limit cache ran on a backend that ignores lifetimes, a URL was recorded only
  once until the caches were flushed, and every new URL left a file in
  `var/cache/`. Repeated hits within `rateLimitSeconds` now increment the hit
  counter of one row, and no cache is used any more.
- **Ignored URLs stay ignored.** A new hit on an ignored URL was stored as an
  open entry, so the URL was back in the list with its next hit. New entries
  of a URL that is ignored on its site are now stored as ignored, until the
  URL is restored.
- **The number of URLs honors the minimum hits filter.** With *Minimum hits*
  set, the query that counts the URLs of the list lost the hit count it
  filters on, so the count and the pagination were wrong.
- **The minimum hits filter works on PostgreSQL.** The filter referred to a
  column alias that PostgreSQL does not accept in `HAVING`, so the dashboard
  widget and the module failed there as soon as a minimum was set.
- **Requests outside every site are stored without a site.** They were
  stored with the placeholder `#NULL` that TYPO3 uses for such requests.
- **The total number of hits honors the minimum hits filter.** It counted the
  hits of all URLs, including those the filter hides.
- **The referrer filter treats `%` and `_` as text.** They acted as
  wildcards of the database search.
- **Delete all is no longer offered for a single URL.** The referrer
  breakdown of one URL showed the button, although it deletes all entries of
  the selected site, or of all accessible sites.
- **Requests of logged-in backend users are detected by their session**, not
  by the presence of the `be_typo_user` cookie. Visitors with a stale or
  forged cookie are recorded, and the middleware now runs after the site and
  backend user resolution in TYPO3 v13 and v14.
- **Over-long URLs, referrers, and user agents are truncated** to their column
  length, and a database error while recording no longer turns the 404 page
  into an error page.
- **The CSV export neutralizes spreadsheet formulas.** URL, site, and referrer
  values that start with `=`, `+`, `-`, `@`, a tab, or a carriage return are
  prefixed with an apostrophe.
- **The module only redirects back into itself** after an action; other
  return URLs are ignored.
- **The dashboard widget renders.** Its template was outside the folders the
  backend view looks in, so the dashboard showed an error message instead.
- **The extension configuration shows complete descriptions.** TYPO3 cuts a
  setting's description at the first semicolon, which shortened the texts of
  the aggregation window and both privacy settings.
- **The module shows one reload button in TYPO3 v14.** The core adds its own
  reload button there, so the module now adds one only in TYPO3 v13.
- **The built-in bot patterns are used.** The default of `botPatterns` was a
  multi-line value, of which TYPO3 only reads the first line. So only `bot`
  was configured, and requests from curl, wget, Lighthouse, python-requests and
  other tools counted as human. The field is now empty by default, which uses
  the built-in list of 18 patterns.
- **The site filter shows the selected site.** The list was filtered, but the
  select box always showed "All sites".
- **The icons no longer change the colors of other backend icons.** The
  icons carried their colors in `<style>` blocks with generic class names.
  The backend renders icons inline in several places, such as the module
  menu, so these rules applied to other inlined icons as well. The colors
  are now presentation attributes, and the icons look the same as before.

### Documentation

- **Documentation chapters** for installation, the backend module, the
  dashboard widget, cleanup, configuration, privacy, and events in
  `Documentation/`.

### Soft dependencies

- `typo3/cms-scheduler` (suggested) — required for the cleanup task.
- `typo3/cms-dashboard` (suggested) — required for the dashboard widget.

## [0.1.0] — 2026-04-13

Initial alpha release.

- PSR-15 middleware (`CaptureNotFoundMiddleware`) capturing 404 responses.
- `tx_lostfound_entry` schema with URL, referrer, user agent,
  site identifier, status.
- Backend module with paginated list view, filters (site, period,
  referrer, URL), sorting, ignore/restore actions, bulk delete, CSV export,
  and grouped-by-referrer drill-down.
- Bot detection via hardcoded user-agent substring list.
- 60-second cache-backed rate limit per URL+site combination.
- CLI command `lost-found:cleanup` with `--retention-days` and
  `--dry-run` options.
- PSR-14 event `NotFoundCapturedEvent` dispatched after capture.
- 46 unit + 14 functional tests.
