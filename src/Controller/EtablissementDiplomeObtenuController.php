<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Diplome;
use App\Entity\DiplomeObtenu;
use App\Entity\Etablissement;
use App\Entity\User;
use App\Enum\UserRole;
use App\Form\DiplomeObtenuImportType;
use App\Form\DiplomeObtenuType;
use App\Repository\DiplomeObtenuRepository;
use App\Repository\DiplomeRepository;
use App\Service\DiplomeObtenuCsvImporter;
use Doctrine\ORM\EntityManagerInterface;
use Knp\Component\Pager\PaginatorInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/etablissement/diplomes-obtenus')]
#[IsGranted(UserRole::Etablissement->value)]
final class EtablissementDiplomeObtenuController extends AbstractController
{
    public function __construct(
        #[Autowire('%app.pagination_limit%')]
        private readonly int $paginationLimit = 20,
        #[Autowire('%app.csv_import_max_bytes%')]
        private readonly int $csvImportMaxBytes = 5242880,
    ) {
    }

    #[Route('/', name: 'etablissement_diplome_obtenu_index', methods: ['GET'])]
    public function index(
        Request $request,
        DiplomeObtenuRepository $repository,
        PaginatorInterface $paginator
    ): Response {
        $user = $this->getAuthenticatedUser();
        $search = trim((string) $request->query->get('search', ''));
        $etablissement = $user->getEtablissement();
        $isAdmin = $this->isGranted(UserRole::Admin->value);

        if ($etablissement === null && !$isAdmin) {
            $this->addFlash('warning', 'Aucun établissement n’est associé à votre compte.');
            return $this->render('etablissement/diplome_obtenu_list.html.twig', [
                'diplomeObtenus' => [],
                'search' => $search,
            ]);
        }

        $qb = $repository->createForEtablissementQueryBuilder(
            $isAdmin ? null : $etablissement,
            $search
        );

        $pagination = $paginator->paginate(
            $qb,
            max(1, $request->query->getInt('page', 1)),
            $this->paginationLimit
        );

        return $this->render('etablissement/diplome_obtenu_list.html.twig', [
            'diplomeObtenus' => $pagination,
            'search' => $search,
        ]);
    }

    #[Route('/import', name: 'etablissement_diplome_obtenu_import', methods: ['GET', 'POST'])]
    public function import(
        Request $request,
        DiplomeRepository $diplomeRepository,
        DiplomeObtenuCsvImporter $csvImporter,
        LoggerInterface $logger
    ): Response {
        $user = $this->getAuthenticatedUser();
        $etablissement = $user->getEtablissement();
        $isAdmin = $this->isGranted(UserRole::Admin->value);

        if ($etablissement === null && !$isAdmin) {
            $this->addFlash('warning', 'Aucun établissement n’est rattaché à votre compte.');
            return $this->redirectToRoute('etablissement_diplome_obtenu_index');
        }

        $scopedEtablissement = $isAdmin ? null : $etablissement;
        $form = $this->createForm(DiplomeObtenuImportType::class, null, [
            'etablissement' => $scopedEtablissement,
            'max_size_bytes' => $this->csvImportMaxBytes,
        ]);
        $form->handleRequest($request);

        $report = null;

        if ($form->isSubmitted() && $form->isValid()) {
            /** @var Diplome|null $defaultDiplome */
            $defaultDiplome = $form->get('diplome')->getData();
            /** @var UploadedFile|null $csvFile */
            $csvFile = $form->get('csvFile')->getData();

            if ($defaultDiplome instanceof Diplome && !$this->isDiplomaAllowedForUser($defaultDiplome, $etablissement)) {
                $this->addFlash('danger', 'Diplôme par défaut non autorisé pour votre établissement.');
            } elseif ($csvFile instanceof UploadedFile && $csvFile->isValid()) {
                $rawBytes = file_get_contents($csvFile->getPathname());
                if ($rawBytes === false) {
                    $this->addFlash('danger', 'Impossible de lire le fichier CSV téléversé.');
                } else {
                    $allowedDiplomes = $diplomeRepository->findSelectableForObtenu($scopedEtablissement);
                    $report = $csvImporter->importCsvContent($rawBytes, $user, $defaultDiplome, $allowedDiplomes);

                    $logger->info('Import CSV de diplômés certifiés exécuté', [
                        'user' => $user->getUserIdentifier(),
                        'imported' => $report['imported'],
                        'duplicates' => $report['skippedDuplicates'],
                        'errors' => count($report['errors']),
                    ]);

                    if ($report['imported'] > 0) {
                        $this->addFlash(
                            'success',
                            sprintf('%d diplômé(s) certifié(s) importé(s) avec succès dans le registre officiel.', $report['imported'])
                        );
                    } elseif ($report['errors'] === [] && $report['skippedDuplicates'] > 0) {
                        $this->addFlash('info', 'Aucun nouveau diplômé ajouté (toutes les lignes figuraient déjà dans le registre).');
                    }
                }
            }
        }

        return $this->render('etablissement/diplome_obtenu_import.html.twig', [
            'form' => $form->createView(),
            'report' => $report,
        ]);
    }

    #[Route('/import-modele', name: 'etablissement_diplome_obtenu_import_template', methods: ['GET'])]
    public function downloadImportTemplate(DiplomeObtenuCsvImporter $csvImporter): Response
    {
        $response = new Response($csvImporter->generateSampleCsv());
        $response->headers->set('Content-Type', 'text/csv; charset=UTF-8');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set(
            'Content-Disposition',
            $response->headers->makeDisposition(
                ResponseHeaderBag::DISPOSITION_ATTACHMENT,
                'modele_diplomes_certifies_cneat.csv'
            )
        );

        return $response;
    }

