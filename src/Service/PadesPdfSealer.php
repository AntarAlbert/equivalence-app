<?php

declare(strict_types=1);

namespace App\Service;

use Com\Tecnick\Pdf\Sign\Cms\Asn1;
use Com\Tecnick\Pdf\Sign\Cms\SignedDataVerifier;
use Com\Tecnick\Pdf\Sign\Config as SignConfig;
use Com\Tecnick\Pdf\Sign\DigestAlgorithm;
use Com\Tecnick\Pdf\Sign\Output\Signature as SignatureOutput;
use Com\Tecnick\Pdf\Sign\Output\Widget as WidgetOutput;
use Com\Tecnick\Pdf\Sign\SignatureProfile;
use Com\Tecnick\Pdf\Sign\Signer;
use setasign\Fpdi\PdfParser\PdfParser;
use setasign\Fpdi\PdfParser\StreamReader;
use setasign\Fpdi\PdfParser\Type\PdfArray;
use setasign\Fpdi\PdfParser\Type\PdfBoolean;
use setasign\Fpdi\PdfParser\Type\PdfDictionary;
use setasign\Fpdi\PdfParser\Type\PdfHexString;
use setasign\Fpdi\PdfParser\Type\PdfIndirectObject;
use setasign\Fpdi\PdfParser\Type\PdfIndirectObjectReference;
use setasign\Fpdi\PdfParser\Type\PdfName;
use setasign\Fpdi\PdfParser\Type\PdfNull;
use setasign\Fpdi\PdfParser\Type\PdfNumeric;
use setasign\Fpdi\PdfParser\Type\PdfStream;
use setasign\Fpdi\PdfParser\Type\PdfString;
use setasign\Fpdi\PdfParser\Type\PdfToken;
use setasign\Fpdi\PdfParser\Type\PdfType;

/**
 * Applique un cachet électronique serveur PAdES Baseline B-B (ETSI EN 319 142-1 / Loi n° 2014-025)
 * par mise à jour incrémentale ISO 32000-1 afin de préserver intégralement la conformité PDF/A-3b (ISO 19005-3).
 */
class PadesPdfSealer
{
    private const int CONTENTS_HEX_LENGTH = 16384;
    private const string DEFAULT_SEAL_REASON = 'Cachet electronique officiel CNEAT (Loi n 2014-025)';
    private const string DEV_P12_KDF_CONTEXT = 'cneat-local-p12-passphrase-v2';

    public function __construct(
        private readonly string $certsDir,
        private readonly ?string $p12Path = null,
        private readonly ?string $p12Passphrase = null,
        private readonly ?string $certPemPath = null,
        private readonly ?string $keyPemPath = null,
        private readonly string $environment = 'dev',
        private readonly string $appSecret = '',
        private readonly ?string $trustedFingerprintsConfig = null,
        private readonly string $localP12Filename = 'cneat_seal.p12',
        private readonly string $signerCn = 'Cachet Serveur CNEAT - Madagascar',
        private readonly string $signerOrg = 'MTEFPLS - Republique de Madagascar',
        private readonly string $signerOu = 'CNEAT',
        private readonly string $signerCountry = 'MG',
        private readonly string $signerState = 'Analamanga',
        private readonly string $signerLocality = 'Antananarivo',
        private readonly string $sealLocation = 'Antananarivo, Madagascar',
        private readonly string $sealContact = 'MTEFPLS / CNEAT Madagascar',
        private readonly int $rsaBits = 3072,
        private readonly int $validityDays = 3650,
    ) {
    }

