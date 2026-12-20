<?php

use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;
use Larevio\PersianProviders\Exceptions\AuthenticationException;
use Larevio\PersianProviders\Exceptions\ConfigurationException;
use Larevio\PersianProviders\Exceptions\InvalidResponseException;
use Larevio\PersianProviders\Exceptions\ProviderException;
use Larevio\PersianProviders\Sms\Abstracts\SmsProvider;
use Larevio\PersianProviders\Sms\Providers\Farazsms;

it('sends Kavenegar messages and lookup templates with documented form fields', function () {
    Http::swap(new Factory);
    Http::preventStrayRequests();
    Http::fake([
        'https://api.kavenegar.com/v1/key/sms/send.json' => Http::response(['return' => ['status' => 200, 'message' => 'Accepted']]),
        'https://api.kavenegar.com/v1/key/verify/lookup.json' => Http::response(['return' => ['status' => 200, 'message' => 'Accepted']]),
    ]);

    $gateway = SmsProvider::make('kavenegar', ['token' => 'key', 'line' => '1000']);
    $sent = $gateway->sendBulk(['09120000000', '09120000001'], 'Hello');
    $verified = $gateway->sendPattern('login', ['token' => '1234', 'token2' => 'Ali'], '09120000000');

    expect($sent)->toBeTrue();
    expect($verified)->toBeTrue();
    Http::assertSent(fn ($request) => $request->url() === 'https://api.kavenegar.com/v1/key/sms/send.json'
        && $request->data()['receptor'] === '09120000000,09120000001'
        && $request->data()['sender'] === '1000');
    Http::assertSent(fn ($request) => $request->url() === 'https://api.kavenegar.com/v1/key/verify/lookup.json'
        && $request->data()['template'] === 'login'
        && $request->data()['token'] === '1234'
        && $request->data()['token2'] === 'Ali');
});

it('sends Ghasedak single, bulk, and OTP messages with documented fields', function () {
    Http::swap(new Factory);
    Http::preventStrayRequests();
    Http::fake([
        'https://gateway.ghasedak.me/rest/api/v1/WebService/SendSingleSMS' => Http::response(['IsSuccess' => true, 'StatusCode' => 200]),
        'https://gateway.ghasedak.me/rest/api/v1/WebService/SendBulkSMS' => Http::response(['IsSuccess' => true, 'StatusCode' => 200]),
        'https://gateway.ghasedak.me/rest/api/v1/WebService/SendOtpSMS' => Http::response(['IsSuccess' => true, 'StatusCode' => 200]),
    ]);

    $gateway = SmsProvider::make('ghasedak', ['token' => 'key', 'line' => '2100']);
    $sent = $gateway->send('09120000000', 'Hello');
    $bulk = $gateway->sendBulk(['09120000000', '09120000001'], 'Hello');
    $verified = $gateway->sendPattern('login', ['Code' => '1234'], '09120000000');

    expect($sent)->toBeTrue();
    expect($bulk)->toBeTrue();
    expect($verified)->toBeTrue();
    Http::assertSent(fn ($request) => $request->url() === 'https://gateway.ghasedak.me/rest/api/v1/WebService/SendSingleSMS'
        && $request->data()['receptor'] === '09120000000'
        && $request->hasHeader('ApiKey', 'key'));
    Http::assertSent(fn ($request) => $request->url() === 'https://gateway.ghasedak.me/rest/api/v1/WebService/SendBulkSMS'
        && $request->data()['receptors'] === ['09120000000', '09120000001']);
    Http::assertSent(fn ($request) => $request->url() === 'https://gateway.ghasedak.me/rest/api/v1/WebService/SendOtpSMS'
        && $request->data()['templateName'] === 'login'
        && $request->data()['inputs'] === [['param' => 'Code', 'value' => '1234']]
        && $request->data()['receptors'][0]['mobile'] === '09120000000'
        && $request->data()['receptors'][0]['clientReferenceId'] !== '');
});

