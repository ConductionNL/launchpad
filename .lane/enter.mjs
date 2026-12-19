import { chromium } from '@playwright/test'
const [,, motion] = process.argv
const browser = await chromium.launch({ executablePath: '/opt/google/chrome/chrome', headless: true })
const ctx = await browser.newContext({ viewport: { width: 1440, height: 1400 }, locale: 'nl-NL', reducedMotion: motion })
const page = await ctx.newPage()
await page.goto('http://localhost:8963/login')
await page.fill('#user', 'noor'); await page.fill('#password', 'Conduction-demo-2026!')
await page.click('button[type=submit]'); await page.waitForLoadState('networkidle')
await page.goto('http://localhost:8963/index.php/apps/launchpad/', { waitUntil: 'commit' })
const seen = new Set(); const t0 = Date.now()
for (let i = 0; i < 200; i++) {
  const r = await page.evaluate(() => document.getAnimations().map(a => a.animationName + '@' + (a.effect?.target?.dataset?.placementId ?? a.effect?.target?.className?.baseVal ?? a.effect?.target?.className) + ' delay ' + a.effect.getTiming().delay))
  r.filter(x => x.startsWith('lp-motion')).forEach(x => { if (![...seen].some(s => s.startsWith(x))) seen.add(x + ' t=' + (Date.now() - t0)) }); await page.waitForTimeout(20)
}
console.log(motion, [...seen].join('\n'))
const solids = await page.evaluate(() => Array.from(document.querySelectorAll('.today-first__mesh-solid')).map(e => getComputedStyle(e).opacity + '/' + getComputedStyle(e).animationName))
console.log('solids', solids.join(' '))
await browser.close()
