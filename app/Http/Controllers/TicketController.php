<?php

namespace App\Http\Controllers;

use App\Http\Requests\TicketRequest;
use App\Models\Department;
use App\Models\Ticket;
use App\Models\TicketComment;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\DiscussionExporter;
use App\Services\WorkOrderZipExporter;
use App\Support\Pdf;
use App\Support\RichText;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Spatie\MediaLibrary\MediaCollections\Exceptions\FileIsTooBig;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use ZipArchive;

class TicketController extends Controller
{
    private function attachFiles(Ticket $ticket, Request $request): ?string
    {
        try {
            foreach ($request->file('files', []) as $file) {
                $ticket->addMedia($file)->toMediaCollection('attachments');
            }
        } catch (FileIsTooBig $e) {
            return 'One of those files is too large (max 20MB).';
        }

        return null;
    }

    public function index(Request $request): View
    {
        $tickets = Ticket::query()
            ->with(['workOrder.client', 'assignedTo'])
            ->when($request->get('status'), fn ($q, $status) => $q->where('status', $status))
            ->latest()
            ->paginate(15)
            ->withQueryString();

        return view('tickets.index', compact('tickets'));
    }

    public function create(Request $request): View
    {
        $workOrder = WorkOrder::with('client')->findOrFail($request->get('work_order_id'));
        abort_unless($workOrder->canHaveTicketRaisedBy($request->user()), 403, 'You can only raise tickets for your assigned Work Orders.');

        $departments = Department::orderBy('name')->get();
        $assignees = User::orderBy('name')->get();

        return view('tickets.create', compact('workOrder', 'departments', 'assignees'));
    }

    public function store(TicketRequest $request): RedirectResponse
    {
        $data = $request->validated();

        $workOrder = WorkOrder::findOrFail($data['work_order_id']);
        abort_unless($workOrder->canHaveTicketRaisedBy($request->user()), 403, 'You can only raise tickets for your assigned Work Orders.');

        $data['description'] = RichText::sanitize($data['description'] ?? null);

        $ticket = Ticket::create($data + [
            'raised_by_type' => 'internal',
            'raised_by' => $request->user()->id,
            'status' => 'open',
        ]);

        if ($error = $this->attachFiles($ticket, $request)) {
            return back()->withErrors(['files' => $error]);
        }

        $ticket->workOrder->syncStatusFromTickets();

        return redirect()->route('tickets.show', $ticket)->with('success', 'Ticket raised successfully.');
    }

    public function show(Ticket $ticket): View
    {
        $this->authorize('view', $ticket);

        $ticket->load(['workOrder.client', 'raisedBy', 'assignedTo', 'department', 'comments.user', 'comments.media', 'media']);

        return view('tickets.show', compact('ticket'));
    }

    public function edit(Ticket $ticket): View
    {
        $this->authorize('update', $ticket);

        $workOrder = $ticket->workOrder()->with('client')->first();

        abort_if($workOrder === null, 404, 'This ticket\'s work order has been deleted and can no longer be edited.');

        $departments = Department::orderBy('name')->get();
        $assignees = User::orderBy('name')->get();

        return view('tickets.edit', compact('ticket', 'workOrder', 'departments', 'assignees'));
    }

    public function update(TicketRequest $request, Ticket $ticket): RedirectResponse
    {
        $this->authorize('update', $ticket);

        $data = collect($request->validated())->except('files')->all();
        $data['description'] = RichText::sanitize($data['description'] ?? null);

        $ticket->update($data);

        if ($error = $this->attachFiles($ticket, $request)) {
            return back()->withErrors(['files' => $error]);
        }

        return redirect()->route('tickets.show', $ticket)->with('success', 'Ticket updated.');
    }

    public function destroy(Ticket $ticket): RedirectResponse
    {
        $this->authorize('delete', $ticket);

        $workOrder = $ticket->workOrder;

        $ticket->delete();

        $workOrder?->syncStatusFromTickets();

        return redirect()->route('tickets.index')->with('success', 'Ticket removed.');
    }

    public function destroyMedia(Ticket $ticket, Media $media): RedirectResponse
    {
        $this->authorize('update', $ticket);

        abort_unless((string) $media->model_id === (string) $ticket->id, 404);

        $media->delete();

        return back()->with('success', 'File removed.');
    }

    public function lock(Request $request, Ticket $ticket): RedirectResponse
    {
        $this->authorize('lock', $ticket);

        $ticket->update(['locked_at' => now(), 'locked_by' => $request->user()->id]);

        return redirect()->route('tickets.show', $ticket)->with('success', 'Ticket marked uneditable.');
    }

    public function addComment(Request $request, Ticket $ticket): RedirectResponse
    {
        $this->authorize('comment', $ticket);

        $data = $request->validate([
            'comment' => ['required', 'string'],
            'files' => ['nullable', 'array'],
            'files.*' => ['file', 'max:20480', 'mimes:jpg,jpeg,png,pdf,doc,docx,mp4,mov,avi'],
        ]);

        $comment = $ticket->comments()->create(collect($data)->except('files')->all() + ['user_id' => $request->user()->id]);

        try {
            foreach ($request->file('files', []) as $file) {
                $comment->addMedia($file)->toMediaCollection('attachments');
            }
        } catch (FileIsTooBig $e) {
            return back()->withErrors(['files' => 'One of those files is too large (max 20MB).']);
        }

        return back()->with('success', 'Comment added.');
    }