    /**
     * Scelle cryptographiquement un flux PDF/A et retourne le PDF signé ainsi que son empreinte SHA-256.
     *
     * @param array{name?: string, location?: string, reason?: string, contact?: string} $info
     */
    public function sealPdf(string $pdfBytes, array $info = []): SealedPdfResult
    {
        $credentials = $this->resolveSigningCredentials();
        $sealedAt = new \DateTimeImmutable();

        $basePdf = rtrim($pdfBytes, "\r\n") . "\n";
        if (!preg_match('/startxref\s+(\d+)\s+%%EOF\s*\z/', $basePdf, $xrefMatch)) {
            throw new \RuntimeException('Structure PDF invalide : marqueur startxref/%%EOF introuvable.');
        }
        $prevXrefOffset = (int) $xrefMatch[1];

        $parser = new PdfParser(StreamReader::createByString($basePdf));
        $xref = $parser->getCrossReference();
        $origSize = (int) $xref->getSize();
        $trailer = $xref->getTrailer();

        if (!isset($trailer->value['Root']) || !$trailer->value['Root'] instanceof PdfIndirectObjectReference) {
            throw new \RuntimeException('Catalogue PDF (/Root) introuvable.');
        }

        $rootObjId = (int) $trailer->value['Root']->value;
        $rootIndirect = $parser->getIndirectObject($rootObjId);
        $rootDict = PdfType::resolve($rootIndirect, $parser);
        if (!$rootDict instanceof PdfDictionary) {
            throw new \RuntimeException('Catalogue PDF (/Root) invalide.');
        }

        [$firstPageObjId, $firstPageDict] = $this->resolveFirstPage($parser, $rootDict);

        $sigValueObjId = $origSize;
        $apObjId = $origSize + 1;
        $sigWidgetObjId = $origSize + 2;
        $newSize = $origSize + 3;

        // 1. Mise à jour de la Page 1 avec l'annotation Widget de signature
        $updatedPageDict = clone $firstPageDict;
        $annots = [];
        if (isset($updatedPageDict->value['Annots'])) {
            $resolvedAnnots = PdfType::resolve($updatedPageDict->value['Annots'], $parser);
            if ($resolvedAnnots instanceof PdfArray) {
                $annots = $resolvedAnnots->value;
            }
        }
        $annots[] = PdfIndirectObjectReference::create($sigWidgetObjId, 0);
        $updatedPageDict->value['Annots'] = PdfArray::create($annots);

        // 2. Mise à jour du Catalogue (/Root) avec /AcroForm /SigFlags 3 (sans altérer /Metadata XMP ni /OutputIntents ICC)
        $updatedRootDict = clone $rootDict;
        $existingFields = [];
        $acroFormEntries = [];
        if (isset($updatedRootDict->value['AcroForm'])) {
            $resolvedAcro = PdfType::resolve($updatedRootDict->value['AcroForm'], $parser);
            if ($resolvedAcro instanceof PdfDictionary) {
                $acroFormEntries = $resolvedAcro->value;
                if (isset($acroFormEntries['Fields'])) {
                    $resolvedFields = PdfType::resolve($acroFormEntries['Fields'], $parser);
                    if ($resolvedFields instanceof PdfArray) {
                        $existingFields = $resolvedFields->value;
                    }
                }
            }
        }
        $existingFields[] = PdfIndirectObjectReference::create($sigWidgetObjId, 0);
        $acroFormEntries['Fields'] = PdfArray::create($existingFields);
        $acroFormEntries['SigFlags'] = PdfNumeric::create(3);
        $updatedRootDict->value['AcroForm'] = PdfDictionary::create($acroFormEntries);

        // 3. Construction des nouveaux objets PAdES + XObject d'apparence conforme PDF/A
        $signConfig = new SignConfig(SignatureProfile::PadesBB, DigestAlgorithm::Sha256);
        $sigEmitter = new SignatureOutput();
        $widgetEmitter = new WidgetOutput();

        $pdfDate = $this->formatPdfDate($sealedAt);
        $sigInfo = [
            'Name' => $info['name'] ?? $credentials['subjectCn'],
            'Location' => $info['location'] ?? $this->sealLocation,
            'Reason' => $info['reason'] ?? self::DEFAULT_SEAL_REASON,
            'ContactInfo' => $info['contact'] ?? $this->sealContact,
        ];

        $sigValueObjectStr = $sigEmitter->valueObject(
            $sigValueObjId,
            $signConfig->subFilter(),
            '',
            $sigInfo,
            $pdfDate,
            self::CONTENTS_HEX_LENGTH,
        );

        $apStreamObjStr = sprintf(
            "%d 0 obj\n<< /Type /XObject /Subtype /Form /FormType 1 /BBox [0 0 0 0] /Resources << >> /Length 0 >>\nstream\n\nendstream\nendobj\n",
            $apObjId
        );

        // /F 132 (Print + Locked) & /AP << /N ... >> requis par PDF/A pour toute annotation Widget
        $widgetObjStr = $widgetEmitter->annotation(
            $sigWidgetObjId,
            '0 0 0 0',
            $firstPageObjId,
            'CNEAT_Seal_1',
            $sigValueObjId,
            sprintf(' /AP << /N %d 0 R >>', $apObjId),
        );
        $widgetObjStr = str_replace(' /F 4 /FT /Sig', ' /F 132 /FT /Sig', $widgetObjStr);

        $objectsToEmit = [
            $firstPageObjId => sprintf("%d 0 obj\n%s\nendobj\n", $firstPageObjId, $this->serializePdfType($updatedPageDict)),
            $rootObjId => sprintf("%d 0 obj\n%s\nendobj\n", $rootObjId, $this->serializePdfType($updatedRootDict)),
            $sigValueObjId => $sigValueObjectStr,
            $apObjId => $apStreamObjStr,
            $sigWidgetObjId => $widgetObjStr,
        ];
        ksort($objectsToEmit);

        // 4. Assemblage de la révision incrémentale ISO 32000-1
        $buffer = $basePdf;
        $offsets = [];
        foreach ($objectsToEmit as $objId => $rawObject) {
            $offsets[$objId] = strlen($buffer);
            $buffer .= $rawObject;
        }

        $newXrefOffset = strlen($buffer);
        $buffer .= $this->buildIncrementalXref($offsets);

        $trailerParts = [
            '/Size ' . $newSize,
            '/Root ' . $rootObjId . ' 0 R',
            '/Prev ' . $prevXrefOffset,
        ];
        if (isset($trailer->value['Info'])) {
            $trailerParts[] = '/Info ' . trim($this->serializePdfType($trailer->value['Info']));
        }
        if (isset($trailer->value['ID'])) {
            $trailerParts[] = '/ID ' . trim($this->serializePdfType($trailer->value['ID']));
        }

        $buffer .= sprintf(
            "trailer\n<< %s >>\nstartxref\n%d\n%%%%EOF\n",
            implode(' ', $trailerParts),
            $newXrefOffset
        );

        // 5. Calcul exact du /ByteRange (longueur fixe de 46 octets identique à BYTE_RANGE_PLACEHOLDER)
        $placeholder = SignatureOutput::BYTE_RANGE_PLACEHOLDER;
        $placeholderPos = strrpos($buffer, $placeholder);
        if ($placeholderPos === false) {
            throw new \RuntimeException('Marqueur ByteRange introuvable lors du scellement.');
        }

        $contentsTag = '/Contents<' . str_repeat('0', self::CONTENTS_HEX_LENGTH) . '>';
        $contentsPos = strpos($buffer, $contentsTag, $placeholderPos);
        if ($contentsPos === false) {
            throw new \RuntimeException('Marqueur /Contents introuvable lors du scellement.');
        }

        $leftAngleOffset = $contentsPos + strlen('/Contents');
        $rightAngleOffset = $leftAngleOffset + 1 + self::CONTENTS_HEX_LENGTH + 1;
        $tailLength = strlen($buffer) - $rightAngleOffset;

        $byteRangeStr = sprintf('/ByteRange[0 %-10d %-10d %-10d]', $leftAngleOffset, $rightAngleOffset, $tailLength);
        if (strlen($byteRangeStr) !== strlen($placeholder)) {
            throw new \RuntimeException('Dépassement de taille du champ ByteRange.');
        }

        $buffer = substr_replace($buffer, $byteRangeStr, $placeholderPos, strlen($placeholder));

        // 6. Signature CAdES-BES / PAdES-B-B (SHA-256 + ESS signing-certificate-v2)
        $signedContent = substr($buffer, 0, $leftAngleOffset) . substr($buffer, $rightAngleOffset);

        $signer = new Signer();
        $cmsDer = $signer->sign(
            $signedContent,
            $credentials['certDer'],
            $credentials['privateKey'],
            $credentials['chainDer'],
            $signConfig,
            $sealedAt->getTimestamp(),
        );

        $cmsHex = strtoupper(bin2hex($cmsDer));
        if (strlen($cmsHex) > self::CONTENTS_HEX_LENGTH) {
            throw new \RuntimeException('Le jeton CMS PAdES dépasse l’espace réservé dans /Contents.');
        }

        $paddedHex = str_pad($cmsHex, self::CONTENTS_HEX_LENGTH, '0', STR_PAD_RIGHT);
        $sealedPdf = substr($buffer, 0, $leftAngleOffset + 1)
            . $paddedHex
            . substr($buffer, $rightAngleOffset - 1);

        return new SealedPdfResult(
            pdfBytes: $sealedPdf,
            sha256: hash('sha256', $sealedPdf),
            sealedAt: $sealedAt,
            signerSubject: $credentials['subjectSummary'],
            certificateFingerprint: $credentials['fingerprintSha256'],
        );
    }

