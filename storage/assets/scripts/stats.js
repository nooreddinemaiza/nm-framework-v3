document.addEventListener('alpine:init', () => {
    Alpine.data('statsDashboard', () => ({
        resources: [],
        resource: '',
        period: 'last_30_days',
        granularity: 'day',
        fromDate: '',
        toDate: '',
        compare: false,
        filterValues: {},
        base: '',
        csrf: '',
        loading: false,
        pageError: '',
        results: {},
        errors: {},

        initialize(element) {
            this.resources = JSON.parse(element.dataset.resources || '[]');
            this.resources.forEach(item => (item.filters || []).forEach(column => {
                this.filterValues[column] = { operator: 'eq', value: '' };
            }));
            this.base = element.dataset.base || '';
            this.csrf = element.dataset.csrf || '';
            const query = new URLSearchParams(location.search);
            this.resource = query.get('resource') || this.resources[0]?.slug || '';
            this.period = query.get('period') || this.period;
            this.granularity = query.get('granularity') || this.granularity;
            this.fromDate = query.get('from') || '';
            this.toDate = query.get('to') || '';
            this.compare = query.get('compare') === '1';
            this.resources.forEach(item => (item.filters || []).forEach(column => {
                const operator = query.get(`filter[${column}][operator]`);
                const value = query.getAll(`filter[${column}][value][]`);
                const scalar = query.get(`filter[${column}]`);
                if (operator) this.filterValues[column] = { operator, value: value.length ? value.join(',') : '' };
                else if (scalar !== null) this.filterValues[column] = { operator: 'eq', value: scalar };
            }));
            if (this.resource) this.load();
        },

        selectedWidgets() {
            return this.selectedResource()?.widgets || [];
        },

        selectedResource() {
            return this.resources.find(item => item.slug === this.resource);
        },

        query() {
            const params = new URLSearchParams({
                resource: this.resource,
                period: this.period,
                granularity: this.granularity,
                compare: this.compare ? '1' : '0'
            });
            if (this.period === 'custom' && this.fromDate && this.toDate) {
                params.set('from', this.fromDate);
                params.set('to', this.toDate);
            }
            (this.selectedResource()?.filters || []).forEach(column => {
                const filter = this.filterValues[column];
                if (!filter) return;
                const operator = filter.operator;
                const value = String(filter.value || '').trim();
                if (!['null', 'not_null'].includes(operator) && !value) return;
                if (operator === 'in' || operator === 'between') {
                    value.split(',').map(part => part.trim()).filter(Boolean).forEach(part => {
                        params.append(`filter[${column}][value][]`, part);
                    });
                } else if (!['null', 'not_null'].includes(operator)) {
                    params.set(`filter[${column}][value]`, value);
                }
                params.set(`filter[${column}][operator]`, operator);
            });
            return params;
        },

        updateUrl() {
            const params = this.query();
            history.replaceState(null, '', `${location.pathname}?${params.toString()}`);
        },

        async load() {
            if (!this.resource) return;
            if (this.period === 'custom' && (!this.fromDate || !this.toDate)) {
                this.pageError = 'Choisissez une date de début et une date de fin.';
                this.results = {};
                this.errors = {};
                return;
            }
            this.loading = true;
            this.pageError = '';
            this.errors = {};
            try {
                const response = await fetch(`${this.base}/data?${this.query()}`, {
                    headers: { Accept: 'application/json' }
                });
                const payload = await response.json();
                if (!response.ok || !payload.success) throw new Error(payload.message || 'Impossible de charger les statistiques.');
                this.results = payload.data || {};
                this.errors = payload.errors || {};
            } catch (error) {
                this.pageError = error.message || 'Impossible de charger les statistiques.';
            } finally {
                this.loading = false;
            }
        },

        async refresh() {
            this.loading = true;
            try {
                const response = await fetch(`${this.base}/refresh`, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
                    body: JSON.stringify({ resource: this.resource, csrf_token: this.csrf })
                });
                const payload = await response.json();
                if (!response.ok || !payload.success) throw new Error(payload.message || 'Impossible de rafraîchir le cache.');
                await this.load();
            } catch (error) {
                this.pageError = error.message || 'Impossible de rafraîchir le cache.';
                this.loading = false;
            }
        },

        exportUrl(format) {
            return `${this.base}/export?${this.query()}&format=${encodeURIComponent(format)}`;
        },

        exportWidgetUrl(widget, format) {
            const params = this.query();
            params.set('widget', widget);
            params.set('format', format);
            return `${this.base}/export?${params}`;
        },

        format(value) {
            return value === null || value === undefined ? '—' : new Intl.NumberFormat('fr-FR', { maximumFractionDigits: 2 }).format(value);
        },

        trend(value) {
            return ({ up: '↑ ', down: '↓ ', flat: '→ ' })[value] || '';
        },

        linePoints(points) {
            if (!points?.length) return '';
            const max = Math.max(1, ...points.map(point => Number(point.v) || 0));
            const step = points.length > 1 ? 600 / (points.length - 1) : 300;
            return points.map((point, index) => `${Math.round(index * step)},${90 - Math.round((Number(point.v) || 0) / max * 80)}`).join(' ');
        },

        barWidth(value, groups) {
            const max = Math.max(1, ...groups.map(group => Number(group.v) || 0));
            return `${Math.max(1, (Number(value) || 0) / max * 100)}%`;
        }
    }));
});
