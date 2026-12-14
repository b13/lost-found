# Backend Module

The module lives under **Link Management → Lost & Found**. In v14 it sits
next to the core Redirects module; in v13 the extension registers the
*Link Management* group itself.

![The Lost & Found module under Link Management: period buttons (All, 24 hours, 7 days, 30 days), filters for site, referrer, date range, minimum hits, traffic type and entries per page, and the list of broken URLs of both sites, sorted by hits, with the number of distinct referrers and when each URL was first and last seen.](Images/module-list.png)

## The List

Each row is one URL on one site, with:

- **Hits**: how often the URL was requested in the selected period
- **First seen / last seen**
- **Referrer**: the single referrer, or the number of distinct referrers
  with a link to the breakdown

Rows are grouped by URL. Query strings are normalized before storage, so
`/page?utm_source=a&id=1` and `/page?id=1` count as the same URL (see
[Configuration](Configuration.md#url-normalization)).

## Filters

| Filter | Effect |
|---|---|
| Site | Limit to one site of the installation, or to entries of requests that matched no site (*Without site*, administrators only) |
| Period | Last 24 hours, 7 days, 30 days, or a custom range |
| Referrer | Substring match on the referrer |
| Minimum hits | Hide URLs below N hits—useful to cut through one-off typos |
| Traffic | Humans only, bots only, or all |
| Ignored | Show ignored entries instead of open ones |

Sort by hits, last seen, first seen, URL, or site.

![The module filtered to the site "main", the last 7 days and human traffic only: bot requests such as wp-login.php and the URLs of the shop site are left out.](Images/module-filter.png)

## Referrer Breakdown

*Break down by referrer* splits each URL into one row per referrer. This is
the view to use when you want to fix the source: an outdated link on your own
site, a partner page, or a newsletter.

The link in the *Referrer* column opens the breakdown for that one URL.

![The referrer breakdown of one broken blog URL: a notice names the URL, and the table lists each referrer, among them a search engine, an old newsletter and a partner site, with its own hit count.](Images/module-referrers.png)

Referrers are stored as scheme, host, and path only. See
[Privacy](Privacy.md).

## Actions

| Action | What it does |
|---|---|
| Ignore | Hides the URL on its site from the list and the widget, keeps its history. New hits on it are stored as ignored |
| Restore | Brings an ignored URL back |
| Delete | Removes the selected URLs and all their hits on their site |
| Delete all | Removes all entries of the selected site, or of all sites you have access to when no site is selected, open and ignored alike. Asks for confirmation first. Not offered in the referrer breakdown of a single URL |
| Export CSV | Downloads the current filtered list, semicolon-separated |

Ignored entries survive the regular cleanup unless `cleanupIgnoredEntries` is
enabled, so they serve as a record of what was triaged. New hits on an ignored
URL are added to its existing ignored rows, so the table does not grow with
them.

## Access

The module is registered with `access: user`: administrators always see it,
everybody else needs it granted in their backend user group.

Editors see, change, delete, and export only the entries of sites whose root
page lies inside one of their web mounts (DB mounts). Entries that were
recorded without a site are visible to administrators only. The same applies
to the dashboard widget.
