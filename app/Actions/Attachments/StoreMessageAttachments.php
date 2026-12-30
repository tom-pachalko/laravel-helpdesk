<?php

namespace App\Actions\Attachments;

use App\Contracts\Attachments\StoresMessageAttachments;
use App\Models\Attachment;
use App\Models\Message;
use App\Support\AttachmentUploadRules;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class StoreMessageAttachments implements StoresMessageAttachments
{
    /**
     * @param  array<int|string, mixed>  $files
     * @return list<Attachment>
     */
    public function execute(Message $message, array $files): array
    {
        $uploaded = array_values(array_filter(
            $files,
            static fn (mixed $item): bool => $item instanceof UploadedFile,
        ));

        if ($uploaded === []) {
            return [];
        }

        $storedPaths = [];
        $attachments = [];

        try {
            foreach ($uploaded as $file) {
                $ext = $this->resolveSafeExtension($file);
                $directory = "tickets/{$message->ticket_id}/{$message->id}";
                $filename = Str::uuid()->toString().'.'.$ext;

                $path = $file->storeAs($directory, $filename, ['disk' => AttachmentUploadRules::DISK]);

                if ($path === false) {
                    throw new RuntimeException('Failed to store attachment on private disk.');
                }

                $storedPaths[] = $path;

                $attachments[] = Attachment::query()->create([
                    'ticket_id' => $message->ticket_id,
                    'message_id' => $message->id,
                    'disk' => AttachmentUploadRules::DISK,
                    'path' => $path,
                    'original_name' => $this->sanitizeDisplayName($file->getClientOriginalName(), $ext),
                    'mime' => $this->resolveMimeType($file),
                    'size' => max(0, (int) $file->getSize()),
                ]);
            }
        } catch (Throwable $e) {
            if ($storedPaths !== []) {
                Storage::disk(AttachmentUploadRules::DISK)->delete($storedPaths);
            }

            throw $e;
        }

        return $attachments;
    }

    private function resolveSafeExtension(UploadedFile $file): string
    {
        $clientExt = strtolower($file->getClientOriginalExtension());

        if (in_array($clientExt, AttachmentUploadRules::ALLOWED_EXTENSIONS, true)) {
            return $clientExt;
        }

        $guessed = strtolower((string) $file->guessExtension());

        if (in_array($guessed, AttachmentUploadRules::ALLOWED_EXTENSIONS, true)) {
            return $guessed;
        }

        return 'bin';
    }

    private function sanitizeDisplayName(string $rawName, string $fallbackExt): string
    {
        $cleaned = preg_replace('/[\x00-\x1F\x7F]/u', '', basename(trim($rawName))) ?? '';
        $cleaned = str_replace(['/', '\\', '%'], '_', $cleaned);
        $cleaned = mb_substr($cleaned, 0, 255);

        return $cleaned !== '' ? $cleaned : 'attachment.'.$fallbackExt;
    }

    private function resolveMimeType(UploadedFile $file): string
    {
        $mime = $file->getMimeType();

        if (is_string($mime) && $mime !== '') {
            return $mime;
        }

        $clientMime = $file->getClientMimeType();

        return $clientMime !== '' ? $clientMime : 'application/octet-stream';
    }
}
