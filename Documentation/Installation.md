# Installation

## 1. Install the Package

```bash
composer require b13/lost-found
```

## 2. Create the Table

```bash
vendor/bin/typo3 extension:setup --extension=lost_found
```

The Install Tool's "Analyze Database Structure" works too. Re-run the schema
update after upgrades whenever the changelog mentions new columns.

From this point on, every 404 response of a frontend request is recorded.
Requests from logged-in backend users are skipped, so broken links you hit
while editing do not show up in the list.

## 3. Grant Module Access

Administrators see the **Lost & Found** module under **Link Management**
right away. For everybody else, add the module to the backend user group:
*Backend Users → Backend User Groups → Access Lists → Modules → Lost & Found*.
Since v14.1, also allow the parent module *Link Management*.

Editors see the 404 data of the sites whose root page is inside their web
mounts and can ignore, restore, delete, and export those entries.
Administrators see all sites.

## 4. Schedule the Cleanup

Entries older than the retention period (30 days by default) are removed by
a cleanup job. **Without it, the table keeps growing.** Either add the
*Lost & Found: Clean up old 404 entries* task in the Scheduler module or run the
console command from cron:

```bash
# daily at 03:15
15 3 * * *  cd /path/to/project && vendor/bin/typo3 lost-found:cleanup
```

See [Cleanup](Cleanup.md) for the options.

## 5. Smoke Test

1. Log out of the backend, or use a private browser window.
2. Open a URL on your site that does not exist, e.g. `/lost-found-test`.
3. Log in again and open **Link Management → Lost & Found**.

The URL appears with one hit. Request it again and the count goes up.

## Optional System Extensions

| Feature | Requires |
|---|---|
| Scheduler task for the cleanup | `typo3/cms-scheduler` |
| Dashboard widget | `typo3/cms-dashboard` |

Without them, capturing, the backend module, and the console command still
work.
