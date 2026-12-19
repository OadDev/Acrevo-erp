<x-app-layout>
    <x-slot name="header">
        <x-page-header title="Edit Ticket" :subtitle="$ticket->ticket_no" />
    </x-slot>

    <x-card class="max-w-3xl">
        <form method="POST" action="{{ route('tickets.update', $ticket) }}" enctype="multipart/form-data">
            @method('PUT')
            @include('tickets._form')
        </form>

        @foreach ($ticket->media as $file)
            <form id="remove-ticket-file-{{ $file->id }}" method="POST" action="{{ route('tickets.media.destroy', [$ticket, $file]) }}" class="hidden">
                @csrf
                @method('DELETE')
            </form>
        @endforeach
    </x-card>
</x-app-layout>
