<?php
/**
 * Workspace page template (REQ-SHELL-001).
 *
 * Renders the chrome wrapper `<div id="app-workspace">` and, inside it,
 * the Vue mount point `<div id="workspace-vue">` consumed by `src/main.js`.
 * The chrome wrapper gives `runtime-shell` a stable id Nextcloud's chrome
 * treats as the main content slot.
 *
 * Beside the mount point, the first-paint shell (first-paint-skeleton D1-D4,
 * D7, D8): the page header as text and one frame per widget at its grid
 * position for each breakpoint, with its title and a placeholder shaped like
 * its content, a status line and, should the scripts never take over, a
 * could-not-load line after 15 seconds. It is drawn without script and with
 * its own inline style block, so it paints before any bundle; the mounted
 * page removes it once its grid has laid out (src/utils/firstPaintHandover.js).
 * Every value goes through p().
 *
 * The mount id matches `src/main.js#el` (`#workspace-vue`) and the shell's id
 * matches firstPaintHandover.js (`#launchpad-first-paint`).
 *
 * @category Template
 * @package  OCA\LaunchPad
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-28-first-paint-skeleton/tasks.md#task-3
 *
 * SPDX-FileCopyrightText: 2024 LaunchPad Contributors
 * SPDX-License-Identifier: EUPL-1.2
 */

use OCA\LaunchPad\Controller\FirstPaintPage;
use OCA\LaunchPad\Service\FirstPaintBanner;
use OCA\LaunchPad\Service\FirstPaintGreeting;
use OCA\LaunchPad\Service\FirstPaintMeta;
use OCA\LaunchPad\Service\FirstPaintPhoneNotice;
use OCA\LaunchPad\Service\FirstPaintPlaceholder;
use OCA\LaunchPad\Service\FirstPaintTitleHeading;

// Nextcloud's template loader hands the parameters over as $_, a name we cannot choose.
$vars = $_; // phpcs:ignore Squiz.NamingConventions.ValidVariableName.NotCamelCaps
$fp   = $vars['firstPaint'] ?? null;
if (is_array($fp) === false) {
	$fp = null;
}
?>

<div id="app-workspace" class="launchpad-workspace">
<?php if (($vars['customCss'] ?? '') !== '') :
	// The global custom CSS (REQ-THM-003) paints with the shell; outside the
	// shell, so the hand-over keeps it, and with the id applyCustomCss reuses.
	// FirstPaintPage::styleText() writes any `<` as a CSS escape.
	?>
	<style id="launchpad-custom-css"><?php print_unescaped((string) $vars['customCss']); ?></style>
<?php endif; ?>
<?php if ($fp !== null) :
	// The column count of each band: wider than 1400 px the dashboard's own,
	// then 12, 8 up to 1100 px and 4 up to 768 px (narrowGridLayout.js).
	$cols  = array_map('intval', $fp['columns']);
	$bands = [$cols[0] ?? 12];
	foreach ([12, 8, 4] as $count) {
		$band = end($bands);
		if (in_array($count, $cols, true) === true) {
			$band = $count;
		}

		$bands[] = $band;
	}

	$rows = [];
	foreach ($bands as $band => $count) {
		$rows[$band] = 1;
		foreach ($fp['frames'] as $frame) {
			$at = $frame['positions'][$count] ?? null;
			if (is_array($at) === true) {
				$rows[$band] = max($rows[$band], $at['y'] + $at['h']);
			}
		}
	}

	$gridStyle = '';
	foreach ($bands as $band => $count) {
		$gridStyle .= '--c'.$band.':'.$count.';--r'.$band.':'.$rows[$band].';';
	}

	// A dashboard that fills the height (LpToday): its rows share the
	// height below the header, as CnDashboardGrid's fillRowTracks.
	$fill      = ($fp['fill'] ?? false) === true && ($fp['tracks'] ?? []) !== [];
	$gridClass = 'lp-fp__g';
	if ($fill === true) {
		$gridClass .= ' lp-fp__g--fill';
		$gridStyle .= '--fr:'.implode(' ', $fp['tracks']).';';
	}

	$header = $fp['header'];
	$kind   = FirstPaintMeta::kind(l: $l, input: $fp);
	// The chip's icon as DashboardPageHeader draws it (vue-material-design-icons, 18 px).
	$kindIcon = FirstPaintMeta::kindIcon(source: (string) ($fp['source'] ?? ''));

	$greeting = $fp['reader'] + ['content' => $header['content'], 'locale' => $l->getLocaleCode()];
	// The organisation's name, the welcome banner's kicker (OC.theme.name in welcomeBanner.js).
	$organisation = '';
	if (isset($theme) === true && is_object($theme) === true && method_exists($theme, 'getName') === true) {
		$organisation = trim((string) $theme->getName());
	}

	$rest     = FirstPaintMeta::rest(
		l: $l,
		input: [
			'permissionLevel' => (string) ($fp['permissionLevel'] ?? ''),
			'updatedAt'       => (string) ($fp['dashboard']['updatedAt'] ?? ''),
			'timezone'        => (string) ($fp['reader']['timezone'] ?? ''),
			'locale'          => $l->getLocaleCode(),
		]
	);
	$actions  = static function () use ($l): void {
		?><div class="lp-fp__a">
			<p class="lp-fp__s" role="status"><?php p($l->t('Loading widgets')); ?></p>
			<span class="lp-fp__b" aria-hidden="true"><span class="lp-fp__bi">···</span><?php p($l->t('More')); ?></span>
		</div><?php
	};
	?>
	<div id="launchpad-first-paint" class="lp-fp cn-look-board">
		<style>
