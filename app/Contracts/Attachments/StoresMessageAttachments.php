<?php

namespace App\Contracts\Attachments;

use App\Models\Attachment;
use App\Models\Message;

interface StoresMessageAttachments
{
    /**
     * @param  array<int|string, mixed>  $files
     * @return list<Attachment>
     */
    public function execute(Message $message, array $files): array;
}