    public function updateComment(Request $request, Ticket $ticket, TicketComment $comment): RedirectResponse
    {
        $this->authorize('update', $comment);
        abort_unless($comment->ticket_id === $ticket->id, 404);

        $data = $request->validate([
            'comment' => ['required', 'string'],
            'remove_media_ids' => ['nullable', 'array'],
            'remove_media_ids.*' => ['integer'],
            'files' => ['nullable', 'array'],
            'files.*' => ['file', 'max:20480', 'mimes:jpg,jpeg,png,pdf,doc,docx,mp4,mov,avi'],
        ]);

        $comment->update(['comment' => $data['comment'], 'edited_at' => now()]);

        if (! empty($data['remove_media_ids']) || ! empty($data['files'])) {
            $this->authorize('manageAttachments', $comment);
        }

        foreach ($data['remove_media_ids'] ?? [] as $mediaId) {
            $comment->media->firstWhere('id', (int) $mediaId)?->delete();
        }

        try {
            foreach ($request->file('files', []) as $file) {
                $comment->addMedia($file)->toMediaCollection('attachments');
            }
        } catch (FileIsTooBig $e) {
            return back()->withErrors(['files' => 'One of those files is too large (max 20MB).']);
        }

        return back()->with('success', 'Comment updated.');
    }

    public function destroyComment(Ticket $ticket, TicketComment $comment): RedirectResponse
    {
        $this->authorize('delete', $comment);
        abort_unless($comment->ticket_id === $ticket->id, 404);

        $comment->delete();

        return back()->with('success', 'Comment removed.');
    }

    public function destroyCommentMedia(Ticket $ticket, TicketComment $comment, Media $media): RedirectResponse
    {
        $this->authorize('deleteAttachment', $comment);
        abort_unless($comment->ticket_id === $ticket->id, 404);
        abort_unless((string) $media->model_id === (string) $comment->id && $media->model_type === TicketComment::class, 404);

        $media->delete();

        return back()->with('success', 'Attachment removed.');
    }

    public function updateStatus(Request $request, Ticket $ticket): RedirectResponse
    {
        $this->authorize('manageStatus', $ticket);

        $data = $request->validate(['status' => ['required', 'in:open,in_progress,resolved,closed']]);

        $ticket->update($data + [
            'resolved_at' => $data['status'] === 'resolved' ? now() : $ticket->resolved_at,
            'closed_at' => $data['status'] === 'closed' ? now() : $ticket->closed_at,
        ]);

        $ticket->workOrder->syncStatusFromTickets();

        return back()->with('success', 'Ticket status updated.');
    }

    public function pdf(Ticket $ticket)
    {
        $this->authorize('view', $ticket);

        $ticket->load(['workOrder.client', 'raisedBy', 'raisedByClient', 'assignedTo', 'department', 'comments.user', 'comments.media', 'media']);

        $pdf = Pdf::loadView('tickets.pdf', compact('ticket'));

        return $pdf->download("{$ticket->ticket_no}.pdf");
    }

    public function zip(Ticket $ticket, WorkOrderZipExporter $exporter): BinaryFileResponse
    {
        $this->authorize('view', $ticket);

        $zipPath = sys_get_temp_dir().'/ticket-zip-'.Str::random(20).'.zip';

        $zip = new ZipArchive;
        $zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        // The ticket's full details and comment history ride along with
        // its files, so the ZIP stands on its own as a record.
        $ticket->load(['workOrder.client', 'raisedBy', 'raisedByClient', 'assignedTo', 'department', 'comments.user', 'comments.media', 'media']);
        $zip->addFromString("{$exporter->safeName($ticket->ticket_no)}.pdf", Pdf::loadView('tickets.pdf', compact('ticket'))->output());
        $exporter->addTicket($zip, $ticket);
        $zip->close();

        return response()->download($zipPath, "{$ticket->ticket_no}-attachments.zip", [
            'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
            'Pragma' => 'no-cache',
        ])->deleteFileAfterSend();
    }

    public function discussionPdf(Ticket $ticket, DiscussionExporter $exporter)
    {
        $this->authorize('view', $ticket);

        return response($this->ticketDiscussionPdf($ticket, $exporter), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$ticket->ticket_no.'-discussion.pdf"',
        ]);
    }

    public function discussionZip(Ticket $ticket, DiscussionExporter $exporter): BinaryFileResponse
    {
        $this->authorize('view', $ticket);

        $path = $exporter->zip($this->ticketDiscussionPdf($ticket, $exporter), $ticket->comments);

        return DiscussionExporter::download($path, "{$ticket->ticket_no}-discussion.zip");
    }

    private function ticketDiscussionPdf(Ticket $ticket, DiscussionExporter $exporter): string
    {
        $ticket->load(['workOrder.client', 'comments.user', 'comments.media']);

        return $exporter->pdf("Ticket {$ticket->ticket_no}", [
            'Ticket' => $ticket->ticket_no.' — '.$ticket->title,
            'Work Order' => $ticket->workOrder ? $ticket->workOrder->work_order_no.' — '.$ticket->workOrder->title : 'Deleted work order',
            'Client' => $ticket->workOrder?->client?->name ?? '—',
            'Status' => Str::title(str_replace('_', ' ', $ticket->status)),
            'Raised By' => $ticket->raisedByName(),
            'Raised On' => $ticket->raisedAtIst(),
        ], $ticket->comments);
    }
}