#app-workspace{position:relative;flex:1 1 auto;min-width:0;min-height:calc(100vh - var(--header-height) - var(--body-container-margin))}
.lp-fp{position:absolute;inset:0;z-index:1;display:flex;flex-direction:column;overflow:hidden;
background:var(--color-main-background-blur);color:var(--color-main-text)}
.lp-fp__c{box-sizing:border-box;display:flex;flex:1 1 auto;flex-direction:column;min-height:0;
padding:12px max(20px,calc((100% - var(--lp-first-paint-column-width,100%))/2 + 20px)) 0;
container-type:inline-size;
background:var(--nldesign-component-content-surface-background-color,var(--color-background-hover))}
.lp-fp__h,.lp-fp__g{flex:none}
.lp-fp__h{display:flex;flex-direction:column;gap:14px;padding:16px 8px 8px}
.lp-fp__r{display:flex;flex-wrap:wrap;justify-content:space-between;align-items:flex-start;gap:12px 24px}
.lp-fp__t{flex:1 1 320px;min-width:0;margin:0;font-size:28px;font-weight:700;line-height:1.2}
.lp-fp__a{display:flex;flex:none;align-items:center;gap:10px;margin-inline-start:auto;white-space:nowrap}
.lp-fp__b{box-sizing:border-box;display:inline-flex;align-items:center;gap:8px;height:40px;padding:0 14px;
border:1px solid var(--cn-board-control-border,var(--color-border-dark));border-radius:var(--border-radius-element);font-size:14px;
font-weight:600}.lp-fp__bi{flex:none;width:16px;overflow:hidden;text-align:center}
.lp-fp__s{margin:0;font-size:13px;color:var(--color-text-maxcontrast)}
.lp-fp__m{display:flex;flex-wrap:wrap;align-items:center;gap:8px 12px;margin:0;font-size:15px;color:var(--color-text-maxcontrast)}
.lp-fp__mr--j{margin-inline-start:-8px}
.lp-fp__k{display:inline-flex;align-items:center;gap:6px;padding:3px 12px 3px 8px;border-radius:var(--border-radius-pill,14px);
background:var(--color-primary-element-light);color:var(--color-primary-element-light-text);font-size:14px;font-weight:600}
.lp-fp__ki{flex:none}
.lp-fp__g{position:relative;--c:var(--c0);--r:var(--r0);height:calc(var(--r)*68px)}
.lp-fp__f{position:absolute;box-sizing:border-box;padding:var(--lp-first-paint-item-margin,8px);--x:var(--x0);--w:var(--w0);--y:var(--y0);--h:var(--h0);
left:calc(var(--x)*100%/var(--c));width:calc(var(--w)*100%/var(--c));top:calc(var(--y)*68px);height:calc(var(--h)*68px)}
@media (max-width:1400px){.lp-fp__g{--c:var(--c1);--r:var(--r1)}.lp-fp__f{--x:var(--x1);--w:var(--w1);--y:var(--y1);--h:var(--h1)}}
@media (max-width:1100px){.lp-fp__g{--c:var(--c2);--r:var(--r2)}.lp-fp__f{--x:var(--x2);--w:var(--w2);--y:var(--y2);--h:var(--h2)}}
@media (max-width:768px){.lp-fp__g{--c:var(--c3);--r:var(--r3)}.lp-fp__f{--x:var(--x3);--w:var(--w3);--y:var(--y3);
--h:var(--h3)}.lp-fp__f--ph{display:none}}
@container (min-width:960px){.lp-fp__g--fill{display:grid;flex:1 1 auto;min-height:0;height:auto;
grid-template-columns:repeat(var(--c0),minmax(0,1fr));grid-template-rows:var(--fr)}
.lp-fp__g--fill>.lp-fp__f{position:relative;inset:auto;width:auto;height:auto;min-width:0;min-height:0;
grid-column:var(--fc);grid-row:var(--fw)}.lp-fp__g--fill>.lp-fp__f--fit{height:calc(var(--fh)*68px)}}
.lp-fp__d{box-sizing:border-box;display:flex;flex-direction:column;height:100%;overflow:hidden;padding:17px 18px;
border:1px solid var(--sc-work-field,var(--color-border-dark));border-radius:var(--lp-first-paint-card-radius,12px);
border-top:var(--lp-first-paint-card-accent,1px solid var(--sc-work-field,var(--color-border-dark)));background:var(--color-main-background)}
.lp-fp__ft{margin:0 0 12px;overflow:hidden;font-size:16px;font-weight:700;line-height:1.2;white-space:nowrap;text-overflow:ellipsis}
.lp-fp__f--heading .lp-fp__d{padding:0;overflow:visible;border:0;border-radius:0;background:none}
.lp-fp__f--heading .lp-fp__ft{margin:-4px 0 0;font-size:20px;line-height:25px}
.lp-fp__f--heading .lp-fp__tx{font-size:14px;line-height:18.2px}
.lp-fp__f--ground .lp-fp__d{display:flex;flex-direction:row;justify-content:space-between;gap:12px 24px;padding:8px 8px 0}
.lp-fp__f--ground h1{margin:0 0 6px;font-size:28px;font-weight:700;line-height:1.2}
.lp-fp__tx{margin:0;font-size:15px;color:var(--color-text-maxcontrast)}
.lp-fp__f--tt .lp-fp__d{flex-direction:row;align-items:center;gap:24px;padding:0}.lp-fp__tw{display:grid;flex:1;gap:4px;min-width:0;line-height:1.2}
.lp-fp__tw>*{margin:0;white-space:nowrap;overflow:hidden}
.lp-fp__tw h1{font-size:28px;font-weight:700;line-height:1.15}.lp-fp__tw p{display:flex;align-items:center;gap:10px;line-height:1.2}
.lp-fp__f--tt .lp-fp__tw .lp-fp__tx{font-size:15px;line-height:1.2}.lp-fp__tw .lp-fp__k{padding:2px 12px 2px 8px}
.lp-fp__pr{overflow:hidden;font-size:14px;line-height:1.5;color:var(--color-main-text)}.lp-fp__pr p,.lp-fp__pr ul{margin:4px 0}
.lp-fp__pr ul{padding-left:21px;list-style:disc}
<?php print_unescaped(FirstPaintPlaceholder::css()); ?>
.lp-fp__d>.cn-widget-placeholder{flex:1 1 auto;min-height:0}
.lp-fp__f--tiles .lp-fp__d,.lp-fp__f--tile .lp-fp__d{padding:0;border:0}
.lp-fp__ib{display:none;margin:4px 0 14px;padding:14px 16px 14px 68px;border-radius:var(--cn-board-card-radius,12px);font-size:14px;
line-height:19.6px;background:var(--sc-primary-deep,var(--nldesign-color-primary-hover,var(--color-primary-element)));
color:var(--color-primary-element-text)}.lp-fp__ib b{display:block;margin-bottom:2px;font-size:16px;line-height:20px}
.lp-fp__ib i{display:block;height:44px;margin-top:10px}
@media (max-width:767.98px) and (display-mode:browser){.lp-fp__ib{display:block}}
.lp-fp__x{flex:none;overflow:hidden;animation:lp-fp-x 0s 15s both}.lp-fp__a p{animation:lp-fp-x 0s 15s reverse forwards}
@keyframes lp-fp-x{from{height:0;visibility:hidden}to{height:auto;visibility:visible}}.lp-fp__d *{animation-iteration-count:8}
@media (prefers-reduced-motion:reduce){.lp-fp__x,.lp-fp__a p{animation-duration:0s}}
.lp-fp__xa{--e:var(--sc-accent-deep,var(--color-error));display:flex;flex-wrap:wrap;align-items:center;gap:12px;
margin:8px;padding:14px 18px;border:1px solid var(--color-border);border-left:4px solid var(--e);border-radius:12px;
background:var(--color-main-background)}.lp-fp__xi{fill:var(--e)}.lp-fp__xa p{flex:1 1 20em}
.lp-fp__xb{display:flex;gap:8px;padding:12px 16px;line-height:16px;border-radius:8px;
background:var(--color-primary-element);color:var(--color-primary-element-text)}
@media (max-width:640px){.lp-fp__c{padding:8px 8px 0}.lp-fp__r{align-items:center;gap:10px}
.lp-fp__t{flex:1 1 0;min-width:11ch;font-size:24px}.lp-fp__b{width:40px;padding:0;justify-content:center;font-size:0}
.lp-fp__s{position:absolute;width:1px;height:1px;overflow:hidden;clip-path:inset(50%)}.lp-fp__ib{margin-inline:8px}}
		</style>
		<?php if ($header['mode'] === 'title') :
			// Board LpMobile, only on a page with a title widget (the shared block above keeps its budget): on a phone
			// the title's frame keeps its content's height with the notices in it, and the frames under it move by
			// --tg (FirstPaintPage::TITLE_FIT_SCRIPT); its text takes TitleWidget's one-column sizes.
			?>
		<style>
