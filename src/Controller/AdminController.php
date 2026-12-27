<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Enum\DiplomeValidationStatus;
use App\Enum\EquivalenceStatus;
use App\Enum\LogLevel;
use App\Enum\UserRole;
use App\Form\UserType;
use App\Repository\ArreteRepository;
use App\Repository\DiplomeObtenuRepository;
use App\Repository\DiplomeRepository;
use App\Repository\EquivalenceRepository;
use App\Repository\EtablissementRepository;
use App\Repository\PaysRepository;
use App\Repository\UserRepository;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Knp\Component\Pager\PaginatorInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/admin')]
#[IsGranted(UserRole::Admin->value)]
class AdminController extends AbstractController
{
    private const int LATEST_USERS_LIMIT = 5;

    public function __construct(
        #[Autowire('%app.pagination_limit%')]
        private readonly int $paginationLimit = 20,
        #[Autowire('%app.logs_tail_lines%')]
        private readonly int $logsTailLines = 1000,
        #[Autowire('%app.logs_tail_bytes%')]
        private readonly int $logsTailBytes = 262144,
        #[Autowire('%app.logs_display_limit%')]
        private readonly int $logsDisplayLimit = 300,
    ) {
    }

    #[Route('/', name: 'admin_dashboard', methods: ['GET'])]
    public function dashboard(UserRepository $userRepository): Response
    {
        $totalUsers = $userRepository->count([]);
        $totalAgents = $userRepository->countByRole(UserRole::Agent);
        $totalCommission = $userRepository->countByRole(UserRole::Commission);
        $totalAdmins = $userRepository->countByRole(UserRole::Admin);

        $latestUsers = $userRepository->findBy([], ['createdAt' => 'DESC'], self::LATEST_USERS_LIMIT);

        return $this->render('admin/dashboard.html.twig', [
            'totalUsers' => $totalUsers,
            'totalAgents' => $totalAgents,
            'totalCommission' => $totalCommission,
            'totalAdmins' => $totalAdmins,
            'latestUsers' => $latestUsers,
        ]);
    }

    #[Route('/users', name: 'admin_users', methods: ['GET'])]
    public function users(
        UserRepository $userRepository,
        PaginatorInterface $paginator,
        Request $request
    ): Response {
        $page = max(1, $request->query->getInt('page', 1));
        $queryBuilder = $userRepository->createPaginatedWithEtablissementQueryBuilder();
        $pagination = $paginator->paginate($queryBuilder, $page, $this->paginationLimit);

        return $this->render('admin/users.html.twig', [
            'pagination' => $pagination,
        ]);
    }

