<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\Diplome;
use App\Entity\Etablissement;
use App\Repository\DiplomeRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

final class DiplomeObtenuImportType extends AbstractType
{
    private const array CSV_MIME_TYPES = [
        'text/csv',
        'text/plain',
        'application/csv',
        'application/vnd.ms-excel',
        'text/comma-separated-values',
    ];

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        /** @var Etablissement|null $etablissement */
        $etablissement = $options['etablissement'];
        $maxSizeBytes = (int) $options['max_size_bytes'];
        $maxMo = max(1, intdiv($maxSizeBytes, 1024 * 1024));

        $builder
            ->add('diplome', EntityType::class, [
                'class' => Diplome::class,
                'query_builder' => static fn(DiplomeRepository $repo) =>
                    $repo->createSelectableForObtenuQueryBuilder($etablissement),
                'choice_label' => 'displayName',
                'placeholder' => 'Utiliser la colonne « diplome » du fichier CSV',
                'label' => 'Diplôme par défaut (optionnel si précisé dans le CSV)',
                'required' => false,
                'help' => 'Si sélectionné, ce diplôme sera appliqué à toutes les lignes où la colonne « diplome » est vide.',
                'attr' => ['class' => 'form-select'],
            ])
            ->add('csvFile', FileType::class, [
                'label' => sprintf('Fichier CSV de la promotion (max %d Mo)', $maxMo),
                'mapped' => false,
                'required' => true,
                'help' => 'Encodage UTF-8 ou Excel Windows-1252, séparateur point-virgule (;) ou virgule (,).',
                'constraints' => [
                    new Assert\NotNull(message: 'Veuillez sélectionner un fichier CSV à importer.'),
                    new Assert\File(
                        maxSize: $maxSizeBytes,
                        mimeTypes: self::CSV_MIME_TYPES,
                        mimeTypesMessage: 'Veuillez téléverser un fichier au format CSV valide (.csv).'
                    ),
                ],
                'attr' => [
                    'class' => 'form-control',
                    'accept' => '.csv,text/csv',
                ],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'etablissement' => null,
            'max_size_bytes' => 5242880,
            'csrf_protection' => true,
        ]);

        $resolver->setAllowedTypes('etablissement', ['null', Etablissement::class]);
        $resolver->setAllowedTypes('max_size_bytes', 'int');
    }
}
