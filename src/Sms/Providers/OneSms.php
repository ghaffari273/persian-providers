<?php

namespace Larevio\PersianProviders\Sms\Providers;

use Illuminate\Http\Client\Response;
use InvalidArgumentException;
use Larevio\PersianProviders\Sms\Abstracts\SmsProvider;
use Larevio\PersianProviders\Sms\Contracts\HasBalance;
use Larevio\PersianProviders\Sms\Data\SmsBalance;

/**
 * OneSMS Connect API. There are no public docs, so this follows its Postman collection v1.7 and observed replies.
 * The balance reply and errors carry a code, 0 on success. Send replies haven't been observed, so a missing code counts as success.
 */
class OneSms extends SmsProvider implements HasBalance
{
    protected string $name = 'onesms';

    protected string $title = 'OneSMS';

    protected string $baseUrl = 'https://connect.onesms.ir/v1/';

    public function sendBulk(array $phones, string $text, string|int|null $line = null): bool
    {
        $this->validateRecipients($phones, $text);

        return $this->successful($this->post('/send/quick', [
            'from' => (string) ($this->line($line) ?? $this->credential('line')),
            'to' => array_values(array_map($this->recipient(...), $phones)),
            'body' => $text,
        ], $this->headers()));
    }

    public function sendPattern(mixed $template, array $args, string $to): bool
    {
        if (! is_string($template) || trim($template) === '' || trim($to) === '' || ! array_is_list($args)) {
            throw new InvalidArgumentException('OneSMS patterns require a key, recipient, and positional variables.');
        }
        foreach ($args as $value) {
            if (! is_string($value) && ! is_numeric($value)) {
                throw new InvalidArgumentException('Pattern variables must be scalar values.');
            }
        }

        return $this->successful($this->post('/send/pattern', [
            'from' => (string) ($this->line(null) ?? $this->credential('line')),
            'to' => [$this->recipient($to)],
            'pattern' => $template,
            // The API takes an object keyed by position, not a JSON list.
            'data' => (object) array_map('strval', $args),
        ], $this->headers()));
    }

    public function balance(): SmsBalance
    {
        $response = $this->get('/account/balance', $this->headers());
        $this->successful($response);

        return $this->balanceResult($this->json($response)['balance'] ?? null);
    }

    protected function headers(): array
    {
        return ['X-API-Key' => $this->credential('token')];
    }

    protected function successful(Response $response): bool
    {
        $data = $this->json($response);

        if (! $response->successful() || ! in_array($data['code'] ?? 0, [0, '0'], true)) {
            throw $this->rejected($response, $data['code'] ?? null, $data['message'] ?? null);
        }

        return true;
    }

    /** The collection writes numbers as 98912..., where the rest of this package uses 0912.... */
    private function recipient(string $phone): string
    {
        return str_starts_with($phone, '09') ? '98'.substr($phone, 1) : $phone;
    }
}
