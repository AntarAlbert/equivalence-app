<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Document;
use App\Entity\Equivalence;
use App\Entity\User;
use App\Enum\DocumentType;
use App\Enum\EquivalenceDecision;
use App\Enum\EquivalenceStatus;
use App\Enum\EquivalenceTransition;
use App\Enum\UserRole;
use App\Form\ConfirmationCodeType;
use App\Form\EquivalenceType;
use App\Repository\EquivalenceRepository;
use App\Repository\PaysRepository;
use App\Security\Voter\EquivalenceVoter;
use App\Service\CodeSender;
use App\Service\DocumentUploader;
use App\Service\PdfGenerator;
use Doctrine\ORM\EntityManagerInterface;
use Knp\Component\Pager\PaginatorInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Workflow\WorkflowInterface;

#[Route('/equivalence')]
#[IsGranted(UserRole::Candidat->value)]
class EquivalenceController extends AbstractController
{
    private const int MAJORITY_AGE_YEARS = 18;

    public function __construct(
        #[Autowire('%app.default_country_alpha2%')]
        private readonly string $defaultCountryAlpha2 = 'MG',
        #[Autowire('%app.pagination_limit%')]
        private readonly int $paginationLimit = 20,
        #[Autowire('%app.otp_ttl_seconds%')]
        private readonly int $otpTtlSeconds = 900,
        #[Autowire('%app.otp_cooldown_seconds%')]
        private readonly int $otpCooldownSeconds = 60,
        #[Autowire('%app.otp_max_attempts%')]
        private readonly int $maxOtpAttempts = 5,
    ) {
    }

    #[Route('/', name: 'equivalence_index', methods: ['GET'])]
    public function index(
        EquivalenceRepository $repository,
        PaginatorInterface $paginator,
        Request $request
    ): Response {
        $page = max(1, $request->query->getInt('page', 1));
        $search = trim((string) $request->query->get('search', ''));
        $currentStatus = trim((string) $request->query->get('status', ''));
        $statusEnum = EquivalenceStatus::tryFrom($currentStatus);

        $restrictedOwner = null;
        if (
            !$this->isGranted(UserRole::Agent->value)
            && !$this->isGranted(UserRole::Commission->value)
            && !$this->isGranted(UserRole::Admin->value)
        ) {
            $user = $this->getUser();
            if ($user instanceof User) {
                $restrictedOwner = $user;
            }
        }

        $queryBuilder = $repository->createFilteredListQueryBuilder($search, $statusEnum, $restrictedOwner);
        $pagination = $paginator->paginate($queryBuilder, $page, $this->paginationLimit);

        return $this->render('equivalence/index.html.twig', [
            'items' => $pagination,
            'search' => $search,
            'currentStatus' => $statusEnum?->value ?? '',
        ]);
    }

