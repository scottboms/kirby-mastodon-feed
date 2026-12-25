<?php

use Kirby\Exception\PermissionException;
use Scottboms\Mastodon\Feed;

$cacheRoute = static function (string $action, callable $run, string $message): array {
	return [
		'pattern' => 'mastodon-feed/' . $action,
		'method' => 'POST',
		'auth' => true,
		'action' => function () use ($run, $message) {
			if (!kirby()->user()?->isAdmin()) {
				throw new PermissionException('Not allowed');
			}

			try {
				if (!kirby()->cache('scottboms.mastodon-feed')->enabled()) {
					return ['status' => 'noop', 'message' => 'Mastodon caching is disabled'];
				}
				if (!$run()) {
					throw new Exception('Unable to update the Mastodon cache.');
				}
				return ['status' => 'ok', 'message' => $message];
			} catch (Exception $e) {
				return ['status' => 'error', 'message' => $e->getMessage()];
			}
		},
	];
};

return [
	$cacheRoute('clear-cache', Feed::clearCache(...), 'Mastodon cache cleared'),
	$cacheRoute('refresh', Feed::refreshFeedCache(...), 'Mastodon feed refreshed'),
];
