<section id="demo" x-data="ispDemo" x-cloak aria-labelledby="demo-heading" class="scroll-mt-6 bg-slate-50">
    <div class="mx-auto max-w-6xl px-5 py-12 sm:px-8 sm:py-16">
        <h2 id="demo-heading" class="text-3xl sm:text-4xl">Try a few minutes at the front desk.</h2>
        <p class="mt-4 text-muted">Pick a task. These are sample accounts. Changes stay in your browser until you refresh.</p>
        <div class="mt-8 grid gap-6 lg:grid-cols-[17rem_1fr]">
            <div class="flex flex-wrap content-start gap-2 lg:flex-col" role="group" aria-label="Demo tasks">
                @foreach (['subscriber' => 'Add a subscriber', 'payment' => 'Record a payment', 'network' => 'Connect a customer', 'ticket' => 'Handle a ticket', 'report' => 'Check the books'] as $key => $label)
                    <button type="button" class="demo-choice" x-on:click="task = '{{ $key }}'" x-bind:aria-pressed="task === '{{ $key }}'">{{ $label }}</button>
                @endforeach
            </div>
            <div class="min-w-0 rounded-2xl border border-rule bg-white p-5 sm:p-8">
                <div class="mb-6 flex items-center justify-between gap-3 border-b border-rule pb-4 text-sm">
                    <strong>Sample ISP · April</strong>
                    <button type="button" class="secondary-link" x-on:click="reset()">Reset demo</button>
                </div>
                <div x-show="task === 'subscriber'" class="space-y-5">
                    <h3 class="text-xl">New service at 8 Cedar Lane</h3>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <x-ui.input.text label="Subscriber name" name="demo_name" x-model="name" maxlength="60" autocomplete="off" x-bind:disabled="created" />
                        <x-ui.input.select label="Monthly plan" name="demo_plan" x-model="plan" x-bind:disabled="created" :options="['Home 50' => 'Home 50 Mbps · $35', 'Home 100' => 'Home 100 Mbps · $55']" />
                    </div>
                    <button type="button" class="action-primary" x-show="!created" x-bind:disabled="!name.trim() || !plan" x-on:click="created = true">Add subscriber</button>
                    <p role="status" x-show="created" class="break-words"><span x-text="name.trim()"></span> added to <strong x-text="plan"></strong>. Service starts May 1.</p>
                </div>
                <div x-show="task === 'payment'" class="space-y-5">
                    <h3 class="text-xl">Alex Chen · Invoice #1043</h3>
                    <p>Alex paid $35 at the counter. Record the cash payment, then check the books.</p>
                    <p role="status"><span x-show="!paid"><x-ui.badge status="unpaid">$35 due</x-ui.badge></span><span x-show="paid"><x-ui.badge status="paid">Paid</x-ui.badge> Balance $0</span></p>
                    <button type="button" class="action-primary" x-show="!paid" x-on:click="paid = true">Record $35 cash</button>
                    <button type="button" class="secondary-link" x-show="paid" x-on:click="task = 'report'">See updated totals →</button>
                </div>
                <div x-show="task === 'network'" class="space-y-5">
                    <h3 class="text-xl">Sam Rivera · Home 50 Mbps</h3>
                    <p>Sam’s installer is ready. Set up PPPoE on the MikroTik router serving Oak Street.</p>
                    <x-ui.input.select label="Router" name="demo_router" x-model="router" x-bind:disabled="connected" placeholder="Choose a router" :options="['Oak Street' => 'Oak Street · MikroTik', 'Pine Street' => 'Pine Street · MikroTik']" />
                    <p x-show="router === 'Pine Street'" role="status">That router serves Pine Street. Choose Oak Street for Sam’s address.</p>
                    <button type="button" class="action-primary" x-show="!connected" x-bind:disabled="router !== 'Oak Street'" x-on:click="connected = true">Provision PPPoE</button>
                    <p role="status" x-show="connected"><x-ui.badge status="online">Online</x-ui.badge> RADIUS accepted Sam’s first login.</p>
                </div>
                <div x-show="task === 'ticket'" class="space-y-5">
                    <h3 class="text-xl">Jamie Lee · “I paid yesterday. Why am I offline?”</h3>
                    <p>The invoice is paid. Check the last session before assigning the ticket.</p>
                    <button type="button" class="secondary-link" x-on:click="inspected = true" x-show="!inspected">Check PPPoE session →</button>
                    <p x-show="inspected"><x-ui.badge status="offline">Offline</x-ui.badge> Pine Street · Last session ended at 9:14 a.m.</p>
                    <button type="button" class="action-primary" x-show="inspected && !assigned" x-on:click="assigned = true">Assign to network team</button>
                    <p role="status" x-show="assigned">Ticket #218 assigned to the network team with Jamie’s session details.</p>
                </div>
                <div x-show="task === 'report'" class="space-y-5">
                    <h3 class="text-xl">April collections</h3>
                    <dl class="grid gap-4 sm:grid-cols-3">
                        <div><dt>Invoiced</dt><dd class="text-2xl font-bold">$3,500</dd></div>
                        <div><dt>Collected</dt><dd class="text-2xl font-bold" x-text="paid ? '$3,395' : '$3,360'"></dd></div>
                        <div><dt>Outstanding</dt><dd class="text-2xl font-bold" x-text="paid ? '$105' : '$140'"></dd></div>
                    </dl>
                    <button type="button" class="secondary-link" x-on:click="task = 'payment'" x-show="!paid">Record Alex’s $35 payment →</button>
                    <p x-show="paid">Includes Alex’s $35 cash payment.</p>
                </div>
            </div>
        </div>
    </div>
</section>
