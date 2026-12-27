<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Pays;
use App\Enum\UserRole;
use App\Form\PaysType;
use App\Repository\PaysRepository;
use Doctrine\ORM\EntityManagerInterface;
use Knp\Component\Pager\PaginatorInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/admin/pays', name: 'admin_pays_')]
#[IsGranted(UserRole::Admin->value)]
final class PaysController extends AbstractController
{
    public function __construct(
        #[Autowire('%app.pagination_limit%')]
        private readonly int $paginationLimit = 20,
    ) {
    }

    #[Route('/', name: 'index', methods: ['GET'])]
    public function index(
        Request $request,
        PaysRepository $paysRepository,
        PaginatorInterface $paginator
    ): Response {
        $search = trim((string) $request->query->get('search', ''));
        $qb = $paysRepository->createSearchQueryBuilder($search);

        $pagination = $paginator->paginate(
            $qb,
            max(1, $request->query->getInt('page', 1)),
            $this->paginationLimit
        );

        return $this->render('admin/pays/index.html.twig', [
            'pays' => $pagination,
            'search' => $search,
        ]);
    }

    #[Route('/new', name: 'new', methods: ['GET', 'POST'])]
    public function new(Request $request, EntityManagerInterface $entityManager, PaysRepository $paysRepository): Response
    {
        $pays = new Pays();
        $form = $this->createForm(PaysType::class, $pays);
        $form->handleRequest($request);

        if ($form->isSubmitted()) {
            $this->validateUniqueFields($pays, $paysRepository, $form);
            if ($form->isValid()) {
                $entityManager->persist($pays);
                $entityManager->flush();
                $this->addFlash('success', sprintf('Le pays "%s" a été créé avec succès.', $pays->getNomFrFr()));
                return $this->redirectToRoute('admin_pays_index');
            }
        }

        return $this->render('admin/pays/new.html.twig', [
            'form' => $form->createView(),
            'pays' => $pays,
        ]);
    }

    #[Route('/{id}', name: 'show', methods: ['GET'], requirements: ['id' => '\d+'])]
    public function show(Pays $pays): Response
    {
        return $this->render('admin/pays/show.html.twig', [
            'pays' => $pays,
        ]);
    }

    #[Route('/{id}/edit', name: 'edit', methods: ['GET', 'POST'], requirements: ['id' => '\d+'])]
    public function edit(Request $request, Pays $pays, EntityManagerInterface $entityManager, PaysRepository $paysRepository): Response
    {
        $form = $this->createForm(PaysType::class, $pays);
        $form->handleRequest($request);

        if ($form->isSubmitted()) {
            $this->validateUniqueFields($pays, $paysRepository, $form, $pays->getId());
            if ($form->isValid()) {
                $entityManager->flush();
                $this->addFlash('success', sprintf('Le pays "%s" a été modifié avec succès.', $pays->getNomFrFr()));
                return $this->redirectToRoute('admin_pays_show', ['id' => $pays->getId()]);
            }
        }

        return $this->render('admin/pays/edit.html.twig', [
            'form' => $form->createView(),
            'pays' => $pays,
        ]);
    }

    #[Route('/{id}/delete', name: 'delete', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function delete(Request $request, Pays $pays, EntityManagerInterface $entityManager): Response
    {
        if (!$this->isCsrfTokenValid('delete_pays_' . $pays->getId(), (string) $request->request->get('_token'))) {
            $this->addFlash('danger', 'Token CSRF invalide.');
            return $this->redirectToRoute('admin_pays_index');
        }

        if ($pays->getEtablissements()->count() > 0) {
            $this->addFlash('danger', 'Impossible de supprimer ce pays car des établissements y sont associés.');
            return $this->redirectToRoute('admin_pays_show', ['id' => $pays->getId()]);
        }

        $nomPays = $pays->getNomFrFr();
        $entityManager->remove($pays);
        $entityManager->flush();
        $this->addFlash('success', sprintf('Le pays "%s" a été supprimé.', $nomPays));
        return $this->redirectToRoute('admin_pays_index');
    }

    private function validateUniqueFields(Pays $pays, PaysRepository $repository, FormInterface $form, ?int $currentId = null): void
    {
        if ($pays->getAlpha2() !== null && $pays->getAlpha2() !== '') {
            $existingAlpha2 = $repository->findOneByAlpha2($pays->getAlpha2());
            if ($existingAlpha2 !== null && $existingAlpha2->getId() !== $currentId) {
                $form->get('alpha2')->addError(new FormError('Ce code alpha-2 existe déjà.'));
            }
        }

        if ($pays->getAlpha3() !== null && $pays->getAlpha3() !== '') {
            $existingAlpha3 = $repository->findOneByAlpha3($pays->getAlpha3());
            if ($existingAlpha3 !== null && $existingAlpha3->getId() !== $currentId) {
                $form->get('alpha3')->addError(new FormError('Ce code alpha-3 existe déjà.'));
            }
        }

        if ($pays->getCode() !== null && $pays->getCode() > 0) {
            $existingCode = $repository->findOneByCode($pays->getCode());
            if ($existingCode !== null && $existingCode->getId() !== $currentId) {
                $form->get('code')->addError(new FormError('Ce code numérique existe déjà.'));
            }
        }
    }
}
