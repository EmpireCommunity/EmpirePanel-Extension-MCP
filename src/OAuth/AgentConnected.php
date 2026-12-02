<?php

declare(strict_types=1);

namespace EmpireMcp\OAuth;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** The e-mail sent by {@see ConnectionNotifier}. Texts are already localized and hold no secrets. */
final class AgentConnected extends Notification implements ShouldQueue
{
    use Queueable;

    /** @param list<string> $lines */
    public function __construct(
        private readonly string $subject,
        private readonly string $greeting,
        private readonly array $lines,
        private readonly string $actionText,
        private readonly string $actionUrl,
    ) {
        $this->afterCommit();
    }

    /** @return list<string> */
    public function via(): array
    {
        return ['mail'];
    }

    public function toMail(): MailMessage
    {
        $message = (new MailMessage)->subject($this->subject)->greeting($this->greeting);
        foreach ($this->lines as $line) {
            $message->line($line);
        }

        return $message->action($this->actionText, $this->actionUrl);
    }
}
