@php $attachmentCount = $iar->relationLoaded('media') ? $iar->media->where('collection_name', 'attachments')->count() : $iar->getMedia('attachments')->count(); @endphp
@if ($attachmentCount)
    <span class="ml-1 inline-flex items-center gap-0.5 text-[11px] font-normal text-gray-400" title="{{ $attachmentCount }} attachment(s)"><x-icon name="paperclip" class="h-3 w-3" />{{ $attachmentCount }}</span>
@endif
