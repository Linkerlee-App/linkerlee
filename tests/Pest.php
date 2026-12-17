<?php

use App\Models\Group;
use App\Models\PublicLink;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind a different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

/**
 * A public share URL for a real collection, with a share_id the /share/{shareId} route
 * can actually decode.
 *
 * share_id is assigned rather than mass-assigned: PublicLink declares no $fillable, so
 * update() on it throws. The id has to exist before the Sqid can be built from it, which
 * is why the row is saved twice.
 */
function shareUrl(string $title = 'Reading list'): string
{
    $user = User::factory()->create();
    $group = Group::factory()->create(['user_id' => $user->id, 'title' => $title]);

    $publicLink = PublicLink::make();
    $publicLink->user_id = $user->id;
    $publicLink->share_id = 'pending';
    $publicLink->publicLinkable()->associate($group);
    $publicLink->save();

    $publicLink->share_id = (new Sqids\Sqids(minLength: 10))->encode([$publicLink->id]);
    $publicLink->save();

    return route('share', $publicLink->share_id);
}