    #[Route('/new', name: 'equivalence_new', methods: ['GET', 'POST'])]
    #[IsGranted(UserRole::Candidat->value)]
    public function new(
        Request $request,
        EntityManagerInterface $em,
        DocumentUploader $uploader,
        LoggerInterface $logger,
        EquivalenceRepository $repository,
        PaysRepository $paysRepository
    ): Response {
        if (
            $this->isGranted(UserRole::Agent->value)
            || $this->isGranted(UserRole::Commission->value)
            || $this->isGranted(UserRole::Admin->value)
        ) {
            $this->addFlash('info', 'Le dépôt d’une demande personnelle d’équivalence est réservé aux comptes candidats.');
            return $this->redirectToRoute('equivalence_index');
        }

        $equivalence = new Equivalence();
        $user = $this->getUser();

        if ($user instanceof User) {
            $equivalence->setUser($user);
            $equivalence->setEmail($user->getUserIdentifier());
        }

        $defaultCountry = $paysRepository->findOneByAlpha2($this->defaultCountryAlpha2);
        if ($defaultCountry !== null) {
            $equivalence->setNationalite($defaultCountry);
        }

        $form = $this->createForm(EquivalenceType::class, $equivalence, ['is_edit' => false]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            if (!$this->validateAndNormalizeCniByAge($equivalence)) {
                return $this->render('equivalence/new.html.twig', ['form' => $form->createView()]);
            }

            $documentsMapping = DocumentType::formFieldMapping();

            /** @var array<string, UploadedFile> $filesToUpload */
            $filesToUpload = [];
            $hasErrors = false;

            foreach ($documentsMapping as $field => $type) {
                $file = $form->get($field)->getData();
                if (!$file instanceof UploadedFile) {
                    $this->addFlash('warning', "Le document $type est obligatoire.");
                    $hasErrors = true;
                    continue;
                }
                if (!$file->isValid()) {
                    $this->addFlash('danger', "Fichier $type invalide (code {$file->getError()}).");
                    $hasErrors = true;
                    continue;
                }
                $filesToUpload[$type] = $file;
            }

            if ($hasErrors) {
                return $this->render('equivalence/new.html.twig', ['form' => $form->createView()]);
            }

            /** @var Document[] $uploadedDocuments */
            $uploadedDocuments = [];
            foreach ($filesToUpload as $type => $file) {
                try {
                    $document = new Document();
                    $uploader->upload($file, $document, $type);
                    $equivalence->addDocument($document);
                    $uploadedDocuments[] = $document;
                } catch (\Throwable $e) {
                    foreach ($uploadedDocuments as $uploadedDoc) {
                        $uploader->deletePhysicalFile($uploadedDoc);
                    }
                    $logger->error('Upload échoué', ['type' => $type, 'error' => $e->getMessage()]);
                    $this->addFlash('danger', "Erreur upload $type : {$e->getMessage()}");
                    return $this->render('equivalence/new.html.twig', ['form' => $form->createView()]);
                }
            }

            $numeroDossier = $repository->getNextNumeroDossierForCurrentYear();
            $equivalence->setNumeroDossier($numeroDossier);
            $this->syncLegacyDiplomaFields($equivalence);

            try {
                $em->persist($equivalence);
                $em->flush();
                $logger->info('Dossier créé', [
                    'id' => $equivalence->getId(),
                    'numero' => $numeroDossier,
                    'user' => $user?->getUserIdentifier(),
                ]);
                $this->addFlash('success', 'Dossier créé avec succès.');
                return $this->redirectToRoute('equivalence_show', ['id' => $equivalence->getId()]);
            } catch (\Throwable $e) {
                foreach ($uploadedDocuments as $uploadedDoc) {
                    $uploader->deletePhysicalFile($uploadedDoc);
                }
                $logger->error('Création dossier', ['error' => $e->getMessage()]);
                $this->addFlash('danger', 'Une erreur technique est survenue.');
            }
        }

        return $this->render('equivalence/new.html.twig', ['form' => $form->createView()]);
    }

    #[Route('/{id}', name: 'equivalence_show', methods: ['GET'], requirements: ['id' => '\d+'])]
    #[IsGranted(EquivalenceVoter::VIEW, subject: 'equivalence')]
    public function show(Equivalence $equivalence, EquivalenceRepository $repository): Response
    {
        $hydrated = $equivalence->getId() !== null
            ? ($repository->findWithRelations($equivalence->getId()) ?? $equivalence)
            : $equivalence;

        return $this->render('equivalence/show.html.twig', [
            'equivalence' => $hydrated,
        ]);
    }

