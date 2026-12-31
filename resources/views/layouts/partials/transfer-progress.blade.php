{{--
    Live upload/download progress panel, driven by resources/js/transfer-progress.js.
    Kept as Blade so Tailwind compiles its classes.
--}}
<div id="transfer-panel" class="pointer-events-none fixed bottom-4 right-4 z-[60] flex w-80 max-w-[calc(100vw-2rem)] flex-col gap-2" aria-live="polite"></div>
<template id="transfer-item-template">
    <div class="pointer-events-auto rounded-xl border border-gray-200 bg-white p-3 shadow-lg dark:border-gray-700 dark:bg-gray-800" data-transfer>
        <div class="flex items-start gap-2">
            <div class="min-w-0 flex-1">
                <p class="truncate text-sm font-medium text-gray-800 dark:text-gray-100" data-role="title"></p>
                <p class="mt-0.5 text-xs text-gray-500 dark:text-gray-400" data-role="detail"></p>
            </div>
            <span class="shrink-0 rounded-full px-2 py-0.5 text-[11px] font-semibold" data-role="status"></span>
        </div>
        <div class="mt-2 h-2 w-full overflow-hidden rounded-full bg-gray-100 dark:bg-gray-700">
            <div class="h-full w-0 rounded-full bg-indigo-500 transition-all duration-200" data-role="bar"></div>
        </div>
        <div class="mt-1 flex items-center justify-between text-xs">
            <span class="font-semibold text-gray-700 dark:text-gray-200" data-role="percent">0%</span>
            <span class="text-gray-400" data-role="size"></span>
        </div>
        <p class="mt-1 hidden text-xs text-rose-600 dark:text-rose-400" data-role="error"></p>
        <div class="mt-2 hidden gap-3 text-xs font-semibold" data-role="actions">
            <button type="button" class="text-indigo-600 hover:underline dark:text-indigo-400" data-role="retry">Retry</button>
            <button type="button" class="text-gray-500 hover:underline" data-role="dismiss">Dismiss</button>
        </div>
    </div>
</template>
<span class="hidden bg-emerald-500 bg-rose-500 bg-amber-500 bg-indigo-500 bg-emerald-50 text-emerald-700 bg-rose-50 text-rose-700 bg-indigo-50 text-indigo-700 bg-amber-50 text-amber-700 animate-pulse"></span>
