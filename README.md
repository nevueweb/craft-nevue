# Nevue for Craft CMS

[Nevue](https://nevue.io) web analytics for [Craft CMS](https://craftcms.com). See which post, ad, search or AI assistant brings visitors, sign-ups and sales. No cookies.

Write your site ID in the control panel and every public page counts. There is a Twig function for your thank-you page, and orders of Craft Commerce can count by themselves.

## Install

In a terminal, in the folder of your Craft project:

```sh
composer require nevue/craft-nevue
php craft plugin/install nevue
```

Then:

1. Open **Settings → Plugins → Nevue**, write your site ID and save.
2. Open your site in a private window. The visit shows in Nevue within seconds.

**Where is the site ID?** Add your site at [nevue.io](https://nevue.io). The ID is the value of `data-site` in the line you get. You can also paste the whole line. The ID is not a secret: it stands in the HTML of your site.

You can keep the ID in `.env` and write `$NEVUE_SITE_ID` in the settings.

## Price

Nevue is a paid service. The first 30 days are free, with every feature and without a card. After that, plans start at $9 a month: [see all prices](https://nevue.io/pricing). Revenue by source is part of the Growth and Business plans. This plugin is free and open source.

## What counts and what does not

- **Only the public site.** The script is not in the control panel, in previews or in shared links to drafts.
- **Only production.** Visits count where `CRAFT_ENVIRONMENT` is `production`, `prod` or `live`. You can switch on the other environments in the settings. Addresses such as `localhost` never count.
- **Not you.** People who can use the control panel are left out while they are signed in. Members and customers of your site count like everybody else.

**Do you save whole pages in a cache?** Then switch off "Leave out people who can use the control panel". Otherwise a page that you opened first could be saved without the script. The `{% cache %}` tag of Craft is no problem.

## Sales on the thank-you page

```twig
{{ nevueEvent('Purchase', {
    order: order.reference,
    revenue: order.totalPrice,
    currency: order.currency,
    properties: { plan: 'Pro' },
}) }}
```

Nevue ties the sale to the visit, so you see which source brought the money.

- With `order`, a page that is opened again does not count the sale twice.
- `revenue` is in whole units: `49.90`, not `4990`.
- `currency` can be left out. Then it is `USD`.
- Never put a name, an email address or other personal data in `properties`.

The same function works for a sign-up or any other event: `{{ nevueEvent('Signup') }}`. Do not put it inside `{% cache %}`.

## Events from your server

Some things have no page of their own, such as a form that redirects. Make a key in Nevue under Account → API keys, with the permission "Send events from a server". This key is a secret, so it belongs in `.env`:

```ini
NEVUE_KEY=YOUR-KEY
```

Write `$NEVUE_KEY` in the settings of the plugin. The control panel does not take the key itself. Then, in your module:

```php
use nevue\craft\Plugin as Nevue;

Nevue::getInstance()->track('Signup', ['properties' => ['plan' => 'free']]);
```

The options are the same as in `nevueEvent()`. The event goes out after the visitor has your answer. If Nevue cannot be reached, your site goes on, and the event waits in the queue of Craft and is tried again for a day. The address and the browser of the visitor are not kept in the queue.

**In a webhook, say that the caller is not your visitor.** Otherwise the server of your payment provider would look like a person who came to your site:

```php
Nevue::getInstance()->track('Refund', [
    'order' => "refund-$id",
    'revenue' => '-49.90',
    'currency' => 'EUR',
], visitor: false);
```

An amount below zero is taken off your revenue.

**Behind a proxy or load balancer**, tell Craft [which hosts to trust](https://craftcms.com/docs/5.x/reference/config/general.html#trustedhosts). Otherwise every visitor seems to have the address of the proxy, and the event does not find its visit.

## Craft Commerce

With a key in the settings, every completed order counts as an event with the name "Purchase", with its total and currency. You can switch this off.

- Do you also have `nevueEvent('Purchase', …)` on the thank-you page? With `order: order.reference`, the order counts once.
- If your payment provider completes orders in the background, those sales count without their source. Then switch this off and use `nevueEvent()` on the thank-you page.
- Orders that you complete in the control panel do not count while you leave yourself out.

## Pages that do not exist

The plugin marks the pages that end in 404. Switch on "Pages not found (404)" in Nevue under Settings → Tracking → More options, and Nevue lists the addresses that people looked for and did not find.

## More than one site

With several sites in one Craft, the settings show a field for each. Leave it blank to use the same ID.

## Only on some pages

Switch off "Load the script on every page" and write this in the `<head>` of the pages that count:

```twig
{{ nevue() }}
```

This is also the way for templates that do not have the usual `<head>` and `</head>`.

## All settings

You can keep the settings in `config/nevue.php`. What stands there cannot be changed in the control panel.

```php
<?php

return [
    'siteId' => '$NEVUE_SITE_ID',
    'apiKey' => '$NEVUE_KEY',
];
```

| Setting | What it does |
| --- | --- |
| `siteId` | Your site. Without it nothing is loaded and nothing is sent |
| `siteIds` | Other IDs for other Craft sites, by handle: `['german' => 'nv_…']` |
| `autoload` | `true` loads the script on every page |
| `skipEditors` | `true` leaves out people who can use the control panel |
| `everywhere` | `true` counts outside production too |
| `apiKey` | The key for events from your server |
| `commerce` | `true` counts completed orders of Craft Commerce |
| `src` | Loads the script from [your own address](https://nevue.io/docs/own-address), such as `/YOUR-PATH/s.js`. Only in this file |

Clicks, forms, downloads and searches can be switched on in your Nevue account, without a change in your templates.

## Content Security Policy

If your site has one, allow `https://api.nevue.io` in `script-src` and `connect-src`. If it uses a nonce, write it in your layout: `{{ nevue({ nonce: yourNonce }) }}`. The script is still there only once. `nevueEvent()` takes `nonce` as an option.

## Privacy

The plugin sets no cookie and stores nothing on the visitor's device. The browser loads one script from `api.nevue.io`. With an event from your server, the plugin sends the address and the browser name of the visitor, so that the event finds its visit. Nevue keeps neither of them: [what Nevue stores](https://nevue.io/data-policy).

## Requirements

Craft CMS 5 and PHP 8.2 or newer. Craft Commerce 5 is optional.

## Help

Documentation: [nevue.io/docs](https://nevue.io/docs). Questions: [support@nevue.io](mailto:support@nevue.io).

MIT licence. Craft CMS and Craft Commerce are trademarks of their owner. Nevue has no connection with them.