    #[Route('/{id}/edit', name: 'equivalence_edit', methods: ['GET', 'POST'], requirements: ['id' => '\d+'])]
    #[IsGranted(EquivalenceVoter::EDIT, subject: 'equivalence')]
    public function edit(
        Equivalence $equivalence,
        Request $request,
        EntityManagerInterface $em,
        LoggerInterface $logger,
        DocumentUploader $uploader
    ): Response {
        if (!in_array($equivalence->getStatus(), EquivalenceStatus::editableByStaffValues(), true)) {
            $this->addFlash('warning', 'Ce dossier ne peut plus être modifié.');
            return $this->redirectToRoute('equivalence_show', ['id' => $equivalence->getId()]);
        }

        $form = $this->createForm(EquivalenceType::class, $equivalence, ['is_edit' => true]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            if (!$this->validateAndNormalizeCniByAge($equivalence)) {
                return $this->render('equivalence/edit.html.twig', [
                    'form' => $form->createView(),
                    'equivalence' => $equivalence,
                ]);
            }

            $this->syncLegacyDiplomaFields($equivalence);
            $documentsMapping = DocumentType::formFieldMapping();

            /** @var Document[] $documentsToDeleteFromDisk */
            $documentsToDeleteFromDisk = [];
            /** @var Document[] $newlyUploaded */
            $newlyUploaded = [];

            foreach ($documentsMapping as $field => $type) {
                $file = $form->get($field)->getData();
                if (!$file instanceof UploadedFile) {
                    continue;
                }

                try {
                    $newDocument = new Document();
                    $uploader->upload($file, $newDocument, $type);
                    $newlyUploaded[] = $newDocument;

                    foreach ($equivalence->getDocuments()->toArray() as $existingDocument) {
                        if ($existingDocument->getType() === $type) {
                            $documentsToDeleteFromDisk[] = $existingDocument;
                            $equivalence->removeDocument($existingDocument);
                            $em->remove($existingDocument);
                        }
                    }

                    $equivalence->addDocument($newDocument);
                    $em->persist($newDocument);
                } catch (\Throwable $e) {
                    foreach ($newlyUploaded as $uploadedDoc) {
                        $uploader->deletePhysicalFile($uploadedDoc);
                    }
                    $logger->error('Erreur upload document modification', [
                        'dossier_id' => $equivalence->getId(),
                        'type' => $type,
                        'error' => $e->getMessage(),
                    ]);
                    $this->addFlash('danger', 'Erreur lors du téléversement du document ' . $type);
                    return $this->render('equivalence/edit.html.twig', [
                        'form' => $form->createView(),
                        'equivalence' => $equivalence,
                    ]);
                }
            }

            try {
                $em->flush();
                foreach ($documentsToDeleteFromDisk as $oldDoc) {
                    $uploader->deletePhysicalFile($oldDoc);
                }
                $logger->info('Dossier modifié', [
                    'id' => $equivalence->getId(),
                    'user' => $this->getUser()?->getUserIdentifier(),
                ]);
                $this->addFlash('success', 'Dossier modifié avec succès.');
                return $this->redirectToRoute('equivalence_show', ['id' => $equivalence->getId()]);
            } catch (\Throwable $e) {
                foreach ($newlyUploaded as $uploadedDoc) {
                    $uploader->deletePhysicalFile($uploadedDoc);
                }
                $logger->error('Erreur modification dossier', [
                    'id' => $equivalence->getId(),
                    'error' => $e->getMessage(),
                ]);
                $this->addFlash('danger', 'Erreur technique lors de la modification.');
            }
        }

        return $this->render('equivalence/edit.html.twig', [
            'form' => $form->createView(),
            'equivalence' => $equivalence,
        ]);
    }

    #[Route('/{id}/transition/{transition}', name: 'equivalence_transition', methods: ['POST'], requirements: ['id' => '\d+'])]
    #[IsGranted(EquivalenceVoter::EDIT, subject: 'equivalence')]
    public function transition(
        Request $request,
        Equivalence $equivalence,
        string $transition,
        #[Autowire(service: 'state_machine.equivalence_state_machine')]
        WorkflowInterface $workflow,
        EntityManagerInterface $em,
        LoggerInterface $logger
    ): Response {
        $token = (string) $request->request->get('_token');
        if (!$this->isCsrfTokenValid('transition_' . $equivalence->getId(), $token)) {
            $logger->warning('CSRF invalide', ['dossier_id' => $equivalence->getId(), 'transition' => $transition]);
            $this->addFlash('danger', 'Token CSRF invalide.');
            return $this->redirectToRoute('equivalence_show', ['id' => $equivalence->getId()]);
        }

        $transitionEnum = EquivalenceTransition::tryFrom($transition);
        if ($transitionEnum === null || !$workflow->can($equivalence, $transitionEnum->value)) {
            $logger->warning('Transition refusée par workflow', [
                'dossier_id' => $equivalence->getId(),
                'transition' => $transition,
                'status' => $equivalence->getStatus(),
                'user' => $this->getUser()?->getUserIdentifier(),
            ]);
            $this->addFlash('danger', sprintf("Transition '%s' non autorisée.", $transition));
            return $this->redirectToRoute('equivalence_show', ['id' => $equivalence->getId()]);
        }

        $session = $request->getSession();

        if ($transitionEnum->requiresCandidateOtp()) {
            $otpValidated = (bool) $session->get('otp_validated_' . $equivalence->getId(), false);
            if (!$otpValidated) {
                $logger->info('OTP requis pour transition sensible', [
                    'dossier_id' => $equivalence->getId(),
                    'transition' => $transitionEnum->value,
                    'user' => $this->getUser()?->getUserIdentifier(),
                ]);
                $session->set('pending_transition_' . $equivalence->getId(), $transitionEnum->value);
                return $this->redirectToRoute('equivalence_confirm_code', ['id' => $equivalence->getId()]);
            }
            $session->remove('otp_validated_' . $equivalence->getId());
        }

        $oldStatus = $equivalence->getStatus();

        try {
            $submittedObservation = trim((string) $request->request->get('observation', ''));
            if ($submittedObservation !== '' && ($this->isGranted(UserRole::Agent->value) || $this->isGranted(UserRole::Commission->value))) {
                $equivalence->setObservation($submittedObservation);
            }

            $workflow->apply($equivalence, $transitionEnum->value);
            $this->applyDecisionMetadata($equivalence, $transitionEnum);
            $em->flush();

            $logger->info('Transition appliquée', [
                'dossier_id' => $equivalence->getId(),
                'transition' => $transitionEnum->value,
                'from' => $oldStatus,
                'to' => $equivalence->getStatus(),
                'user' => $this->getUser()?->getUserIdentifier(),
            ]);
            $this->addFlash('success', sprintf("Transition '%s' effectuée.", $transitionEnum->value));
        } catch (\Throwable $e) {
            $logger->error('Erreur transition workflow', [
                'dossier_id' => $equivalence->getId(),
                'transition' => $transitionEnum->value,
                'error' => $e->getMessage(),
            ]);
            $this->addFlash('danger', 'Erreur technique lors de la transition.');
        }

        return $this->redirectToRoute('equivalence_show', ['id' => $equivalence->getId()]);
    }

