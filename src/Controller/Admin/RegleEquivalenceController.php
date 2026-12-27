<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Diplome;
use App\Entity\RegleEquivalence;
use App\Enum\UserRole;
use App\Form\RegleEquivalenceType;
use App\Repository\RegleEquivalenceRepository;
use App\Service\RegleEquivalenceManager;
use Doctrine\ORM\EntityManagerInterface;
use Knp\Component\Pager\PaginatorInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/admin/regles-equivalence')]
#[IsGranted(UserRole::Admin->value)]
class RegleEquivalenceController extends AbstractController
{
    public function __construct(
        #[Autowire('%app.pagination_limit%')]
        private readonly int $paginationLimit = 20,
    ) {
    }

    #[Route('/', name: 'admin_regle_equivalence_index', methods: ['GET'])]
    public function index(
        Request $request,
        RegleEquivalenceRepository $repository,
        PaginatorInterface $paginator
    ): Response {
        $search = trim((string) $request->query->get('search', ''));
        $qb = $repository->createVisibleSearchQueryBuilder($search);

        $pagination = $paginator->paginate(
            $qb,
            max(1, $request->query->getInt('page', 1)),
            $this->paginationLimit
        );

        return $this->render('admin/regle_equivalence/index.html.twig', [
            'regles' => $pagination,
            'search' => $search,
        ]);
    }

    #[Route('/new/{diplome}', name: 'admin_regle_equivalence_new', methods: ['GET', 'POST'], defaults: ['diplome' => null])]
    public function new(
        ?Diplome $diplome,
        Request $request,
        RegleEquivalenceManager $manager
    ): Response {
        $regle = new RegleEquivalence();
        if ($diplome instanceof Diplome) {
            $regle->setDiplome($diplome);
        }

        $form = $this->createForm(RegleEquivalenceType::class, $regle);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $manager->save($regle);
                $this->addFlash('success', 'Règle créée avec succès.');
                return $this->redirectToRoute('admin_regle_equivalence_index');
            } catch (\Throwable $exception) {
                $this->addFlash('danger', $exception->getMessage());
            }
        }

        return $this->render('admin/regle_equivalence/form.html.twig', [
            'form' => $form->createView(),
            'regle' => $regle,
            'isEdit' => false,
            'cancel_path' => $this->generateUrl('admin_regle_equivalence_index'),
        ]);
    }

    #[Route('/{id}/edit', name: 'admin_regle_equivalence_edit', methods: ['GET', 'POST'], requirements: ['id' => '\d+'])]
    public function edit(
        RegleEquivalence $regle,
        Request $request,
        RegleEquivalenceManager $manager,
        LoggerInterface $logger
    ): Response {
        if ($regle->isDeleted()) {
            $this->addFlash('warning', 'Cette règle a été archivée.');
            return $this->redirectToRoute('admin_regle_equivalence_index');
        }

        $form = $this->createForm(RegleEquivalenceType::class, $regle);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $manager->save($regle);
                $logger->info('Règle modifiée', [
                    'id' => $regle->getId(),
                    'user' => $this->getUser()?->getUserIdentifier(),
                ]);
                $this->addFlash('success', 'Règle mise à jour.');
                return $this->redirectToRoute('admin_regle_equivalence_index');
            } catch (\LogicException $exception) {
                $this->addFlash('danger', $exception->getMessage());
            } catch (\Throwable $exception) {
                $logger->error('Erreur modification règle', [
                    'id' => $regle->getId(),
                    'message' => $exception->getMessage(),
                ]);
                $this->addFlash('danger', 'Erreur lors de la modification.');
            }
        }

        return $this->render('admin/regle_equivalence/form.html.twig', [
            'form' => $form->createView(),
            'regle' => $regle,
            'isEdit' => true,
            'cancel_path' => $this->generateUrl('admin_regle_equivalence_index'),
        ]);
    }

    #[Route('/{id}/delete', name: 'admin_regle_equivalence_delete', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function delete(
        Request $request,
        RegleEquivalence $regle,
        EntityManagerInterface $em,
        LoggerInterface $logger
    ): Response {
        $token = (string) $request->request->get('_token');
        if (!$this->isCsrfTokenValid('delete_regle_' . $regle->getId(), $token)) {
            $this->addFlash('danger', 'Token CSRF invalide.');
            return $this->redirectToRoute('admin_regle_equivalence_index');
        }

        try {
            if ($regle->isDeleted()) {
                $this->addFlash('warning', 'Cette règle est déjà archivée.');
                return $this->redirectToRoute('admin_regle_equivalence_index');
            }

            $regle->softDelete();
            $em->flush();

            $logger->info('Règle archivée', [
                'id' => $regle->getId(),
                'user' => $this->getUser()?->getUserIdentifier(),
            ]);
            $this->addFlash('success', 'Règle archivée avec succès.');
        } catch (\Throwable $exception) {
            $logger->error('Erreur archivage règle', [
                'id' => $regle->getId(),
                'message' => $exception->getMessage(),
            ]);
            $this->addFlash('danger', 'Erreur lors de l’archivage.');
        }

        return $this->redirectToRoute('admin_regle_equivalence_index');
    }
}
