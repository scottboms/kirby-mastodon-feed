<template>
	<div>
  	<k-panel-inside>
			<k-header class="k-site-view-header">Mastodon Feed

				<template #buttons>
					<k-button-group>
						<k-button
							v-if="account?.url"
							icon="open"
							variant="filled"
							size="sm"
							title="Open Profile"
							@click="goToProfile"
						/>

						<k-button
							v-if="isAdmin"
							:disabled="loading"
							icon="refresh"
							variant="filled"
							theme="blue-icon"
							size="sm"
							title="Refresh Feed"
							text="Refresh Feed"
							:loading="loading"
							@click="refreshFeedCache"
						/>

						<k-button
							v-if="isAdmin && cacheEnabled"
							:disabled="loading || cleared"
							icon="mastodon"
							variant="filled"
							theme="purple-icon"
							size="sm"
							title="Clear Cache"
							text="Clear Cache"
							:responsive="true"
							@click="clearCache"
						/>
					</k-button-group>
				</template>
			</k-header>

			<k-section v-if="account">
				<k-box theme="white" class="k-mastodon-profile">
					<k-image :src="account.avatar_static" alt="Avatar" class="k-mastodon-avatar" />
					<div class="k-mastodon-note" v-html="account.note" />
				</k-box>
			</k-section>

			<k-section class="k-mastodon-stats" v-if="account">
				<k-stats :reports="[{ label: account.username, value: account.display_name, link: account.url, icon: 'account', info: account.server }, { label: 'Followers', value: account.followers_count, icon: 'followers' }, { label: 'Following', value: account.following_count, icon: 'following' }, { label: 'Toots', value: account.statuses_count, icon: 'megaphone', info: account.last_status_at }]" size="huge" class="k-mastodon-info-reports" />
			</k-section>

			<k-section label="Latest Toots">
				<k-box v-if="error" theme="negative" icon="alert">{{ error }}</k-box>
				<k-box v-if="status.stale || status.profileStale" theme="notice" icon="alert">
					Showing saved {{ status.stale && status.profileStale ? "posts and profile" : status.stale ? "posts" : "profile" }} because Mastodon could not be reached.
				</k-box>
				<k-text v-if="!error && !items.length">No posts found.</k-text>

				<div v-if="items.length" class="k-collection k-mastodon-toots">
					<div class="k-items k-cards k-cards-items" data-layout="cards" data-size="huge">
						<div v-for="item in items" :key="item.id" class="k-item k-cards-item k-mastodon-toot">

							<template v-if="firstMedia(item)">
								<k-image-frame
									:src="firstMedia(item).src"
									:alt="firstMedia(item).alt"
									class="k-mastodon-media"
									back="pattern"
									ratio="4/3"
									cover
									style="width: 100%" />
							</template>

							<k-box v-if="item.isBoost" class="k-mastodon-boost-header" data-theme="blue" icon="boost">
								<a v-if="item.reblogAuthor?.url" :href="item.reblogAuthor.url" target="_blank" rel="noopener noreferrer">
									{{ item.attribution }}
								</a>
								<span v-else>{{ item.attribution }}</span>
							</k-box>

							<div class="k-item-content">
								<div class="k-item-title" v-html="item.content" />
								<div class="k-mastodon-meta k-item-info">
									<a v-if="item.permalink" :href="item.permalink" target="_blank" rel="noopener noreferrer">
										{{ item.createdAt ? formatDate(item.createdAt) : "View post" }}
									</a>
									<span v-else-if="item.createdAt">{{ formatDate(item.createdAt) }}</span>
									<span v-if="item.applicationName">• {{ item.applicationName }}</span>
								</div>
							</div>

							<k-bar class="k-mastodon-item-details">
								<k-box icon="replies" style="--columns: 2; gap: 0.25rem; justify-content: center" :text="item.repliesCount" />
								<k-box icon="star" style="--columns: 2; gap: 0.25rem; justify-content: center" :text="item.favouritesCount" />
								<k-box icon="boost" style="--columns: 2; gap: 0.25rem; justify-content: center" :text="item.reblogsCount" />
							</k-bar>

						</div>
					</div>
				</div>
			</k-section>

			<k-line-field />

			<k-section class="k-mastodon-stats" v-if="account?.createdAt">
				<k-stats :reports="[{ label: 'Account Created', value: formatDate(account.createdAt), icon: 'clock' }, { label: 'Account ID', value: account.id, icon: 'user' }, { label: 'Visibility', value: account.locked, icon: 'shield' }, { label: 'Indexing', value: account.indexable, icon: 'search' }]" size="small" class="k-mastodon-info-reports" />
			</k-section>

			<k-text v-if="status.updated" class="k-mastodon-status">
				{{ items.length }} {{ items.length === 1 ? "post" : "posts" }} · Last fetched {{ localTime(status.updated) }}
				<template v-if="cleared"> · Cache cleared</template>
				<template v-else-if="!cacheEnabled"> · Cache disabled</template>
				<template v-else-if="!status.stale"> · Cache expires {{ localTime(status.expires) }}</template>
			</k-text>

  	</k-panel-inside>
	</div>
