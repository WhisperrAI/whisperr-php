<?php

declare(strict_types=1);

namespace Whisperr\Tests;

/** Loaded only on PHP 8.1 and later. */
enum ChannelEnum: string
{
    case Sms = 'sms';
    case Email = 'email';
}
