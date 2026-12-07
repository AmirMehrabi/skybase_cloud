<section
    id="subscription-dns-queries-panel"
    x-show="tab === 'dns-queries'"
    x-cloak
    x-data="subscriptionDnsQueries(@js(route('subscriptions.dns-queries', $dnsSubscription)))"
    x-effect="if (tab === 'dns-queries' && !requested) load()"
    class="space-y-4"
    :aria-busy="loading"
>
    <p class="text-sm text-slate-600">Shows DNS lookups observed by the managed resolver over the last seven days. Apps and background services can generate lookups.</p>

    <form @submit.prevent="load()" class="grid items-start gap-3 sm:grid-cols-3">
        <x-input.text type="datetime-local" name="dns_start" label="Start (local time)" x-model="from" />
        <x-input.text type="datetime-local" name="dns_end" label="End (local time)" x-model="to" />
        <button type="submit" :disabled="loading" class="rounded-lg bg-blue-600 px-4 py-3 text-sm font-medium text-white hover:bg-blue-700 disabled:opacity-50 sm:mt-5 sm:justify-self-start">
            Apply range
        </button>
    </form>

    <p x-show="loading" role="status" class="text-sm text-slate-600">Loading DNS queries…</p>
    <p x-show="error" x-text="error" role="alert" class="text-sm text-red-700"></p>

    <template x-if="report && !loading">
        <div class="space-y-3">
            <p class="text-sm text-slate-600">
                <span x-text="formatTime(report.from)"></span>
                <span aria-hidden="true">–</span>
                <span x-text="formatTime(report.to)"></span>
            </p>
            <p x-show="!report.domains.length" class="text-sm text-slate-600">No DNS queries recorded for this subscription in this time range.</p>
            <div x-show="report.domains.length" class="overflow-x-auto rounded-lg border border-slate-200">
                <table class="w-full text-left text-sm">
                    <thead class="bg-slate-50 text-slate-700">
                        <tr>
                            <th scope="col" class="px-4 py-3">Hostname</th>
                            <th scope="col" class="whitespace-nowrap px-4 py-3">Lookups</th>
                            <th scope="col" class="whitespace-nowrap px-4 py-3">First seen</th>
                            <th scope="col" class="whitespace-nowrap px-4 py-3">Last seen</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200">
                        <template x-for="domain in report.domains" :key="domain.hostname">
                            <tr>
                                <td x-text="domain.hostname" class="min-w-40 wrap-anywhere px-4 py-3 font-medium text-slate-900"></td>
                                <td x-text="domain.lookup_count" class="px-4 py-3 tabular-nums"></td>
                                <td x-text="formatTime(domain.first_seen)" class="whitespace-nowrap px-4 py-3"></td>
                                <td x-text="formatTime(domain.last_seen)" class="whitespace-nowrap px-4 py-3"></td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>
            <nav x-show="report.page > 1 || report.has_more" aria-label="DNS query pages" class="flex items-center justify-end gap-3">
                <button type="button" :disabled="report.page === 1" @click="load(report.page - 1, true)" class="rounded-lg border border-slate-200 px-3 py-2 text-sm disabled:opacity-50">Previous</button>
                <span class="text-sm text-slate-600" x-text="'Page ' + report.page"></span>
                <button type="button" :disabled="!report.has_more" @click="load(report.page + 1, true)" class="rounded-lg border border-slate-200 px-3 py-2 text-sm disabled:opacity-50">Next</button>
            </nav>
        </div>
    </template>
</section>
