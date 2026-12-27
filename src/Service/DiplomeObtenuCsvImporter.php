<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Diplome;
use App\Entity\DiplomeObtenu;
use App\Entity\User;
use App\Enum\MentionDiplome;
use App\Repository\DiplomeObtenuRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final class DiplomeObtenuCsvImporter
{
    public const string UTF8_BOM = "\xEF\xBB\xBF";

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly DiplomeObtenuRepository $diplomeObtenuRepository,
        #[Autowire('%app.csv_import_max_rows%')]
        private readonly int $maxRows = 2000,
    ) {
    }

    public function generateSampleCsv(): string
    {
        $lines = [
            'nom;prenom;numero_cni;annee_obtention;numero_diplome;mention;moyenne;diplome',
            'RAKOTO;Jean Émile;101234567890;2025;DIP-2025-001;Bien;14.50;Master en Informatique',
            'RASOA;Marie;101987654321;2025;DIP-2025-002;Très Bien;16.25;Master en Informatique',
        ];

        return self::UTF8_BOM . implode("\r\n", $lines) . "\r\n";
    }

    /**
     * @param Diplome[] $allowedDiplomes
     * @return array{imported: int, skippedDuplicates: int, errors: list<string>}
     */
    public function importCsvContent(
        string $rawBytes,
        User $submittedBy,
        ?Diplome $defaultDiplome,
        array $allowedDiplomes
    ): array {
        $content = $this->normalizeEncoding($rawBytes);
        if (trim($content) === '') {
            return [
                'imported' => 0,
                'skippedDuplicates' => 0,
                'errors' => ['Le fichier CSV est vide.'],
            ];
        }

        $stream = fopen('php://temp', 'r+b');
        if ($stream === false) {
            throw new \RuntimeException('Impossible d’initialiser le flux mémoire CSV.');
        }

        fwrite($stream, $content);
        rewind($stream);

        $firstLine = fgets($stream);
        if ($firstLine === false || trim($firstLine) === '') {
            fclose($stream);
            return [
                'imported' => 0,
                'skippedDuplicates' => 0,
                'errors' => ['En-tête CSV introuvable.'],
            ];
        }

        $delimiter = $this->detectDelimiter($firstLine);
        rewind($stream);

        $headerRow = fgetcsv($stream, 0, $delimiter, '"', '');
        if (!is_array($headerRow) || $headerRow === [] || $headerRow === [null]) {
            fclose($stream);
            return [
                'imported' => 0,
                'skippedDuplicates' => 0,
                'errors' => ['Impossible de lire la ligne d’en-tête CSV.'],
            ];
        }

        $columnMap = $this->mapHeaderColumns($headerRow);
        if (!isset($columnMap['nom']) || !isset($columnMap['prenom'])) {
            fclose($stream);
            return [
                'imported' => 0,
                'skippedDuplicates' => 0,
                'errors' => ['Les colonnes obligatoires "nom" et "prenom" sont absentes de l’en-tête CSV.'],
            ];
        }

        /** @var array<string, Diplome> $diplomeLookup */
        $diplomeLookup = [];
        foreach ($allowedDiplomes as $diplome) {
            $titleKey = mb_strtolower(trim((string) $diplome->getTitre()), 'UTF-8');
            if ($titleKey !== '') {
                $diplomeLookup[$titleKey] = $diplome;
            }
            $displayKey = mb_strtolower(trim($diplome->getDisplayName()), 'UTF-8');
            if ($displayKey !== '') {
                $diplomeLookup[$displayKey] = $diplome;
            }
        }

        $imported = 0;
        $skippedDuplicates = 0;
        /** @var list<string> $errors */
        $errors = [];
        /** @var array<string, bool> $seenInBatch */
        $seenInBatch = [];
        $lineNumber = 1;
        $processedRows = 0;

        while (($row = fgetcsv($stream, 0, $delimiter, '"', '')) !== false) {
            $lineNumber++;
            if ($row === [null] || $this->isRowEmpty($row)) {
                continue;
            }

            $processedRows++;
            if ($processedRows > $this->maxRows) {
                $errors[] = sprintf('Limite maximale de %d lignes atteinte : les lignes suivantes ont été ignorées.', $this->maxRows);
                break;
            }

            $nom = trim((string) ($row[$columnMap['nom']] ?? ''));
            $prenom = trim((string) ($row[$columnMap['prenom']] ?? ''));
            if ($nom === '' || $prenom === '') {
                $errors[] = sprintf('Ligne %d : le nom et le prénom sont obligatoires.', $lineNumber);
                continue;
            }
            if (mb_strlen($nom, 'UTF-8') > 100 || mb_strlen($prenom, 'UTF-8') > 100) {
                $errors[] = sprintf('Ligne %d : le nom ou le prénom dépasse 100 caractères.', $lineNumber);
                continue;
            }

            $resolvedDiplome = $defaultDiplome;
            if (isset($columnMap['diplome'])) {
                $csvDiplomeTitle = trim((string) ($row[$columnMap['diplome']] ?? ''));
                if ($csvDiplomeTitle !== '') {
                    $key = mb_strtolower($csvDiplomeTitle, 'UTF-8');
                    if (!isset($diplomeLookup[$key])) {
                        $errors[] = sprintf('Ligne %d : diplôme « %s » introuvable ou non rattaché à votre établissement.', $lineNumber, $csvDiplomeTitle);
                        continue;
                    }
                    $resolvedDiplome = $diplomeLookup[$key];
                }
            }

            if (!$resolvedDiplome instanceof Diplome) {
                $errors[] = sprintf('Ligne %d : aucun diplôme sélectionné ni renseigné dans la colonne "diplome".', $lineNumber);
                continue;
            }

            $rawCni = isset($columnMap['numero_cni']) ? (string) ($row[$columnMap['numero_cni']] ?? '') : '';
            $cleanCni = preg_replace('/\s+/', '', trim($rawCni)) ?? '';
            if ($cleanCni !== '' && preg_match('/^\d{12}$/', $cleanCni) !== 1) {
                $errors[] = sprintf('Ligne %d : le numéro CNI « %s » doit comporter exactement 12 chiffres.', $lineNumber, $cleanCni);
                continue;
            }

            $annee = isset($columnMap['annee_obtention']) ? trim((string) ($row[$columnMap['annee_obtention']] ?? '')) : '';
            if ($annee !== '' && preg_match('/^\d{4}$/', $annee) !== 1) {
                $errors[] = sprintf('Ligne %d : l’année d’obtention « %s » doit comporter 4 chiffres.', $lineNumber, $annee);
                continue;
            }

            $numeroDiplome = isset($columnMap['numero_diplome']) ? trim((string) ($row[$columnMap['numero_diplome']] ?? '')) : '';
            if (mb_strlen($numeroDiplome, 'UTF-8') > 50) {
                $errors[] = sprintf('Ligne %d : la référence du diplôme dépasse 50 caractères.', $lineNumber);
                continue;
            }

            $rawMention = isset($columnMap['mention']) ? (string) ($row[$columnMap['mention']] ?? '') : '';
            $mention = MentionDiplome::normalize($rawMention);

            $moyenne = null;
            if (isset($columnMap['moyenne'])) {
                $rawMoyenne = str_replace(',', '.', trim((string) ($row[$columnMap['moyenne']] ?? '')));
                if ($rawMoyenne !== '') {
                    if (!is_numeric($rawMoyenne)) {
                        $errors[] = sprintf('Ligne %d : moyenne « %s » non numérique.', $lineNumber, $rawMoyenne);
                        continue;
                    }
                    $moyenneFloat = round((float) $rawMoyenne, 2);
                    if ($moyenneFloat < 0.0 || $moyenneFloat > 20.0) {
                        $errors[] = sprintf('Ligne %d : la moyenne %.2f doit être comprise entre 0 et 20.', $lineNumber, $moyenneFloat);
                        continue;
                    }
                    $moyenne = $moyenneFloat;
                }
            }

            $nomNorm = mb_strtoupper($nom, 'UTF-8');
            $prenomNorm = mb_strtoupper($prenom, 'UTF-8');
            $diplomeKey = (string) ($resolvedDiplome->getId() ?? spl_object_id($resolvedDiplome));
            $batchSignature = implode('|', [
                $diplomeKey,
                $cleanCni !== '' ? 'CNI:' . $cleanCni : ($numeroDiplome !== '' ? 'REF:' . mb_strtolower($numeroDiplome, 'UTF-8') : "ID:{$nomNorm}|{$prenomNorm}|{$annee}"),
            ]);

            if (
                isset($seenInBatch[$batchSignature])
                || (
                    $resolvedDiplome->getId() !== null
                    && $this->diplomeObtenuRepository->existsDuplicate(
                        $resolvedDiplome,
                        $nomNorm,
                        $prenomNorm,
                        $cleanCni !== '' ? $cleanCni : null,
                        $numeroDiplome !== '' ? $numeroDiplome : null,
                        $annee !== '' ? $annee : null
                    )
                )
            ) {
                $skippedDuplicates++;
                continue;
            }

            $seenInBatch[$batchSignature] = true;

            $entry = (new DiplomeObtenu())
                ->setDiplome($resolvedDiplome)
                ->setNom($nom)
                ->setPrenom($prenom)
                ->setNumeroCni($cleanCni !== '' ? $cleanCni : null)
                ->setAnneeObtention($annee !== '' ? $annee : null)
                ->setNumeroDiplome($numeroDiplome !== '' ? $numeroDiplome : null)
                ->setMention($mention)
                ->setMoyenne($moyenne)
                ->setSoumisPar($submittedBy);

            $this->entityManager->persist($entry);
            $imported++;
        }

        fclose($stream);

        if ($imported > 0) {
            $this->entityManager->flush();
        }

        return [
            'imported' => $imported,
            'skippedDuplicates' => $skippedDuplicates,
            'errors' => $errors,
        ];
    }

    private function normalizeEncoding(string $rawBytes): string
    {
        if (str_starts_with($rawBytes, self::UTF8_BOM)) {
            $rawBytes = substr($rawBytes, strlen(self::UTF8_BOM));
        }

        if (!mb_check_encoding($rawBytes, 'UTF-8')) {
            $converted = @mb_convert_encoding($rawBytes, 'UTF-8', 'Windows-1252');
            if (is_string($converted)) {
                return $converted;
            }
        }

        return $rawBytes;
    }

    private function detectDelimiter(string $headerLine): string
    {
        $candidates = [';', ',', "\t"];
        $bestDelimiter = ';';
        $bestCount = -1;

        foreach ($candidates as $candidate) {
            $count = substr_count($headerLine, $candidate);
            if ($count > $bestCount) {
                $bestCount = $count;
                $bestDelimiter = $candidate;
            }
        }

        return $bestDelimiter;
    }

    /**
     * @param array<int, string|null> $headerRow
     * @return array<string, int>
     */
    private function mapHeaderColumns(array $headerRow): array
    {
        $aliases = [
            'nom' => 'nom',
            'lastname' => 'nom',
            'nom_famille' => 'nom',
            'prenom' => 'prenom',
            'prenoms' => 'prenom',
            'firstname' => 'prenom',
            'cni' => 'numero_cni',
            'cin' => 'numero_cni',
            'numero_cni' => 'numero_cni',
            'num_cni' => 'numero_cni',
            'annee' => 'annee_obtention',
            'annee_obtention' => 'annee_obtention',
            'promotion' => 'annee_obtention',
            'numero_diplome' => 'numero_diplome',
            'num_diplome' => 'numero_diplome',
            'reference' => 'numero_diplome',
            'ref_diplome' => 'numero_diplome',
            'mention' => 'mention',
            'moyenne' => 'moyenne',
            'diplome' => 'diplome',
            'titre_diplome' => 'diplome',
            'intitule_diplome' => 'diplome',
        ];

        $map = [];
        foreach ($headerRow as $index => $rawName) {
            $normalized = mb_strtolower(trim((string) $rawName), 'UTF-8');
            $normalized = strtr($normalized, [
                'é' => 'e',
                'è' => 'e',
                'ê' => 'e',
                'à' => 'a',
                'ô' => 'o',
                'î' => 'i',
                '°' => '',
                ' ' => '_',
                '-' => '_',
            ]);
            $normalized = preg_replace('/_+/', '_', trim($normalized, '_')) ?? '';

            if (isset($aliases[$normalized]) && !isset($map[$aliases[$normalized]])) {
                $map[$aliases[$normalized]] = $index;
            }
        }

        return $map;
    }

    /**
     * @param array<int, string|null> $row
     */
    private function isRowEmpty(array $row): bool
    {
        foreach ($row as $cell) {
            if (trim((string) $cell) !== '') {
                return false;
            }
        }

        return true;
    }
}
