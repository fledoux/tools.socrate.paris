<?php

namespace App\Mail;

use App\Models\User;
use Aws\Ses\SesClient;
use Illuminate\Support\Str;
use PHPMailer\PHPMailer\PHPMailer;

class XeroxOrder
{
    public function __construct(private SesClient $ses) {}

    /**
     * @param  list<array{reference: string, name: string, quantity: int}>  $lines
     */
    public function send(array $lines, User $requester): void
    {
        $sender = config('mail.from.address');
        $commercial = config('xerox.to');
        $copies = collect([config('xerox.cc'), $requester->email])
            ->reject(fn (string $email): bool => strcasecmp($email, $commercial) === 0)
            ->unique(fn (string $email): string => strtolower($email))
            ->values()
            ->all();

        $message = new PHPMailer(true);
        $message->isSMTP();
        $message->isHTML();
        $message->CharSet = PHPMailer::CHARSET_UTF8;
        $message->Encoding = PHPMailer::ENCODING_QUOTED_PRINTABLE;
        $message->setFrom($sender, config('mail.from.name'));
        $message->addReplyTo(config('mail.reply_to.address'));
        $message->addAddress($commercial);

        foreach ($copies as $copy) {
            $message->addCC($copy);
        }

        $requesterName = trim($requester->first_name.' '.Str::upper($requester->last_name ?? ''));
        if ($requesterName === '' && ! filter_var($requester->name, FILTER_VALIDATE_EMAIL)) {
            $requesterName = $requester->name;
        }

        $message->Subject = 'Groupe Socrate – Commande de consommables Xerox';
        $message->Body = view('xerox.order-mail', ['lines' => $lines, 'requesterName' => $requesterName])->render();
        $message->preSend();

        $this->ses->sendRawEmail([
            'Source' => $sender,
            'Destinations' => [$commercial, ...$copies],
            'RawMessage' => ['Data' => $message->getSentMIMEMessage()],
        ]);
    }
}
