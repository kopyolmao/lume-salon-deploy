(function () {
  var content = document.querySelector('.booking-step-content');
  var steps = document.querySelector('.flow-steps');

  if (!content || !steps) {
    return;
  }

  if (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
    return;
  }

  var supportsViewTransition = 'onpagereveal' in window;
  var transitionSeen = window.__bookingViewTransition === true;

  var animateEnter = function () {
    if (transitionSeen || document.documentElement.classList.contains('booking-vt')) {
      return;
    }

    content.classList.add('booking-enter');
    steps.classList.add('booking-enter');

    var heading = document.querySelector('.page-heading');
    if (heading) {
      heading.classList.add('booking-enter');
    }
  };

  if (!supportsViewTransition) {
    animateEnter();
    attachFallbackNavigation();
  } else {
    window.setTimeout(animateEnter, 80);
  }

  function leaveThen(go) {
    content.classList.add('booking-leave');
    steps.classList.add('booking-leave');

    var heading = document.querySelector('.page-heading');
    if (heading) {
      heading.classList.add('booking-leave');
    }

    window.setTimeout(go, 180);
  }

  function attachFallbackNavigation() {
    document.addEventListener('click', function (event) {
      if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
        return;
      }

      var link = event.target.closest('a[href]');

      if (!link || (link.target && link.target !== '_self') || link.origin !== window.location.origin) {
        return;
      }

      var isStepLink = link.matches('.booking-summary-action, .lp-order-summary a.lp-btn, .visit-add-service')
        || (link.closest('.page-heading') && link.matches('.secondary-btn'));

      if (!isStepLink) {
        return;
      }

      event.preventDefault();
      leaveThen(function () {
        window.location.assign(link.href);
      });
    });

    document.addEventListener('submit', function (event) {
      if (event.defaultPrevented) {
        return;
      }

      var path = new URL(event.target.action, window.location.href).pathname.replace('/index.php', '');

      if (!/\/book(\/visit)?$/.test(path)) {
        return;
      }

      event.preventDefault();
      leaveThen(function () {
        HTMLFormElement.prototype.submit.call(event.target);
      });
    });
  }
})();
