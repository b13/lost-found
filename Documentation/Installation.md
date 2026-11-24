# Installation

## 1. Install the Package

```bash
composer require b13/link-monitor
```

## 2. Create the Table

```bash
vendor/bin/typo3 extension:setup --extension=link_monitor
```

The Install Tool's "Analyze Database Structure" works too. Re-run the schema
update after upgrades whenever the changelog mentions new columns.

From this point on, every 404 response of a frontend request is recorded.
Requests from logged-in backend users are skipped, so broken links you hit
while editing do not show up in the list.

## 3. Grant Module Access

Administrators see the **Link Monitor** module under **Link Management**
right away. For everybody else, add the module to the backend user group:
*Backend Users → Backend User Groups → Access Lists → Modules → Link Monitor*.

Anyone with access sees the 404 data of all sites and can ignore, restore,
delete, and export entries.

## 4. Schedule the Cleanup

Entries older than the retention period (30 days by default) are removed by
a cleanup job. **Without it, the table keeps growing.** Either add the
*Link Monitor: Clean up old 404 entries* task in the Scheduler module or run the
console command from cron:

```bash
# daily at 03:15
15 3 * * *  cd /path/to/project && vendor/bin/typo3 link-monitor:cleanup
```

See [Cleanup](Cleanup.md) for the options.

## 5. Smoke Test

1. Log out of the backend, or use a private browser window.
2. Open a URL on your site that does not exist, e.g. `/link-monitor-test`.
3. Log in again and open **Link Management → Link Monitor**.

The URL appears with one hit. Requesting it again within 60 seconds does not
increase the count—that is the rate limit at work, not an error.

## Optional System Extensions

| Feature | Requires |
|---|---|
| Scheduler task for the cleanup | `typo3/cms-scheduler` |
| Dashboard widget | `typo3/cms-dashboard` |

Without them, capturing, the backend module, and the console command still
work.
