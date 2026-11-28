(function () {
    'use strict';

    var toggle = document.getElementById('lp-menu-toggle');
    var drawer = document.getElementById('lp-drawer');

    if (!toggle || !drawer) {
        return;
    }

    function setOpen(open) {
        drawer.classList.toggle('is-open', open);
        toggle.setAttribute('aria-expanded', String(open));
        toggle.setAttribute('aria-label', open ? 'Close navigation' : 'Open navigation');
    }

    toggle.addEventListener('click', function () {
        setOpen(!drawer.classList.contains('is-open'));
    });

    drawer.querySelectorAll('a').forEach(function (link) {
        link.addEventListener('click', function () {
            setOpen(false);
        });
    });

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape' && drawer.classList.contains('is-open')) {
            setOpen(false);
            toggle.focus();
        }
    });
})();
