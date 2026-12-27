<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Service\ArreteGenerator;
use App\Service\DocumentUploader;
use App\Service\PadesPdfSealer;
use App\Service\QrCodeGenerator;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\String\Slugger\AsciiSlugger;

final class PdfArchiveAndSealTest extends TestCase
{
    public function testGeneratesCompliantPdfA3bWithQrCodeAndVerifiablePadesSeal(): void
    {
        $projectDir = dirname(__DIR__, 2);

        // 1. QR Code PNG Data URI
        $qrGenerator = new QrCodeGenerator();
        $qrDataUri = $qrGenerator->generate('https://equivalence.gov.mg/verifier-arrete/a1b2c3d4e5f60123456789abcdef0123a1b2c3d4e5f60123456789abcdef0123');
        self::assertStringStartsWith('data:image/png;base64,', $qrDataUri);

        // 2. ISO 19005-3 (PDF/A-3b) generation via mPDF
        $arreteGenerator = new ArreteGenerator($projectDir . '/var/tmp/mpdf');
        $html = <<<HTML
<!DOCTYPE html>
<html lang="fr">
<head><meta charset="UTF-8"><title>Arrêté 001/2026</title></head>
<body>
    <h1>ARRÊTÉ N° 001/2026 – CNEAT</h1>
    <p>Titulaire : RAKOTO ÉMILE — Équivalence Master Informatique (Catégorie VIII +02 ans).</p>
    <img src="{$qrDataUri}" alt="QR Code CNEAT" style="width: 72px; height: 72px;">
</body>
</html>
HTML;

        $pdfABytes = $arreteGenerator->generatePdfBytes($html, 'Arrêté n° 001/2026');
        self::assertStringStartsWith('%PDF-', $pdfABytes);
        self::assertStringContainsString('pdfaid:part', $pdfABytes);
        self::assertStringContainsString('pdfaid:conformance', $pdfABytes);
        self::assertStringContainsString('/OutputIntents', $pdfABytes);

        // 3. PAdES-B-B (ETSI.CAdES.detached / SHA-256) incremental server seal
        $sealer = new PadesPdfSealer($projectDir . '/var/certs', null, null, null, null, 'dev', 'cneat-dev-secret');
        $sealed = $sealer->sealPdf($pdfABytes, [
            'reason' => 'Arrêté officiel CNEAT n° 001/2026 (Loi n° 2014-025)',
        ]);

        // SEC-06: Verify no plaintext .secret file remains next to cneat_seal.p12
        self::assertFileDoesNotExist($projectDir . '/var/certs/cneat_seal.secret');

        self::assertSame(64, strlen($sealed->sha256));
        self::assertSame(hash('sha256', $sealed->pdfBytes), $sealed->sha256);

        // 4. Cryptographic signature, truststore authority & PDF/A conformance verification
        $verification = $sealer->verifyPdf($sealed->pdfBytes);
        self::assertTrue($verification['valid'], (string) $verification['error']);
        self::assertTrue($verification['trustedAuthority']);
        self::assertTrue($verification['isPdfA']);
        self::assertSame('ETSI.CAdES.detached', $verification['subFilter']);
        self::assertSame('Cachet Serveur CNEAT - Madagascar', $verification['signerCn']);
        self::assertNull($verification['error']);

        // 5. Structural ISO 32000-1 incremental xref & catalog verification via FPDI PdfReader
        $parser = new \setasign\Fpdi\PdfParser\PdfParser(
            \setasign\Fpdi\PdfParser\StreamReader::createByString($sealed->pdfBytes)
        );
        $reader = new \setasign\Fpdi\PdfReader\PdfReader($parser);
        self::assertSame(1, $reader->getPageCount());
        $rootObj = $parser->getCrossReference()->getIndirectObject(
            (int) $parser->getCrossReference()->getTrailer()->value['Root']->value
        );
        $rootDict = \setasign\Fpdi\PdfParser\Type\PdfType::resolve($rootObj, $parser);
        self::assertInstanceOf(\setasign\Fpdi\PdfParser\Type\PdfDictionary::class, $rootDict);
        self::assertArrayHasKey('AcroForm', $rootDict->value);
        self::assertArrayHasKey('OutputIntents', $rootDict->value);
        self::assertArrayHasKey('Metadata', $rootDict->value);

        // 6. Tamper detection: altering 1 byte inside signed document invalidates signature
        $tamperedBody = substr($sealed->pdfBytes, 0, 120)
            . ($sealed->pdfBytes[120] === 'A' ? 'B' : 'A')
            . substr($sealed->pdfBytes, 121);
        $tamperedCheck = $sealer->verifyPdf($tamperedBody);
        self::assertFalse($tamperedCheck['valid']);

        // 7. Tamper detection: appending unsigned bytes after %%EOF invalidates ByteRange check
        $appendedCheck = $sealer->verifyPdf($sealed->pdfBytes . '%unsigned');
        self::assertFalse($appendedCheck['valid']);

        // 8. SEC-01: A forged PDF signed by an untrusted third-party certificate MUST be rejected
        $rogueDir = sys_get_temp_dir() . '/cneat_rogue_' . bin2hex(random_bytes(4));
        mkdir($rogueDir, 0700, true);
        try {
            $rogueSealer = new PadesPdfSealer($rogueDir . '/var/certs', null, null, null, null, 'test', 'rogue-secret');
            $forgedPdf = $rogueSealer->sealPdf($pdfABytes, ['reason' => 'Faux arrêté forgé']);

            // Verified against the official CNEAT sealer truststore -> MUST fail trust check!
            $forgedVerification = $sealer->verifyPdf($forgedPdf->pdfBytes);
            self::assertFalse($forgedVerification['valid']);
            self::assertFalse($forgedVerification['trustedAuthority']);
            self::assertStringContainsString('non reconnu', (string) $forgedVerification['error']);
        } finally {
            foreach (glob($rogueDir . '/var/certs/*') ?: [] as $f) {
                @unlink($f);
            }
            @rmdir($rogueDir . '/var/certs');
            @rmdir($rogueDir . '/var');
            @rmdir($rogueDir);
        }
    }

