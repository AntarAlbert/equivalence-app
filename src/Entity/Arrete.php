<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\ArreteRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: ArreteRepository::class)]
#[ORM\Table(name: 'arrete')]
#[ORM\HasLifecycleCallbacks]
class Arrete
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 50, unique: true)]
    #[Assert\NotBlank]
    private string $numeroArrete = '';

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    #[Assert\NotNull]
    private \DateTimeImmutable $dateArrete;

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank]
    private string $titre = '';

    #[ORM\OneToOne(inversedBy: 'arrete')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?Equivalence $equivalence = null;

    /** @var Collection<int, ArreteConsiderant> */
    #[ORM\OneToMany(
        mappedBy: 'arrete',
        targetEntity: ArreteConsiderant::class,
        cascade: ['persist', 'remove'],
        orphanRemoval: true
    )]
    private Collection $arreteConsiderants;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $articleDispositif = null;

    #[ORM\Column(length: 64, unique: true, nullable: true)]
    private ?string $verificationToken = null;

    #[ORM\Column(length: 64, nullable: true)]
    private ?string $pdfSha256 = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $signedPdfFilename = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $sealedAt = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $signerSubject = null;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $updatedAt = null;

    public function __construct()
    {
        $this->arreteConsiderants = new ArrayCollection();
        $this->createdAt = new \DateTimeImmutable();
        $this->dateArrete = new \DateTimeImmutable('today');
        $this->verificationToken = bin2hex(random_bytes(32));
    }

    #[ORM\PrePersist]
    public function ensureVerificationToken(): void
    {
        if ($this->verificationToken === null || $this->verificationToken === '') {
            $this->verificationToken = bin2hex(random_bytes(32));
        }
    }

    #[ORM\PreUpdate]
    public function setUpdatedAtValue(): void
    {
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getNumeroArrete(): string
    {
        return $this->numeroArrete;
    }

    public function setNumeroArrete(string $numeroArrete): self
    {
        $this->numeroArrete = trim($numeroArrete);
        return $this;
    }

    public function getDateArrete(): \DateTimeImmutable
    {
        return $this->dateArrete;
    }

    public function setDateArrete(\DateTimeImmutable $dateArrete): self
    {
        $this->dateArrete = $dateArrete;
        return $this;
    }

    public function getTitre(): string
    {
        return $this->titre;
    }

    public function setTitre(string $titre): self
    {
        $this->titre = trim($titre);
        return $this;
    }

    public function getEquivalence(): ?Equivalence
    {
        return $this->equivalence;
    }

    public function setEquivalence(?Equivalence $equivalence): self
    {
        $this->equivalence = $equivalence;
        if ($equivalence !== null && $equivalence->getArrete() !== $this) {
            $equivalence->setArrete($this);
        }
        return $this;
    }

    public function getArticleDispositif(): ?string
    {
        return $this->articleDispositif;
    }

    public function setArticleDispositif(?string $articleDispositif): self
    {
        $this->articleDispositif = $articleDispositif;
        return $this;
    }

    public function getVerificationToken(): ?string
    {
        return $this->verificationToken;
    }

    public function setVerificationToken(?string $verificationToken): self
    {
        $this->verificationToken = $verificationToken;
        return $this;
    }

    public function getPdfSha256(): ?string
    {
        return $this->pdfSha256;
    }

    public function setPdfSha256(?string $pdfSha256): self
    {
        $this->pdfSha256 = $pdfSha256;
        return $this;
    }

    public function getSignedPdfFilename(): ?string
    {
        return $this->signedPdfFilename;
    }

    public function setSignedPdfFilename(?string $signedPdfFilename): self
    {
        $this->signedPdfFilename = $signedPdfFilename;
        return $this;
    }

    public function getSealedAt(): ?\DateTimeImmutable
    {
        return $this->sealedAt;
    }

    public function setSealedAt(?\DateTimeImmutable $sealedAt): self
    {
        $this->sealedAt = $sealedAt;
        return $this;
    }

    public function getSignerSubject(): ?string
    {
        return $this->signerSubject;
    }

    public function setSignerSubject(?string $signerSubject): self
    {
        $this->signerSubject = $signerSubject;
        return $this;
    }

    public function clearSeal(): self
    {
        $this->pdfSha256 = null;
        $this->signedPdfFilename = null;
        $this->sealedAt = null;
        $this->signerSubject = null;

        return $this;
    }

    public function isSealed(): bool
    {
        return $this->pdfSha256 !== null && $this->signedPdfFilename !== null && $this->sealedAt !== null;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): ?\DateTimeImmutable
    {
        return $this->updatedAt;
    }

    /** @return Collection<int, ArreteConsiderant> */
    public function getArreteConsiderants(): Collection
    {
        return $this->arreteConsiderants;
    }

    public function addArreteConsiderant(ArreteConsiderant $arreteConsiderant): self
    {
        if (!$this->arreteConsiderants->contains($arreteConsiderant)) {
            $this->arreteConsiderants->add($arreteConsiderant);
            $arreteConsiderant->setArrete($this);
        }
        return $this;
    }

    public function removeArreteConsiderant(ArreteConsiderant $arreteConsiderant): self
    {
        if ($this->arreteConsiderants->removeElement($arreteConsiderant) && $arreteConsiderant->getArrete() === $this) {
            $arreteConsiderant->setArrete(null);
        }
        return $this;
    }

    /** @return Considerant[] */
    public function getConsiderants(): array
    {
        $items = $this->arreteConsiderants->toArray();
        usort($items, static fn(ArreteConsiderant $a, ArreteConsiderant $b): int => $a->getOrdre() <=> $b->getOrdre());
        return array_values(array_filter(array_map(static fn(ArreteConsiderant $ac): ?Considerant => $ac->getConsiderant(), $items)));
    }
}
