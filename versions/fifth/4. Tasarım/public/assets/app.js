'use strict';

window.stsPage.register(view => {
    (() => {
        const select = (selector, root = document) => Array.from(root.querySelectorAll(selector));
        const liveMessage = document.createElement('span');
        liveMessage.className = 'sr-only';
        liveMessage.setAttribute('role', 'status');
        document.body.append(liveMessage);
        view.cleanup(() => liveMessage.remove());

        async function getJson(url) {
            const response = await fetch(url, {
                credentials: 'same-origin', signal: view.signal,
                cache: 'no-store',
                headers: { Accept: 'application/json' },
            });
            if (!response.ok) throw new Error('İstek tamamlanamadı.');
            return response.json();
        }

        select('[data-reveal-password]').forEach(button => {
            const input = document.getElementById(button.getAttribute('aria-controls'));
            button.hidden = false;
            button.addEventListener('click', () => {
                const show = input.type === 'password';
                input.type = show ? 'text' : 'password';
                button.setAttribute('aria-pressed', String(show));
                button.setAttribute('aria-label',show ? 'Şifreyi gizle' : 'Şifreyi göster');
            });
        });

        // Ignore a late response after another request, manual entry or a guardian change.
        const passwordRequests = new WeakMap();
        async function fillPassword(input) {
            if (passwordRequests.has(input)) return;
            const request = Symbol();
            const previous = input.value;
            const field = input.closest('.field');
            field?.querySelector('.password-error')?.remove();
            passwordRequests.set(input, request);
            try {
                const { password } = await getJson('/api/password-generate');
                if (passwordRequests.get(input) !== request || input.value !== previous) return;
                if (typeof password !== 'string' || !/^[1-9A-Za-z][0-9A-Za-z]{7}$/.test(password)) {
                    throw new Error('Geçersiz şifre.');
                }
                input.value = password;
                input.dispatchEvent(new Event('input', { bubbles: true }));
                return true;
            } catch {
                if (passwordRequests.get(input) === request) {
                    const message = document.createElement('small');
                    message.className = 'password-error';
                    message.setAttribute('role', 'status');
                    message.textContent = 'Şifre üretilemedi. Tekrar deneyin veya şifreyi kendiniz girin.';
                    field?.append(message);
                }
            } finally {
                if (passwordRequests.get(input) === request) passwordRequests.delete(input);
            }
        }

        function prefill(root) {
            select('[data-auto-password]', root).forEach(input => {
                if (!input.value && !input.closest('.is-hidden, details:not([open]), dialog:not([open]), [data-form-retry]')) fillPassword(input);
            });
        }
        prefill(document);
        select('details, .create-dialog').forEach(disclosure => disclosure.addEventListener('toggle', () => {
            if (disclosure.open) prefill(disclosure);
        }));
        select('[data-generate-password]').forEach(button => {
            const input = document.getElementById(button.dataset.generatePassword);
            input.form.addEventListener('reset', () => {
                passwordRequests.delete(input);
                button.disabled = false;
                input.closest('.field')?.querySelector('.password-error')?.remove();
            });
            button.addEventListener('click', async () => {
                button.disabled = true;
                try {
                    if (await fillPassword(input) && !input.closest('dialog:not([open])')) input.focus();
                } finally {
                    button.disabled = false;
                }
            });
        });

        function copyWithSelection(value, button) {
            const field = document.createElement('textarea');
            field.className = 'sr-only';
            field.value = value;
            document.body.append(field);
            try {
                field.select();
                return document.execCommand('copy');
            } finally {
                field.remove();
                button.focus();
            }
        }

        select('[data-copy-from], [data-copy-text]').forEach(button => {
            const original = button.textContent;
            let timer;
            view.cleanup(() => clearTimeout(timer));
            let revision = 0;
            function clearFeedback() {
                button.textContent = original;
                button.classList.remove('is-copied');
            }
            button.form?.addEventListener('reset', () => {
                revision++;
                clearTimeout(timer);
                clearFeedback();
            });
            button.addEventListener('click', async () => {
                const input = document.getElementById(button.dataset.copyFrom || '');
                const value = input ? (input.value ?? input.textContent) : button.dataset.copyText;
                if (!value) return;
                const attempt = ++revision;
                let copied = false;
                try {
                    await navigator.clipboard.writeText(value);
                    copied = true;
                } catch {
                    if (attempt !== revision) return;
                    try { copied = copyWithSelection(value, button); } catch { copied = false; }
                }
                if (attempt !== revision) return;
                const message = copied ? 'Kopyalandı' : 'Kopyalanamadı';
                if (!copied && input?.select) input.select();
                button.textContent = message;
                liveMessage.textContent = message;
                button.classList.toggle('is-copied', copied);
                clearTimeout(timer);
                timer = setTimeout(clearFeedback, 1800);
            });
        });

        function normalizePhone(value) {
            const digits = value.replace(/\D/g, '');
            return digits.replace(/^(?:0090|90(?=5)|0)/, '').slice(0, 10);
        }
        select('[data-phone-input]').forEach(input => {
            input.addEventListener('input', () => {
                const normalized = normalizePhone(input.value);
                if (normalized !== input.value) input.value = normalized;
            });
        });

        select('[data-student-guardian-form]').forEach(form => {
            const phone = form.querySelector('[data-guardian-lookup]');
            const name = form.querySelector('[data-guardian-name]');
            const banner = form.querySelector('[data-guardian-banner]');
            const passwordWrap = form.querySelector('[data-guardian-password-wrap]');
            const password = passwordWrap?.querySelector('input');
            const initialPhone = normalizePhone(form.dataset.originalPhone ?? (form.hasAttribute('data-form-retry') ? '' : phone.value));
            let originalName = form.dataset.originalGuardianName ?? name.value;
            let searched = '';
            let timer;
            view.cleanup(() => clearTimeout(timer));
            let revision = 0;

            function notice(message = '', state = '') {
                banner.textContent = message;
                banner.className = 'guardian-lookup-banner ' + (message ? state : 'is-hidden');
            }

            function showPassword(visible) {
                if (!passwordWrap || !password) return;
                passwordWrap.classList.toggle('is-hidden', !visible);
                password.disabled = !visible;
                if (!visible) {
                    passwordRequests.delete(password);
                    password.value = '';
                } else {
                    prefill(passwordWrap);
                }
            }

            async function lookup() {
                const number = normalizePhone(phone.value);
                if (!/^5\d{9}$/.test(number) || number === initialPhone || number === searched) return;
                searched = number;
                const current = revision;
                notice('Veli kaydı aranıyor…');
                try {
                    const data = await getJson('/api/guardians/lookup?phone=' + encodeURIComponent(number));
                    if (revision !== current) return;
                    if (!data.valid) {
                        showPassword(false);
                        const message = data.message || 'Geçerli bir veli telefonu girin.';
                        phone.setCustomValidity(message);
                        notice(message, 'field-warning');
                        return;
                    }
                    if (data.found && data.guardian) {
                        const guardian = data.guardian;
                        const children = (guardian.children || []).map(child =>
                            child.full_name + (child.class_name ? ' (' + child.class_name + ')' : '')
                        );
                        name.value = guardian.full_name;
                        name.readOnly = true;
                        showPassword(false);
                        notice('Kayıtlı Veli Bulundu: ' + guardian.full_name + (children.length ? ' · ' + children.join(', ') : ''), 'is-found');
                    } else {
                        showPassword(true);
                        notice('Bu telefonla kayıtlı veli yok. Kaydettiğinizde yeni veli hesabı açılacak.', 'is-new');
                    }
                } catch {
                    if (revision !== current) return;
                    searched = '';
                    showPassword(true);
                    notice('Veli kaydı sorgulanamadı. Numarayı kontrol edin veya veli bilgilerini girin.');
                }
            }

            form.addEventListener('reset', () => {
                clearTimeout(timer);
                revision++;
                searched = '';
                originalName = form.dataset.originalGuardianName ?? name.defaultValue;
                name.readOnly = false;
                phone.setCustomValidity('');
                notice();
                showPassword(!form.hasAttribute('data-original-phone'));
            });
            name.addEventListener('input', () => {
                if (phone.value === initialPhone) originalName = name.value;
            });
            phone.addEventListener('input', () => {
                clearTimeout(timer);
                revision++;
                searched = '';
                phone.setCustomValidity('');
                if (name.readOnly || (initialPhone && name.value === originalName)) name.value = '';
                name.readOnly = false;
                notice();
                if (initialPhone && phone.value === initialPhone) {
                    name.value = originalName;
                    showPassword(false);
                    return;
                }
                showPassword(initialPhone === '' || /^5\d{9}$/.test(phone.value));
                timer = setTimeout(lookup, 250);
            });
            phone.addEventListener('blur', lookup);
            if (form.hasAttribute('data-form-retry') && normalizePhone(phone.value) !== initialPhone) {
                lookup();
            }
        });

        select('[data-dept-filter]').forEach(department => {
            const classes = document.getElementById(department.dataset.deptFilter);
            const options = Array.from(classes.options);
            const empty = new Option('Bu alanda henüz sınıf tanımlı değil', '');
            empty.disabled = true;
            empty.dataset.emptyPlaceholder = '';
            function syncClasses() {
                empty.remove();
                const previous = classes.value;
                const visible = options.filter(option => {
                    const show = !department.value || !option.dataset.deptId || option.dataset.deptId === department.value;
                    option.disabled = !show;
                    option.hidden = !show;
                    return show;
                });
                classes.setCustomValidity(visible.length ? '' : 'Bu alanda henüz sınıf tanımlı değil.');
                if (visible.length) {
                    classes.value = visible.some(option => option.value === previous) ? previous : visible[0].value;
                } else {
                    classes.add(empty);
                    empty.selected = true;
                }
            }
            department.addEventListener('change', syncClasses);
            department.form.addEventListener('reset', () => queueMicrotask(() => {
                classes.value = classes.dataset.defaultValue;
                syncClasses();
            }));
            syncClasses();
        });

        select('[data-table-filter]').forEach(input => {
            const list = document.getElementById(input.dataset.tableFilter);
            if (!list) return;
            const control = input.closest('[data-filter-control]');
            if (control) control.hidden = false;
            const status = document.querySelector('[data-filter-status="' + list.id + '"]');
            const rows = select('tbody tr, [data-filter-row]', list);
            // Capture record values before mobile column headings are inserted.
            const searchText = Array.from(rows, row => row.dataset.filterText || row.textContent);
            const applyFilter = () => {
                const fold = value => value.toLocaleLowerCase('tr').normalize('NFD')
                    .replace(/[\u0300-\u036f]/g,'').replace(/ı/g,'i').trim().replace(/\s+/g,' ');
                const query = fold(input.value);
                const digits = query.replace(/\D/g,'').replace(/^(?:0090|90|0)(?=5\d{9}$)/,'');
                const isPhone = /^[+0-9().\s-]+$/.test(query) && /^5\d{9}$/.test(digits);
                let count = 0;
                rows.forEach((row, index) => {
                    const text = searchText[index];
                    const phoneMatch = isPhone && Array.from(row.querySelectorAll('td')).some(cell =>
                        cell.textContent.replace(/\D/g,'').includes(digits));
                    row.hidden = !(phoneMatch || fold(text).includes(query));
                    if (!row.hidden) count++;
                });
                if (status) status.textContent = query ? (count ? count + ' kayıt bulundu.' : 'Eşleşen kayıt yok.') : '';
            };
            input.addEventListener('input', applyFilter);
            // History navigation may restore form values after pageshow.
            view.on(window, 'pageshow', () => setTimeout(applyFilter, 0));
            applyFilter();
        });

        select('[data-mobile-records]').forEach(table => {
            const headers = Array.from(table.tHead.rows[0].cells);
            const rows = Array.from(table.tBodies[0].rows);
            if (!rows.every(row => row.cells.length === headers.length)) return;
            rows.forEach(row => Array.from(row.cells).forEach((cell, index) => {
                const label = document.createElement('span');
                label.className = 'mobile-cell-label';
                label.setAttribute('aria-hidden', 'true');
                label.textContent = headers[index].textContent.trim();
                cell.prepend(label);
            }));
            table.classList.add('record-layout');
        });

        select('[data-print-page]').forEach(button => button.addEventListener('click', () => window.print()));
    })();

    document.querySelectorAll('[data-student-guardian-form][data-school-id], form:has(#teacher-email), form:has(#off-email)').forEach(form => {
        for (const name of (form.dataset.schoolId ? ['email', 'student_no', 'phone'] : ['email'])) {
            const field = form.elements.namedItem(name);
            if (!field) continue;
            const hint = document.createElement('small');
            hint.id = field.id + '-check';
            hint.setAttribute('role', 'status');
            field.after(hint);
            field.setAttribute('aria-describedby', hint.id);
            let revision = 0;
            let timer;
            view.cleanup(() => clearTimeout(timer));
            form.addEventListener('reset', () => {
                clearTimeout(timer);
                revision++;
                hint.textContent = '';
            });
            field.addEventListener('input', () => {
                revision++;
                clearTimeout(timer);
                hint.textContent = field.validity.typeMismatch ? 'E-postayı ad@ornek.com biçiminde yazın.' : '';
                if (!hint.textContent) timer = setTimeout(checkValue, 500);
            });
            field.addEventListener('blur', () => {
                clearTimeout(timer);
                if (!field.validity.typeMismatch) checkValue();
            });
            async function checkValue() {
                const value = field.value.trim();
                if (!value) return;
                const check = ++revision;
                const query = new URLSearchParams({type: name, value, school_id: form.dataset.schoolId});
                try {
                    const response = await fetch('/api/check-unique?' + query, {cache: 'no-store', signal: view.signal});
                    if (!response.ok) return;
                    const result = await response.json();
                    if (revision === check) hint.textContent = result.message || '';
                } catch { /* The server validates again on submission. */ }
            }
        }
    });
    document.querySelectorAll('[data-auto-password], [data-password-rules]').forEach(input => {
        const hint = document.createElement('small');
        hint.id = input.id + '-rules';
        hint.setAttribute('aria-live', 'polite');
        input.setAttribute('aria-describedby', hint.id);
        hint.textContent = '8–72 karakter kullanın. İlk karakter 0 olamaz.';
        input.closest('.field')?.append(hint);
        function validatePassword() {
            const value = input.value.trim();
            const length = new TextEncoder().encode(value).length;
            const invalid = value !== '' && (length < 8 || length > 72 || value.startsWith('0'));
            hint.textContent = invalid ? 'Şifre 8–72 karakter olmalı ve 0 ile başlamamalı.' :
                (input.value ? 'Şifre kurallara uygun.' : '8–72 karakter kullanın. İlk karakter 0 olamaz.');
            hint.classList.toggle('field-warning', invalid);
            if (invalid) input.setAttribute('aria-invalid', 'true');
            else input.removeAttribute('aria-invalid');
            input.setCustomValidity(invalid ? hint.textContent : '');
        }
        input.addEventListener('input', validatePassword);
        input.form.addEventListener('reset', () => queueMicrotask(validatePassword));
    });

    document.querySelector('[data-form-error]:not(.create-dialog [data-form-error])')?.focus();

    /* Return to the list that opened this record. Keep the hierarchy as a fallback. */
    (() => {
        const back = document.querySelector('.workspace-back');
        if (!back || !view.referrer) return;
        const source = new URL(view.referrer);
        if (source.origin !== location.origin) return;
        const from = source.pathname;
        const student = /^\/students\/\d+$/.test(location.pathname);
        const guardian = /^\/guardians\/\d+$/.test(location.pathname);
        let label;
        if (student && /^\/classes\/\d+$/.test(from)) label = 'Sınıf listesine dön';
        if (student && /^\/departments\/\d+$/.test(from) && source.searchParams.get('tab') === 'students') label = 'Alan öğrencilerine dön';
        if (guardian && /^\/students\/\d+$/.test(from)) label = 'Öğrenci profiline dön';
        if (guardian && /^\/departments\/\d+$/.test(from) && source.searchParams.get('tab') === 'guardians') label = 'Veliler listesine dön';
        if (student && /^\/departments\/\d+$/.test(from) && source.searchParams.get('tab') === 'guardians') label = 'Veliler listesine dön';
        if (!label) return;
        back.href = source.pathname + source.search;
        back.title = label;
        back.setAttribute('aria-label', label);
        const links = [back, ...document.querySelectorAll('main [data-class-list], .breadcrumbs__link')];
        for (const link of links) {
            if (link.href !== back.href) continue;
            link.addEventListener('click', e => {
                if (e.defaultPrevented || e.button || e.ctrlKey || e.shiftKey || e.altKey || e.metaKey) return;
                const nav = window.navigation;
                if (!nav) return;
                const entries = nav.entries();
                let i = nav.currentEntry.index - 1;
                while (i >= 0 && entries[i].url?.split('#')[0] === location.href.split('#')[0]) i--;
                if (i < 0 || entries[i].url?.split('#')[0] !== link.href) return;
                e.preventDefault();
                nav.traverseTo(entries[i].key).finished.catch(() => location.assign(link.href));
            });
        }
    })();


    (() => {
        const trigger = document.querySelector('[data-open-create="create-official"]');
        const form = document.querySelector('#create-official');
        const workplace = form?.querySelector('#off-wp');
        if (trigger && workplace && form.showModal) {
            for (const link of document.querySelectorAll('[data-link-official]')) {
                link.hidden = false;
                link.addEventListener('click', () => {
                    workplace.value = link.dataset.linkOfficial;
                    if (!workplace.value) return;
                    trigger.click();
                    form.addEventListener('close', () => link.focus({preventScroll:true}), {once:true});
                });
            }
        }
        if (location.hash === '#assign' && !document.querySelector('dialog[open]')) {
            const first = document.querySelector('#as-wp');
            if (first) view.ready(() => {
                if (!document.activeElement.matches('body, #main-content, #assign')) return;
                first.focus({preventScroll:true});
            });
        }
    })();

    (() => {
     const sections = document.querySelector('.profile-section-links');
     if (sections) {
        const header = document.querySelector('.workspace-header');
        const links = [...sections.querySelectorAll('a[href^="#"]')];
        const measure = () => {
            const sticky = header && ['sticky','fixed'].includes(getComputedStyle(header).position);
            const head = sticky ? header.offsetHeight : 0;
            const bar = innerHeight - head >= 300 ? sections.offsetHeight : 0;
            sections.style.position = bar ? 'sticky' : 'static';
            sections.style.top = head + 'px';
            for (const link of links) {
                const panel = document.getElementById(link.hash.slice(1));
                if (panel) panel.style.scrollMarginTop = (head + bar + 12) + 'px';
            }
        };
        const mark = (target = links.find(a => a.hash === location.hash) || links[0]) => {
            for (const a of links) {
                if (a === target) a.setAttribute('aria-current','location');
                else a.removeAttribute('aria-current');
            }
            if (target && sections.scrollWidth > sections.clientWidth) {
                const rect = target.getBoundingClientRect(), parent = sections.getBoundingClientRect();
                if (rect.left < parent.left || rect.right > parent.right)
                    sections.scrollLeft += rect.left - parent.left - (parent.width-rect.width)/2;
            }
        };
        measure();
        mark();
        view.on(window, 'resize',measure);
        if (header && window.ResizeObserver) {
            const observer = new ResizeObserver(measure);
            observer.observe(header);
            view.cleanup(() => observer.disconnect());
        }
        view.on(window, 'hashchange', () => mark());
        let queued = false;
        view.on(window, 'scroll', () => {
            if (queued) return;
            queued = true;
            requestAnimationFrame(() => {
                queued = false;
                const edge = Math.max(0, sections.getBoundingClientRect().bottom);
                const items = links.map(a => ({a, r:document.getElementById(a.hash.slice(1))?.getBoundingClientRect()}))
                    .filter(({r}) => r && r.bottom > edge + 16 && r.top < innerHeight - 20);
                // A click near the bottom can show two headings side by side.
                if (items.some(({a,r}) => a.hash === location.hash && r.top >= edge - 14)) return mark();
                if (items.length) mark(items.sort((x,y)=>Math.abs(x.r.top-edge)-Math.abs(y.r.top-edge))[0].a);
            });
        }, {passive:true});
     }
     const form = document.querySelector('#report-filter');
     if (!form) return;
     const csv = document.querySelector('main a[download]');
     const print = document.querySelector('main [data-print-page]');
     const note = document.querySelector('#pending-filters');
     const url = csv.getAttribute('href');
     const initial = form.cloneNode(true);
     initial.reset();
     const baseline = new URLSearchParams(new FormData(initial)).toString();
     function refresh() {
        const dirty = new URLSearchParams(new FormData(form)).toString() !== baseline;
        note.hidden = !dirty;
        print.disabled = dirty;
        if (dirty) {
            csv.removeAttribute('href');
            csv.setAttribute('aria-disabled','true');
        } else {
            csv.setAttribute('href', url);
            csv.removeAttribute('aria-disabled');
        }
     }
     form.addEventListener('input', refresh);
     form.addEventListener('change', refresh);
     view.on(window, 'pageshow',()=>setTimeout(refresh,0));
     refresh();
    })();
});
