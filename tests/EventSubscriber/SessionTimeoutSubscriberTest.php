<?php

declare(strict_types=1);

namespace App\Tests\EventSubscriber;

use App\Enum\SessionExpiryReason;
use App\EventSubscriber\SessionTimeoutSubscriber;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\User\InMemoryUser;
use Symfony\Component\Security\Http\Authenticator\AuthenticatorInterface;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\SelfValidatingPassport;
use Symfony\Component\Security\Http\Event\LoginSuccessEvent;

final class SessionTimeoutSubscriberTest extends TestCase
{
    private const int IDLE = 1800;
    private const int MAX = 28800;

    public function testActiveSessionIsKeptAndLastActivityIsRefreshed(): void
    {
        [$subscriber, $event, $session] = $this->createContext('equivalence_index', now: time(), createdAgo: 60, lastAgo: 100);

        $subscriber->onKernelRequest($event);

        self::assertNull($event->getResponse());
        self::assertGreaterThanOrEqual(time() - 1, (int) $session->get(SessionTimeoutSubscriber::SESSION_LAST_ACTIVITY));
    }

    public function testIdleSessionRedirectsToLoginWithIdleReason(): void
    {
        [$subscriber, $event] = $this->createContext('equivalence_index', now: time(), createdAgo: 4000, lastAgo: self::IDLE + 5);

        $subscriber->onKernelRequest($event);

        $response = $event->getResponse();
        self::assertInstanceOf(RedirectResponse::class, $response);
        self::assertStringContainsString('session=expired', $response->getTargetUrl());
        self::assertStringContainsString('reason=idle', $response->getTargetUrl());
    }

    public function testMaxLifetimeTakesPrecedenceOverActivity(): void
    {
        [$subscriber, $event] = $this->createContext('equivalence_index', now: time(), createdAgo: self::MAX + 5, lastAgo: 10);

        $subscriber->onKernelRequest($event);

        $response = $event->getResponse();
        self::assertInstanceOf(RedirectResponse::class, $response);
        self::assertStringContainsString('reason=max', $response->getTargetUrl());
    }

    public function testAjaxRequestReceivesJson401WhenExpired(): void
    {
        [$subscriber, $event] = $this->createContext('session_status', now: time(), createdAgo: 4000, lastAgo: self::IDLE + 5, xhr: true);

        $subscriber->onKernelRequest($event);

        $response = $event->getResponse();
        self::assertInstanceOf(JsonResponse::class, $response);
        self::assertSame(401, $response->getStatusCode());
        self::assertTrue(json_decode((string) $response->getContent(), true)['expired']);
    }

    public function testPassiveStatusRouteDoesNotExtendActivity(): void
    {
        [$subscriber, $event, $session] = $this->createContext('session_status', now: time(), createdAgo: 500, lastAgo: 300);
        $before = (int) $session->get(SessionTimeoutSubscriber::SESSION_LAST_ACTIVITY);

        $subscriber->onKernelRequest($event);

        self::assertNull($event->getResponse());
        self::assertSame($before, (int) $session->get(SessionTimeoutSubscriber::SESSION_LAST_ACTIVITY));
    }

    public function testSameUserReturnsToTheRequestedPageAfterLogin(): void
    {
        self::assertSame('/test?page=2', $this->redirectAfterRelogin('user@example.com', '/test?page=2'));
    }

    public function testAnotherUserDoesNotInheritTheReturnPage(): void
    {
        self::assertSame('/after-login', $this->redirectAfterRelogin('autre@example.com', '/test'));
    }

    public function testBackgroundRequestReturnsToTheCallingPage(): void
    {
        self::assertSame(
            '/equivalence/7',
            $this->redirectAfterRelogin('user@example.com', '/session/status', 'http://localhost/equivalence/7')
        );
    }

