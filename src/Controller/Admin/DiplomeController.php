<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Diplome;
use App\Entity\User;
use App\Enum\DiplomeValidationStatus;
use App\Enum\EquivalenceStatus;
use App\Enum\UserRole;
use App\Form\DiplomeType;
use App\Repository\DiplomeRepository;
use App\Repository\EquivalenceRepository;
use App\Repository\PaysRepository;
use Doctrine\ORM\EntityManagerInterface;
use Knp\Component\Pager\PaginatorInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/admin/diplomes')]
#[IsGranted(UserRole::Admin->value)]
class DiplomeController extends AbstractController
{
    public function __construct(
        #[Autowire('%app.pagination_limit%')]
        private readonly int $paginationLimit = 20,
    ) {
    }

    #[Route('/', name: 'admin_diplome_index', methods: ['GET'])]
    public function index(
        DiplomeRepository $repository,
        PaysRepository $paysRepository,
        PaginatorInterface $paginator,
        Request $request
    ): Response {
        $page = max(1, $request->query->getInt('page', 1));
        $search = trim((string) $request->query->get('search', ''));
        $currentPays = trim((string) $request->query->get('pays', ''));

        $qb = $repository->createAdminSearchQueryBuilder($search, $currentPays);
        $pagination = $paginator->paginate($qb, $page, $this->paginationLimit);

        return $this->render('admin/diplome/index.html.twig', [
            'diplomes' => $pagination,
            'search' => $search,
            'currentPays' => $currentPays,
            'paysList' => $paysRepository->findAllOrderedByNomFr(),
            'stats' => $repository->getReferentielStats(),
        ]);
    }

    #[Route('/new', name: 'admin_diplome_new', methods: ['GET', 'POST'])]
    public function new(Request $request, EntityManagerInterface $em, LoggerInterface $logger): Response
    {
        $diplome = new Diplome();
        $currentUser = $this->getUser();
        $diplome->setValidationStatus(DiplomeValidationStatus::Approved->value);
        $diplome->setApprovedAt(new \DateTimeImmutable());
        if ($currentUser instanceof User) {
            $diplome->setCreatedBy($currentUser);
            $diplome->setApprovedBy($currentUser);
        }

        $form = $this->createForm(DiplomeType::class, $diplome);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                if ($diplome->getEtablissementSource() === null) {
                    $diplome->setEtablissementSource($diplome->getEtablissement());
                }
                $em->persist($diplome);
                $em->flush();
                $this->addFlash('success', 'Diplôme créé et publié au référentiel officiel avec succès.');
                $logger->info('Diplôme créé', ['id' => $diplome->getId(), 'user' => $currentUser?->getUserIdentifier()]);
                return $this->redirectToRoute('admin_diplome_index');
            } catch (\Throwable $e) {
                $logger->error('Erreur création diplôme', ['error' => $e->getMessage()]);
                $this->addFlash('danger', 'Erreur lors de la création.');
            }
        }

        return $this->render('admin/diplome/new.html.twig', [
            'form' => $form->createView(),
        ]);
    }

    #[Route('/{id}', name: 'admin_diplome_show', methods: ['GET'], requirements: ['id' => '\d+'])]
    public function show(Diplome $diplome): Response
    {
        return $this->render('admin/diplome/show.html.twig', [
            'diplome' => $diplome,
        ]);
    }

    #[Route('/{id}/edit', name: 'admin_diplome_edit', methods: ['GET', 'POST'], requirements: ['id' => '\d+'])]
    public function edit(int $id, Request $request, EntityManagerInterface $em, LoggerInterface $logger, DiplomeRepository $repository): Response
    {
        $diplome = $repository->findWithRelations($id);
        if (!$diplome) {
            throw $this->createNotFoundException('Diplôme non trouvé');
        }

        $form = $this->createForm(DiplomeType::class, $diplome);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $currentUser = $this->getUser();
                if ($currentUser instanceof User) {
                    $diplome->setUpdatedBy($currentUser);
                }
                $em->flush();
                $this->addFlash('success', 'Diplôme modifié.');
                $logger->info('Diplôme modifié', ['id' => $diplome->getId(), 'user' => $currentUser?->getUserIdentifier()]);
                return $this->redirectToRoute('admin_diplome_index');
            } catch (\Throwable $e) {
                $logger->error('Erreur modification diplôme', ['error' => $e->getMessage()]);
                $this->addFlash('danger', 'Erreur lors de la modification.');
            }
        }

        return $this->render('admin/diplome/edit.html.twig', [
            'form' => $form->createView(),
            'diplome' => $diplome,
        ]);
    }

    #[Route('/{id}/delete', name: 'admin_diplome_delete', methods: ['POST'], requirements: ['id' => '\d+'])]
    #[IsGranted(UserRole::SuperAdmin->value)]
    public function delete(Request $request, Diplome $diplome, EntityManagerInterface $em, LoggerInterface $logger): Response
    {
        if (!$this->isCsrfTokenValid('delete_diplome_' . $diplome->getId(), (string) $request->request->get('_token'))) {
            $this->addFlash('danger', 'Token CSRF invalide.');
            return $this->redirectToRoute('admin_diplome_index');
        }

        if ($diplome->getEquivalences()->count() > 0) {
            $this->addFlash('warning', 'Ce diplôme ne peut pas être supprimé car il est utilisé dans des dossiers d’équivalence.');
            return $this->redirectToRoute('admin_diplome_index');
        }

        try {
            $id = $diplome->getId();
            $em->remove($diplome);
            $em->flush();
            $logger->info('Diplôme supprimé', ['id' => $id, 'user' => $this->getUser()?->getUserIdentifier()]);
            $this->addFlash('success', 'Diplôme supprimé.');
        } catch (\Throwable $e) {
            $logger->error('Erreur suppression diplôme', ['error' => $e->getMessage()]);
            $this->addFlash('danger', 'Erreur lors de la suppression.');
        }

        return $this->redirectToRoute('admin_diplome_index');
    }

    #[Route('/{id}/equivalences', name: 'admin_diplome_equivalences', methods: ['GET'], requirements: ['id' => '\d+'])]
    public function equivalences(
        Diplome $diplome,
        Request $request,
        EquivalenceRepository $equivalenceRepository,
        PaginatorInterface $paginator
    ): Response {
        $page = max(1, $request->query->getInt('page', 1));
        $statusParam = $request->query->get('status') ?? $request->query->get('statut');
        $filters = [
            'status' => $statusParam,
            'statut' => $statusParam,
            'nom' => $request->query->get('nom'),
            'numero' => $request->query->get('numero'),
        ];
        $pagination = $equivalenceRepository->paginateForDiplome((int) $diplome->getId(), $paginator, $page, $filters);

        $stats = [
            'total' => $pagination->getTotalItemCount(),
            'draft' => $equivalenceRepository->count(['diplomeReference' => $diplome, 'status' => EquivalenceStatus::Draft->value]),
            'submitted' => $equivalenceRepository->count(['diplomeReference' => $diplome, 'status' => EquivalenceStatus::Submitted->value]),
            'approved' => $equivalenceRepository->count(['diplomeReference' => $diplome, 'status' => EquivalenceStatus::Approved->value]),
            'rejected' => $equivalenceRepository->count(['diplomeReference' => $diplome, 'status' => EquivalenceStatus::Rejected->value]),
        ];

        return $this->render('admin/diplome/equivalences.html.twig', [
            'diplome' => $diplome,
            'pagination' => $pagination,
            'stats' => $stats,
            'filters' => $filters,
        ]);
    }
}