.lp-fp__hn{display:none;flex-wrap:wrap;align-items:center;gap:4px 10px;margin:4px 0 14px;padding:10px 12px 10px 42px;
border:1px solid var(--color-border,#e4e6ea);border-radius:10px;background:var(--color-main-background);font-size:15px;line-height:1.5}
.lp-fp__hn i{font-style:normal;font-weight:600;line-height:34px}
@media (max-width:767.98px){.lp-fp__f--tt,.lp-fp__f--tt>.lp-fp__d{height:auto}.lp-fp__f--bt{top:calc(var(--y)*68px + var(--tg,0px))}
.lp-fp__g{height:calc(var(--r)*68px + var(--tg,0px))}.lp-fp__hn{display:flex}}
@media (max-width:640px){.lp-fp__f--tt .lp-fp__ib,.lp-fp__f--tt .lp-fp__hn{margin:16px 0 0}
.lp-fp__tw h1{font-size:24px;line-height:1.2}.lp-fp__f--tt .lp-fp__tw .lp-fp__tx{flex-wrap:wrap;font-size:14px;line-height:1.4}
.lp-fp__tw .lp-fp__tx{white-space:normal}.lp-fp__tw .lp-fp__k{flex:none;white-space:nowrap}}
		</style>
		<?php endif; ?>
		<?php if ($header['mode'] === 'title' && FirstPaintTitleHeading::applies(content: $header['content']) === true) :
			// The greeting as the title's heading, laid out as the mounted TitleWidget (only on such a page, so the
			// shared block above keeps its budget).
			?>
		<style>
.lp-fp__f--gh .lp-fp__d{gap:12px 24px;padding:var(--gs,0) var(--gi,0) var(--ge,0)}
.lp-fp__ght{display:flex;flex:1 1 auto;flex-direction:column;justify-content:center;gap:6px;min-width:0}
.lp-fp__ght>*{margin:0;min-width:0}.lp-fp__ght .lp-fp__tx{display:flex;align-items:center;gap:10px;overflow:hidden;line-height:1.2}
.lp-fp__ght .lp-fp__tl{min-width:0;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.lp-fp__ghd{font-size:15px;line-height:1.2;color:var(--color-text-maxcontrast)}
.lp-fp__ghh{overflow:hidden;font-size:var(--lp-title-greeting-size,40px);font-weight:700;line-height:1.2;color:var(--color-main-text);
white-space:nowrap;text-overflow:ellipsis}
.lp-fp__f--ghb .lp-fp__d{display:grid;grid-template-columns:minmax(0,1fr) auto;grid-template-rows:auto auto;align-content:center;
align-items:start;gap:20px 24px}.lp-fp__f--ghb.lp-fp__f--ghn .lp-fp__d{grid-template-columns:minmax(0,1fr)}
.lp-fp__f--ghb .lp-fp__ght,.lp-fp__ghf{grid-column:1;grid-row:1}.lp-fp__ghf{grid-row:2}
.lp-fp__f--ghb .lp-fp__a{grid-column:2;grid-row:1/span 2;align-self:start}
.lp-fp__f--ghn .lp-fp__a{position:absolute}.lp-fp__f--ghn .lp-fp__b{display:none}
.lp-fp__f--ghn .lp-fp__s{position:absolute;width:1px;height:1px;overflow:hidden;clip-path:inset(50%)}
		</style>
		<?php endif; ?>
		<?php if (array_filter(array_column($fp['frames'], 'announcement')) !== []) :
			// An announcement frame's card as AnnouncementCard draws it in the flat frame (REQ-FPS-012), only on such a page.
			?>
		<style>
.lp-fp__f--an .lp-fp__d{padding:16px 20px 16px 24px;box-shadow:inset 4px 0 0 var(--color-primary-element)}
.lp-fp__ah{display:flex;align-items:center;gap:8px;font-size:13px;line-height:19.5px;color:var(--color-text-maxcontrast)}
.lp-fp__ac{padding:2px 8px;border-radius:var(--border-radius,3px);background:var(--color-primary-element-light);
color:var(--color-primary-element-light-text);font-weight:600}
.lp-fp__at{margin:8px 0 4px;font-size:17px;font-weight:600;line-height:1.3}
.lp-fp__ab{display:-webkit-box;margin:0;overflow:hidden;-webkit-line-clamp:3;-webkit-box-orient:vertical;white-space:pre-line}
		</style>
		<?php endif; ?>
		<?php if (array_filter(array_column($fp['frames'], 'banner')) !== []) :
			// A welcome banner as the mounted header widget draws it (workspace.css .launchpad-widget--banner), only on
			// such a page. The heading wraps as the mounted one does, so the mounted heading is never the larger paint.
			?>
		<style>
.lp-fp__f--bn .lp-fp__d{justify-content:flex-end;gap:4px;padding:16px 24px;border:0;background:var(--color-primary-element);
color:var(--color-primary-element-text)}
.lp-fp__bk{margin:0;font-size:14px;font-weight:600;letter-spacing:.06em;text-transform:uppercase;
color:color-mix(in srgb,var(--color-primary-element-text) 85%,transparent)}
.lp-fp__bh{margin:0;font-size:30px;font-weight:700;line-height:1.2;color:var(--color-primary-element-text);overflow-wrap:anywhere}
.lp-fp__bs{margin:0;font-size:16px;color:color-mix(in srgb,var(--color-primary-element-text) 85%,transparent)}
.lp-fp__f--bnp .lp-fp__d{justify-content:center;gap:6px;padding:18px 20px;
background:var(--sc-primary-deep,var(--nldesign-color-primary-hover,var(--color-primary-element)))}
.lp-fp__f--bnp .lp-fp__bk{font-size:13px}.lp-fp__f--bnp .lp-fp__bh{font-size:24px}.lp-fp__f--bnp .lp-fp__bs{font-size:14px}
		</style>
		<?php endif; ?>
		<?php if (($fp['notices'] ?? []) !== []) :
			// The notice banners' rules, only on a page that has one (the shared block above keeps its budget).
			?>
		<style>
.lp-fp__n{display:flex;flex:none;align-items:center;gap:10px 16px;padding:12px 28px;font-size:15px;
background:var(--color-primary-element-light);color:var(--color-primary-element-light-text)}
.lp-fp__n--w{background:var(--color-primary-element-hover);color:var(--color-primary-element-text)}
.lp-fp__ni{flex:none;width:20px;height:20px}.lp-fp__na{flex:none;width:72px;height:32px}
.lp-fp__nt{display:flex;flex:1;flex-wrap:wrap;align-items:baseline;gap:4px 16px;min-width:0}
.lp-fp__nt b{font-weight:600}.lp-fp__nt span{flex:1 1 260px}
		</style>
		<?php endif; ?>
		<?php foreach (($fp['notices'] ?? []) as $notice) :
			// The notice banners NoticeBannerRegion shows above the dashboard, in
			// their place (FirstPaintNotices); their buttons are drawn as a box.
			$noticeClass = 'lp-fp__n';
			if ($notice['warning'] === true) {
				$noticeClass .= ' lp-fp__n--w';
			}
			?>
			<div class="<?php p($noticeClass); ?>">
				<span class="lp-fp__ni" aria-hidden="true"></span>
				<div class="lp-fp__nt">
					<b><?php p($notice['title']); ?></b>
					<?php if ($notice['body'] !== '') : ?>
						<span><?php p($notice['body']); ?></span>
					<?php endif; ?>
				</div>
				<span class="lp-fp__na" aria-hidden="true"></span>
			</div>
		<?php endforeach; ?>
		<div class="lp-fp__c app-content"<?php if (($fp['look'] ?? '') !== '') : ?> style="<?php p((string) $fp['look']); ?>"<?php endif; ?>>
		<?php if ($header['mode'] === 'page') : ?>
			<header class="lp-fp__h">
				<div class="lp-fp__r">
					<h1 class="lp-fp__t"><?php p($header['name']); ?></h1>
					<?php $actions(); ?>
				</div>
				<?php
				// The line holds what DashboardPageHeader prints at mount, in its
				// boxes, so taking the page over moves nothing.
				$description = trim($header['description']);
				if ($kind !== '' || $description !== '' || $rest !== '') :
					?>
				<p class="lp-fp__m">
				<?php if ($kind !== '') : ?>
					<span class="lp-fp__k"><svg class="lp-fp__ki" width="18" height="18" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path
						d="<?php p($kindIcon); ?>"/></svg><?php p($kind); ?></span>
				<?php endif; ?>
				<?php if ($description !== '') : ?>
					<span><?php p($description); ?></span>
				<?php endif; ?>
				<?php if ($rest !== '') :
					// The rights and the last change follow the description as
					// DashboardPageHeader prints them (FirstPaintMeta).
					$restClass = 'lp-fp__mr';
					$restText  = $rest;
					if ($description !== '') {
						$restClass .= ' lp-fp__mr--j';
						$restText   = ' · '.$rest;
					}
					?>
					<span class="<?php p($restClass); ?>"><?php p($restText); ?></span>
				<?php endif; ?>
				</p>
				<?php endif; ?>
			</header>
		<?php endif; ?>
		<?php if (($fp['installOffer'] ?? false) === true && $header['mode'] !== 'title') :
			// The phone's offer to install (InstallBanner, REQ-PLB-009) above the grid on a dashboard without a
			// title widget; with one it sits in the title's frame (below).
			?>
			<div class="lp-fp__ib" aria-hidden="true"><b><?php p($l->t('Put Launchpad on your home screen')); ?></b><?php
				p($l->t('Then your workplace opens with one tap, like an app'));
			?><i></i></div>
			<script nonce="<?php p((string) ($vars['cspNonce'] ?? '')); ?>"><?php print_unescaped(FirstPaintPage::INSTALL_OFFER_SCRIPT); ?></script>
		<?php endif; ?>
		<?php
		// REQ-FPS-008, board LpLoadingFailed: when the scripts have not taken over
		// after 15 s, one full-width notice under the title moves the widgets down.
		?>
		<div class="lp-fp__x" role="alert">
			<div class="lp-fp__xa">
				<svg class="lp-fp__xi" width="24" height="24" viewBox="0 0 24 24" aria-hidden="true"><path
					d="M13,13H11V7H13M13,17H11V15H13M12,2A10,10 0 0,0 2,12A10,10 0 0,0 12,22A10,10 0 0,0 22,12A10,10 0 0,0 12,2Z"/></svg>
				<p><b><?php p($l->t('The page could not load')); ?></b><br><?php
					p($l->t('Check your connection and reload the page.'));
				?></p>
				<a class="lp-fp__xb" href="<?php p((string) ($vars['reloadUrl'] ?? '')); ?>"><svg width="16" height="16" viewBox="0 0 24 24"
					fill="currentColor" aria-hidden="true"><path d="M17.65,6.35C16.2,4.9 14.21,4 12,4A8,8 0 0,0 4,12A8,8 0 0,0 12,20C15.73,20
					18.84,17.45 19.73,14H17.65C16.83,16.33 14.61,18 12,18A6,6 0 0,1 6,12A6,6 0 0,1 12,6C13.66,6 15.14,6.69
					16.22,7.78L13,11H20V4L17.65,6.35Z"/></svg><?php
					p($l->t('Reload'));
					?></a>
			</div>
		</div>
			<?php
			// Board LpMobile: on a phone the install offer and the hidden-widgets notice sit in the title's frame,
			// which keeps its content's height; the frames under it move by what it grows (TITLE_FIT_SCRIPT).
			$phoneBand   = $bands[3];
			$titleBottom = null;
			$hiddenNames = [];
			foreach ($fp['frames'] as $frame) {
				if ($header['mode'] === 'title' && $frame['id'] === $header['groundId']) {
					$at          = $frame['positions'][$phoneBand] ?? ['y' => 0, 'h' => 1];
					$titleBottom = (int) $at['y'] + (int) $at['h'];
				}

				if ($frame['phoneHidden'] === true) {
					$hiddenNames[] = (string) $frame['phoneTitle'];
				}
			}

			$hiddenSentence = FirstPaintPhoneNotice::sentence(l: $l, titles: $hiddenNames);
			?>
			<div class="<?php p($gridClass); ?>" style="<?php p($gridStyle); ?>">
			<?php foreach ($fp['frames'] as $frame) :
				$style = '';
				foreach ($bands as $band => $count) {
					$at = $frame['positions'][$count] ?? ['x' => 0, 'y' => 0, 'w' => 1, 'h' => 1];
					$style .= '--x'.$band.':'.(int) $at['x'].';--w'.$band.':'.(int) $at['w'].';--y'.$band.':'.(int) $at['y'].';--h'.$band.':'.(int) $at['h'].';';
				}

				if ($fill === true) {
					$cell   = $frame['cell'];
					$style .= '--fc:'.($cell['x'] + 1).'/span '.$cell['w'].';--fw:'.($cell['y'] + 1).'/span '.$cell['h'].';--fh:'.$cell['h'].';';
				}

				$ground  = $header['mode'] === 'greeting' && $frame['id'] === $header['groundId'];
				$title   = $header['mode'] === 'title' && $frame['id'] === $header['groundId'];
				$classes = 'lp-fp__f lp-fp__f--'.$frame['kind'];
				if ($ground === true) {
					$classes .= ' lp-fp__f--ground';
				}

				if ($title === true) {
					$classes .= ' lp-fp__f--tt';
				}

				// The greeting as the heading (content.heading 'greeting'): the frame is laid out as the mounted
				// TitleWidget's root, with the figures in a row of their own under the text (figuresBelow) and
				// without the page's controls when content.showControls is false.
				$greetingHeading = $title === true && FirstPaintTitleHeading::applies(content: $header['content']);
				$headingLayout   = FirstPaintTitleHeading::layout(content: $header['content']);
				if ($greetingHeading === true) {
					$classes .= ' lp-fp__f--gh';
					if ($headingLayout['below'] === true) {
						$classes .= ' lp-fp__f--ghb';
					}

					if ($headingLayout['controls'] === false) {
						$classes .= ' lp-fp__f--ghn';
					}

					$style .= $headingLayout['padding'];
				}

				if (($frame['tile'] ?? false) === true) {
					$classes .= ' lp-fp__f--tile';
				}

				// The announcement frame's first card as text (REQ-FPS-012).
				$announcement = $frame['announcement'] ?? null;
				if (is_array($announcement) === true) {
					$classes .= ' lp-fp__f--an';
				}

				// A welcome banner's kicker, greeting and line as text (REQ-DWB-008).
				$banner = (new FirstPaintBanner())->texts(
					l: $l,
					input: [
						'widgetId'     => $frame['widgetId'],
						'content'      => (array) ($frame['banner'] ?? []),
						'name'         => (string) ($fp['reader']['name'] ?? ''),
						'timezone'     => (string) ($fp['reader']['timezone'] ?? ''),
						'locale'       => $l->getLocaleCode(),
						'organisation' => $organisation,
					]
				);
				if ($banner !== null) {
					$classes .= ' lp-fp__f--bn';
					if ($banner['plain'] === true) {
						$classes .= ' lp-fp__f--bnp';
					}
				}

				if ($frame['phoneHidden'] === true) {
					$classes .= ' lp-fp__f--ph';
				}

				if ($title === false && $titleBottom !== null && (int) ($frame['positions'][$phoneBand]['y'] ?? 0) >= $titleBottom) {
					$classes .= ' lp-fp__f--bt';
				}

				if ($fill === true && $frame['fitRows'] === true) {
					$classes .= ' lp-fp__f--fit';
				}

				$height = (int) ($frame['positions'][$cols[0] ?? 12]['h'] ?? 2) * 60;
				// The content area at its widest: the frame's share of a 1920 px
				// grid (or the whole of a 4-column one on a phone), less the
				// frame and card padding. Squares and counters past it are clipped.
				$widest = max(
					(int) (($frame['positions'][$cols[0] ?? 12]['w'] ?? 1) * 1920 / ($cols[0] ?? 12)),
					(int) (($frame['positions'][4]['w'] ?? 4) * 768 / 4)
				) - 52;
				?>
				<div class="<?php p($classes); ?>" data-placement-id="<?php p($frame['id']); ?>" style="<?php p($style); ?>">
					<div class="lp-fp__d">
					<?php if ($title === true) :
						// REQ-TTL-001, REQ-TTL-005: the title widget as text, the
						// dashboard's name as the page's h1 and its subline.
						// The kind of dashboard is a chip before the line, as
						// TitleWidget draws it; More sits at the right (REQ-TTL-007).
						$chip    = FirstPaintMeta::titleChip(header: $header, kind: $kind);
						$subline = FirstPaintMeta::titleSubline(
							header: $header,
							lines: ['greeting' => FirstPaintGreeting::line(l: $l, input: $greeting), 'kind' => '', 'rest' => $rest]
						);
						// The line under the title: the kind chip and the subline, under either heading.
						$titleLine = static function () use ($chip, $subline, $kindIcon): void {
							if ($chip === '' && $subline === '') {
								return;
							}
							?>
							<p class="lp-fp__tx">
							<?php if ($chip !== '') : ?>
								<span class="lp-fp__k"><svg class="lp-fp__ki" width="16" height="16" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path
									d="<?php p($kindIcon); ?>"/></svg><?php p($chip); ?></span>
							<?php endif; ?>
							<?php if ($subline !== '') : ?>
								<span class="lp-fp__tl"><?php p($subline); ?></span>
							<?php endif; ?>
							</p>
							<?php
						};
						?>
						<?php if ($greetingHeading === true) :
							// REQ-FPS-001: the date line and the greeting as TitleWidget writes them; the h1 clips
							// itself as the mounted one does, so the mounted heading is the same paint (REQ-FPS-007).
							$gh      = $header['content'];
							$heading = FirstPaintGreeting::heading(
								l: $l,
								input: [
									'content'  => $gh,
									'name'     => (string) ($fp['reader']['name'] ?? ''),
									'timezone' => (string) ($fp['reader']['timezone'] ?? ''),
									'locale'   => $l->getLocaleCode(),
								]
							);
							?>
							<div class="lp-fp__ght">
								<?php if ($heading['date'] !== '') : ?>
									<p class="lp-fp__ghd"><?php p($heading['date']); ?></p>
								<?php endif; ?>
								<h1 class="lp-fp__ghh"><?php p($heading['greeting']); ?></h1>
								<?php $titleLine(); ?>
							</div>
							<?php if ($headingLayout['below'] === true) :
								// The figures' row at its height, so the heading is centred where the mounted one is.
								?>
								<div class="lp-fp__ghf" style="height:<?php p((string) $headingLayout['figureRowPx']); ?>px" aria-hidden="true"></div>
							<?php endif; ?>
							<?php $actions(); ?>
						<?php else : ?>
						<div class="lp-fp__tw">
							<h1><?php p($header['title']); ?></h1>
							<?php $titleLine(); ?>
						</div>
						<?php $actions(); ?>
						<?php endif; ?>
					<?php elseif ($ground === true) : ?>
						<div>
							<h1><?php p($header['title']); ?></h1>
							<p class="lp-fp__tx"><?php p(FirstPaintGreeting::line(l: $l, input: $greeting)); ?></p>
						</div>
						<?php $actions(); ?>
					<?php elseif ($banner !== null) : ?>
						<?php if ($banner['kicker'] !== '') : ?>
							<p class="lp-fp__bk"><?php p($banner['kicker']); ?></p>
						<?php endif; ?>
						<?php if ($banner['heading'] !== '') : ?>
							<h2 class="lp-fp__bh"><?php p($banner['heading']); ?></h2>
						<?php endif; ?>
						<?php if ($banner['line'] !== '') : ?>
							<p class="lp-fp__bs"><?php p($banner['line']); ?></p>
						<?php endif; ?>
					<?php else : ?>
						<?php if ($frame['title'] !== '') : ?>
							<p class="lp-fp__ft"><?php p($frame['title']); ?></p>
						<?php endif; ?>
						<?php if ($frame['kind'] === 'heading') : ?>
							<?php if ($frame['text'] !== '') : ?>
								<p class="lp-fp__tx"><?php p($frame['text']); ?></p>
							<?php endif; ?>
						<?php elseif (is_array($announcement) === true) :
							// As AnnouncementCard prints it in the flat frame; the date is the browser's own format, so it waits.
							?>
							<div class="lp-fp__ah">
								<?php if ($announcement['category'] !== '') : ?>
									<span class="lp-fp__ac"><?php p($announcement['category']); ?></span>
								<?php endif; ?>
							</div>
							<h4 class="lp-fp__at"><?php p($announcement['title']); ?></h4>
							<?php if ($announcement['body'] !== '') : ?>
								<p class="lp-fp__ab"><?php p($announcement['body']); ?></p>
							<?php endif; ?>
						<?php elseif (($frame['prose'] ?? '') !== '') :
							// FirstPaintShell::proseOf escaped the text before it put in its own tags.
							?>
							<div class="lp-fp__pr"><?php print_unescaped($frame['prose']); ?></div>
						<?php else : ?>
							<?php print_unescaped(FirstPaintPlaceholder::markup(shape: $frame['kind'], height: ($height - 72), width: $widest)); ?>
						<?php endif; ?>
					<?php endif; ?>
					</div>
					<?php if ($title === true && ($fp['installOffer'] ?? false) === true) :
						// The phone's offer to install (InstallBanner, REQ-PLB-009) in its place under the title: same
						// text and metrics, shown below 768 px in a browser tab; the script drops it within 30 days of
						// "Not now", as the page does.
						?>
						<div class="lp-fp__ib" aria-hidden="true"><b><?php p($l->t('Put Launchpad on your home screen')); ?></b><?php
							p($l->t('Then your workplace opens with one tap, like an app'));
						?><i></i></div>
						<script nonce="<?php p((string) ($vars['cspNonce'] ?? '')); ?>"><?php print_unescaped(FirstPaintPage::INSTALL_OFFER_SCRIPT); ?></script>
					<?php endif; ?>
					<?php if ($title === true && $hiddenSentence !== '') :
						// The hidden-widgets notice (PhoneHiddenNotice, REQ-MRA-007) under it, its "Which?" drawn as a box.
						?>
						<p class="lp-fp__hn" aria-hidden="true"><span><?php p($hiddenSentence); ?></span> <i><?php p($l->t('Which?')); ?></i></p>
					<?php endif; ?>
				</div>
			<?php endforeach; ?>
			</div>
			<?php if ($titleBottom !== null) : ?>
			<script nonce="<?php p((string) ($vars['cspNonce'] ?? '')); ?>"><?php print_unescaped(FirstPaintPage::TITLE_FIT_SCRIPT); ?></script>
			<?php endif; ?>
		</div>
	</div>
<?php endif; ?>
	<div id="workspace-vue"></div>
</div>
