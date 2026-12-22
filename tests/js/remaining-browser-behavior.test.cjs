const test = require('node:test');
const assert = require('node:assert/strict');
const { browser, jsonResponse } = require('./helpers/browser.cjs');

const backend = (t, html, options = {}) => browser(t, { html, scripts: ['sitepulse_global.js', 'backend.js'], ...options });
const memory = { success: true, memory: { formatted: '32 MB', percent: '25%', percent_class: 'normal' } };

for (const percent of ['not-a-percentage', null]) {
  test(`malformed memory percentage ${percent} keeps the usage bar and clears heat spikes`, async t => {
    const { $, clock, window } = await backend(t, '<span id="sp_js_memory">80%</span><div id="sp_js_memory_progress"></div>', {
      fetch: () => jsonResponse({ success: true, memory: { formatted: 'Unknown', percent, percent_class: 'warning' } })
    });
    window.setHeatmonitorSpike(4);
    await clock.advance(10000);
    assert.equal($('#sp_js_memory').text(), 'Unknown');
    assert.equal($('#sp_js_memory_progress')[0].style.width, '80%');
    assert.equal(window.__sitepulse_active_pulse, 'pulse-v0');
  });
}

for (const [selector, element] of [
  ['.sp_profiler', '<input class="sp_profiler" type="checkbox">'],
  ['.sp_http_load', '<input class="sp_http_load" type="checkbox">'],
  ['.sp_dark_mode', '<input class="sp_dark_mode" type="checkbox">'],
  ['.sp-collect-plugin-data', '<button class="sp-collect-plugin-data">Collect</button>']
]) {
  test(`${selector} handles a server failure containing a non-JSON error page`, async t => {
    const { $, logs, flush, navigation } = await backend(t, element, { fetch: () => new Response('Server unavailable', { status: 503 }) });
    $(selector).trigger('click');
    await flush();
    assert.equal(logs.error.length, 1);
    assert.match(logs.error[0][1].message, /503/);
    assert.equal($('.sitepulse-alert-success').length, 0);
    assert.equal(navigation.attempts, 0);
  });
}

for (const [selector, element, expected] of [
  ['.sp_profiler', '<input id="sp-profiler" class="sp_profiler" type="checkbox">', 1],
  ['.sp_http_load', '<input id="sp-http-load" class="sp_http_load" type="checkbox">', 1],
  ['#sp_reset_onboarding', '<button id="sp_reset_onboarding">Reset</button>', 1],
  ['.sp-collect-plugin-data', '<button class="sp-collect-plugin-data">Collect</button>', 1],
  ['.sp-request-ai-diagnostic-btn', '<button class="sp-request-ai-diagnostic-btn">Diagnose</button>', 1]
]) {
  test(`${selector} refreshes the dashboard after its successful action`, async t => {
    const { $, clock, navigation, network } = await backend(t, element, {
      fetch: () => jsonResponse({ success: true, report_mode: 1, data: { status: 'completed' } })
    });
    navigation.expected = expected;
    $(selector).trigger('click');
    await clock.advance(5000);
    assert.equal(navigation.attempts, expected);
    assert.equal(network.fetch.length, expected);
    assert.ok($('.sitepulse-alert-danger').length === 0);
  });
}

