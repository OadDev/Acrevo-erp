<div class="mt-1 flex flex-wrap items-center gap-2">
    <a href="{{ route('internal-approval-requests.show', $iar) }}" class="text-xs font-medium text-indigo-600 hover:underline">View</a>
    @if ($iar->status === 'approved')
        <a href="{{ route('internal-approval-requests.pdf', $iar) }}" class="inline-flex items-center gap-0.5 text-xs font-medium text-indigo-600 hover:underline"><x-icon name="download" class="h-3 w-3" /> PDF</a>
    @endif
    @if ($canRemove ?? false)
        <form method="POST" action="{{ route('internal-approval-requests.destroy', $iar) }}" onsubmit="return confirm('Remove approval request {{ $iar->request_no }}? It will disappear from every list; Admin keeps it on record.')">
            @csrf
            @method('DELETE')
            <button class="text-xs font-medium text-rose-600 hover:underline">Remove</button>
        </form>
    @endif
</div>
