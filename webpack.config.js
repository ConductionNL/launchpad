/**
 * SPDX-FileCopyrightText: 2024 LaunchPad Contributors
 * SPDX-License-Identifier: EUPL-1.2
 */

const webpackConfig = require('@nextcloud/webpack-vue-config')
const fs = require('fs')
const MiniCssExtractPlugin = require('mini-css-extract-plugin')
const path = require('path')
const webpack = require('webpack')

webpackConfig.entry = {
	main: path.join(__dirname, 'src', 'main.js'),
	// The admin page in Nextcloud's settings framework (/settings/admin/launchpad, REQ-ADM-032).
	settings: path.join(__dirname, 'src', 'settings.js'),
	// Anonymous read-only public-share page (/apps/launchpad/s/{token}).
	public: path.join(__dirname, 'src', 'public.js'),
	// Login-page redirect to the public start page (sharing-public-start-page D2).
	'start-redirect': path.join(__dirname, 'src', 'startRedirect.js'),
	// Anonymous full-screen kiosk player (/apps/launchpad/kiosk/{token}).
	kiosk: path.join(__dirname, 'src', 'kiosk.js'),
	// Public embed page shown in a host site's iframe (/apps/launchpad/embed/{subjectType}/{subjectId}).
	embed: path.join(__dirname, 'src', 'embed-entry.js'),
	// The page a refused embed shows in its iframe: answers the SDK with the refusal (embedded-analytics 6.8).
	'embed-refused': path.join(__dirname, 'src', 'embed-refused.js'),
	// Personal settings: the person's own profile fields (REQ-PEX-002).
}

webpackConfig.output = {
	...webpackConfig.output,
	filename: 'launchpad-[name].js',
	chunkFilename: 'launchpad-[name].js?v=[contenthash]',
}

// @conduction/nextcloud-vue resolves from node_modules, at the version
// package.json pins. The build used to switch silently to the source of any
// ../nextcloud-vue checkout next to this app, whatever branch it was on: on
// 11 Oct 2026 that was a 2.54-era branch, so the start page lost its
// greeting and date line while package.json asked for ^2.67.0. To build
// against a local checkout on purpose, `npm i ../nextcloud-vue/` and build
// the library there (the same convention as pipelinq).
webpackConfig.resolve = {
	...(webpackConfig.resolve || {}),
	alias: {
		...(webpackConfig.resolve?.alias || {}),
		// Deduplicate shared packages so the library uses the same
		// instances as the app (prevents dual-Pinia / dual-Vue bugs).
		vue$: path.resolve(__dirname, 'node_modules/vue'),
		// pinia 4 JOINED THE ESM-ONLY CATEGORY DESCRIBED JUST BELOW. 2.1.7
		// declared `main: index.js` and `module: dist/pinia.mjs`, so a
		// directory alias resolved; 4.0.3 declares NEITHER, only an `exports`
		// map of `{".": "./dist/pinia.js"}`. The directory alias then bypasses
		// `exports`, finds no main/index, and resolves to nothing — and because
		// webpack names the ISSUER, the error reads
		//
		//     Can't resolve 'pinia' in
		//       node_modules/@conduction/nextcloud-vue/dist/esm/composables
		//
		// which looks like a broken shared library rather than a stale line
		// here. Same shape as the `@nextcloud/axios` alias that broke on 2.6.0.
		pinia$: path.resolve(__dirname, 'node_modules/pinia/dist/pinia.js'),
		// @nextcloud/vue@9 and @nextcloud/dialogs@7 (the Vue-3 lines) are
		// ESM-only: no `main`/`module`, just an `exports` map with a single
		// "import" condition. Aliasing to the package DIRECTORY (as before)
		// bypasses `exports` and looks for a main/index that does not exist,
		// so every import fails to resolve. Point at the concrete ESM entry.
		// The `$` keeps deep imports (`@nextcloud/vue/components/NcButton`)
		// going through the exports map.
		'@nextcloud/vue$': path.resolve(
			__dirname,
			'node_modules/@nextcloud/vue/dist/index.mjs',
		),
		'@nextcloud/dialogs$': path.resolve(
			__dirname,
			'node_modules/@nextcloud/dialogs/dist/index.mjs',
		),
		// The package under a name of its own, for src/utils/lazyToasts.js: the
		// toast-shim alias below answers `@nextcloud/dialogs` from src/ with the
		// shim, and webpack's resolve cache handed the shim its own module for its
		// own import (an endless toast loop that froze the page on first toast).
		'@nextcloud/dialogs-package$': path.resolve(
			__dirname,
			'node_modules/@nextcloud/dialogs/dist/index.mjs',
		),
		// `@nextcloud/axios@2.6+` is ESM-only and its `exports` map has no
		// `require` condition, so the CJS bundle of `@nextcloud/vue@8.x`
		// (which does `require('@nextcloud/axios')`) fails to resolve.
		// Alias directly to the ESM entry so webpack bypasses the exports
		// map and transforms/interops the ESM module itself.
		'@nextcloud/axios$': path.resolve(
			__dirname,
			'node_modules/@nextcloud/axios/dist/index.js',
		),
	},
	// Ensure webpack resolves dependencies from the app's node_modules first,
	// preventing Vue 3 packages from nextcloud-vue/node_modules leaking in.
	modules: [path.resolve(__dirname, 'node_modules'), 'node_modules'],
}

// @nextcloud/vue 9 declares no `sideEffects`, so webpack keeps every module
// its barrel re-exports (the emoji picker and its data, the rich-text and
// date-picker stacks) even where nothing imports them. Its modules have no
// import-time side effects other than their stylesheets, which stay included
// through the CSS rule's own default.
webpackConfig.module.rules.push({
	test: /[\\/]node_modules[\\/]@nextcloud[\\/]vue[\\/]dist[\\/].*\.m?js$/,
	sideEffects: false,
})