test('heat monitor rebuilds its SVG points, animates through rise and rest, and changes intensity', async t => {
  const points = [];
  const { window, clock } = await backend(t, '<svg id="mainSVG"><polyline id="pulseLine"></polyline></svg>', {
    prepare(window) {
      // jsdom lacks SVGPoint/SVGPointList. This adapter models only those DOM
      // storage operations; the production easing and animation run unchanged.
      window.document.getElementById('mainSVG').createSVGPoint = () => ({ x: 0, y: 0 });
      Object.defineProperty(window.document.getElementById('pulseLine'), 'points', { value: {
        get numberOfItems() { return points.length; },
        appendItem(point) { const stored = { x: point.x, y: point.y }; points.push(stored); return stored; },
        removeItem(index) { return points.splice(index, 1)[0]; }
      } });
    }
  });
  assert.equal(points.length, 400);
  assert.deepEqual(points[0], { x: 800, y: 110 });
  assert.deepEqual(points[399], { x: 2, y: 110 });
  await clock.advance(500);
  clock.frame();
  assert.ok(points[0].y < 110 && Number.isFinite(points[0].y));
  assert.equal(points[399].y, 110, 'staggered points wait for their start time');
  await clock.advance(500);
  clock.frame();
  assert.equal(points[0].y, 95);
  await clock.advance(500);
  clock.frame();
  assert.equal(points[0].y, 95, 'completed point holds position during rest');
  window.setHeatmonitorSpike(2);
  assert.equal(window.__sitepulse_active_pulse, 'pulse-v2');
  window.setHeatmonitorSpike(5);
  await clock.advance(1000);
  clock.frame();
  assert.equal(points[0].y, -30);
  window.setHeatmonitorSpike('invalid');
  assert.equal(window.__sitepulse_active_pulse, 'pulse-v0');
  window.dispatchEvent(new window.Event('sitepulse:refresh'));
  assert.equal(points.length, 400, 'refresh replaces existing points instead of duplicating them');
});

test('server rejection of a vulnerability check releases all scan controls', async t => {
  const { $, flush } = await backend(t, '<button class="sp-check-vulnerabilities-btn">Check</button><div class="sp-vulnerabilities-results"></div>', {
    fetch: () => new Response('Unavailable', { status: 503 })
  });
  $('.sp-check-vulnerabilities-btn').trigger('click');
  await flush();
  assert.match($('.sp-vulnerabilities-results').text(), /503/);
  assert.equal($('.sp-check-vulnerabilities-btn').prop('disabled'), false);
});

test('failed diagnostic polling stops and refreshes to show the failed server result', async t => {
  const { $, clock, navigation } = await backend(t, '<div class="sp-ai-diagnostic-widget" data-status="processing"></div>', {
    fetch: call => jsonResponse(call.url.endsWith('/memory_checker/check') ? memory : { success: true, data: { status: 'failed' } })
  });
  navigation.expected = 1;
  await clock.advance(60000);
  assert.equal(clock.pendingIntervals().includes(60000), false);
  assert.equal($('.sitepulse-alert-danger').length, 1);
  await clock.advance(2000);
  assert.equal(navigation.attempts, 1);
});

test('pending AI request refreshes to its in-progress result and application rejection permits retry', async t => {
  const page = await backend(t, '<button class="sp-request-ai-diagnostic-btn">Diagnose</button>', {
    fetch: () => jsonResponse({ success: true, data: { status: 'pending' } })
  });
  page.navigation.expected = 1;
  page.$('.sp-request-ai-diagnostic-btn').trigger('click');
  await page.clock.advance(2000);
  assert.equal(page.navigation.attempts, 1);
  page.setFetch(() => jsonResponse({ success: false, data: { message: 'Daily limit reached' } }));
  page.$('.sp-request-ai-diagnostic-btn').prop('disabled', false).trigger('click');
  await page.flush();
  assert.match(page.$('.sitepulse-alert-warning').text(), /Daily limit/);
  assert.equal(page.$('.sp-request-ai-diagnostic-btn').prop('disabled'), false);
});

test('requesting another diagnostic replaces an existing polling interval instead of duplicating it', async t => {
  const { $, clock, network, navigation } = await backend(t, '<div class="sp-ai-diagnostic-widget" data-status="pending"></div><button class="sp-request-ai-diagnostic-btn" data-force="true">Run again</button>', {
    fetch: call => jsonResponse(call.url.endsWith('/memory_checker/check') ? memory : { success: true, data: { status: 'pending' } })
  });
  navigation.expected = 1;
  $('.sp-request-ai-diagnostic-btn').trigger('click');
  await clock.advance(60000);
  assert.equal(clock.pendingIntervals().filter(interval => interval === 60000).length, 1);
  assert.equal(network.fetch.filter(request => request.url.endsWith('/ai_diagnostic/status')).length, 1);
});
