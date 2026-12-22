const test = require('node:test');
const assert = require('node:assert/strict');
const { browser, jsonResponse } = require('./helpers/browser.cjs');

function setup(t, html = '', options = {}) {
  return browser(t, { html, scripts: ['sitepulse_global.js', 'backend.js'], ...options });
}
function assertRest(call, endpoint, payload) {
  assert.equal(call.url, `https://sitepulse.test/wp-json/sitepulse/v1/${endpoint}`);
  assert.equal(call.method, 'POST');
  assert.equal(call.headers['X-WP-Nonce'], 'nonce-test');
  assert.equal(call.headers['Content-Type'], 'application/json');
  assert.deepEqual(JSON.parse(call.body), { ...payload, _wpnonce: 'nonce-test' });
}
const memoryHtml = '<span id="sp_js_memory">32 MB / 128 MB (25%)</span><div id="sp_js_memory_progress"></div>';
const memoryResponse = { success: true, memory: { formatted: '96.5 MB / 128 MB (75.4%)', percent_class: 'danger', percent: '75.4%' } };

test('the memory usage bar starts from the percentage in the server markup', async t => {
  const { $ } = await setup(t, memoryHtml);
  assert.equal($('#sp_js_memory_progress')[0].style.width, '25%');
});

test('memory polling updates the usage text, its bar and the heat intensity', async t => {
  const { $, clock, network, window, logs } = await setup(t, memoryHtml, { fetch: () => jsonResponse(memoryResponse) });
  await clock.advance(10000);
  assertRest(network.fetch[0], 'memory_checker/check', {});
  assert.equal($('#sp_js_memory').text(), '96.5 MB / 128 MB (75.4%)');
  assert.equal($('#sp_js_memory').hasClass('danger'), true);
  assert.equal($('#sp_js_memory_progress')[0].style.width, '75.4%');
  assert.equal(window.__sitepulse_active_pulse, 'pulse-v5');
  assert.equal(logs.error.length, 0);
});

for (const [percent, pulse] of [['120%', 'pulse-v5'], ['50%', 'pulse-v3'], ['10%', 'pulse-v0'], ['0%', 'pulse-v0']]) {
  test(`memory usage of ${percent} sets the bar and the pulse`, async t => {
    const { $, clock, window } = await setup(t, memoryHtml, { fetch: () => jsonResponse({ success: true, memory: { formatted: percent, percent_class: 'normal', percent } }) });
    await clock.advance(10000);
    assert.equal($('#sp_js_memory_progress')[0].style.width, percent);
    assert.equal(window.__sitepulse_active_pulse, pulse);
  });
}

test('non-JSON memory response preserves the display and the next poll can recover', async t => {
  const { $, clock, logs, network } = await setup(t, memoryHtml, {
    fetch: (_, index) => index === 0 ? new Response('<html>Unavailable</html>', { status: 503 }) : jsonResponse(memoryResponse)
  });
  await clock.advance(10000);
  assert.equal($('#sp_js_memory').text(), '32 MB / 128 MB (25%)');
  assert.equal(logs.error.length, 1);
  await clock.advance(10000);
  assert.equal(network.fetch.length, 2);
  assert.equal($('#sp_js_memory').text(), '96.5 MB / 128 MB (75.4%)');
});

test('memory API failure is logged and leaves the existing usage in place', async t => {
  const { $, clock, logs } = await setup(t, memoryHtml, { fetch: () => jsonResponse({ success: false, message: 'Memory unavailable' }, 500) });
  await clock.advance(10000);
  assert.equal($('#sp_js_memory').text(), '32 MB / 128 MB (25%)');
  assert.equal($('#sp_js_memory_progress')[0].style.width, '25%');
  assert.match(logs.error[0][1].message, /Memory unavailable/);
});

for (const [name, id, css, endpoint, field, on, off] of [
  ['profiler', 'sp-profiler', 'sp_profiler', 'sp_profiler/set_active', 'sitepulse_profiler_enabled', 'enabled', 'disabled'],
  ['HTTP tracking', 'sp-http-load', 'sp_http_load', 'wpslowhttp/set_active', 'wpslowhttp', 'enabled', 'disabled'],
  ['dark mode', 'dark-mode', 'sp_dark_mode', 'dark_mode/set_active', 'dark_mode', 'darkmode', 'lightmode']
]) {
  test(`${name} switch serializes both enabled and disabled states`, async t => {
    const { $, network, flush } = await setup(t, `<input type="checkbox" id="${id}" class="${css}">`);
    $(`#${id}`).trigger('click');
    await flush();
    assertRest(network.fetch[0], endpoint, { [field]: on });
    $(`#${id}`).trigger('click');
    await flush();
    assertRest(network.fetch[1], endpoint, { [field]: off });
  });
}

