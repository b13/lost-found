# Privacy

Lost & Found is built to record what is broken, not who ran into it.

## What Is Stored

| Column | Content |
|---|---|
| `url` | The requested URL, normalized, tracking parameters removed |
| `referrer` | Scheme, host, and path of the referring page—no query string, no fragment |
| `site_identifier` | The TYPO3 site the request belonged to |
| `is_bot`, `user_agent_category` | Bot or human, derived from the user agent at request time |
| `tstamp` | Time of the first hit counted in the row |
| `hits` | Number of hits counted in the row |
| `status` | Open or ignored |

## What Is Not Stored

- IP addresses
- Cookies or session identifiers
- The user-agent string (unless `storeUserAgent` is enabled)
- Referrer query strings and fragments (unless `storeFullReferrer` is enabled)
- Requests of logged-in backend users

## Debugging Options

`storeUserAgent` and `storeFullReferrer` exist for troubleshooting, e.g. to
find out which crawler slips through the bot detection, or which search query
leads to a dead URL. Depending on your jurisdiction, user-agent strings and
referrer query strings can be personal data. Enable these options only for a
limited time and lower `retentionDays` while they are on.

## Retention

Entries are deleted after `retentionDays` (default 30) by the scheduled
[cleanup](Cleanup.md). Make sure it actually runs.

## Upgrading From 0.1.0

Version 0.1.0 stored the full user agent and referrer. Rows recorded before
the update keep these values until the cleanup removes them. To clear them
right away:

```sql
UPDATE tx_lostfound_entry SET user_agent = '';
```
