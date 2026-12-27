<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\DiplomeDomaine;
use App\Enum\DiplomeNiveau;
use App\Repository\DiplomeRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: DiplomeRepository::class)]
#[ORM\Table(name: 'diplome')]
#[ORM\HasLifecycleCallbacks]
class Diplome
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_REJECTED = 'rejected';
    public const STATUSES = [self::STATUS_PENDING, self::STATUS_APPROVED, self::STATUS_REJECTED];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank(message: 'Le titre du diplôme est obligatoire')]
    private ?string $titre = null;

    #[ORM\Column(length: 100, nullable: true)]
    private ?string $domaine = null;

    #[ORM\Column(length: 50, nullable: true)]
    private ?string $niveau = null;

    #[ORM\Column(length: 20, nullable: true)]
    private ?string $duree = null;

    #[ORM\ManyToOne(targetEntity: Etablissement::class, inversedBy: 'diplomes')]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Etablissement $etablissement = null;

    /** @var Collection<int, Equivalence> */
    #[ORM\OneToMany(mappedBy: 'diplomeReference', targetEntity: Equivalence::class)]
    private Collection $equivalences;

    /** @var Collection<int, RegleEquivalence> */
    #[ORM\OneToMany(mappedBy: 'diplome', targetEntity: RegleEquivalence::class, cascade: ['persist'], orphanRemoval: true)]
    private Collection $reglesEquivalence;

    #[ORM\Column(length: 20, options: ['default' => 'pending'])]
    #[Assert\Choice(choices: self::STATUSES)]
    private string $validationStatus = self::STATUS_PENDING;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: true)]
    private ?User $proposedBy = null;

    #[ORM\ManyToOne(targetEntity: Etablissement::class)]
    #[ORM\JoinColumn(nullable: true)]
    private ?Etablissement $etablissementSource = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: true)]
    private ?User $createdBy = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: true)]
    private ?User $updatedBy = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: true)]
    private ?User $approvedBy = null;

    #[ORM\Column(type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $approvedAt = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: true)]
    private ?User $rejectedBy = null;

    #[ORM\Column(type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $rejectedAt = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $updatedAt = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $organisme = null;

    public function __construct()
    {
        $this->equivalences = new ArrayCollection();
        $this->reglesEquivalence = new ArrayCollection();
        $this->createdAt = new \DateTimeImmutable();
    }

    #[ORM\PrePersist]
    public function onPrePersist(): void
    {
        $this->createdAt = new \DateTimeImmutable();
    }

    #[ORM\PreUpdate]
    public function onPreUpdate(): void
    {
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getTitre(): ?string
    {
        return $this->titre;
    }

    public function setTitre(?string $titre): self
    {
        $this->titre = $titre !== null ? trim($titre) : null;
        return $this;
    }

    public function getDomaine(): ?string
    {
        return $this->domaine;
    }

    public function setDomaine(DiplomeDomaine|string|null $domaine): self
    {
        if ($domaine instanceof DiplomeDomaine) {
            $this->domaine = $domaine->value;
        } else {
            $trimmed = trim((string) $domaine);
            $this->domaine = $trimmed !== '' ? $trimmed : null;
        }
        return $this;
    }

    public function getNiveau(): ?string
    {
        return $this->niveau;
    }

    public function setNiveau(DiplomeNiveau|string|null $niveau): self
    {
        if ($niveau instanceof DiplomeNiveau) {
            $this->niveau = $niveau->value;
        } else {
            $trimmed = trim((string) $niveau);
            $this->niveau = $trimmed !== '' ? $trimmed : null;
        }
        return $this;
    }

    public function getDuree(): ?string
    {
        return $this->duree;
    }

    public function setDuree(string|int|null $duree): self
    {
        if ($duree === null) {
            $this->duree = null;
        } else {
            $trimmed = trim((string) $duree);
            $this->duree = $trimmed !== '' ? $trimmed : null;
        }
        return $this;
    }

    public function getOrganisme(): ?string
    {
        return $this->organisme;
    }

    public function setOrganisme(?string $organisme): self
    {
        $trimmed = trim((string) $organisme);
        $this->organisme = $trimmed !== '' ? $trimmed : null;
        return $this;
    }

    public function getEtablissement(): ?Etablissement
    {
        return $this->etablissement;
    }

    public function setEtablissement(?Etablissement $etablissement): self
    {
        if ($this->etablissement === $etablissement) {
            return $this;
        }

        $previous = $this->etablissement;
        $this->etablissement = $etablissement;

        if ($previous !== null) {
            $previous->removeDiplome($this);
        }
        if ($etablissement !== null) {
            $etablissement->addDiplome($this);
        }

        return $this;
    }

    /** @return Collection<int, Equivalence> */
    public function getEquivalences(): Collection
    {
        return $this->equivalences;
    }

    public function addEquivalence(Equivalence $equivalence): self
    {
        if (!$this->equivalences->contains($equivalence)) {
            $this->equivalences->add($equivalence);
            $equivalence->setDiplomeReference($this);
        }
        return $this;
    }

    public function removeEquivalence(Equivalence $equivalence): self
    {
        if ($this->equivalences->removeElement($equivalence) && $equivalence->getDiplomeReference() === $this) {
            $equivalence->setDiplomeReference(null);
        }
        return $this;
    }

    /** @return Collection<int, RegleEquivalence> */
    public function getReglesEquivalence(): Collection
    {
        return $this->reglesEquivalence;
    }

    public function addRegleEquivalence(RegleEquivalence $regle): self
    {
        if (!$this->reglesEquivalence->contains($regle)) {
            $this->reglesEquivalence->add($regle);
            $regle->setDiplome($this);
        }
        return $this;
    }

    public function removeRegleEquivalence(RegleEquivalence $regle): self
    {
        if ($this->reglesEquivalence->removeElement($regle) && $regle->getDiplome() === $this) {
            $regle->setDiplome(null);
        }
        return $this;
    }

    public function getValidationStatus(): string
    {
        return $this->validationStatus;
    }

    public function setValidationStatus(string $validationStatus): self
    {
        if (!in_array($validationStatus, self::STATUSES, true)) {
            throw new \InvalidArgumentException('Statut de validation invalide');
        }
        $this->validationStatus = $validationStatus;
        return $this;
    }

    public function getProposedBy(): ?User
    {
        return $this->proposedBy;
    }

    public function setProposedBy(?User $proposedBy): self
    {
        $this->proposedBy = $proposedBy;
        return $this;
    }

    public function getEtablissementSource(): ?Etablissement
    {
        return $this->etablissementSource;
    }

    public function setEtablissementSource(?Etablissement $etablissementSource): self
    {
        $this->etablissementSource = $etablissementSource;
        return $this;
    }

    public function getCreatedBy(): ?User
    {
        return $this->createdBy;
    }

    public function setCreatedBy(?User $createdBy): self
    {
        $this->createdBy = $createdBy;
        return $this;
    }

    public function getUpdatedBy(): ?User
    {
        return $this->updatedBy;
    }

    public function setUpdatedBy(?User $updatedBy): self
    {
        $this->updatedBy = $updatedBy;
        return $this;
    }

    public function getApprovedBy(): ?User
    {
        return $this->approvedBy;
    }

    public function setApprovedBy(?User $approvedBy): self
    {
        $this->approvedBy = $approvedBy;
        return $this;
    }

    public function getApprovedAt(): ?\DateTimeImmutable
    {
        return $this->approvedAt;
    }

    public function setApprovedAt(?\DateTimeImmutable $approvedAt): self
    {
        $this->approvedAt = $approvedAt;
        return $this;
    }

    public function getRejectedBy(): ?User
    {
        return $this->rejectedBy;
    }

    public function setRejectedBy(?User $rejectedBy): self
    {
        $this->rejectedBy = $rejectedBy;
        return $this;
    }

    public function getRejectedAt(): ?\DateTimeImmutable
    {
        return $this->rejectedAt;
    }

    public function setRejectedAt(?\DateTimeImmutable $rejectedAt): self
    {
        $this->rejectedAt = $rejectedAt;
        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function setCreatedAt(\DateTimeImmutable $createdAt): self
    {
        $this->createdAt = $createdAt;
        return $this;
    }

    public function getUpdatedAt(): ?\DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function setUpdatedAt(?\DateTimeImmutable $updatedAt): self
    {
        $this->updatedAt = $updatedAt;
        return $this;
    }

    public function getRegleActive(): ?RegleEquivalence
    {
        $today = new \DateTimeImmutable('today');
        $activeRule = null;

        foreach ($this->reglesEquivalence as $rule) {
            if (!$rule->isActif() || $rule->isDeleted()) {
                continue;
            }
            $dateDebut = $rule->getDateDebut()?->setTime(0, 0, 0);
            $dateFin = $rule->getDateFin()?->setTime(0, 0, 0);

            if ($dateDebut !== null && $dateDebut <= $today && ($dateFin === null || $dateFin >= $today)) {
                if (
                    $activeRule === null
                    || $dateDebut > $activeRule->getDateDebut()?->setTime(0, 0, 0)
                    || ($dateDebut == $activeRule->getDateDebut()?->setTime(0, 0, 0) && ($rule->getId() ?? 0) >= ($activeRule->getId() ?? 0))
                ) {
                    $activeRule = $rule;
                }
            }
        }

        return $activeRule;
    }

    public function isPending(): bool
    {
        return $this->validationStatus === self::STATUS_PENDING;
    }

    public function isApproved(): bool
    {
        return $this->validationStatus === self::STATUS_APPROVED;
    }

    public function isRejected(): bool
    {
        return $this->validationStatus === self::STATUS_REJECTED;
    }

    public function getDisplayName(): string
    {
        $name = $this->titre ?? 'Sans titre';
        if ($this->etablissement !== null) {
            $name .= ' (' . $this->etablissement->getNom() . ')';
        }
        return $name;
    }

    public function __toString(): string
    {
        return $this->getDisplayName();
    }
}