it('sends SMS.ir bulk and verification messages with documented fields', function () {
    Http::swap(new Factory);
    Http::preventStrayRequests();
    Http::fake([
        'https://api.sms.ir/v1/send/bulk' => Http::response(['status' => 1, 'message' => 'Successful']),
        'https://api.sms.ir/v1/send/verify' => Http::response(['status' => 1, 'message' => 'Successful']),
    ]);

    $gateway = SmsProvider::make('smsir', ['token' => 'key', 'line' => 3000]);
    $sent = $gateway->send('09120000000', 'Hello');
    $verified = $gateway->sendPattern(123, ['Code' => '1234'], '09120000000');

    expect($sent)->toBeTrue();
    expect($verified)->toBeTrue();
    Http::assertSent(fn ($request) => $request->url() === 'https://api.sms.ir/v1/send/bulk'
        && $request->data()['messageText'] === 'Hello'
        && $request->data()['mobiles'] === ['09120000000']
        && $request->hasHeader('X-API-KEY', 'key'));
    Http::assertSent(fn ($request) => $request->url() === 'https://api.sms.ir/v1/send/verify'
        && $request->data()['templateId'] === 123
        && $request->data()['parameters'] === [['name' => 'Code', 'value' => '1234']]);
});

it('sends MeliPayamak and FaraPayamak using their own credentials', function ($provider) {
    Http::swap(new Factory);
    Http::preventStrayRequests();
    Http::fake([
        'https://rest.payamak-panel.com/api/SendSMS/SendSMS' => Http::response(['RetStatus' => 1, 'Value' => '123']),
        'https://rest.payamak-panel.com/api/SendSMS/BaseServiceNumber' => Http::response(['RetStatus' => 1, 'Value' => '124']),
    ]);

    $gateway = SmsProvider::make($provider, ['username' => $provider, 'password' => 'secret', 'line' => '5000']);
    $sent = $gateway->sendBulk(['09120000000', '09120000001'], 'Hello');
    $verified = $gateway->sendPattern(123, ['1234', 'Ali'], '09120000000');

    expect($sent)->toBeTrue();
    expect($verified)->toBeTrue();
    Http::assertSent(fn ($request) => $request->url() === 'https://rest.payamak-panel.com/api/SendSMS/SendSMS'
        && $request->data()['username'] === $provider
        && $request->data()['to'] === '09120000000,09120000001');
    Http::assertSent(fn ($request) => $request->url() === 'https://rest.payamak-panel.com/api/SendSMS/BaseServiceNumber'
        && $request->data()['bodyId'] === 123
        && $request->data()['text'] === '1234;Ali');
})->with(['melipayamak', 'farapayamak']);

it('throws the provider exception when an SMS API rejects a request', function ($provider, $config, $url, $reply, $exception, $code) {
    Http::swap(new Factory);
    Http::preventStrayRequests();
    Http::fake([$url => Http::response($reply)]);

    $error = null;
    try {
        SmsProvider::make($provider, $config)->send('09120000000', 'Hello');
    } catch (Throwable $caught) {
        $error = $caught;
    }

    expect($error)->toBeInstanceOf($exception)
        ->and($error->getCode())->toBe($code)
        ->and($error->provider)->toBe($provider);
})->with([
    ['kavenegar', ['token' => 'key', 'line' => ''], 'https://api.kavenegar.com/v1/key/sms/send.json', ['return' => ['status' => 418, 'message' => 'Insufficient credit']], ProviderException::class, 418],
    ['smsir', ['token' => 'key', 'line' => 3000], 'https://api.sms.ir/v1/send/bulk', ['status' => 10, 'message' => 'Invalid API key'], ProviderException::class, 10],
    ['melipayamak', ['username' => 'user', 'password' => 'pass', 'line' => '5000'], 'https://rest.payamak-panel.com/api/SendSMS/SendSMS', ['RetStatus' => 0, 'Value' => '12'], ProviderException::class, 12],
    ['farapayamak', ['username' => 'user', 'password' => 'pass', 'line' => '5000'], 'https://rest.payamak-panel.com/api/SendSMS/SendSMS', ['RetStatus' => 0, 'Value' => '12'], ProviderException::class, 12],
    ['ghasedak', ['token' => 'key', 'line' => ''], 'https://gateway.ghasedak.me/rest/api/v1/WebService/SendSingleSMS', ['IsSuccess' => false, 'StatusCode' => 418, 'Message' => 'Insufficient credit'], ProviderException::class, 418],
]);

it('keeps an SMS.ir HTTP error as a provider exception', function () {
    Http::swap(new Factory);
    Http::preventStrayRequests();
    Http::fake(['https://api.sms.ir/v1/send/bulk' => Http::response(['status' => 10, 'message' => 'Invalid API key'], 401)]);

    $error = null;
    try {
        SmsProvider::make('smsir', ['token' => 'key', 'line' => 3000])->send('09120000000', 'Hello');
    } catch (Throwable $caught) {
        $error = $caught;
    }

    expect($error)->toBeInstanceOf(AuthenticationException::class);
    expect($error->getCode())->toBe(10);
});