    /**
     * Vérifie cryptographiquement l'intégrité PAdES/PKCS#7, la couverture complète du ByteRange,
     * la validité temporelle et l'appartenance du certificat X.509 aux autorités CNEAT/UGD de confiance.
     *
     * @return array{
     *     valid: bool,
     *     trustedAuthority: bool,
     *     isPdfA: bool,
     *     subFilter: ?string,
     *     signerCn: ?string,
     *     signerOrg: ?string,
     *     certFingerprint: ?string,
     *     sha256: string,
     *     error: ?string
     * }
     */
    public function verifyPdf(string $pdfBytes): array
    {
        $sha256 = hash('sha256', $pdfBytes);
        $isPdfA = str_contains($pdfBytes, 'pdfaid:part') && str_contains($pdfBytes, 'pdfaid:conformance');

        if (!str_starts_with($pdfBytes, '%PDF-')) {
            return [
                'valid' => false,
                'trustedAuthority' => false,
                'isPdfA' => false,
                'subFilter' => null,
                'signerCn' => null,
                'signerOrg' => null,
                'certFingerprint' => null,
                'sha256' => $sha256,
                'error' => 'Le fichier fourni n’est pas un document PDF valide.',
            ];
        }

        if (!preg_match_all(
            '/\/SubFilter\s*\/(ETSI\.CAdES\.detached|adbe\.pkcs7\.detached)\s*\/ByteRange\s*\[\s*0\s+(\d+)\s+(\d+)\s+(\d+)\s*\]/',
            $pdfBytes,
            $matches,
            PREG_SET_ORDER
        )) {
            return [
                'valid' => false,
                'trustedAuthority' => false,
                'isPdfA' => $isPdfA,
                'subFilter' => null,
                'signerCn' => null,
                'signerOrg' => null,
                'certFingerprint' => null,
                'sha256' => $sha256,
                'error' => 'Aucun cachet électronique PAdES ou PKCS#7 détecté dans ce PDF.',
            ];
        }

        $lastSig = end($matches);
        $subFilter = $lastSig[1];
        $b1 = (int) $lastSig[2];
        $b2 = (int) $lastSig[3];
        $b3 = (int) $lastSig[4];
        $totalLen = strlen($pdfBytes);

        // Le ByteRange doit couvrir l'intégralité du fichier jusqu'au dernier octet
        if ($b1 <= 0 || $b2 <= $b1 + 2 || ($b2 + $b3) !== $totalLen) {
            return [
                'valid' => false,
                'trustedAuthority' => false,
                'isPdfA' => $isPdfA,
                'subFilter' => $subFilter,
                'signerCn' => null,
                'signerOrg' => null,
                'certFingerprint' => null,
                'sha256' => $sha256,
                'error' => 'Le document a été modifié après l’apposition du cachet électronique (ByteRange incomplet).',
            ];
        }

        if ($pdfBytes[$b1] !== '<' || $pdfBytes[$b2 - 1] !== '>') {
            return [
                'valid' => false,
                'trustedAuthority' => false,
                'isPdfA' => $isPdfA,
                'subFilter' => $subFilter,
                'signerCn' => null,
                'signerOrg' => null,
                'certFingerprint' => null,
                'sha256' => $sha256,
                'error' => 'Délimiteurs hexadécimaux /Contents corrompus.',
            ];
        }

        $hexContents = substr($pdfBytes, $b1 + 1, $b2 - $b1 - 2);
        $rawPadded = @hex2bin($hexContents);
        if ($rawPadded === false || $rawPadded === '') {
            return [
                'valid' => false,
                'trustedAuthority' => false,
                'isPdfA' => $isPdfA,
                'subFilter' => $subFilter,
                'signerCn' => null,
                'signerOrg' => null,
                'certFingerprint' => null,
                'sha256' => $sha256,
                'error' => 'Jeton cryptographique CMS illisible.',
            ];
        }

        try {
            $cmsDer = $this->extractAsn1DerSequence($rawPadded);
            $detachedContent = substr($pdfBytes, 0, $b1) . substr($pdfBytes, $b2, $b3);

            $verifier = new SignedDataVerifier(
                allowSha1: false,
                requireSigningCertificate: $subFilter === 'ETSI.CAdES.detached',
            );
            $verifiedCertDer = $verifier->verify($cmsDer, $detachedContent);

            $certPem = "-----BEGIN CERTIFICATE-----\n"
                . chunk_split(base64_encode($verifiedCertDer), 64, "\n")
                . "-----END CERTIFICATE-----\n";
            $parsed = openssl_x509_parse($certPem);

            $cn = is_array($parsed) ? (string) ($parsed['subject']['CN'] ?? '') : '';
            $org = is_array($parsed) ? (string) ($parsed['subject']['O'] ?? '') : '';
            $certFingerprint = strtolower(hash('sha256', $verifiedCertDer));

            // 1. Contrôle de la fenêtre de validité temporelle du certificat X.509
            $now = time();
            $validFrom = is_array($parsed) ? (int) ($parsed['validFrom_time_t'] ?? 0) : 0;
            $validTo = is_array($parsed) ? (int) ($parsed['validTo_time_t'] ?? 0) : 0;
            if ($validFrom <= 0 || $validTo <= 0 || $now < $validFrom || $now > $validTo) {
                return [
                    'valid' => false,
                    'trustedAuthority' => false,
                    'isPdfA' => $isPdfA,
                    'subFilter' => $subFilter,
                    'signerCn' => $cn !== '' ? $cn : null,
                    'signerOrg' => $org !== '' ? $org : null,
                    'certFingerprint' => $certFingerprint,
                    'sha256' => $sha256,
                    'error' => 'Le certificat de scellement X.509 est expiré ou hors période de validité.',
                ];
            }

            // 2. Contrôle d'appartenance du certificat au truststore CNEAT / UGD
            $trustedFingerprints = $this->resolveTrustedCertificateFingerprints();
            if (!in_array($certFingerprint, $trustedFingerprints, true)) {
                return [
                    'valid' => false,
                    'trustedAuthority' => false,
                    'isPdfA' => $isPdfA,
                    'subFilter' => $subFilter,
                    'signerCn' => $cn !== '' ? $cn : null,
                    'signerOrg' => $org !== '' ? $org : null,
                    'certFingerprint' => $certFingerprint,
                    'sha256' => $sha256,
                    'error' => 'Certificat signataire non reconnu : ce PDF n’a pas été scellé par une autorité CNEAT / UGD autorisée.',
                ];
            }

            return [
                'valid' => true,
                'trustedAuthority' => true,
                'isPdfA' => $isPdfA,
                'subFilter' => $subFilter,
                'signerCn' => $cn !== '' ? $cn : null,
                'signerOrg' => $org !== '' ? $org : null,
                'certFingerprint' => $certFingerprint,
                'sha256' => $sha256,
                'error' => null,
            ];
        } catch (\Throwable $e) {
            return [
                'valid' => false,
                'trustedAuthority' => false,
                'isPdfA' => $isPdfA,
                'subFilter' => $subFilter,
                'signerCn' => null,
                'signerOrg' => null,
                'certFingerprint' => null,
                'sha256' => $sha256,
                'error' => 'Signature cryptographique invalide : le document a été altéré.',
            ];
        }
    }

