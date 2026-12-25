<?php

namespace Scottboms\Mastodon;

use Exception;
use Kirby\Http\Remote;
use Kirby\Sane\Sane;
use Kirby\Toolkit\Collection;
use Kirby\Toolkit\Obj;

class Feed
{
	private const CACHE = 'scottboms.mastodon-feed';
	private const DAY = 1440;
	private array $options;
	private ?array $account = null;
	private bool $profileStale = false;
	private array $status = [];

	private function __construct(array $options)
	{
		$read = static function ($key, $legacy = null, $default = null) use ($options) {
			return $options[$key]
				?? ($legacy ? ($options[$legacy] ?? null) : null)
				?? option(self::CACHE . '.' . $key)
				?? ($legacy ? option(self::CACHE . '.' . $legacy) : null) ?? $default;
		};

		$username = $read('username');
		$server = $read('server');
		$handle = $read('account');
		if ($handle !== null && !isset($options['username']) && !isset($options['server'])) {
			if (!is_string($handle) || !preg_match('/^@?([^@]+)@([^@]+)$/D', trim($handle), $parts)) {
				throw new Exception('Set account to @username@server, e.g. @alice@mastodon.social.');
			}
			[, $username, $server] = $parts;
		}

		if (!is_string($username) || !preg_match('/^[a-z0-9_]+$/iD', $username) ||
			!is_string($server) || !filter_var($server, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)) {
			throw new Exception('Set account to @username@server or supply username and server without https:// or a path.');
		}

		$ttl = $read('cacheTtl');
		if ($ttl === null) {
			$seconds = $read('cachettl', null, 900);
			if (!is_numeric($seconds) || $seconds <= 0) {
				throw new Exception('cachettl must be a positive duration in seconds.');
			}
			$ttl = (int)ceil($seconds / 60);
		}
		$timeout = $read('timeout', null, 5);
		foreach (['cacheTtl' => $ttl, 'timeout' => $timeout] as $key => $value) {
			if (filter_var($value, FILTER_VALIDATE_INT) === false || $value < 1) {
				throw new Exception("$key must be a positive integer.");
			}
		}

		$this->options = [
			'username' => $username,
			'server' => strtolower($server),
			'cache' => ($options['cache'] ?? true) !== false,
			'cacheTtl' => (int)$ttl,
			'timeout' => (int)$timeout,
			'limit' => max(1, min(40, (int)$read('limit', null, 20))),
			'dateFormat' => $read('dateFormat', 'dateformat', 'M d, Y'),
			'excludeReplies' => $read('excludeReplies', 'excludereplies', true),
			'excludeBoosts' => $read('excludeBoosts', 'excludeboosts', false),
			'pinned' => $read('pinned', null, false),
			'tagged' => self::tags(array_key_exists('tagged', $options) ? $options['tagged'] : $read('tagged')),
			'onlyMedia' => $read('onlyMedia', 'onlymedia', false),
		];
		if (!is_string($this->options['dateFormat'])) {
			throw new Exception('dateFormat must be a PHP date format string.');
		}
		foreach (['excludeReplies', 'excludeBoosts', 'onlyMedia', 'pinned'] as $key) {
			if (!is_bool($this->options[$key])) {
				throw new Exception("$key must be true or false.");
			}
		}

		// Reuse the account ID for a day. The Panel checks profile freshness separately.
		$this->options['userid'] = $options['userid'] ?? $this->lookup(self::DAY)['id'];
	}

	private static function tags(mixed $value): array
	{
		if ($value === null || $value === '') {
			return [];
		}

		$tags = [];
		foreach (is_array($value) ? $value : [$value] as $tag) {
			if (!is_string($tag) || !preg_match('/^#?([^\s#,]+)$/uD', trim($tag), $match)) {
				throw new Exception('Use one hashtag or an array of hashtags for tagged.');
			}
			$tags[] = mb_strtolower($match[1]);
		}
		$tags = array_unique($tags);
		sort($tags, SORT_STRING);
		return $tags;
	}

	private static function webUrl(mixed $value): ?string
	{
		return is_string($value) && preg_match('~^https?://~i', $value)
			&& filter_var($value, FILTER_VALIDATE_URL) ? $value : null;
	}

	public static function build(array $options = []): self
	{
		return new self($options);
	}

	private function request(string $url): array
	{
		try {
			$response = Remote::get($url, ['timeout' => $this->options['timeout']]);
		} catch (Exception $e) {
			throw new Exception('Could not connect to Mastodon.', 0, $e);
		}
		if ($response->code() !== 200) {
			throw new Exception('Mastodon request failed (HTTP ' . ($response->code() ?: 'unavailable') . ').');
		}
		$data = $response->json();
		if (!is_array($data)) {
			throw new Exception('Invalid response from Mastodon.');
		}
		return $data;
	}