    public function testProductionRefusesSelfSignedFallbackAndBlocksSsrfAndActivePdfPayloads(): void
    {
        $projectDir = dirname(__DIR__, 2);

        // SEC-06: Production mode without configured PKCS#12 certificate must refuse silent self-signed fallback
        $prodSealer = new PadesPdfSealer($projectDir . '/var/certs', null, null, null, null, 'prod', 'prod-secret');
        $arreteGenerator = new ArreteGenerator($projectDir . '/var/tmp/mpdf');
        $minimalPdf = $arreteGenerator->generatePdfBytes('<!DOCTYPE html><html lang="fr"><body><h1>Test</h1></body></html>');

        try {
            $prodSealer->sealPdf($minimalPdf);
            self::fail('Production PadesPdfSealer must refuse silent self-signed fallback.');
        } catch (\RuntimeException $e) {
            self::assertStringContainsString('production', $e->getMessage());
        }

        // SEC-05: SSRF / LFI protection in ArreteGenerator
        try {
            $arreteGenerator->assertSafeInternalHtml('<img src="http://169.254.169.254/latest/meta-data/">');
            self::fail('External HTTP image in PDF HTML must be blocked.');
        } catch (\InvalidArgumentException $e) {
            self::assertStringContainsString('SSRF/LFI', $e->getMessage());
        }

        // SEC-09: Active JavaScript inside uploaded PDF must be rejected by DocumentUploader
        $uploader = new DocumentUploader(new AsciiSlugger(), new NullLogger(), sys_get_temp_dir());
        $maliciousPdfPath = tempnam(sys_get_temp_dir(), 'malpdf_');
        self::assertNotFalse($maliciousPdfPath);
        file_put_contents($maliciousPdfPath, "%PDF-1.7\n1 0 obj << /Type /Catalog /OpenAction << /S /JavaScript /JS (app.alert(1)) >> >> endobj\n%%EOF");

        try {
            $uploader->assertSafePdfContent($maliciousPdfPath);
            self::fail('PDF containing /JavaScript must be rejected.');
        } catch (\RuntimeException $e) {
            self::assertStringContainsString('scripts ou actions actives', $e->getMessage());
        } finally {
            @unlink($maliciousPdfPath);
        }
    }
}