    #[Route('/new', name: 'etablissement_diplome_obtenu_new', methods: ['GET', 'POST'])]
    public function new(
        Request $request,
        EntityManagerInterface $em,
        LoggerInterface $logger
    ): Response {
        $user = $this->getAuthenticatedUser();
        $etablissement = $user->getEtablissement();
        $isAdmin = $this->isGranted(UserRole::Admin->value);

        if ($etablissement === null && !$isAdmin) {
            $this->addFlash('warning', 'Aucun établissement n’est rattaché à votre compte.');
            return $this->redirectToRoute('etablissement_diplome_obtenu_index');
        }

        $diplomeObtenu = new DiplomeObtenu();
        $diplomeObtenu->setSoumisPar($user);

        $form = $this->createForm(DiplomeObtenuType::class, $diplomeObtenu, [
            'etablissement' => $isAdmin ? null : $etablissement,
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            if (!$this->isDiplomaAllowedForUser($diplomeObtenu->getDiplome(), $etablissement)) {
                $this->addFlash('danger', 'Vous ne pouvez certifier des diplômés que pour les diplômes de votre établissement.');
                return $this->render('etablissement/diplome_obtenu_form.html.twig', [
                    'form' => $form->createView(),
                    'isEdit' => false,
                ]);
            }

            $em->persist($diplomeObtenu);
            $em->flush();

            $logger->info('Diplômé certifié ajouté par établissement', [
                'id' => $diplomeObtenu->getId(),
                'user' => $user->getUserIdentifier(),
            ]);
            $this->addFlash('success', 'Le diplômé a été enregistré dans le registre officiel.');

            return $this->redirectToRoute('etablissement_diplome_obtenu_index');
        }

        return $this->render('etablissement/diplome_obtenu_form.html.twig', [
            'form' => $form->createView(),
            'isEdit' => false,
        ]);
    }

    #[Route('/{id}/edit', name: 'etablissement_diplome_obtenu_edit', methods: ['GET', 'POST'], requirements: ['id' => '\d+'])]
    public function edit(
        DiplomeObtenu $diplomeObtenu,
        Request $request,
        EntityManagerInterface $em,
        LoggerInterface $logger
    ): Response {
        $user = $this->getAuthenticatedUser();
        $etablissement = $user->getEtablissement();

        if (!$this->canManageEntry($diplomeObtenu, $user, $etablissement)) {
            throw $this->createAccessDeniedException('Vous n’avez pas accès à cet enregistrement.');
        }

        $form = $this->createForm(DiplomeObtenuType::class, $diplomeObtenu, [
            'etablissement' => $this->isGranted(UserRole::Admin->value) ? null : $etablissement,
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            if (!$this->isDiplomaAllowedForUser($diplomeObtenu->getDiplome(), $etablissement)) {
                $this->addFlash('danger', 'Diplôme non autorisé pour votre établissement.');
                return $this->render('etablissement/diplome_obtenu_form.html.twig', [
                    'form' => $form->createView(),
                    'isEdit' => true,
                ]);
            }

            $em->flush();
            $logger->info('Diplômé certifié modifié', [
                'id' => $diplomeObtenu->getId(),
                'user' => $user->getUserIdentifier(),
            ]);
            $this->addFlash('success', 'Les informations du diplômé ont été mises à jour.');

            return $this->redirectToRoute('etablissement_diplome_obtenu_index');
        }

        return $this->render('etablissement/diplome_obtenu_form.html.twig', [
            'form' => $form->createView(),
            'isEdit' => true,
        ]);
    }

    #[Route('/{id}/delete', name: 'etablissement_diplome_obtenu_delete', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function delete(
        DiplomeObtenu $diplomeObtenu,
        Request $request,
        EntityManagerInterface $em,
        LoggerInterface $logger
    ): Response {
        $user = $this->getAuthenticatedUser();
        $etablissement = $user->getEtablissement();

        if (!$this->canManageEntry($diplomeObtenu, $user, $etablissement)) {
            throw $this->createAccessDeniedException('Action non autorisée.');
        }

        if (!$this->isCsrfTokenValid('delete_diplome_obtenu_' . $diplomeObtenu->getId(), (string) $request->request->get('_token'))) {
            $this->addFlash('danger', 'Token CSRF invalide.');
            return $this->redirectToRoute('etablissement_diplome_obtenu_index');
        }

        $id = $diplomeObtenu->getId();
        $em->remove($diplomeObtenu);
        $em->flush();

        $logger->info('Diplômé certifié supprimé', [
            'id' => $id,
            'user' => $user->getUserIdentifier(),
        ]);
        $this->addFlash('success', 'L’enregistrement du diplômé a été supprimé.');

        return $this->redirectToRoute('etablissement_diplome_obtenu_index');
    }

    private function getAuthenticatedUser(): User
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            throw $this->createAccessDeniedException('Utilisateur non authentifié.');
        }

        return $user;
    }

    private function isDiplomaAllowedForUser(?Diplome $diplome, ?Etablissement $etablissement): bool
    {
        if ($this->isGranted(UserRole::Admin->value)) {
            return $diplome !== null;
        }
        if ($diplome === null || $etablissement === null) {
            return false;
        }

        return $diplome->getEtablissement()?->getId() === $etablissement->getId()
            || $diplome->getEtablissementSource()?->getId() === $etablissement->getId();
    }

    private function canManageEntry(DiplomeObtenu $entry, User $user, ?Etablissement $etablissement): bool
    {
        if ($this->isGranted(UserRole::Admin->value)) {
            return true;
        }

        if ($entry->getSoumisPar()?->getId() === $user->getId()) {
            return true;
        }

        return $this->isDiplomaAllowedForUser($entry->getDiplome(), $etablissement);
    }
}
