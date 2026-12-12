function createInvoice() {
    return {
        customers: [],
        subscriptions: [],
        search: '',
        errors: [],
        busy: false,
        review: null,
        nextKey: 0,
        form: { customer_id: '', reference_subscription_id: '', due_date: '', notes: '', items: [] },

        async init() {
            this.form.due_date = this.$el.dataset.dueDate;
            const duplicate = JSON.parse(this.$el.dataset.duplicate || 'null');
            if (duplicate) {
                this.customers = [duplicate.customer];
                this.form.customer_id = String(duplicate.customer.id);
                this.form.notes = duplicate.notes || '';
                this.form.items = duplicate.items.map(item => ({ ...item, key: this.nextKey++ }));
                await this.loadSubscriptions();
                if (this.subscriptions.some(subscription => subscription.id === duplicate.reference)) {
                    this.form.reference_subscription_id = String(duplicate.reference);
                }
            }
            if (!this.form.items.length) this.addItem();
            this.loadCustomers();
        },

        addItem() {
            this.form.items.push({ key: this.nextKey++, description: '', quantity: '1', unit_price: '' });
        },

        get customerName() {
            return this.customers.find(customer => String(customer.id) === String(this.form.customer_id))?.name;
        },

        get subscriptionCode() {
            return this.subscriptions.find(subscription => String(subscription.id) === String(this.form.reference_subscription_id))?.subscription_code;
        },

        money(amount) {
            return new Intl.NumberFormat(undefined, { style: 'currency', currency: this.review.currency || 'USD', currencyDisplay: 'code' }).format(amount);
        },

        async lookup(params) {
            const response = await fetch(this.$el.dataset.options + '?' + new URLSearchParams(params), {
                headers: { Accept: 'application/json' },
            });
            if (!response.ok) {
                throw new Error('Unable to load invoice options. Try again.');
            }
            return response.json();
        },

        async loadCustomers() {
            const search = this.search;
            try {
                const results = await this.lookup({ search });
                if (search !== this.search) return;
                const selected = this.customers.find(customer => String(customer.id) === String(this.form.customer_id));
                this.customers = selected && !results.some(customer => customer.id === selected.id) ? [selected, ...results] : results;
            } catch (error) {
                this.errors = [error.message];
            }
        },

        async loadSubscriptions() {
            const customer = this.form.customer_id;
            this.form.reference_subscription_id = '';
            this.subscriptions = [];
            if (!customer) return;
            try {
                const results = await this.lookup({ customer_id: customer });
                if (customer === this.form.customer_id) this.subscriptions = results;
            } catch (error) {
                this.errors = [error.message];
            }
        },

        async submit() {
            if (this.busy) return;
            this.busy = true;
            this.errors = [];
            const issuing = Boolean(this.review);
            try {
                const response = await fetch(issuing ? this.$el.dataset.store : this.$el.dataset.review, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': this.$el.dataset.csrf,
                    },
                    body: JSON.stringify({
                        ...this.form,
                        items: this.form.items.map(({ description, quantity, unit_price }) => ({ description, quantity, unit_price })),
                        submission_key: this.$el.dataset.submissionKey,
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
