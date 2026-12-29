<?php

namespace App\Support;

class AttachmentUploadRules
{
    public const DISK = 'local';

    public const MAX_FILES = 5;

    public const MAX_FILE_SIZE_KB = 10240;

    /**
     * @var list<string>
     */
    public const ALLOWED_EXTENSIONS = [
        'jpg',
        'jpeg',
        'png',
        'webp',
        'gif',
        'pdf',
        'txt',
        'log',
        'csv',
        'zip',
    ];

    /**
     * @var list<string>
     */
    public const ACCEPTED_MIME_TYPES = [
        'image/jpeg',
        'image/png',
        'image/webp',
        'image/gif',
        'application/pdf',
        'text/plain',
        'text/x-log',
        'text/csv',
        'application/csv',
        'text/x-csv',
        'application/zip',
        'application/x-zip-compressed',
    ];

    /**
     * @return list<string>
     */
    public static function arrayRules(): array
    {
        return ['nullable', 'array', 'max:'.self::MAX_FILES];
    }

    /**
     * @return list<string>
     */
    public static function fileRules(): array
    {
        $extensions = implode(',', self::ALLOWED_EXTENSIONS);

        return [
            'file',
            'max:'.self::MAX_FILE_SIZE_KB,
            'extensions:'.$extensions,
            'mimes:'.$extensions,
        ];
    }

    public static function formatBytes(int $bytes): string
    {
        if ($bytes < 1024) {
            return $bytes.' B';
        }

        if ($bytes < 1048576) {
            return number_format($bytes / 1024, 1).' KB';
        }

        return number_format($bytes / 1048576, 1).' MB';
    }
}
