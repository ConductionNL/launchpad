<!--
  - SPDX-FileCopyrightText: 2024 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->

<template>
	<div class="clock-widget" :class="`clock-widget--${style}`">
		<div
			v-if="style === 'analog'"
			class="clock-widget__analog"
			role="img"
			:aria-label="accessibleLabel">
			<svg viewBox="0 0 100 100" class="clock-widget__face" aria-hidden="true">
				<circle cx="50" cy="50" r="48" class="clock-widget__rim" />
				<line
					v-for="tick in 12"
					:key="`tick-${tick}`"
					class="clock-widget__tick"
					v-bind="tickCoords(tick)" />
				<line
					class="clock-widget__hand clock-widget__hand--hour"
					x1="50"
					y1="50"
					v-bind="handCoords(hourAngle, 26)" />
				<line
					class="clock-widget__hand clock-widget__hand--minute"
					x1="50"
					y1="50"
					v-bind="handCoords(minuteAngle, 38)" />
				<line
					class="clock-widget__hand clock-widget__hand--second"
					x1="50"
					y1="50"
					v-bind="handCoords(secondAngle, 42)" />
				<circle cx="50" cy="50" r="2.2" class="clock-widget__pivot" />
			</svg>
		</div>

		<div v-else class="clock-widget__digital" :aria-label="accessibleLabel">
			<!-- REQ-CLOCK-004: the caption inside the card (LpDemoKcc "Nu ·
			     Europe/Amsterdam"), for a card without a title row. -->
			<div v-if="captionText" class="clock-widget__caption" aria-hidden="true">
				<ClockOutline :size="16" />
				{{ captionText }}
			</div>
			<div class="clock-widget__time" aria-hidden="true">
				{{ timeText }}
			</div>
			<div v-if="showDate" class="clock-widget__date" aria-hidden="true">
				{{ dateText }}
			</div>
		</div>
	</div>
</template>

<script>
import { translate as t } from '@nextcloud/l10n'
import ClockOutline from 'vue-material-design-icons/ClockOutline.vue'
import { OBJECT_PROP } from '../../../constants/propDefinitions.js'
import { readerDateLocale } from '../../../utils/readerDateLocale.js'

/**
 * Persisted-content field defaults (REQ-CLOCK-002). `timezone: ''` means
 * "the viewer's Nextcloud timezone", which the page hands over in its
 * initial state; where there is none (a public page) the device zone is used.
 * The clock itself never fetches anything (REQ-CLOCK-001).
 */
const DEFAULT_CONTENT = Object.freeze({
	style: 'digital',
	hourFormat: 'auto',
	timezone: '',
	showDate: true,
})

/**
 * ClockWidget — the `clock` dashboard widget type (REQ-CLOCK-001..003).
 *
 * Fully client-side: renders the current time from the device clock only,
 * re-rendering once per second. No network call is ever made — timezone
 * conversion and locale-aware date/time formatting are done in-browser via
 * `Intl`. Mirrors the `divider` widget's zero-backend pattern.
 *
 * Persisted shape: `{style, hourFormat, timezone, showDate}` for a digital
 * clock; `{style, timezone}` for an analog clock (REQ-CLOCK-002 — the
 * analog face has no format/date fields to persist).
 */
export default {
	name: 'ClockWidget',

	components: { ClockOutline },

	inject: {
		/** The viewer's Nextcloud timezone, from the initial state, or ''. */
		userTimezone: { from: 'userTimezone', default: '' },
	},

	props: {
		/**
		 * Persisted widget content blob.
		 *
		 * @type {{style?: string, hourFormat?: string, timezone?: string, showDate?: boolean, showSeconds?: boolean, caption?: string}}
		 */
		content: OBJECT_PROP,
	},

	data() {
		return {
			/** Ticks every second; drives all time-derived computed properties. */
			now: new Date(),
			intervalId: null,
		}
	},

	computed: {
		/**
		 * Resolved style — `digital` or `analog`.
		 *
		 * @return {string} the style key.
		 * @spec openspec/specs/clock-weather-widgets/spec.md
		 */
		style() {
			return this.content?.style === 'analog'
				? 'analog'
				: DEFAULT_CONTENT.style
		},

		/**
		 * Resolved hour format — `12h`, `24h`, or `auto` (follows locale).
		 *
		 * @return {string} the hour-format key.
		 * @spec openspec/specs/clock-weather-widgets/spec.md
		 */
		hourFormat() {
			const value = this.content?.hourFormat
			if (value === '12h' || value === '24h') {
				return value
			}
			return DEFAULT_CONTENT.hourFormat
		},

		/**
		 * Whether the resolved hour format renders 12-hour clock with AM/PM.
		 * `undefined` is deliberate — it lets `Intl` apply the locale's own
		 * convention for the `auto` setting instead of guessing one here.
		 *
		 * @spec openspec/specs/clock-weather-widgets/spec.md#req-clock-003
		 * @return {boolean|undefined}
		 */
		hour12() {
			if (this.hourFormat === '12h') {
				return true
			}
			if (this.hourFormat === '24h') {
				return false
			}
			// 'auto' — let Intl decide from the locale's own convention.
			return undefined
		},

		/**
		 * Resolved IANA timezone: the configured one, else the viewer's
		 * Nextcloud timezone, else '' for the browser/device timezone.
		 *
		 * @return {string} the IANA timezone name, or the empty string.
		 * @spec openspec/specs/clock-weather-widgets/spec.md
		 */
		timezone() {
			const configured =
				typeof this.content?.timezone === 'string'
					? this.content.timezone
					: DEFAULT_CONTENT.timezone
			if (configured !== '') {
				return configured
			}
			return typeof this.userTimezone === 'string' ? this.userTimezone : ''
		},

		/**
		 * Whether to render the locale-aware date line beneath a digital
		 * clock. Forced off for the analog face, which has no date field to
		 * persist (REQ-CLOCK-002 "Analog style configuration").
		 *
		 * @spec openspec/specs/clock-weather-widgets/spec.md#req-clock-002
		 * @return {boolean}
		 */
		showDate() {
			if (this.style === 'analog') {
				return false
			}
			return this.content?.showDate !== false
		},

		/**
		 * Whether the digital time shows seconds; on unless the content says
		 * `showSeconds: false` (LpDemoKcc draws HH:MM).
		 *
		 * @spec openspec/specs/clock-weather-widgets/spec.md#requirement-req-clock-004-a-digital-clock-can-carry-a-caption-and-hide-its-seconds
		 * @return {boolean}
		 */
		showSeconds() {
			return this.content?.showSeconds !== false
		},

		/**
		 * The caption line inside the card: the content's `caption` and the
		 * timezone it shows, joined by " · " ("Nu · Europe/Amsterdam"). ''
		 * without a caption.
		 *
		 * @spec openspec/specs/clock-weather-widgets/spec.md#requirement-req-clock-004-a-digital-clock-can-carry-a-caption-and-hide-its-seconds
		 * @return {string}
		 */
		captionText() {
			const caption =
				typeof this.content?.caption === 'string'
					? this.content.caption.trim()
					: ''
			if (caption === '') {
				return ''
			}
			return this.timezone !== '' ? `${caption} · ${this.timezone}` : caption
		},

		/**
		 * Canonical BCP-47 locale, e.g. `en-US` or `nl-NL`. Read from the
		 * Nextcloud user locale so weekday/month names follow it rather than
		 * being hardcoded English (REQ-CLOCK-003 "Locale-aware date").
		 *
		 * @spec openspec/specs/clock-weather-widgets/spec.md#req-clock-003
		 * @return {string}
		 */
		locale() {
			return readerDateLocale()
		},

		/**
		 * `Intl.DateTimeFormat` options for the time line — this is where the
		 * configured 12h/24h format and IANA timezone are actually applied.
		 *
		 * @spec openspec/specs/clock-weather-widgets/spec.md#req-clock-003
		 * @return {object}
		 */
		timeFormatOptions() {
			const options = {
				hour: '2-digit',
				minute: '2-digit',
			}
			if (this.showSeconds) {
				options.second = '2-digit'
			}
			if (this.hour12 !== undefined) {
				options.hour12 = this.hour12
			}
			if (this.timezone !== '') {
				options.timeZone = this.timezone
			}
			return options
		},

		/**
		 * Locale-aware, timezone-aware time string (REQ-CLOCK-003). An
		 * unknown IANA zone falls back to the device zone rather than
		 * throwing, so a bad config never blanks the tile.
		 *
		 * @spec openspec/specs/clock-weather-widgets/spec.md#req-clock-003
		 * @return {string}
		 */
		timeText() {
			try {
				return new Intl.DateTimeFormat(
					this.locale,
					this.timeFormatOptions,
				).format(this.now)
			} catch {
				// Invalid/unknown IANA timezone — fall back to the device zone
				// rather than crashing the widget.
				const { timeZone, ...fallbackOptions } = this.timeFormatOptions
				return new Intl.DateTimeFormat(this.locale, fallbackOptions).format(
					this.now,
				)
			}
		},

		/**
		 * `Intl.DateTimeFormat` options for the date line — long weekday and
		 * month names so the locale's own spelling is used, never a hardcoded
		 * English string.
		 *
		 * @spec openspec/specs/clock-weather-widgets/spec.md#req-clock-003
		 * @return {object}
		 */
		dateFormatOptions() {
			const options = {
				weekday: 'long',
				year: 'numeric',
				month: 'long',
				day: 'numeric',
			}
			if (this.timezone !== '') {
				options.timeZone = this.timezone
			}
			return options
		},

		/**
		 * Locale-aware date string, e.g. Dutch weekday/month names
		 * (REQ-CLOCK-003 "Locale-aware date").
		 *
		 * @spec openspec/specs/clock-weather-widgets/spec.md#req-clock-003
		 * @return {string}
		 */
		dateText() {
			try {
				return new Intl.DateTimeFormat(
					this.locale,
					this.dateFormatOptions,
				).format(this.now)
			} catch {
				const { timeZone, ...fallbackOptions } = this.dateFormatOptions
				return new Intl.DateTimeFormat(this.locale, fallbackOptions).format(
					this.now,
				)
			}
		},

		/**
		 * Textual time exposed to assistive technology — required for the
		 * analog face (which conveys time visually only) and reused as the
		 * digital wrapper's aria-label so the value is announced once, not
		 * digit-by-digit (REQ-CLOCK-003 "Analog clock is accessible").
		 *
		 * @spec openspec/specs/clock-weather-widgets/spec.md#req-clock-003
		 * @return {string}
		 */
		accessibleLabel() {
			if (this.showDate) {
				return t('launchpad', '{date}, {time}', {
					date: this.dateText,
					time: this.timeText,
				})
			}
			return this.timeText
		},

		/**
		 * Seconds hand angle in degrees (0 = 12 o'clock) — the per-second
		 * visual tick the analog face is required to show.
		 *
		 * @spec openspec/specs/clock-weather-widgets/spec.md#req-clock-003
		 * @return {number}
		 */
		secondAngle() {
			return this.now.getSeconds() * 6
		},

		/**
		 * Minutes hand angle in degrees, creeping smoothly with seconds so
		 * the face reads as a real clock rather than snapping each minute.
		 *
		 * @spec openspec/specs/clock-weather-widgets/spec.md#req-clock-003
		 * @return {number}
		 */
		minuteAngle() {
			return (this.now.getMinutes() + this.now.getSeconds() / 60) * 6
		},

		/**
		 * Hours hand angle in degrees, creeping smoothly with minutes.
		 *
		 * @spec openspec/specs/clock-weather-widgets/spec.md#req-clock-003
		 * @return {number}
		 */
		hourAngle() {
			return ((this.now.getHours() % 12) + this.now.getMinutes() / 60) * 30
		},
	},

	/**
	 * Start the once-per-second tick that drives every time-derived computed
	 * property — REQ-CLOCK-003 requires the display to update at least once
	 * per second. Client-side only; no fetch is scheduled here.
	 *
	 * @spec openspec/specs/clock-weather-widgets/spec.md#req-clock-003
	 * @return {void}
	 */
	mounted() {
		// Update at least once per second (REQ-CLOCK-003).
		this.intervalId = setInterval(() => {
			this.now = new Date()
		}, 1000)
	},

	/**
	 * Stop the REQ-CLOCK-003 per-second tick when the tile leaves the grid,
	 * so a dashboard switch does not leave an interval mutating a destroyed
	 * component's state.
	 *
	 * @spec openspec/specs/clock-weather-widgets/spec.md#req-clock-003
	 * @return {void}
	 */
	beforeUnmount() {
		if (this.intervalId) {
			clearInterval(this.intervalId)
			this.intervalId = null
		}
	},

	methods: {
		/**
		 * SVG line coordinates for one of the 12 clock-face tick marks — the
		 * hour scale a reader needs to interpret the hand positions on the
		 * analog face.
		 *
		 * @spec openspec/specs/clock-weather-widgets/spec.md#req-clock-003
		 * @param {number} tick tick index 1..12.
		 * @return {{x1: number, y1: number, x2: number, y2: number}}
		 */
		tickCoords(tick) {
			const angle = (tick % 12) * 30
			const outer = this.pointOnCircle(angle, 44)
			const inner = this.pointOnCircle(angle, 38)
			return { x1: inner.x, y1: inner.y, x2: outer.x, y2: outer.y }
		},

		/**
		 * SVG line-end coordinates for a clock hand of the given length,
		 * pointing at the given angle (degrees, 0 = 12 o'clock).
		 *
		 * @spec openspec/specs/clock-weather-widgets/spec.md#req-clock-003
		 * @param {number} angleDegrees the hand's angle in degrees.
		 * @param {number} length the hand length in SVG units.
		 * @return {{x2: number, y2: number}}
		 */
		handCoords(angleDegrees, length) {
			const point = this.pointOnCircle(angleDegrees, length)
			return { x2: point.x, y2: point.y }
		},

		/**
		 * Resolve a point at the given angle (0 = 12 o'clock, clockwise) and
		 * radius from the SVG center (50, 50).
		 *
		 * @spec exclude pure polar-to-cartesian trigonometry — the body reads neither `this.now` nor `this.content`, so it encodes no clock, timezone, format or accessibility behaviour; its only two callers (tickCoords, handCoords) carry the REQ-CLOCK-003 tag.
		 * @param {number} angleDegrees the angle in degrees.
		 * @param {number} radius the radius in SVG units.
		 * @return {{x: number, y: number}}
		 */
		pointOnCircle(angleDegrees, radius) {
			const radians = ((angleDegrees - 90) * Math.PI) / 180
			return {
				x: 50 + radius * Math.cos(radians),
				y: 50 + radius * Math.sin(radians),
			}
		},
	},
}
</script>

<style scoped>
.clock-widget {
	width: 100%;
	height: 100%;
	display: flex;
	align-items: center;
	justify-content: center;
}

.clock-widget__analog {
	width: 100%;
	height: 100%;
	max-width: 220px;
	max-height: 220px;
}

.clock-widget__face {
	width: 100%;
	height: 100%;
}

.clock-widget__rim {
	fill: var(--color-main-background, #fff);
	stroke: var(--color-border, #ccc);
	stroke-width: 2;
}

.clock-widget__tick {
	stroke: var(--color-text-maxcontrast, var(--color-main-text));
	stroke-width: 1.5;
}

.clock-widget__hand {
	stroke: var(--color-main-text);
	stroke-linecap: round;
}

.clock-widget__hand--hour {
	stroke-width: 4;
}

.clock-widget__hand--minute {
	stroke-width: 3;
}

.clock-widget__hand--second {
	stroke: var(--color-primary-element, var(--color-primary));
	stroke-width: 1.5;
}

.clock-widget__pivot {
	fill: var(--color-primary-element, var(--color-primary));
}

.clock-widget__digital {
	display: flex;
	flex-direction: column;
	align-items: center;
	justify-content: center;
	gap: 4px;
	text-align: center;
}

/* With a caption the card reads from the top left, as LpDemoKcc draws its
   clock: caption, time and date under each other. */
.clock-widget:has(.clock-widget__caption) {
	justify-content: flex-start;
	/* The card body has no top padding and 12px at the bottom; this centres
	   the block on the card, as the board does (14px padding all round). */
	box-sizing: border-box;
	padding-top: 12px;
}

.clock-widget__digital:has(.clock-widget__caption) {
	align-items: flex-start;
	gap: 2px;
	text-align: start;
}

.clock-widget__caption {
	display: flex;
	line-height: 16px;
	align-items: center;
	gap: 8px;
	font-size: 13px;
	color: var(--color-text-maxcontrast, var(--color-main-text));
}

.clock-widget__digital:has(.clock-widget__caption) .clock-widget__time {
	font-size: 32px;
	font-weight: 700;
}

.clock-widget__digital:has(.clock-widget__caption) .clock-widget__date {
	font-size: 13px;
	line-height: 1.2;
	color: var(--color-main-text);
}

.clock-widget__time {
	font-size: 2rem;
	font-weight: 600;
	font-variant-numeric: tabular-nums;
	color: var(--color-main-text);
	line-height: 1.1;
}

.clock-widget__date {
	font-size: 0.9rem;
	color: var(--color-text-maxcontrast, var(--color-main-text));
}
</style>