</template>

<script>
import { clearMastodonCache, refreshFeed } from "../helpers.js";
export default {
	name: 'MastodonFeed',
	props: {
		status: { type: Object, default: () => ({}) },
		cacheEnabled: Boolean,
		account: Object,
		items: { type: Array, default: () => [] },
		error: String
	},

	computed: {
		isAdmin() {
			return this.$panel.user.role === "admin";
		}
	},

	watch: {
		status() {
			this.cleared = false;
		}
	},

	data() {
		return { loading: false, cleared: false };
	},

	methods: {
		localTime(seconds) {
			return new Date(seconds * 1000).toLocaleString(undefined, {
				dateStyle: "short", timeStyle: "short"
			});
		},

		formatDate(dateString) {
			const date = new Date(dateString);
			return date.toLocaleDateString(undefined, {
				year: 'numeric',
				month: 'short',
				day: 'numeric'
			});
		},

		firstMedia(item) {
			const candidates = item.media;
			if (!Array.isArray(candidates) || candidates.length === 0) {
				return null;
			}

			// Prefer images, otherwise fall back to the first attachment.
			const pick = candidates.find(a => a.type === 'image') ?? candidates[0];
			const src = pick.previewUrl || pick.url;
			if (!src) {
				return null;
			}

			return {
				src,
				alt: pick.description || pick.alt || 'Mastodon media'
			};
		},

		async goToProfile() {
			if (!this.account.url) {
				this.$panel.notification.error('No Mastodon profile URL found');
				return;
			}

			window.open(this.account.url, '_blank', 'noopener,noreferrer');
		},

		async reloadFeed() {
			if (typeof this.$reload === "function") {
				await this.$reload();
			} else if (typeof this.$panel?.view?.reload === "function") {
				await this.$panel.view.reload();
			} else {
				window.location.reload();
			}
		},

		async clearCache() {
			this.loading = true;

			try {
				this.cleared = await clearMastodonCache(this.$api, this.$panel);
			} finally {
				this.loading = false;
			}
		},

		async refreshFeedCache() {
			this.loading = true;

			try {
				if (!this.cacheEnabled || await refreshFeed(this.$api, this.$panel)) {
					await this.reloadFeed();
				}
			} finally {
				this.loading = false;
			}
		},

	}
}
</script>

<style>
.k-mastodon-status {
	margin-block: var(--spacing-3);
	font-size: var(--text-sm);
	color: var(--color-text-dimmed);
}

.k-mastodon-profile {
	align-items: start;
}

.k-mastodon-avatar {
	border-radius: var(--rounded);
	height: auto;
	margin: 2px 0;
	width: 6rem;
}

.k-mastodon-note {
	width: calc(100% - 7rem);
	line-height: 1.5;
}

.k-mastodon-note p {
	margin-bottom: var(--spacing-2);
}

.k-mastodon-note a {
	color: var(--color-blue-600);
	text-decoration: underline;
	text-underline-offset: 2px;
}

.k-mastodon-note a:hover {
	text-decoration: none;
}

.k-mastodon-note img.emoji {
	display: inline-block;
	width: 1em;
	height: 1em;
	vertical-align: -0.1em;
}


@media only screen and (min-width: 36em) {
	.k-mastodon-note {
		width: 60%;
	}
}

.k-section.k-mastodon-stats {
	margin-top: .2rem !important;
}

.k-mastodon-media {
  display: block;
  margin-bottom: .5rem;
  border-radius: var(--rounded);
}

.k-mastodon-toot {
	background: light-dark(var(--color-white), var(--color-gray-800));
	border-radius: var(--rounded);
	box-shadow: var(--shadow);
	position: relative;
}

.k-mastodon-boost-header {
	border-radius: var(--rounded);
	display: flex;
	gap: .5rem;
	align-items: center;
	font-size: var(--text-xs);
	padding: var(--spacing-3) var(--spacing-2);
}

.k-mastodon-meta a {
	text-decoration: underline;
	text-underline-offset: 2px;
}

.k-mastodon-toot .k-item-title {
	overflow-wrap: anywhere;
}

.k-mastodon-toot .k-item-content p {
	margin-bottom: var(--spacing-3);
}

.k-mastodon-item-details {
	border-top: 1px solid light-dark(var(--color-gray-300), var(--color-gray-900));
	gap: 0.1rem;
	margin-top: var(--spacing-8);
	padding: var(--spacing-6) var(--spacing-2);
	position: absolute;
	bottom: 0;
	width: 100%;
}

.k-mastodon-meta {
	padding-top: var(--spacing-1);
	padding-bottom: 4rem;
}
</style>
