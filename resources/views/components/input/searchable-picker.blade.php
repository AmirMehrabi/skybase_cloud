@props(['name', 'label', 'selection', 'placeholder', 'disabled' => 'false'])

<div x-data="{ open: false, toggle() {
        this.open = !this.open;
        if (this.open) this.$nextTick(() => this.$refs.search.focus());
    }, close(restoreFocus = false) {
        this.open = false;
        if (restoreFocus) this.$refs.trigger.focus();
    } }"
    @click.outside="close()" @keydown.escape.stop="if (open) close(true)"
    @picker-selected="close(true)" class="relative space-y-1.5">
    <label for="{{ $name }}" class="block text-sm font-medium text-gray-700">{{ $label }}</label>
    <button id="{{ $name }}" type="button" x-ref="trigger" @click="toggle()"
        :disabled="{{ $disabled }}" :aria-expanded="open" aria-controls="{{ $name }}-options"
        class="flex w-full items-center justify-between gap-2 rounded-lg border border-gray-300 bg-white px-3 py-2.5 text-left text-sm shadow-sm focus:ring-2 focus:ring-blue-500 disabled:bg-gray-100 disabled:text-gray-500">
        <span class="truncate" x-text="{{ $selection }} || @js($placeholder)">{{ $placeholder }}</span>
        <span aria-hidden="true">▾</span>
    </button>
    <div id="{{ $name }}-options" x-show="open && !({{ $disabled }})" x-cloak
        class="absolute z-30 mt-1 w-full space-y-2 rounded-xl border border-gray-200 bg-white p-2 shadow-lg">
        {{ $slot }}
    </div>
</div>