test('onboarding reset respects cancellation and restores its original markup after REST failure', async t => {
  const { $, dialogs, network, flush } = await setup(t, '<button id="sp_reset_onboarding"><strong>Reset</strong></button>', { fetch: () => jsonResponse({ message: 'Forbidden' }, 403) });
  dialogs.answer = false;
  $('#sp_reset_onboarding').trigger('click');
  assert.equal(network.fetch.length, 0);
  dialogs.answer = true;
  $('#sp_reset_onboarding').trigger('click');
  assert.equal($('#sp_reset_onboarding').prop('disabled'), true);
  await flush();
  assertRest(network.fetch[0], 'onboarding/reset', {});
  assert.equal($('#sp_reset_onboarding').prop('disabled'), false);
  assert.equal($('#sp_reset_onboarding strong').text(), 'Reset');
  assert.equal($('.sitepulse-alert-danger').length, 1);
});

for (const success of [true, false]) {
  test(`plugin data collection handles application success=${success}`, async t => {
    const { $, network, flush } = await setup(t, '<button class="sp-collect-plugin-data"><strong>Collect</strong></button>', {
      fetch: () => jsonResponse({ success, message: success ? 'Collected' : 'Collection unavailable' })
    });
    $('.sp-collect-plugin-data').trigger('click');
    assert.equal($('.sp-collect-plugin-data').prop('disabled'), true);
    await flush();
    assertRest(network.fetch[0], 'plugin_profiler/collect', {});
    assert.equal($(`.sitepulse-alert-${success ? 'success' : 'danger'}`).length, 1);
    if (!success) {
      assert.equal($('.sp-collect-plugin-data').prop('disabled'), false);
      assert.equal($('.sp-collect-plugin-data strong').text(), 'Collect');
    }
  });
}

const vulnerabilitiesHtml = '<button class="sp-check-vulnerabilities-btn">Check</button><button class="sp-check-vulnerabilities-btn">Check</button><div class="sp-vulnerabilities-results"></div>';
test('a finished scan shows its message as text, restores every scan button and leaves the findings to the reloaded page', async t => {
  const { $, network, flush } = await setup(t, vulnerabilitiesHtml, {
    fetch: () => jsonResponse({ success: true, data: { vuln_wait: false, timestamp: '2026-10-04 12:00', message: 'Found 1 in <img src=x onerror=alert(1)>', vulnerabilities: [{ name: '<img src=x onerror=alert(1)>', version: '<b>1.0</b>' }] } })
  });
  $('.sp-check-vulnerabilities-btn').first().trigger('click');
  assert.equal($('.sp-check-vulnerabilities-btn:disabled').length, 2);
  await flush();
  assertRest(network.fetch[0], 'vulnerability/check', {});
  assert.equal($('.sp-vulnerabilities-results img, .sp-vulnerabilities-results b, .sitepulse-alert img').length, 0);
  assert.equal($('.sp-vulnerabilities-results .alert-success').text(), 'Found 1 in <img src=x onerror=alert(1)>');
  assert.equal($('.sp-check-vulnerabilities-btn:disabled').length, 0);
});

for (const [label, response, css] of [
  ['clean scan', { success: true, data: { vuln_wait: false, timestamp: '2026-10-04', vulnerabilities: [], message: 'Complete' } }, 'alert-success'],
  ['rate limit', { success: true, data: { vuln_wait: true, message: 'Try later' } }, 'alert-warning'],
  ['application failure', { success: false, data: { message: 'Scan unavailable' } }, 'alert-warning']
]) {
  test(`vulnerability ${label} renders the appropriate result state`, async t => {
    const { $, flush } = await setup(t, vulnerabilitiesHtml, { fetch: () => jsonResponse(response) });
    $('.sp-check-vulnerabilities-btn').first().trigger('click');
    await flush();
    assert.equal($(`.sp-vulnerabilities-results .${css}`).length, 1);
    assert.equal($('.sp-check-vulnerabilities-btn:disabled').length, 0);
  });
}

