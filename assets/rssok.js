(function () {
    'use strict';

    var root = document.documentElement;

    /* 日间 / 夜间模式切换 */
    var toggle = document.getElementById('modeToggle');
    if (toggle) {
        toggle.addEventListener('click', function () {
            var next = root.dataset.mode === 'dark' ? 'light' : 'dark';
            root.dataset.mode = next;
            try {
                localStorage.setItem('site-mode', next);
            } catch (err) {}
        });
    }

    /* 每个分类独立的“加载更多网站”：AJAX 分页，服务端只返回新卡片 */
    document.querySelectorAll('[data-action="category-more"]').forEach(function (btn) {
        var section = btn.closest('.category');
        var grid = section ? section.querySelector('.feed-grid') : null;
        if (!grid) return;

        var ajaxUrl = btn.dataset.ajax || '';
        var cat = btn.dataset.cat || '';
        var limit = parseInt(btn.dataset.limit || '6', 10) || 6;
        var offset = parseInt(btn.dataset.offset || '6', 10) || limit;
        var total = parseInt(btn.dataset.total || '0', 10) || 0;
        var busy = false;

        var text = btn.querySelector('.lm-text');
        var spinner = btn.querySelector('.lm-spinner');

        function hide() {
            btn.style.display = 'none';
        }

        function idle() {
            busy = false;
            btn.disabled = false;
            if (spinner) spinner.style.display = 'none';
            if (text) text.textContent = '加载更多网站';
        }

        function sync() {
            if (!total) return;
            if (grid.querySelectorAll('.feed-card').length >= total) hide();
        }

        btn.addEventListener('click', function () {
            if (busy) return;
            if (!ajaxUrl || !cat) return;

            busy = true;
            btn.disabled = true;
            btn.setAttribute('aria-busy', 'true');
            if (spinner) spinner.style.display = '';
            if (text) text.textContent = '加载中…';

            var body = new URLSearchParams();
            body.append('cat', cat);
            body.append('offset', String(offset));
            body.append('limit', String(limit));

            var controller = typeof AbortController === 'function' ? new AbortController() : null;
            var timer = window.setTimeout(function () {
                if (controller) controller.abort();
            }, 20000);

            fetch(ajaxUrl, {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
                body: body.toString(),
                signal: controller ? controller.signal : undefined
            })
                .then(function (res) {
                    if (!res.ok) throw new Error('http ' + res.status);
                    return res.json();
                })
                .then(function (json) {
                    if (!json || !json.success || !json.data) {
                        throw new Error('bad response');
                    }

                    grid.insertAdjacentHTML('beforeend', json.data.html || '');

                    offset = parseInt(json.data.next || '0', 10) || (offset + limit);
                    total = parseInt(json.data.total || String(total), 10) || total;

                    idle();
                    sync();

                    if (!json.data.has_more || offset >= total) hide();
                })
                .catch(function () {
                    idle();
                    if (text) text.textContent = '加载失败，点击重试';
                })
                .then(function () {
                    window.clearTimeout(timer);
                    btn.removeAttribute('aria-busy');
                });
        });

        sync();
    });

    /* 分类二级导航：点击跳转 + 滚动高亮（含滚到底部时高亮最后一个分类） */
    var catnav = document.querySelector('.catnav');
    if (catnav) {
        var track = catnav.querySelector('.catnav-track');
        var topbar = document.querySelector('.topbar');
        var chips = Array.prototype.slice.call(catnav.querySelectorAll('.catnav-chip'));
        var sections = chips.map(function (chip) {
            return document.getElementById(chip.dataset.target);
        }).filter(Boolean);

        var headH = 0;
        var lockUntil = 0;

        function setup() {
            var topbarH = topbar ? topbar.offsetHeight : 0;
            headH = topbarH + catnav.offsetHeight;

            var style = document.documentElement.style;
            style.setProperty('--topbar-h', topbarH + 'px');
            style.setProperty('--head-h', headH + 'px');
        }

        function centerChip(chip) {
            if (!track || !track.clientWidth) return;

            var left = chip.offsetLeft - (track.clientWidth - chip.offsetWidth) / 2;
            try {
                track.scrollTo({ left: Math.max(0, left), behavior: 'smooth' });
            } catch (err) {
                track.scrollLeft = Math.max(0, left);
            }
        }

        function activate(index, withCenter) {
            chips.forEach(function (chip, i) {
                var on = i === index;
                chip.classList.toggle('is-active', on);

                if (on) {
                    chip.setAttribute('aria-current', 'true');
                    if (withCenter) centerChip(chip);
                } else {
                    chip.removeAttribute('aria-current');
                }
            });
        }

        function update() {
            if (!sections.length || Date.now() < lockUntil) return;

            var line = headH + Math.min(140, window.innerHeight * 0.22);
            var active = 0;

            sections.forEach(function (sec, i) {
                if (sec.getBoundingClientRect().top <= line) active = i;
            });

            // 滚到底部时最后一个分类到不了激活线，这里强制高亮最后一个
            var docH = Math.max(document.documentElement.scrollHeight, document.body.scrollHeight);
            if (window.innerHeight + window.scrollY >= docH - 2) {
                active = sections.length - 1;
            }

            activate(active, false);
        }

        chips.forEach(function (chip, i) {
            chip.addEventListener('click', function (ev) {
                var sec = document.getElementById(chip.dataset.target);
                if (!sec) return;

                ev.preventDefault();
                lockUntil = Date.now() + 700;
                activate(i, true);

                var rect = sec.getBoundingClientRect();
                var top = Math.max(0, rect.top + (window.pageYOffset || 0) - headH - 10);

                try {
                    window.scrollTo({ top: top, behavior: 'smooth' });
                } catch (err) {
                    window.scrollTo(0, top);
                }

                // 平滑滚动在部分环境会被打断，这里兜底确保真的到位
                window.setTimeout(function () {
                    var now = window.pageYOffset || 0;
                    if (Math.abs(now - top) > 40) {
                        window.scrollTo(0, top);
                    }
                }, 450);

                if (window.history && history.replaceState) {
                    try { history.replaceState(null, '', '#' + chip.dataset.target); } catch (err) {}
                }
            });
        });

        var ticking = false;
        window.addEventListener('scroll', function () {
            if (ticking) return;
            ticking = true;

            requestAnimationFrame(function () {
                ticking = false;
                update();
            });
        }, { passive: true });

        // 兜底：某些环境（无真实滚轮 / 程序化滚动）不派发 scroll 事件，用位置轮询保证高亮跟随
        var lastY = -1;
        window.setInterval(function () {
            if (document.hidden) return;
            var y = window.pageYOffset || document.documentElement.scrollTop || 0;
            if (y !== lastY) {
                lastY = y;
                update();
            }
        }, 350);

        window.addEventListener('resize', function () {
            setup();
            update();
        });

        setup();
        update();
    }
})();
