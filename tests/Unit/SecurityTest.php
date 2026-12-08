<?php
declare(strict_types=1);

namespace App\Tests\Unit;

use App\Core\Security\Auth;
use App\Core\Security\Crypto;
use App\Core\Security\CryptoException;
use App\Core\Security\Csrf;
use App\Core\Security\Escaper;
use App\Core\Security\Session;
use App\Tests\TestCase;

final class SecurityTest extends TestCase
{
    public function testCryptoRoundTrip(): void
    {
        if (!extension_loaded('sodium')) {
            return; // sin sodium no hay cifrado (no lo usa el CRM v1); en CI se ejecuta
        }
        $crypto = Crypto::fromBase64(Crypto::generateKey());
        $secret = 'sk-ant-api03-ñandú-🔑';
        $payload = $crypto->encrypt($secret);
        $this->assertTrue(str_starts_with($payload, 'kx1:'));
        $this->assertStringNotContains('sk-ant', $payload);
        $this->assertSame($secret, $crypto->decrypt($payload));
        $this->assertFalse($payload === $crypto->encrypt($secret), 'cada cifrado usa un nonce distinto');
    }

    public function testCryptoDetectsTamperingAndWrongKey(): void
    {
        if (!extension_loaded('sodium')) {
            return; // sin sodium no hay cifrado (no lo usa el CRM v1); en CI se ejecuta
        }
        $crypto = Crypto::fromBase64(Crypto::generateKey());
        $payload = $crypto->encrypt('dato');
        $raw = base64_decode(substr($payload, 4));
        $raw[strlen($raw) - 1] = chr(ord($raw[strlen($raw) - 1]) ^ 1);
        $tampered = 'kx1:' . base64_encode($raw);
        $this->assertThrows(CryptoException::class, fn () => $crypto->decrypt($tampered));

        $other = Crypto::fromBase64(Crypto::generateKey());
        $this->assertThrows(CryptoException::class, fn () => $other->decrypt($payload));
        $this->assertThrows(CryptoException::class, fn () => $crypto->decrypt('basura'));
    }

    public function testCryptoRejectsWeakKeys(): void
    {
        $this->assertThrows(CryptoException::class, fn () => new Crypto('corta'));
        $this->assertThrows(CryptoException::class, fn () => Crypto::fromBase64('%%%no-base64%%%'));
    }

    public function testCsrfTokenLifecycle(): void
    {
        $csrf = new Csrf(new Session(false));
        $token = $csrf->token();
        $this->assertSame(64, strlen($token));
        $this->assertSame($token, $csrf->token(), 'estable dentro de la sesión');
        $this->assertTrue($csrf->validate($token));
        $this->assertFalse($csrf->validate('x' . substr($token, 1)));
        $this->assertFalse($csrf->validate(null));
        $this->assertFalse($csrf->validate(''));
        $this->assertFalse($csrf->validate(['array']));
        $rotated = $csrf->rotate();
        $this->assertFalse($csrf->validate($token), 'el token anterior queda invalidado');
        $this->assertTrue($csrf->validate($rotated));
    }

    public function testCsrfWithoutSessionTokenAlwaysFails(): void
    {
        $csrf = new Csrf(new Session(false));
        $this->assertFalse($csrf->validate(str_repeat('a', 64)));
    }

    public function testAuthLoginRotatesCsrf(): void
    {
        $session = new Session(false);
        $csrf = new Csrf($session);
        $auth = new Auth($session, $csrf);
        $before = $csrf->token();
        $this->assertFalse($auth->check());
        $auth->login(5);
        $this->assertSame(5, $auth->id());
        $this->assertFalse($csrf->validate($before));
        $auth->logout();
        $this->assertSame(null, $auth->id());
    }

    public function testPasswordHashingUsesArgon2id(): void
    {
        $hash = Auth::hashPassword('Correcta#2026');
        $this->assertTrue(str_starts_with($hash, '$argon2id$'));
        $this->assertTrue(Auth::verifyPassword('Correcta#2026', $hash));
        $this->assertFalse(Auth::verifyPassword('incorrecta', $hash));
    }

    public function testEscaperHtmlAndAttr(): void
    {
        $this->assertSame('&lt;script&gt;alert(&quot;x&quot;)&lt;/script&gt;', Escaper::html('<script>alert("x")</script>'));
        $this->assertSame('&apos; onmouseover=&apos;x', Escaper::attr("' onmouseover='x"));
    }

    public function testEscaperJsCannotBreakOutOfScript(): void
    {
        $out = Escaper::js('</script><script>alert(1)</script>');
        $this->assertStringNotContains('</script>', $out);
        $this->assertStringNotContains('<', $out);
        $this->assertSame('"' . chr(92) . 'u0027"', Escaper::js("'"));
    }

    public function testEscaperCss(): void
    {
        $this->assertSame('red\3b \20 background\3a url\28 x\29 ', Escaper::css('red; background:url(x)'));
    }

    public function testSafeUrlBlocksDangerousSchemes(): void
    {
        foreach (['javascript:alert(1)', 'JaVaScRiPt:alert(1)', ' javascript:alert(1)', "java\tscript:alert(1)",
                  "java\nscript:x", 'data:text/html;base64,PHNjcmlwdD4=', 'vbscript:msgbox'] as $evil) {
            $this->assertSame('#', Escaper::safeUrl($evil), "debe bloquear: {$evil}");
        }
        foreach (['https://example.com/a?b=1', 'http://x.y', '/contacto', 'pagina#ancla', 'mailto:a@b.c', 'tel:+34600000000', '?q=1'] as $ok) {
            $this->assertSame($ok, Escaper::safeUrl($ok));
        }
    }
}
