<?php

namespace App\Enums;

enum StatusImportJob: string
{
    case Queued = 'queued';
    case Processing = 'processing';
    case Completed = 'completed';
    case Failed = 'failed';
}