test('network failure during a vulnerability scan renders an error and restores scan controls', async t => {
  const { $, flush } = await setup(t, vulnerabilitiesHtml, { fetch: () => { throw new Error('Offline'); } });
  $('.sp-check-vulnerabilities-btn').first().trigger('click');
  await flush();
  assert.match($('.sp-vulnerabilities-results .alert-danger').text(), /Offline/);
  assert.equal($('.sp-check-vulnerabilities-btn:disabled').length, 0);
});

for (const [status, css, polling] of [['completed', 'success', false], ['pending', 'info', true], ['processing', 'info', true], ['failed', 'danger', false]]) {
  test(`AI diagnostic ${status} state updates feedback and polling`, async t => {
    const { $, network, flush, clock } = await setup(t, '<button class="sp-request-ai-diagnostic-btn" data-force="true"><strong>Diagnose</strong></button>', {
      fetch: () => jsonResponse({ success: true, data: { status, message: 'Analysis result' } })
    });
    $('.sp-request-ai-diagnostic-btn').trigger('click');
    await flush();
    assertRest(network.fetch[0], 'ai_diagnostic/request', { force_new: true });
    assert.equal($(`.sitepulse-alert-${css}`).length, 1);
    assert.equal(clock.pendingIntervals().includes(60000), polling);
    if (status === 'failed') {
      assert.equal($('.sp-request-ai-diagnostic-btn').prop('disabled'), false);
      assert.equal($('.sp-request-ai-diagnostic-btn strong').text(), 'Diagnose');
    }
  });
}

test('AI diagnostic request failure restores the button and default force_new is false', async t => {
  const { $, network, flush } = await setup(t, '<button class="sp-request-ai-diagnostic-btn">Diagnose</button>', { fetch: () => jsonResponse({ message: 'Token expired' }, 403) });
  $('.sp-request-ai-diagnostic-btn').trigger('click');
  await flush();
  assertRest(network.fetch[0], 'ai_diagnostic/request', { force_new: false });
  assert.equal($('.sp-request-ai-diagnostic-btn').prop('disabled'), false);
  assert.match($('.sitepulse-alert-danger').text(), /Token expired/);
});

test('pending diagnostic retries a failed status check and stops polling when completed', async t => {
  let statusChecks = 0;
  const { $, network, clock } = await setup(t, '<div class="sp-ai-diagnostic-widget" data-status="pending"></div>', {
    fetch: call => {
      if (call.url.endsWith('/memory_checker/check')) return jsonResponse(memoryResponse);
      statusChecks++;
      if (statusChecks === 1) return jsonResponse({ message: 'Temporary outage' }, 503);
      return jsonResponse({ success: true, data: { status: 'completed' } });
    }
  });
  await clock.advance(60000);
  assert.equal(statusChecks, 1);
  assert.equal(clock.pendingIntervals().includes(60000), true);
  await clock.advance(60000);
  assert.equal(statusChecks, 2);
  assert.equal(clock.pendingIntervals().includes(60000), false);
  assert.equal($('.sitepulse-alert-success').length, 1);
  assertRest(network.fetch.find(call => call.url.endsWith('/ai_diagnostic/status')), 'ai_diagnostic/status', {});
});

test('a queued vulnerability scan says when to check again, as text', async t => {
  const { $, flush } = await setup(t, vulnerabilitiesHtml, {
    fetch: () => jsonResponse({ success: true, data: { vuln_wait: true, message: 'Queued <b>for 30 minutes</b>' } })
  });
  $('.sp-check-vulnerabilities-btn').first().trigger('click');
  await flush();
  assert.equal($('.sp-vulnerabilities-results b, .sitepulse-alert b').length, 0);
  assert.match($('.sp-vulnerabilities-results .alert-warning').text(), /Queued <b>for 30 minutes<\/b>/);
  assert.match($('.sitepulse-alert-info').text(), /Queued <b>for 30 minutes<\/b>/);
});

for (const [label, data, css] of [
  ['queued', { vuln_wait: true, message: 'Your site is in the queue' }, 'info'],
  ['completed', { vuln_wait: false, message: 'No known vulnerabilities found.', vulnerabilities: [], timestamp: 'Oct 4' }, 'success']
]) {
  test(`the dashboard says a scan is ${label} and reloads to show it`, async t => {
    const { $, flush, clock, navigation } = await setup(t, '<button class="sp-check-vulnerabilities-btn">Scan</button><div class="sp-vulnerabilities-results"></div>', {
      fetch: () => jsonResponse({ success: true, data })
    });
    $('.sp-check-vulnerabilities-btn').trigger('click');
    await flush();
    assert.equal($(`.sitepulse-alert-${css}`).text(), data.message);
    assert.equal($('.sp-vulnerabilities-results').text(), data.message);
    navigation.expected = 1;
    await clock.advance(2000);
    assert.equal(navigation.attempts, 1);
  });
}