    /**
     * @return array{0: int, 1: PdfDictionary}
     */
    private function resolveFirstPage(PdfParser $parser, PdfDictionary $rootDict): array
    {
        if (!isset($rootDict->value['Pages'])) {
            throw new \RuntimeException('Arbre des pages (/Pages) introuvable.');
        }

        $nodeRef = $rootDict->value['Pages'];
        $guard = 0;

        while ($nodeRef instanceof PdfIndirectObjectReference && $guard++ < 30) {
            $objId = (int) $nodeRef->value;
            $indirect = $parser->getIndirectObject($objId);
            $dict = PdfType::resolve($indirect, $parser);

            if (!$dict instanceof PdfDictionary) {
                break;
            }

            $type = isset($dict->value['Type']) ? PdfType::resolve($dict->value['Type'], $parser) : null;
            if ($type instanceof PdfName && $type->value === 'Page') {
                return [$objId, $dict];
            }

            if (!isset($dict->value['Kids'])) {
                break;
            }

            $kids = PdfType::resolve($dict->value['Kids'], $parser);
            if (!$kids instanceof PdfArray || $kids->value === []) {
                break;
            }

            $nodeRef = $kids->value[0];
        }

        throw new \RuntimeException('Impossible de localiser la première page du PDF.');
    }