    public function testForeignOrTechnicalRefererIsIgnored(): void
    {
        foreach (['https://exemple.test/piege', 'http://localhost.exemple.test/x', 'http://localhost/login'] as $referer) {
            self::assertSame('/after-login', $this->redirectAfterRelogin('user@example.com', '/session/status', $referer), $referer);
        }
    }

    /** Fait expirer la session sur $uri puis reconnecte $identifier par formulaire ; renvoie la destination. */
    private function redirectAfterRelogin(string $identifier, string $uri, ?string $referer = null): string
    {
        [$subscriber, $event] = $this->createContext('equivalence_index', now: time(), createdAgo: 4000, lastAgo: self::IDLE + 5, xhr: $referer !== null, uri: $uri);
        if ($referer !== null) {
            $event->getRequest()->headers->set('Referer', $referer);
        }
        $subscriber->onKernelRequest($event);

        $user = new InMemoryUser($identifier, 'secret', ['ROLE_CANDIDAT']);
        $login = new LoginSuccessEvent(
            $this->createStub(AuthenticatorInterface::class),
            new SelfValidatingPassport(new UserBadge($identifier, static fn(): InMemoryUser => $user)),
            new UsernamePasswordToken($user, 'main', $user->getRoles()),
            $event->getRequest(),
            new RedirectResponse('/after-login'),
            'main'
        );
        $subscriber->onLoginSuccess($login);

        $response = $login->getResponse();
        self::assertInstanceOf(RedirectResponse::class, $response);

        return $response->getTargetUrl();
    }

    public function testWarningThresholdNeverExceedsHalfTheIdleTimeout(): void
    {
        [$subscriber] = $this->createContext('equivalence_index', now: time(), createdAgo: 60, lastAgo: 10);

        self::assertSame(120, $subscriber->warningThreshold(120));
        self::assertSame(intdiv(self::IDLE, 2), $subscriber->warningThreshold(self::IDLE * 2));
    }

    public function testDescribeReportsEarliestExpiry(): void
    {
        [$subscriber, , $session] = $this->createContext('equivalence_index', now: time(), createdAgo: self::MAX - 60, lastAgo: 10);

        $state = $subscriber->describe($session);

        self::assertSame(SessionExpiryReason::MaxLifetime, $state['reason']);
        self::assertLessThanOrEqual(60, $state['remainingSeconds']);
    }

    /**
     * @return array{0: SessionTimeoutSubscriber, 1: RequestEvent, 2: Session}
     */
    private function createContext(string $route, int $now, int $createdAgo, int $lastAgo, bool $xhr = false, string $uri = '/test'): array
    {
        $session = new Session(new MockArraySessionStorage());
        $session->set(SessionTimeoutSubscriber::SESSION_CREATED_AT, $now - $createdAgo);
        $session->set(SessionTimeoutSubscriber::SESSION_LAST_ACTIVITY, $now - $lastAgo);

        $request = Request::create($uri);
        $request->setSession($session);
        $request->attributes->set('_route', $route);
        if ($xhr) {
            $request->headers->set('X-Requested-With', 'XMLHttpRequest');
        }

        $user = new InMemoryUser('user@example.com', 'secret', ['ROLE_CANDIDAT']);
        $tokenStorage = new TokenStorage();
        $tokenStorage->setToken(new UsernamePasswordToken($user, 'main', $user->getRoles()));

        $security = $this->createStub(Security::class);
        $security->method('logout')->willReturn(new RedirectResponse('/login'));

        $urlGenerator = $this->createStub(UrlGeneratorInterface::class);
        $urlGenerator->method('generate')->willReturnCallback(
            static fn(string $name, array $params = []): string => '/login?' . http_build_query($params)
        );

        $subscriber = new SessionTimeoutSubscriber($tokenStorage, $security, $urlGenerator, self::IDLE, self::MAX);
        $event = new RequestEvent($this->createStub(HttpKernelInterface::class), $request, HttpKernelInterface::MAIN_REQUEST);

        return [$subscriber, $event, $session];
    }
}
