<?php

use Illuminate\Auth\Events\Login;
use Illuminate\Cache\ArrayStore;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Rappasoft\LaravelAuthenticationLog\Contracts\AnonymousIpDetector;
use Rappasoft\LaravelAuthenticationLog\Detectors\VpnDetection;
use Rappasoft\LaravelAuthenticationLog\Notifications\SuspiciousActivity;
use Rappasoft\LaravelAuthenticationLog\Tests\TestUser;

const VPN_IP = '203.0.114.7';
const VPN_ANSWER = ['ip' => VPN_IP, 'is_vpn' => true, 'is_tor' => false, 'is_relay' => false];

beforeEach(function () {
    $this->loadLaravelMigrations();
    $this->artisan('migrate', ['--database' => 'testing'])->run();
    Cache::flush();
    Notification::fake();
    Http::preventStrayRequests();

    config([
        'authentication-log.suspicious.anonymous_ips.detector' => VpnDetection::class,
        'services.vpndetection.key' => 'test-key',
    ]);

    $this->user = TestUser::factory()->create(['created_at' => now()->subMinutes(10)]);
    $this->login = function () {
        request()->server->set('REMOTE_ADDR', VPN_IP);
        Event::dispatch(new Login('web', $this->user, false));

        return $this->user->authentications()->first();
    };
});

/** A cache whose reads or writes throw, like Redis when it can't be reached. */
function breakCache(string $method): void
{
    Cache::extend('broken', fn () => Cache::repository(new class ($method) extends ArrayStore {
        public function __construct(private string $broken)
        {
            parent::__construct();
        }

        public function get($key)
        {
            return $this->broken === 'get' ? throw new RuntimeException('Connection refused') : parent::get($key);
        }

        public function put($key, $value, $seconds)
        {
            return $this->broken === 'put' ? throw new RuntimeException('Connection refused') : parent::put($key, $value, $seconds);
        }
    }));
    config(['cache.stores.broken' => ['driver' => 'broken'], 'cache.default' => 'broken']);
}

it('marks a login through a VPN as suspicious', function () {
    Http::fake(['api.vpndetection.io/*' => Http::response(VPN_ANSWER)]);
    config(['authentication-log.notifications.suspicious-activity.enabled' => true]);

    $log = ($this->login)();

    expect($log->is_suspicious)->toBeTrue()
        ->and(json_decode($log->suspicious_reason, true))->toBe([['type' => 'anonymous_ip', 'found' => ['vpn'], 'message' => 'Login through a VPN']]);

    Http::assertSent(fn ($request) => $request->url() === 'https://api.vpndetection.io/'.VPN_IP
        && $request->hasHeader('Authorization', 'Bearer test-key')
        && $request->body() === '');
    Notification::assertSentTo($this->user, SuspiciousActivity::class, function ($notification) {
        return str_contains((string) $notification->toMail($this->user)->render(), 'VPN or Tor');
    });
});

it('stores it next to every other reason', function () {
    Http::fake(['*' => Http::response(['is_vpn' => true, 'is_tor' => true])]);
    config(['authentication-log.suspicious.check_unusual_times' => true, 'authentication-log.suspicious.usual_hours' => []]);

    $log = fn (array $with) => $this->user->authentications()->create($with + ['ip_address' => '198.51.100.1', 'login_at' => now()->subMinutes(20)]);
    foreach (range(1, 5) as $i) {
        $log(['login_successful' => false]);
    }
    $log(['login_successful' => true, 'location' => ['country' => 'Germany']]);
    $log(['login_successful' => true, 'location' => ['country' => 'Japan']]);

    $reason = ($this->login)()->fresh()->suspicious_reason;

    expect(strlen($reason))->toBeGreaterThan(255)
        ->and(array_column(json_decode($reason, true), 'type'))->toBe(['multiple_failed_logins', 'rapid_location_change', 'unusual_login_time', 'anonymous_ip'])
        ->and(json_decode($reason, true)[3]['message'])->toBe('Login through a VPN and Tor');
});

