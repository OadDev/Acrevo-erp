<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <style>
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 12px; color: #1f2937; }
        .doc-title { font-size: 20px; margin-bottom: 0; color: #4338ca; }
        .muted { color: #6b7280; }
        h2 { font-size: 13px; margin: 22px 0 0; color: #374151; text-transform: uppercase; letter-spacing: 0.5px; }
        table { width: 100%; border-collapse: collapse; margin-top: 10px; }
        th, td { border-bottom: 1px solid #e5e7eb; padding: 7px 8px; text-align: left; vertical-align: top; }
        table.details th { background: #f9fafb; text-transform: uppercase; font-size: 10px; color: #6b7280; width: 30%; }
        table.list th { background: #f9fafb; text-transform: uppercase; font-size: 10px; color: #6b7280; }
        .status { display: inline-block; padding: 3px 10px; border-radius: 12px; font-size: 11px; font-weight: bold; background: #d1fae5; color: #065f46; }
        .approval-box { margin-top: 18px; border: 1px solid #a7f3d0; background: #ecfdf5; padding: 10px 12px; }
        .footer { margin-top: 28px; font-size: 10px; color: #9ca3af; }
    </style>
</head>
<body>
    <h1 class="doc-title">{{ config('app.name') }}</h1>
    <p class="muted">Internal Approval Request {{ $iar->request_no }} &middot; Approved Copy</p>

    <table class="details">
        <tr><th>Request No.</th><td>{{ $iar->request_no }}</td></tr>
        <tr><th>Title</th><td>{{ $iar->title }}</td></tr>
        <tr><th>Requested By</th><td>{{ $iar->requestedBy?->name ?? '—' }}</td></tr>
        <tr><th>Sent To</th><td>{{ $iar->assignedTo?->name ?? '—' }}</td></tr>
        <tr><th>Requested On</th><td>{{ $iar->created_at->timezone('Asia/Kolkata')->format('d M Y, h:i A') }}</td></tr>
        <tr><th>Status</th><td><span class="status">Approved</span></td></tr>
        @if ($iar->description)
            <tr><th>Description</th><td>{!! nl2br(e($iar->description)) !!}</td></tr>
        @endif
    </table>

    <div class="approval-box">
        <strong>Approved by {{ $iar->respondedBy?->name ?? '—' }}</strong>
        on {{ $iar->responded_at?->timezone('Asia/Kolkata')->format('d M Y, h:i A') ?? '—' }}
        @if ($iar->response_note)
            <br><span class="muted">Note:</span> {{ $iar->response_note }}
        @endif
    </div>

    <h2>Approval History</h2>
    <table class="list">
        <thead>
            <tr><th>Date</th><th>Action</th><th>Round</th><th>By</th><th>Note</th></tr>
        </thead>
        <tbody>
            @forelse ($iar->histories as $history)
                <tr>
                    <td>{{ $history->created_at->timezone('Asia/Kolkata')->format('d M Y, h:i A') }}</td>
                    <td>{{ $history->actionLabel() }}</td>
                    <td>{{ $history->round }}</td>
                    <td>{{ $history->user?->name ?? '—' }}</td>
                    <td>{{ $history->note ?? (in_array($history->action, ['submitted', 'resubmitted'], true) ? $history->title : '') }}</td>
                </tr>
            @empty
                <tr><td colspan="5" class="muted">No history recorded.</td></tr>
            @endforelse
        </tbody>
    </table>

    <h2>Attachments</h2>
    <table class="list">
        <thead>
            <tr><th>File</th><th>Round</th><th>Uploaded By</th><th>Uploaded On</th></tr>
        </thead>
        <tbody>
            @forelse ($attachmentsByRound->flatten(1) as $file)
                <tr>
                    <td>{{ $file->file_name }} <span class="muted">({{ $file->human_readable_size }})</span></td>
                    <td>{{ $file->getCustomProperty('round', 1) }}</td>
                    <td>{{ $file->getCustomProperty('uploaded_by_name', '—') }}</td>
                    <td>{{ $file->created_at->timezone('Asia/Kolkata')->format('d M Y') }}</td>
                </tr>
            @empty
                <tr><td colspan="4" class="muted">No attachments.</td></tr>
            @endforelse
        </tbody>
    </table>

    <p class="footer">Generated {{ now()->timezone('Asia/Kolkata')->format('d M Y, h:i A') }} from {{ config('app.name') }}.</p>
</body>
</html>
