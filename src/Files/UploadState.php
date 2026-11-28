<?php

declare(strict_types=1);

namespace Carrier\Files;

enum UploadState
{
    case Waiting;
    case Receiving;
    case Done;
    case Failed;
    case Cancelled;
}
