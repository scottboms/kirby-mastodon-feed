<?php

/**
 * Mastodon Feed plugin for Kirby
 *
 * @author Scott Boms <plugins@scottboms.com>
 * @copyright Scott Boms <plugins@scottboms.com>
 * @link https://github.com/scottboms/kirby-mastodon-feed
 * @license MIT
**/

load([
	'Scottboms\Mastodon\Feed' => __DIR__ . '/classes/Feed.php',
	'Scottboms\Mastodon\CacheKey' => __DIR__ . '/classes/CacheKey.php',
]);

use Scottboms\Mastodon\Feed;
use Kirby\Cms\App as Kirby;

$version = Kirby::version() ?? '0.0.0';
if (
  version_compare($version, '6.0.0', '<') ||
  version_compare($version, '7.0.0', '>=')
) {
  throw new Exception('Mastodon Feed requires Kirby 6');
}

Kirby::plugin('scottboms/mastodon-feed',
	info: [
		'homepage' => 'https://github.com/scottboms/kirby-mastodon-feed',
		'license'  => 'MIT',
		'version'  => '6.1.0',
		'authors'  => [[ 'name' => 'Scott Boms' ]]
	],

	extends: [
		'options' => [
			'account' => null,
			'cache' => true,
			'cacheTtl' => null, // Resolve legacy cachettl before defaulting to 15 minutes.
			'timeout' => 5,
			'limit' => 20,
			'panel' => [
				'enabled' => true,
				'limit' => 12,
			],
		],
		'api' => [
			'routes' => require __DIR__ . '/lib/routes.php'
		],
		'autoload' => [
			'psr-4' => [
				'Scottboms\\Mastodon\\' => __DIR__ . '/classes',
			]
		],
		'areas' => [
			'mastodon-feed' => function ($kirby) {
				if (!$kirby->option('scottboms.mastodon-feed.panel.enabled', true)) {
					return ['menu' => false, 'views' => []];
				}

				return [
					'label' => 'Mastodon Feed',
					'icon' => 'mastodon',
					'menu' => true,
					'link' => 'mastodon-feed',
					'views' => [[
						'pattern' => 'mastodon-feed',
						'action' => function () {
							$props = [
								'account' => null,
								'items' => [],
								'cacheEnabled' => kirby()->cache('scottboms.mastodon-feed')->enabled(),
								'status' => ['updated' => null],
								'error' => null,
							];

							try {
								$feed = Feed::build();
								$limit = max(1, (int)option('scottboms.mastodon-feed.panel.limit', 12));
								foreach ($feed->items()->limit($limit) as $item) {
									$props['items'][] = $item->toArray();
								}
								$props['account'] = $feed->getAccountInfo();
							} catch (Exception $e) {
								$props['error'] = $e->getMessage();
							}
							if (isset($feed)) {
								$props['status'] = $feed->status();
							}

							return [
								'component' => 'k-mastodon-feed-view',
								'title' => 'Mastodon Feed',
								'props' => $props,
							];
						}
					]]
				];
			}
		],

		'snippets' => [
			'mastodon_feed' => __DIR__ . '/snippets/mastodon_feed.php'
		]
	]
);
