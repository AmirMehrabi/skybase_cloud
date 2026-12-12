function createInvoice() {
    return {
        customers: [],
        subscriptions: [],
        search: '',
        subscriptionSearch: '',
        selectedCustomer: null,
        endpoints: {},
        loadingCustomers: false,
        loadingSubscriptions: false,
        customerLookupFailed: false,
        subscriptionLookupFailed: false,
        customerRequest: 0,
        subscriptionRequest: 0,
        errors: [],
        busy: false,
        review: null,
        nextKey: 0,
        form: { customer_id: '', reference_subscription_id: '', due_date: '', notes: '', items: [] },

        async init() {
            const { customers, duplicate, dueDate, ...endpoints } = this.$el.dataset;
            this.endpoints = endpoints;
            this.customers = JSON.parse(customers || '[]');
            this.form.due_date = dueDate;

            const source = JSON.parse(duplicate || 'null');
            if (source) {
                this.form.notes = source.notes || '';
                this.form.items = source.items.map(item => ({ ...item, key: this.nextKey++ }));
            }
            if (!this.form.items.length) this.addItem();
            if (source) await this.chooseCustomer(source.customer, source.reference);
        },

        addItem() {
            this.form.items.push({ key: this.nextKey++, description: '', quantity: '1', unit_price: '' });
        },

        get customerName() {
            return this.selectedCustomer?.name || '';
        },

        get subscriptionCode() {
            return this.subscriptions.find(subscription => String(subscription.id) === this.form.reference_subscription_id)?.subscription_code;
        },

        get filteredSubscriptions() {
            const search = this.subscriptionSearch.trim().toLowerCase();
            return this.subscriptions.filter(subscription => subscription.subscription_code.toLowerCase().includes(search));
        },

        money(amount) {
            return new Intl.NumberFormat(undefined, { style: 'currency', currency: this.review.currency || 'USD', currencyDisplay: 'code' }).format(amount);
        },

        async lookup(params) {
            const url = new URL(this.endpoints.options, window.location.origin);
            url.search = new URLSearchParams(params);
            const response = await fetch(url, { headers: { Accept: 'application/json' } });
            if (!response.ok || !response.headers.get('content-type')?.includes('application/json')) {
                throw new Error('Invoice lookup failed.');
            }
            return response.json();
        },

        async loadCustomers() {
            const request = ++this.customerRequest;
            const search = this.search;
            this.loadingCustomers = true;
            this.customerLookupFailed = false;
            try {
                const results = await this.lookup({ search });
                if (request === this.customerRequest && search === this.search) this.customers = results;
            } catch {
                if (request === this.customerRequest) this.customerLookupFailed = true;
            } finally {
                if (request === this.customerRequest) this.loadingCustomers = false;
            }
        },

        async chooseCustomer(customer, reference = null) {
            this.selectedCustomer = customer;
            this.form.customer_id = String(customer.id);
            this.form.reference_subscription_id = '';
            this.subscriptionSearch = '';
            this.subscriptions = [];
            await this.loadSubscriptions(reference);
        },

        async loadSubscriptions(reference = null) {
            const request = ++this.subscriptionRequest;
            this.loadingSubscriptions = true;
            this.subscriptionLookupFailed = false;
            try {
                const results = await this.lookup({ customer_id: this.form.customer_id });
                if (request !== this.subscriptionRequest) return;
                this.subscriptions = results;
                if (reference !== null && results.some(subscription => String(subscription.id) === String(reference))) {
                    this.form.reference_subscription_id = String(reference);
                }
            } catch {
                if (request === this.subscriptionRequest) this.subscriptionLookupFailed = true;
            } finally {
                if (request === this.subscriptionRequest) this.loadingSubscriptions = false;
            }
        },

        async submit() {
            if (this.busy) return;
            this.errors = [];
            if (!this.form.customer_id) {
                this.errors = ['Select a customer before reviewing the invoice.'];
                return;
            }
            this.busy = true;
            const issuing = Boolean(this.review);
            try {
                const response = await fetch(issuing ? this.endpoints.store : this.endpoints.review, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': this.endpoints.csrf,
                    },
                    body: JSON.stringify({
                        ...this.form,
                        items: this.form.items.map(({ description, quantity, unit_price }) => ({ description, quantity, unit_price })),
                        submission_key: this.endpoints.submissionKey,
                        review_token: this.review?.review_token,
                    }),
                });
                if (response.redirected) {
                    window.location.assign(response.url);
                    return;
                }

                const data = await response.json();
                if (!response.ok) {
                    this.errors = data.errors ? Object.values(data.errors).flat() : [data.message || 'Unable to save the invoice.'];
                    if (response.status === 422) this.review = null;
                    return;
                }
                this.review = data;
            } catch {
                this.errors = ['The request could not be completed. Try again.'];
            } finally {
                this.busy = false;
            }
        },
    };
}
