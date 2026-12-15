<?php

namespace App\Services;

use Google\Service\Gmail;
use Google\Service\Gmail\SendAs;
use InvalidArgumentException;

class GmailSignature
{
    public function __construct(private GoogleWorkspaceClient $workspace) {}

    public function deploy(string $email, string $html): string
    {
        if (trim($html) === '') {
            throw new InvalidArgumentException('La signature est vide.');
        }

        $saved = $this->gmailFor($email)->users_settings_sendAs->patch(
            'me',
            $email,
            new SendAs(['signature' => $html]),
        );

        return (string) $saved->getSignature();
    }

    public function verify(string $email, string $savedHtml): bool
    {
        $stored = $this->gmailFor($email)->users_settings_sendAs->get('me', $email);

        return $savedHtml !== '' && $stored->getSignature() === $savedHtml;
    }

    private function gmailFor(string $email): Gmail
    {
        $this->workspace->validateTarget($email);

        return new Gmail($this->workspace->forSubject($email, Gmail::GMAIL_SETTINGS_BASIC));
    }
}
