<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\User;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\RepeatedType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

class RegistrationFormType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('nom', TextType::class, [
                'label' => 'Nom de famille',
                'constraints' => [
                    new Assert\NotBlank(message: 'Veuillez saisir votre nom de famille.'),
                    new Assert\Length(min: 2, max: 150),
                ],
                'attr' => [
                    'class' => 'form-control text-uppercase',
                    'placeholder' => 'Ex : RAKOTO',
                    'autocomplete' => 'family-name',
                ],
            ])
            ->add('prenom', TextType::class, [
                'label' => 'Prénom(s)',
                'constraints' => [
                    new Assert\NotBlank(message: 'Veuillez saisir votre prénom.'),
                    new Assert\Length(min: 2, max: 150),
                ],
                'attr' => [
                    'class' => 'form-control',
                    'placeholder' => 'Ex : Jean Émile',
                    'autocomplete' => 'given-name',
                ],
            ])
            ->add('email', EmailType::class, [
                'label' => 'Adresse e-mail',
                'help' => 'Un lien d’activation et vos notifications de dossier seront envoyés à cette adresse.',
                'attr' => [
                    'class' => 'form-control',
                    'placeholder' => 'vous@exemple.mg',
                    'autocomplete' => 'email',
                ],
            ])
            ->add('plainPassword', RepeatedType::class, [
                'type' => PasswordType::class,
                'mapped' => false,
                'invalid_message' => 'Les deux mots de passe doivent être identiques.',
                'first_options' => [
                    'label' => 'Mot de passe',
                    'help' => 'Au moins 8 caractères.',
                    'attr' => [
                        'class' => 'form-control',
                        'autocomplete' => 'new-password',
                    ],
                ],
                'second_options' => [
                    'label' => 'Confirmer le mot de passe',
                    'attr' => [
                        'class' => 'form-control',
                        'autocomplete' => 'new-password',
                    ],
                ],
                'constraints' => [
                    new Assert\NotBlank(message: 'Veuillez choisir un mot de passe.'),
                    new Assert\Length([
                        'min' => 8,
                        'max' => 4096,
                        'minMessage' => 'Votre mot de passe doit comporter au moins {{ limit }} caractères.',
                    ]),
                ],
            ])
            ->add('agreeTerms', CheckboxType::class, [
                'mapped' => false,
                'label' => 'Je certifie l’exactitude des informations fournies pour mes démarches d’équivalence CNEAT.',
                'constraints' => [
                    new Assert\IsTrue(message: 'Vous devez accepter cet engagement pour créer votre compte.'),
                ],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => User::class,
            'csrf_protection' => true,
        ]);
    }
}
