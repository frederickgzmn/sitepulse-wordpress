const test = require('node:test');
const assert = require('node:assert/strict');
const { browser, jsonResponse } = require('./helpers/browser.cjs');

// Expected-correct regressions for verified production defects, now repaired.
test('a completed confirmation must not invoke its callback again on a later Escape', async t => {
  const { window, $ } = await browser(t, { scripts: ['sitepulse_global.js'] });
  const decisions = [];
  window.showConfirm('Continue?', result => decisions.push(result));
  $('.sitepulse-confirm-ok').trigger('click');
  assert.deepEqual(decisions, [true]);
  $(window.document).trigger($.Event('keyup', { key: 'Escape' }));
  assert.deepEqual(decisions, [true]);
});

