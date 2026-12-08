<?php

namespace App\Mail\Transports;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\Part\DataPart;

class MicrosoftGraphTransport extends AbstractTransport
{
    protected string $tenantId;
    protected string $clientId;
    protected string $clientSecret;
    protected string $fromAddress;
    protected bool $verifySsl;

    public function __construct(
        ?string $tenantId,
        ?string $clientId,
        ?string $clientSecret,
        ?string $fromAddress,
        bool $verifySsl = true
    ) {
        parent::__construct();
        $this->tenantId = (string) ($tenantId ?? '');
        $this->clientId = (string) ($clientId ?? '');
        $this->clientSecret = (string) ($clientSecret ?? '');
        $this->fromAddress = (string) ($fromAddress ?? '');
        $this->verifySsl = $verifySsl;
    }

    protected function doSend(SentMessage $message): void
    {
        if (
            $this->tenantId === '' ||
            $this->clientId === '' ||
            $this->clientSecret === '' ||
            $this->fromAddress === ''
        ) {
            throw new TransportException(
                'Microsoft Graph mail yapılandırması eksik (tenant_id, client_id, client_secret veya from_address tanımlı değil).'
            );
        }

        /** @var Email $email */
        $email = $message->getOriginalMessage();

        $http = Http::timeout(20)->withOptions([
            'verify' => $this->verifySsl,
        ]);

        // 1. ADIM: OAuth2 Access Token Al
        $tokenResponse = (clone $http)->asForm()->post(
            "https://login.microsoftonline.com/{$this->tenantId}/oauth2/v2.0/token",
            [
                'client_id'     => $this->clientId,
                'client_secret' => $this->clientSecret,
                'scope'         => 'https://graph.microsoft.com/.default',
                'grant_type'    => 'client_credentials',
            ]
        );

        $token = $tokenResponse->json('access_token');
        if ($tokenResponse->failed() || empty($token)) {
            $errorDetail = $tokenResponse->json('error_description')
                ?? $tokenResponse->json('error')
                ?? $tokenResponse->body();
            Log::error('Microsoft Graph Token Hatası', [
                'status' => $tokenResponse->status(),
                'error'  => $errorDetail,
            ]);
            throw new TransportException("Microsoft Graph token alınamadı (HTTP {$tokenResponse->status()}): {$errorDetail}");
        }

        // 2. ADIM: Alıcıları Ayarla (To, CC, BCC, Reply-To)
        $formatRecipients = static function (array $addresses): array {
            return array_values(array_map(static function (Address $addr): array {
                $item = ['address' => $addr->getAddress()];
                if ($addr->getName() !== '') {
                    $item['name'] = $addr->getName();
                }
                return ['emailAddress' => $item];
            }, $addresses));
        };

        $toRecipients = $formatRecipients($email->getTo());
        $ccRecipients = $formatRecipients($email->getCc());
        $bccRecipients = $formatRecipients($email->getBcc());
        $replyTo = $formatRecipients($email->getReplyTo());

        // 3. ADIM: İçeriği Ayarla (HTML veya düz metin)
        $htmlBody = $email->getHtmlBody();
        $textBody = $email->getTextBody();

        $content = $htmlBody !== null
            ? (is_resource($htmlBody) ? stream_get_contents($htmlBody) : (string) $htmlBody)
            : (is_resource($textBody) ? stream_get_contents($textBody) : (string) ($textBody ?? ''));
        $contentType = $htmlBody !== null ? 'HTML' : 'Text';

        $graphMessage = [
            'subject'      => (string) ($email->getSubject() ?? ''),
            'body'         => [
                'contentType' => $contentType,
                'content'     => $content,
            ],
            'toRecipients' => $toRecipients,
        ];

        if (!empty($ccRecipients)) {
            $graphMessage['ccRecipients'] = $ccRecipients;
        }
        if (!empty($bccRecipients)) {
            $graphMessage['bccRecipients'] = $bccRecipients;
        }
        if (!empty($replyTo)) {
            $graphMessage['replyTo'] = $replyTo;
        }

        // 4. ADIM: Ek Dosyaları (Attachments) Graph API formatına çevir
        $graphAttachments = [];
        foreach ($email->getAttachments() as $attachment) {
            /** @var DataPart $attachment */
            $body = $attachment->getBody();
            $rawBytes = is_resource($body) ? stream_get_contents($body) : (string) $body;
            $fileName = $attachment->getFilename() ?: 'attachment';
            $mime = $attachment->getMediaType() . '/' . $attachment->getMediaSubtype();

            $graphAtt = [
                '@odata.type'  => '#microsoft.graph.fileAttachment',
                'name'         => $fileName,
                'contentType'  => $mime,
                'contentBytes' => base64_encode($rawBytes),
            ];

            if ($attachment->getDisposition() === 'inline' && $attachment->hasContentId()) {
                $graphAtt['isInline'] = true;
                $graphAtt['contentId'] = $attachment->getContentId();
            }

            $graphAttachments[] = $graphAtt;
        }

        if (!empty($graphAttachments)) {
            $graphMessage['attachments'] = $graphAttachments;
        }

        // 5. ADIM: Microsoft Graph Üzerinden Gönder ve Yanıtı Doğrula
        $fromEncoded = rawurlencode($this->fromAddress);
        $sendResponse = (clone $http)->withToken($token)
            ->post("https://graph.microsoft.com/v1.0/users/{$fromEncoded}/sendMail", [
                'message'         => $graphMessage,
                'saveToSentItems' => false,
            ]);

        if ($sendResponse->failed()) {
            $graphErr = $sendResponse->json('error.message') ?? $sendResponse->body();
            Log::error('Microsoft Graph Mail Gönderim Hatası', [
                'status'  => $sendResponse->status(),
                'subject' => $email->getSubject(),
                'to'      => array_map(static fn(Address $a) => $a->getAddress(), $email->getTo()),
                'error'   => $graphErr,
            ]);
            throw new TransportException("Microsoft Graph mail gönderilemedi (HTTP {$sendResponse->status()}): {$graphErr}");
        }
    }

    public function __toString(): string
    {
        return 'microsoft-graph';
    }
}
