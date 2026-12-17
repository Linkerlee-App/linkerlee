<?php

use App\Services\Seo\RobotsTxt;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\File;

beforeEach(function () {
    $this->path = storage_path('framework/testing/robots.txt');
    File::ensureDirectoryExists(dirname($this->path));
    File::delete($this->path);
});

afterEach(function () {
    File::delete($this->path);
});

test('the command writes the policy the config describes', function () {
    $this->artisan('seo:publish-robots', ['--path' => $this->path])
        ->assertExitCode(0);

    expect(file_get_contents($this->path))->toBe(RobotsTxt::fromConfig()->build()."\n");
});

test('the command names the host it wrote the policy for', function () {
    // A silent success is how the wrong policy ships: the output has to say which host
    // the file now speaks for so a fork on another domain notices before committing.
    $this->artisan('seo:publish-robots', ['--path' => $this->path])
        ->expectsOutputToContain(config('seo.robots.public_hosts')[0])
        ->assertExitCode(0);
});

test('the command fails rather than reporting success when the write is short', function () {
    // A partial write leaves a truncated policy that a crawler will still obey — most
    // likely one ending mid-Disallow. Reporting success on that is worse than failing.
    $this->mock(Filesystem::class)
        ->shouldReceive('put')
        ->once()
        ->andReturn(12);

    $this->artisan('seo:publish-robots', ['--path' => $this->path])
        ->expectsOutputToContain('Could not write')
        ->assertExitCode(1);
});

test('the published file ends in a newline', function () {
    // POSIX text file, and some crawlers have historically ignored an unterminated
    // final directive.
    $this->artisan('seo:publish-robots', ['--path' => $this->path]);

    expect(file_get_contents($this->path))->toEndWith("\n");
});