    private function serializePdfType(PdfType $value): string
    {
        if ($value instanceof PdfNumeric) {
            return is_int($value->value)
                ? (string) $value->value
                : rtrim(rtrim(sprintf('%.5F', $value->value), '0'), '.');
        }

        if ($value instanceof PdfName) {
            return '/' . $value->value;
        }

        if ($value instanceof PdfString) {
            return '(' . $value->value . ')';
        }

        if ($value instanceof PdfHexString) {
            return '<' . $value->value . '>';
        }

        if ($value instanceof PdfBoolean) {
            return $value->value ? 'true' : 'false';
        }

        if ($value instanceof PdfNull) {
            return 'null';
        }

        if ($value instanceof PdfToken) {
            return (string) $value->value;
        }

        if ($value instanceof PdfIndirectObjectReference) {
            return sprintf('%d %d R', $value->value, $value->generationNumber);
        }

        if ($value instanceof PdfArray) {
            $items = array_map(fn(PdfType $item): string => $this->serializePdfType($item), $value->value);
            return '[' . implode(' ', $items) . ']';
        }

        if ($value instanceof PdfDictionary) {
            $parts = [];
            foreach ($value->value as $name => $entry) {
                $parts[] = '/' . $name . ' ' . $this->serializePdfType($entry);
            }
            return '<< ' . implode(' ', $parts) . ' >>';
        }

        if ($value instanceof PdfStream) {
            $streamData = $value->getStream();
            return $this->serializePdfType($value->value) . "\nstream\n" . $streamData . "\nendstream";
        }

        if ($value instanceof PdfIndirectObject) {
            return sprintf("%d %d obj\n%s\nendobj", $value->objectNumber, $value->generationNumber, $this->serializePdfType($value->value));
        }

        throw new \RuntimeException('Type PDF non pris en charge lors de la sérialisation : ' . $value::class);
    }

