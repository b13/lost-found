# Events

## NotFoundCapturedEvent

`B13\LinkMonitor\Event\NotFoundCapturedEvent` is dispatched after a 404 was
stored. Hits dropped by the rate limit or by `botHandling = exclude` do not
dispatch it.

The event carries the stored entry as `$event->entry` with the properties
`url`, `referrer`, `userAgent`, `siteIdentifier`, `tstamp`, `isBot`, and
`userAgentCategory`. `referrer` and `userAgent` follow the
[privacy settings](Privacy.md): by default the referrer is reduced and the
user agent is empty.

```php
use B13\LinkMonitor\Event\NotFoundCapturedEvent;
use TYPO3\CMS\Core\Attribute\AsEventListener;

#[AsEventListener]
final class AlertOnCampaign404
{
    public function __invoke(NotFoundCapturedEvent $event): void
    {
        if (str_contains($event->entry->url, '/campaign/')) {
            // notify the team
        }
    }
}
```

The listener runs inside the frontend request that produced the 404. Keep it
fast, and hand anything slow, such as HTTP calls, to a queue.
