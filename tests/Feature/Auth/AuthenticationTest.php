<?php

use App\Models\User;
use Illuminate\Cookie\CookieValuePrefix;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\RateLimiter;
use Laravel\Fortify\Features;
use Spatie\Permission\Models\Permission;
use Symfony\Component\HttpFoundation\Cookie;

test('login screen can be rendered', function () {
    $response = $this->get(route('login'));

    $response->assertOk();
});

test('users can authenticate using the login screen', function () {
    $user = User::factory()->create();

    $response = $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
    ]);

    $this->assertAuthenticated();
    $response->assertRedirect(route('dashboard', absolute: false));
});

test('users with two factor enabled are redirected to two factor challenge', function () {
    $this->skipUnlessFortifyHas(Features::twoFactorAuthentication());

    Features::twoFactorAuthentication([
        'confirm' => true,
        'confirmPassword' => true,
    ]);

    $user = User::factory()->withTwoFactor()->create();

    $response = $this->post(route('login'), [
        'email' => $user->email,
        'password' => 'password',
    ]);

    $response->assertRedirect(route('two-factor.login'));
    $response->assertSessionHas('login.id', $user->id);
    $this->assertGuest();
});

test('users can not authenticate with invalid password', function () {
    $user = User::factory()->create();

    $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'wrong-password',
    ]);

    $this->assertGuest();
});

test('users can logout', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->post(route('logout'));

    $response->assertRedirect(route('home'));

    $this->assertGuest();
});

test('users are rate limited', function () {
    $user = User::factory()->create();

    RateLimiter::increment(md5('login'.implode('|', [$user->email, '127.0.0.1'])), amount: 5);

    $response = $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'wrong-password',
    ]);

    $response->assertTooManyRequests();
});

test('staff login with remember me sets persistent recaller cookie and restores session after expiry', function () {
    Permission::findOrCreate('access admin panel', 'web');

    $user = User::factory()->create([
        'remember_token' => null,
    ]);
    $user->givePermissionTo('access admin panel');

    $recallerName = Auth::guard('web')->getRecallerName();

    $response = $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
        'remember' => '1',
    ]);

    $this->assertAuthenticatedAs($user, 'web');
    $response->assertRedirect(route('dashboard', absolute: false));
    $response->assertCookie($recallerName);

    $user->refresh();
    expect($user->remember_token)->not->toBeNull();

    $recallerCookie = collect($response->headers->getCookies())
        ->first(fn (Cookie $cookie): bool => $cookie->getName() === $recallerName);

    expect($recallerCookie)->not->toBeNull()
        ->and($recallerCookie->getExpiresTime())->toBeGreaterThan(now()->addDays(300)->getTimestamp());

    $plainRecaller = CookieValuePrefix::remove(Crypt::decryptString((string) $recallerCookie->getValue()));

    // Simulate expired session / new browser visit carrying only the remember cookie
    Auth::forgetGuards();
    $this->flushSession();

    $this->withCookie($recallerName, $plainRecaller)
        ->get(route('dashboard'))
        ->assertOk();

    $this->assertAuthenticatedAs($user, 'web');
    expect(Auth::guard('web')->viaRemember())->toBeTrue();

    // Visiting /login while remembered redirects directly to staff dashboard
    Auth::forgetGuards();
    $this->flushSession();

    $this->withCookie($recallerName, $plainRecaller)
        ->get(route('login'))
        ->assertRedirect(route('dashboard'));
});

test('staff login always issues a persistent recaller cookie even without remember field and clears it on logout', function () {
    Permission::findOrCreate('access admin panel', 'web');

    $user = User::factory()->create([
        'remember_token' => null,
    ]);
    $user->givePermissionTo('access admin panel');

    $recallerName = Auth::guard('web')->getRecallerName();

    $response = $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
    ]);

    $this->assertAuthenticatedAs($user, 'web');
    $response->assertCookie($recallerName);

    $recallerCookie = collect($response->headers->getCookies())
        ->first(fn (Cookie $cookie): bool => $cookie->getName() === $recallerName);

    expect($recallerCookie)->not->toBeNull()
        ->and($recallerCookie->getExpiresTime())->toBeGreaterThan(now()->addDays(300)->getTimestamp());

    $plainRecaller = CookieValuePrefix::remove(Crypt::decryptString((string) $recallerCookie->getValue()));

    // Simulate expired session -> user stays authenticated via persistent recaller cookie
    Auth::forgetGuards();
    $this->flushSession();

    $this->withCookie($recallerName, $plainRecaller)
        ->get(route('dashboard'))
        ->assertOk();

    $this->assertAuthenticatedAs($user, 'web');
    expect(Auth::guard('web')->viaRemember())->toBeTrue();

    // Explicit logout rotates remember_token, expires the cookie, and invalidates the old recaller cookie
    $user->refresh();
    $oldToken = $user->remember_token;

    $logoutResponse = $this->post(route('logout'));
    $logoutResponse->assertRedirect(route('home'));
    $logoutResponse->assertCookieExpired($recallerName);

    $this->assertGuest('web');
    expect($user->fresh()->remember_token)->not->toBe($oldToken);

    Auth::forgetGuards();
    $this->flushSession();

    $this->withCookie($recallerName, $plainRecaller)
        ->get(route('dashboard'))
        ->assertRedirect(route('login'));
});
