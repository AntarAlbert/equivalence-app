<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Equivalence;
use App\Enum\EquivalenceDecision;
use App\Enum\EquivalenceStatus;
use App\Enum\EquivalenceTransition;
use App\Enum\UserRole;
use App\Repository\DiplomeObtenuRepository;
use App\Repository\EquivalenceRepository;
use App\Security\Voter\EquivalenceVoter;
use Doctrine\ORM\EntityManagerInterface;
use Knp\Component\Pager\PaginatorInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Workflow\WorkflowInterface;

#[Route('/commission')]
#[IsGranted(UserRole::Agent->value)]
class CommissionController extends AbstractController
{
    public function __construct(
        #[Autowire('%app.pagination_limit%')]
        private readonly int $paginationLimit = 20,
        #[Autowire('%app.decided_pagination_limit%')]
        private readonly int $decidedPaginationLimit = 10,
    ) {
    }

    #[Route('/', name: 'commission_dashboard', methods: ['GET'])]
    public function dashboard(
        EquivalenceRepository $repository,
        PaginatorInterface $paginator,
        Request $request
    ): Response {
        $submitted = $paginator->paginate(
            $repository->createByStatusQueryBuilder(EquivalenceStatus::Submitted),
            max(1, $request->query->getInt('page_submitted', 1)),
            $this->paginationLimit,
            ['pageParameterName' => 'page_submitted']
        );

        $inReview = $paginator->paginate(
            $repository->createByStatusQueryBuilder(EquivalenceStatus::InReview),
            max(1, $request->query->getInt('page_review', 1)),
            $this->paginationLimit,
            ['pageParameterName' => 'page_review']
        );

        $committee = $paginator->paginate(
            $repository->createByStatusQueryBuilder(EquivalenceStatus::InCommittee),
            max(1, $request->query->getInt('page_committee', 1)),
            $this->paginationLimit,
            ['pageParameterName' => 'page_committee']
        );

        $lastDecided = $paginator->paginate(
            $repository->createDecidedQueryBuilder(),
            max(1, $request->query->getInt('page_decided', 1)),
            $this->decidedPaginationLimit,
            ['pageParameterName' => 'page_decided']
        );

        $approvedCount = $repository->count(['status' => EquivalenceStatus::Approved->value]);
        $rejectedCount = $repository->count(['status' => EquivalenceStatus::Rejected->value]);

        return $this->render('commission/dashboard.html.twig', [
            'submitted' => $submitted,
            'inReview' => $inReview,
            'committee' => $committee,
            'approvedCount' => $approvedCount,
            'rejectedCount' => $rejectedCount,
            'lastDecided' => $lastDecided,
        ]);
    }

    #[Route('/dossier/{id}', name: 'commission_show', methods: ['GET'], requirements: ['id' => '\d+'])]
    public function show(Equivalence $equivalence, DiplomeObtenuRepository $diplomeObtenuRepository): Response
    {
        $this->denyAccessUnlessGranted(EquivalenceVoter::VIEW, $equivalence);

        return $this->render('commission/show.html.twig', [
            'equivalence' => $equivalence,
            'certifiedMatches' => $diplomeObtenuRepository->findMatchesForEquivalence($equivalence),
        ]);
    }

    #[Route('/transition/{id}/{transition}', name: 'commission_transition', methods: ['POST'], requirements: [
        'id' => '\d+',
        'transition' => 'start_review|send_to_committee|approve|reject|ask_modification',
    ])]
    public function transition(
        Request $request,
        Equivalence $equivalence,
        string $transition,
        #[Autowire(service: 'state_machine.equivalence_state_machine')]
        WorkflowInterface $workflow,
        EntityManagerInterface $em,
        LoggerInterface $logger
    ): Response {
        $submittedToken = (string) $request->request->get('_token');
        if (!$this->isCsrfTokenValid('transition_' . $equivalence->getId(), $submittedToken)) {
            $this->addFlash('danger', 'Token CSRF invalide.');
            return $this->redirectToRoute('commission_dashboard');
        }

        $transitionEnum = EquivalenceTransition::tryFrom($transition);
        if ($transitionEnum === null || !$workflow->can($equivalence, $transitionEnum->value)) {
            $logger->warning('Transition refusée (commission)', [
                'dossier_id' => $equivalence->getId(),
                'transition' => $transition,
                'status' => $equivalence->getStatus(),
                'user' => $this->getUser()?->getUserIdentifier(),
            ]);
            $this->addFlash('danger', "Transition '$transition' non autorisée.");
            return $this->redirectToRoute('commission_show', ['id' => $equivalence->getId()]);
        }

        $oldStatus = $equivalence->getStatus();

        try {
            $submittedObservation = trim((string) $request->request->get('observation', ''));
            if ($submittedObservation !== '') {
                $equivalence->setObservation($submittedObservation);
            }

            $workflow->apply($equivalence, $transitionEnum->value);

            if ($transitionEnum === EquivalenceTransition::Approve) {
                $equivalence->captureActiveRule();
                $equivalence
                    ->setDecision(EquivalenceDecision::Accepted->value)
                    ->setClassement($equivalence->getClassementComplet() ?? EquivalenceDecision::DEFAULT_CLASSEMENT);
            } elseif ($transitionEnum === EquivalenceTransition::Reject) {
                $equivalence
                    ->setDecision(EquivalenceDecision::Rejected->value)
                    ->setClassement(null);
            }

            $em->flush();

            $logger->info('Transition appliquée (commission)', [
                'dossier_id' => $equivalence->getId(),
                'transition' => $transitionEnum->value,
                'from' => $oldStatus,
                'to' => $equivalence->getStatus(),
                'user' => $this->getUser()?->getUserIdentifier(),
            ]);

            $this->addFlash('success', sprintf("Transition '%s' effectuée.", $transitionEnum->value));
        } catch (\Throwable $e) {
            $logger->error('Erreur workflow (commission)', [
                'error' => $e->getMessage(),
                'transition' => $transitionEnum->value,
                'dossier_id' => $equivalence->getId(),
            ]);
            $this->addFlash('danger', 'Erreur technique lors de la transition.');
        }

        return $this->redirectToRoute('commission_show', ['id' => $equivalence->getId()]);
    }
}
