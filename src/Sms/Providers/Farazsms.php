<?php

namespace Larevio\PersianProviders\Sms\Providers;

use Illuminate\Http\Client\Response;
use InvalidArgumentException;
use Larevio\PersianProviders\Sms\Abstracts\SmsProvider;
use Larevio\PersianProviders\Sms\Contracts\HasBalance;
use Larevio\PersianProviders\Sms\Data\SmsBalance;

/** Faraz SMS REST API, https://docs.farazsms.com */
class Farazsms extends SmsProvider implements HasBalance
{
    protected string $name = 'farazsms';

    protected string $title = 'Faraz SMS';

    protected string $baseUrl = 'https://api.iranpayamak.com';

    public function sendBulk(array $phones, string $text, string|int|null $line = null): bool
    {
        $this->validateRecipients($phones, $text);

        return $this->successful($this->post('/ws/v1/sms/simple', [
            'text' => $text,
            'recipients' => array_values($phones),
            'line_number' => $this->sender($line),
            'number_format' => 'english',
        ], $this->headers()));
    }

    public function sendPattern(mixed $template, array $args, string $to): bool
    {
        if (! is_string($template) || trim($template) === '' || trim($to) === '' || ($args !== [] && array_is_list($args))) {
            throw new InvalidArgumentException('Faraz SMS patterns require a code, recipient, and named variables.');
        }
        foreach ($args as $name => $value) {
            if (! is_string($name) || (! is_string($value) && ! is_numeric($value))) {
                throw new InvalidArgumentException('Pattern variables must have names and scalar values.');
            }
        }

        $payload = [
            'code' => $template,
            'recipient' => $to,
            'line_number' => $this->sender(null),
            'number_format' => 'english',
        ];
        if ($args !== []) {
            $payload['attributes'] = array_map('strval', $args);
        }

        return $this->successful($this->post('/ws/v1/sms/pattern', $payload, $this->headers()));
    }

    public function balance(): SmsBalance
    {
        $response = $this->get('/ws/v1/account/balance', $this->headers());
        $this->successful($response);

        return $this->balanceResult($this->json($response)['data']['balanceAmount'] ?? null, 'IRT');
    }

    protected function headers(): array
    {
        return ['Api-Key' => $this->credential('token')];
    }

    protected function successful(Response $response): bool
    {
        $data = $this->json($response);

        if (! $response->successful() || ($data['status'] ?? null) !== 'success') {
            throw $this->rejected($response, null, $this->message($data));
        }

        return true;
    }

    private function sender(string|int|null $line): string
    {
        return (string) ($this->line($line) ?? $this->credential('line'));
    }

    private function message(array $data): ?string
    {
        $message = $data['message'] ?? $data['messages'] ?? null;
        if (is_string($message) && trim($message) !== '') {
            return $message;
        }
        if (! is_array($message)) {
            return null;
        }

        $parts = [];
        array_walk_recursive($message, function (mixed $value) use (&$parts): void {
            if (is_string($value) && trim($value) !== '') {
                $parts[] = $value;
            }
        });

        return $parts === [] ? null : implode(' ', $parts);
    }
}
