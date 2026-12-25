<?php
	use Scottboms\Mastodon\Feed;

	$overrides = array_intersect_key(get_defined_vars(), array_flip([
		'account', 'username', 'server', 'limit', 'tagged', 'pinned',
		'excludeBoosts', 'excludeReplies', 'onlyMedia', 'dateFormat',
		'excludeboosts', 'excludereplies', 'onlymedia', 'dateformat',
		'timeout', 'cacheTtl', 'cache',
	]));

	try {
		$items = Feed::formattedFeed($overrides);
	} catch (Exception $e) {
		$items = null;
	}
?>

<div class="mastodon-feed">
<?php if ($items === null): ?>
	<div class="mastodon__notice"><p>Feed temporarily unavailable.</p></div>
<?php elseif ($items->isEmpty()): ?>
	<div class="mastodon__notice">
  	<p>No posts found.</p>
	</div>
<?php else: ?>
	<!-- output data returned from mastodon api -->
	<?php foreach ($items as $item): ?>
	<article class="toot <?= $item->isBoost() ? 'boosted-post' : 'author' ?>">
		<?php if ($item->isBoost()): ?>
			<div class="toot__attribution">Boosted by @<?= esc($item->boostedBy()) ?></div>
		<?php endif ?>
		<header>
			<?php if ($item->avatar()): ?>
			<figure class="toot__avatar">
				<img width="32" height="32" src="<?= esc($item->avatar()) ?>" alt="">
			</figure>
			<?php endif ?>

			<div class="toot__meta">
				<span class="toot__author">
					<?= esc($item->author()) ?>
					<span class="toot__username">@<?= esc($item->username()) ?></span>
				</span>
				<?php if ($item->permalink()): ?>
					<a class="toot__permalink" href="<?= esc($item->permalink()) ?>" rel="nofollow noopener">
				<?php endif ?>
				<?php if ($item->date() !== ''): ?>
					<time class="toot__date" datetime="<?= esc($item->createdAt()) ?>"><?= esc($item->date()) ?></time>
				<?php elseif ($item->permalink()): ?>
					View post
				<?php endif ?>
				<?php if ($item->permalink()): ?>
					</a>
				<?php endif ?>
			</div>
		</header>

		<?php if ($item->content() !== ''): ?>
		<div class="toot__content<?= $item->isBoost() ? ' toot__reblog__content' : '' ?>">
			<?= $item->content() /* Sanitized by Feed::formatFeed() */ ?>
		</div>
		<?php endif ?>

		<?php if ($item->media()): ?>
		<ul class="toot__media">
			<?php foreach ($item->media() as $m): ?>
				<?php if($m->type() === "image"): ?>
				<li>
					<a href="<?= esc($m->url()) ?>">
						<img src="<?= esc($m->previewUrl() ?? $m->url()) ?>" alt="<?= esc($m->description()) ?>">
					</a>
				</li>
				<?php elseif($m->type() === 'video' || $m->type() === 'gifv'): ?>
				<li>
					<video controls>
						<source src="<?= esc($m->url()) ?>" type="video/mp4">
					</video>
				</li>
				<?php endif ?>
			<?php endforeach ?>
		</ul>
		<?php endif; ?>

		<footer>
			<?php if (!empty($item->applicationName())): ?>
				<p class="toot__app">via <?php if ($item->applicationWebsite()): ?><a href="<?= esc($item->applicationWebsite()) ?>" rel="nofollow noopener"><?= esc($item->applicationName()) ?></a><?php else: ?><?= esc($item->applicationName()) ?><?php endif ?></p>
			<?php endif ?>
		</footer>

	</article>
	<?php endforeach ?>
<?php endif ?>
</div>

