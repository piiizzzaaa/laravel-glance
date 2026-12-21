(() => {
    const widget = document.querySelector('[data-live-url]');
    if (!widget) return;

    const total = widget.querySelector('[data-live-total]');
    const chart = widget.querySelector('[data-live-chart]');
    const chartScale = widget.querySelector('[data-live-chart-scale]');
    const status = widget.querySelector('[data-live-status]');
    const ticker = widget.querySelector('[data-live-ticker]');
    const empty = widget.querySelector('[data-live-empty]');
    const averageResponse = widget.querySelector('[data-live-average-response]');
    const averageSize = widget.querySelector('[data-live-average-size]');
    const freshness = document.querySelector('[data-live-freshness]');
    const locale = document.documentElement.lang || undefined;
    const number = new Intl.NumberFormat(locale);
    const timeZone = widget.dataset.liveTimezone;
    const time = ticker && new Intl.DateTimeFormat(locale, { timeStyle: 'medium', timeZone });
    const dateTime = freshness && new Intl.DateTimeFormat(locale, { dateStyle: 'short', timeStyle: 'medium', timeZone });
    const formatUnit = (unit) => new Intl.NumberFormat(locale, { style: 'unit', unit, maximumFractionDigits: 1 });
    const milliseconds = ticker && formatUnit('millisecond');
    const bytes = ticker && formatUnit('byte');
    const kilobytes = ticker && formatUnit('kilobyte');
    const megabytes = ticker && formatUnit('megabyte');
    const bars = Array.from({ length: 60 }, () => document.createElement('span'));
    chart.replaceChildren(...bars);

    let timer;
    let pending;
    let renderedVisits;

    function responseLabel(value) {
        return value == null ? '—' : milliseconds.format(value);
    }

    function sizeLabel(value) {
        if (value == null) return '—';
        if (value >= 1000000) return megabytes.format(value / 1000000);
        if (value >= 1000) return kilobytes.format(value / 1000);
        return bytes.format(value);
    }

    function showVisits(visits) {
        const content = JSON.stringify(visits);
        if (content !== renderedVisits) {
            renderedVisits = content;
            ticker.replaceChildren(...visits.map((visit) => {
                const row = document.createElement('li');
                const stamp = document.createElement('time');
                const date = new Date(visit.at);
                stamp.dateTime = date.toISOString();
                stamp.textContent = time.format(date);
                const label = document.createElement('div');
                const path = document.createElement('code');
                path.textContent = visit.path ?? visit.route;
                label.append(path);

                if (visit.path !== null) {
                    const name = document.createElement('small');
                    name.textContent = visit.route;
                    label.append(name);
                }

                const metrics = document.createElement('span');
                metrics.className = 'live-ticker-metrics';
                for (const [heading, value] of [
                    [widget.dataset.responseLabel, responseLabel(visit.responseMs)],
                    [widget.dataset.sizeLabel, sizeLabel(visit.htmlBytes)],
                ]) {
                    const measurement = document.createElement('span');
                    const accessibleLabel = document.createElement('span');
                    accessibleLabel.className = 'sr-only';
                    accessibleLabel.textContent = heading + ' ';
                    measurement.title = heading;
                    measurement.append(accessibleLabel, value);
                    metrics.append(measurement);
                }

                row.append(stamp, label, metrics);
                return row;
            }));
        }

        ticker.hidden = visits.length === 0;
        empty.hidden = visits.length !== 0;
    }

    function stop() {
        clearTimeout(timer);
        const request = pending;
        pending = undefined;
        request?.abort();
    }

    async function refresh() {
        if (document.hidden || pending) return;

        clearTimeout(timer);
        const request = new AbortController();
        pending = request;
        const timeout = setTimeout(() => request.abort(), 8000);
        let delay = 3000;

        try {
            const response = await fetch(widget.dataset.liveUrl, {
                headers: { Accept: 'application/json' },
                redirect: 'error',
                signal: request.signal,
            });
            if (!response.ok) throw new Error('Live statistics unavailable');

            const snapshot = await response.json();
            if (pending !== request) return;

            const highest = Math.max(1, ...snapshot.buckets);
            bars.forEach((bar, index) => {
                bar.title = `−${59 - index} s · ${number.format(snapshot.buckets[index])}`;
                bar.style.height = `${100 * snapshot.buckets[index] / highest}%`;
            });
            total.textContent = number.format(snapshot.total);
            chart.hidden = false;
            chartScale.hidden = false;
            status.hidden = true;
            if (ticker) {
                averageResponse.textContent = responseLabel(snapshot.averageResponseMs);
                averageSize.textContent = sizeLabel(snapshot.averageHtmlBytes);
                showVisits(snapshot.visits);
            }
            if (freshness) {
                const stamp = freshness.querySelector('time');
                const date = new Date(snapshot.capturedAt);
                stamp.dateTime = date.toISOString();
                stamp.textContent = dateTime.format(date);
                freshness.hidden = false;
            }
        } catch {
            if (pending !== request) return;

            delay = 10000;
            total.textContent = '—';
            chart.hidden = true;
            chartScale.hidden = true;
            status.hidden = false;
            if (ticker) {
                averageResponse.textContent = '—';
                averageSize.textContent = '—';
                ticker.hidden = true;
                empty.hidden = true;
            }
            if (freshness) freshness.hidden = true;
        } finally {
            clearTimeout(timeout);
            if (pending === request) {
                pending = undefined;
                if (!document.hidden) timer = setTimeout(refresh, delay);
            }
        }
    }

    document.addEventListener('visibilitychange', () => {
        if (document.hidden) stop();
        else refresh();
    });
    window.addEventListener('pagehide', stop);
    window.addEventListener('pageshow', refresh);
    refresh();
})();
