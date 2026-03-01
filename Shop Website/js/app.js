(function () {
    'use strict';

    function debounce(fn, delay) {
        var timer = null;
        return function () {
            var args = arguments;
            var ctx = this;
            clearTimeout(timer);
            timer = setTimeout(function () {
                fn.apply(ctx, args);
            }, delay);
        };
    }

    function showToast(message, type) {
        var region = document.getElementById('toast-region');
        if (!region || !message) return;
        var toast = document.createElement('div');
        toast.className = 'toast ' + (type === 'error' ? 'toast-error' : 'toast-success');
        toast.textContent = message;
        region.appendChild(toast);
        setTimeout(function () {
            toast.remove();
        }, 3000);
    }

    function setLoadingState(formEl) {
        var submitBtn = formEl.querySelector('button[type="submit"]');
        if (!submitBtn || submitBtn.classList.contains('is-loading')) return;
        submitBtn.dataset.originalText = submitBtn.textContent;
        submitBtn.classList.add('is-loading');
        submitBtn.textContent = 'Please wait';
        submitBtn.setAttribute('aria-busy', 'true');
    }

    function addFieldError(input, message) {
        clearFieldError(input);
        if (!message) return;
        var helper = document.createElement('span');
        helper.className = 'form-error';
        helper.textContent = message;
        helper.id = (input.name || input.id || 'field').replace(/[^a-z0-9_-]/gi, '-') + '-error';
        input.setAttribute('aria-invalid', 'true');
        input.setAttribute('aria-describedby', helper.id);
        input.insertAdjacentElement('afterend', helper);
    }

    function clearFieldError(input) {
        var helper = input.nextElementSibling;
        if (helper && helper.classList.contains('form-error')) {
            helper.remove();
        }
        input.removeAttribute('aria-invalid');
        input.removeAttribute('aria-describedby');
    }

    function initNavigation() {
        var toggle = document.querySelector('.nav-toggle');
        var nav = document.getElementById('main-nav');
        if (!toggle || !nav) return;
        toggle.addEventListener('click', function () {
            var open = nav.classList.toggle('nav-open');
            toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
        });
    }

    function initSidebarCollapse() {
        var body = document.body;
        var toggle = document.getElementById('sidebar-toggle');
        if (!body || !toggle || body.classList.contains('login-page')) return;

        var storageKey = 'shopSidebarCollapsed';
        var isMobile = function () {
            return window.matchMedia('(max-width: 860px)').matches;
        };

        var applyState = function (collapsed) {
            body.classList.toggle('sidebar-collapsed', collapsed && !isMobile());
            toggle.setAttribute('aria-pressed', collapsed ? 'true' : 'false');
            toggle.textContent = collapsed ? 'Expand' : 'Collapse';
            toggle.setAttribute('aria-label', collapsed ? 'Expand sidebar' : 'Collapse sidebar');
        };

        var saved = localStorage.getItem(storageKey);
        var collapsed = saved === '1';
        applyState(collapsed);

        toggle.addEventListener('click', function () {
            collapsed = !collapsed;
            localStorage.setItem(storageKey, collapsed ? '1' : '0');
            applyState(collapsed);
        });

        window.addEventListener('resize', function () {
            applyState(collapsed);
        });
    }

    function initForms() {
        var forms = document.querySelectorAll('form');
        forms.forEach(function (currentForm) {
            currentForm.addEventListener('submit', function () {
                setLoadingState(currentForm);
            });
        });

        var loginForm = document.querySelector('.login-form');
        if (loginForm) {
            loginForm.addEventListener('submit', function (e) {
                var user = loginForm.querySelector('input[name="username"]');
                var pass = loginForm.querySelector('input[name="password"]');
                var hasError = false;

                if (user) {
                    if (!user.value.trim()) {
                        addFieldError(user, 'Username is required.');
                        hasError = true;
                    } else {
                        clearFieldError(user);
                    }
                }

                if (pass) {
                    if (!pass.value.trim()) {
                        addFieldError(pass, 'Password is required.');
                        hasError = true;
                    } else {
                        clearFieldError(pass);
                    }
                }

                if (hasError) {
                    e.preventDefault();
                    var alert = document.querySelector('.alert');
                    if (alert) {
                        alert.scrollIntoView({ behavior: 'smooth', block: 'start' });
                    }
                    showToast('Please correct the highlighted fields.', 'error');
                }
            });
        }

        var changePasswordForm = document.getElementById('change-password-form');
        if (changePasswordForm) {
            changePasswordForm.addEventListener('submit', function (e) {
                var current = changePasswordForm.querySelector('input[name="current_password"]');
                var next = changePasswordForm.querySelector('input[name="new_password"]');
                var confirm = changePasswordForm.querySelector('input[name="confirm_password"]');
                var hasError = false;

                [current, next, confirm].forEach(function (field) {
                    if (!field) return;
                    if (!field.value.trim()) {
                        addFieldError(field, 'This field is required.');
                        hasError = true;
                    } else {
                        clearFieldError(field);
                    }
                });

                if (next && confirm && next.value && confirm.value && next.value !== confirm.value) {
                    addFieldError(confirm, 'Password confirmation does not match.');
                    hasError = true;
                }

                if (next && next.value && next.value.length < 4) {
                    addFieldError(next, 'Password must be at least 4 characters.');
                    hasError = true;
                }

                if (hasError) {
                    e.preventDefault();
                    showToast('Please correct the highlighted fields.', 'error');
                }
            });
        }

        var settingsPasswordForm = document.getElementById('settings-password-form');
        if (settingsPasswordForm) {
            settingsPasswordForm.addEventListener('submit', function (e) {
                var current = settingsPasswordForm.querySelector('input[name="current_password"]');
                var next = settingsPasswordForm.querySelector('input[name="new_password"]');
                var confirm = settingsPasswordForm.querySelector('input[name="confirm_password"]');
                var hasError = false;

                [current, next, confirm].forEach(function (field) {
                    if (!field) return;
                    if (!field.value.trim()) {
                        addFieldError(field, 'This field is required.');
                        hasError = true;
                    } else {
                        clearFieldError(field);
                    }
                });

                if (next && next.value && next.value.length < 4) {
                    addFieldError(next, 'Password must be at least 4 characters.');
                    hasError = true;
                }

                if (next && confirm && next.value && confirm.value && next.value !== confirm.value) {
                    addFieldError(confirm, 'Password confirmation does not match.');
                    hasError = true;
                }

                if (hasError) {
                    e.preventDefault();
                    showToast('Please correct the highlighted fields.', 'error');
                }
            });
        }
    }

    function initRecordSale() {
        var form = document.getElementById('sale-form');
        if (!form) return;

        var container = form.querySelector('.sale-lines');
        var tpl = document.getElementById('line-tpl');
        if (!container) return;

        function updateLinePrice(line) {
            var sel = line.querySelector('.product-select');
            var qty = line.querySelector('.qty-input');
            var priceSpan = line.querySelector('.line-price');
            if (!sel || !qty || !priceSpan) return;
            var selected = sel.selectedOptions[0];
            var price = parseFloat(selected && selected.dataset.price) || 0;
            var q = parseInt(qty.value, 10) || 0;
            priceSpan.textContent = (price * q).toFixed(2);
        }

        function updateTotal() {
            var total = 0;
            form.querySelectorAll('.sale-line:not(.row-head)').forEach(function (line) {
                var p = line.querySelector('.line-price');
                if (p) total += parseFloat(p.textContent) || 0;
            });
            var el = document.getElementById('sale-total');
            if (el) el.textContent = total.toFixed(2);
        }

        function reindexNames() {
            var idx = 0;
            form.querySelectorAll('.sale-line:not(.row-head)').forEach(function (line) {
                var sel = line.querySelector('.product-select');
                var qty = line.querySelector('.qty-input');
                if (sel) sel.name = 'items[' + idx + '][product_id]';
                if (qty) qty.name = 'items[' + idx + '][quantity]';
                idx++;
            });
        }

        container.addEventListener('change', function (e) {
            if (e.target.classList.contains('product-select') || e.target.classList.contains('qty-input')) {
                var line = e.target.closest('.sale-line');
                if (line) {
                    updateLinePrice(line);
                    updateTotal();
                }
            }
        });

        container.addEventListener('input', function (e) {
            if (e.target.classList.contains('qty-input')) {
                var line = e.target.closest('.sale-line');
                if (line) {
                    updateLinePrice(line);
                    updateTotal();
                }
            }
        });

        var addLineBtn = document.getElementById('add-line');
        if (addLineBtn) {
            addLineBtn.addEventListener('click', function () {
                if (!tpl || !tpl.content) return;
                var clone = tpl.content.cloneNode(true);
                container.appendChild(clone);
                reindexNames();
                updateTotal();
            });
        }

        container.addEventListener('click', function (e) {
            if (e.target.classList.contains('remove-line')) {
                var line = e.target.closest('.sale-line');
                if (line && form.querySelectorAll('.sale-line:not(.row-head)').length > 1) {
                    line.remove();
                    reindexNames();
                    updateTotal();
                }
            }
        });

        form.querySelectorAll('.sale-line:not(.row-head)').forEach(function (line) {
            updateLinePrice(line);
        });
        updateTotal();
    }

    function initModal() {
        var modal = document.getElementById('edit-modal');
        if (!modal) return;
        modal.addEventListener('click', function (e) {
            if (e.target === modal) {
                modal.hidden = true;
            }
        });
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') {
                modal.hidden = true;
            }
        });
    }

    function initDebouncedSearch() {
        var searchForm = document.querySelector('.search-form[data-auto-submit="true"]');
        if (!searchForm) return;
        var searchInput = searchForm.querySelector('input[type="search"]');
        if (!searchInput) return;
        var submitDebounced = debounce(function () {
            if (searchInput.value.trim().length >= 2 || searchInput.value.trim().length === 0) {
                searchForm.submit();
            }
        }, 400);
        searchInput.addEventListener('input', submitDebounced);
    }

    function announceServerMessages() {
        var success = document.querySelector('.alert-success');
        var error = document.querySelector('.alert-error');
        if (success) {
            showToast(success.textContent.trim(), 'success');
        } else if (error) {
            showToast(error.textContent.trim(), 'error');
        }
    }

    function initLayoutArrange() {
        var list = document.getElementById('layout-list');
        if (!list) return;

        list.addEventListener('click', function (e) {
            var target = e.target;
            if (!(target instanceof HTMLElement)) return;
            var item = target.closest('.layout-item');
            if (!item) return;

            if (target.classList.contains('move-up')) {
                e.preventDefault();
                var prev = item.previousElementSibling;
                if (prev) {
                    item.parentNode.insertBefore(item, prev);
                }
            }

            if (target.classList.contains('move-down')) {
                e.preventDefault();
                var next = item.nextElementSibling;
                if (next) {
                    item.parentNode.insertBefore(next, item);
                }
            }
        });
    }

    initNavigation();
    initSidebarCollapse();
    initForms();
    initRecordSale();
    initModal();
    initDebouncedSearch();
    initLayoutArrange();
    announceServerMessages();
})();
