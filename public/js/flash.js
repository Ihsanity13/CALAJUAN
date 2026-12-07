/* FLASH MESSAGES: "Review posted", "Saved"... (the green box at the top of a page,
   <x-alert dismissible>). The × closes it; on its own it fades out after a while,
   but waits while the pointer or the keyboard focus is on it. */
(function () {
    'use strict';

    var SHOW_FOR = 7000;
    var reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    document.querySelectorAll('[data-flash]').forEach(function (box) {
        var wrap = box.closest('.flash') || box;
        var timer = null;

        function close(moveFocus) {
            clearTimeout(timer);
            // Keyboard users who closed it go on from the page's start, not from nowhere
            if (moveFocus) {
                var main = document.getElementById('main');
                if (main) main.focus({ preventScroll: true });
            }
            if (reduceMotion) {
                wrap.remove();
                return;
            }
            wrap.style.height = wrap.offsetHeight + 'px';
            wrap.classList.add('is-leaving');
            requestAnimationFrame(function () { wrap.style.height = '0px'; });
            setTimeout(function () { wrap.remove(); }, 260);
        }

        function wait() {
            clearTimeout(timer);
            timer = setTimeout(function () { close(false); }, SHOW_FOR);
        }

        function hold() {
            clearTimeout(timer);
        }

        box.querySelector('[data-flash-close]').addEventListener('click', function () { close(true); });
        box.addEventListener('mouseenter', hold);
        box.addEventListener('mouseleave', function () { if (!box.contains(document.activeElement)) wait(); });
        box.addEventListener('focusin', hold);
        box.addEventListener('focusout', function (e) { if (!box.contains(e.relatedTarget)) wait(); });
        wait();
    });
})();
