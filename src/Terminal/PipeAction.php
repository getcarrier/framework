<?php

declare(strict_types=1);

namespace Carrier\Terminal;

/**
 * A pipe code that needs the terminal to do something other than print: |PA, |PN, |PE, |DE.
 */
enum PipeAction: string
{
    case Pause = 'PA';
    case WaitKey = 'PN';
    case WaitEnter = 'PE';
    case Delay = 'DE';
}
