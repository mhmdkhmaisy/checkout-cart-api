<?php

namespace App\Services\Updates;

use RuntimeException;

/** A webhook call Discord refused or that could not be completed. */
class DiscordRequestException extends RuntimeException
{
    public function __construct(string $message, public readonly int $status, public readonly int $discordCode)
    {
        parent::__construct($message);
    }

    /** The message was deleted in Discord (or never belonged to this webhook). */
    public function isMissingMessage(): bool
    {
        return $this->discordCode === DiscordWebhookSender::UNKNOWN_MESSAGE
            || ($this->status === 404 && $this->discordCode === 0);
    }

    /** The webhook itself was deleted or its token changed. */
    public function isMissingWebhook(): bool
    {
        return $this->discordCode === 10015 || $this->status === 401;
    }
}
