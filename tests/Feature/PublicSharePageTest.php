<?php

test('a shared collection renders', function () {
    $this->get(shareUrl('Reading list'))
        ->assertOk()
        ->assertSee('<title data-inertia>Reading list · Linkerlee</title>', false);
});

test('a share id that does not decode is a 404, not a 500', function (string $shareId) {
    $this->get("/share/{$shareId}")->assertNotFound();
})->with(['x', '0', '-']);

test('a share id that decodes to no share is a 404', function () {
    $this->get('/share/'.(new Sqids\Sqids(minLength: 10))->encode([999]))->assertNotFound();
});

test('a shorter alias of a real share id is a 404, not a second canonical URL', function () {
    $url = shareUrl();
    $id = (new Sqids\Sqids(minLength: 10))->decode(basename($url))[0];

    $this->get('/share/'.(new Sqids\Sqids)->encode([$id]))->assertNotFound();
});
