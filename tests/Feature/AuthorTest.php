<?php

use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    config(['anslet.profile.driver' => 'host']);
});

it('uses an available avatar URL and skips incomplete user references', function () {
    $this->loadLaravelMigrations();
    config(['auth.providers.users.model' => User::class]);
    Schema::table('users', fn ($table) => $table->string('avatar_url')->nullable());
    $writer = User::query()->forceCreate([
        'name' => 'Writer', 'email' => 'writer@example.test', 'password' => 'unused', 'avatar_url' => '/avatars/writer.png',
    ]);
    $byline = fn ($value) => Blade::render('<x-anslet::author :author="$value" />', ['value' => $value]);
    expect($byline($writer->getKey()))->toContain('src="/avatars/writer.png"', 'By Writer');
    $writer->forceFill(['avatar_url' => 'javascript:bad()'])->save();
    expect($byline($writer->getAttribute('email')))->toContain('By Writer')->not->toContain('<img', 'javascript:')
        ->and(trim($byline(null)))->toBe('')
        ->and(trim($byline('missing@example.test')))->toBe('')
        ->and(trim($byline(999)))->toBe('')
        ->and(trim($byline('1a3b2200-c338-4b27-9e74-df28d0983807')))->toBe('');
});

it('allows custom user tables, lookup keys and related name and avatar fields', function () {
    Schema::create('contributors', function ($table) {
        $table->id('writer_id');
        $table->string('contact');
        $table->string('display_name');
        $table->string('headshot');
    });
    Schema::create('profiles', function ($table) {
        $table->integer('owner_id');
        $table->string('pen_name');
    });
    Schema::create('pictures', function ($table) {
        $table->integer('person_id');
        $table->string('picture_url');
    });
    DB::table('contributors')->insert([
        'writer_id' => 42, 'contact' => 'writer@example.test', 'display_name' => 'Sam', 'headshot' => '/sam.jpg',
    ]);
    config([
        'anslet.authors.users_table' => 'contributors',
        'anslet.authors.id_column' => 'writer_id',
        'anslet.authors.email_column' => 'contact',
        'anslet.authors.name_column' => 'display_name',
        'anslet.authors.avatar_column' => 'headshot',
    ]);
    $byline = fn ($value) => Blade::render('<x-anslet::author :author="$value" />', ['value' => $value]);
    expect($byline(42))->toContain('By Sam', 'src="/sam.jpg"');
    config([
        'anslet.authors.name_column' => 'contributors.display_name',
        'anslet.authors.avatar_table' => 'pictures',
        'anslet.authors.avatar_column' => 'picture_url',
        'anslet.authors.avatar_user_column' => 'person_id',
    ]);
    DB::table('pictures')->insert(['person_id' => 99, 'picture_url' => '/wrong.jpg']);
    expect($byline('writer@example.test'))->toContain('By Sam')->not->toContain('<img');

    config(['anslet.authors.name_column' => 'profiles.pen_name', 'anslet.authors.name_user_column' => 'owner_id']);
    expect(trim($byline(42)))->toBe('');
    DB::table('profiles')->insert(['owner_id' => 42, 'pen_name' => 'The Editor']);
    DB::table('pictures')->insert(['person_id' => 42, 'picture_url' => '/editor.jpg']);
    expect($byline('writer@example.test'))->toContain('By The Editor', 'src="/editor.jpg"')
        ->not->toContain('Sam', 'writer@example.test', 'wrong.jpg')
        ->and(trim($byline(99)))->toBe('');
});

it('only embeds available private avatars from the configured disk and directory', function () {
    $this->loadLaravelMigrations();
    config([
        'auth.providers.users.model' => User::class,
        'anslet.authors.name_column' => 'users.name',
        'anslet.authors.avatar_column' => 'users.portrait',
        'anslet.authors.avatar_disk' => 'private',
        'anslet.authors.avatar_directory' => 'faces',
    ]);
    Schema::table('users', fn ($table) => $table->string('portrait')->nullable());
    $disk = Storage::fake('private');
    $png = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII=';
    $disk->put('faces/writer.png', base64_decode($png));
    $disk->put('other.png', base64_decode($png));
    $disk->put('faces/fake.png', 'invalid');
    $writer = User::query()->forceCreate([
        'name' => 'Writer', 'email' => 'writer@example.test', 'password' => 'unused', 'portrait' => 'faces/writer.png',
    ]);
    $render = fn () => Blade::render('<x-anslet::author :author="$id" />', ['id' => $writer->getKey()]);
    expect($render())->toContain('By Writer', 'data:image/png;base64,'.$png)->not->toContain('faces/writer.png');

    foreach (['other.png', 'faces/../other.png', 'faces/fake.png', 'faces/missing.png', null] as $path) {
        $writer->forceFill(['portrait' => $path])->save();
        expect($render())->toContain('By Writer')->not->toContain('<img');
    }
});
