import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import { createServer } from 'node:http';
import { createRequire } from 'node:module';
import { chromium } from 'playwright';

const docs = new URL('../docs/', import.meta.url);
const axeScript = createRequire(import.meta.url).resolve('axe-core/axe.min.js');
const types = {html: 'text/html', css: 'text/css', js: 'application/javascript', png: 'image/png', webp: 'image/webp'};
const server = createServer(async (request, response) => {
  try {
    const path = new URL(request.url, 'http://localhost').pathname;
    const file = new URL('.' + path + (path.endsWith('/') ? 'index.html' : ''), docs);
    if (!file.href.startsWith(docs.href)) throw new Error('Outside document root');
    const body = await readFile(file);
    response.writeHead(200, {'Content-Type': types[file.pathname.split('.').pop()] || 'application/octet-stream'}).end(body);
  } catch {
    response.writeHead(404).end();
  }
});
await new Promise(resolve => server.listen(0, '127.0.0.1', resolve));
const origin = 'http://127.0.0.1:' + server.address().port;
let browser;
try {
  browser = await chromium.launch();
  for (const colorScheme of ['light', 'dark']) {
    for (const width of [320, 768, 1024, 1440]) {
      const page = await browser.newPage({colorScheme, viewport: {width, height: 900}});
      const errors = [];
      page.on('pageerror', error => errors.push(error.message));
      await page.goto(origin);
      await page.keyboard.press('Tab');
      assert.equal(await page.locator(':focus').textContent(), 'Skip to content');
      await page.keyboard.press('Enter');
      assert.equal(await page.locator(':focus').getAttribute('id'), 'main');
      const mark = page.locator('.sk-global-brand img:visible');
      const expectedMark = colorScheme === 'dark' ? 'logo-white.png' : 'logo-black.png';
      assert.equal(await mark.evaluate(img => new URL(img.currentSrc).pathname), '/assets/' + expectedMark);
      assert.ok(await mark.evaluate(img => img.naturalWidth > 0));
      const primary = page.locator('.sk-top-links');
      const links = ['Solutions', 'Services', 'Academy', 'Skunkworks', 'Shop'];
      assert.deepEqual(await primary.locator(':scope > a').allTextContents(), links);
      assert.equal(await primary.getByText('Academy', {exact: true}).getAttribute('href'), 'https://www.skunkworksacademy.com/');
      if (width <= 1120) {
        const trigger = page.getByRole('button', {name: 'Open navigation'});
        await trigger.click();
        const drawer = page.getByRole('dialog', {name: 'Explore Skunkworks'});
        assert.ok(await drawer.isVisible());
        for (const name of links) assert.ok(await drawer.getByRole('link', {name, exact: true}).isVisible());
        await page.keyboard.press('Escape');
        assert.ok(!(await drawer.isVisible()));
        assert.equal(await page.locator(':focus').getAttribute('data-sk-open'), 'sk-navigation');
      } else {
        assert.ok(await primary.isVisible());
        await primary.locator('summary').click();
        assert.ok(await primary.getByRole('link', {name: 'Global presence'}).isVisible());
        await page.keyboard.press('Escape');
      }
      await page.getByRole('button', {name: 'Search Skunkworks'}).click();
      const search = page.getByRole('dialog', {name: 'Find your destination'});
      await search.getByRole('searchbox').fill('Academy Portal');
      assert.ok(await search.getByRole('link', {name: 'Academy Portal', exact: true}).isVisible());
      assert.equal(await search.locator('nav a:visible').count(), 1);
      await page.keyboard.press('Escape');
      const opposite = colorScheme === 'dark' ? 'light' : 'dark';
      await page.getByRole('button', {name: 'Switch colour theme'}).click();
      assert.equal(await page.locator('html').getAttribute('data-theme'), opposite);
      await page.reload();
      assert.equal(await page.locator('html').getAttribute('data-theme'), opposite);
      assert.equal(await mark.evaluate(img => new URL(img.currentSrc).pathname), '/assets/' + (opposite === 'dark' ? 'logo-white.png' : 'logo-black.png'));
      await page.getByRole('button', {name: 'Switch colour theme'}).click();
      for (const route of ['/', '/services/', '/services/microsoft-365-licensing-assessment/', '/enquiries/']) {
        await page.goto(origin + route);
        assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth),
          route + ' overflows at ' + width);
        // The intermediate viewport covers layout. Audit each template at both extremes.
        if (width === 768 || width === 1024) continue;
        await page.addScriptTag({path: axeScript});
        const results = await page.evaluate(() => axe.run(document, {
          runOnly: {type: 'tag', values: ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']}
        }));
        assert.deepEqual(results.violations.map(v => [v.id, v.nodes.map(n => n.target)]), [],
          route + ' ' + colorScheme + ' at ' + width);
      }
      assert.deepEqual(errors, []);
      await page.close();
    }
  }
  const page = await browser.newPage({javaScriptEnabled: false, viewport: {width: 320, height: 900}});
  await page.goto(origin);
  assert.ok(await page.getByRole('navigation', {name: 'Primary navigation'}).getByRole('link', {name: 'Academy'}).isVisible());
  assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
  await page.getByRole('link', {name: 'Microsoft 365 assessment', exact: true}).click();
  await page.getByRole('link', {name: 'Discuss this service'}).click();
  assert.equal(new URL(page.url()).pathname, '/enquiries/');
  assert.equal(await page.getByRole('link', {name: 'Contact the Skunkworks Africa team'}).getAttribute('href'), 'https://skunkworks.africa/#contact');
  assert.equal(await page.getByRole('link', {name: 'Namibia on Global Presence'}).getAttribute('href'), 'https://www.skunkworks.africa/global-presence/?market=NAM');
  console.log('Passed light and dark layouts at 320, 768, 1024 and 1440 pixels, global navigation, search, theme persistence, keyboard, axe and enquiry navigation.');
} finally {
  await browser?.close();
  server.close();
}