	// Keep the last successful response beyond its normal freshness window.
	private function cached(string $key, int $minutes, callable $fetch, bool $force = false): array
	{
		if (!$this->options['cache']) {
			return ['data' => $fetch(), 'updated' => time(), 'stale' => false];
		}
		$cache = kirby()->cache(self::CACHE);
		$entry = $cache->get($key);
		$expires = ($entry['updated'] ?? 0) + $minutes * 60;
		if (!$force && $expires > time()) {
			return $entry;
		}

		try {
			$data = $fetch();
		} catch (Exception $e) {
			if ($force || !$entry || time() >= $expires + self::DAY * 60) {
				throw $e;
			}
			$entry['stale'] = true;
			return $entry;
		}

		$entry = ['data' => $data, 'updated' => time(), 'stale' => false];
		if (!$cache->set($key, $entry, $minutes + self::DAY) && $force) {
			throw new Exception('Could not save the refreshed feed.');
		}
		return $entry;
	}

	private function lookup(int $minutes): array
	{
		$user = $this->options['username'];
		$server = $this->options['server'];
		$key = CacheKey::forAccountInfo($user, $server);
		$entry = $this->cached($key, $minutes, function () use ($user, $server) {
			$url = "https://{$server}/api/v1/accounts/lookup?acct=" . urlencode("$user@$server");
			$data = $this->request($url);
			if (empty($data['id'])) {
				throw new Exception('Could not resolve Mastodon account.');
			}
			return $data;
		});

		$this->profileStale = $entry['stale'];
		$profileExpiry = $entry['updated'] + $this->options['cacheTtl'] * 60;
		if ($profileExpiry > time() || ($entry['stale'] && time() < $profileExpiry + self::DAY * 60)) {
			$this->account = $entry['data'];
		}
		return $entry['data'];
	}

	public function getAccountInfo(): array
	{
		$json = $this->account ?? $this->lookup($this->options['cacheTtl']);
		$account = [
			'id'              => $json['id'] ?? null,
			'createdAt'       => $json['created_at'] ?? null,
			'created_at'      => !empty($json['created_at'])
				? date($this->options['dateFormat'], strtotime($json['created_at']))
				: '',
			'username'        => $json['username'] ?? null,
			'display_name'    => $json['display_name'] ?? null,
			'server'          => $this->options['server'] ?? null,
			'avatar_static'   => self::webUrl($json['avatar_static'] ?? null),
			'url'             => self::webUrl($json['url'] ?? null),
			'note'            => Sane::sanitize($json['note'] ?? '', 'html'),
			'followers_count' => $json['followers_count'] ?? null,
			'following_count' => $json['following_count'] ?? null,
			'statuses_count'  => $json['statuses_count'] ?? null,
			'last_status_at'  => $json['last_status_at'] ?? null,

			'indexable'          => isset($json['indexable'])
				? ($json['indexable'] ? 'Active' : 'Inactive')
				: null,

			'locked'          => isset($json['locked'])
				? ($json['locked'] ? 'Private' : 'Public')
				: null,
		];

		return $account;
	}

	public function buildFeedUrl(): string|array
	{
		$tags = $this->options['tagged'];
		if (count($tags) > 1) {
			return array_map($this->statusUrl(...), $tags);
		}
		return $this->statusUrl($tags[0] ?? null);
	}

	private function statusUrl(?string $tag): string
	{
		$options = $this->options;
		$query = http_build_query([
			'exclude_replies' => $options['excludeReplies'] ? 'true' : 'false',
			'exclude_reblogs' => $options['excludeBoosts'] ? 'true' : 'false',
			'only_media' => $options['onlyMedia'] ? 'true' : 'false',
			'pinned' => $options['pinned'] ? 'true' : null,
			'tagged' => $tag,
			'limit' => $options['limit']
		]);
		return "https://{$options['server']}/api/v1/accounts/{$options['userid']}/statuses?$query";
	}

	private function fetch(string|array $url, bool $force = false): array
	{
		$ttl = $this->options['cacheTtl'];
		$urls = (array)$url;
		// Cache the complete result so one failed tag cannot replace a good feed.
		$key = CacheKey::forFeed(implode("\n", $urls));
		$entry = $this->cached($key, $ttl, function () use ($urls) {
			$posts = [];
			foreach ($urls as $url) {
				$data = $this->request($url);
				if (!array_is_list($data)) {
					throw new Exception('Invalid Mastodon feed.');
				}
				foreach ($data as $post) {
					if (!is_array($post) || empty($post['id'])) {
						throw new Exception('Invalid Mastodon post.');
					}
					$posts[$post['id']] = $post;
				}
			}
			if (count($urls) > 1) {
				// Sort by the boost or post time before selecting the original for display.
				usort($posts, static fn ($a, $b) =>
					strcmp($b['created_at'] ?? '', $a['created_at'] ?? '')
					?: strnatcmp((string)$b['id'], (string)$a['id'])
				);
			}
			return array_slice(array_values($posts), 0, $this->options['limit']);
		}, $force);

		$this->status = [
			'updated' => $entry['updated'],
			'expires' => $entry['updated'] + $ttl * 60,
			'stale' => $entry['stale'],
		];
		return $entry['data'];
	}

