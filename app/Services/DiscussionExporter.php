<?php

namespace App\Services;

use App\Support\Pdf;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use ZipArchive;

/**
 * Downloads a Ticket's or Approval Request's whole comment discussion, for
 * record keeping:
 *  - PDF: every comment in order with who wrote it and the date and time.
 *  - ZIP: every file attached to those comments (one folder per comment, so
 *    each file stays next to who sent it and when) plus the same PDF.
 *
 * It takes the thread's `comments` relation as loaded, so it holds exactly
 * the comments the page shows: a comment hidden with Clear Chat is left
 * out of the download too, and comes back with it if restored.
 */
class DiscussionExporter
{
    public function __construct(private WorkOrderZipExporter $zipExporter) {}

    /**
     * @param  array<string, string>  $details  label => value rows shown above the discussion
     */
    public function pdf(string $heading, array $details, Collection $comments, string $clientLabel = 'Client'): string
    {
        return Pdf::loadView('discussions.pdf', [
            'heading' => $heading,
            'details' => $details,
            'comments' => $comments,
            'clientLabel' => $clientLabel,
        ])->output();
    }

    public function zip(string $pdf, Collection $comments, string $clientLabel = 'Client'): string
    {
        $zipPath = sys_get_temp_dir().'/discussion-zip-'.Str::random(20).'.zip';

        $zip = new ZipArchive;
        $zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('Discussion.pdf', $pdf);

        foreach ($comments->values() as $index => $comment) {
            $files = $comment->getMedia('attachments')->filter(fn ($media) => is_file($media->getPath()));

            if ($files->isEmpty()) {
                continue;
            }

            $folder = $this->zipExporter->safeName(sprintf(
                '%03d - %s - %s',
                $index + 1,
                $comment->created_at->timezone('Asia/Kolkata')->format('d-M-Y h.i A'),
                self::authorName($comment, $clientLabel),
            ));

            $used = [];
            foreach ($files as $media) {
                $name = $this->zipExporter->safeName($media->file_name);
                $base = pathinfo($name, PATHINFO_FILENAME);
                $extension = pathinfo($name, PATHINFO_EXTENSION);
                for ($i = 1; in_array($name, $used, true); $i++) {
                    $name = $extension !== '' ? "{$base} ({$i}).{$extension}" : "{$base} ({$i})";
                }
                $used[] = $name;
                $zip->addFile($media->getPath(), "Discussion Attachments/{$folder}/{$name}");
            }
        }

        $zip->close();

        return $zipPath;
    }

    public static function authorName($comment, string $clientLabel = 'Client'): string
    {
        if (! $comment->user) {
            return $clientLabel;
        }

        return $comment->user->hasRole('Client') ? $comment->user->name.' (Client)' : $comment->user->name;
    }

    /**
     * A download response for a file this exporter built; the file is
     * removed once sent.
     */
    public static function download(string $path, string $fileName): BinaryFileResponse
    {
        return response()->download($path, $fileName, [
            'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
            'Pragma' => 'no-cache',
        ])->deleteFileAfterSend();
    }
}
