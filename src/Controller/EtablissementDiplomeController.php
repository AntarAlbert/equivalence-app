<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Diplome;
use App\Entity\User;
use App\Enum\DiplomeValidationStatus;
use App\Enum\UserRole;
use App\Form\DiplomeType;
use App\Repository\DiplomeRepository;
use App\Security\Voter\DiplomeVoter;
use Doctrine\ORM\EntityManagerInterface;
use Knp\Component\Pager\PaginatorInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/etablissement/diplome')]
#[IsGranted(UserRole::Etablissement->value)]
class EtablissementDiplomeController extends AbstractController
{
    public function __construct(
        #[Autowire('%app.pagination_limit%')]
        private readonly int $paginationLimit = 20,
    ) {
    }

    #[Route('/', name: 'etablissement_diplome_index', methods: ['GET'])]
    public function index(
        Request $request,
        DiplomeRepository $repository,
        PaginatorInterface $paginator
    ): Response {
        $search = trim((string) $request->query->get('search', ''));
        $user = $this->getUser();

        if (!$user instanceof User) {
            throw $this->createAccessDeniedException('Utilisateur non valide.');
        }

        $etablissement = $user->getEtablissement();
        $isAdmin = $this->isGranted(UserRole::Admin->value);

        if ($etablissement === null && !$isAdmin) {
            $this->addFlash('warning', 'Aucun établissement n’est associé à votre compte. Contactez un administrateur pour rattacher votre profil.');
            return $this->render('etablissement/diplome_list.html.twig', [
                'diplomes' => [],
                'search' => $search,
                'canPropose' => false,
            ]);
        }

        $queryBuilder = $repository->createForEtablissementQueryBuilder($etablissement, $isAdmin, $search);

        $diplomes = $paginator->paginate(
            $queryBuilder,
            max(1, $request->query->getInt('page', 1)),
            $this->paginationLimit
        );

        return $this->render('etablissement/diplome_list.html.twig', [
            'diplomes' => $diplomes,
            'search' => $search,
            'canPropose' => true,
        ]);
    }

