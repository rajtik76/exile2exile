<?php

namespace App\Enums;

/**
 * What a message from the contact form is about (contact.tsx offers the same two).
 */
enum ContactTopic: string
{
    case Bug = 'bug';
    case Message = 'message';

    public function mailSubject(): string
    {
        return match ($this) {
            self::Bug => 'Bug report',
            self::Message => 'Message from the contact form',
        };
    }
}
