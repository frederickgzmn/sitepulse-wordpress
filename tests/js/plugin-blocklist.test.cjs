const test = require('node:test');
const assert = require('node:assert/strict');
const { browser, flush } = require('./helpers/browser.cjs');

// The "Blocked" button as Sitepulse_Plugin_Blocklist::mark_card() prints it in place of Install Now.
const blockedButton = message => `<button type="button" class="button button-disabled sitepulse-blocked-button" disabled="disabled" data-sitepulse-blocked="${message}" title="${message}">Blocked</button>`;
const installButton = slug => `<a class="install-now button" data-slug="${slug}" href="update.php?action=install-plugin&amp;plugin=${slug}">Install Now</a>`;

// A plugin card as the Add Plugins screen prints it.
const card = (slug, button, { description = true } = {}) => `
  <div class="plugin-card plugin-card-${slug}">
    <div class="plugin-card-top">
      <div class="name column-name"><h3><a href="#">${slug}</a></h3></div>
      <div class="action-links"><ul class="plugin-action-buttons"><li>${button}</li><li><a href="#" class="open-plugin-details-modal">More Details</a></li></ul></div>
      ${description ? '<div class="desc column-description"><p>What the plugin does.</p><p class="authors">By someone</p></div>' : ''}
    </div>
    <div class="plugin-card-bottom"></div>
  </div>`;

const addPlugins = (t, html) => browser(t, { html: `<form id="plugin-filter"><div id="the-list">${html}</div></form>`, scripts: ['plugin-blocklist.js'] });

test('a blocked plugin\'s card is outlined and shows the administrator\'s message as text', async t => {
  const { $ } = await addPlugins(t, card('wp-file-manager', blockedButton('&lt;img src=x&gt; Ask the IT office')) + card('akismet', installButton('akismet')));

  const blocked = $('.plugin-card-wp-file-manager');
  assert.equal(blocked.hasClass('sitepulse-blocked'), true);
  assert.equal(blocked.find('.sitepulse-blocked-label').length, 1);
  assert.equal(blocked.find('.sitepulse-blocked-label').text(), '<img src=x> Ask the IT office');
  assert.equal(blocked.find('img').length, 0, 'The message is text, never markup.');
  assert.equal(blocked.find('.desc > :last-child').hasClass('sitepulse-blocked-label'), true, 'Below the description.');
  assert.equal(blocked.find('.open-plugin-details-modal').length, 1);

  const allowed = $('.plugin-card-akismet');
  assert.equal(allowed.hasClass('sitepulse-blocked'), false);
  assert.equal(allowed.find('.sitepulse-blocked-label').length, 0);
  assert.equal(allowed.find('.install-now').length, 1);
});

test('the cards a search adds later are marked, each once', async t => {
  const { $ } = await addPlugins(t, card('akismet', installButton('akismet')));
  assert.equal($('.sitepulse-blocked').length, 0);

  // WordPress empties the list and puts the search results in its place.
  $('#the-list').empty().append(card('file-away', blockedButton('Blocked here')) + card('hello-dolly', installButton('hello-dolly')));
  await flush();
  assert.equal($('.plugin-card-file-away').hasClass('sitepulse-blocked'), true);
  assert.equal($('.plugin-card-file-away .sitepulse-blocked-label').text(), 'Blocked here');
  assert.equal($('.plugin-card-hello-dolly').hasClass('sitepulse-blocked'), false);

  // Anything else that changes on the page leaves a marked card as it is.
  $('#the-list').append(card('seo-tool', blockedButton('Blocked here')));
  $('body').append('<div class="notice">Unrelated</div>');
  await flush();
  assert.equal($('.sitepulse-blocked').length, 2);
  assert.equal($('.sitepulse-blocked-label').length, 2);
  assert.equal($('.plugin-card-file-away .sitepulse-blocked-label').length, 1);
});

test('a card without a description carries the message itself, and a button outside a card is left alone', async t => {
  const { $ } = await addPlugins(t, card('backup-now', blockedButton('Not on this site'), { description: false }) + `<div id="elsewhere">${blockedButton('Not on this site')}</div>`);

  assert.equal($('.plugin-card-backup-now').hasClass('sitepulse-blocked'), true);
  assert.equal($('.plugin-card-backup-now > .sitepulse-blocked-label').text(), 'Not on this site');
  assert.equal($('.sitepulse-blocked-label').length, 1);
  assert.equal($('#elsewhere').children().length, 1);
});

test('a page without blocked plugins is left as it is', async t => {
  const { $ } = await addPlugins(t, card('akismet', installButton('akismet')));

  $('#the-list').append(card('hello-dolly', installButton('hello-dolly')));
  await flush();
  assert.equal($('.sitepulse-blocked, .sitepulse-blocked-label').length, 0);
  assert.equal($('.install-now').length, 2);
});
