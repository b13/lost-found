# Cleanup

Entries older than `retentionDays` (default 30) are deleted by the cleanup.
It has to be scheduled—nothing deletes old entries on its own.

## Scheduler Task

Add *Link Monitor: Clean up old 404 entries* in the Scheduler module. The task
reads retention and the ignored-entry setting from the extension
configuration.

## Console Command

```bash
vendor/bin/typo3 link-monitor:cleanup
```

| Option | Default | Description |
|---|---|---|
| `--retention-days` | extension configuration | Delete entries older than N days |
| `--dry-run` | — | Show how many entries would be deleted, delete nothing |
| `--include-ignored` | extension configuration | Also delete ignored entries |

## Ignored Entries

By default the cleanup keeps entries you marked as ignored, so a URL you
decided not to fix does not come back as "new" after the retention period.
Set `cleanupIgnoredEntries = 1` to remove them as well.
