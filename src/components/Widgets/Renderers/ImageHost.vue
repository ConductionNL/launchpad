<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->

<template>
	<BlockedSiteNotice
		v-if="blocked"
		class="image-host__blocked"
		:reason="blocked"
		:url="content.url"
		purpose="embed" />
	<CnImageWidget v-else :content="content" v-bind="$attrs" />
</template>

<script>
import { CnImageWidget } from '@conduction/nextcloud-vue'
import BlockedSiteNotice from '../BlockedSiteNotice.vue'
import { OBJECT_PROP } from '../../../constants/propDefinitions.js'
import { imageBlockedReason } from '../../../utils/allowedSites.js'
import { imageSites } from '../../../utils/loadInitialState.js'

/**
 * ImageHost — LaunchPad wrapper around CnImageWidget. An external image the
 * page's `img-src` refuses under the allowed websites mode shows the
 * REQ-ASET-023 sentence in place of the broken-image fallback; every other
 * image renders through CnImageWidget unchanged.
 *
 * @spec openspec/changes/archive/2026-11-29-admin-security-tab/specs/image-widget/spec.md#requirement-req-img-006-external-image-hosts-are-allow-listed-by-an-administrator
 */
export default {
	name: 'ImageHost',

	components: { BlockedSiteNotice, CnImageWidget },

	inheritAttrs: false,

	props: {
		/** The placement's content blob: `{url, alt, link, fit}`. */
		content: OBJECT_PROP,
	},

	computed: {
		/**
		 * The reason the image is refused, or ''.
		 *
		 * @return {string}
		 * @spec openspec/changes/archive/2026-11-29-admin-security-tab/specs/image-widget/spec.md#requirement-req-img-006-external-image-hosts-are-allow-listed-by-an-administrator
		 */
		blocked() {
			return imageBlockedReason(this.content?.url, imageSites())
		},
	},
}
</script>

<style scoped>
.image-host__blocked {
	height: 100%;
}
</style>
