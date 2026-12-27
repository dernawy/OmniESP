<?php

declare(strict_types=1);

namespace App\Tests\Modules\User\Unit\Domain\Entity;

use App\Modules\User\Domain\Entity\User;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionProperty;

final class UserRoleAssignmentTest extends TestCase
{
    private function createUserWithoutConstructor(): User
    {
        $reflection = new ReflectionClass(User::class);

        /** @var User $user */
        $user = $reflection->newInstanceWithoutConstructor();

        $rolesProperty = new ReflectionProperty(User::class, 'roles');
        $rolesProperty->setValue($user, []);

        return $user;
    }

    public function testItAssignsValidNonPrivilegedRoles(): void
    {
        $user = $this->createUserWithoutConstructor();

        $result = $user->setRoles([
            'ROLE_DEVICE_MANAGER',
            'ROLE_PROJECT_MANAGER',
        ]);

        self::assertSame($user, $result);

        self::assertSame(
            [
                'ROLE_DEVICE_MANAGER',
                'ROLE_PROJECT_MANAGER',
                'ROLE_USER',
            ],
            $user->getRoles()
        );
    }

    public function testItRemovesTheDefaultUserRoleFromStoredRoles(): void
    {
        $user = $this->createUserWithoutConstructor();

        $user->setRoles([
            'ROLE_USER',
            'ROLE_DEVICE_MANAGER',
        ]);

        self::assertSame(
            [
                'ROLE_DEVICE_MANAGER',
                'ROLE_USER',
            ],
            $user->getRoles()
        );
    }

    public function testItRemovesDuplicateRoles(): void
    {
        $user = $this->createUserWithoutConstructor();

        $user->setRoles([
            'ROLE_DEVICE_MANAGER',
            'ROLE_DEVICE_MANAGER',
        ]);

        self::assertSame(
            ['ROLE_DEVICE_MANAGER', 'ROLE_USER'],
            $user->getRoles()
        );
    }

    public function testItRejectsOrdinaryAdministratorRoleAssignment(): void
    {
        $user = $this->createUserWithoutConstructor();

        $this->expectException(InvalidArgumentException::class);

        $user->setRoles(['ROLE_ADMIN']);
    }

    public function testItRejectsSuperAdministratorRoleAssignment(): void
    {
        $user = $this->createUserWithoutConstructor();

        $this->expectException(InvalidArgumentException::class);

        $user->setRoles(['ROLE_SUPER_ADMIN']);
    }

    public function testItRejectsInvalidRoleNames(): void
    {
        $user = $this->createUserWithoutConstructor();

        $this->expectException(InvalidArgumentException::class);

        $user->setRoles(['ADMIN']);
    }

    public function testItRejectsEmptyRoleNames(): void
    {
        $user = $this->createUserWithoutConstructor();

        $this->expectException(InvalidArgumentException::class);

        $user->setRoles(['']);
    }

    public function testItRejectsNonStringRoles(): void
    {
        $user = $this->createUserWithoutConstructor();

        $this->expectException(InvalidArgumentException::class);

        $user->setRoles([123]);
    }
}
