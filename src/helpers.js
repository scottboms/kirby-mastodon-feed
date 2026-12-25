async function cacheAction(api, panel, action) {
	try {
		const result = await api.post(`mastodon-feed/${action}`);
		const options = { message: result.message, timeout: 5000 };
		if (result.status === "ok") {
			panel.notification.success(options);
			return true;
		}
		if (result.status === "noop") {
			panel.notification.info(options);
		} else {
			panel.notification.error(options);
		}
	} catch (error) {
		panel.notification.error({ message: error.message || "Request failed" });
	}
	return false;
}

export const clearMastodonCache = (api, panel) => cacheAction(api, panel, "clear-cache");
export const refreshFeed = (api, panel) => cacheAction(api, panel, "refresh");