	public static function getFeed($feedUrl, array $options = []): array
	{
		return self::build($options)->fetch($feedUrl);
	}

	public static function clearCache(array $options = []): bool
	{
		return kirby()->cache(self::CACHE)->flush();
	}

	public static function refreshFeedCache(array $options = []): bool
	{
		$feed = self::build($options);
		$feed->fetch($feed->buildFeedUrl(), true);
		return true;
	}

	public function items(): Collection
	{
		return new Collection($this->formatFeed($this->fetch($this->buildFeedUrl())));
	}

	public static function formattedFeed(array $options = []): Collection
	{
		return self::build($options)->items();
	}

	public function status(): array
	{
		return $this->status + ['profileStale' => $this->profileStale];
	}

	public function formatFeed(array $feed): array
	{
		$feed = array_slice($feed, 0, $this->options['limit']);

		return array_map(function ($item) {
			$isBoost = is_array($item['reblog'] ?? null);
			$source = $isBoost ? $item['reblog'] : $item;

			$author = $source['account'] ?? [];
			$name = ($author['display_name'] ?? '') ?: ($author['username'] ?? '');
			$content = Sane::sanitize($source['content'] ?? '', 'html');
			$permalink = self::webUrl($source['url'] ?? null) ?? self::webUrl($source['uri'] ?? null);
			$created = $source['created_at'] ?? null;
			$timestamp = $created ? strtotime($created) : false;

			$media = array_map(function ($attachment) {
				return new Obj([
					'url'         => self::webUrl($attachment['url'] ?? null),
					'previewUrl'  => self::webUrl($attachment['preview_url'] ?? null),
					'type'        => $attachment['type'] ?? null,
					'description' => $attachment['description'] ?? '',
				]);
			}, $source['media_attachments'] ?? []);
			$media = array_values(array_filter($media, static fn ($file) => $file->url() !== null));

			// return an obj for the item
			return new Obj([
				'id'                     => $item['id'] ?? null,
				'sourceId'               => $source['id'] ?? null,
				'uri'                    => $source['uri'] ?? null,
				'url'                    => $permalink,
				'permalink'              => $permalink,
				'author'                 => $name,
				'username'               => $author['username'] ?? '',
				'avatar'                 => self::webUrl($author['avatar_static'] ?? null),
				'originalContent'        => $isBoost ? '' : $content,
				'rebloggedContent'       => $isBoost ? $content : '',
				'content'                => $content,
				'repliesCount'           => $source['replies_count'] ?? 0,
				'reblogsCount'           => $source['reblogs_count'] ?? 0,
				'favouritesCount'        => $source['favourites_count'] ?? 0,
				'favourited'             => $source['favourited'] ?? false,
				'reblogged'              => $source['reblogged'] ?? false,
				'bookmarked'             => $source['bookmarked'] ?? false,
				'sensitive'              => $source['sensitive'] ?? false,
				'visibility'             => $source['visibility'] ?? 'public',
				'muted'                  => $source['muted'] ?? false,
				'language'               => $source['language'] ?? 'en',
				'inReplyToId'            => $source['in_reply_to_id'] ?? null,
				'inReplyToAccountId'     => $source['in_reply_to_account_id'] ?? null,
				'isBoost'                => $isBoost,
				'reblogAuthor'           => $isBoost ? new Obj([
					'name' => $name,
					'url' => self::webUrl($author['url'] ?? null),
				]) : null,
				'boostedBy'              => $isBoost ? ($item['account']['acct'] ?? $this->options['username']) : null,
				'boostedAt'              => $isBoost ? ($item['created_at'] ?? null) : null,
				'attribution'            => $isBoost ? 'Boosted from @' . ($author['acct'] ?? $author['username'] ?? 'unknown') : '',
				'createdAt'              => $timestamp === false ? null : $created,
				'date'                   => $timestamp === false ? '' : date($this->options['dateFormat'], $timestamp),
				'media'                  => $media,
				'applicationName'        => $source['application']['name'] ?? null,
				'applicationWebsite'     => self::webUrl($source['application']['website'] ?? null),
			]);
		}, $feed);
	}
}
