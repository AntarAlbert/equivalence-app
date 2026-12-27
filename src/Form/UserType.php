<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\Etablissement;
use App\Entity\User;
use App\Enum\UserRole;
use App\Repository\EtablissementRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

class UserType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $isEdit = (bool) $options['is_edit'];
        $canGrantSuperAdmin = (bool) $options['can_grant_super_admin'];

        $roleChoices = UserRole::assignableChoices($canGrantSuperAdmin);

        $passwordConstraints = [
            new Assert\Length([
                'min' => 8,
                'max' => 4096,
                'minMessage' => 'Le mot de passe doit contenir au moins {{ limit }} caractères.',
            ]),
        ];
        if (!$isEdit) {
            array_unshift($passwordConstraints, new Assert\NotBlank([
                'message' => 'Le mot de passe est obligatoire.',
            ]));
        }

        $builder
            ->add('email', EmailType::class, [
                'label' => 'Adresse email',
                'required' => true,
            ])
            ->add('fullName', TextType::class, [
                'label' => 'Nom complet',
                'required' => false,
            ])
            ->add('roles', ChoiceType::class, [
                'label' => 'Rôles',
                'choices' => $roleChoices,
                'multiple' => true,
                'expanded' => false,
                'required' => true,
            ])
            ->add('plainPassword', PasswordType::class, [
                'label' => $isEdit ? 'Nouveau mot de passe (optionnel)' : 'Mot de passe',
                'mapped' => false,
                'required' => !$isEdit,
                'constraints' => $passwordConstraints,
                'attr' => ['autocomplete' => 'new-password'],
            ])
            ->add('etablissement', EntityType::class, [
                'class' => Etablissement::class,
                'query_builder' => static fn(EtablissementRepository $repo) =>
                    $repo->createOrderedByNameQueryBuilder(),
                'choice_label' => 'displayName',
                'placeholder' => 'Aucun établissement',
                'label' => 'Établissement rattaché',
                'required' => false,
            ]);

        $builder->addEventListener(FormEvents::POST_SUBMIT, static function (FormEvent $event): void {
            $form = $event->getForm();
            $data = $event->getData();
            if (!$data instanceof User) {
                return;
            }

            $selectedRoles = $data->getRoles();
            $hasEtablissementRole = in_array(UserRole::Etablissement->value, $selectedRoles, true);
            $isAdmin = in_array(UserRole::Admin->value, $selectedRoles, true)
                || in_array(UserRole::SuperAdmin->value, $selectedRoles, true);

            if ($hasEtablissementRole && !$isAdmin && $data->getEtablissement() === null) {
                $form->get('etablissement')->addError(new FormError(
                    'Veuillez rattacher un établissement pour tout compte ayant le rôle Établissement.'
                ));
            }
        });
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => User::class,
            'is_edit' => false,
            'can_grant_super_admin' => false,
            'csrf_protection' => true,
        ]);

        $resolver->setAllowedTypes('is_edit', 'bool');
        $resolver->setAllowedTypes('can_grant_super_admin', 'bool');
    }
}
