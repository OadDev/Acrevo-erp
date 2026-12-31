@php
    $pct = (int) $task->progress_percent;
    $barColor = match ($task->progress_status) {
        'completed' => 'bg-emerald-500',
        'on_hold' => 'bg-amber-500',
        'not_started' => 'bg-gray-300',
        default => 'bg-indigo-500',
    };
    $labelColor = match ($task->progress_status) {
        'completed' => 'text-emerald-600',
        'on_hold' => 'text-amber-600',
        'not_started' => 'text-gray-400',
        default => 'text-indigo-600',
    };
@endphp
<div class="min-w-[8rem]" data-task-progress="{{ $pct }}">
    <div class="flex items-center justify-between text-xs">
        <span class="font-semibold {{ $labelColor }}">{{ $task->progressLabel() }}</span>
        <span class="text-gray-500">{{ $pct }}%</span>
    </div>
    <div class="mt-1 h-1.5 w-full overflow-hidden rounded-full bg-gray-100 dark:bg-gray-800">
        <div class="h-full rounded-full {{ $barColor }}" style="width: {{ $pct }}%"></div>
    </div>
</div>
