<?php

namespace App\Services;

use Illuminate\Support\Facades\Mail;
use RuntimeException;

class QuestMail
{
    public function send(string $recipient, string $subject, string $body, string $contentType = 'text/plain'): void
    {
        $from = config('mail.from');
        $mailer = Mail::mailer();
        $mailer->send([], [], static fn ($message) => $message
            ->from($from['address'], $from['name'])
            ->returnPath($from['address'])
            ->to($recipient)
            ->subject($subject)
            ->setBody($body, $contentType)
        );

        if ($mailer->failures()) {
            throw new RuntimeException('Mail transport rejected the recipient.');
        }
    }
}
