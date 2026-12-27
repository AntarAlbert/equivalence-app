<?php

declare(strict_types=1);

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_ADMIN')]
final class ArreteController extends AbstractController
{
    #[Route('/arrete', name: 'app_arrete', methods: ['GET'])]
    public function index(): Response
    {
        return $this->redirectToRoute('admin_arrete_index');
    }
}
