(() => {
    'use strict';

    const root = document.documentElement;
    const motionQuery = window.matchMedia?.('(prefers-reduced-motion: reduce)') ?? null;
    const reducedMotion = () => Boolean(motionQuery?.matches);

    /* 日间 / 夜间模式切换：切换瞬间禁用过渡，避免整页颜色渐变 */
    const toggle = document.getElementById('modeToggle');
    if (toggle) {
        const syncToggle = () => {
            toggle.setAttribute('aria-pressed', root.dataset.mode === 'dark' ? 'true' : 'false');
        };

        syncToggle();

        toggle.addEventListener('click', () => {
            const next = root.dataset.mode === 'dark' ? 'light' : 'dark';
            const lock = document.createElement('style');
            lock.textContent = '*,*::before,*::after{transition:none!important}';
            document.head.appendChild(lock);

            root.dataset.mode = next;
            syncToggle();

            try {
                localStorage.setItem('site-mode', next);
            } catch {}

            void root.offsetHeight;
            requestAnimationFrame(() => lock.remove());
        });
    }

    /* 每个分类独立的“加载更多订阅源”：AJAX 分页，服务端只返回新卡片 */
    document.querySelectorAll('[data-action="category-more"]').forEach((btn) => {
        const section = btn.closest('.category');
        const grid = section?.querySelector('.feed-grid');
        if (!grid) return;

        const wrap = btn.closest('.load-more-wrap');
        const status = section.querySelector('.lm-status');
        const ajaxUrl = btn.dataset.ajax || '';
        const cat = btn.dataset.cat || '';
        const limit = Number.parseInt(btn.dataset.limit || '6', 10) || 6;
        let offset = Number.parseInt(btn.dataset.offset || '6', 10) || limit;
        let total = Number.parseInt(btn.dataset.total || '0', 10) || 0;
        let busy = false;

        const text = btn.querySelector('.lm-text');
        const spinner = btn.querySelector('.lm-spinner');

        const announce = (message) => {
            if (status) status.textContent = message;
        };

        const hide = () => {
            btn.style.display = 'none';
            wrap?.classList.add('is-done');
        };

        const idle = () => {
            busy = false;
            btn.disabled = false;
            if (spinner) spinner.style.display = 'none';
            if (text) text.textContent = '加载更多订阅源';
        };

        const sync = () => {
            if (!total) return;
            if (grid.querySelectorAll('.feed-card').length >= total) hide();
        };

        btn.addEventListener('click', async () => {
            if (busy) return;
            if (!ajaxUrl || !cat) return;

            busy = true;
            btn.disabled = true;
            btn.setAttribute('aria-busy', 'true');
            if (spinner) spinner.style.display = '';
            if (text) text.textContent = '加载中…';

            const body = new URLSearchParams({ cat, offset: String(offset), limit: String(limit) });
            const controller = typeof AbortController === 'function' ? new AbortController() : null;
            const timer = setTimeout(() => controller?.abort(), 20000);

            try {
                const res = await fetch(ajaxUrl, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
                    body: body.toString(),
                    signal: controller?.signal
                });
                const json = await res.json().catch(() => null);

                if (!res.ok || !json?.success || !json.data) {
                    throw new Error(json?.data?.message || '加载失败，请点击重试');
                }

                const beforeCount = grid.querySelectorAll('.feed-card').length;
                grid.insertAdjacentHTML('beforeend', json.data.html || '');
                const afterCount = grid.querySelectorAll('.feed-card').length;

                offset = Number.parseInt(json.data.next || '0', 10) || (offset + limit);
                total = Number.parseInt(json.data.total || String(total), 10) || total;

                idle();
                sync();

                const done = !json.data.has_more || offset >= total;
                if (done) hide();

                announce(`本次新增 ${afterCount - beforeCount} 个订阅源，当前共 ${afterCount} 个${done ? '，已全部加载' : ''}`);
            } catch (err) {
                idle();
                if (text) text.textContent = '加载失败，点击重试';
                announce(err?.name === 'AbortError' ? '请求超时，请点击重试' : (err?.message || '加载失败，请点击重试'));
            } finally {
                clearTimeout(timer);
                btn.removeAttribute('aria-busy');
            }
        });

        sync();
    });

    /* 分类二级导航：点击跳转 + 滚动高亮（含滚到底部时高亮最后一个分类） */
    const catnav = document.querySelector('.catnav');
    if (catnav) {
        const track = catnav.querySelector('.catnav-track');
        const topbar = document.querySelector('.topbar');
        const chips = [...catnav.querySelectorAll('.catnav-chip')];
        const sections = chips.map((chip) => document.getElementById(chip.dataset.target)).filter(Boolean);

        let headH = 0;
        let lockUntil = 0;

        const setup = () => {
            const topbarH = topbar ? topbar.offsetHeight : 0;
            headH = topbarH + catnav.offsetHeight;

            const style = document.documentElement.style;
            style.setProperty('--topbar-h', `${topbarH}px`);
            style.setProperty('--head-h', `${headH}px`);
        };

        const centerChip = (chip) => {
            if (!track?.clientWidth) return;

            const left = chip.offsetLeft - (track.clientWidth - chip.offsetWidth) / 2;
            try {
                track.scrollTo({ left: Math.max(0, left), behavior: reducedMotion() ? 'auto' : 'smooth' });
            } catch {
                track.scrollLeft = Math.max(0, left);
            }
        };

        const activate = (index, withCenter) => {
            chips.forEach((chip, i) => {
                const on = i === index;
                chip.classList.toggle('is-active', on);

                if (on) {
                    chip.setAttribute('aria-current', 'true');
                    if (withCenter) centerChip(chip);
                } else {
                    chip.removeAttribute('aria-current');
                }
            });
        };

        const update = () => {
            if (!sections.length || Date.now() < lockUntil) return;

            const line = headH + Math.min(140, window.innerHeight * 0.22);
            let active = 0;

            sections.forEach((sec, i) => {
                if (sec.getBoundingClientRect().top <= line) active = i;
            });

            // 滚到底部时最后一个分类到不了激活线，这里强制高亮最后一个
            const docH = Math.max(document.documentElement.scrollHeight, document.body.scrollHeight);
            if (window.innerHeight + window.scrollY >= docH - 2) {
                active = sections.length - 1;
            }

            activate(active, false);
        };

        chips.forEach((chip, i) => {
            chip.addEventListener('click', (ev) => {
                const sec = document.getElementById(chip.dataset.target);
                if (!sec) return;

                ev.preventDefault();
                lockUntil = Date.now() + 700;
                activate(i, true);

                const rect = sec.getBoundingClientRect();
                const top = Math.max(0, rect.top + window.scrollY - headH - 10);

                try {
                    window.scrollTo({ top, behavior: reducedMotion() ? 'auto' : 'smooth' });
                } catch {
                    window.scrollTo(0, top);
                }

                // 平滑滚动在部分环境会被打断，这里兜底确保真的到位
                setTimeout(() => {
                    if (Math.abs(window.scrollY - top) > 40) {
                        window.scrollTo(0, top);
                    }
                }, 450);

                if (window.history?.replaceState) {
                    try { history.replaceState(null, '', `#${chip.dataset.target}`); } catch {}
                }
            });
        });

        let ticking = false;
        window.addEventListener('scroll', () => {
            if (ticking) return;
            ticking = true;

            requestAnimationFrame(() => {
                ticking = false;
                update();
            });
        }, { passive: true });

        // 兜底：某些环境（无真实滚轮 / 程序化滚动）不派发 scroll 事件，用位置轮询保证高亮跟随
        let lastY = -1;
        setInterval(() => {
            if (document.hidden) return;
            const y = window.scrollY || document.documentElement.scrollTop || 0;
            if (y !== lastY) {
                lastY = y;
                update();
            }
        }, 350);

        window.addEventListener('resize', () => {
            setup();
            update();
        });

        setup();
        update();
    }
})();
