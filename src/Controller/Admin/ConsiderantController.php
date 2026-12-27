<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Considerant;
use App\Form\ConsiderantType;
use App\Repository\ConsiderantRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/admin/considerants')]
#[IsGranted('ROLE_ADMIN')]
final class ConsiderantController extends AbstractController
{
    #[Route('/', name: 'admin_considerant_index', methods: ['GET'])]
    public function index(ConsiderantRepository $repository): Response
    {
        return $this->render('admin/considerant/index.html.twig', [
            'considerants' => $repository->findAllOrdered(),
        ]);
    }

    #[Route('/new', name: 'admin_considerant_new', methods: ['GET', 'POST'])]
    public function new(Request $request, EntityManagerInterface $em, LoggerInterface $logger): Response
    {
        $considerant = new Considerant();
        $form = $this->createForm(ConsiderantType::class, $considerant);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $em->persist($considerant);
            $em->flush();

            $logger->info('Considérant créé', [
                'id' => $considerant->getId(),
                'user' => $this->getUser()?->getUserIdentifier(),
            ]);
            $this->addFlash('success', 'Considérant juridique ajouté au référentiel.');

            return $this->redirectToRoute('admin_considerant_index');
        }

        return $this->render('admin/considerant/form.html.twig', [
            'form' => $form->createView(),
            'considerant' => $considerant,
            'isEdit' => false,
        ]);
    }

    #[Route('/{id}/edit', name: 'admin_considerant_edit', methods: ['GET', 'POST'], requirements: ['id' => '\d+'])]
    public function edit(
        Considerant $considerant,
        Request $request,
        EntityManagerInterface $em,
        LoggerInterface $logger
    ): Response {
        $form = $this->createForm(ConsiderantType::class, $considerant);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $em->flush();

            $logger->info('Considérant modifié', [
                'id' => $considerant->getId(),
                'user' => $this->getUser()?->getUserIdentifier(),
            ]);
            $this->addFlash('success', 'Considérant juridique mis à jour.');

            return $this->redirectToRoute('admin_considerant_index');
        }

        return $this->render('admin/considerant/form.html.twig', [
            'form' => $form->createView(),
            'considerant' => $considerant,
            'isEdit' => true,
        ]);
    }

    #[Route('/{id}/delete', name: 'admin_considerant_delete', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function delete(
        Considerant $considerant,
        Request $request,
        EntityManagerInterface $em,
        LoggerInterface $logger
    ): Response {
        if (!$this->isCsrfTokenValid('delete_considerant_' . $considerant->getId(), (string) $request->request->get('_token'))) {
            $this->addFlash('danger', 'Token CSRF invalide.');
            return $this->redirectToRoute('admin_considerant_index');
        }

        if ($considerant->getArreteConsiderants()->count() > 0) {
            $this->addFlash('warning', 'Ce considérant est rattaché à un ou plusieurs arrêtés et ne peut pas être supprimé.');
            return $this->redirectToRoute('admin_considerant_index');
        }

        $id = $considerant->getId();
        $em->remove($considerant);
        $em->flush();

        $logger->info('Considérant supprimé', [
            'id' => $id,
            'user' => $this->getUser()?->getUserIdentifier(),
        ]);
        $this->addFlash('success', 'Considérant supprimé.');

        return $this->redirectToRoute('admin_considerant_index');
    }
}
