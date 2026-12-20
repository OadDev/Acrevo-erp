{{-- A comment / discussion history for PDF exports: every entry in order
     with who wrote it, the date and time, and the files attached to it.
     Expects $comments; $textField is 'comment' (ticket / approval request
     comments) or 'body' (discussion messages). --}}
@php($textField = $textField ?? 'comment')
@forelse ($comments->values() as $index => $comment)
    <div class="comment" style="border-bottom:1px solid #e5e7eb; padding:6px 0; page-break-inside:avoid;">
        <p style="margin:0 0 3px; font-size:11px; color:#374151;">
            #{{ $index + 1 }} &middot;
            <strong>{{ \App\Services\DiscussionExporter::authorName($comment, $clientLabel ?? 'Client') }}</strong> &middot;
            {{ $comment->created_at->timezone('Asia/Kolkata')->format('d-M-Y') }} at {{ $comment->created_at->timezone('Asia/Kolkata')->format('h:i A') }} IST
            @if ($comment->is_internal ?? false)
                <span style="padding:1px 6px; border-radius:8px; font-size:9px; background:#fef3c7; color:#92400e;">Internal note</span>
            @endif
        </p>
        <p style="margin:0 0 3px; white-space:pre-line;">{{ $comment->{$textField} }}</p>
        @foreach ($comment->getMedia('attachments') as $attachment)
            @include('work-orders.pdf._media', ['media' => $attachment, 'label' => 'Attachment'])
        @endforeach
        @if ($comment->edited_at ?? null)
            <p class="muted" style="margin:0; font-size:10px;">Edited {{ $comment->edited_at->timezone('Asia/Kolkata')->format('d-M-Y, h:i A') }} IST</p>
        @endif
    </div>
@empty
    <p class="muted">{{ $emptyText ?? 'No comments yet.' }}</p>
@endforelse
