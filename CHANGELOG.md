# Changelog

All notable changes to `b13/lost-found` are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [1.0.2] — 2026-12-31

### Changed

- **Footer link in line with our other extensions.** The b13 link in the footer
  of the backend module now follows the same scheme as in all b13 extensions.

## [1.0.1] — 2026-12-23

### Fixed

- **The Link Management group keeps its icon and place.** Since TYPO3 v14.1
  the core provides this module group. The extension no longer replaces it, so
  the group shows the core icon again and sits under *Sites*. Editors need
  access to *Link Management* to see the module there.

## [1.0.0] — 2026-12-19

First release. Supports TYPO3 v13.4 and v14 on PHP 8.2 or later.

### Added

- **404 capture without frontend changes.** A PSR-15 middleware records every
  404 response of the frontend with URL, referrer, site, and a bot/human
  classification. Requests of logged-in backend users are left out, and a
  database error while recording never turns the 404 page into an error
  page.
- **Every hit is counted in few rows.** Hits on the same URL, site, referrer,
  traffic type, and stored user agent within the aggregation window
  (`rateLimitSeconds`, 60 seconds by default) share one row with a hit
  counter. Hits on an ignored URL are added to its ignored rows, so a URL
  under constant bot traffic does not fill the table.
- **URL normalization.** Tracking parameters (UTM, `gclid`, `fbclid` by
  default, configurable) are stripped and the remaining query parameters are
  sorted, so variants of one broken URL count together.
- **Bot detection.** Requests are classified by user-agent patterns. With
  `botHandling = classify` bot hits are stored with a flag, with `exclude`
  they are dropped. The built-in list covers crawlers and tools such as curl,
  wget, Lighthouse, and python-requests, and can be replaced with your own
  patterns.
- **Backend module** under *Link Management* with a list of broken URLs per
  site, sorting, pagination, and filters for site (including entries
  without site), period or date range, referrer, minimum hits, and traffic
  type. A URL with several referrers opens a breakdown by referrer.
- **Ignore, restore, and delete** act on the selected URLs on their sites.
  An ignored URL stays out of the list and the widget until it is restored.
  *Delete all* removes the open and ignored entries of the selected site, or
  of all sites the user can access.
- **CSV export** of the filtered list.
- **Dashboard widget** with the top 10 broken URLs above a configurable
  number of hits within the last 24 hours or 7 days. Bot traffic and ignored
  entries are left out. Requires `typo3/cms-dashboard`.
- **Cleanup** of entries older than `retentionDays` (30 by default) via the
  console command `lost-found:cleanup` or a scheduler task, which requires
  `typo3/cms-scheduler`. Ignored entries are kept unless
  `cleanupIgnoredEntries` is enabled.
- **PSR-14 event** `NotFoundCapturedEvent`, dispatched when a 404 creates a
  new open row, for notifications or other integrations.
- **Extension configuration** for retention, aggregation window, stripped
  query parameters, bot handling and patterns, privacy, the dashboard
  widget, and the cleanup of ignored entries.

### Security

- **Editors only see their own sites.** The module, its actions, the CSV
  export, and the dashboard widget are limited to sites whose root page lies
  inside the editor's web mounts. Entries without a site are visible to
  administrators only.
- **Privacy by default.** The raw user agent is not stored unless
  `storeUserAgent` is enabled, and the referrer is stored without query
  string and fragment unless `storeFullReferrer` is enabled.
- **The CSV export neutralizes spreadsheet formulas.** Values that start
  with `=`, `+`, `-`, `@`, a tab, or a carriage return are prefixed with an
  apostrophe.
- **The module only redirects back into itself** after an action. Other
  return URLs are ignored.

### Documentation

- **Documentation chapters** for installation, the backend module, the
  dashboard widget, cleanup, configuration, privacy, and events in
  `Documentation/`.
