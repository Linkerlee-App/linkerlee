<?php

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Laravel 13 hardens two places where data read back from storage used to go
 * through unserialize(): sessions are stored as JSON, and the cache refuses to
 * rebuild PHP objects. The suite normally runs on the array session driver
 * and array cache store, which skip both paths, so these tests switch to the
 * database drivers the application uses in production.
 */
/**
 * The test client reuses one application, whose session store and auth guard
 * keep the previous request's state in memory. Dropping both makes the next
 * request rebuild them from what was written to the sessions table.
 */
function forgetSessionInMemory(): void
{
    auth()->forgetGuards();
    app('session')->forgetDrivers();
    app()->forgetInstance('session.store');
}

test('sessions are stored as json and still carry validation errors', function () {
    config(['session.driver' => 'database']);

    $user = User::factory()->create();

    $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'wrong-password',
    ])->assertSessionHasErrors('email');

    $payload = base64_decode(DB::table('sessions')->value('payload'));

    expect(json_decode($payload, true))->toBeArray();

    $sessionId = DB::table('sessions')->value('id');

    forgetSessionInMemory();

    $this->withCookie(config('session.cookie'), $sessionId)
        ->get(route('login'))
        ->assertInertia(fn ($page) => $page->has('errors.email'));
});

test('users stay signed in across requests with json sessions', function () {
    config(['session.driver' => 'database']);

    $user = User::factory()->create();

    $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
    ]);

    $sessionId = DB::table('sessions')->where('user_id', $user->id)->value('id');

    forgetSessionInMemory();

    $this->withCookie(config('session.cookie'), $sessionId)
        ->get(route('dashboard'))
        ->assertOk();

    $this->assertAuthenticatedAs($user);
});

test('a session written by the php serializer signs the user out instead of failing', function () {
    config(['session.driver' => 'database']);

    $user = User::factory()->create();
    $sessionId = Str::random(40);

    DB::table('sessions')->insert([
        'id' => $sessionId,
        'user_id' => $user->id,
        'payload' => base64_encode(serialize([
            '_token' => Str::random(40),
            auth()->guard('web')->getName() => $user->id,
        ])),
        'last_activity' => now()->timestamp,
    ]);

    $this->withCookie(config('session.cookie'), $sessionId)
        ->get(route('dashboard'))
        ->assertRedirect(route('login'));

    $this->assertGuest();
});

test('the cache does not rebuild php objects', function () {
    $cache = Cache::store('database');

    $cache->put('hardening:object', new ArrayObject(['a' => 1]), 60);
    $cache->put('hardening:scalars', ['xml' => '<urlset/>'], 60);

    expect($cache->get('hardening:object'))->toBeInstanceOf(__PHP_Incomplete_Class::class)
        ->and($cache->get('hardening:scalars'))->toBe(['xml' => '<urlset/>']);
});
