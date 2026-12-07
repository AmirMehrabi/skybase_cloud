export function createSubscriptionDnsQueries(endpoint) {
    return {
        from: '',
        to: '',
        report: null,
        error: '',
        loading: false,
        requested: false,

        async load(page = 1, preserveRange = false) {
            if (this.loading) {
                return;
            }

            const start = new Date(this.from);
            const end = new Date(this.to);
            this.requested = true;
            this.loading = true;
            this.error = '';

            const search = new URLSearchParams({ page });
            if (preserveRange && this.report) {
                search.set('from', this.report.from);
                search.set('to', this.report.to);
            } else if (this.from || this.to) {
                if (!Number.isFinite(start.getTime()) || !Number.isFinite(end.getTime())) {
                    this.error = 'Choose both a start and an end time.';
                    this.report = null;
                    this.loading = false;
                    return;
                }
                search.set('from', start.toISOString());
                search.set('to', end.toISOString());
            }

            try {
                const response = await fetch(endpoint + '?' + search, {
                    headers: { Accept: 'application/json' },
                    cache: 'no-store',
                });
                const data = await response.json();
                if (!response.ok) {
                    this.error = response.status === 422 ? data.message : 'DNS query history is temporarily unavailable.';
                    this.report = null;
                    return;
                }
                this.report = data;
            } catch {
                this.error = 'DNS query history is temporarily unavailable.';
                this.report = null;
            } finally {
                this.loading = false;
            }
        },

        formatTime(value) {
            return new Date(value).toLocaleString();
        },
    };
}
