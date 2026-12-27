<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\Considerant;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

class ConsiderantType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('type', ChoiceType::class, [
                'choices' => Considerant::TYPES,
                'label' => 'Type de texte juridique',
                'attr' => ['class' => 'form-select'],
                'constraints' => [new Assert\NotBlank()],
            ])
            ->add('reference', TextType::class, [
                'label' => 'Référence officielle',
                'attr' => ['placeholder' => 'Ex : n° 2003-011', 'class' => 'form-control'],
                'help' => 'Numéro ou identifiant officiel du texte (ex. n° 2014-025).',
            ])
            ->add('date', DateType::class, [
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'required' => false,
                'label' => 'Date de promulgation',
                'attr' => ['class' => 'form-control'],
            ])
            ->add('portant', TextType::class, [
                'label' => 'Objet (« portant… »)',
                'attr' => ['placeholder' => 'Ex : Statut Général des Fonctionnaires', 'class' => 'form-control'],
            ])
            ->add('extrait', TextareaType::class, [
                'required' => false,
                'label' => 'Extrait ou mention complémentaire (optionnel)',
                'attr' => ['rows' => 3, 'class' => 'form-control'],
            ])
            ->add('ordre', IntegerType::class, [
                'label' => 'Ordre d’affichage par défaut',
                'attr' => ['min' => 0, 'class' => 'form-control'],
                'constraints' => [new Assert\PositiveOrZero()],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Considerant::class,
            'csrf_protection' => true,
        ]);
    }
}
