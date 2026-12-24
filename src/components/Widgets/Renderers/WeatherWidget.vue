<!--
  - SPDX-FileCopyrightText: 2024 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->

<template>
	<div class="weather-widget" :class="{ 'weather-widget--row': rowLayout }">
		<!-- While loading, the reading waits as a counter (a number and its
		     label in grey), the shape it loads into; no spinner. The words stay
		     for assistive technology. -->
		<div
			v-if="loading"
			class="weather-widget__state weather-widget__state--loading"
			data-testid="weather-widget-loading">
			<CnWidgetPlaceholder shape="counter" :count="1" />
			<span class="hidden-visually">{{
				t('launchpad', 'Loading weather…')
			}}</span>
		</div>

		<!-- The error and not-set-up states are one short line plus one
		     action, so they fit a 2x2 card (weather-card-location-1222). -->
		<div
			v-else-if="errorMessage"
			class="weather-widget__state weather-widget__state--error">
			<span class="weather-widget__state-line" :title="errorMessage">{{
				errorMessage
			}}</span>
			<button type="button" class="weather-widget__retry" @click="load">
				{{ t('launchpad', 'Retry') }}
			</button>
		</div>

		<div
			v-else-if="notConfigured"
			class="weather-widget__state weather-widget__state--empty">
			<span class="weather-widget__state-line" :title="notConfiguredHint">{{
				t('launchpad', 'Weather is not set up')
			}}</span>
			<span class="weather-widget__hint hidden-visually">{{
				notConfiguredHint
			}}</span>
			<!-- #3790: an administrator goes straight to the setting. -->
			<a
				v-if="providerSettingsUrl"
				class="weather-widget__settings-link"
				:href="providerSettingsUrl"
				data-testid="weather-widget-provider-link">
				{{ t('launchpad', 'Open settings') }}
			</a>
			<!-- Without its own location the card reads the viewer's weather
			     status, which Nextcloud shows on its dashboard. -->
			<a
				v-else-if="weatherStatusUrl"
				class="weather-widget__settings-link"
				:href="weatherStatusUrl"
				data-testid="weather-widget-location-link">
				{{ t('launchpad', 'Set location') }}
			</a>
		</div>

		<!-- `content.layout: 'row'`: the icon at the start,
		     then the place over the temperature and condition on one line. -->
		<div
			v-else-if="reading && rowLayout"
			class="weather-widget__reading weather-widget__reading--row"
			data-testid="weather-widget-row">
			<component
				:is="conditionIcon"
				:size="44"
				:title="reading.conditionText"
				class="weather-widget__icon" />
			<div class="weather-widget__details">
				<span
					v-if="reading.stale"
					class="weather-widget__badge"
					role="status">
					{{ t('launchpad', 'Showing last known reading') }}
				</span>
				<span class="weather-widget__location">{{ reading.location }}</span>
				<span class="weather-widget__line">
					<strong
						class="weather-widget__temp"
						:aria-label="temperatureAriaLabel"
						>{{ temperatureText }}</strong
					>
					<span class="weather-widget__condition-text">{{
						reading.conditionText
					}}</span>
				</span>
			</div>
		</div>

		<div v-else-if="reading" class="weather-widget__reading">
			<span v-if="reading.stale" class="weather-widget__badge" role="status">
				{{ t('launchpad', 'Showing last known reading') }}
			</span>

			<div class="weather-widget__location">
				{{ reading.location }}
			</div>

			<div class="weather-widget__body">
				<!-- Condition conveyed by icon AND text (WCAG AA — never colour/icon
				     alone), REQ-WEATHER-003. -->
				<component
					:is="conditionIcon"
					:size="48"
					:title="reading.conditionText"
					class="weather-widget__icon" />
				<div class="weather-widget__details">
					<div
						class="weather-widget__temp"
						:aria-label="temperatureAriaLabel">
						{{ temperatureText }}
					</div>
					<div class="weather-widget__condition-text">
						{{ reading.conditionText }}
					</div>
				</div>
			</div>
		</div>

		<div v-else class="weather-widget__state">
			{{ t('launchpad', 'No weather data yet.') }}
		</div>
	</div>
</template>

