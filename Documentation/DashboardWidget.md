# Dashboard Widget

With `typo3/cms-dashboard` installed, the widget **Top 404 URLs** is available
in the widget picker of any dashboard.

![The dashboard widget "Top 404 URLs": the most requested broken URLs of the last 7 days by human visitors, each with its site, hit count and when it was last seen.](Images/dashboard-widget.png)

It lists the ten most requested 404 URLs of the configured time window that
reach a minimum number of hits. Bot traffic and ignored entries are left out.
A link below the list opens the backend module.

| Setting | Default | Meaning |
|---|---|---|
| `dashboardWidgetThreshold` | `5` | Minimum hits for a URL to appear |
| `dashboardWidgetTimeframe` | `7d` | `24h` or `7d` |

Both are set in the extension configuration, see
[Configuration](Configuration.md).
