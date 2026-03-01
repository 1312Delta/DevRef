<?php

namespace App\Enum;

enum ContentType: string
{
    case Example = 'example';
    case Reference = 'reference';
    case Snippet = 'snippet';
    case Function = 'function';
    case Concept = 'concept';
    case Pattern = 'pattern';
}
