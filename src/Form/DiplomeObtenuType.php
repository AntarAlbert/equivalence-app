<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\Diplome;
use App\Entity\DiplomeObtenu;
use App\Entity\Etablissement;
use App\Enum\MentionDiplome;
use App\Repository\DiplomeRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\CallbackTransformer;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

class DiplomeObtenuType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        /** @var Etablissement|null $etablissement */
        $etablissement = $options['etablissement'];

        $builder
            ->add('diplome', EntityType::class, [
                'class' => Diplome::class,
                'query_builder' => static fn(DiplomeRepository $repo) =>
                    $repo->createSelectableForObtenuQueryBuilder($etablissement),
                'choice_label' => 'displayName',
                'placeholder' => 'Sélectionnez un diplôme',
                'label' => 'Diplôme délivré',
                'attr' => ['class' => 'form-select'],
            ])
            ->add('nom', TextType::class, [
                'label' => 'Nom de famille',
                'attr' => [
                    'class' => 'form-control text-uppercase',
                    'placeholder' => 'Ex : RAKOTO',
                    'autocomplete' => 'family-name',
                ],
            ])
            ->add('prenom', TextType::class, [
                'label' => 'Prénom(s)',
                'attr' => [
                    'class' => 'form-control',
                    'placeholder' => 'Ex : Jean Émile',
                    'autocomplete' => 'given-name',
                ],
            ])
            ->add('numeroCni', TextType::class, [
                'label' => 'Numéro CNI (optionnel)',
                'required' => false,
                'help' => '12 chiffres sans lettre (permet le rapprochement automatique côté Commission).',
                'constraints' => [
                    new Assert\Regex([
                        'pattern' => '/^\d{12}$/',
                        'message' => 'Le numéro CNI doit comporter exactement 12 chiffres.',
                    ]),
                ],
                'attr' => [
                    'class' => 'form-control',
                    'placeholder' => '123456789012',
                    'inputmode' => 'numeric',
                    'maxlength' => 15,
                ],
            ])
            ->add('anneeObtention', TextType::class, [
                'label' => 'Année d’obtention',
                'required' => false,
                'constraints' => [
                    new Assert\Regex([
                        'pattern' => '/^\d{4}$/',
                        'message' => 'Veuillez saisir une année sur 4 chiffres (ex. 2025).',
                    ]),
                ],
                'attr' => [
                    'class' => 'form-control',
                    'placeholder' => 'Ex : 2025',
                    'inputmode' => 'numeric',
                    'maxlength' => 4,
                ],
            ])
            ->add('numeroDiplome', TextType::class, [
                'label' => 'Numéro ou référence du diplôme',
                'required' => false,
                'attr' => [
                    'class' => 'form-control',
                    'placeholder' => 'Ex : DIP-2025-0042',
                ],
            ])
            ->add('mention', ChoiceType::class, [
                'label' => 'Mention obtenue',
                'required' => false,
                'placeholder' => 'Aucune / Non précisée',
                'choices' => MentionDiplome::choices(),
                'attr' => ['class' => 'form-select'],
            ])
            ->add('moyenne', NumberType::class, [
                'label' => 'Moyenne générale (/20)',
                'required' => false,
                'scale' => 2,
                'constraints' => [
                    new Assert\Range([
                        'min' => 0,
                        'max' => 20,
                        'notInRangeMessage' => 'La moyenne doit être comprise entre {{ min }} et {{ max }}.',
                    ]),
                ],
                'attr' => [
                    'class' => 'form-control',
                    'placeholder' => 'Ex : 14.50',
                ],
            ]);

        $builder->get('numeroCni')->addModelTransformer(new CallbackTransformer(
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
            'data_class' => DiplomeObtenu::class,
            'etablissement' => null,
            'csrf_protection' => true,
        ]);

        $resolver->setAllowedTypes('etablissement', ['null', Etablissement::class]);
    }
}
