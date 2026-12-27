<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Arrete;
use App\Entity\Equivalence;
use App\Enum\EquivalenceStatus;
use App\Enum\UserRole;
use App\Form\ArreteType;
use App\Repository\ArreteRepository;
use App\Repository\EquivalenceRepository;
use App\Service\PdfGenerator;
use Doctrine\ORM\EntityManagerInterface;
use Knp\Component\Pager\PaginatorInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/admin/arretes')]
#[IsGranted(UserRole::Admin->value)]
class ArreteController extends AbstractController
{
    public function __construct(
        #[Autowire('%app.pagination_limit%')]
        private readonly int $paginationLimit = 20,
    ) {
    }

    #[Route('/', name: 'admin_arrete_index', methods: ['GET'])]
    public function index(
        Request $request,
        ArreteRepository $repository,
        PaginatorInterface $paginator
    ): Response {
        $search = trim((string) $request->query->get('search', ''));
        $qb = $repository->createSearchQueryBuilder($search);

        $pagination = $paginator->paginate(
            $qb,
            max(1, $request->query->getInt('page', 1)),
            $this->paginationLimit
        );

        return $this->render('admin/arrete/index.html.twig', [
            'arretes' => $pagination,
            'search' => $search,
        ]);
    }

    #[Route('/new/{equivalence_id}', name: 'admin_arrete_new', methods: ['GET', 'POST'], defaults: ['equivalence_id' => null], requirements: ['equivalence_id' => '\d+'])]
    public function new(
        Request $request,
        EntityManagerInterface $em,
        ArreteRepository $arreteRepository,
        EquivalenceRepository $equivalenceRepository,
        LoggerInterface $logger,
        ?int $equivalence_id = null
    ): Response {
        $arrete = new Arrete();
        $arrete->setDateArrete(new \DateTimeImmutable('today'));
        $preselectedEquivalence = null;

        if ($equivalence_id !== null) {
            $equivalence = $equivalenceRepository->find($equivalence_id);
            if ($equivalence === null) {
                $this->addFlash('warning', 'Le dossier d’équivalence demandé est introuvable.');
                return $this->redirectToRoute('admin_arrete_index');
            }
            if ($equivalence->getArrete() !== null) {
                $this->addFlash('info', 'Un arrêté existe déjà pour ce dossier.');
                return $this->redirectToRoute('admin_arrete_show', ['id' => $equivalence->getArrete()->getId()]);
            }
            if ($equivalence->getStatus() !== EquivalenceStatus::Approved->value) {
                $this->addFlash('warning', 'Un arrêté officiel ne peut être généré que pour un dossier approuvé.');
                return $this->redirectToRoute('equivalence_show', ['id' => $equivalence->getId()]);
            }

            $preselectedEquivalence = $equivalence;
            $arrete->setEquivalence($equivalence);
            $arrete->setTitre(sprintf(
                'Arrêté portant équivalence du diplôme de %s %s',
                $equivalence->getNom(),
                $equivalence->getPrenom()
            ));
        }

        $form = $this->createForm(ArreteType::class, $arrete, [
            'is_edit' => false,
            'current_equivalence' => $preselectedEquivalence,
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $selectedEquivalence = $arrete->getEquivalence();
            if ($selectedEquivalence === null || $selectedEquivalence->getStatus() !== EquivalenceStatus::Approved->value) {
                $this->addFlash('danger', 'Le dossier sélectionné doit être au statut approuvé.');
                return $this->render('admin/arrete/form.html.twig', [
                    'form' => $form->createView(),
                    'arrete' => $arrete,
                ]);
            }
            if ($selectedEquivalence->getArrete() !== null) {
                $this->addFlash('danger', 'Un arrêté existe déjà pour ce dossier.');
                return $this->redirectToRoute('admin_arrete_show', ['id' => $selectedEquivalence->getArrete()->getId()]);
            }

            $year = (int) ($arrete->getDateArrete()?->format('Y') ?? date('Y'));
            $arrete->setNumeroArrete($arreteRepository->getNextNumero($year));

            try {
                $em->persist($arrete);
                $em->flush();
                $this->addFlash('success', sprintf('Arrêté n° %s enregistré avec succès.', $arrete->getNumeroArrete()));
                $logger->info('Arrêté créé', ['id' => $arrete->getId(), 'numero' => $arrete->getNumeroArrete()]);
                return $this->redirectToRoute('admin_arrete_show', ['id' => $arrete->getId()]);
            } catch (\Throwable $e) {
                $logger->error('Erreur création arrêté', ['error' => $e->getMessage()]);
                $this->addFlash('danger', 'Erreur lors de l’enregistrement.');
            }
        }

        return $this->render('admin/arrete/form.html.twig', [
            'form' => $form->createView(),
            'arrete' => $arrete,
        ]);
    }

    #[Route('/{id}', name: 'admin_arrete_show', methods: ['GET'], requirements: ['id' => '\d+'])]
    public function show(int $id, ArreteRepository $repository): Response
    {
        $arrete = $repository->find($id);
        if ($arrete === null) {
            throw $this->createNotFoundException('Arrêté introuvable.');
        }

        return $this->render('admin/arrete/show.html.twig', [
            'arrete' => $arrete,
        ]);
    }

    #[Route('/{id}/pdf', name: 'admin_arrete_pdf', methods: ['GET'], requirements: ['id' => '\d+'])]
    public function pdf(int $id, Request $request, ArreteRepository $repository, PdfGenerator $pdfGenerator, LoggerInterface $logger): Response
    {
        $arrete = $repository->find($id);
        if ($arrete === null) {
            throw $this->createNotFoundException('Arrêté introuvable.');
        }

        try {
            $forceRegenerate = $request->query->getBoolean('recalculate', false);
            return $pdfGenerator->generateArreteFromArrete($arrete, $forceRegenerate);
        } catch (\Throwable $e) {
            $logger->error('Erreur génération PDF/A scellé', ['error' => $e->getMessage()]);
            $this->addFlash('danger', 'Impossible de générer le PDF/A scellé.');
            return $this->redirectToRoute('admin_arrete_show', ['id' => $arrete->getId()]);
        }
    }

    #[Route('/{id}/edit', name: 'admin_arrete_edit', methods: ['GET', 'POST'], requirements: ['id' => '\d+'])]
    public function edit(
        int $id,
        Request $request,
        ArreteRepository $repository,
        EntityManagerInterface $em,
        PdfGenerator $pdfGenerator,
        LoggerInterface $logger
    ): Response {
        $arrete = $repository->find($id);
        if ($arrete === null) {
            throw $this->createNotFoundException('Arrêté introuvable.');
        }

        $originalEquivalence = $arrete->getEquivalence();
        $form = $this->createForm(ArreteType::class, $arrete, [
            'is_edit' => true,
            'current_equivalence' => $originalEquivalence,
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $arrete->setEquivalence($originalEquivalence);

            try {
                $pdfGenerator->deleteArchivedFile($arrete);
                $arrete->clearSeal();

                $em->flush();
                $this->addFlash('success', 'Arrêté modifié. Le cachet électronique sera régénéré au prochain téléchargement PDF.');
                $logger->info('Arrêté modifié', ['id' => $arrete->getId(), 'user' => $this->getUser()?->getUserIdentifier()]);
                return $this->redirectToRoute('admin_arrete_show', ['id' => $arrete->getId()]);
            } catch (\Throwable $e) {
                $logger->error('Erreur modification arrêté', ['error' => $e->getMessage()]);
                $this->addFlash('danger', 'Erreur lors de la modification.');
            }
        }

        return $this->render('admin/arrete/form.html.twig', [
            'form' => $form->createView(),
            'arrete' => $arrete,
        ]);
    }

    #[Route('/{id}/delete', name: 'admin_arrete_delete', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function delete(
        int $id,
        Request $request,
        ArreteRepository $repository,
        EntityManagerInterface $em,
        PdfGenerator $pdfGenerator,
        LoggerInterface $logger
    ): Response {
        $arrete = $repository->find($id);
        if ($arrete === null) {
            $this->addFlash('danger', 'Arrêté introuvable.');
            return $this->redirectToRoute('admin_arrete_index');
        }

        if (!$this->isCsrfTokenValid('delete' . $arrete->getId(), (string) $request->request->get('_token'))) {
            $this->addFlash('danger', 'Token CSRF invalide.');
            return $this->redirectToRoute('admin_arrete_index');
        }

        try {
            $removedId = $arrete->getId();
            $pdfGenerator->deleteArchivedFile($arrete);
            $em->remove($arrete);
            $em->flush();
            $this->addFlash('success', 'Arrêté supprimé.');
            $logger->info('Arrêté supprimé', ['id' => $removedId, 'user' => $this->getUser()?->getUserIdentifier()]);
        } catch (\Throwable $e) {
            $logger->error('Erreur suppression arrêté', ['error' => $e->getMessage()]);
            $this->addFlash('danger', 'Erreur lors de la suppression.');
        }

        return $this->redirectToRoute('admin_arrete_index');
    }

    #[Route('/equivalence/{id}/redirect', name: 'admin_arrete_by_equivalence', methods: ['GET'], requirements: ['id' => '\d+'])]
    public function redirectByEquivalence(Equivalence $equivalence, ArreteRepository $repository): RedirectResponse
    {
        $arrete = $repository->findOneBy(['equivalence' => $equivalence]);

        if ($arrete === null) {
            return $this->redirectToRoute('admin_arrete_new', ['equivalence_id' => $equivalence->getId()]);
        }

        return $this->redirectToRoute('admin_arrete_show', ['id' => $arrete->getId()]);
    }
}
