<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\Diplome;
use App\Entity\DiplomeObtenu;
use App\Entity\Equivalence;
use App\Entity\User;
use App\EventSubscriber\EquivalenceWorkflowNotificationSubscriber;
use App\Security\UserChecker;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAccountStatusException;
use Symfony\Component\Workflow\Event\CompletedEvent;
use Symfony\Component\Workflow\Marking;
use Symfony\Component\Workflow\Transition;

final class WorkflowNotificationAndUserCheckerTest extends TestCase
{
    public function testUserCheckerBlocksUnverifiedCandidateAndAllowsVerifiedOrStaff(): void
    {
        $checker = new UserChecker();

        $verifiedCandidate = (new User())
            ->setEmail('candidat.verifie@example.mg')
            ->setRoles(['ROLE_CANDIDAT'])
            ->setIsVerified(true);
        $checker->checkPreAuth($verifiedCandidate);

        $legacyAdmin = (new User())
            ->setEmail('admin@example.mg')
            ->setRoles(['ROLE_ADMIN'])
            ->setIsVerified(false);
        $checker->checkPreAuth($legacyAdmin);

        $unverifiedCandidate = (new User())
            ->setEmail('nouveau@example.mg')
            ->setRoles(['ROLE_CANDIDAT'])
            ->setIsVerified(false);

        $this->expectException(CustomUserMessageAccountStatusException::class);
        $checker->checkPreAuth($unverifiedCandidate);
    }

    public function testDiplomeObtenuUtf8AndCniNormalization(): void
    {
        $obtenu = (new DiplomeObtenu())
            ->setNom('  andrianaivo éric ')
            ->setPrenom(' hélène ')
            ->setNumeroCni('101 234 567 890');

        self::assertSame('andrianaivo éric', $obtenu->getNom());
        self::assertSame('ANDRIANAIVO ÉRIC', $obtenu->getNomNormalise());
        self::assertSame('HÉLÈNE', $obtenu->getPrenomNormalise());
        self::assertSame('101234567890', $obtenu->getNumeroCni());
    }

    public function testWorkflowSubscriberSendsEmailWithEscapedObservationAndSwallowsSmtpFailure(): void
    {
        $diplome = (new Diplome())->setTitre('Master Génie Logiciel');
        $equivalence = (new Equivalence())
            ->setNumeroDossier('42/2026')
            ->setNom('Rakoto')
            ->setPrenom('Soa')
            ->setEmail('soa.rakoto@example.mg')
            ->setDiplomeReference($diplome)
            ->setObservation('Veuillez fournir le relevé S4 <original>.');

        $ref = new \ReflectionProperty(Equivalence::class, 'id');
        $ref->setValue($equivalence, 42);

        $capturedEmails = [];
        $mailer = $this->createMock(MailerInterface::class);
        $mailer->expects(self::exactly(2))
            ->method('send')
            ->willReturnCallback(static function (Email $email) use (&$capturedEmails): void {
                $capturedEmails[] = $email;
                if (count($capturedEmails) === 2) {
                    throw new TransportException('SMTP indisponible');
                }
            });

        $urlGenerator = $this->createStub(UrlGeneratorInterface::class);
        $urlGenerator->method('generate')
            ->willReturn('https://equivalence.gov.mg/equivalence/42/edit');

        $subscriber = new EquivalenceWorkflowNotificationSubscriber(
            $mailer,
            $urlGenerator,
            new NullLogger(),
            'no-reply@equivalence.gov.mg'
        );

        // 1. Transition ask_modification -> envoie l'e-mail contenant le motif échappé
        $askModEvent = new CompletedEvent(
            $equivalence,
            new Marking(['draft' => 1]),
            new Transition('ask_modification', ['in_committee'], ['draft'])
        );
        $subscriber->onWorkflowCompleted($askModEvent);

        self::assertCount(1, $capturedEmails);
        self::assertStringContainsString('42/2026', (string) $capturedEmails[0]->getSubject());
        self::assertStringContainsString('&lt;original&gt;', (string) $capturedEmails[0]->getHtmlBody());

        // 2. Transition interne send_to_committee -> aucun e-mail envoyé
        $internalEvent = new CompletedEvent(
            $equivalence,
            new Marking(['in_committee' => 1]),
            new Transition('send_to_committee', ['in_review'], ['in_committee'])
        );
        $subscriber->onWorkflowCompleted($internalEvent);
        self::assertCount(1, $capturedEmails);

        // 3. Transition approve avec panne SMTP -> exception interceptée sans faire échouer le workflow
        $approveEvent = new CompletedEvent(
            $equivalence,
            new Marking(['approved' => 1]),
            new Transition('approve', ['in_committee'], ['approved'])
        );
        $subscriber->onWorkflowCompleted($approveEvent);
        self::assertCount(2, $capturedEmails);
    }
}
