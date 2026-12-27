<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Etablissement;
use App\Enum\UserRole;
use App\Form\EtablissementType;
use App\Repository\DiplomeRepository;
use App\Repository\EtablissementRepository;
use App\Repository\PaysRepository;
use Doctrine\ORM\EntityManagerInterface;
use Knp\Component\Pager\PaginatorInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/admin/etablissements')]
#[IsGranted(UserRole::Admin->value)]
class EtablissementController extends AbstractController
{
    public function __construct(
        #[Autowire('%app.pagination_limit%')]
        private readonly int $paginationLimit = 20,
    ) {
    }

    #[Route('/', name: 'admin_etablissement_index', methods: ['GET'])]
    public function index(
        Request $request,
        EtablissementRepository $repository,
        DiplomeRepository $diplomeRepository,
        PaysRepository $paysRepository,
        PaginatorInterface $paginator
    ): Response {
        $search = trim((string) $request->query->get('search', ''));
        $paysId = $request->query->get('pays');
        $paysIdStr = $paysId !== null ? (string) $paysId : null;

        $qb = $repository->createAdminSearchQueryBuilder($search, $paysIdStr);

        $pagination = $paginator->paginate(
            $qb,
            max(1, $request->query->getInt('page', 1)),
            $this->paginationLimit
        );

        $stats = [
            'total' => $pagination->getTotalItemCount(),
            'pays' => $repository->countDistinctPays(),
            'diplomes' => $diplomeRepository->count([]),
        ];

        return $this->render('admin/etablissement/index.html.twig', [
            'etablissements' => $pagination,
            'stats' => $stats,
            'search' => $search,
            'currentPays' => $paysIdStr,
            'paysList' => $paysRepository->findAllOrderedByNomFr(),
        ]);
    }

    #[Route('/new', name: 'admin_etablissement_new', methods: ['GET', 'POST'])]
    public function new(Request $request, EntityManagerInterface $em): Response
    {
        $etablissement = new Etablissement();
        $form = $this->createForm(EtablissementType::class, $etablissement);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $em->persist($etablissement);
            $em->flush();

            $this->addFlash('success', 'Établissement créé.');
            return $this->redirectToRoute('admin_etablissement_index');
        }

        return $this->render('admin/etablissement/new.html.twig', [
            'form' => $form->createView(),
        ]);
    }

    #[Route('/{id}/edit', name: 'admin_etablissement_edit', methods: ['GET', 'POST'], requirements: ['id' => '\d+'])]
    public function edit(
        Etablissement $etablissement,
        Request $request,
        EntityManagerInterface $em
    ): Response {
        $form = $this->createForm(EtablissementType::class, $etablissement);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $em->flush();

            $this->addFlash('success', 'Établissement modifié.');
            return $this->redirectToRoute('admin_etablissement_index');
        }

        return $this->render('admin/etablissement/edit.html.twig', [
            'form' => $form->createView(),
            'etablissement' => $etablissement,
        ]);
    }

    #[Route('/{id}/delete', name: 'admin_etablissement_delete', methods: ['POST'], requirements: ['id' => '\d+'])]
    #[IsGranted(UserRole::SuperAdmin->value)]
    public function delete(
        Request $request,
        Etablissement $etablissement,
        EntityManagerInterface $em
    ): Response {
        if (!$this->isCsrfTokenValid('delete_etablissement_' . $etablissement->getId(), (string) $request->request->get('_token'))) {
            $this->addFlash('danger', 'Token CSRF invalide.');
            return $this->redirectToRoute('admin_etablissement_index');
        }

        if ($etablissement->getDiplomes()->count() > 0) {
            $this->addFlash('warning', 'Impossible de supprimer cet établissement car il possède des diplômes.');
            return $this->redirectToRoute('admin_etablissement_index');
        }

        $em->remove($etablissement);
        $em->flush();

        $this->addFlash('success', 'Établissement supprimé.');
        return $this->redirectToRoute('admin_etablissement_index');
    }
}
