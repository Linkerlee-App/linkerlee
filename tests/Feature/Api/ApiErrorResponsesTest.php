<?php

use App\Models\Link;
use App\Models\User;

/**
 * Every request below deliberately omits `Accept: application/json`. An API
 * client that forgets the header used to get a 302 to the HTML login page for a
 * missing or expired token, which a client following redirects reads as a 200.
 * The API now answers in JSON whatever the client asks for, and the web app
 * keeps its redirects and HTML error pages.
 */
test('a request without a token gets a 401 in json', function () {
    $this->get('/api/user')
        ->assertUnauthorized()
        ->assertExactJson(['message' => 'Unauthenticated.']);
});

test('a request with an unknown token gets a 401 in json', function () {
    $this->withHeaders(['Authorization' => 'Bearer 1|not-a-real-token'])
        ->post('/api/links', ['link' => 'https://example.com'])
        ->assertUnauthorized()
        ->assertExactJson(['message' => 'Unauthenticated.']);
});

test('a token without the create ability gets a 403 in json', function () {
    $token = User::factory()->create()->createToken('read-only', ['read'])->plainTextToken;

    $this->withHeaders(['Authorization' => "Bearer {$token}"])
        ->post('/api/links', ['link' => 'https://example.com'])
        ->assertForbidden()
        ->assertHeader('Content-Type', 'application/json');
});

test('another user\'s link is a 404 in json', function () {
    $token = User::factory()->create()->createToken('ext', ['create'])->plainTextToken;
    $someoneElsesLink = Link::factory()->create(['user_id' => User::factory()->create()->id]);

    $this->withHeaders(['Authorization' => "Bearer {$token}"])
        ->put("/api/links/{$someoneElsesLink->id}", ['title' => 'mine now'])
        ->assertNotFound()
        ->assertHeader('Content-Type', 'application/json');
});

test('an api route that does not exist is a 404 in json', function () {
    $this->get('/api/no-such-endpoint')
        ->assertNotFound()
        ->assertHeader('Content-Type', 'application/json');
});

test('a wrong http method on an api route is a 405 in json', function () {
    $this->get('/api/links')
        ->assertMethodNotAllowed()
        ->assertHeader('Content-Type', 'application/json');
});

test('the web app still redirects a guest to the login page', function () {
    $this->get('/dashboard')->assertRedirect(route('login'));
});

test('the web app still answers an unknown page with html', function () {
    $this->get('/no-such-page')
        ->assertNotFound()
        ->assertHeader('Content-Type', 'text/html; charset=utf-8');
});
