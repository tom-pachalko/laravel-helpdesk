<?php

namespace App\Http\Controllers;

use App\Models\Attachment;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AttachmentDownloadController extends Controller
{
    public function customer(Request $request, Attachment $attachment): StreamedResponse
    {
        $customer = $request->user('customer');
        abort_unless($customer instanceof Customer, 403);

        Gate::forUser($customer)->authorize('download', $attachment);

        return $this->streamDownload($attachment);
    }

    public function staff(Request $request, Attachment $attachment): StreamedResponse
    {
        $staff = $request->user('web');
        abort_unless($staff instanceof User && $staff->is_active, 403);

        Gate::forUser($staff)->authorize('download', $attachment);

        return $this->streamDownload($attachment);
    }

    private function streamDownload(Attachment $attachment): StreamedResponse
    {
        abort_unless(Storage::disk($attachment->disk)->exists($attachment->path), 404);

        $downloadName = str_replace(['/', '\\', '%'], '_', basename($attachment->original_name));
        $downloadName = $downloadName !== '' ? $downloadName : 'attachment';

        return Storage::disk($attachment->disk)->download(
            $attachment->path,
            $downloadName,
            ['X-Content-Type-Options' => 'nosniff'],
        );
    }
}
