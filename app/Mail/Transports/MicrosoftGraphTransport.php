<?php

namespace App\Mail\Transports;

use Illuminate\Support\Facades\Http;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Symfony\Component\Mime\Email;

class MicrosoftGraphTransport extends AbstractTransport
{
    protected string  $tenantId;
    protected string $clientId;
    protected string $clientSecret;
    protected string $fromAddress;

    public function __construct(string $tenantId, string $clientId, string $clientSecret, string $fromAddress)
    {
        parent::__construct();
        $this->tenantId = $tenantId;
        $this->clientId = $clientId;
        $this->clientSecret = $clientSecret;
        $this->fromAddress = $fromAddress;
    }

    protected function doSend(SentMessage $message): void
    {
        /** @var Email $email */
        $email = $message->getOriginalMessage();

        $http = Http::timeout(15)->withOptions([
            'verify' => !app()->isLocal(),
        ]);

        // 1. ADIM: Token Al (Canlı ortamda tam TLS sertifika doğrulaması zorunludur)
        $tokenResponse = (clone $http)->asForm()->post("https://login.microsoftonline.com/{$this->tenantId}/oauth2/v2.0/token", [
            'client_id'     => $this->clientId,
            'client_secret' => $this->clientSecret,
            'scope'         => 'https://graph.microsoft.com/.default',
            'grant_type'    => 'client_credentials',
        ]);

        $token = $tokenResponse->json('access_token');

        // 2. ADIM: Alıcıları Ayarla (Mail kime/kimlere gidiyor?)
        $toRecipients = [];
        foreach ($email->getTo() as $address) {
            $toRecipients[] = [
                'emailAddress' => ['address' => $address->getAddress()]
            ];
        }

        // 3. ADIM: İçeriği Ayarla (HTML mi yoksa düz metin mi?)
        $htmlBody = $email->getHtmlBody();
        $textBody = $email->getTextBody();
        
        $content = $htmlBody ? (is_resource($htmlBody) ? stream_get_contents($htmlBody) : $htmlBody) : (is_resource($textBody) ? stream_get_contents($textBody) : $textBody);
        $contentType = $htmlBody ? 'HTML' : 'Text';

        // 4. ADIM: Microsoft'a Teslim Et!
        (clone $http)->withToken($token)
            ->post("https://graph.microsoft.com/v1.0/users/{$this->fromAddress}/sendMail", [
                'message' => [
                    'subject' => $email->getSubject(),
                    'body' => [
                        'contentType' => $contentType,
                        'content' => $content
                    ],
                    'toRecipients' => $toRecipients
                ],
                'saveToSentItems' => 'false'
            ]);
    }

    public function __toString(): string
    {
        return 'microsoft-graph';
    }
}