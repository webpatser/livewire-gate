/*
 * livewire-gate focus script.
 *
 * Rendered once on a page the gate revealed with a plain page load
 * ("reload"): focuses the first form field after the gate marker, unless
 * something else already has focus. Vanilla JS, no Alpine.
 */
(function () {
    'use strict';

    function focusRevealed() {
        var marker = document.querySelector('template[data-gate-content]');

        if (!marker || (document.activeElement && document.activeElement !== document.body)) {
            return;
        }

        var follows = function (element) {
            return (marker.compareDocumentPosition(element) & Node.DOCUMENT_POSITION_FOLLOWING) !== 0
                && element.getClientRects().length > 0;
        };

        var selectors = [
            'input:not([type="hidden"]):not([disabled]), select:not([disabled]), textarea:not([disabled])',
            'button:not([disabled]), a[href], [tabindex]:not([tabindex="-1"]), [contenteditable="true"]',
        ];

        for (var i = 0; i < selectors.length; i++) {
            var candidates = document.querySelectorAll(selectors[i]);

            for (var j = 0; j < candidates.length; j++) {
                if (follows(candidates[j])) {
                    candidates[j].focus();

                    return;
                }
            }
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', focusRevealed, { once: true });
    } else {
        focusRevealed();
    }
})();