    #[Route('/{id}/pdf', name: 'equivalence_pdf', methods: ['GET'], requirements: ['id' => '\d+'])]
    #[IsGranted(EquivalenceVoter::VIEW, subject: 'equivalence')]
    public function pdf(Equivalence $equivalence, PdfGenerator $generator): Response
    {
        if ($equivalence->getStatus() !== EquivalenceStatus::Approved->value) {
            $this->addFlash('warning', 'L’arrêté PDF officiel n’est disponible que pour les dossiers approuvés.');
            return $this->redirectToRoute('equivalence_show', ['id' => $equivalence->getId()]);
        }

        return $generator->generateArrete($equivalence);
    }

    #[Route('/{id}/delete', name: 'equivalence_delete', methods: ['POST'], requirements: ['id' => '\d+'])]
    #[IsGranted(EquivalenceVoter::DELETE, subject: 'equivalence')]
    public function delete(
        Request $request,
        Equivalence $equivalence,
        EntityManagerInterface $em,
        DocumentUploader $uploader,
        LoggerInterface $logger
    ): Response {
        if (!$this->isCsrfTokenValid('delete' . $equivalence->getId(), (string) $request->request->get('_token'))) {
            $this->addFlash('danger', 'Token CSRF invalide.');
            return $this->redirectToRoute('equivalence_index');
        }

        if (!in_array($equivalence->getStatus(), [EquivalenceStatus::Draft->value, EquivalenceStatus::Rejected->value], true)) {
            $this->addFlash('danger', 'Seuls les brouillons ou dossiers rejetés peuvent être supprimés.');
            return $this->redirectToRoute('equivalence_show', ['id' => $equivalence->getId()]);
        }

        $documents = $equivalence->getDocuments()->toArray();

        try {
            $id = $equivalence->getId();
            $em->remove($equivalence);
            $em->flush();

            foreach ($documents as $document) {
                $uploader->deletePhysicalFile($document);
            }

            $logger->info('Dossier supprimé', ['dossier_id' => $id, 'user' => $this->getUser()?->getUserIdentifier()]);
            $this->addFlash('success', 'Dossier supprimé.');
        } catch (\Throwable $e) {
            $logger->error('Erreur suppression', ['error' => $e->getMessage()]);
            $this->addFlash('danger', 'Erreur lors de la suppression.');
        }

        return $this->redirectToRoute('equivalence_index');
    }

