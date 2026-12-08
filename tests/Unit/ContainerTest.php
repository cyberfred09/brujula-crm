<?php
declare(strict_types=1);

namespace App\Tests\Unit;

use App\Core\Container;
use App\Core\Support\ContainerException;
use App\Tests\TestCase;

final class ContainerTest extends TestCase
{
    public function testAutowiresNestedDependencies(): void
    {
        $c = new Container();
        $service = $c->get(FixtureService::class);
        $this->assertTrue($service->repo instanceof FixtureRepo);
        $this->assertSame('default', $service->label);
    }

    public function testGetIsSharedMakeIsFresh(): void
    {
        $c = new Container();
        $this->assertTrue($c->get(FixtureRepo::class) === $c->get(FixtureRepo::class));
        $this->assertFalse($c->make(FixtureRepo::class) === $c->make(FixtureRepo::class));
    }

    public function testFactoriesAndInterfaces(): void
    {
        $c = new Container();
        $c->set(FixtureContract::class, static fn (Container $c) => $c->get(FixtureRepo::class));
        $this->assertTrue($c->get(FixtureContract::class) instanceof FixtureRepo);
        $c->set('counter', static function (): object {
            static $n = 0;
            return (object) ['n' => ++$n];
        }, false);
        $this->assertSame(1, $c->get('counter')->n);
        $this->assertSame(2, $c->get('counter')->n);
    }

    public function testCircularDependencyDetected(): void
    {
        $c = new Container();
        $this->assertThrows(ContainerException::class, fn () => $c->get(FixtureCycleA::class),
            fn (ContainerException $e) => $this->assertTrue(str_contains($e->getMessage(), 'circular')));
    }

    public function testUnresolvableScalarFails(): void
    {
        $c = new Container();
        $this->assertThrows(ContainerException::class, fn () => $c->get(FixtureNeedsScalar::class));
        $this->assertThrows(ContainerException::class, fn () => $c->get('No\\Existe'));
    }
}

interface FixtureContract
{
}

final class FixtureRepo implements FixtureContract
{
}

final class FixtureService
{
    public function __construct(public FixtureRepo $repo, public string $label = 'default')
    {
    }
}

final class FixtureCycleA
{
    public function __construct(public FixtureCycleB $b)
    {
    }
}

final class FixtureCycleB
{
    public function __construct(public FixtureCycleA $a)
    {
    }
}

final class FixtureNeedsScalar
{
    public function __construct(public string $required)
    {
    }
}
