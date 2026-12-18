<?php

declare(strict_types=1);

namespace Yoked\Tests;

use Yoked\Auth\Auth;
use Yoked\Tests\Support\TestCase;
use Yoked\Tests\Support\TestClient;

final class SessionTest extends TestCase
{
    public function testSignedOutStateCarriesATokenAndNoUser(): void
    {
        $r = $this->browser()->get('session');

        self::assertSame(200, $r->status);
        $data = $r->data();
        self::assertIsArray($data);
        self::assertNull($data['user']);
        self::assertIsString($data['csrf']);
        self::assertSame(64, strlen($data['csrf']));
    }

    public function testSignInReturnsTheUserWithoutTheirPasswordHash(): void
    {
        $this->makeUser();
        $b = $this->browser();

        $r = $b->signIn('Sam@Example.com ', 'correct horse battery');

        self::assertSame(200, $r->status, $r->body);
        $data = $r->data();
        self::assertIsArray($data);
        self::assertIsArray($data['user']);
        self::assertSame('sam@example.com', $data['user']['email']);
        self::assertSame('Sam', $data['user']['display_name']);
        self::assertArrayNotHasKey('password_hash', $data['user']);
        self::assertStringNotContainsString('$2y$', $r->body);

        // The session sticks for the next request.
        $me = $b->get('session')->data();
        self::assertIsArray($me);
        self::assertIsArray($me['user']);
        self::assertSame('sam@example.com', $me['user']['email']);
    }

    public function testSignInIssuesANewSessionIdAndANewToken(): void
    {
        $this->makeUser();
        $b = $this->browser();
        $b->get('session');
        $tokenBefore = $b->csrf;
        $generationBefore = $b->session->generation();

        $b->post('session', ['email' => 'sam@example.com', 'password' => 'correct horse battery']);

        self::assertGreaterThan($generationBefore, $b->session->generation());
        self::assertNotSame($tokenBefore, $b->csrf);
    }

    public function testWrongPasswordAndUnknownEmailGetTheSameAnswer(): void
    {
        $this->makeUser();

        $wrong = $this->browser()->signIn('sam@example.com', 'not the password');
        $unknown = $this->browser()->signIn('nobody@example.com', 'not the password');

        self::assertSame(401, $wrong->status);
        self::assertSame(401, $unknown->status);
        self::assertSame($wrong->body, $unknown->body);
    }

    public function testWritesWithoutTheCsrfTokenAreRefused(): void
    {
        $this->makeUser();
        $b = $this->browser();

        // No GET first, so no token: a cross-site form post looks like this.
        $r = $b->post('session', ['email' => 'sam@example.com', 'password' => 'correct horse battery']);

        self::assertSame(403, $r->status);
        $data = $r->data();
        self::assertIsArray($data);
        self::assertTrue($data['csrf_failed']);
        self::assertNull($b->get('session')->data()['user'] ?? null);
    }

    public function testAWrongCsrfTokenIsRefused(): void
    {
        $this->makeUser();
        $b = $this->browser();
        $b->get('session');

        $r = $b->send('POST', 'session', ['email' => 'sam@example.com', 'password' => 'correct horse battery'], [], [
            'x-csrf-token' => str_repeat('a', 64),
        ]);

        self::assertSame(403, $r->status);
    }

    public function testSignOutEndsTheSession(): void
    {
        $this->makeUser();
        $b = $this->browser();
        $b->signIn('sam@example.com', 'correct horse battery');

        $r = $b->delete('session');

        self::assertSame(200, $r->status);
        $this->assertSignedOut($b);
    }

    public function testRememberMeSurvivesClosingTheBrowser(): void
    {
        $this->makeUser();
        $b = $this->browser();
        $b->signIn('sam@example.com', 'correct horse battery', remember: true);
        self::assertArrayHasKey(Auth::REMEMBER_COOKIE, $b->cookies);

        $b->reopen();
        $this->clock->advance('+30 days');
        $data = $b->get('session')->data();

        self::assertIsArray($data);
        self::assertIsArray($data['user']);
        self::assertSame('sam@example.com', $data['user']['email']);
    }

