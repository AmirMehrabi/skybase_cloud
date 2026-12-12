@props(['title', 'icon', 'id', 'active' => false, 'items' => []])
@php($visibleItems = collect($items)->filter(fn($item) => auth()->user()->canAccessRoute($item['route'])))
@if($visibleItems->isNotEmpty())
<li x-data="{ open: @js($active) }">
    <button type="button" @click="open = !open" :aria-expanded="open.toString()" aria-controls="{{ $id }}" @class(['flex w-full items-center gap-3 rounded-lg border px-3 py-2 text-sm font-medium transition', 'border-transparent bg-blue-100 text-blue-900' => $active, 'border-transparent text-slate-700 hover:border-transparent hover:bg-blue-50 hover:text-blue-900' => !$active])>
        <x-ui.icon :name="$icon" /><span>{{ $title }}</span><x-ui.icon name="chevron-down" class="ms-auto size-4 transition-transform" x-bind:class="{ 'rotate-180': open }" />
    </button>
    <div id="{{ $id }}" x-show="open" x-cloak class="ms-5 mt-1 space-y-1 border-s border-gray-200 ps-4">
        @foreach($visibleItems as $item)
            <a href="{{ route($item['route'], $item['parameters'] ?? []) }}" @if($item['active'] ?? false) aria-current="page" @endif @class(['flex items-center rounded-lg px-3 py-2 text-xs font-medium transition', 'bg-blue-100 text-blue-900' => $item['active'] ?? false, 'text-slate-600 hover:bg-blue-50 hover:text-blue-900' => !($item['active'] ?? false)])>{{ $item['label'] }}</a>
        @endforeach
    </div>
</li>
@endif