// A dynamic `import('@mdi/js')` (the icon pickers, the icon catalogue) uses
// every export, and webpack keeps one copy of a module, so that copy lands
// wherever a static `import { mdiX } from '@mdi/js'` puts it: the entry bundle,
// with all 7,000 icons. Dynamic imports get a module of their own instead, so
// the static imports stay tree-shaken and the full set stays in its own chunk.
webpackConfig.plugins.push(
	new webpack.NormalModuleReplacementPlugin(/^@mdi\/js$/, (resource) => {
		if (
			(resource.dependencies || []).some(
				(dependency) => dependency.type === 'import()',
			)
		) {
			resource.request = '@mdi/js/mdi.js?on-demand'
		}
	}),
)

// Stylesheets are injected by style-loader as strings in the JavaScript. With
// the production `source-map` devtool, css-loader also embeds each sheet's own
// source map in that string: nextcloud-vue's 2 MB stylesheet then weighed
// 5 MB of launchpad-main.js, which every page parses before it paints. The
// JavaScript keeps its source maps; the sheets do not need one in the bundle.
for (const rule of webpackConfig.module.rules) {
	if (!Array.isArray(rule.use)) {
		continue
	}
	rule.use = rule.use.map((loader) =>
		loader === 'css-loader'
			? { loader: 'css-loader', options: { sourceMap: false } }
			: loader,
	)
}

// Each entry's stylesheets go to css/launchpad-<entry>.css, which the page
// links (PageController::stylesFor, the settings form, the embed template),
// instead of launchpad-main inserting ~100 <style> tags while it runs: a
// linked sheet stays parsed between page loads and launchpad-main is ~0.3 MB
// lighter. A lazy chunk's stylesheet loads beside the chunk, as before.
for (const rule of webpackConfig.module.rules) {
	if (!Array.isArray(rule.use)) {
		continue
	}
	rule.use = rule.use.map((loader) =>
		loader === 'style-loader' || loader?.loader === 'style-loader'
			? MiniCssExtractPlugin.loader
			: loader,
	)
}
webpackConfig.plugins.push(
	new MiniCssExtractPlugin({
		filename: '../css/launchpad-[name].css',
		chunkFilename: 'launchpad-[name].css?v=[contenthash]',
		// The order warnings are between independent, scoped component sheets
		// (@nextcloud/vue's) that a lazy chunk shares with another one.
		ignoreOrder: true,
	}),
)

// launchpad's own toasts load `@nextcloud/dialogs` on first use
// (src/utils/lazyToasts.js): the package and its translations of every language
// stay out of the entry bundle. The shim itself, and the one file that uses the
// file picker, import the package as it is. The issuer is launchpad's own
// `src` folder by absolute path: a pattern on any `/src/` segment also matched
// every dependency of a checkout under /usr/src/ (the Nextcloud image), and
// handed @nextcloud/vue the toast shim instead of the package.
webpackConfig.module.rules.push({
	issuer: {
		and: [path.resolve(__dirname, 'src') + path.sep],
		not: [/[\\/]src[\\/]utils[\\/]lazyToasts\.js$/, /[\\/]ImageWidgetForm\.vue/],
	},
	resolve: {
		alias: {
			'@nextcloud/dialogs$': path.resolve(
				__dirname,
				'src/utils/lazyToasts.js',
			),
		},
	},
})

// Short numeric chunk ids in production: with `named` ids the runtime's chunk
// table carried every chunk's full module path (~60 KB of launchpad-main.js).
if (process.env.NODE_ENV !== 'development') {
	webpackConfig.optimization = {
		...webpackConfig.optimization,
		chunkIds: 'deterministic',
	}
}

// splitpanes' drag rule makes every element a `:has()` subject; the loader
// puts it on `html` (scripts/webpack/scope-splitpanes-drag.cjs).
webpackConfig.module.rules.push({
	test: /splitpanes[\\/]dist[\\/]splitpanes\.css$/,
	enforce: 'pre',
	use: [path.resolve(__dirname, 'scripts/webpack/scope-splitpanes-drag.cjs')],
})

// nextcloud-vue's stylesheet goes to css/nextcloud-vue.css, which the
// workspace page links (PageController::stylesFor) instead of launchpad-main
// inserting it as text: a linked sheet stays parsed between page loads. The
// file is what '@conduction/nextcloud-vue/css/index.css' @imports.
class LibraryStylesheetCopy {
	apply(compiler) {
		compiler.hooks.afterEmit.tap('LibraryStylesheetCopy', () => {
			const entry = require.resolve('@conduction/nextcloud-vue/css/index.css')
			const imported = /@import\s+['"]([^'"]+)['"]/.exec(
				fs.readFileSync(entry, 'utf8'),
			)
			const source = imported
				? path.resolve(path.dirname(entry), imported[1])
				: entry
			fs.mkdirSync(path.join(__dirname, 'css'), { recursive: true })
			fs.copyFileSync(source, path.join(__dirname, 'css', 'nextcloud-vue.css'))
		})
	}
}
webpackConfig.plugins.push(new LibraryStylesheetCopy())

module.exports = webpackConfig

// The minimizer forks one worker per CPU core less one by default, and each
// worker holds a chunk and its source map while it minifies. On a 14-core box
// that put the production build above 10 GB; a few workers finish about as
// fast, because the largest chunks dominate the minify time anyway.
for (const minimizer of webpackConfig.optimization?.minimizer || []) {
	if (minimizer && minimizer.options) {
		minimizer.options.parallel = Number(
			process.env.LAUNCHPAD_MINIFY_WORKERS || 2,
		)
	}
}