test('a refused vulnerability scan shows the reason as text', async t => {
  const { $, flush } = await setup(t, vulnerabilitiesHtml, { fetch: () => jsonResponse({ success: false, data: { message: 'Limit <i>reached</i>' } }) });
  $('.sp-check-vulnerabilities-btn').first().trigger('click');
  await flush();
  assert.equal($('.sp-vulnerabilities-results i, .sitepulse-alert i').length, 0);
  assert.match($('.sp-vulnerabilities-results .alert-warning').text(), /Scan failed: Limit <i>reached<\/i>/);
  assert.match($('.sitepulse-alert-warning').text(), /Limit <i>reached<\/i>/);
});

for (const code of ['rest_cookie_invalid_nonce', 'invalid_nonce']) {
  test(`an expired session (${code}) asks to reload the page`, async t => {
    const { $, flush } = await setup(t, vulnerabilitiesHtml, { fetch: () => jsonResponse({ code, message: 'Cookie check failed' }, 403) });
    $('.sp-check-vulnerabilities-btn').first().trigger('click');
    await flush();
    assert.equal($('.sp-vulnerabilities-results .alert-danger').text(), 'Error: Your session has expired. Reload the page and try again.');
  });
}

test('a failed AI request shows its reason, keeps the button usable and reloads to offer a retry', async t => {
  const { $, flush, clock, navigation } = await setup(t, '<button class="sp-request-ai-diagnostic-btn">Diagnose</button>', {
    fetch: () => jsonResponse({ success: false, data: { status: 'failed', message: 'The AI diagnosis failed: <b>quota</b>' } })
  });
  $('.sp-request-ai-diagnostic-btn').trigger('click');
  await flush();
  assert.equal($('.sitepulse-alert-danger').text(), 'The AI diagnosis failed: <b>quota</b>');
  assert.equal($('.sp-request-ai-diagnostic-btn').prop('disabled'), false);
  assert.equal(clock.pendingIntervals().includes(60000), false);
  navigation.expected = 1;
  await clock.advance(3000);
  assert.equal(navigation.attempts, 1);
});

test('a refused AI request explains why as text and restores the button', async t => {
  const { $, flush } = await setup(t, '<button class="sp-request-ai-diagnostic-btn">Diagnose</button>', {
    fetch: () => jsonResponse({ success: false, data: { status: null, message: 'This site is not registered with SitePulse yet: <i>refused</i>' } })
  });
  $('.sp-request-ai-diagnostic-btn').trigger('click');
  await flush();
  assert.equal($('.sitepulse-alert-warning').text(), 'This site is not registered with SitePulse yet: <i>refused</i>');
  assert.equal($('.sp-request-ai-diagnostic-btn').prop('disabled'), false);
});

for (const [status, answer, css, text] of [
  ['failed', { success: false, data: { status: 'failed', message: 'The AI diagnosis failed: quota exceeded' } }, 'danger', 'The AI diagnosis failed: quota exceeded'],
  ['failed without a reason', { success: false, data: { status: 'failed' } }, 'danger', 'AI Diagnostic failed. Please try again.'],
  ['none', { success: true, data: { status: 'none' } }, 'info', 'No AI diagnostic is in progress any more. You can request a new one.']
]) {
  test(`polling stops and reloads when the diagnostic is ${status}`, async t => {
    const { $, clock, navigation } = await setup(t, '<div class="sp-ai-diagnostic-widget" data-status="pending"></div>', {
      fetch: call => call.url.endsWith('/memory_checker/check') ? jsonResponse(memoryResponse) : jsonResponse(answer)
    });
    await clock.advance(60000);
    assert.equal(clock.pendingIntervals().includes(60000), false);
    assert.equal($(`.sitepulse-alert-${css}`).text(), text);
    navigation.expected = 1;
    await clock.advance(2000);
    assert.equal(navigation.attempts, 1);
  });
}

