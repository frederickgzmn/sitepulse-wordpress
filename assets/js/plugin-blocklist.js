/**
 * SitePulse plugin blocklist: the cards of blocked plugins on the Add Plugins screen.
 *
 * On the card of a plugin the blocklist refuses, WordPress prints a disabled "Blocked" button in
 * place of Install Now, and the button carries the administrator's message. This script outlines
 * those cards and writes the message on them, also on the cards a search adds later.
 */
(function () {
    'use strict';

    function mark() {
        Array.prototype.forEach.call(document.querySelectorAll('.sitepulse-blocked-button'), function (button) {
            var card = button.closest('.plugin-card');
            if (!card || card.classList.contains('sitepulse-blocked')) {
                return;
            }

            var label = document.createElement('p');
            label.className = 'sitepulse-blocked-label';
            label.textContent = button.getAttribute('data-sitepulse-blocked');
            card.classList.add('sitepulse-blocked');
            // Below the plugin's description, which keeps clear of the icon and the buttons.
            (card.querySelector('.desc') || card).appendChild(label);
        });
    }

    mark();
    // A search puts new cards on the page without loading it again.
    new MutationObserver(mark).observe(document.body, { childList: true, subtree: true });
})();
