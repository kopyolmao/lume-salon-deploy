(function () {
    var toast = document.getElementById('toast');
    if (toast) {
        setTimeout(function () { toast.classList.remove('show'); }, 4000);
    }

    var toggle = document.getElementById('menuToggle');
    var sidebar = document.getElementById('sidebar');
    var scrim = document.getElementById('sidebarScrim');
    if (toggle && sidebar) {
        var setDrawer = function (open) {
            sidebar.classList.toggle('open', open);
            toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
            toggle.setAttribute('aria-label', open ? 'Close menu' : 'Open menu');
            if (scrim) {
                scrim.classList.toggle('show', open);
            }
        };

        toggle.addEventListener('click', function () {
            setDrawer(!sidebar.classList.contains('open'));
        });

        if (scrim) {
            scrim.addEventListener('click', function () { setDrawer(false); });
        }

        var drawerClose = document.getElementById('sidebarClose');
        if (drawerClose) {
            drawerClose.addEventListener('click', function () { setDrawer(false); });
        }

        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape') {
                setDrawer(false);
            }
        });
    }

    var filter = document.getElementById('statusFilter');
    if (filter) {
        filter.addEventListener('change', function () { filter.form.submit(); });
    }

    Array.prototype.forEach.call(document.querySelectorAll('[data-auto-submit]'), function (field) {
        field.addEventListener('change', function () {
            if (field.form) {
                field.form.submit();
            }
        });
    });

    var bookingForm = document.getElementById('bookingForm');
    if (bookingForm) {
        var reserve = document.getElementById('reserveButton');
        var reserveLabel = reserve ? reserve.querySelector('[data-reserve-label]') : null;
        var timeDisplay = bookingForm.querySelector('[data-selected-time]');
        var summaryDate = bookingForm.querySelector('[data-summary-date]');
        var endsDisplay = bookingForm.querySelector('[data-ends-at]');
        var staffDisplay = bookingForm.querySelector('[data-selected-staff]');
        var timePanel = document.getElementById('timePanel');
        var dateRequest = 0;

        var syncStaffLabel = function () {
            if (!staffDisplay) {
                return;
            }

            var checked = bookingForm.querySelector('input[name="stylist_id"]:checked');
            staffDisplay.textContent = checked ? (checked.dataset.name || 'Any available stylist') : 'Any available stylist';
        };

        var syncStaff = function (chosen) {
            var allowed = chosen ? (chosen.dataset.stylists || '').split(',') : null;

            Array.prototype.forEach.call(document.querySelectorAll('.staff-chip'), function (chip) {
                var id = chip.dataset.stylistId;
                var free = !allowed || id === '0' || allowed.indexOf(id) !== -1;
                var input = chip.querySelector('input');

                chip.classList.toggle('is-disabled', !free);

                if (!input) {
                    return;
                }

                input.disabled = !free;

                if (!free && input.checked) {
                    input.checked = false;
                    var any = document.querySelector('.staff-chip[data-stylist-id="0"] input');

                    if (any) {
                        any.checked = true;
                    }
                }
            });

            syncStaffLabel();
        };

        var syncTime = function () {
            var chosen = bookingForm.querySelector('input[name="time"]:checked');

            if (timeDisplay) {
                timeDisplay.textContent = chosen ? chosen.dataset.label : 'No time selected';
            }

            if (endsDisplay) {
                endsDisplay.hidden = !chosen;
                endsDisplay.textContent = chosen ? 'Ends at ' + chosen.dataset.end : '';
            }

            if (reserve && reserveLabel) {
                reserveLabel.textContent = chosen ? 'Reserve ' + chosen.dataset.label : 'Reserve appointment';
                reserve.disabled = !chosen;
            }

            syncStaff(chosen);
        };

        bookingForm.addEventListener('change', function (event) {
            if (event.target && event.target.name === 'time') {
                syncTime();
            } else if (event.target && event.target.name === 'stylist_id') {
                syncStaffLabel();
            }
        });
        syncTime();

        var monthTabs = document.querySelectorAll('.month-tab');
        var monthPanels = document.querySelectorAll('[data-month-panel]');

        var setActiveMonth = function (key) {
            Array.prototype.forEach.call(monthTabs, function (tab) {
                var active = tab.dataset.month === key;
                tab.classList.toggle('is-active', active);

                if (active) {
                    tab.setAttribute('aria-current', 'true');
                } else {
                    tab.removeAttribute('aria-current');
                }
            });

            Array.prototype.forEach.call(monthPanels, function (panel) {
                panel.hidden = panel.dataset.monthPanel !== key;
            });
        };

        var markDate = function (chip) {
            Array.prototype.forEach.call(bookingForm.querySelectorAll('.calendar-day'), function (day) {
                day.classList.remove('is-selected');
                day.removeAttribute('aria-current');
            });

            chip.classList.add('is-selected');
            chip.setAttribute('aria-current', 'date');
            setActiveMonth(chip.dataset.month);
        };

        var selectDate = function (chip) {
            var request = ++dateRequest;
            var keepStaff = bookingForm.querySelector('input[name="stylist_id"]:checked');
            var keepStaffId = keepStaff ? keepStaff.value : '';

            timePanel.setAttribute('aria-busy', 'true');

            fetch(chip.dataset.timesUrl, { cache: 'no-store' })
                .then(function (response) {
                    if (!response.ok) {
                        throw new Error('Times request failed');
                    }

                    return response.text();
                })
                .then(function (html) {
                    if (request !== dateRequest) {
                        return;
                    }

                    timePanel.innerHTML = html;
                    timePanel.removeAttribute('aria-busy');
                    markDate(chip);

                    if (summaryDate) {
                        summaryDate.textContent = chip.dataset.summary;
                    }

                    if (keepStaffId) {
                        var kept = timePanel.querySelector('.staff-chip[data-stylist-id="' + keepStaffId + '"] input');

                        if (kept && !kept.disabled) {
                            kept.checked = true;
                        }
                    }

                    syncTime();
                    history.replaceState(null, '', chip.href);
                })
                .catch(function () {
                    if (request === dateRequest) {
                        window.location.href = chip.href;
                    }
                });
        };

        Array.prototype.forEach.call(bookingForm.querySelectorAll('.calendar-day[data-times-url]'), function (chip) {
            chip.addEventListener('click', function (event) {
                if (!timePanel || !window.fetch) {
                    return;
                }

                event.preventDefault();
                selectDate(chip);
            });
        });

        Array.prototype.forEach.call(monthTabs, function (tab) {
            tab.addEventListener('click', function (event) {
                if (!timePanel || !window.fetch) {
                    return;
                }

                event.preventDefault();

                var panel = document.getElementById('month-' + tab.dataset.month);
                var first = panel ? panel.querySelector('a.calendar-day[data-times-url]') : null;

                setActiveMonth(tab.dataset.month);

                if (first) {
                    selectDate(first);
                } else {
                    dateRequest++;
                }
            });
        });
    }

    var passwordToggles = document.querySelectorAll('.auth-password-toggle');
    Array.prototype.forEach.call(passwordToggles, function (button) {
        var field = button.parentNode.querySelector('input');
        if (!field) {
            return;
        }

        button.addEventListener('click', function () {
            var reveal = field.type === 'password';
            field.type = reveal ? 'text' : 'password';

            button.setAttribute('aria-pressed', reveal ? 'true' : 'false');
            button.setAttribute('aria-label', (reveal ? 'Hide ' : 'Show ') + (field.id === 'password_confirm' ? 'password confirmation' : 'password'));

            field.focus({ preventScroll: true });
        });
    });

    var addonPopovers = document.querySelectorAll('.service-addons-popover');
    var addonTriggerFor = function (popover) {
        return document.querySelector('[popovertarget="' + popover.id + '"]');
    };
    var positionAddonPopover = function (popover) {
        var trigger = addonTriggerFor(popover);
        if (!trigger || !popover.matches(':popover-open')) {
            return;
        }

        var rect = trigger.getBoundingClientRect();
        var gap = 8;
        var edge = 12;
        var width = popover.offsetWidth;
        var height = popover.offsetHeight;
        var fitsAbove = rect.top >= height + gap + edge;
        var top = fitsAbove ? rect.top - height - gap : rect.bottom + gap;
        var left = Math.max(edge, Math.min(rect.left, window.innerWidth - width - edge));

        top = Math.max(edge, Math.min(top, window.innerHeight - height - edge));
        popover.style.top = top + 'px';
        popover.style.left = left + 'px';
    };

    if (addonPopovers.length && 'showPopover' in HTMLElement.prototype) {
        Array.prototype.forEach.call(addonPopovers, function (popover) {
            var trigger = addonTriggerFor(popover);

            popover.addEventListener('toggle', function (event) {
                var open = event.newState === 'open';
                if (trigger) {
                    trigger.setAttribute('aria-expanded', open ? 'true' : 'false');
                }
                if (open) {
                    positionAddonPopover(popover);
                }
            });

            if (popover.hasAttribute('data-open-on-load')) {
                popover.showPopover();
            }
        });

        var openAddonPopovers = function () {
            return document.querySelectorAll('.service-addons-popover:popover-open');
        };

        document.addEventListener('pointerdown', function (event) {
            Array.prototype.forEach.call(openAddonPopovers(), function (popover) {
                var trigger = addonTriggerFor(popover);
                if (popover.contains(event.target) || (trigger && trigger.contains(event.target))) {
                    return;
                }
                popover.hidePopover();
            });
        });

        document.addEventListener('keydown', function (event) {
            if (event.key !== 'Escape') {
                return;
            }

            Array.prototype.forEach.call(openAddonPopovers(), function (popover) {
                var trigger = addonTriggerFor(popover);
                var hadFocus = popover.contains(document.activeElement);
                popover.hidePopover();
                if (hadFocus && trigger) {
                    trigger.focus();
                }
            });
        });

        var repositionAddonPopovers = function () {
            Array.prototype.forEach.call(openAddonPopovers(), positionAddonPopover);
        };

        window.addEventListener('resize', repositionAddonPopovers);
        window.addEventListener('scroll', repositionAddonPopovers, true);
    }

    var cartForms = document.querySelectorAll('form[data-cart-form]');
    var submitCartForm = function (form, retried) {
        return fetch(form.action, {
            method: 'POST',
            body: new FormData(form),
            credentials: 'same-origin',
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'Accept': 'application/json'
            }
        })
            .then(function (response) {
                if (response.status === 403) {
                    if (retried) {
                        throw new Error('Your booking request was rejected. Reload the page and try again.');
                    }

                    var csrfField = form.querySelector('input[type="hidden"]');
                    if (!csrfField) {
                        throw new Error('Your security token could not be refreshed. Reload the page and try again.');
                    }

                    return fetch(window.location.href, {
                        credentials: 'same-origin',
                        headers: { 'Accept': 'text/html' }
                    })
                        .then(function (refreshResponse) {
                            if (!refreshResponse.ok) {
                                throw new Error('Your security token could not be refreshed. Reload the page and try again.');
                            }
                            return refreshResponse.text();
                        })
                        .then(function (html) {
                            var refreshedPage = new DOMParser().parseFromString(html, 'text/html');
                            var freshToken = Array.prototype.find.call(
                                refreshedPage.querySelectorAll('input[type="hidden"]'),
                                function (input) { return input.name === csrfField.name; }
                            );

                            if (!freshToken) {
                                throw new Error('Your security token could not be refreshed. Reload the page and try again.');
                            }

                            Array.prototype.forEach.call(document.querySelectorAll('input'), function (input) {
                                if (input.name === csrfField.name) {
                                    input.value = freshToken.value;
                                }
                            });

                            return submitCartForm(form, true);
                        });
                }

                return response.json().then(function (payload) {
                    if (payload.csrfName && payload.csrfHash) {
                        Array.prototype.forEach.call(document.querySelectorAll('input'), function (input) {
                            if (input.name === payload.csrfName) {
                                input.value = payload.csrfHash;
                            }
                        });
                    }

                    if (!response.ok) {
                        throw new Error(payload.message || 'The service menu could not be updated. Please try again.');
                    }

                    return payload;
                });
            });
    };

    var cartQueue = Promise.resolve();
    var enqueueCart = function (task) {
        var run = cartQueue.then(task, task);
        cartQueue = run.catch(function () {});
        return run;
    };
    var setCartStatus = function (message, state) {
        var status = document.querySelector('[data-cart-status]');
        if (!status) {
            return;
        }
        status.textContent = message || '';
        status.hidden = !message;
        if (message) {
            status.dataset.state = state || 'success';
        } else {
            delete status.dataset.state;
        }
    };
    var applyCartPayload = function (form, payload) {
        var cartIds = payload.cartIds.map(Number);
        var removedField = form.dataset.cartAction === 'remove'
            ? form.querySelector('input[name="service_id"]')
            : null;
        var removedServiceId = removedField ? Number(removedField.value) : 0;

        Array.prototype.forEach.call(document.querySelectorAll('form[data-cart-form]'), function (cartForm) {
            var serviceField = cartForm.querySelector('input[name="service_id"]');
            var serviceId = serviceField ? Number(serviceField.value) : 0;
            var inCart = cartIds.indexOf(serviceId) !== -1;

            if (cartForm.dataset.cartAction === 'remove') {
                cartForm.hidden = !inCart;
                return;
            }

            if (removedServiceId && serviceId === removedServiceId) {
                Array.prototype.forEach.call(cartForm.querySelectorAll('input[name="addon_ids[]"]'), function (input) {
                    input.checked = false;
                });
                var addonPopover = cartForm.querySelector('.service-addons-popover');
                if (addonPopover && addonPopover.matches(':popover-open')) {
                    addonPopover.hidePopover();
                }
            }

            var booking = cartForm.dataset.cartContext === 'booking';
            var landing = cartForm.dataset.cartContext === 'landing';
            var cartButton = cartForm.querySelector('button[type="submit"]');
            var label = cartForm.querySelector('[data-cart-label]');
            var indicator = cartForm.querySelector('[data-cart-indicator]');

            if (booking) {
                cartForm.dataset.inCart = inCart ? '1' : '0';
            } else if (landing) {
                cartForm.dataset.inCart = inCart ? '1' : '0';
                cartForm.hidden = inCart;
            } else {
                cartForm.action = inCart ? cartForm.dataset.removeUrl : cartForm.dataset.addUrl;
            }

            if (cartButton) {
                cartButton.setAttribute('aria-pressed', inCart ? 'true' : 'false');
                cartButton.classList.toggle('is-in-cart', inCart);
                if (booking) {
                    cartButton.hidden = inCart;
                }
            }
            var inVisit = cartForm.parentNode ? cartForm.parentNode.querySelector('[data-cart-in-cart]') : null;
            if (inVisit && (booking || landing)) {
                inVisit.hidden = !inCart;
            }
            if (booking) {
                Array.prototype.forEach.call(cartForm.querySelectorAll('input[name="addon_ids[]"]'), function (input) {
                    input.disabled = !inCart;
                });
                var addonsHint = cartForm.querySelector('[data-addons-hint]');
                if (addonsHint) {
                    addonsHint.hidden = inCart;
                }
            }
            if (label && !booking && !landing) {
                label.textContent = inCart ? 'Remove from visit' : 'Add to visit';
            }
            if (indicator) {
                indicator.textContent = inCart ? '−' : '+';
            }
        });

        var summary = document.querySelector('[data-cart-summary="' + form.dataset.cartContext + '"]');
        if (summary) {
            summary.innerHTML = payload.summaryHtml;
        }

        setCartStatus(payload.message, 'success');

        if (form.dataset.cartAction !== 'remove' && form.dataset.addonsWasOpen) {
            var reopenPopover = document.getElementById(form.dataset.addonsWasOpen);
            if (reopenPopover && reopenPopover.showPopover && !reopenPopover.matches(':popover-open')) {
                reopenPopover.showPopover();
            }
        }
        form.dataset.addonsWasOpen = '';
    };
    var refreshCart = function (form) {
        return enqueueCart(function () {
            return submitCartForm(form, false);
        }).then(function (payload) {
            applyCartPayload(form, payload);
            return payload;
        });
    };
    var autosaveAddons = function (form) {
        if (form.dataset.addonSaving === '1') {
            form.dataset.addonPending = '1';
            return;
        }
        if (form.dataset.inCart !== '1') {
            return;
        }

        form.dataset.addonSaving = '1';
        form.dataset.addonPending = '0';
        form.dataset.addonsWasOpen = '';
        setCartStatus('Saving add-ons…', 'saving');

        refreshCart(form)
            .catch(function (error) {
                setCartStatus(error.message || 'Add-ons could not be saved. Change a selection to retry.', 'error');
            })
            .then(function () {
                form.dataset.addonSaving = '0';
                if (form.dataset.addonPending === '1' && form.dataset.inCart === '1') {
                    autosaveAddons(form);
                }
            });
    };

    Array.prototype.forEach.call(cartForms, function (form) {
        form.addEventListener('pointerdown', function () {
            var open = form.querySelector('.service-addons-popover:popover-open');
            form.dataset.addonsWasOpen = open ? open.id : '';
        }, true);

        if (form.dataset.cartContext === 'booking' && form.dataset.cartAction !== 'remove') {
            form.addEventListener('change', function (event) {
                if (!event.target || event.target.name !== 'addon_ids[]') {
                    return;
                }
                if (form.dataset.inCart !== '1') {
                    return;
                }

                clearTimeout(form.addonTimer);
                form.addonTimer = setTimeout(function () {
                    autosaveAddons(form);
                }, 250);
            });
        }

        form.addEventListener('submit', function (event) {
            if (!window.fetch || form.dataset.submitting === '1') {
                if (form.dataset.submitting === '1') {
                    event.preventDefault();
                }
                return;
            }

            event.preventDefault();
            form.dataset.submitting = '1';

            var button = form.querySelector('button[type="submit"]');
            if (button) {
                button.disabled = true;
            }
            setCartStatus('');

            if (form.dataset.cartAction === 'remove') {
                var removeField = form.querySelector('input[name="service_id"]');
                var removeId = removeField ? Number(removeField.value) : 0;

                Array.prototype.forEach.call(document.querySelectorAll('form[data-cart-form][data-cart-context="booking"]'), function (cartForm) {
                    if (cartForm.dataset.cartAction === 'remove') {
                        return;
                    }
                    var field = cartForm.querySelector('input[name="service_id"]');
                    if (field && Number(field.value) === removeId) {
                        clearTimeout(cartForm.addonTimer);
                        cartForm.dataset.addonPending = '0';
                    }
                });
            }

            refreshCart(form)
                .catch(function (error) {
                    setCartStatus(error.message || 'The service menu could not be updated. Please try again.', 'error');
                })
                .then(function () {
                    form.dataset.submitting = '0';
                    if (button) {
                        button.disabled = false;
                    }
                });
        });
    });

    var authForms = document.querySelectorAll('form[data-auth-form]');
    Array.prototype.forEach.call(authForms, function (form) {
        form.addEventListener('submit', function (event) {
            if (form.dataset.submitting === '1') {
                event.preventDefault();
                return;
            }

            if (!form.checkValidity()) {
                return;
            }

            form.dataset.submitting = '1';
            form.classList.add('is-submitting');

            var button = form.querySelector('.auth-submit');
            if (button) {
                button.setAttribute('aria-busy', 'true');

                var label = button.querySelector('.auth-submit-label');
                if (label && button.dataset.loadingLabel) {
                    label.textContent = button.dataset.loadingLabel;
                }
            }
        });
    });
    var planner = document.querySelector('.visit-planner');
    if (planner) {
        var peso = function (value) {
            return '₱' + value.toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        };
        var monthNames = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
        var clockLabel = function (minutes) {
            var hour = Math.floor(minutes / 60) % 24;
            var suffix = hour >= 12 ? 'PM' : 'AM';
            var display = hour % 12 || 12;
            return display + ':' + String(minutes % 60).padStart(2, '0') + ' ' + suffix;
        };
        var sessionWindow = function (card, minutes) {
            var dateInput = card.querySelector('[data-session-date]');
            var timeInput = card.querySelector('[data-session-time]');

            if (!dateInput || !dateInput.value) {
                return 'No date selected';
            }

            var parts = dateInput.value.split('-');
            var label = monthNames[Number(parts[1]) - 1] + ' ' + Number(parts[2]);

            if (!timeInput || !timeInput.value) {
                return label + ' · No time selected';
            }

            var clock = timeInput.value.split(':');
            var start = Number(clock[0]) * 60 + Number(clock[1]);

            return label + ' · ' + clockLabel(start) + ' – ' + clockLabel(start + minutes);
        };
        var stylistLabel = function (card) {
            var select = card.querySelector('[data-session-stylist]');
            return select && select.selectedIndex >= 0 ? select.options[select.selectedIndex].textContent : 'Any available';
        };
        var setSessionError = function (input, error, message) {
            if (!error) {
                return;
            }

            error.textContent = message || '';
            error.hidden = !message;

            if (message) {
                input.setAttribute('aria-invalid', 'true');
            } else {
                input.removeAttribute('aria-invalid');
            }
        };
        var timeIsListed = function (card, value) {
            var list = card.querySelector('[data-session-times]');

            if (card.dataset.availabilityLoading === '1' || !list || !list.options.length) {
                return true;
            }

            return Array.prototype.some.call(list.options, function (option) {
                return option.value === value;
            });
        };
        var validateSession = function (card, showErrors) {
            var dateInput = card.querySelector('[data-session-date]');
            var timeInput = card.querySelector('[data-session-time]');
            var dateError = card.querySelector('[data-session-error="date"]');
            var timeError = card.querySelector('[data-session-error="time"]');
            var dateMessage = '';
            var timeMessage = '';

            if (!dateInput.value) {
                dateMessage = 'Choose an appointment date.';
            } else if (dateInput.min && dateInput.value < dateInput.min) {
                dateMessage = 'Choose today or a later date.';
            } else if (dateInput.max && dateInput.value > dateInput.max) {
                dateMessage = 'That date is outside the booking window.';
            }

            if (!timeInput.value) {
                timeMessage = 'Choose a start time.';
            } else if (timeInput.min && timeInput.value < timeInput.min) {
                timeMessage = 'Choose 8:00 AM or later.';
            } else if (timeInput.max && timeInput.value > timeInput.max) {
                timeMessage = 'Choose a time before 8:00 PM.';
            } else if (!timeIsListed(card, timeInput.value)) {
                timeMessage = 'That start time is not available. Pick one from the list.';
            }

            setSessionError(dateInput, dateError, showErrors ? dateMessage : '');
            setSessionError(timeInput, timeError, showErrors ? timeMessage : '');
            card.dataset.sessionValid = dateMessage || timeMessage ? '0' : '1';

            return !dateMessage && !timeMessage;
        };
        var recalcVisit = function () {
            var total = 0;

            Array.prototype.forEach.call(planner.querySelectorAll('[data-session-index]'), function (card) {
                var price = parseFloat(card.dataset.basePrice) || 0;
                var minutes = parseInt(card.dataset.baseDuration, 10) || 0;

                Array.prototype.forEach.call(card.querySelectorAll('input[name$="[addon_ids][]"]:checked'), function (box) {
                    price += parseFloat(box.dataset.price) || 0;
                    minutes += parseInt(box.dataset.duration, 10) || 0;
                });

                total += price;

                var row = planner.querySelector('[data-summary-index="' + card.dataset.sessionIndex + '"]');
                if (row) {
                    row.querySelector('[data-summary-price]').textContent = peso(price);
                    row.querySelector('[data-summary-duration]').textContent = minutes;
                    row.querySelector('[data-summary-stylist]').textContent = stylistLabel(card);
                    row.querySelector('[data-summary-window]').textContent = sessionWindow(card, minutes);
                }
            });

            var deposit = Math.round(total * 0.2 * 100) / 100;
            var totalField = planner.querySelector('[data-visit-total]');
            var depositField = planner.querySelector('[data-visit-deposit]');
            var balanceField = planner.querySelector('[data-visit-balance]');

            if (totalField) {
                totalField.textContent = peso(total);
            }
            if (depositField) {
                depositField.textContent = peso(deposit);
            }
            if (balanceField) {
                balanceField.textContent = peso(Math.round((total - deposit) * 100) / 100);
            }
        };
        var syncSessionAvailability = function (card) {
            var url = card.dataset.availabilityUrl;
            var dateInput = card.querySelector('[data-session-date]');
            var select = card.querySelector('[data-session-stylist]');
            var timeInput = card.querySelector('[data-session-time]');
            var list = card.querySelector('[data-session-times]');
            var hint = card.querySelector('[data-session-hint]');

            if (!url || !dateInput || !select) {
                return;
            }

            var request = String((parseInt(card.dataset.availabilityRequest, 10) || 0) + 1);
            card.dataset.availabilityRequest = request;

            if (!dateInput.value) {
                card.dataset.availabilityLoading = '0';
                select.innerHTML = '';
                var any = document.createElement('option');
                any.value = '0';
                any.textContent = 'Any available';
                select.appendChild(any);
                if (list) {
                    list.innerHTML = '';
                }
                if (hint) {
                    hint.textContent = 'Choose a date to see available start times.';
                }
                validateSession(card, card.dataset.sessionTouched === '1');
                recalcVisit();
                return;
            }

            var params = new URLSearchParams();
            params.set('service_id', card.dataset.serviceId || '0');
            params.set('date', dateInput.value);
            params.set('stylist_id', select.value || '0');
            Array.prototype.forEach.call(card.querySelectorAll('input[name$="[addon_ids][]"]:checked'), function (box) {
                params.append('addon_ids[]', box.value);
            });

            if (hint) {
                hint.textContent = 'Checking availability…';
            }

            card.dataset.availabilityLoading = '1';

            fetch(url + '?' + params.toString(), {
                credentials: 'same-origin',
                headers: { Accept: 'application/json' }
            })
                .then(function (response) {
                    if (!response.ok) {
                        throw new Error('Availability request failed');
                    }
                    return response.json();
                })
                .then(function (data) {
                    if (card.dataset.availabilityRequest !== request) {
                        return;
                    }

                    var chosen = select.value;
                    var found = chosen === '0';
                    select.innerHTML = '';
                    var anyOption = document.createElement('option');
                    anyOption.value = '0';
                    anyOption.textContent = 'Any available';
                    select.appendChild(anyOption);

                    Array.prototype.forEach.call(data.stylists || [], function (stylist) {
                        var option = document.createElement('option');
                        option.value = String(stylist.stylist_id);
                        option.textContent = stylist.stylist_name;
                        if (option.value === chosen) {
                            option.selected = true;
                            found = true;
                        }
                        select.appendChild(option);
                    });

                    if (!found) {
                        select.value = '0';
                        syncSessionAvailability(card);
                        return;
                    }

                    if (list) {
                        list.innerHTML = '';
                        Array.prototype.forEach.call(data.times || [], function (slot) {
                            var option = document.createElement('option');
                            option.value = slot.time;
                            option.label = slot.label;
                            list.appendChild(option);
                        });
                    }

                    if (timeInput && timeInput.value) {
                        var stillOpen = (data.times || []).some(function (slot) {
                            return slot.time === timeInput.value;
                        });
                        if (!stillOpen) {
                            timeInput.value = '';
                        }
                    }

                    if (hint) {
                        var count = (data.times || []).length;
                        hint.textContent = count > 0
                            ? count + ' start times available for this session.'
                            : 'No start times available. Try another date or stylist.';
                    }

                    validateSession(card, card.dataset.sessionTouched === '1');
                    card.dataset.availabilityLoading = '0';
                    recalcVisit();
                })
                .catch(function () {
                    card.dataset.availabilityLoading = '0';
                    if (hint) {
                        hint.textContent = 'Could not load availability. Adjust the date or stylist and try again.';
                    }
                });
        };

        var autoFillTimer;
        var timeToMinutes = function (value) {
            var parts = value.split(':');
            return Number(parts[0]) * 60 + Number(parts[1]);
        };
        var cardDuration = function (card) {
            var minutes = parseInt(card.dataset.baseDuration, 10) || 0;
            Array.prototype.forEach.call(card.querySelectorAll('input[name$="[addon_ids][]"]:checked'), function (box) {
                minutes += parseInt(box.dataset.duration, 10) || 0;
            });
            return minutes;
        };
        var fetchCardAvailability = function (card, date) {
            var params = new URLSearchParams();
            params.set('service_id', card.dataset.serviceId || '0');
            params.set('date', date);
            params.set('stylist_id', (card.querySelector('[data-session-stylist]') || {}).value || '0');
            Array.prototype.forEach.call(card.querySelectorAll('input[name$="[addon_ids][]"]:checked'), function (box) {
                params.append('addon_ids[]', box.value);
            });

            return fetch(card.dataset.availabilityUrl + '?' + params.toString(), {
                credentials: 'same-origin',
                headers: { Accept: 'application/json' }
            }).then(function (response) {
                if (!response.ok) {
                    throw new Error('Availability request failed');
                }
                return response.json();
            });
        };
        var nextDate = function (date, days) {
            var next = new Date(date + 'T12:00:00');
            next.setDate(next.getDate() + days);
            return next.toISOString().slice(0, 10);
        };
        var autoFillFromFirst = function () {
            var cards = Array.prototype.slice.call(planner.querySelectorAll('[data-session-index]'));
            if (cards.length < 2) {
                return;
            }

            var firstDate = cards[0].querySelector('[data-session-date]');
            var firstTime = cards[0].querySelector('[data-session-time]');
            if (!firstDate || !firstTime || !firstDate.value || !firstTime.value) {
                return;
            }

            var cursor = timeToMinutes(firstTime.value) + cardDuration(cards[0]);
            var chain = Promise.resolve();

            cards.slice(1).forEach(function (card) {
                chain = chain.then(function () {
                    var dateInput = card.querySelector('[data-session-date]');
                    var timeInput = card.querySelector('[data-session-time]');
                    var hint = card.querySelector('[data-session-hint]');

                    if (!dateInput || !timeInput) {
                        return;
                    }

                    if (card.dataset.sessionManual === '1') {
                        if (dateInput.value && timeInput.value) {
                            cursor = Math.max(cursor, timeToMinutes(timeInput.value) + cardDuration(card));
                        }
                        return;
                    }

                    var duration = cardDuration(card);
                    var attempt = 0;

                    var tryDate = function (day) {
                        if (attempt >= 7) {
                            dateInput.value = '';
                            timeInput.value = '';
                            if (hint) {
                                hint.textContent = 'No automatic slot found. Choose a date for this session.';
                            }
                            return;
                        }

                        return fetchCardAvailability(card, day).then(function (data) {
                            var slots = data.times || [];
                            var minimum = attempt === 0 ? cursor : 0;
                            var slot = slots.find(function (entry) {
                                return timeToMinutes(entry.time) >= minimum;
                            });

                            if (!slot) {
                                attempt += 1;
                                return tryDate(nextDate(day, 1));
                            }

                            dateInput.value = day;
                            timeInput.value = slot.time;
                            card.dataset.autoScheduled = '1';
                            cursor = timeToMinutes(slot.time) + duration;
                            return syncSessionAvailability(card);
                        });
                    };

                    return tryDate(firstDate.value);
                });
            });

            chain.then(function () {
                recalcVisit();
            });
        };

        planner.addEventListener('change', recalcVisit);

        Array.prototype.forEach.call(planner.querySelectorAll('[data-session-index]'), function (card) {
            card.addEventListener('change', function (event) {
                var target = event.target;

                if (!target || !target.matches('[data-session-date], [data-session-stylist], [data-session-time], input[name$="[addon_ids][]"]')) {
                    return;
                }

                card.dataset.sessionTouched = '1';
                validateSession(card, true);

                if (target.matches('[data-session-date], [data-session-time]')) {
                    card.dataset.sessionManual = '1';
                    card.dataset.autoScheduled = '0';
                }

                var firstCard = planner.querySelector('[data-session-index]');
                if (firstCard) {
                    clearTimeout(autoFillTimer);
                    autoFillTimer = setTimeout(autoFillFromFirst, 350);
                }

                if (!target.matches('[data-session-date], [data-session-stylist], input[name$="[addon_ids][]"]')) {
                    return;
                }

                clearTimeout(card.availabilityTimer);
                card.availabilityTimer = setTimeout(function () {
                    syncSessionAvailability(card);
                }, 250);
            });

            card.addEventListener('input', function (event) {
                var target = event.target;

                if (!target || !target.matches('[data-session-date], [data-session-time]')) {
                    return;
                }

                card.dataset.sessionTouched = '1';
                validateSession(card, true);
            });

            var dateInput = card.querySelector('[data-session-date]');
            if (dateInput && dateInput.value) {
                card.dataset.sessionTouched = '1';
                syncSessionAvailability(card);
            }

            validateSession(card, false);
        });

        var plannerForm = planner.closest('form');
        if (plannerForm) {
            plannerForm.noValidate = true;
            plannerForm.addEventListener('submit', function (event) {
                var firstInvalid = null;

                Array.prototype.forEach.call(planner.querySelectorAll('[data-session-index]'), function (card) {
                    if (validateSession(card, true) || firstInvalid) {
                        return;
                    }

                    firstInvalid = card.querySelector('[aria-invalid="true"]');
                });

                if (firstInvalid) {
                    event.preventDefault();
                    firstInvalid.focus();
                }
            });
        }

        recalcVisit();
    }

    var clock = document.getElementById('topbarClock');
    if (clock) {
        var salonTime = new Intl.DateTimeFormat('en-US', {
            timeZone: 'Asia/Manila',
            weekday: 'long',
            month: 'long',
            day: 'numeric',
            hour: 'numeric',
            minute: '2-digit',
            hour12: true
        });
        var tick = function () { clock.textContent = salonTime.format(new Date()); };
        tick();
        setInterval(tick, 30000);
    }
})();
