<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\Diplome;
use App\Entity\Equivalence;
use App\Entity\Pays;
use App\Enum\AllowedMimeType;
use App\Enum\SituationProfessionnelle;
use App\Repository\DiplomeRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\CallbackTransformer;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

class EquivalenceType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $isEdit = (bool) $options['is_edit'];
        /** @var Equivalence|null $data */
        $data = $builder->getData();
        $currentDiplome = $data instanceof Equivalence ? $data->getDiplomeReference() : null;

        $fileConstraints = [
            new Assert\File([
                'maxSize' => '10M',
                'mimeTypes' => AllowedMimeType::values(),
                'mimeTypesMessage' => 'Veuillez téléverser un fichier PDF, JPEG ou PNG (max 10 Mo).',
            ]),
        ];

        $builder
            ->add('nom', TextType::class, [
                'label' => 'Nom',
                'attr' => ['placeholder' => 'Nom du candidat', 'class' => 'form-control text-uppercase', 'autocomplete' => 'family-name'],
            ])
            ->add('prenom', TextType::class, [
                'label' => 'Prénom',
                'attr' => ['placeholder' => 'Prénom du candidat', 'class' => 'form-control', 'autocomplete' => 'given-name'],
            ])
            ->add('dateNaissance', DateType::class, [
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'label' => 'Date de naissance',
                'required' => true,
                'attr' => ['class' => 'form-control'],
            ])
            ->add('lieuNaissance', TextType::class, [
                'label' => 'Lieu de naissance',
                'required' => false,
                'attr' => ['placeholder' => 'Ville et pays de naissance', 'class' => 'form-control'],
            ])
            ->add('email', EmailType::class, [
                'label' => 'Adresse email',
                'required' => true,
                'attr' => ['class' => 'form-control', 'autocomplete' => 'email'],
            ])
            ->add('nationalite', EntityType::class, [
                'class' => Pays::class,
                'choice_label' => 'nomFrFr',
                'placeholder' => 'Sélectionnez la nationalité',
                'label' => 'Nationalité',
                'required' => true,
                'attr' => ['class' => 'form-select'],
            ])
            ->add('cni', TextType::class, [
                'label' => 'Numéro CNI',
                'required' => false,
                'constraints' => [
                    new Assert\Length([
                        'min' => 12,
                        'max' => 12,
                        'exactMessage' => 'Le numéro CNI doit contenir exactement 12 chiffres.',
                    ]),
                    new Assert\Regex([
                        'pattern' => '/^\d{12}$/',
                        'message' => 'Le numéro CNI ne doit contenir que des chiffres (12 chiffres).',
                    ]),
                ],
                'attr' => [
                    'class' => 'form-control',
                    'placeholder' => '123456789012',
                    'maxlength' => 15,
                    'data-mask' => 'cni',
                ],
            ])
            ->add('cniDateDelivrance', DateType::class, [
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'label' => 'Date de délivrance du CNI',
                'required' => false,
                'attr' => ['class' => 'form-control'],
            ])
            ->add('cniLieuDelivrance', TextType::class, [
                'label' => 'Lieu de délivrance du CNI',
                'required' => false,
                'attr' => ['class' => 'form-control'],
            ])
            ->add('cniDateDuplicata', DateType::class, [
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'label' => 'Date du duplicata',
                'required' => false,
                'attr' => ['class' => 'form-control'],
            ])
            ->add('cniLieuDuplicata', TextType::class, [
                'label' => 'Lieu de délivrance du duplicata',
                'required' => false,
                'attr' => ['class' => 'form-control'],
            ])
            ->add('emploi', ChoiceType::class, [
                'label' => 'Situation professionnelle',
                'placeholder' => 'Sélectionnez une option',
                'choices' => SituationProfessionnelle::choices(),
                'required' => false,
                'attr' => ['class' => 'form-select'],
            ])
            ->add('matricule', TextType::class, [
                'label' => 'Matricule',
                'required' => false,
                'attr' => ['placeholder' => 'Matricule agent (facultatif)', 'class' => 'form-control'],
            ])
            ->add('diplomeReference', EntityType::class, [
                'class' => Diplome::class,
                'query_builder' => static fn(DiplomeRepository $repo) =>
                    $repo->createApprovedForCandidateFormQueryBuilder($currentDiplome),
                'choice_label' => static function (?Diplome $diplome): string {
                    if ($diplome === null) {
                        return '';
                    }
                    $etab = $diplome->getEtablissement();
                    $pays = $etab?->getPays()?->getNomFrFr();
                    return sprintf(
                        '%s - %s%s',
                        $diplome->getTitre() ?? '',
                        $etab?->getNom() ?? 'Établissement inconnu',
                        $pays ? " ($pays)" : ''
                    );
                },
                'placeholder' => 'Choisissez un diplôme',
                'label' => 'Diplôme de référence',
                'required' => true,
                'attr' => ['class' => 'form-select'],
                'choice_attr' => static function (?Diplome $diplome): array {
                    if ($diplome === null) {
                        return [];
                    }
                    $etablissement = $diplome->getEtablissement();
                    return [
                        'data-organisme' => $etablissement?->getNom() ?? '',
                        'data-pays' => $etablissement?->getPays()?->getNomFrFr() ?? '',
                    ];
                },
            ])
            ->add('universite', TextType::class, [
                'mapped' => false,
                'required' => false,
                'label' => 'Université / Organisme',
                'data' => $currentDiplome?->getEtablissement()?->getNom() ?? $data?->getUniversite(),
                'attr' => ['readonly' => true, 'class' => 'form-control bg-light'],
            ])
            ->add('pays', TextType::class, [
                'mapped' => false,
                'required' => false,
                'label' => 'Pays',
                'data' => $currentDiplome?->getEtablissement()?->getPays()?->getNomFrFr() ?? $data?->getPays(),
                'attr' => ['readonly' => true, 'class' => 'form-control bg-light'],
            ])
            ->add('observation', TextareaType::class, [
                'label' => 'Observations complémentaires',
                'required' => false,
                'attr' => ['rows' => 5, 'class' => 'form-control'],
            ])
            ->add('diplomaFile', FileType::class, [
                'mapped' => false,
                'required' => !$isEdit,
                'label' => 'Diplôme scanné (PDF / Image)',
                'constraints' => $fileConstraints,
                'attr' => ['class' => 'form-control', 'accept' => 'application/pdf,image/jpeg,image/png'],
            ])
            ->add('transcriptFile', FileType::class, [
                'mapped' => false,
                'required' => !$isEdit,
                'label' => 'Relevé de notes (PDF / Image)',
                'constraints' => $fileConstraints,
                'attr' => ['class' => 'form-control', 'accept' => 'application/pdf,image/jpeg,image/png'],
            ])
            ->add('identityFile', FileType::class, [
                'mapped' => false,
                'required' => !$isEdit,
                'label' => 'Pièce d’identité (PDF / Image)',
                'constraints' => $fileConstraints,
                'attr' => ['class' => 'form-control', 'accept' => 'application/pdf,image/jpeg,image/png'],
            ]);

        $builder->get('cni')->addModelTransformer(new CallbackTransformer(
            static fn(?string $cni): ?string => $cni,
            static function (?string $submitted): ?string {
                if ($submitted === null) {
                    return null;
                }
                $cleaned = preg_replace('/\s+/', '', trim($submitted)) ?? '';
                return $cleaned !== '' ? $cleaned : null;
            }
        ));
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Equivalence::class,
            'csrf_protection' => true,
            'csrf_field_name' => '_token',
            'is_edit' => false,
        ]);

        $resolver->setAllowedTypes('is_edit', 'bool');
    }
}