<script>
import { CnWidgetPlaceholder } from '@conduction/nextcloud-vue'
import { getCurrentUser } from '@nextcloud/auth'
import { translate as t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'
import WeatherCloudy from 'vue-material-design-icons/WeatherCloudy.vue'
import WeatherFog from 'vue-material-design-icons/WeatherFog.vue'
import WeatherLightning from 'vue-material-design-icons/WeatherLightning.vue'
import WeatherPartlyCloudy from 'vue-material-design-icons/WeatherPartlyCloudy.vue'
import WeatherPouring from 'vue-material-design-icons/WeatherPouring.vue'
import WeatherRainy from 'vue-material-design-icons/WeatherRainy.vue'
import WeatherSnowy from 'vue-material-design-icons/WeatherSnowy.vue'
import WeatherSunny from 'vue-material-design-icons/WeatherSunny.vue'
import WeatherWindy from 'vue-material-design-icons/WeatherWindy.vue'
import {
	NULLABLE_OBJECT_PROP,
	OBJECT_PROP,
} from '../../../constants/propDefinitions.js'
import { fetchWeatherReading } from '../../../services/weatherClient.js'
import { loadPlacementReading } from '../../../utils/placementReading.js'

/**
 * Maps a normalised `condition` code (returned by `WeatherService`) to an
 * icon component. Falls back to `WeatherPartlyCloudy` for any unrecognised
 * code so the widget never renders a blank icon slot.
 *
 * @type {Record<string, object>}
 */
const CONDITION_ICONS = {
	clear: WeatherSunny,
	sunny: WeatherSunny,
	'partly-cloudy': WeatherPartlyCloudy,
	cloudy: WeatherCloudy,
	overcast: WeatherCloudy,
	fog: WeatherFog,
	mist: WeatherFog,
	drizzle: WeatherRainy,
	rain: WeatherRainy,
	'heavy-rain': WeatherPouring,
	showers: WeatherPouring,
	snow: WeatherSnowy,
	thunderstorm: WeatherLightning,
	windy: WeatherWindy,
}

/**
 * WeatherWidget — the `weather` dashboard widget type (REQ-WEATHER-001..003).
 *
 * Calls LaunchPad's own `GET /api/weather/{placementId}` endpoint (via
 * `weatherClient.js`, mockable in tests) on mount. Renders one of five
 * states: loading, error (no cached reading available), not set up
 * (`{configured: false}`), stale-but-cached
 * (a `weather-widget__badge` overlays the last-known reading), or a fresh
 * reading. The condition is always conveyed by an icon AND a text label
 * (WCAG AA — REQ-WEATHER-003), and the temperature carries an
 * `aria-label` including its units.
 */
export default {
	name: 'WeatherWidget',

	components: {
		CnWidgetPlaceholder,
		WeatherPartlyCloudy,
	},

	props: {
		/**
		 * The widget is a miniature in Add widget (REQ-WDG-048): it draws
		 * its sample content and sends no request.
		 */
		preview: { type: Boolean, default: false },

		/**
		 * Persisted widget content blob: `{location, unitsOverride}`.
		 *
		 * The reading is resolved SERVER-side by `GET /api/weather/{placementId}`,
		 * which loads this same blob off the placement row; here only a
		 * miniature reads its `sampleReading` (REQ-WDG-048).
		 *
		 * @type {{location?: string, unitsOverride?: string, sampleReading?: object}}
		 */
		content: OBJECT_PROP,

		/**
		 * The widget placement — only `placement.id` is used, to call the
		 * per-placement weather endpoint.
		 *
		 * @type {{id?: number|string}|null}
		 */
		placement: NULLABLE_OBJECT_PROP,

		/**
		 * Where the reading comes from instead of LaunchPad's per-placement
		 * endpoint: a function of the placement id that resolves the reading.
		 * A public link or kiosk screen passes its token-scoped read here
		 * (REQ-PSHR-011); null (the default) is the signed-in dashboard.
		 *
		 * @type {(function((number|string)): Promise<object>)|null}
		 */
		readingSource: {
			type: Function,
			default: null,
		},
	},

	data() {
		return {
			loading: true,
			errorMessage: '',
			reading: null,
		}
	},

	computed: {
		/**
		 * Whether the server answered that no weather source is set up
		 * (`{configured: false}`): an empty state, not an error.
		 *
		 * @spec openspec/specs/clock-weather-widgets/spec.md#requirement-req-weather-002-resolve-provider-fetch-and-cache
		 * @return {boolean}
		 */
		/**
		 * Whether the reading is one row (`content.layout: 'row'`): the icon
		 * at the start, then the place over the temperature and the
		 * condition on one line. Default: the centred column.
		 *
		 * @return {boolean}
		 * @spec openspec/changes/archive/2026-12-06-weather-row-layout/specs/clock-weather-widgets/spec.md
		 */
		rowLayout() {
			return this.content?.layout === 'row'
		},

		notConfigured() {
			return this.reading?.configured === false
		},

		/**
		 * What to do about it: with its own location the widget waits for
		 * an admin's weather provider, without one for the viewer's
		 * location in Nextcloud's weather status.
		 *
		 * @spec openspec/specs/clock-weather-widgets/spec.md#requirement-req-weather-002-resolve-provider-fetch-and-cache
		 * @return {string}
		 */
		notConfiguredHint() {
			if ((this.content?.location || '').trim() !== '') {
				return t(
					'launchpad',
					"An administrator sets the weather provider in Launchpad's admin settings, on the Controls tab.",
				)
			}
			return t(
				'launchpad',
				'Set your location in the weather status, or give this widget a location.',
			)
		},

		/**
		 * Where an administrator sets the weather provider (#3790): the
		 * Weather provider section on the Controls tab of Launchpad's admin
		 * settings. Null for everyone else, and when the widget reads the
		 * viewer's own weather status instead.
		 *
		 * @spec openspec/specs/clock-weather-widgets/spec.md#requirement-req-weather-002-resolve-provider-fetch-and-cache
		 * @return {string|null}
		 */
		providerSettingsUrl() {
			if (
				(this.content?.location || '').trim() === ''
				|| getCurrentUser()?.isAdmin !== true
			) {
				return null
			}
			return (
				generateUrl('/settings/admin/launchpad')
				+ '#controls/section-weather-provider'
			)
		},

		/**
		 * Where the viewer sets their own location when the card has none:
		 * Nextcloud's weather status, on the Nextcloud dashboard. Null when
		 * the card carries its own location.
		 *
		 * @spec openspec/specs/clock-weather-widgets/spec.md#requirement-req-weather-002-resolve-provider-fetch-and-cache
		 * @return {string|null}
		 */
		weatherStatusUrl() {
			if ((this.content?.location || '').trim() !== '') {
				return null
			}
			return generateUrl('/apps/dashboard/')
		},

		/**
		 * Icon component for the current reading's condition code. The icon
		 * is only ever half of the signal — the template renders
		 * `conditionText` beside it, because REQ-WEATHER-003 forbids
		 * conveying the condition by icon or colour alone.
		 *
		 * @spec openspec/specs/clock-weather-widgets/spec.md#req-weather-003
		 * @return {object} the icon component.
		 */
		conditionIcon() {
			const code = this.reading?.condition
			return CONDITION_ICONS[code] || WeatherPartlyCloudy
		},

		/**
		 * Unit suffix (°C / °F) driven by the `units` the server resolved
		 * from the viewer's locale or the author's override — never a
		 * hardcoded unit.
		 *
		 * @spec openspec/specs/clock-weather-widgets/spec.md#req-weather-003
		 * @return {string}
		 */
		unitSuffix() {
			return this.reading?.units === 'imperial' ? '°F' : '°C'
		},

		/**
		 * Formatted temperature, e.g. "18°C" — the visible value, always
		 * stated together with its units.
		 *
		 * @spec openspec/specs/clock-weather-widgets/spec.md#req-weather-003
		 * @return {string}
		 */
		temperatureText() {
			if (!this.reading || typeof this.reading.tempValue !== 'number') {
				return ''
			}
			return `${Math.round(this.reading.tempValue)}${this.unitSuffix}`
		},

		/**
		 * Accessible label for the temperature, spelling the units out in
		 * words — REQ-WEATHER-003 requires the temperature to carry an
		 * accessible label including its units, which "18°C" read aloud
		 * does not reliably give.
		 *
		 * @spec openspec/specs/clock-weather-widgets/spec.md#req-weather-003
		 * @return {string}
		 */
		temperatureAriaLabel() {
			if (!this.reading || typeof this.reading.tempValue !== 'number') {
				return ''
			}
			const unitWord =
				this.reading.units === 'imperial'
					? t('launchpad', 'degrees Fahrenheit')
					: t('launchpad', 'degrees Celsius')
			return t('launchpad', '{value} {unit}', {
				value: Math.round(this.reading.tempValue),
				unit: unitWord,
			})
		},
	},

	/** @spec openspec/changes/archive/2026-11-27-add-widget-dialog-with-miniatures/specs/widgets/spec.md#requirement-a-widgets-miniature-is-the-widget-itself-scaled-down-req-wdg-048 */
	mounted() {
		if (this.preview) {
			this.reading = this.content?.sampleReading || null
			this.loading = false
			return
		}
		this.load()
	},

	methods: {
		t,

		/**
		 * Load (or reload) the weather reading for this placement. Any
		 * failure — network error, 403, 5xx, missing placement id — renders
		 * the error state; it never throws into the parent.
		 *
		 * The browser only ever calls LaunchPad's own per-placement endpoint
		 * (via `weatherClient.js`), so no provider URL or API key is ever
		 * reachable from here.
		 *
		 * @spec openspec/specs/clock-weather-widgets/spec.md#req-weather-001
		 * @spec openspec/changes/archive/2026-11-24-public-live-widgets/specs/dashboard-public-share/spec.md#requirement-live-widgets-on-a-public-link-and-a-kiosk-screen-req-pshr-011
		 * @return {Promise<void>}
		 */
		async load() {
			await loadPlacementReading(this, {
				placementId: this.placement?.id,
				fetch: this.readingSource ?? fetchWeatherReading,
				unsaved: t(
					'launchpad',
					'Weather is not available until this tile is saved.',
				),
				unavailable: t('launchpad', 'Weather is currently unavailable.'),
				failed: t('launchpad', 'Failed to load weather.'),
			})
		},
	},
}
</script>

<style scoped src="./readingTile.css"></style>

<style scoped>
.weather-widget__settings-link {
	color: var(--color-primary-element);
	text-decoration: underline;
}

/* The error and not-set-up states fit any card, also a 2x2 one: one
   line of text (two at most) and one action. */
.weather-widget__state--error,
.weather-widget__state--empty {
	box-sizing: border-box;
	max-width: 100%;
	max-height: 100%;
	overflow: hidden;
	padding: 4px 8px;
	gap: 4px;
}

.weather-widget__state-line {
	display: -webkit-box;
	overflow: hidden;
	-webkit-box-orient: vertical;
	-webkit-line-clamp: 2;
	line-clamp: 2;
	line-height: 1.25;
	overflow-wrap: anywhere;
}

/* A reading taller than its card (2x3 on the Vandaag start page, a two-line
   condition) was centred past the content box's top, so the place line sat
   under the card title. `safe` keeps the top in the card; any overflow goes
   to the bottom instead. */
.weather-widget {
	align-items: safe center;
	min-height: 0;
}

.weather-widget__location {
	font-weight: 600;
	color: var(--color-main-text);
	max-width: 100%;
	overflow: hidden;
	text-overflow: ellipsis;
	white-space: nowrap;
}

.weather-widget__body {
	display: flex;
	align-items: center;
	gap: 12px;
}

.weather-widget__details {
	display: flex;
	flex-direction: column;
}

.weather-widget__temp {
	font-size: 1.8rem;
	font-weight: 600;
	color: var(--color-main-text);
}

.weather-widget__condition-text {
	color: var(--color-text-maxcontrast, var(--color-main-text));
}

/* `content.layout: 'row'` (board LpToday "Weer"). The board centres the
   row in the whole card; the card's content box keeps a 12px inset under a
   headerless widget, which put the row 6px above the card's middle
   (live-launchpad-1, 5 Dec 2026: content inset top 63.8 vs 69.8). The same
   12px above puts it back in the middle. */
.weather-widget--row {
	justify-content: flex-start;
	box-sizing: border-box;
	padding-top: 12px;
}

.weather-widget__reading--row {
	display: flex;
	flex-direction: row;
	align-items: center;
	gap: 14px;
	min-width: 0;
}

.weather-widget__reading--row .weather-widget__icon {
	flex: none;
	color: var(--lp-weather-icon-color, var(--color-warning, #e0a030));
}

.weather-widget__reading--row .weather-widget__details {
	gap: 2px;
	min-width: 0;
	line-height: 1.2;
}

.weather-widget__reading--row .weather-widget__location {
	font-size: 13px;
	font-weight: 400;
	color: var(--color-text-maxcontrast, var(--color-main-text));
}

.weather-widget__line {
	display: flex;
	align-items: baseline;
	gap: 8px;
}

.weather-widget__reading--row .weather-widget__temp {
	font-size: 28px;
	font-weight: 700;
	line-height: 1.1;
}

.weather-widget__reading--row .weather-widget__condition-text {
	font-size: 14px;
	color: var(--color-main-text);
}
</style>
