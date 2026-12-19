import { chromium } from '@playwright/test'
const [,, motion, out] = process.argv
const browser = await chromium.launch({ executablePath: '/opt/google/chrome/chrome', headless: true })
const ctx = await browser.newContext({ viewport: { width: 1440, height: 1400 }, locale: 'nl-NL', reducedMotion: motion })
const page = await ctx.newPage()
await page.goto('http://localhost:8963/login')
await page.fill('#user', 'noor'); await page.fill('#password', 'Conduction-demo-2026!')
await page.click('button[type=submit]')
await page.waitForLoadState('networkidle')
await page.goto('http://localhost:8963/index.php/apps/launchpad/')
await page.waitForSelector('[data-testid="today-first-mesh"]', { timeout: 30000 })
const early = await page.evaluate(() => Array.from(document.querySelectorAll('.launchpad-grid-item')).map(e => getComputedStyle(e).opacity.slice(0, 4)).join(' '))
await page.waitForTimeout(5000)
const read = () => page.evaluate(() => ({
  solids: Array.from(document.querySelectorAll('.today-first__mesh-solid')).map(e => getComputedStyle(e).opacity.slice(0, 4) + '/' + getComputedStyle(e).animationName),
  anims: document.getAnimations().length,
  steps: Array.from(document.querySelectorAll('.launchpad-grid-item')).map(e => (e.getAttribute('style') || '').replace(/\s/g, '')).join(' | '),
  motionClass: document.querySelectorAll('.launchpad-grid-item--motion').length,
  gridAnim: getComputedStyle(document.querySelector('.launchpad-grid-item--motion')).animationName,
}))
const a = await read(); await page.waitForTimeout(2200); const b = await read()
const ids = await page.evaluate(() => Array.from(document.querySelectorAll('.launchpad-widget')).map(e => e.dataset.widgetId + ':' + (e.querySelector('.cn-widget-wrapper')?.className || '').replace(/\s+/g, '.')).join('\n'))
console.log(ids)
const card = page.locator('.launchpad-widget[data-widget-id="people"] > .cn-widget-wrapper').first()
const cardBefore = await card.evaluate(e => getComputedStyle(e).borderColor)
await card.hover(); await page.waitForTimeout(400)
const cardHover = await card.evaluate(e => ({ t: getComputedStyle(e).transform, b: getComputedStyle(e).borderColor }))
console.log('card', cardBefore, JSON.stringify(cardHover))
await page.mouse.move(0, 0); await page.waitForTimeout(300)
// stand-in figure: the calendar card marked as a stat, to read the figure rule
await page.evaluate(() => { document.querySelector('.launchpad-widget[data-widget-id="calendar"]').dataset.widgetId = 'stat' })
const stat = page.locator('.launchpad-widget[data-widget-id="stat"] > .cn-widget-wrapper').first()
const before = await stat.evaluate(e => getComputedStyle(e).borderColor)
await stat.hover(); await page.waitForTimeout(400)
const hover = await stat.evaluate(e => ({ t: getComputedStyle(e).transform, b: getComputedStyle(e).borderColor, tr: getComputedStyle(e).transitionDuration }))
console.log(JSON.stringify({ motion, early, a, b2: b.solids, before, hover }, null, 1))
await page.mouse.move(0, 0); await page.waitForTimeout(300)
await page.screenshot({ path: out, fullPage: true })
await browser.close()
