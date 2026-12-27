<?php

declare(strict_types=1);

namespace App\Controller;

use App\EventSubscriber\SessionTimeoutSubscriber;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/session')]
#[IsGranted('IS_AUTHENTICATED_REMEMBERED')]
final class SessionController extends AbstractController
{
    public const string CSRF_TOKEN_ID = 'session_keepalive';

    public function __construct(
        private readonly SessionTimeoutSubscriber $sessionTimeout,
        #[Autowire('%app.session_warning_seconds%')]
        private readonly int $warningSeconds,
        #[Autowire('%app.session_poll_seconds%')]
        private readonly int $pollSeconds,
    ) {
    }

    /** Lecture seule : ne prolonge pas l'activité (voir SessionTimeoutSubscriber::PASSIVE_ROUTES). */
    #[Route('/status', name: 'session_status', methods: ['GET'])]
    public function status(Request $request): JsonResponse
    {
        return $this->buildStatusResponse($request);
    }

    /** Prolonge l'inactivité (la requête elle-même met à jour la dernière activité). */
    #[Route('/keepalive', name: 'session_keepalive', methods: ['POST'])]
    public function keepAlive(Request $request): JsonResponse
    {
        $token = (string) ($request->headers->get('X-CSRF-Token') ?: $request->request->get('_token', ''));
        if (!$this->isCsrfTokenValid(self::CSRF_TOKEN_ID, $token)) {
            return $this->json(['error' => 'Jeton de sécurité CSRF invalide.'], Response::HTTP_FORBIDDEN);
        }

        return $this->buildStatusResponse($request);
    }

    private function buildStatusResponse(Request $request): JsonResponse
    {
        $state = $this->sessionTimeout->describe($request->getSession());
        $reason = $state['reason'];

        $response = $this->json([
            'remainingSeconds' => $state['remainingSeconds'],
            'reason' => $reason->value,
            'canExtend' => $reason->canBeExtended(),
            'warningSeconds' => $this->warningSeconds,
            'pollSeconds' => $this->pollSeconds,
            'loginUrl' => $this->sessionTimeout->loginUrlFor($reason),
        ]);
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }
}