const autoloadHtml = `
  <button class="sp-section-toggle" data-section="sp-autoload-section">Autoload</button>
  <button class="sp-section-toggle" data-section="sp-slow-queries-section">Queries</button>
  <section id="sp-slow-queries-section"></section><section id="sp-autoload-section" style="display:none">
  <button id="sp-autoload-refresh">Refresh</button><div id="sp-autoload-loading" class="d-none"></div>
  <div id="sp-autoload-error" class="d-none"><div class="alert"></div></div>
  <div id="sp-autoload-results" class="d-none"><div id="sp-autoload-summary"></div><div id="sp-autoload-list"></div></div></section>`;
const autoloadResponse = { success: true, count: 2, total_autoload_size_formatted: '122 KB', data: [
  { option_id: 7, option_name: 'cache_<img src=x>', autoload: 'on', data_size: '120000', data_size_formatted: '117 KB' },
  { option_id: 8, option_name: 'normal_option', autoload: 'on', data_size: '5120', data_size_formatted: '5 KB' }
] };
async function loadOptions(t, fetch) {
  const page = await setup(t, autoloadHtml, { fetch: fetch || (() => jsonResponse(autoloadResponse)) });
  page.$('.sp-section-toggle[data-section="sp-autoload-section"]').trigger('click');
  await page.flush();
  return page;
}

test('autoload section loads lazily, escapes option names, caches results, and supports refresh', async t => {
  const page = await setup(t, autoloadHtml, { fetch: () => jsonResponse(autoloadResponse) });
  const { $, network, flush } = page;
  assert.equal(network.fetch.length, 0);
  $('.sp-section-toggle[data-section="sp-autoload-section"]').trigger('click');
  assert.equal($('#sp-autoload-loading').hasClass('d-none'), false);
  await flush();
  assertRest(network.fetch[0], 'autoload_options', {});
  assert.equal($('#sp-autoload-list .sp-detail-item').length, 2);
  assert.equal($('#sp-autoload-list img').length, 0);
  assert.equal($('#autoload-toggle-7').data('option-name'), 'cache_<img src=x>');
  assert.equal($('#autoload-toggle-7').prop('checked'), true);
  assert.equal($('#sp-autoload-summary').text(), '2 options · Total autoload size: 122 KB');
  $('.sp-section-toggle[data-section="sp-slow-queries-section"]').trigger('click');
  $('.sp-section-toggle[data-section="sp-autoload-section"]').trigger('click');
  assert.equal(network.fetch.length, 1);
  $('#sp-autoload-refresh').trigger('click');
  await flush();
  assert.equal(network.fetch.length, 2);
});

test('autoload fetch failure displays a text-only error and permits another load', async t => {
  const page = await loadOptions(t, () => jsonResponse({ message: '<img src=x> Offline' }, 503));
  const { $, flush } = page;
  assert.equal($('#sp-autoload-error').hasClass('d-none'), false);
  assert.match($('#sp-autoload-error .alert').text(), /<img src=x> Offline/);
  assert.equal($('#sp-autoload-error img').length, 0);
  page.setFetch(() => jsonResponse(autoloadResponse));
  $('.sp-section-toggle[data-section="sp-autoload-section"]').trigger('click');
  await flush();
  assert.equal($('#sp-autoload-error').hasClass('d-none'), true);
  assert.equal($('#sp-autoload-list .sp-detail-item').length, 2);
});

test('empty autoload results replace loading state with an empty-state message', async t => {
  const { $ } = await loadOptions(t, () => jsonResponse({ success: true, count: 0, data: [], total_autoload_size_formatted: '0 B' }));
  assert.equal($('#sp-autoload-loading').hasClass('d-none'), true);
  assert.equal($('#sp-autoload-results').hasClass('d-none'), false);
  assert.equal($('.sp-autoload-toggle').length, 0);
  assert.match($('#sp-autoload-list').text(), /No autoloaded options/);
});

test('disabling autoload sends its option id then removes that option and reduces the count', async t => {
  const page = await loadOptions(t);
  const { $, network, flush, clock } = page;
  page.setFetch(() => jsonResponse({ success: true, message: 'Updated' }));
  $('#autoload-toggle-7').prop('checked', false).trigger('change');
  assert.equal($('#autoload-toggle-7').prop('disabled'), true);
  await flush();
  assertRest(network.fetch[1], 'autoload_options/update', { option_id: 7, autoload: 'off' });
  assert.equal($('#autoload-toggle-7').siblings('label').text(), 'off');
  await clock.advance(500);
  assert.equal($('#autoload-toggle-7').length, 0);
  assert.equal($('#autoload-toggle-8').length, 1);
  assert.match($('#sp-autoload-summary').text(), /^1 options/);
});

