<?php

namespace App\Mail\Transport;

use Illuminate\Support\Facades\Http;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\MessageConverter;

/**
 * Sends mail via Microsoft Graph sendMail (client credentials).
 * Configure with MAIL_MAILER=microsoft-graph and MICROSOFT_GRAPH_* env vars.
 */
class MicrosoftGraphTransport extends AbstractTransport
{
    public function __construct(
        private string $tenantId,
        private string $clientId,
        private string $clientSecret,
        private bool $saveToSentItems = false,
    ) {
        parent::__construct();
    }

    protected function doSend(SentMessage $message): void
    {
        $email = MessageConverter::toEmail($message->getOriginalMessage());
        $from = $email->getFrom()[0] ?? null;

        if (! $from instanceof Address) {
            throw new \RuntimeException('Microsoft Graph mail requires a From address (MAIL_FROM_ADDRESS).');
        }

        $sender = $from->getAddress();
        $token = $this->accessToken();

        $toRecipients = array_map(
            fn (Address $address) => [
                'emailAddress' => [
                    'address' => $address->getAddress(),
                    'name' => $address->getName() ?: null,
                ],
            ],
            $email->getTo(),
        );

        $html = $email->getHtmlBody();
        $text = $email->getTextBody();

        $payload = [
            'message' => [
                'subject' => $email->getSubject() ?? '',
                'body' => [
                    'contentType' => $html !== null && $html !== '' ? 'HTML' : 'Text',
                    'content' => $html !== null && $html !== '' ? $html : (string) $text,
                ],
                'toRecipients' => $toRecipients,
            ],
            'saveToSentItems' => $this->saveToSentItems,
        ];

        $response = Http::withToken($token)
            ->acceptJson()
            ->post(
                'https://graph.microsoft.com/v1.0/users/'.rawurlencode($sender).'/sendMail',
                $payload,
            );

        if ($response->failed()) {
            throw new \RuntimeException(
                'Microsoft Graph sendMail failed ('.$response->status().'): '.$response->body()
            );
        }
    }

    private function accessToken(): string
    {
        $response = Http::asForm()->post(
            'https://login.microsoftonline.com/'.rawurlencode($this->tenantId).'/oauth2/v2.0/token',
            [
                'client_id' => $this->clientId,
                'client_secret' => $this->clientSecret,
                'scope' => 'https://graph.microsoft.com/.default',
                'grant_type' => 'client_credentials',
            ],
        );

        if ($response->failed() || ! is_string($response->json('access_token'))) {
            throw new \RuntimeException(
                'Microsoft Graph token request failed ('.$response->status().'): '.$response->body()
            );
        }

        return $response->json('access_token');
    }

    public function __toString(): string
    {
        return 'microsoft-graph';
    }
}
