<?php

namespace Scottboms\Mastodon;

class CacheKey
{
	public static function forFeed(string $url): string
	{
		return 'feed-' . hash('sha256', $url);
	}

	public static function forAccountInfo(string $username, string $server): string
	{
		return "account-{$username}@{$server}";
	}
}
