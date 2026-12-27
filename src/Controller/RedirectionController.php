<?php

declare(strict_types=1);

namespace App\Controller;

use App\Enum\UserRole;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/after-login', name: 'after_login')]
#[IsGranted('IS_AUTHENTICATED_REMEMBERED')]
class RedirectionController extends AbstractController
{
    public function __invoke(): Response
    {
        if (!$this->getUser()) {
            return $this->redirectToRoute('app_login');
        }

        if ($this->isGranted(UserRole::Admin->value)) {
            return $this->redirectToRoute('admin_dashboard');
        }
        if ($this->isGranted(UserRole::Commission->value) || $this->isGranted(UserRole::Agent->value)) {
            return $this->redirectToRoute('commission_dashboard');
        }
        if ($this->isGranted(UserRole::Etablissement->value)) {
            return $this->redirectToRoute('etablissement_diplome_index');
        }

        return $this->redirectToRoute('equivalence_index');
    }
}
