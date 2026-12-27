<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\Diplome;
use App\Entity\Etablissement;
use App\Enum\DiplomeDomaine;
use App\Enum\DiplomeNiveau;
use App\Repository\EtablissementRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\CallbackTransformer;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\PositiveOrZero;

class DiplomeType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $isEtablissement = (bool) ($options['is_etablissement'] ?? false);

        $domaineChoices = [];
        foreach (DiplomeDomaine::cases() as $case) {
            $domaineChoices[$case->getLabel()] = $case->value;
        }

        $niveauChoices = [];
        foreach (DiplomeNiveau::cases() as $case) {
            $niveauChoices[$case->getLabel()] = $case->value;
        }

        $builder
            ->add('titre', TextType::class, [
                'label' => 'Intitulé complet du diplôme',
                'constraints' => [new NotBlank()],
                'attr' => [
                    'placeholder' => 'Ex : Brevet d\'Études du Premier Cycle',
                    'class' => 'form-control',
                ],
            ])
            ->add('domaine', ChoiceType::class, [
                'choices' => $domaineChoices,
                'label' => 'Domaine d’études',
                'placeholder' => 'Sélectionnez un domaine',
                'required' => true,
                'constraints' => [new NotBlank()],
                'attr' => ['class' => 'form-select'],
            ])
            ->add('niveau', ChoiceType::class, [
                'choices' => $niveauChoices,
                'label' => 'Niveau',
                'placeholder' => 'Sélectionnez le niveau',
                'required' => true,
                'constraints' => [new NotBlank()],
                'attr' => ['class' => 'form-select'],
            ])
            ->add('duree', IntegerType::class, [
                'label' => 'Durée en années',
                'required' => true,
                'constraints' => [new PositiveOrZero()],
                'attr' => [
                    'min' => 0,
                    'max' => 10,
                    'class' => 'form-control',
                ],
                'help' => '0 = formation sans durée annuelle fixe (ex: Brevet, Bac)',
            ])
            ->add('etablissement', EntityType::class, [
                'class' => Etablissement::class,
                'query_builder' => static fn(EtablissementRepository $repo) =>
                    $repo->createOrderedWithPaysQueryBuilder(),
                'choice_label' => static function (Etablissement $e): string {
                    $pays = $e->getPays()?->getNomFrFr();
                    return $pays ? "{$e->getNom()} ({$pays})" : (string) $e->getNom();
                },
                'placeholder' => 'Sélectionner un établissement',
                'label' => 'Établissement',
                'required' => !$isEtablissement,
                'disabled' => $isEtablissement,
                'attr' => ['class' => 'form-select'],
            ]);

        if (!$isEtablissement) {
            $builder->add('organisme', TextType::class, [
                'label' => 'Organisme historique (optionnel)',
                'required' => false,
                'attr' => [
                    'placeholder' => 'Ancien organisme ou établissement historique',
                    'class' => 'form-control',
                ],
            ]);
        }

        $builder->get('duree')->addModelTransformer(new CallbackTransformer(
            static fn(?string $duree): ?int => ($duree !== null && $duree !== '' && is_numeric($duree)) ? (int) $duree : null,
            static fn(int|string|null $duree): ?string => $duree !== null ? (string) $duree : null
        ));
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Diplome::class,
            'is_etablissement' => false,
        ]);

        $resolver->setAllowedTypes('is_etablissement', 'bool');
    }
}
