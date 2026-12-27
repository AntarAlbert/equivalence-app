<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use App\Enum\SessionExpiryReason;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\SessionInterface;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Http\Event\LoginSuccessEvent;

/**
 * Expire la session d'un utilisateur connecté après une période d'inactivité
 * ou lorsque sa durée maximale absolue est atteinte, puis le renvoie vers la page de connexion.
 */
final class SessionTimeoutSubscriber implements EventSubscriberInterface
{
    public const string SESSION_CREATED_AT = '_app_session_created_at';
    public const string SESSION_LAST_ACTIVITY = '_app_session_last_activity';

    /** Routes consultées sans prolonger l'activité (suivi du compte à rebours). */
    private const array PASSIVE_ROUTES = ['session_status'];

    public function __construct(
        private readonly TokenStorageInterface $tokenStorage,
        private readonly Security $security,
        private readonly UrlGeneratorInterface $urlGenerator,
        #[Autowire('%app.session_idle_timeout%')]
        private readonly int $idleTimeout,
        #[Autowire('%app.session_max_lifetime%')]
        private readonly int $maxLifetime,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            // Après le pare-feu (priorité 8) afin que le jeton d'authentification soit disponible
            KernelEvents::REQUEST => ['onKernelRequest', 7],
            LoginSuccessEvent::class => 'onLoginSuccess',
        ];
    }

    public function onLoginSuccess(LoginSuccessEvent $event): void
    {
        $request = $event->getRequest();
        if (!$request->hasSession()) {
            return;
        }

        $now = time();
        $session = $request->getSession();
        $session->set(self::SESSION_CREATED_AT, $now);
        $session->set(self::SESSION_LAST_ACTIVITY, $now);
    }

    public function onKernelRequest(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();
        $route = (string) $request->attributes->get('_route', '');
        if ($route === '' || str_starts_with($route, '_') || !$request->hasSession()) {
            return;
        }

        $token = $this->tokenStorage->getToken();
        if ($token === null || !$token->getUser() instanceof UserInterface) {
            return;
        }

        $session = $request->getSession();
        $now = time();

        if ((int) $session->get(self::SESSION_CREATED_AT, 0) === 0 || (int) $session->get(self::SESSION_LAST_ACTIVITY, 0) === 0) {
            $session->set(self::SESSION_CREATED_AT, $now);
            $session->set(self::SESSION_LAST_ACTIVITY, $now);

            return;
        }

        $reason = $this->detectExpiry($session, $now);
        if ($reason !== null) {
            $event->setResponse($this->expire($request, $reason));

            return;
        }

        if (!in_array($route, self::PASSIVE_ROUTES, true)) {
            $session->set(self::SESSION_LAST_ACTIVITY, $now);
        }
    }

    public function detectExpiry(SessionInterface $session, int $now): ?SessionExpiryReason
    {
        $created = (int) $session->get(self::SESSION_CREATED_AT, $now);
        $last = (int) $session->get(self::SESSION_LAST_ACTIVITY, $now);

        if ($now - $created > $this->maxLifetime) {
            return SessionExpiryReason::MaxLifetime;
        }

        if ($now - $last > $this->idleTimeout) {
            return SessionExpiryReason::Idle;
        }

        return null;
    }

    /**
     * @return array{remainingSeconds: int, reason: SessionExpiryReason}
     */
    public function describe(SessionInterface $session, ?int $now = null): array
    {
        $now ??= time();
        $created = (int) $session->get(self::SESSION_CREATED_AT, $now);
        $last = (int) $session->get(self::SESSION_LAST_ACTIVITY, $now);

        $idleRemaining = max(0, $this->idleTimeout - ($now - $last));
        $maxRemaining = max(0, $this->maxLifetime - ($now - $created));

        return $idleRemaining <= $maxRemaining
            ? ['remainingSeconds' => $idleRemaining, 'reason' => SessionExpiryReason::Idle]
            : ['remainingSeconds' => $maxRemaining, 'reason' => SessionExpiryReason::MaxLifetime];
    }

    public function loginUrlFor(SessionExpiryReason $reason): string
    {
        return $this->urlGenerator->generate('app_login', [
            SessionExpiryReason::QUERY_FLAG => SessionExpiryReason::QUERY_FLAG_VALUE,
            SessionExpiryReason::QUERY_REASON => $reason->value,
        ]);
    }

    private function expire(Request $request, SessionExpiryReason $reason): Response
    {
        $logoutResponse = null;
        try {
            // Déclenche LogoutEvent : invalidation de session et suppression du cookie remember_me
            $logoutResponse = $this->security->logout(false);
        } catch (\Throwable) {
            $this->tokenStorage->setToken(null);
            $request->getSession()->invalidate();
        }

        $loginUrl = $this->loginUrlFor($reason);
        $response = ($request->isXmlHttpRequest() || str_contains((string) $request->headers->get('Accept', ''), 'application/json'))
            ? new JsonResponse(['expired' => true, 'reason' => $reason->value, 'loginUrl' => $loginUrl], Response::HTTP_UNAUTHORIZED)
            : new RedirectResponse($loginUrl);

        if ($logoutResponse instanceof Response) {
            foreach ($logoutResponse->headers->getCookies() as $cookie) {
                $response->headers->setCookie($cookie);
            }
        }

        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }
}