it('only flags the configured kinds', function (array $kinds, array $answer, array $found) {
    Http::fake(['*' => Http::response($answer)]);
    config(['authentication-log.suspicious.anonymous_ips.kinds' => $kinds]);

    expect(array_column($this->user->detectSuspiciousActivity(VPN_IP), 'found'))->toBe($found);
})->with([
    'vpn, asked for both' => [['vpn', 'tor'], VPN_ANSWER, [['vpn']]],
    'vpn, asked for tor' => [['tor'], VPN_ANSWER, []],
    'both' => [['vpn', 'tor'], ['is_vpn' => true, 'is_tor' => true], [['vpn', 'tor']]],
    'neither' => [['vpn', 'tor'], ['is_vpn' => false, 'is_tor' => false], []],
]);

it('sends nothing by default, without an address or for a private one', function (array $config, ?string $ip) {
    Http::fake();
    config($config);

    expect($this->user->detectSuspiciousActivity($ip))->toBeEmpty();
    Http::assertNothingSent();
})->with([
    'the package default' => [fn () => ['authentication-log.suspicious' => (require __DIR__.'/../../config/authentication-log.php')['suspicious']], VPN_IP],
    'a config published before it existed' => [['authentication-log.suspicious' => ['failed_login_threshold' => 5]], VPN_IP],
    'no address' => [[], null],
    'private' => [[], '192.168.1.1'],
]);

it('looks an address up once an hour', function () {
    Http::fake(['*' => Http::response(VPN_ANSWER)]);

    $this->user->detectSuspiciousActivity(VPN_IP);
    expect($this->user->detectSuspiciousActivity(VPN_IP))->toHaveCount(1);
    Http::assertSentCount(1);

    $this->travel(61)->minutes();
    $this->user->detectSuspiciousActivity(VPN_IP);
    Http::assertSentCount(2);
});

it('logs the user in, unflagged, when the lookup fails', function (Closure $response) {
    Http::fake(['*' => $response]);

    $log = ($this->login)();

    expect($log->login_successful)->toBeTrue()
        ->and($log->is_suspicious)->toBeFalse();
})->with([
    'timeout' => [fn () => throw new ConnectionException('cURL error 28: Operation timed out')],
    'quota used up' => [fn () => Http::response(['error' => 'quota'], 429)],
    'not JSON' => [fn () => Http::response('<html>')],
    'a missing flag' => [fn () => Http::response(['is_tor' => false])],
]);

it('logs the user in, unflagged, when the detector is not set up', function (array $config) {
    Http::fake();
    config($config);

    expect(($this->login)()->is_suspicious)->toBeFalse();
    Http::assertNothingSent();
})->with([
    'no key' => [['services.vpndetection.key' => null]],
    'no such class' => [['authentication-log.suspicious.anonymous_ips.detector' => 'App\\Missing']],
]);

it('waits a minute after a failure, whatever the address', function () {
    Http::fake(['*' => Http::sequence()->pushStatus(500)->push(VPN_ANSWER)]);

    expect($this->user->detectSuspiciousActivity('203.0.114.8'))->toBeEmpty()
        ->and($this->user->detectSuspiciousActivity(VPN_IP))->toBeEmpty();
    Http::assertSentCount(1);

    $this->travel(61)->seconds();
    expect($this->user->detectSuspiciousActivity(VPN_IP))->toHaveCount(1);
});

it('logs the user in when the cache fails', function (string $method, int $status, bool $flagged) {
    Http::fake(['*' => Http::response(VPN_ANSWER, $status)]);
    config(['authentication-log.notifications.new-device.enabled' => false]);
    breakCache($method);

    $log = ($this->login)();

    expect($log->login_successful)->toBeTrue()
        ->and($log->is_suspicious)->toBe($flagged);
})->with([
    'reading' => ['get', 200, false],
    'storing the answer' => ['put', 200, true],
    'storing the pause after a failed lookup' => ['put', 500, false],
]);

it('takes another detector', function () {
    Http::fake();
    app()->bind('tor-list', fn () => new class () implements AnonymousIpDetector {
        public function detect(string $ip): array
        {
            return ['tor'];
        }
    });
    config(['authentication-log.suspicious.anonymous_ips.detector' => 'tor-list']);

    expect(array_column($this->user->detectSuspiciousActivity(VPN_IP), 'message'))->toBe(['Login through Tor']);
    Http::assertNothingSent();
});
