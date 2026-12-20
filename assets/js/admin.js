/**
 * Jdate admin: live preview, shortcode builder and the Jalali calendar. Plain JS, no dependencies.
 * The conversion and the format tokens mirror includes/class-calendar.php; keep them in sync.
 */
(function () {
    'use strict';

    var D = window.jdateAdmin;
    var form = document.querySelector('[data-jdate-builder]');
    if (!D || !form) {
        return;
    }

    var DEFAULT_FORMAT = 'd F Y';
    var TOKENS = 'djmnFyYltHGis';
    var WEEK_SHORT = ['ش', 'ی', 'د', 'س', 'چ', 'پ', 'ج']; // Saturday first

    /* ---------- calendar maths ---------- */

    function div(a, b) {
        return Math.trunc(a / b);
    }

    function pad(n, len) {
        var s = String(n);
        while (s.length < len) {
            s = '0' + s;
        }
        return s;
    }

    function faDigits(s) {
        return String(s).replace(/\d/g, function (d) {
            return '۰۱۲۳۴۵۶۷۸۹'.charAt(d);
        });
    }

    function enDigits(s) {
        return String(s).replace(/[۰-۹]/g, function (d) {
            return '۰۱۲۳۴۵۶۷۸۹'.indexOf(d);
        }).replace(/[٠-٩]/g, function (d) {
            return '٠١٢٣٤٥٦٧٨٩'.indexOf(d);
        });
    }

    function toJalali(gy, gm, gd) {
        var gdm = [0, 31, 59, 90, 120, 151, 181, 212, 243, 273, 304, 334];
        var gy2 = gm > 2 ? gy + 1 : gy;
        var days = 355666 + (365 * gy) + div(gy2 + 3, 4) - div(gy2 + 99, 100) + div(gy2 + 399, 400) + gd + gdm[gm - 1];
        var jy = -1595 + (33 * div(days, 12053));
        var jm;
        var jd;
        days %= 12053;
        jy += 4 * div(days, 1461);
        days %= 1461;
        if (days > 365) {
            jy += div(days - 1, 365);
            days = (days - 1) % 365;
        }
        if (days < 186) {
            jm = 1 + div(days, 31);
            jd = 1 + (days % 31);
        } else {
            jm = 7 + div(days - 186, 30);
            jd = 1 + ((days - 186) % 30);
        }
        return [jy, jm, jd];
    }

    function toGregorian(jy, jm, jd) {
        jy += 1595;
        var days = -355668 + (365 * jy) + (div(jy, 33) * 8) + div((jy % 33) + 3, 4) + jd + (jm < 7 ? (jm - 1) * 31 : ((jm - 7) * 30) + 186);
        var gy = 400 * div(days, 146097);
        days %= 146097;
        if (days > 36524) {
            days--;
            gy += 100 * div(days, 36524);
            days %= 36524;
            if (days >= 365) {
                days++;
            }
        }
        gy += 4 * div(days, 1461);
        days %= 1461;
        if (days > 365) {
            gy += div(days - 1, 365);
            days = (days - 1) % 365;
        }
        var gd = days + 1;
        var leap = (gy % 4 === 0 && gy % 100 !== 0) || gy % 400 === 0;
        var sal = [0, 31, leap ? 29 : 28, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31];
        var gm = 0;
        while (gm < 13 && gd > sal[gm]) {
            gd -= sal[gm];
            gm++;
        }
        return [gy, gm, gd];
    }

    function isLeap(jy) {
        var g = toGregorian(jy, 12, 30);
        var j = toJalali(g[0], g[1], g[2]);
        return j[0] === jy && j[1] === 12 && j[2] === 30;
    }

    function monthDays(jy, jm) {
        if (jm <= 6) {
            return 31;
        }
        if (jm <= 11) {
            return 30;
        }
        return isLeap(jy) ? 30 : 29;
    }

    /** PHP weekday number (0 = Sunday) of a Jalali date. */
    function weekday(jy, jm, jd) {
        var g = toGregorian(jy, jm, jd);
        return new Date(Date.UTC(g[0], g[1] - 1, g[2])).getUTCDay();
    }

    function makeParts(jy, jm, jd, H, i, s) {
        return {jy: jy, jm: jm, jd: jd, w: weekday(jy, jm, jd), H: H, i: i, s: s};
    }

    function addDays(p, n) {
        var g = toGregorian(p.jy, p.jm, p.jd);
        var d = new Date(Date.UTC(g[0], g[1] - 1, g[2] + n));
        var j = toJalali(d.getUTCFullYear(), d.getUTCMonth() + 1, d.getUTCDate());
        return {jy: j[0], jm: j[1], jd: j[2], w: d.getUTCDay(), H: p.H, i: p.i, s: p.s};
    }

    /** '1405/07/07' (any digits, / - . separators) -> {jy, jm, jd} or null. */
    function parseDate(str) {
        var m = /^(\d{4})[\/\-.](\d{1,2})[\/\-.](\d{1,2})$/.exec(enDigits(str).trim());
        if (!m) {
            return null;
        }
        var jy = +m[1];
        var jm = +m[2];
        var jd = +m[3];
        if (jy < 1000 || jy > 3000 || jm < 1 || jm > 12 || jd < 1 || jd > monthDays(jy, jm)) {
            return null;
        }
        return {jy: jy, jm: jm, jd: jd};
    }

    function formatDate(p, format, fa) {
        var out = '';
        var escape = false;
        Array.from(format).forEach(function (ch) {
            if (escape) {
                out += ch;
                escape = false;
                return;
            }
            if (ch === '\\') {
                escape = true;
                return;
            }
            if (TOKENS.indexOf(ch) < 0) {
                out += ch;
                return;
            }
            if (ch === 'F') {
                out += D.months[p.jm - 1];
                return;
            }
            if (ch === 'l') {
                out += D.weekdays[p.w];
                return;
            }
            var num = {
                d: pad(p.jd, 2),
                j: String(p.jd),
                m: pad(p.jm, 2),
                n: String(p.jm),
                y: pad(p.jy % 100, 2),
                Y: String(p.jy),
                t: String(monthDays(p.jy, p.jm)),
                H: pad(p.H, 2),
                G: String(p.H),
                i: pad(p.i, 2),
                s: pad(p.s, 2)
            }[ch];
            out += fa ? faDigits(num) : num;
        });
        return out;
    }

    /* ---------- form access ---------- */

    function field(name) {
        return form.querySelector('[name="' + name + '"]');
    }

    function radio(name) {
        var checked = form.querySelector('input[name="' + name + '"]:checked');
        return checked ? checked.value : '';
    }

    var elDate = field('date');
    var elOffset = field('offset');
    var elFormat = form.querySelector('[data-jdate-format]');
    var elPreset = form.querySelector('[data-jdate-preset]');
    var elName = form.querySelector('[data-jdate-name]');
    var elPreview = form.querySelector('[data-jdate-preview]');
    var elCode = form.querySelector('[data-jdate-code]');
    var elNamed = form.querySelector('[data-jdate-named]');
    var elCal = form.querySelector('[data-jdate-cal]');

    function currentFormat() {
        var f = elFormat.value.trim();
        return f !== '' ? f : DEFAULT_FORMAT;
    }

    function cleanText(s) {
        return s.replace(/[\[\]"]/g, '');
    }

    /** The date the settings point to, as calendar parts, or null when the fixed date is not valid. */
    function currentParts() {
        var src = radio('source');
        if (src === 'fixed') {
            var d = parseDate(elDate.value);
            return d ? makeParts(d.jy, d.jm, d.jd, 0, 0, 0) : null;
        }
        if (src === 'offset') {
            return addDays(D.now, parseInt(enDigits(elOffset.value), 10) || 0);
        }
        return D.now;
    }

    function buildShortcode() {
        var src = radio('source');
        var parts = ['jdate'];
        var add = function (k, v) {
            parts.push(k + '="' + cleanText(v) + '"');
        };
        if (src === 'fixed') {
            var d = parseDate(elDate.value);
            if (!d) {
                return '';
            }
            add('date', d.jy + '/' + pad(d.jm, 2) + '/' + pad(d.jd, 2));
        } else if (src === 'offset') {
            var n = parseInt(enDigits(elOffset.value), 10) || 0;
            if (n !== 0) {
                add('offset', (n > 0 ? '+' : '') + n);
            }
        }
        if (currentFormat() !== DEFAULT_FORMAT) {
            add('format', currentFormat());
        }
        if (radio('digits') === 'en') {
            add('digits', 'en');
        }
        if (field('tag').value !== 'time') {
            add('tag', field('tag').value);
        }
        ['class', 'before', 'after'].forEach(function (k) {
            if (field(k).value !== '') {
                add(k, field(k).value);
            }
        });
        return '[' + parts.join(' ') + ']';
    }

    function cleanName(s) {
        return s.toLowerCase().replace(/[^a-z0-9_\-]/g, '').slice(0, 40);
    }

    function update() {
        var src = radio('source');
        form.querySelectorAll('[data-jdate-when]').forEach(function (box) {
            box.hidden = box.getAttribute('data-jdate-when') !== src;
        });

        var p = currentParts();
        var fa = radio('digits') !== 'en';
        if (p) {
            var text = formatDate(p, currentFormat(), fa);
            elPreview.textContent = field('before').value + text + field('after').value;
            elPreview.classList.remove('is-invalid');
            Array.prototype.forEach.call(elPreset.options, function (opt) {
                if (opt.value !== '__custom') {
                    opt.textContent = formatDate(p, opt.value, fa);
                }
            });
        } else {
            elPreview.textContent = 'تاریخ نامعتبر است';
            elPreview.classList.add('is-invalid');
        }
        elCode.value = buildShortcode();
        var name = cleanName(elName.value);
        elNamed.value = name !== '' ? '[jdate name="' + name + '"]' : '';
    }

    /* ---------- calendar ---------- */

    var view = {jy: D.now.jy, jm: D.now.jm};
    var calMonth;
    var calYear;
    var calGrid;

    function h(tag, attrs, text) {
        var node = document.createElement(tag);
        Object.keys(attrs || {}).forEach(function (k) {
            node.setAttribute(k, attrs[k]);
        });
        if (text) {
            node.textContent = text;
        }
        return node;
    }

    function selectDay(day) {
        elDate.value = view.jy + '/' + pad(view.jm, 2) + '/' + pad(day, 2);
        update();
        renderGrid();
    }

    function shiftMonth(delta) {
        var m = view.jm + delta;
        view.jy += Math.floor((m - 1) / 12);
        view.jm = ((m - 1) % 12 + 12) % 12 + 1;
        renderGrid();
    }

    function renderGrid() {
        calMonth.value = String(view.jm);
        calYear.value = String(view.jy);
        calGrid.textContent = '';

        var sel = parseDate(elDate.value);
        var today = D.now;
        var lead = (weekday(view.jy, view.jm, 1) + 1) % 7; // Saturday = column 0
        var i;
        for (i = 0; i < lead; i++) {
            calGrid.appendChild(h('span', {'class': 'jdate-cal__gap'}));
        }
        for (i = 1; i <= monthDays(view.jy, view.jm); i++) {
            var cls = 'jdate-cal__day';
            if (sel && sel.jy === view.jy && sel.jm === view.jm && sel.jd === i) {
                cls += ' is-selected';
            }
            if (today.jy === view.jy && today.jm === view.jm && today.jd === i) {
                cls += ' is-today';
            }
            var btn = h('button', {'type': 'button', 'class': cls, 'data-day': String(i)}, faDigits(i));
            calGrid.appendChild(btn);
        }
    }

    function buildCalendar() {
        var head = h('div', {'class': 'jdate-cal__head'});
        // RTL layout: the first child sits on the right, so "previous" comes first.
        var prev = h('button', {'type': 'button', 'class': 'jdate-cal__nav', 'aria-label': 'ماه قبل'}, '›');
        var next = h('button', {'type': 'button', 'class': 'jdate-cal__nav', 'aria-label': 'ماه بعد'}, '‹');
        calMonth = h('select', {'class': 'jdate-cal__month', 'aria-label': 'ماه'});
        D.months.forEach(function (name, idx) {
            calMonth.appendChild(h('option', {'value': String(idx + 1)}, name));
        });
        calYear = h('input', {'type': 'number', 'class': 'jdate-cal__year', 'min': '1000', 'max': '3000', 'aria-label': 'سال', 'dir': 'ltr'});
        head.appendChild(prev);
        head.appendChild(calMonth);
        head.appendChild(calYear);
        head.appendChild(next);

        var names = h('div', {'class': 'jdate-cal__names', 'aria-hidden': 'true'});
        WEEK_SHORT.forEach(function (n) {
            names.appendChild(h('span', {}, n));
        });
        calGrid = h('div', {'class': 'jdate-cal__grid'});
        var todayBtn = h('button', {'type': 'button', 'class': 'button jdate-cal__today'}, 'امروز');

        elCal.appendChild(head);
        elCal.appendChild(names);
        elCal.appendChild(calGrid);
        elCal.appendChild(todayBtn);

        prev.addEventListener('click', function () {
            shiftMonth(-1);
        });
        next.addEventListener('click', function () {
            shiftMonth(1);
        });
        calMonth.addEventListener('change', function () {
            view.jm = +calMonth.value;
            renderGrid();
        });
        calYear.addEventListener('change', function () {
            var y = parseInt(calYear.value, 10);
            if (y >= 1000 && y <= 3000) {
                view.jy = y;
            }
            renderGrid();
        });
        calGrid.addEventListener('click', function (e) {
            var btn = e.target.closest('[data-day]');
            if (btn) {
                selectDay(+btn.getAttribute('data-day'));
            }
        });
        todayBtn.addEventListener('click', function () {
            view.jy = D.now.jy;
            view.jm = D.now.jm;
            selectDay(D.now.jd);
        });

        var start = parseDate(elDate.value);
        if (start) {
            view.jy = start.jy;
            view.jm = start.jm;
        }
        renderGrid();
    }

    /* ---------- copy buttons ---------- */

    function copy(input, button) {
        if (input.value === '') {
            return;
        }
        var done = function () {
            var old = button.textContent;
            button.textContent = 'کپی شد';
            window.setTimeout(function () {
                button.textContent = old;
            }, 1500);
        };
        if (navigator.clipboard && window.isSecureContext) {
            navigator.clipboard.writeText(input.value).then(done);
            return;
        }
        input.select();
        if (document.execCommand('copy')) {
            done();
        }
    }

    /* ---------- wiring ---------- */

    buildCalendar();

    form.addEventListener('input', function (e) {
        if (e.target === elDate) {
            var d = parseDate(elDate.value);
            if (d) {
                view.jy = d.jy;
                view.jm = d.jm;
            }
            renderGrid();
        }
        update();
    });
    form.addEventListener('change', update);

    elPreset.addEventListener('change', function () {
        if (elPreset.value === '__custom') {
            elFormat.hidden = false;
            elFormat.focus();
        } else {
            elFormat.value = elPreset.value;
            elFormat.hidden = true;
        }
        update();
    });

    form.querySelector('[data-jdate-copy]').addEventListener('click', function (e) {
        copy(elCode, e.currentTarget);
    });
    form.querySelector('[data-jdate-copy-named]').addEventListener('click', function (e) {
        copy(elNamed, e.currentTarget);
    });

    update();
})();
