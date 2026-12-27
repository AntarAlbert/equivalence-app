<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Diplome;
use App\Entity\RegleEquivalence;
use App\Entity\User;
use App\Enum\DiplomeValidationStatus;
use App\Enum\UserRole;
use App\Form\RegleEquivalenceType;
use App\Repository\DiplomeRepository;
use App\Security\Voter\DiplomeVoter;
use App\Service\RegleEquivalenceManager;
use Doctrine\ORM\EntityManagerInterface;
use Knp\Component\Pager\PaginatorInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Workflow\WorkflowInterface;

#[Route('/commission/diplome')]
#[IsGranted(UserRole::Commission->value)]
class CommissionDiplomeController extends AbstractController
{
    private const string FILTER_ALL = 'all';

    public function __construct(
        #[Autowire('%app.pagination_limit%')]
        private readonly int $paginationLimit = 20,
    ) {
    }

    #[Route('/', name: 'commission_diplome_index', methods: ['GET'])]
    public function index(
        Request $request,
        DiplomeRepository $repo,
        PaginatorInterface $paginator
    ): Response {
        $rawStatus = trim((string) $request->query->get('status', DiplomeValidationStatus::Pending->value));
        $statusEnum = $rawStatus === self::FILTER_ALL
            ? null
            : (DiplomeValidationStatus::tryFrom($rawStatus) ?? DiplomeValidationStatus::Pending);
        $effectiveStatus = $statusEnum?->value ?? self::FILTER_ALL;
        $search = trim((string) $request->query->get('search', ''));

        $qb = $repo->createCommissionFilterQueryBuilder($statusEnum, $search);

        $pagination = $paginator->paginate(
            $qb,
            max(1, $request->query->getInt('page', 1)),
            $this->paginationLimit
        );

        $counts = [
            'pending' => $repo->count(['validationStatus' => DiplomeValidationStatus::Pending->value]),
            'approved' => $repo->count(['validationStatus' => DiplomeValidationStatus::Approved->value]),
            'rejected' => $repo->count(['validationStatus' => DiplomeValidationStatus::Rejected->value]),
        ];

        return $this->render('commission/diplome_list.html.twig', [
            'diplomes' => $pagination,
            'currentStatus' => $effectiveStatus,
            'search' => $search,
            'counts' => $counts,
        ]);
    }

    #[Route('/{id}/approve', name: 'commission_diplome_approve', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function approve(
        Diplome $diplome,
        EntityManagerInterface $em,
        #[Autowire(service: 'state_machine.diplome_validation')]
        WorkflowInterface $diplomeWorkflow,
        Request $request
    ): Response {
        $this->denyAccessUnlessGranted(DiplomeVoter::APPROVE, $diplome);

        if (!$this->isCsrfTokenValid('approve_diplome_' . $diplome->getId(), (string) $request->request->get('_token'))) {
            $this->addFlash('danger', 'Token CSRF invalide.');
            return $this->redirectToRoute('commission_diplome_index');
        }

        if (!$diplomeWorkflow->can($diplome, 'approve')) {
            $this->addFlash('warning', 'Ce diplôme ne peut plus être approuvé.');
            return $this->redirectToRoute('commission_diplome_index');
        }

        if ($diplome->getRegleActive() === null) {
            $this->addFlash(
                'warning',
                sprintf(
                    'Veuillez d’abord définir une règle d’équivalence active (Cadre / Échelle) pour « %s » avant de l’approuver.',
                    $diplome->getTitre()
                )
            );
            return $this->redirectToRoute('commission_regle_new', ['id' => $diplome->getId()]);
        }

        try {
            $diplomeWorkflow->apply($diplome, 'approve');
            $user = $this->getUser();
            if ($user instanceof User) {
                $diplome->setApprovedBy($user);
            }
            $diplome->setApprovedAt(new \DateTimeImmutable());
            $em->flush();
            $this->addFlash('success', 'Diplôme approuvé avec succès.');
        } catch (\Throwable) {
            $this->addFlash('danger', 'Erreur lors de l’approbation.');
        }

        return $this->redirectToRoute('commission_diplome_index');
    }

    #[Route('/{id}/reject', name: 'commission_diplome_reject', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function reject(
        Diplome $diplome,
        EntityManagerInterface $em,
        #[Autowire(service: 'state_machine.diplome_validation')]
        WorkflowInterface $diplomeWorkflow,
        Request $request
    ): Response {
        $this->denyAccessUnlessGranted(DiplomeVoter::APPROVE, $diplome);

        if (!$this->isCsrfTokenValid('reject_diplome_' . $diplome->getId(), (string) $request->request->get('_token'))) {
            $this->addFlash('danger', 'Token CSRF invalide.');
            return $this->redirectToRoute('commission_diplome_index');
        }

        if (!$diplomeWorkflow->can($diplome, 'reject')) {
            $this->addFlash('warning', 'Ce diplôme ne peut plus être rejeté.');
            return $this->redirectToRoute('commission_diplome_index');
        }

        try {
            $diplomeWorkflow->apply($diplome, 'reject');
            $user = $this->getUser();
            if ($user instanceof User) {
                $diplome->setRejectedBy($user);
            }
            $diplome->setRejectedAt(new \DateTimeImmutable());
            $em->flush();
            $this->addFlash('success', 'Diplôme rejeté.');
        } catch (\Throwable) {
            $this->addFlash('danger', 'Erreur lors du rejet.');
        }

        return $this->redirectToRoute('commission_diplome_index');
    }

    #[Route('/{id}/regle/new', name: 'commission_regle_new', methods: ['GET', 'POST'], requirements: ['id' => '\d+'])]
    public function newRegle(Diplome $diplome, Request $request, RegleEquivalenceManager $manager): Response
    {
        $regle = new RegleEquivalence();
        $regle->setDiplome($diplome);
        $form = $this->createForm(RegleEquivalenceType::class, $regle);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $manager->save($regle);
                $this->addFlash('success', 'Règle créée avec succès.');
                return $this->redirectToRoute('commission_diplome_index');
            } catch (\Throwable $exception) {
                $this->addFlash('danger', $exception->getMessage());
            }
        }

        return $this->render('admin/regle_equivalence/form.html.twig', [
            'form' => $form->createView(),
            'regle' => $regle,
            'diplome' => $diplome,
            'isEdit' => false,
            'cancel_path' => $this->generateUrl('commission_diplome_index'),
        ]);
    }

    #[Route('/regle/{id}/edit', name: 'commission_regle_edit', methods: ['GET', 'POST'], requirements: ['id' => '\d+'])]
    public function editRegle(RegleEquivalence $regle, Request $request, RegleEquivalenceManager $manager): Response
    {
        if ($regle->isDeleted()) {
            $this->addFlash('warning', 'Cette règle d’équivalence a été archivée.');
            return $this->redirectToRoute('commission_diplome_index');
        }

        $form = $this->createForm(RegleEquivalenceType::class, $regle);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $manager->save($regle);
                $this->addFlash('success', 'Règle d’équivalence mise à jour avec succès.');
                return $this->redirectToRoute('commission_diplome_index');
            } catch (\Throwable $exception) {
                $this->addFlash('danger', $exception->getMessage());
            }
        }

        return $this->render('admin/regle_equivalence/form.html.twig', [
            'form' => $form->createView(),
            'regle' => $regle,
            'diplome' => $regle->getDiplome(),
            'isEdit' => true,
            'cancel_path' => $this->generateUrl('commission_diplome_index'),
        ]);
    }
}