for (const status of [200, 403]) {
  test(`autoload update failure with HTTP ${status} restores checked state and interactivity`, async t => {
    const page = await loadOptions(t);
    const { $, flush } = page;
    page.setFetch(() => jsonResponse({ success: false, message: 'Cannot update' }, status));
    $('#autoload-toggle-7').prop('checked', false).trigger('change');
    await flush();
    assert.equal($('#autoload-toggle-7').prop('checked'), true);
    assert.equal($('#autoload-toggle-7').prop('disabled'), false);
    assert.equal($('#autoload-toggle-7').closest('.sp-detail-item').css('opacity'), '1');
    assert.match($('.sitepulse-alert-danger').text(), /Cannot update/);
  });
}

for (const [name, css, endpoint, field, onMessage, offMessage] of [
  ['Performance Monitor', 'sp_profiler', 'sp_profiler/set_active', 'sitepulse_profiler_enabled', 'Performance Monitor is enabled', 'Performance Monitor is disabled'],
  ['External Requests', 'sp_http_load', 'wpslowhttp/set_active', 'wpslowhttp', 'External Requests tracking is enabled', 'External Requests tracking is disabled']
]) {
  test(`${name} switch reports the state of the switch that was clicked`, async t => {
    const { $, network, flush, navigation, clock } = await setup(t, `<input type="checkbox" id="sp-easy-switch" class="${css}">`);
    navigation.expected = css === 'sp_http_load' ? 2 : 0;
    $('#sp-easy-switch').trigger('click');
    await flush();
    assertRest(network.fetch[0], endpoint, { [field]: 'enabled' });
    assert.match($('.sitepulse-alert-success').text(), new RegExp(onMessage));
    $('#sp-easy-switch').trigger('click');
    await flush();
    assertRest(network.fetch[1], endpoint, { [field]: 'disabled' });
    assert.match($('.sitepulse-alert-warning').text(), new RegExp(offMessage));
    await clock.advance(2000);
  });

  test(`${name} switch flips back and explains when saving fails`, async t => {
    const { $, flush } = await setup(t, `<input type="checkbox" id="sp-easy-switch" class="${css}" checked>`, { fetch: () => jsonResponse({ message: 'Forbidden' }, 403) });
    $('#sp-easy-switch').trigger('click');
    assert.equal($('#sp-easy-switch').prop('checked'), false);
    await flush();
    assert.equal($('#sp-easy-switch').prop('checked'), true);
    assert.match($('.sitepulse-alert-danger').text(), /Could not change/);
  });
}

test('nothing of the retired Advanced view is handled any more', async t => {
  // Its switches, buttons and settings controls are plain markup now: no request, no dialog, no change.
  const { $, network, dialogs, flush, clock } = await setup(t, `
    <button id="sp-toggle-view" data-view="basic"><span class="sp-view-label"></span></button><div id="sp-basic-view"></div><div id="sp-developer-view"></div>
    <button class="sp-new-experience-cta" data-ajax-url="https://sitepulse.test/wp-admin/admin-ajax.php" data-nonce="n">Simple view</button>
    <button class="sp_profiler_clear_events sp_curl_api_clear_events sp_curl_and_profiler_clear_events fix_enable_savequeries" id="sp_run_onboarding">Old</button>
    <input type="checkbox" id="sitepulse_cron_disabled"><input type="checkbox" id="sitepulse_email_blocking_enabled"><div id="email_blocking_mode_row"></div>
    <div class="sp-widget-header" data-bs-target="#c"><span class="sp-toggle-btn"><i class="dashicons"></i></span></div><div id="c" class="collapse"></div>
    <div class="sp-pagespeed-metric" data-score="75"></div>`);
  $('#sp-toggle-view, .sp-new-experience-cta, #sp_run_onboarding, .sp-widget-header').trigger('click');
  $('#sitepulse_cron_disabled, #sitepulse_email_blocking_enabled').prop('checked', true).trigger('change');
  await flush();
  await clock.advance(200);
  assert.equal(network.fetch.length, 0);
  assert.deepEqual(dialogs.confirmations, []);
  assert.equal($('.sitepulse-alert').length, 0);
  assert.equal($('#sp-developer-view').attr('style'), undefined);
  assert.notEqual($('#email_blocking_mode_row').css('display'), 'none');
  assert.equal($('.sp-widget-header .dashicons').attr('style'), undefined);
  assert.equal($('.sp-pagespeed-metric')[0].style.getPropertyValue('--progress-angle'), '');
});