it('gives every Ghasedak bulk send the required client reference', function () {
    Http::swap(new Factory);
    Http::preventStrayRequests();
    Http::fake(['*' => Http::response(['IsSuccess' => true, 'StatusCode' => 200])]);

    SmsProvider::make('ghasedak')->sendBulk(['09120000000'], 'Hello');

    Http::assertSent(fn ($request) => is_string($request['clientReferenceId']) && $request['clientReferenceId'] !== '' && ! isset($request['lineNumber']));
});

it('sends OneSMS messages with the fields in its Postman collection', function () {
    Http::swap(new Factory);
    Http::preventStrayRequests();
    Http::fake(['https://connect.onesms.ir/v1/send/quick' => Http::response(['id' => 274])]);

    $gateway = SmsProvider::make('onesms', ['token' => 'key', 'line' => '9890002999']);

    expect($gateway->sendBulk(['09120000000', '989120000001'], 'سلام'))->toBeTrue()
        ->and($gateway->send('09120000000', 'سلام', '9890003000'))->toBeTrue();
    Http::assertSent(fn ($request) => $request->data() === ['from' => '9890002999', 'to' => ['989120000000', '989120000001'], 'body' => 'سلام']
        && $request->hasHeader('X-API-Key', 'key'));
    Http::assertSent(fn ($request) => $request->data() === ['from' => '9890003000', 'to' => ['989120000000'], 'body' => 'سلام']);
    Http::assertSentCount(2);
});

it('sends OneSMS pattern variables as an object keyed by position', function () {
    Http::swap(new Factory);
    Http::preventStrayRequests();
    Http::fake(['https://connect.onesms.ir/v1/send/pattern' => Http::response(['id' => 274])]);

    expect(sms('onesms')->to('09120000000')->templateId('login')->sendPattern(['1234', 56]))->toBeTrue();
    Http::assertSent(fn ($request) => $request['from'] === '9890002999' && $request['to'] === ['989120000000'] && $request['pattern'] === 'login'
        && str_contains($request->body(), '"data":{"0":"1234","1":"56"}')
        && $request->hasHeader('X-API-Key', 'key'));
});

it('rejects invalid OneSMS input before sending', function ($template, $args, $to) {
    Http::swap(new Factory);
    Http::fake();

    expect(fn () => SmsProvider::make('onesms')->sendPattern($template, $args, $to))->toThrow(InvalidArgumentException::class);
    Http::assertNothingSent();
})->with([
    ['', ['1234'], '09120000000'],
    [12, ['1234'], '09120000000'],
    ['login', ['code' => '1234'], '09120000000'],
    ['login', [['1234']], '09120000000'],
    ['login', ['1234'], ' '],
]);

it('requires a OneSMS line and token before sending', function ($config, $setting) {
    Http::swap(new Factory);
    Http::fake();

    expect(fn () => SmsProvider::make('onesms', $config)->send('09120000000', 'Hello'))->toThrow(ConfigurationException::class, "The '$setting' setting for 'onesms' is empty.");
    Http::assertNothingSent();
})->with([
    [['line' => ''], 'line'],
    [['token' => ''], 'token'],
]);

it('reports OneSMS authentication failures with the provider code', function ($status, $message) {
    Http::swap(new Factory);
    Http::preventStrayRequests();
    Http::fake(['*' => Http::response(['code' => 104, 'message' => $message], $status)]);

    try {
        SmsProvider::make('onesms')->send('09120000000', 'Hello');
        $this->fail('Expected an authentication failure.');
    } catch (AuthenticationException $e) {
        expect($e->providerCode)->toBe(104)->and($e->getMessage())->toBe($message);
    }
})->with([
    [401, 'API key is required'],
    [403, 'Invalid API key'],
]);

