<?php
declare(strict_types=1);

namespace App\Tests\Unit;

use App\Core\Security\RateLimiter;
use App\Tests\TestCase;

final class RateLimiterTest extends TestCase
{
    private function limiter(): RateLimiter
    {
        return new RateLimiter(sys_get_temp_dir() . '/miapp-rl-' . bin2hex(random_bytes(4)));
    }

    public function testCountsWithinWindowAndBlocks(): void
    {
        $rl = $this->limiter();
        $this->assertSame(0, $rl->attempts('k'));
        for ($i = 1; $i <= 5; $i++) {
            $this->assertSame($i, $rl->hit('k', 60));
        }
        $this->assertTrue($rl->tooManyAttempts('k', 5));
        $this->assertFalse($rl->tooManyAttempts('otra', 5), 'las claves son independientes');
        $this->assertTrue($rl->availableIn('k') > 0 && $rl->availableIn('k') <= 60);
    }

    public function testClearResets(): void
    {
        $rl = $this->limiter();
        $rl->hit('k', 60);
        $rl->clear('k');
        $this->assertSame(0, $rl->attempts('k'));
    }

    public function testWindowExpires(): void
    {
        $rl = $this->limiter();
        $rl->hit('k', 1);
        sleep(2);
        $this->assertSame(0, $rl->attempts('k'));
        $this->assertSame(1, $rl->hit('k', 60), 'la ventana se reinicia');
    }

    public function testKeysAreHashedOnDisk(): void
    {
        $dir = sys_get_temp_dir() . '/miapp-rl-' . bin2hex(random_bytes(4));
        (new RateLimiter($dir))->hit('login:account:alguien@example.com', 60);
        foreach (glob($dir . '/*') ?: [] as $file) {
            $this->assertStringNotContains('example', basename($file) . file_get_contents($file));
        }
    }
}
