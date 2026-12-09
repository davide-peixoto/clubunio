(() => {
    if (window.ClubhouseSignage) { window.ClubhouseSignage.scan(); return; }
    const mounted = new WeakMap();
    function mount(board, initialPage = 0) {
        const signature = [board.dataset.locale,board.dataset.timezone,board.dataset.kiosk].join('|');
        if (mounted.get(board)?.signature === signature) return;
        mounted.get(board)?.dispose();
        const mobile = () => matchMedia('(max-width:700px)').matches;
        const locale = board.dataset.locale || 'de';
        const zone = board.dataset.timezone || 'Europe/Zurich';
        const clock = new Intl.DateTimeFormat(locale, {timeZone:zone,hour:'2-digit',minute:'2-digit'});
        const date = new Intl.DateTimeFormat(locale, {timeZone:zone,weekday:'long',day:'numeric',month:'long'});
        let page = initialPage, refreshing = false, groups = [];
        function show() {
            groups.forEach(g => {
                const active = page % g.pages.length;
                g.rows.forEach(row => { row.hidden = !mobile() && !g.pages[active].includes(row); });
                const counter = g.element.parentElement.querySelector('[data-chs-counter]');
                if (counter) counter.textContent = !mobile() && g.pages.length > 1 ? `${active+1}/${g.pages.length}` : '';
            });
        }
        function layout() {
            groups = [...board.querySelectorAll('[data-chs-pages]')].map(element => {
                const rows = [...element.querySelectorAll('[data-chs-row]')];
                rows.forEach(row => { row.hidden = false; });
                const maximum = Number(element.dataset.chsSize) || 4;
                const pages = []; let batch = [], used = 0;
                const available = Math.max(1, element.clientHeight - 4);
                const logos = element.classList.contains('chs-logo-pages');
                const columns = getComputedStyle(element).columnCount === '2' ? 2 : 1;
                rows.forEach(row => {
                    const height = row.getBoundingClientRect().height;
                    if (batch.length && (batch.length >= maximum || (!logos && used + height > available * columns))) {
                        pages.push(batch); batch = []; used = 0;
                    }
                    batch.push(row); used += height;
                });
                if (batch.length) pages.push(batch);
                return {element,rows,pages:pages.length ? pages : [[]]};
            });
            show();
        }
        board.querySelectorAll('img').forEach(img => {
            img.addEventListener('error', () => { img.hidden = true; });
            img.addEventListener('load', layout, {once:true});
        });
        const observer = new ResizeObserver(layout); observer.observe(board);
        const mutations = new MutationObserver(records => {
            if (records.some(r => !r.target.parentElement?.closest('[data-chs-clock],[data-chs-date],[data-chs-counter]')
                && !r.target.closest?.('[data-chs-clock],[data-chs-date],[data-chs-counter]'))) layout();
        });
        mutations.observe(board,{childList:true,subtree:true});
        layout();
        const tick = setInterval(() => {
            if (!board.isConnected) { dispose(); return; }
            board.querySelector('[data-chs-clock]').textContent = clock.format(new Date());
            board.querySelector('[data-chs-date]').textContent = date.format(new Date());
        }, 1000);
        const rotate = setInterval(() => { page++; show(); }, 18000);
        const refresh = setInterval(async () => {
            if (board.dataset.kiosk !== '1' || refreshing || !board.isConnected) return;
            refreshing = true;
            try {
                const response = await fetch(location.href,{cache:'no-store',credentials:'same-origin',signal:AbortSignal.timeout(15000)});
                if ([401,403,404].includes(response.status)) { location.reload(); return; }
                if (!response.ok || response.redirected) throw new Error('Refresh unavailable');
                const doc = new DOMParser().parseFromString(await response.text(),'text/html');
                const next = doc.querySelector('[data-clubhouse-signage]');
                if (!next) throw new Error('Invalid display response');
                board.replaceWith(next); dispose(); mount(next,page);
            } catch (_) {
                board.querySelector('.chs-stale').hidden = false;
            } finally { refreshing = false; }
        }, 60000);
        const dispose = () => {clearInterval(tick);clearInterval(rotate);clearInterval(refresh);observer.disconnect();mutations.disconnect();mounted.delete(board);};
        mounted.set(board,{signature,dispose});
    }
    const scan = () => document.querySelectorAll('[data-clubhouse-signage]').forEach(mount);
    window.ClubhouseSignage = {scan};
    document.addEventListener('DOMContentLoaded',scan);
    document.addEventListener('livewire:navigated',scan);
    document.addEventListener('livewire:initialized',() => {
        window.Livewire?.hook('morphed',scan);
    });
    scan();
})();
