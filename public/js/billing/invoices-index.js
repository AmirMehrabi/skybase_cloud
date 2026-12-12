function invoicesIndex() {
    return {
        invoices: window.billingInvoices || [],

        // Pagination
        currentPage: 1,
        perPage: 10,

        // Payment Modal
        paymentModalOpen: false,
        selectedInvoice: null,
        paymentAmount: '',
        paymentMethod: 'cash',
        paymentDate: new Date().toISOString().split('T')[0],

        get paginatedInvoices() {
            const start = (this.currentPage - 1) * this.perPage;
            return this.invoices.slice(start, start + this.perPage);
        },

        get totalInvoices() {
            return this.invoices.length;
        },

        get totalPages() {
            return Math.ceil(this.totalInvoices / this.perPage);
        },

        get displayedPages() {
            const pages = [];
            const maxPages = 5;
            let start = Math.max(1, this.currentPage - Math.floor(maxPages / 2));
            let end = Math.min(this.totalPages, start + maxPages - 1);

            if (end - start < maxPages - 1) {
                start = Math.max(1, end - maxPages + 1);
            }

            for (let i = start; i <= end; i++) {
                pages.push(i);
            }
            return pages;
        },

        get totalAmount() {
            return this.invoices.reduce((sum, inv) => sum + inv.total, 0);
        },

        get paidAmount() {
            return this.invoices.reduce((sum, inv) => sum + inv.paid_amount, 0);
        },

        get outstandingAmount() {
            return this.invoices.filter((invoice) => invoice.is_outstanding).reduce((sum, inv) => sum + inv.balance_due, 0);
        },

        formatCurrency(value, currency = null) {
            return window.formatMoney(value, currency || this.selectedInvoice?.currency || undefined);
        },

        getInvoiceStatusClass(status) {
            const classes = {
                draft: 'bg-gray-100 text-gray-700 border-gray-300',
                issued: 'bg-yellow-100 text-yellow-700 border-yellow-300',
                partially_paid: 'bg-blue-100 text-blue-700 border-blue-300',
                paid: 'bg-green-100 text-green-700 border-green-300',
                overdue: 'bg-red-100 text-red-700 border-red-300',
                void: 'bg-gray-100 text-gray-500 border-gray-300'
            };
            return classes[status] || 'bg-gray-100 text-gray-700 border-gray-300';
        },



        prevPage() {
            if (this.currentPage > 1) {
                this.currentPage--;
            }
        },

        nextPage() {
            if (this.currentPage < this.totalPages) {
                this.currentPage++;
            }
        },

        goToPage(page) {
            this.currentPage = page;
        },

        openPaymentModal(invoice) {
            if (!invoice.is_outstanding) {
                return;
            }

            this.selectedInvoice = invoice;
            this.paymentAmount = invoice.balance_due;
            this.paymentModalOpen = true;
        },

        async recordPayment() {
            if (!this.selectedInvoice) {
                alert('Please select an invoice.');
                return;
            }

            const response = await fetch(window.billingPaymentStoreUrl || '/billing/payments', {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': window.billingCsrfToken || ''
                },
                body: JSON.stringify({
                    invoice_id: this.selectedInvoice.id,
                    amount: this.paymentAmount,
                    payment_method: this.paymentMethod,
                    paid_at: this.paymentDate
                })
            });

            const data = await response.json();

            if (!response.ok) {
                alert(data.message || 'Could not record payment.');
                return;
            }

            Object.assign(this.selectedInvoice, data.invoice);
            this.paymentModalOpen = false;
        },

        async cancelInvoice(invoice) {
            if (!confirm(`Cancel invoice ${invoice.invoice_number}? This action cannot be undone.`)) {
                return;
            }

            const url = (window.billingInvoiceCancelUrlTemplate || '/billing/invoices/__invoice__/cancel')
                .replace('__invoice__', invoice.id);
            const response = await fetch(url, {
                method: 'PATCH',
                headers: {
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': window.billingCsrfToken || ''
                }
            });

            const data = await response.json();

            if (!response.ok) {
                alert(data.message || 'Could not cancel invoice.');
                return;
            }

            Object.assign(invoice, data.invoice);
        }
    }
}