    /**
     * @param array<int, int> $offsets
     */
    private function buildIncrementalXref(array $offsets): string
    {
        $xref = "xref\n";
        $ids = array_keys($offsets);
        $count = count($ids);
        $i = 0;

        while ($i < $count) {
            $startId = $ids[$i];
            $group = [$offsets[$startId]];
            $j = $i + 1;
            while ($j < $count && $ids[$j] === $ids[$j - 1] + 1) {
                $group[] = $offsets[$ids[$j]];
                $j++;
            }

            $xref .= sprintf("%d %d\n", $startId, count($group));
            foreach ($group as $offset) {
                // Entrée d'exactement 20 octets conformément à ISO 32000-1 §7.5.4
                $xref .= sprintf("%010d 00000 n \n", $offset);
            }
            $i = $j;
        }

        return $xref;
    }

    private function formatPdfDate(\DateTimeImmutable $date): string
    {
        $offset = $date->format('P'); // ex: +03:00
        if ($offset === '+00:00' || $offset === 'Z') {
            return sprintf('(D:%sZ)', $date->format('YmdHis'));
        }

        [$hours, $minutes] = explode(':', $offset);
        return sprintf("(D:%s%s'%s')", $date->format('YmdHis'), $hours, $minutes);
    }

    private function extractAsn1DerSequence(string $paddedBytes): string
    {
        $asn1 = new Asn1();
        $offset = 0;
        $sequence = $asn1->readTlv($paddedBytes, $offset);
        if ($sequence['tag'] !== 0x30) {
            throw new \RuntimeException('Jeton CMS ASN.1 invalide.');
        }

        return substr($paddedBytes, 0, $offset);
    }

