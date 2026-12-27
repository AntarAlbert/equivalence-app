<?php

declare(strict_types=1);

namespace App\Controller;

use App\Enum\SessionExpiryReason;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;

class SecurityController extends AbstractController
{
    #[Route('/login', name: 'app_login')]
    public function login(
        Request $request,
        AuthenticationUtils $authenticationUtils,
        AuthorizationCheckerInterface $auth
    ): Response {
        // Une session « se souvenir de moi » doit pouvoir se ré-authentifier (pages d'administration sensibles)
        if ($auth->isGranted('IS_AUTHENTICATED_FULLY')) {
            return $this->redirectToRoute('after_login');
        }

        $sessionExpiredReason = null;
        if ($request->query->get(SessionExpiryReason::QUERY_FLAG) === SessionExpiryReason::QUERY_FLAG_VALUE) {
            $sessionExpiredReason = SessionExpiryReason::tryFrom(
                (string) $request->query->get(SessionExpiryReason::QUERY_REASON, '')
            ) ?? SessionExpiryReason::Idle;
        }

        return $this->render('security/login.html.twig', [
            'last_username' => $authenticationUtils->getLastUsername(),
            'error' => $authenticationUtils->getLastAuthenticationError(),
            'sessionExpiredReason' => $sessionExpiredReason,
        ]);
    }

    #[Route('/logout', name: 'app_logout')]
    public function logout(): void
    {
        throw new \LogicException('This method can be blank - it will be intercepted by the logout key on your firewall.');
    }
}
