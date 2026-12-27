<?php

declare(strict_types=1);

namespace App\Tests\Config;

use App\Entity\User;
use App\Enum\UserRole;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Exception\SuspiciousOperationException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Authentication\Token\RememberMeToken;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;

final class SecurityConfigTest extends KernelTestCase
{
    public function testUnknownHostIsRejected(): void
    {
        self::bootKernel();

        self::assertSame('localhost', Request::create('http://localhost/forgot-password')->getHost());

        $this->expectException(SuspiciousOperationException::class);
        Request::create('http://attaquant.example/forgot-password')->getHost();
    }

    public function testSensitiveAdminPathsRequireRoleAndFullAuthentication(): void
    {
        self::assertFalse($this->isAllowed('/admin/users', $this->fullToken(UserRole::Candidat)));
        self::assertFalse($this->isAllowed('/admin/logs', $this->fullToken(UserRole::Candidat)));
        self::assertFalse($this->isAllowed('/admin/logs', $this->fullToken(UserRole::Admin)));
        self::assertTrue($this->isAllowed('/admin/users', $this->fullToken(UserRole::Admin)));
        self::assertTrue($this->isAllowed('/admin/logs', $this->fullToken(UserRole::SuperAdmin)));

        $remembered = new RememberMeToken($this->user(UserRole::SuperAdmin), 'main');
        self::assertFalse($this->isAllowed('/admin/users', $remembered));
        self::assertFalse($this->isAllowed('/admin/logs', $remembered));
    }

    private function isAllowed(string $path, TokenInterface $token): bool
    {
        $container = self::getContainer();
        [$attributes] = $container->get('security.access_map')->getPatterns(Request::create('http://localhost' . $path));
        self::assertNotEmpty($attributes);

        // Même évaluation que le pare-feu : plusieurs attributs autorisés pour access_control
        return $container->get('security.access.decision_manager')->decide($token, $attributes, null, true);
    }

    private function user(UserRole $role): User
    {
        return (new User())->setEmail('test@example.test')->setRoles([$role->value]);
    }

    private function fullToken(UserRole $role): UsernamePasswordToken
    {
        $user = $this->user($role);

        return new UsernamePasswordToken($user, 'main', $user->getRoles());
    }
}