    /**
     * @return array{
     *     certDer: string,
     *     privateKey: \OpenSSLAsymmetricKey,
     *     chainDer: list<string>,
     *     subjectCn: string,
     *     subjectSummary: string,
     *     fingerprintSha256: string
     * }
     */
    private function resolveSigningCredentials(): array
    {
        $passphrase = (string) ($this->p12Passphrase ?? '');
        $certPem = null;
        $keyPem = null;
        /** @var list<string> $extraCertsPem */
        $extraCertsPem = [];

        if ($this->p12Path !== null && $this->p12Path !== '' && is_file($this->p12Path)) {
            $p12Raw = file_get_contents($this->p12Path);
            $certs = [];
            if ($p12Raw === false || !openssl_pkcs12_read($p12Raw, $certs, $passphrase)) {
                throw new \RuntimeException('Impossible de lire le certificat PKCS#12 configuré dans PDF_SEAL_P12_PATH.');
            }
            $certPem = (string) $certs['cert'];
            $keyPem = (string) $certs['pkey'];
            if (!empty($certs['extracerts']) && is_array($certs['extracerts'])) {
                $extraCertsPem = array_values(array_map('strval', $certs['extracerts']));
            }
        } elseif (
            $this->certPemPath !== null && $this->certPemPath !== '' && is_file($this->certPemPath)
            && $this->keyPemPath !== null && $this->keyPemPath !== '' && is_file($this->keyPemPath)
        ) {
            $certPem = (string) file_get_contents($this->certPemPath);
            $keyPem = (string) file_get_contents($this->keyPemPath);
        } else {
            if ($this->environment === 'prod') {
                throw new \RuntimeException(
                    'Scellement PAdES refusé en production : aucun certificat qualifié UGD/CNEAT n’est configuré (PDF_SEAL_P12_PATH).'
                );
            }
            [$certPem, $keyPem, $passphrase] = $this->loadOrCreateLocalSealP12();
        }

        $privateKey = openssl_pkey_get_private($keyPem, $passphrase);
        if (!$privateKey instanceof \OpenSSLAsymmetricKey) {
            throw new \RuntimeException('Impossible de charger la clé privée de scellement PDF.');
        }

        $certDer = $this->pemToDer($certPem);
        $chainDer = array_values(array_map(fn(string $pem): string => $this->pemToDer($pem), $extraCertsPem));

        $parsed = openssl_x509_parse($certPem);
        $cn = is_array($parsed) ? (string) ($parsed['subject']['CN'] ?? $this->signerCn) : $this->signerCn;
        $org = is_array($parsed) ? (string) ($parsed['subject']['O'] ?? $this->signerOrg) : $this->signerOrg;

        return [
            'certDer' => $certDer,
            'privateKey' => $privateKey,
            'chainDer' => $chainDer,
            'subjectCn' => $cn,
            'subjectSummary' => sprintf('%s (%s)', $cn, $org),
            'fingerprintSha256' => hash('sha256', $certDer),
        ];
    }

    /**
     * Retourne la liste des empreintes SHA-256 des certificats X.509 autorisés pour la vérification CNEAT/UGD.
     *
     * @return list<string>
     */
    private function resolveTrustedCertificateFingerprints(): array
    {
        $trusted = [];

        if ($this->trustedFingerprintsConfig !== null && trim($this->trustedFingerprintsConfig) !== '') {
            foreach (explode(',', $this->trustedFingerprintsConfig) as $fp) {
                $clean = strtolower(preg_replace('/[^a-fA-F0-9]/', '', $fp) ?? '');
                if (strlen($clean) === 64) {
                    $trusted[] = $clean;
                }
            }
        }

        try {
            $activeCreds = $this->resolveSigningCredentials();
            $trusted[] = strtolower($activeCreds['fingerprintSha256']);
            foreach ($activeCreds['chainDer'] as $caDer) {
                $trusted[] = strtolower(hash('sha256', $caDer));
            }
        } catch (\Throwable) {
            // En prod sans clé locale de signature sur un nœud de vérification pur, seul PDF_SEAL_TRUSTED_FINGERPRINTS fait foi
        }

        return array_values(array_unique($trusted));
    }

