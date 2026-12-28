<?php

namespace App\Enums;

/**
 * Why a backup was made. The value is the end of its file name; a nightly one has only its day.
 */
enum BackupKind: string
{
    case Nightly = '';
    case Manual = 'manual';
    case Uploaded = 'uploaded';
    case BeforeRestore = 'before-restore';

    public function label(): string
    {
        return __('backup.kind.'.($this === self::Nightly ? 'nightly' : str_replace('-', '_', $this->value)));
    }
}
