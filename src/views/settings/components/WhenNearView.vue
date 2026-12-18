<!--
  SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  SPDX-License-Identifier: EUPL-1.2

  Mounts its content only once it comes near the viewport. A card low on a
  long settings tab then sends its reads when the reader scrolls towards it,
  not in the burst every load of the tab sends at once. Until then it holds a
  placeholder of `placeholderHeight`, so the page below does not jump much.
  Without IntersectionObserver the content mounts at once.

  @spec openspec/changes/archive/2026-12-04-admin-settings-tabs/tasks.md
-->
<template>
	<div
		ref="anchor"
		class="dq-when-near-view"
		:data-near="near ? 'true' : 'false'"
		:style="near ? null : { minHeight: placeholderHeight }">
		<slot v-if="near" />
	</div>
</template>

<script>
export default {
	name: 'WhenNearView',
	props: {
		/** How far outside the viewport, above and below, counts as near. */
		margin: {
			type: String,
			default: '300px',
		},

		/** The height held while the content is not mounted. */
		placeholderHeight: {
			type: String,
			default: '120px',
		},
	},

	data() {
		return { near: false }
	},

	/**
	 * Watch the anchor; without an observer, mount the content at once.
	 *
	 * @spec openspec/changes/archive/2026-12-04-admin-settings-tabs/tasks.md
	 */
	mounted() {
		const Observer = globalThis.window?.IntersectionObserver
		if (typeof Observer !== 'function' || !this.$refs.anchor) {
			this.near = true
			return
		}
		this.observer = new Observer(
			(entries) => {
				if (entries.some((entry) => entry.isIntersecting)) {
					this.near = true
					this.stop()
				}
			},
			{ rootMargin: `${this.margin} 0px` },
		)
		this.observer.observe(this.$refs.anchor)
	},

	beforeUnmount() {
		this.stop()
	},

	methods: {
		/**
		 * Stop watching; the content stays mounted.
		 *
		 * @spec openspec/changes/archive/2026-12-04-admin-settings-tabs/tasks.md
		 * @return {void}
		 */
		stop() {
			if (this.observer) {
				this.observer.disconnect()
				this.observer = null
			}
		},
	},
}
</script>
