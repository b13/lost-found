# Link Monitor for TYPO3

Link Monitor records every 404 response your TYPO3 sites send and shows them
to editors in a backend module. You see which URLs break, how often, and
where visitors came from—and you can triage them without touching TSconfig
or log files.

It works as a PSR-15 middleware after page resolution, so it needs no
frontend changes and catches 404s from any source: removed pages, outdated
links on other sites, typos in campaigns, or bots probing for old paths.

## Compatibility

TYPO3 v13.4 LTS and v14, PHP 8.2+.

Release notes live in the [changelog](../CHANGELOG.md).

## Contents

| Chapter | What It Covers |
|---|---|
| [Installation](Installation.md) | Setup, schema, module access, smoke test |
| [Backend Module](BackendModule.md) | List, filters, referrer breakdown, actions, CSV |
| [Dashboard Widget](DashboardWidget.md) | Top 404 URLs at a glance |
| [Cleanup](Cleanup.md) | Retention, scheduler task, console command |
| [Configuration](Configuration.md) | Every setting and its default |
| [Privacy](Privacy.md) | What is stored, what is not, and how to change it |
| [Events](Events.md) | Reacting to captured 404s in your own code |

## Where to Start

**Setting it up?** Read [Installation](Installation.md). Two steps are easy to
miss: granting module access to editor groups and scheduling the cleanup.

**Wondering whether you may store this data?** [Privacy](Privacy.md) lists
every stored column. By default no user-agent strings and no referrer query
strings are kept.