    #[Route('/code-request/{id}', name: 'equivalence_request_code', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function requestCode(Request $request, Equivalence $equivalence, CodeSender $codeSender): JsonResponse
    {
        $this->denyAccessUnlessGranted(EquivalenceVoter::EDIT, $equivalence);

        $csrfToken = (string) ($request->headers->get('X-CSRF-Token') ?: $request->request->get('_token', ''));
        if (!$this->isCsrfTokenValid('otp_resend_' . $equivalence->getId(), $csrfToken)) {
            return $this->json(['error' => 'Jeton de sécurité CSRF invalide.'], Response::HTTP_FORBIDDEN);
        }

        $last = $equivalence->getCodeRequestedAt();
        $now = new \DateTimeImmutable();
        if ($last !== null && ($now->getTimestamp() - $last->getTimestamp()) < $this->otpCooldownSeconds) {
            return $this->json(
                ['error' => sprintf('Veuillez patienter %d secondes.', $this->otpCooldownSeconds)],
                Response::HTTP_TOO_MANY_REQUESTS
            );
        }

        try {
            $codeSender->sendCode($equivalence);
            $request->getSession()->remove('otp_attempts_' . $equivalence->getId());
            return $this->json(['status' => 'sent']);
        } catch (\Throwable) {
            return $this->json(['error' => 'Erreur lors de l’envoi'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    #[Route('/confirm-code/{id}', name: 'equivalence_confirm_code', methods: ['GET', 'POST'], requirements: ['id' => '\d+'])]
    public function confirmCode(
        Equivalence $equivalence,
        Request $request,
        EntityManagerInterface $em,
        CodeSender $codeSender,
        LoggerInterface $logger,
        #[Autowire(service: 'state_machine.equivalence_state_machine')]
        WorkflowInterface $workflow
    ): Response {
        $this->denyAccessUnlessGranted(EquivalenceVoter::EDIT, $equivalence);
        $session = $request->getSession();

        $pendingRaw = $session->get('pending_transition_' . $equivalence->getId());
        $pendingTransition = is_string($pendingRaw) ? EquivalenceTransition::tryFrom($pendingRaw) : null;
        if ($pendingTransition === null || !$pendingTransition->requiresCandidateOtp()) {
            $this->addFlash('warning', 'Aucune action en attente.');
            return $this->redirectToRoute('equivalence_show', ['id' => $equivalence->getId()]);
        }

        if (!$workflow->can($equivalence, $pendingTransition->value)) {
            $session->remove('pending_transition_' . $equivalence->getId());
            $this->addFlash('danger', sprintf("Transition '%s' non autorisée.", $pendingTransition->value));
            return $this->redirectToRoute('equivalence_show', ['id' => $equivalence->getId()]);
        }

        if (!$equivalence->getEmail()) {
            $this->addFlash('danger', 'Aucune adresse email associée.');
            return $this->redirectToRoute('equivalence_show', ['id' => $equivalence->getId()]);
        }

        $attemptsKey = 'otp_attempts_' . $equivalence->getId();
        $now = new \DateTimeImmutable();
        $requestedAt = $equivalence->getCodeRequestedAt();
        $hasCode = $equivalence->getConfirmationCode() !== null;
        $isExpired = $requestedAt !== null && ($now->getTimestamp() - $requestedAt->getTimestamp()) >= $this->otpTtlSeconds;
        $codeValid = $hasCode && $requestedAt !== null && !$isExpired;

        if (!$codeValid && $request->isMethod('GET')) {
            try {
                $codeSender->sendCode($equivalence);
                $session->remove($attemptsKey);
                $this->addFlash('info', 'Un code de confirmation a été envoyé à votre adresse email.');
            } catch (\Throwable) {
                $this->addFlash('danger', 'Impossible d’envoyer le code.');
                return $this->redirectToRoute('equivalence_show', ['id' => $equivalence->getId()]);
            }
        } elseif ($codeValid && $request->isMethod('GET')) {
            $this->addFlash('info', 'Un code a déjà été envoyé. Saisissez-le ci-dessous.');
        }

        $form = $this->createForm(ConfirmationCodeType::class);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $submittedCode = (string) $form->get('code')->getData();
            $storedCode = $equivalence->getConfirmationCode();
            $requestedAt = $equivalence->getCodeRequestedAt();
            $isExpired = $requestedAt === null || ($now->getTimestamp() - $requestedAt->getTimestamp()) > $this->otpTtlSeconds;

            if ($storedCode !== null && !$isExpired && hash_equals($storedCode, $submittedCode)) {
                $equivalence->setConfirmationCode(null);
                $equivalence->setCodeRequestedAt(null);
                $session->remove($attemptsKey);

                try {
                    $workflow->apply($equivalence, $pendingTransition->value);
                    $this->applyDecisionMetadata($equivalence, $pendingTransition);
                    $em->flush();

                    $logger->info('Transition exécutée après OTP', [
                        'dossier_id' => $equivalence->getId(),
                        'transition' => $pendingTransition->value,
                    ]);

                    $session->remove('pending_transition_' . $equivalence->getId());
                    $this->addFlash('success', sprintf("Transition '%s' effectuée.", $pendingTransition->value));
                    return $this->redirectToRoute('equivalence_show', ['id' => $equivalence->getId()]);
                } catch (\Throwable $e) {
                    $logger->error('Erreur transition après OTP', ['error' => $e->getMessage()]);
                    $this->addFlash('danger', 'Erreur technique lors de la transition.');
                    return $this->redirectToRoute('equivalence_show', ['id' => $equivalence->getId()]);
                }
            }

            $attempts = (int) $session->get($attemptsKey, 0) + 1;
            $session->set($attemptsKey, $attempts);

            if ($attempts >= $this->maxOtpAttempts) {
                $equivalence->setConfirmationCode(null);
                $equivalence->setCodeRequestedAt(null);
                $em->flush();
                $session->remove($attemptsKey);
                $session->remove('pending_transition_' . $equivalence->getId());
                $this->addFlash('danger', 'Nombre maximal de tentatives dépassé. Le code a été invalidé.');
                return $this->redirectToRoute('equivalence_show', ['id' => $equivalence->getId()]);
            }

            $this->addFlash('danger', $isExpired ? 'Code expiré.' : 'Code incorrect.');
        }

        return $this->render('equivalence/confirm_code.html.twig', [
            'form' => $form->createView(),
            'equivalence' => $equivalence,
            'transition' => $pendingTransition->value,
            'otpCooldownSeconds' => $this->otpCooldownSeconds,
            'otpValidityMinutes' => max(1, intdiv($this->otpTtlSeconds, 60)),
        ]);
    }

    private function validateAndNormalizeCniByAge(Equivalence $equivalence): bool
    {
        $dateNaissance = $equivalence->getDateNaissance();
        $age = $dateNaissance !== null ? (new \DateTimeImmutable())->diff($dateNaissance)->y : null;

        if ($age !== null && $age >= self::MAJORITY_AGE_YEARS) {
            if (empty($equivalence->getCni()) || $equivalence->getCniDateDelivrance() === null || empty($equivalence->getCniLieuDelivrance())) {
                $this->addFlash('danger', 'Pour un majeur, le numéro CNI, la date et le lieu de délivrance sont obligatoires.');
                return false;
            }
        } else {
            $equivalence->setCni(null);
            $equivalence->setCniDateDelivrance(null);
            $equivalence->setCniLieuDelivrance(null);
            $equivalence->setCniDateDuplicata(null);
            $equivalence->setCniLieuDuplicata(null);
        }

        return true;
    }

    private function syncLegacyDiplomaFields(Equivalence $equivalence): void
    {
        $diplomeRef = $equivalence->getDiplomeReference();
        if ($diplomeRef === null) {
            return;
        }

        $equivalence->setDiplome($diplomeRef->getTitre());
        $etab = $diplomeRef->getEtablissement();
        if ($etab !== null) {
            $equivalence->setUniversite($etab->getNom());
            $equivalence->setPays($etab->getPays()?->getNomFrFr());
        }
    }

    private function applyDecisionMetadata(Equivalence $equivalence, EquivalenceTransition $transition): void
    {
        if ($transition === EquivalenceTransition::Approve) {
            $equivalence->captureActiveRule();
            $equivalence
                ->setDecision(EquivalenceDecision::Accepted->value)
                ->setClassement($equivalence->getClassementComplet() ?? EquivalenceDecision::DEFAULT_CLASSEMENT);
        } elseif ($transition === EquivalenceTransition::Reject) {
            $equivalence
                ->setDecision(EquivalenceDecision::Rejected->value)
                ->setClassement(null);
        }
    }
}
