<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\Arrete;
use App\Entity\Equivalence;
use App\Repository\EquivalenceRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\NotBlank;

class ArreteType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $isEdit = (bool) $options['is_edit'];
        /** @var Equivalence|null $currentEquivalence */
        $currentEquivalence = $options['current_equivalence'];

        $builder
            ->add('dateArrete', DateType::class, [
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'label' => 'Date de l’arrêté',
                'constraints' => [new NotBlank(message: 'La date de l’arrêté est obligatoire.')],
            ])
            ->add('titre', TextType::class, [
                'label' => 'Titre',
                'constraints' => [new NotBlank(message: 'Le titre de l’arrêté est obligatoire.')],
            ])
            ->add('equivalence', EntityType::class, [
                'class' => Equivalence::class,
                'query_builder' => static fn(EquivalenceRepository $repo) =>
                    $repo->createEligibleForArreteQueryBuilder($currentEquivalence),
                'choice_label' => static fn(Equivalence $e): string => sprintf(
                    '%s — %s %s',
                    $e->getNumeroDossier(),
                    $e->getNom(),
                    $e->getPrenom()
                ),
                'placeholder' => 'Sélectionnez un dossier approuvé',
                'label' => 'Dossier d’équivalence approuvé',
                'disabled' => $isEdit,
                'constraints' => $isEdit ? [] : [new NotBlank(message: 'Veuillez sélectionner un dossier approuvé.')],
            ])
            ->add('articleDispositif', TextareaType::class, [
                'required' => false,
                'label' => 'Article dispositif',
            ])
            ->add('arreteConsiderants', CollectionType::class, [
                'entry_type' => ArreteConsiderantType::class,
                'allow_add' => true,
                'allow_delete' => true,
                'by_reference' => false,
                'label' => false,
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Arrete::class,
            'is_edit' => false,
            'current_equivalence' => null,
        ]);

        $resolver->setAllowedTypes('is_edit', 'bool');
        $resolver->setAllowedTypes('current_equivalence', [Equivalence::class, 'null']);
    }
}
