# Security Policy

## Reporting a Vulnerability

Please report security issues to **[security@b13.com](mailto:security@b13.com)**,
not to the public issue tracker and not through any other public channel.

Helpful in a report:

- The extension version and the TYPO3 version
- What an attacker can do, and what access they need to do it
- Steps to reproduce, or a proof of concept
- Whether the issue is already public anywhere

If you would like to encrypt your report, ask us for a key first.

## What to Expect

We read every report and reply to it. You will hear back from us with an
assessment of the finding, and we agree a disclosure date with you before
anything is published.

We publish a fix before we describe the issue, and we credit reporters who want
to be credited.

## Supported Versions

Security fixes go into the current minor release of each supported major
version. There are no backports to majors that have reached their end of
support. The TYPO3 versions the extension supports are declared in
`composer.json`.

## Data This Extension Handles

Worth knowing when you assess the impact of a finding:

- **Every frontend request that ends in a 404 is written to the database**, in
  the table `tx_lostfound_entry`. Anyone on the internet can therefore create
  rows: the requested URL, the referrer, the site identifier, and a bot/human
  classification. Values that are stored verbatim from the request and then
  rendered in the backend module, the dashboard widget, or the CSV export are
  the obvious place to look for injection issues.
- **By default no personal data is stored.** The referrer is reduced to scheme,
  host, and path, and the raw User-Agent header is not kept. Two settings
  (`storeFullReferrer`, `storeUserAgent`) widen this; IP addresses and cookies
  are never stored.
- **Requests from logged-in backend users are not recorded.**
- **The backend module requires module access**, including its actions
  (ignore, restore, delete, CSV export). Editors only see and change entries
  of sites whose root page lies inside their web mounts; entries without a
  site are visible to administrators only.

## Scope

In scope: the code in this repository.

Out of scope: vulnerabilities in TYPO3 core (report those to the
[TYPO3 Security Team](https://typo3.org/help/security-advisories)) or in a
third-party extension.