it('does not treat OneSMS errors or malformed replies as sent', function ($reply, $exception) {
    Http::swap(new Factory);
    Http::preventStrayRequests();
    Http::fake(['*' => $reply]);

    expect(fn () => SmsProvider::make('onesms')->send('09120000000', 'Hello'))->toThrow($exception);
    Http::assertSentCount(1);
})->with([
    'validation error' => fn () => [Http::response(['code' => 105, 'message' => 'Invalid request'], 400), ProviderException::class],
    'error code on HTTP 200' => fn () => [Http::response(['code' => 105, 'message' => 'Invalid request']), ProviderException::class],
    'server error' => fn () => [Http::response(['message' => 'Unavailable'], 500), ProviderException::class],
    'non-JSON error' => fn () => [Http::response('Bad gateway', 502), ProviderException::class],
    'non-JSON success' => fn () => [Http::response('OK'), InvalidResponseException::class],
    'redirect' => fn () => [Http::response('', 302), InvalidResponseException::class],
]);

it('reads the OneSMS balance from its observed reply', function () {
    Http::swap(new Factory);
    Http::preventStrayRequests();
    Http::fake(['https://connect.onesms.ir/v1/account/balance' => Http::response(['balance' => 6400, 'code' => 0])]);

    $balance = sms('onesms')->balance();

    expect($balance->amount)->toBe('6400')->and($balance->unit)->toBeNull();
});

it('does not advertise OneSMS batch or scheduled sending', function () {
    Http::swap(new Factory);
    Http::fake();

    $sms = sms('onesms');

    expect($sms->supportsBatch())->toBeFalse()->and($sms->supportsSchedule())->toBeFalse()->and($sms->supportsBalance())->toBeTrue();
    expect(fn () => $sms->sendBatch([['phone' => '09120000000', 'text' => 'Hello']]))->toThrow(BadMethodCallException::class);
    Http::assertNothingSent();
});

it('resolves Faraz SMS from the factory', function () {
    expect(SmsProvider::make('farazsms', ['token' => 'key', 'line' => '3000505']))
        ->toBeInstanceOf(Farazsms::class);
});

it('sends Faraz SMS bulk messages with the documented JSON fields', function () {
    Http::swap(new Factory);
    Http::preventStrayRequests();
    Http::fake(['https://api.iranpayamak.com/ws/v1/sms/simple' => Http::response(['status' => 'success', 'data' => ['id' => 101], 'message' => ''], 201)]);

    $gateway = SmsProvider::make('farazsms', ['token' => 'key', 'line' => '3000505']);

    expect($gateway->sendBulk(['09120000000', '09120000001'], 'Hello'))->toBeTrue()
        ->and($gateway->send('09120000000', 'Hello', '5000505'))->toBeTrue();
    Http::assertSent(fn ($request) => $request->url() === 'https://api.iranpayamak.com/ws/v1/sms/simple'
        && $request->method() === 'POST'
        && $request->data() === [
            'text' => 'Hello',
            'recipients' => ['09120000000', '09120000001'],
            'line_number' => '3000505',
            'number_format' => 'english',
        ]
        && $request->hasHeader('Api-Key', 'key')
        && $request->hasHeader('Accept', 'application/json')
        && $request->hasHeader('Content-Type', 'application/json')
        && ! isset($request['username'])
        && ! isset($request['password']));
    Http::assertSent(fn ($request) => $request['line_number'] === '5000505' && $request['recipients'] === ['09120000000']);
    Http::assertSentCount(2);
});

it('sends Faraz SMS pattern variables as named attributes', function () {
    Http::swap(new Factory);
    Http::preventStrayRequests();
    Http::fake(['https://api.iranpayamak.com/ws/v1/sms/pattern' => Http::response(['status' => 'success', 'data' => ['id' => 102], 'message' => ''])]);

    expect(sms('farazsms')->to('09120000000')->templateId('pattern_code')->sendPattern(['code' => '12345']))->toBeTrue();
    Http::assertSent(fn ($request) => $request->url() === 'https://api.iranpayamak.com/ws/v1/sms/pattern'
        && $request['code'] === 'pattern_code'
        && $request['recipient'] === '09120000000'
        && $request['line_number'] === '3000505'
        && $request['number_format'] === 'english'
        && str_contains($request->body(), '"attributes":{"code":"12345"}')
        && $request->hasHeader('Api-Key', 'key'));
});

it('omits empty Faraz SMS pattern attributes', function () {
    Http::swap(new Factory);
    Http::preventStrayRequests();
    Http::fake(['https://api.iranpayamak.com/ws/v1/sms/pattern' => Http::response(['status' => 'success', 'data' => ['id' => 102], 'message' => ''])]);

    expect(SmsProvider::make('farazsms')->sendPattern('pattern_code', [], '09120000000'))->toBeTrue();
    Http::assertSent(fn ($request) => ! array_key_exists('attributes', $request->data())
        && ! array_key_exists('schedule', $request->data()));
});

