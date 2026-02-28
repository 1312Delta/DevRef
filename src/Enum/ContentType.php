<?php

namespace App\Enum;

enum ContentType: string
{
    case Snippet = 'snippet';
    case Function = 'function';
    case Concept = 'concept';
    case Pattern = 'pattern';
}