    public function testWithoutRememberMeClosingTheBrowserSignsYouOut(): void
    {
        $this->makeUser();
        $b = $this->browser();
        $b->signIn('sam@example.com', 'correct horse battery');
        self::assertArrayNotHasKey(Auth::REMEMBER_COOKIE, $b->cookies);

        $b->reopen();

        $this->assertSignedOut($b);
    }

    public function testAnExpiredRememberTokenIsRefusedAndDeleted(): void
    {
        $this->makeUser();
        $b = $this->browser();
        $b->signIn('sam@example.com', 'correct horse battery', remember: true);

        $b->reopen();
        $this->clock->advance('+61 days');
        $data = $b->get('session')->data();

        self::assertIsArray($data);
        self::assertNull($data['user']);
        self::assertArrayNotHasKey(Auth::REMEMBER_COOKIE, $b->cookies);
        self::assertSame(0, (int) $this->db->value('SELECT COUNT(*) FROM auth_tokens'));
    }

    public function testATamperedRememberTokenIsRefusedAndDeleted(): void
    {
        $this->makeUser();
        $b = $this->browser();
        $b->signIn('sam@example.com', 'correct horse battery', remember: true);
        [$selector] = explode(':', $b->cookies[Auth::REMEMBER_COOKIE]);

        $b->reopen();
        $b->cookies[Auth::REMEMBER_COOKIE] = $selector . ':' . str_repeat('0', 64);
        $data = $b->get('session')->data();

        self::assertIsArray($data);
        self::assertNull($data['user']);
        self::assertSame(0, (int) $this->db->value('SELECT COUNT(*) FROM auth_tokens'));
    }

    public function testSigningOutForgetsTheRememberedDevice(): void
    {
        $this->makeUser();
        $b = $this->browser();
        $b->signIn('sam@example.com', 'correct horse battery', remember: true);

        $b->delete('session');

        self::assertArrayNotHasKey(Auth::REMEMBER_COOKIE, $b->cookies);
        self::assertSame(0, (int) $this->db->value('SELECT COUNT(*) FROM auth_tokens'));
    }

    public function testADisabledAccountCannotSignInAndIsSignedOut(): void
    {
        $id = $this->makeUser();
        $b = $this->browser();
        $b->signIn('sam@example.com', 'correct horse battery');

        $this->db->run("UPDATE users SET status = 'disabled' WHERE id = ?", [$id]);

        $this->assertSignedOut($b);
        self::assertSame(401, $this->browser()->signIn('sam@example.com', 'correct horse battery')->status);
    }

    public function testRepeatedFailuresOnOneAccountAreThrottled(): void
    {
        $this->makeUser();
        for ($i = 0; $i < 8; $i++) {
            self::assertSame(401, $this->browser()->signIn('sam@example.com', 'wrong password!')->status);
        }

        // The right password is refused too, until the window passes.
        $blocked = $this->browser()->signIn('sam@example.com', 'correct horse battery');
        self::assertSame(429, $blocked->status);

        $this->clock->advance('+16 minutes');
        self::assertSame(200, $this->browser()->signIn('sam@example.com', 'correct horse battery')->status);
    }

    public function testASuccessfulSignInResetsTheAccountCounter(): void
    {
        $this->makeUser();
        for ($i = 0; $i < 7; $i++) {
            $this->browser()->signIn('sam@example.com', 'wrong password!');
        }
        self::assertSame(200, $this->browser()->signIn('sam@example.com', 'correct horse battery')->status);

        for ($i = 0; $i < 7; $i++) {
            self::assertSame(401, $this->browser()->signIn('sam@example.com', 'wrong password!')->status);
        }
    }

    public function testMissingFieldsGetAPlainMessage(): void
    {
        $r = $this->browser()->signIn('', '');

        self::assertSame(400, $r->status);
        self::assertSame('Enter your email and password.', $r->data()['error'] ?? null);
    }

    private function assertSignedOut(TestClient $b): void
    {
        $data = $b->get('session')->data();
        self::assertIsArray($data);
        self::assertArrayHasKey('user', $data);
        self::assertNull($data['user']);
    }
}