    #[Route('/new', name: 'etablissement_diplome_new', methods: ['GET', 'POST'])]
    public function new(
        Request $request,
        EntityManagerInterface $em,
        LoggerInterface $logger
    ): Response {
        $user = $this->getUser();
        if (!$user instanceof User) {
            throw $this->createAccessDeniedException('Utilisateur non valide.');
        }

        $etablissement = $user->getEtablissement();
        $isAdmin = $this->isGranted(UserRole::Admin->value);
        if ($etablissement === null && !$isAdmin) {
            $this->addFlash('warning', 'Aucun établissement n’est associé à votre compte.');
            return $this->redirectToRoute('etablissement_diplome_index');
        }

        $isLockedToEtablissement = $etablissement !== null && !$isAdmin;

        $diplome = new Diplome();
        if ($etablissement !== null) {
            $diplome->setEtablissement($etablissement);
            $diplome->setEtablissementSource($etablissement);
        }

        $diplome->setProposedBy($user);
        $diplome->setCreatedBy($user);
        $diplome->setValidationStatus(DiplomeValidationStatus::Pending->value);

        $form = $this->createForm(DiplomeType::class, $diplome, [
            'is_etablissement' => $isLockedToEtablissement,
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            if ($isLockedToEtablissement) {
                $diplome->setEtablissement($etablissement);
                $diplome->setEtablissementSource($etablissement);
            } elseif ($diplome->getEtablissementSource() === null) {
                $diplome->setEtablissementSource($diplome->getEtablissement());
            }

            try {
                $em->persist($diplome);
                $em->flush();

                $logger->info('Diplôme proposé par établissement', [
                    'diplome_id' => $diplome->getId(),
                    'titre' => $diplome->getTitre(),
                    'user' => $user->getUserIdentifier(),
                ]);

                $this->addFlash('success', 'Le diplôme a été soumis à la commission.');
                return $this->redirectToRoute('etablissement_diplome_index');
            } catch (\Throwable $e) {
                $logger->error('Erreur création diplôme établissement', ['error' => $e->getMessage()]);
                $this->addFlash('danger', 'Erreur lors de l’enregistrement.');
            }
        }

        return $this->render('etablissement/diplome_form.html.twig', [
            'form' => $form->createView(),
            'diplome' => $diplome,
            'isEdit' => false,
        ]);
    }

    #[Route('/{id}', name: 'etablissement_diplome_show', methods: ['GET'], requirements: ['id' => '\d+'])]
    public function show(Diplome $diplome): Response
    {
        $this->denyAccessUnlessGranted(DiplomeVoter::VIEW, $diplome);

        return $this->render('etablissement/diplome_show.html.twig', [
            'diplome' => $diplome,
        ]);
    }

    #[Route('/{id}/edit', name: 'etablissement_diplome_edit', methods: ['GET', 'POST'], requirements: ['id' => '\d+'])]
    public function edit(
        Request $request,
        Diplome $diplome,
        EntityManagerInterface $em,
        LoggerInterface $logger
    ): Response {
        $this->denyAccessUnlessGranted(DiplomeVoter::EDIT, $diplome);

        if ($diplome->getValidationStatus() !== DiplomeValidationStatus::Pending->value) {
            $this->addFlash('warning', 'Ce diplôme ne peut plus être modifié.');
            return $this->redirectToRoute('etablissement_diplome_index');
        }

        $user = $this->getUser();
        $isLockedToEtablissement = $user instanceof User
            && $user->getEtablissement() !== null
            && !$this->isGranted(UserRole::Admin->value);

        $form = $this->createForm(DiplomeType::class, $diplome, [
            'is_etablissement' => $isLockedToEtablissement,
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                if ($user instanceof User) {
                    $diplome->setUpdatedBy($user);
                    if ($isLockedToEtablissement && $user->getEtablissement() !== null) {
                        $diplome->setEtablissement($user->getEtablissement());
                        $diplome->setEtablissementSource($user->getEtablissement());
                    }
                }
                $diplome->setUpdatedAt(new \DateTimeImmutable());
                $em->flush();

                $logger->info('Diplôme modifié', ['id' => $diplome->getId()]);
                $this->addFlash('success', 'Diplôme modifié avec succès.');
                return $this->redirectToRoute('etablissement_diplome_index');
            } catch (\Throwable $e) {
                $logger->error('Erreur modification diplôme', [
                    'id' => $diplome->getId(),
                    'error' => $e->getMessage(),
                ]);
                $this->addFlash('danger', 'Erreur technique.');
            }
        }

        return $this->render('etablissement/diplome_form.html.twig', [
            'form' => $form->createView(),
            'diplome' => $diplome,
            'isEdit' => true,
        ]);
    }

    #[Route('/{id}/delete', name: 'etablissement_diplome_delete', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function delete(
        Request $request,
        Diplome $diplome,
        EntityManagerInterface $em,
        LoggerInterface $logger
    ): Response {
        $this->denyAccessUnlessGranted(DiplomeVoter::EDIT, $diplome);

        if (!$this->isCsrfTokenValid('delete_diplome_' . $diplome->getId(), (string) $request->request->get('_token'))) {
            $this->addFlash('danger', 'Token CSRF invalide.');
            return $this->redirectToRoute('etablissement_diplome_index');
        }

        if ($diplome->getValidationStatus() !== DiplomeValidationStatus::Pending->value) {
            $this->addFlash('warning', 'Impossible de supprimer un diplôme déjà traité.');
            return $this->redirectToRoute('etablissement_diplome_index');
        }

        try {
            $id = $diplome->getId();
            $em->remove($diplome);
            $em->flush();

            $logger->info('Diplôme supprimé', ['id' => $id]);
            $this->addFlash('success', 'Diplôme supprimé.');
        } catch (\Throwable $e) {
            $logger->error('Erreur suppression diplôme', ['error' => $e->getMessage()]);
            $this->addFlash('danger', 'Erreur lors de la suppression.');
        }

        return $this->redirectToRoute('etablissement_diplome_index');
    }
}
