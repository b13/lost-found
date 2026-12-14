# Events

## NotFoundCapturedEvent

`B13\LostFound\Event\NotFoundCapturedEvent` is dispatched when a 404 creates a
new open row. Hits that are added to an existing row within the
[aggregation window](Configuration.md#aggregation-window), hits on a URL that
is ignored on its site, and hits dropped by `botHandling = exclude` do not
dispatch it. So a listener hears about a
broken URL about once per window, even during a spike. Two hits that arrive
at the same moment can each create a row and dispatch the event.

The event carries the stored entry as `$event->entry` with the properties
`url`, `referrer`, `userAgent`, `siteIdentifier`, `tstamp`, `isBot`, and
`userAgentCategory`. `referrer` and `userAgent` follow the
[privacy settings](Privacy.md): by default the referrer is reduced and the
user agent is empty.

```php
use B13\LostFound\Event\NotFoundCapturedEvent;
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