    #[Route('/user/new', name: 'admin_user_new', methods: ['GET', 'POST'])]
    public function newUser(
        Request $request,
        EntityManagerInterface $em,
        UserPasswordHasherInterface $passwordHasher,
        LoggerInterface $logger
    ): Response {
        $user = new User();
        $form = $this->createForm(UserType::class, $user, [
            'is_edit' => false,
            'can_grant_super_admin' => $this->isGranted(UserRole::SuperAdmin->value),
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $plainPassword = (string) $form->get('plainPassword')->getData();
            $user->setPassword($passwordHasher->hashPassword($user, $plainPassword));
            $user->setIsVerified(true);
            $user->setVerifiedAt(new \DateTimeImmutable());

            $em->persist($user);
            $em->flush();

            $logger->info('Nouvel utilisateur créé par admin', [
                'admin' => $this->getUser()?->getUserIdentifier(),
                'new_user' => $user->getEmail(),
            ]);
            $this->addFlash('success', sprintf('Utilisateur %s créé.', $user->getEmail()));

            return $this->redirectToRoute('admin_users');
        }

        return $this->render('admin/user_form.html.twig', [
            'user' => null,
            'form' => $form->createView(),
        ]);
    }

    #[Route('/user/{id}/edit', name: 'admin_user_edit', methods: ['GET', 'POST'], requirements: ['id' => '\d+'])]
    public function editUser(
        User $user,
        Request $request,
        EntityManagerInterface $em,
        UserPasswordHasherInterface $passwordHasher,
        LoggerInterface $logger
    ): Response {
        $isSuperAdmin = $this->isGranted(UserRole::SuperAdmin->value);
        $hasAdminPrivilege = in_array(UserRole::Admin->value, $user->getRoles(), true)
            || in_array(UserRole::SuperAdmin->value, $user->getRoles(), true);

        if ($hasAdminPrivilege && !$isSuperAdmin) {
            $this->addFlash('danger', 'Seul un Super Administrateur peut modifier un compte Administrateur.');
            return $this->redirectToRoute('admin_users');
        }

        $form = $this->createForm(UserType::class, $user, [
            'is_edit' => true,
            'can_grant_super_admin' => $isSuperAdmin,
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $plainPassword = (string) ($form->get('plainPassword')->getData() ?? '');
            if ($plainPassword !== '') {
                $user->setPassword($passwordHasher->hashPassword($user, $plainPassword));
            }

            $em->flush();
            $logger->info('Utilisateur modifié par admin', [
                'admin' => $this->getUser()?->getUserIdentifier(),
                'edited_user' => $user->getUserIdentifier(),
            ]);
            $this->addFlash('success', 'Utilisateur mis à jour.');

            return $this->redirectToRoute('admin_users');
        }

        return $this->render('admin/user_form.html.twig', [
            'user' => $user,
            'form' => $form->createView(),
        ]);
    }

    #[Route('/user/{id}/delete', name: 'admin_user_delete', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function deleteUser(
        int $id,
        Request $request,
        UserRepository $userRepository,
        EquivalenceRepository $equivalenceRepository,
        DiplomeObtenuRepository $diplomeObtenuRepository,
        EntityManagerInterface $em,
        LoggerInterface $logger
    ): Response {
        $user = $userRepository->find($id);
        if ($user === null) {
            $this->addFlash('danger', 'Utilisateur introuvable.');
            return $this->redirectToRoute('admin_users');
        }

        if (!$this->isCsrfTokenValid('delete_user_' . $user->getId(), (string) $request->request->get('_token'))) {
            $this->addFlash('danger', 'Token CSRF invalide.');
            return $this->redirectToRoute('admin_users');
        }

        $currentUser = $this->getUser();
        if ($currentUser instanceof User && $user->getId() === $currentUser->getId()) {
            $this->addFlash('danger', 'Vous ne pouvez pas vous supprimer vous-même.');
            return $this->redirectToRoute('admin_users');
        }

        $targetIsAdmin = in_array(UserRole::Admin->value, $user->getRoles(), true)
            || in_array(UserRole::SuperAdmin->value, $user->getRoles(), true);

        if ($targetIsAdmin && !$this->isGranted(UserRole::SuperAdmin->value)) {
            $this->addFlash('danger', 'Seul un Super Administrateur peut supprimer un compte Administrateur.');
            return $this->redirectToRoute('admin_users');
        }

        $linkedEquivalences = $equivalenceRepository->count(['user' => $user]);
        $linkedGraduates = $diplomeObtenuRepository->count(['soumisPar' => $user]);
        if ($linkedEquivalences > 0 || $linkedGraduates > 0) {
            $this->addFlash(
                'warning',
                sprintf(
                    'Impossible de supprimer %s : ce compte est rattaché à %d dossier(s) ou enregistrement(s) officiel(s) conservés pour la traçabilité d’audit.',
                    $user->getUserIdentifier(),
                    $linkedEquivalences + $linkedGraduates
                )
            );
            return $this->redirectToRoute('admin_users');
        }

        $email = $user->getUserIdentifier();

        try {
            $em->remove($user);
            $em->flush();

            $logger->warning('Utilisateur supprimé par admin', [
                'admin' => $this->getUser()?->getUserIdentifier(),
                'deleted_user' => $email,
            ]);
            $this->addFlash('success', "Utilisateur $email supprimé.");
        } catch (ForeignKeyConstraintViolationException $e) {
            $logger->warning('Suppression utilisateur refusée (contrainte d’audit)', [
                'user_id' => $id,
                'error' => $e->getMessage(),
            ]);
            $this->addFlash(
                'warning',
                sprintf('Impossible de supprimer %s car ce compte figure dans l’historique de validation des diplômes ou dossiers.', $email)
            );
        } catch (\Throwable $e) {
            $logger->error('Erreur suppression utilisateur', ['user_id' => $id, 'error' => $e->getMessage()]);
            $this->addFlash('danger', 'Une erreur technique est survenue lors de la suppression du compte.');
        }

        return $this->redirectToRoute('admin_users');
    }

    #[Route('/logs', name: 'admin_logs', methods: ['GET'])]
    #[IsGranted(UserRole::SuperAdmin->value)]
    public function logs(Request $request): Response
    {
        $env = (string) $this->getParameter('kernel.environment');
        $logFile = rtrim((string) $this->getParameter('kernel.logs_dir'), '/\\') . DIRECTORY_SEPARATOR . $env . '.log';

        $allowedLevels = LogLevel::values();
        $levelFilter = mb_strtoupper(trim((string) $request->query->get('level', '')), 'UTF-8');
        if (!in_array($levelFilter, $allowedLevels, true)) {
            $levelFilter = '';
        }

        $searchQuery = trim((string) $request->query->get('q', ''));
        $lines = $this->tailLogFile($logFile, $this->logsTailLines, $this->logsTailBytes);

        if ($levelFilter !== '' || $searchQuery !== '') {
            $lines = array_values(array_filter(
                $lines,
                static function (string $line) use ($levelFilter, $searchQuery): bool {
                    if ($levelFilter !== '' && !str_contains(mb_strtoupper($line, 'UTF-8'), '.' . $levelFilter . ':')) {
                        return false;
                    }
                    if ($searchQuery !== '' && mb_stripos($line, $searchQuery, 0, 'UTF-8') === false) {
                        return false;
                    }
                    return true;
                }
            ));
        }

        $sanitizedLines = array_map(
            fn(string $line): string => $this->redactSensitiveLogLine($line),
            array_slice($lines, 0, $this->logsDisplayLimit)
        );

        return $this->render('admin/logs.html.twig', [
            'logs' => $sanitizedLines,
            'currentLevel' => $levelFilter,
            'searchQuery' => $searchQuery,
            'environment' => $env,
            'allowedLevels' => $allowedLevels,
        ]);
    }

    private function redactSensitiveLogLine(string $line): string
    {
        $redacted = preg_replace(
            '/([a-z0-9+.\-]+:\/\/[^:\s\/]+:)([^@\s]+)(@)/i',
            '$1[REDACTED]$3',
            $line
        ) ?? $line;

        return preg_replace(
            '/("?(?:password|plainPassword|passphrase|secret|token|_csrf_token|authorization|dsn)"?\s*[:=]\s*"?)([^",\s\}]+)/i',
            '$1[REDACTED]',
            $redacted
        ) ?? $redacted;
    }

    #[Route('/statistics', name: 'admin_statistics', methods: ['GET'])]
    public function statistics(
        UserRepository $userRepository,
        EquivalenceRepository $equivalenceRepository,
        DiplomeRepository $diplomeRepository,
        EtablissementRepository $etablissementRepository,
        PaysRepository $paysRepository,
        ArreteRepository $arreteRepository
    ): Response {
        $byStatus = $equivalenceRepository->countAllByStatus();
        $totalDossiers = array_sum($byStatus);

        $stats = [
            'users' => $userRepository->count([]),
            'candidats' => $userRepository->countByRole(UserRole::Candidat),
            'etablissements_users' => $userRepository->countByRole(UserRole::Etablissement),
            'agents' => $userRepository->countByRole(UserRole::Agent),
            'commission' => $userRepository->countByRole(UserRole::Commission),
            'admins' => $userRepository->countByRole(UserRole::Admin),
            'dossiers_total' => $totalDossiers,
            'dossiers_by_status' => $byStatus,
            'dossiers_approved' => $byStatus[EquivalenceStatus::Approved->value] ?? 0,
            'dossiers_rejected' => $byStatus[EquivalenceStatus::Rejected->value] ?? 0,
            'diplomes_total' => $diplomeRepository->count([]),
            'diplomes_approved' => $diplomeRepository->count(['validationStatus' => DiplomeValidationStatus::Approved->value]),
            'diplomes_pending' => $diplomeRepository->count(['validationStatus' => DiplomeValidationStatus::Pending->value]),
            'etablissements_total' => $etablissementRepository->count([]),
            'pays_total' => $paysRepository->count([]),
            'arretes_total' => $arreteRepository->count([]),
        ];

        return $this->render('admin/statistics.html.twig', [
            'stats' => $stats,
        ]);
    }

    /**
     * @return string[]
     */
    private function tailLogFile(string $logFile, int $maxLines, int $maxBytes): array
    {
        if (!is_file($logFile) || !is_readable($logFile)) {
            return [];
        }

        $fileSize = filesize($logFile);
        if ($fileSize === false || $fileSize === 0) {
            return [];
        }

        $fp = fopen($logFile, 'rb');
        if ($fp === false) {
            return [];
        }

        try {
            $offset = max(0, $fileSize - $maxBytes);
            fseek($fp, $offset);
            $chunk = fread($fp, $maxBytes);
            if ($chunk === false || $chunk === '') {
                return [];
            }

            if ($offset > 0) {
                $firstNewline = strpos($chunk, "\n");
                if ($firstNewline !== false) {
                    $chunk = substr($chunk, $firstNewline + 1);
                }
            }

            $lines = array_filter(explode("\n", trim($chunk)), static fn(string $line): bool => $line !== '');
            $lines = array_reverse($lines);

            return array_slice($lines, 0, $maxLines);
        } finally {
            fclose($fp);
        }
    }
}