it('rejects invalid Faraz SMS pattern input before sending', function ($template, $args, $to) {
    Http::swap(new Factory);
    Http::fake();

    expect(fn () => SmsProvider::make('farazsms')->sendPattern($template, $args, $to))->toThrow(InvalidArgumentException::class);
    Http::assertNothingSent();
})->with([
    ['', ['code' => '12345'], '09120000000'],
    [12, ['code' => '12345'], '09120000000'],
    ['pattern_code', ['12345'], '09120000000'],
    ['pattern_code', ['code' => ['12345']], '09120000000'],
    ['pattern_code', ['code' => '12345'], ' '],
]);

it('requires a Faraz SMS line and token before sending', function ($config, $setting) {
    Http::swap(new Factory);
    Http::fake();

    expect(fn () => SmsProvider::make('farazsms', $config)->send('09120000000', 'Hello'))->toThrow(ConfigurationException::class, "The '$setting' setting for 'farazsms' is empty.");
    Http::assertNothingSent();
})->with([
    [['line' => ''], 'line'],
    [['token' => ''], 'token'],
]);

it('reports Faraz SMS authentication failures with the provider message', function ($status, $message) {
    Http::swap(new Factory);
    Http::preventStrayRequests();
    Http::fake(['*' => Http::response(['status' => 'error', 'data' => null, 'message' => $message], $status)]);

    try {
        SmsProvider::make('farazsms')->send('09120000000', 'Hello');
        $this->fail('Expected an authentication failure.');
    } catch (AuthenticationException $e) {
        expect($e->provider)->toBe('farazsms')->and($e->getMessage())->toBe($message)->and($e->httpStatus)->toBe($status);
    }
})->with([
    [401, 'Unauthorized'],
    [403, 'Forbidden'],
]);

it('does not treat Faraz SMS errors or malformed replies as sent', function ($reply, $exception) {
    Http::swap(new Factory);
    Http::preventStrayRequests();
    Http::fake(['*' => $reply]);

    expect(fn () => SmsProvider::make('farazsms')->send('09120000000', 'Hello'))->toThrow($exception);
    Http::assertSentCount(1);
})->with([
    'validation error' => fn () => [Http::response(['status' => 'error', 'data' => null, 'messages' => ['line_number' => ['The line number field is required.']]], 422), ProviderException::class],
    'error status on HTTP 200' => fn () => [Http::response(['status' => 'error', 'data' => null, 'message' => 'Insufficient credit']), ProviderException::class],
    'server error' => fn () => [Http::response(['status' => 'error', 'message' => 'Unavailable'], 500), ProviderException::class],
    'non-JSON error' => fn () => [Http::response('Bad gateway', 502), ProviderException::class],
    'non-JSON success' => fn () => [Http::response('OK'), InvalidResponseException::class],
    'redirect' => fn () => [Http::response('', 302), InvalidResponseException::class],
]);

it('reads the Faraz SMS balance in tomans from the documented reply', function () {
    Http::swap(new Factory);
    Http::preventStrayRequests();
    Http::fake(['https://api.iranpayamak.com/ws/v1/account/balance' => Http::response([
        'status' => 'success',
        'message' => null,
        'data' => ['balanceAmount' => 5000, 'balanceCount' => 25, 'details' => []],
    ])]);

    $balance = sms('farazsms')->balance();

    expect($balance->amount)->toBe('5000')->and($balance->unit)->toBe('IRT');
    Http::assertSent(fn ($request) => $request->method() === 'GET'
        && $request->hasHeader('Api-Key', 'key')
        && $request->hasHeader('Accept', 'application/json'));
});

it('does not advertise Faraz SMS batch or scheduled sending', function () {
    Http::swap(new Factory);
    Http::fake();

    $sms = sms('farazsms');

    expect($sms->supportsBatch())->toBeFalse()->and($sms->supportsSchedule())->toBeFalse()->and($sms->supportsBalance())->toBeTrue();
    expect(fn () => $sms->sendBatch([['phone' => '09120000000', 'text' => 'Hello']]))->toThrow(BadMethodCallException::class);
    Http::assertNothingSent();
});
