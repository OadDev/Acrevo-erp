<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <style>
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 12px; color: #1f2937; }
        .doc-title { font-size: 20px; margin-bottom: 0; color: #4338ca; }
        .doc-subtitle { font-size: 14px; margin-top: 20px; margin-bottom: 4px; color: #374151; }
        .muted { color: #6b7280; }
        table { width: 100%; border-collapse: collapse; margin-top: 16px; }
        th, td { border-bottom: 1px solid #e5e7eb; padding: 6px 8px; text-align: left; vertical-align: top; }
        th { background: #f9fafb; text-transform: uppercase; font-size: 10px; color: #6b7280; width: 30%; }
        .comment { border-bottom: 1px solid #e5e7eb; padding: 8px 0; page-break-inside: avoid; }
        .comment:last-child { border-bottom: none; }
        .meta { font-size: 11px; color: #374151; margin: 0 0 4px; }
        .meta strong { color: #111827; }
        .text { margin: 0 0 4px; white-space: pre-line; }
        .tag { display: inline-block; padding: 1px 6px; border-radius: 8px; font-size: 9px; background: #fef3c7; color: #92400e; }
    </style>
</head>
<body>
    <h1 class="doc-title">{{ config('app.name') }}</h1>
    <p class="muted">{{ $heading }} &middot; Discussion history &middot; Downloaded {{ now()->timezone('Asia/Kolkata')->format('d-M-Y, h:i A') }} IST</p>

    <table>
        @foreach ($details as $label => $value)
            <tr><th>{{ $label }}</th><td>{{ $value }}</td></tr>
        @endforeach
        <tr><th>Comments</th><td>{{ $comments->count() }}</td></tr>
        <tr><th>Attachments</th><td>{{ $comments->sum(fn ($comment) => $comment->getMedia('attachments')->count()) }}</td></tr>
    </table>

    <h2 class="doc-subtitle">Discussion</h2>
    @forelse ($comments->values() as $index => $comment)
        <div class="comment">
            <p class="meta">
                #{{ $index + 1 }} &middot;
                <strong>{{ \App\Services\DiscussionExporter::authorName($comment, $clientLabel) }}</strong> &middot;
                {{ $comment->created_at->timezone('Asia/Kolkata')->format('d-M-Y') }} at {{ $comment->created_at->timezone('Asia/Kolkata')->format('h:i A') }} IST
                @if ($comment->is_internal ?? false)
                    <span class="tag">Internal note</span>
                @endif
            </p>
            <p class="text">{{ $comment->comment }}</p>
            @foreach ($comment->getMedia('attachments') as $attachment)
                @include('work-orders.pdf._media', ['media' => $attachment, 'label' => 'Attachment'])
            @endforeach
            @if ($comment->edited_at)
                <p class="muted" style="font-size:10px;">Edited {{ $comment->edited_at->timezone('Asia/Kolkata')->format('d-M-Y, h:i A') }} IST</p>
            @endif
        </div>
    @empty
        <p class="muted">No comments yet.</p>
    @endforelse
</body>
</html>
