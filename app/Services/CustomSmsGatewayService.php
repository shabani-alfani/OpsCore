<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

class CustomSmsGatewayService
{
    /** @return array{message_id:?string,response:string} */
    public function send(string $phone, string $message): array
    {
        $gatewayUrl = (string) config('sms.gateway_url');
        $apiKey = (string) config('sms.api_key');
        $systemId = (string) config('sms.system_id');
        if (! $gatewayUrl || ! $apiKey || ! $systemId) {
            throw new RuntimeException('SMS gateway settings are incomplete.');
        }

        $body = json_encode([
            'recipients' => $this->formatPhone($phone),
            'message' => $message,
            'datetime' => now(config('app.timezone'))->format('Y-m-d H:i:s'),
            'mobileServiceId' => (string) config('sms.mobile_service_id'),
            'senderId' => (string) config('sms.sender_id'),
            'messageId' => (string) Str::uuid(),
        ], JSON_THROW_ON_ERROR);
        $hash = base64_encode(hash_hmac('sha256', $body, $apiKey, true));

        try {
            $response = Http::timeout((int) config('sms.timeout', 20))
                ->withHeaders(['hash' => $hash, 'sysId' => $systemId])
                ->withBody($body, 'application/json')
                ->send('POST', $gatewayUrl);
        } catch (ConnectionException $exception) {
            throw new RuntimeException('SMS gateway connection failed: '.$exception->getMessage(), previous: $exception);
        }

        $raw = $response->body();
        $json = $response->json();
        if (! $response->successful() || ($json !== null && ($json['success'] ?? true) === false)) {
            throw new RuntimeException('SMS gateway rejected the request: '.mb_substr((string) ($json['statusMessage'] ?? $raw), 0, 4000));
        }

        return ['message_id' => isset($json['messageId']) ? (string) $json['messageId'] : null, 'response' => mb_substr($raw, 0, 5000)];
    }

    private function formatPhone(string $phone): string
    {
        $number = preg_replace('/\D+/', '', $phone);
        if (str_starts_with($number, '0')) {
            return '255'.substr($number, 1);
        }

        return strlen($number) === 9 ? '255'.$number : $number;
    }
}
