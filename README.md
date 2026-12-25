# Mastodon Feed plugin for Kirby

![Plugin Preview](src/assets/mastodon-feed-preview.jpg)

Display posts from Mastodon on your Kirby-powered site. Includes a variety of configuration options and caching for improved performance.


## Installation

### [Kirby CLI](https://github.com/getkirby/cli)

```bash
kirby plugin:install scottboms/mastodon-feed
```

### Git Submodule

```bash
git submodule add https://github.com/scottboms/kirby-mastodon-feed.git site/plugins/mastodon-feed
```

### Copy and Paste

1. [Download](https://github.com/scottboms/kirby-mastodon-feed/archive/refs/heads/main.zip) the contents of this repository as Zip file.
2. Rename the extracted folder to `mastodon-feed` and copy it into the `site/plugins/` directory in your Kirby project.


## Quick start

Add your Mastodon handle to the array returned by `site/config/config.php`. Both `@alice@mastodon.social` and `alice@mastodon.social` work. Use the account’s home server without a URL scheme or path.

```php
'scottboms.mastodon-feed' => [
    'account' => '@alice@mastodon.social',
],
```

Include the feed in a template with `<?php snippet('mastodon_feed') ?>`. To change the markup, copy the bundled snippet to `site/snippets/mastodon_feed.php`.

## Configuration

The following example shows all defaults apart from the required account.

```php
<?php

return [
    'scottboms.mastodon-feed' => [
        'account'        => '@alice@mastodon.social',
        'cache'          => true,
        'cacheTtl'       => 15, // minutes
        'timeout'        => 5,  // seconds per request
        'limit'          => 20,
        'dateFormat'     => 'M d, Y',
        'excludeReplies' => true,
        'excludeBoosts'  => false,
        'onlyMedia'      => false,
        'tagged'         => null,
        'pinned'         => false,
        'panel'          => [
            'enabled' => true,
            'limit'   => 12,
        ],
    ],
];
```

- `limit` is clamped to 1–40. The Panel shows at most `panel.limit` posts from the same results.
- `dateFormat` uses [PHP date formatting](https://php.net/manual/en/function.date.php) for template output. The Panel uses the browser’s locale.
- `excludeReplies` hides replies to other accounts. `excludeBoosts` hides reposts. `onlyMedia` requires an attachment.
- `pinned` set to `true` returns only pinned posts. The default includes pinned and unpinned posts in normal feed order.
- `tagged` accepts a hashtag with or without the leading `#`, or an array of hashtags. A post matching **any** of those tags qualifies. Additional filters still apply.
- Each distinct set of filters and limit has its own cache entry. Mastodon accepts one tag per [account statuses request](https://docs.joinmastodon.org/methods/accounts/#statuses). On a cache miss the plugin makes one request per distinct tag, merges the results, removes duplicate IDs, sorts newest first and applies the limit. A failed request leaves the last complete result intact.
- `cache` uses Kirby’s file cache by default. Set it to `false` to bypass caching or use a Kirby cache configuration array. No separate cache configuration is required.
- `cacheTtl` and `timeout` must be positive integers. The first request after expiry fetches fresh data. Account IDs can be reused for one day. If a request fails, saved posts can be shown for up to 24 hours after expiry. Without a saved feed, the snippet displays a temporary availability message.

## Per-snippet settings

Pass overrides as the second argument to `snippet()`. Each call starts with the site configuration. These examples can appear together on the same page.

```php
<?php
// Three recent posts without boosts.
snippet('mastodon_feed', [
    'limit' => 3,
    'excludeBoosts' => true,
]);

// Media posts tagged with either hashtag.
snippet('mastodon_feed', [
    'tagged' => ['#letterpress', 'printmaking'],
    'onlyMedia' => true,
    'limit' => 6,
]);

// Pinned posts regardless of the site-wide hashtag filter.
snippet('mastodon_feed', [
    'pinned' => true,
    'tagged' => null,
]);
?>
```

For a single tag, use `'tagged' => 'letterpress'`. To clear an inherited filter, pass `null` for `tagged` or `false` for a boolean filter. You can also override `account`, `dateFormat`, `timeout` and `cacheTtl`. Use `'cache' => false` to bypass the cache for one call. The cache driver and Panel settings belong in the site configuration.

Use a trusted account from your template or configuration. Avoid passing request parameters directly to the snippet.

## Upgrading

Existing `username` and `server` settings still work. A configured `account` takes precedence. The aliases `dateformat`, `excludereplies` and `onlymedia` are supported. Prefer the camelCase names for new configurations.

**Check the units when renaming the TTL option.** Legacy `cachettl` uses seconds rounded up to whole minutes. Set `cacheTtl` to `5` to replace `cachettl` of `300`. The new option takes precedence. Earlier versions passed seconds to Kirby as minutes, keeping posts cached longer than intended.

You can remove the old `scottboms.mastodon` entry from the site’s cache settings. Profile and feed data now use `scottboms.mastodon-feed`. Old cache entries are ignored.

## Panel

Set `panel.enabled` to `false` to disable the Panel area. The front-end snippet remains available. The Panel shows the fetch time, cache expiry and number of displayed posts. A warning identifies stale data.

The Panel uses the site-wide feed settings. Administrators can use **Refresh Feed** to fetch that feed immediately. **Clear Cache** removes saved account and feed data for all snippet variants. The current view stays visible until the next request. When caching is disabled, Refresh Feed reloads the view directly.

To add an admin-only clear button to a site or page blueprint, use the following setting.

```yml
buttons:
  mastodoncache: true
```

## Template output

The bundled snippet and Panel link the date to the original post. When no public HTTP(S) URL or URI is available, the date appears without a link.

For custom markup, pass the same filters to `Feed::formattedFeed()`. The method returns a Kirby collection.

```php
<?php
use Scottboms\Mastodon\Feed;

try {
    $items = Feed::formattedFeed(['tagged' => 'letterpress', 'limit' => 5]);
} catch (Exception $e) {
    echo 'Feed temporarily unavailable.';
    return;
}
?>
<?php foreach ($items as $item): ?>
    <article>
        <strong><?= esc($item->author()) ?></strong>
        <?= $item->content() ?>
        <?php if ($item->permalink()): ?>
            <a href="<?= esc($item->permalink()) ?>">View post</a>
        <?php endif ?>
    </article>
<?php endforeach ?>
```

### Post fields and boosts

| Method | Value |
| --- | --- |
| `id()` | Feed entry ID, including the outer ID for a boost |
| `sourceId()` | Original post ID |
| `author()`, `username()`, `avatar()` | Original author’s name, username and avatar |
| `content()`, `media()` | Original post HTML and attachments |
| `url()`, `permalink()` | Original post link or `null` |
| `createdAt()`, `date()` | Original timestamp and formatted date |
| `repliesCount()`, `favouritesCount()`, `reblogsCount()` | Original post counts |
| `isBoost()`, `boostedBy()`, `boostedAt()` | Boost flag, boosting account and boost timestamp |

For custom snippets upgrading from older versions, use `content()` once for either kind of post. The separate `originalContent()` and `rebloggedContent()` fields remain available. The author, date, link and counts on a boost now describe the original post. Use `boostedBy()` and `boostedAt()` for the boost itself.

Kirby sanitizes formatted post HTML and profile notes. Escape plain text and attribute values with `esc()` in custom templates. The low-level `getFeed()` response contains raw API data.

## Compatibility

* Kirby 6.x


## Disclaimer

This plugin is provided "as is" with no guarantee. Use it at your own risk and always test before using it in a production environment. If you identify an issue, typo, etc, please [create a new issue](https://github.com/scottboms/kirby-mastodon-feed/issues/new) so I can investigate.


## License

[MIT](https://opensource.org/licenses/MIT)
