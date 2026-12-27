<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use App\Entity\Equivalence;
use App\Enum\EquivalenceDecision;
use App\Enum\EquivalenceTransition;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Workflow\Event\CompletedEvent;

/**
 * Envoie automatiquement les notifications e-mail au candidat lors des transitions
 * du workflow d'équivalence (soumission, analyse, demande de modification, approbation, rejet).
 */
final class EquivalenceWorkflowNotificationSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private readonly MailerInterface $mailer,
        private readonly UrlGeneratorInterface $urlGenerator,
        private readonly LoggerInterface $logger,
        #[Autowire('%admin_email%')]
        private readonly string $senderEmail,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            'workflow.equivalence_state_machine.completed' => 'onWorkflowCompleted',
        ];
    }

    public function onWorkflowCompleted(CompletedEvent $event): void
    {
        $subject = $event->getSubject();
        if (!$subject instanceof Equivalence) {
            return;
        }

        $transitionName = $event->getTransition()?->getName() ?? '';
        if (!in_array($transitionName, EquivalenceTransition::notifiedValues(), true)) {
            return;
        }

        $recipient = $subject->getEmail() ?? $subject->getUser()?->getEmail();
        if ($recipient === null || trim($recipient) === '') {
            return;
        }

        [$emailSubject, $htmlBody] = $this->buildEmailContent($subject, $transitionName);

        try {
            $email = (new Email())
                ->from($this->senderEmail)
                ->to($recipient)
                ->subject($emailSubject)
                ->html($htmlBody);

            $this->mailer->send($email);

            $this->logger->info('Notification workflow envoyée au candidat', [
                'dossier_id' => $subject->getId(),
                'numero' => $subject->getNumeroDossier(),
                'transition' => $transitionName,
                'recipient' => $recipient,
            ]);
        } catch (\Throwable $e) {
            // Une indisponibilité SMTP ne doit jamais annuler une décision administrative enregistrée
            $this->logger->error('Échec d’envoi de la notification workflow', [
                'dossier_id' => $subject->getId(),
                'transition' => $transitionName,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * @return array{0: string, 1: string}
     */
    public function buildEmailContent(Equivalence $equivalence, string $transition): array
    {
        $numero = $this->escape($equivalence->getNumeroDossier());
        $candidat = $this->escape($equivalence->getNomComplet() ?: 'Candidat');
        $diplome = $this->escape($equivalence->getDiplomeTitre());
        $observation = trim((string) $equivalence->getObservation());
        $classement = $this->escape($equivalence->getClassementComplet() ?? $equivalence->getClassement() ?? EquivalenceDecision::DEFAULT_CLASSEMENT);

        $dossierUrl = $equivalence->getId() !== null
            ? $this->escape($this->urlGenerator->generate('equivalence_show', ['id' => $equivalence->getId()], UrlGeneratorInterface::ABSOLUTE_URL))
            : '';
        $editUrl = $equivalence->getId() !== null
            ? $this->escape($this->urlGenerator->generate('equivalence_edit', ['id' => $equivalence->getId()], UrlGeneratorInterface::ABSOLUTE_URL))
            : $dossierUrl;

        $observationBlock = $observation !== ''
            ? sprintf(
                '<div style="background:#f8fafc;border-left:4px solid #1d4ed8;padding:12px 16px;margin:14px 0;">'
                . '<strong>Observation / Motif :</strong><br>%s</div>',
                nl2br($this->escape($observation))
            )
            : '';

        return match ($transition) {
            'submit' => [
                sprintf('Accusé de réception — Dossier d’équivalence n° %s', $equivalence->getNumeroDossier()),
                sprintf(
                    '<p>Bonjour <strong>%s</strong>,</p>'
                    . '<p>Votre demande d’équivalence n° <strong>%s</strong> relative au diplôme <em>%s</em> a bien été soumise auprès de la CNEAT.</p>'
                    . '<p>Vous serez informé(e) par e-mail à chaque étape de son instruction.</p>'
                    . ($dossierUrl !== '' ? sprintf('<p><a href="%s">Consulter mon dossier en ligne</a></p>', $dossierUrl) : ''),
                    $candidat,
                    $numero,
                    $diplome
                ),
            ],
            'start_review' => [
                sprintf('Mise en instruction — Dossier n° %s', $equivalence->getNumeroDossier()),
                sprintf(
                    '<p>Bonjour <strong>%s</strong>,</p>'
                    . '<p>Votre dossier n° <strong>%s</strong> (<em>%s</em>) est désormais en cours d’analyse administrative.</p>'
                    . ($dossierUrl !== '' ? sprintf('<p><a href="%s">Suivre l’avancement de mon dossier</a></p>', $dossierUrl) : ''),
                    $candidat,
                    $numero,
                    $diplome
                ),
            ],
            'ask_modification' => [
                sprintf('Action requise : complément d’information — Dossier n° %s', $equivalence->getNumeroDossier()),
                sprintf(
                    '<p>Bonjour <strong>%s</strong>,</p>'
                    . '<p>La Commission CNEAT vous invite à compléter ou rectifier votre dossier n° <strong>%s</strong> (<em>%s</em>) avant nouvelle soumission.</p>'
                    . '%s'
                    . ($editUrl !== '' ? sprintf('<p><a href="%s">Modifier et compléter mon dossier</a></p>', $editUrl) : ''),
                    $candidat,
                    $numero,
                    $diplome,
                    $observationBlock
                ),
            ],
            'approve' => [
                sprintf('Décision favorable — Équivalence approuvée (Dossier n° %s)', $equivalence->getNumeroDossier()),
                sprintf(
                    '<p>Bonjour <strong>%s</strong>,</p>'
                    . '<p>Nous avons le plaisir de vous informer que la Commission Nationale des Équivalences Administratives des Titres (CNEAT) a émis un <strong>avis favorable</strong> pour votre dossier n° <strong>%s</strong> (<em>%s</em>).</p>'
                    . '<p><strong>Classement retenu :</strong> %s</p>'
                    . '%s'
                    . ($dossierUrl !== '' ? sprintf('<p><a href="%s">Consulter mon dossier et télécharger mon extrait PDF scellé</a></p>', $dossierUrl) : ''),
                    $candidat,
                    $numero,
                    $diplome,
                    $classement,
                    $observationBlock
                ),
            ],
            'reject' => [
                sprintf('Décision relative à votre demande d’équivalence — Dossier n° %s', $equivalence->getNumeroDossier()),
                sprintf(
                    '<p>Bonjour <strong>%s</strong>,</p>'
                    . '<p>Après examen de votre dossier n° <strong>%s</strong> relatif au titre <em>%s</em>, la Commission CNEAT n’a pas pu donner une suite favorable à votre demande.</p>'
                    . '%s'
                    . ($dossierUrl !== '' ? sprintf('<p><a href="%s">Consulter le détail de mon dossier</a></p>', $dossierUrl) : ''),
                    $candidat,
                    $numero,
                    $diplome,
                    $observationBlock
                ),
            ],
            default => [
                sprintf('Mise à jour de votre dossier n° %s', $equivalence->getNumeroDossier()),
                sprintf('<p>Bonjour <strong>%s</strong>, le statut de votre dossier n° <strong>%s</strong> a été mis à jour.</p>', $candidat, $numero),
            ],
        };
    }

    private function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