    /**
     * Génère et conserve un certificat serveur X.509 / PKCS#12 local (RSA-3072) dans var/certs/
     * uniquement en environnement dev/test, chiffré par une clé dérivée en mémoire (aucun fichier .secret en clair).
     *
     * @return array{0: string, 1: string, 2: string}
     */
    private function loadOrCreateLocalSealP12(): array
    {
        if (!is_dir($this->certsDir) && !mkdir($dir = $this->certsDir, 0700, true) && !is_dir($dir)) {
            throw new \RuntimeException(sprintf('Impossible de créer le répertoire des certificats "%s".', $this->certsDir));
        }

        $localP12Path = rtrim($this->certsDir, '/\\') . '/' . basename($this->localP12Filename);
        $legacySecretPath = preg_replace('/\.p12$/i', '.secret', $localP12Path) ?: ($localP12Path . '.secret');
        $kdfSecret = $this->appSecret !== '' ? $this->appSecret : $this->certsDir;
        $derivedPassphrase = hash_hmac('sha256', self::DEV_P12_KDF_CONTEXT, $kdfSecret);

        // Migration transparente si un ancien fichier .secret existait en dev, puis suppression définitive du fichier .secret
        if (is_file($legacySecretPath)) {
            $legacyPass = trim((string) file_get_contents($legacySecretPath));
            @unlink($legacySecretPath);
            if (is_file($localP12Path)) {
                $raw = file_get_contents($localP12Path);
                $certs = [];
                if ($raw !== false && openssl_pkcs12_read($raw, $certs, $legacyPass)) {
                    $reEncryptedP12 = '';
                    if (openssl_pkcs12_export((string) $certs['cert'], $reEncryptedP12, (string) $certs['pkey'], $derivedPassphrase)) {
                        file_put_contents($localP12Path, $reEncryptedP12);
                        @chmod($localP12Path, 0600);
                    }
                    return [(string) $certs['cert'], (string) $certs['pkey'], ''];
                }
            }
        }

        if (is_file($localP12Path)) {
            $raw = file_get_contents($localP12Path);
            $certs = [];
            if ($raw !== false && openssl_pkcs12_read($raw, $certs, $derivedPassphrase)) {
                return [(string) $certs['cert'], (string) $certs['pkey'], ''];
            }
        }

        $opensslCnf = rtrim($this->certsDir, '/\\') . '/openssl_seal_' . bin2hex(random_bytes(4)) . '.cnf';
        file_put_contents(
            $opensslCnf,
            sprintf(
                <<<'CNF'
[ req ]
default_bits = %d
default_md = sha256
distinguished_name = req_dn
x509_extensions = v3_seal
prompt = no

[ req_dn ]
C = %s
ST = %s
L = %s
O = %s
OU = %s
CN = %s

[ v3_seal ]
basicConstraints = critical,CA:FALSE
keyUsage = critical,digitalSignature,nonRepudiation
subjectKeyIdentifier = hash
CNF,
                $this->rsaBits,
                $this->signerCountry,
                $this->signerState,
                $this->signerLocality,
                $this->signerOrg,
                $this->signerOu,
                $this->signerCn
            )
        );

        try {
            $opensslOptions = [
                'config' => $opensslCnf,
                'private_key_bits' => $this->rsaBits,
                'private_key_type' => OPENSSL_KEYTYPE_RSA,
                'digest_alg' => 'sha256',
                'x509_extensions' => 'v3_seal',
            ];

            $privKey = openssl_pkey_new($opensslOptions);
            if ($privKey === false) {
                throw new \RuntimeException('Échec de génération de la clé RSA OpenSSL pour le cachet électronique.');
            }

            $dn = [
                'countryName' => $this->signerCountry,
                'stateOrProvinceName' => $this->signerState,
                'localityName' => $this->signerLocality,
                'organizationName' => $this->signerOrg,
                'organizationalUnitName' => $this->signerOu,
                'commonName' => $this->signerCn,
            ];

            $csr = openssl_csr_new($dn, $privKey, $opensslOptions);
            if ($csr === false) {
                throw new \RuntimeException('Échec de création du CSR X.509 OpenSSL.');
            }

            $x509 = openssl_csr_sign($csr, null, $privKey, $this->validityDays, $opensslOptions, random_int(100000, 999999999));
            if ($x509 === false) {
                throw new \RuntimeException('Échec de signature du certificat X.509 OpenSSL.');
            }

            $certPem = '';
            $keyPem = '';
            $p12Bytes = '';

            if (
                !openssl_x509_export($x509, $certPem)
                || !openssl_pkey_export($privKey, $keyPem, null, $opensslOptions)
                || !openssl_pkcs12_export($x509, $p12Bytes, $privKey, $derivedPassphrase, $opensslOptions)
            ) {
                throw new \RuntimeException('Échec d’exportation du trousseau PKCS#12.');
            }
        } finally {
            if (is_file($opensslCnf)) {
                @unlink($opensslCnf);
            }
        }

        file_put_contents($localP12Path, $p12Bytes);
        @chmod($localP12Path, 0600);

        return [$certPem, $keyPem, ''];
    }

    private function pemToDer(string $pem): string
    {
        $clean = preg_replace('/-----BEGIN [^-]+-----|-----END [^-]+-----|\s+/', '', $pem) ?? '';
        $der = base64_decode($clean, true);
        if ($der === false || $der === '') {
            throw new \RuntimeException('Certificat X.509 PEM invalide.');
        }

        return $der;
    }
}
