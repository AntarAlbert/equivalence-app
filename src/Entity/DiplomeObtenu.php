<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\DiplomeObtenuRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: DiplomeObtenuRepository::class)]
#[ORM\Table(name: 'diplome_obtenu')]
#[ORM\Index(columns: ['numero_cni'])]
#[ORM\Index(columns: ['nom_normalise', 'prenom_normalise'])]
class DiplomeObtenu
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Diplome::class)]
    #[ORM\JoinColumn(nullable: false)]
    #[Assert\NotNull(message: 'Veuillez sélectionner le diplôme obtenu.')]
    private ?Diplome $diplome = null;

    #[ORM\Column(length: 100)]
    #[Assert\NotBlank(message: 'Le nom du diplômé est obligatoire.')]
    #[Assert\Length(max: 100)]
    private string $nom = '';

    #[ORM\Column(length: 100)]
    #[Assert\NotBlank(message: 'Le prénom du diplômé est obligatoire.')]
    #[Assert\Length(max: 100)]
    private string $prenom = '';

    #[ORM\Column(length: 100, nullable: true)]
    private ?string $nomNormalise = null;

    #[ORM\Column(length: 100, nullable: true)]
    private ?string $prenomNormalise = null;

    #[ORM\Column(length: 50, nullable: true)]
    private ?string $numeroCni = null;

    #[ORM\Column(length: 20, nullable: true)]
    private ?string $anneeObtention = null;

    #[ORM\Column(length: 50, nullable: true)]
    private ?string $numeroDiplome = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $mention = null;

    #[ORM\Column(nullable: true)]
    private ?float $moyenne = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: false)]
    private ?User $soumisPar = null;

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    public function __construct()
    {
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getDiplome(): ?Diplome
    {
        return $this->diplome;
    }

    public function setDiplome(?Diplome $diplome): self
    {
        $this->diplome = $diplome;
        return $this;
    }

    public function getNom(): string
    {
        return $this->nom;
    }

    public function setNom(string $nom): self
    {
        $this->nom = trim($nom);
        $this->nomNormalise = mb_strtoupper($this->nom, 'UTF-8');
        return $this;
    }

    public function getPrenom(): string
    {
        return $this->prenom;
    }

    public function setPrenom(string $prenom): self
    {
        $this->prenom = trim($prenom);
        $this->prenomNormalise = mb_strtoupper($this->prenom, 'UTF-8');
        return $this;
    }

    public function getNomNormalise(): ?string
    {
        return $this->nomNormalise;
    }

    public function getPrenomNormalise(): ?string
    {
        return $this->prenomNormalise;
    }

    public function getNumeroCni(): ?string
    {
        return $this->numeroCni;
    }

    public function setNumeroCni(?string $numeroCni): self
    {
        $trimmed = preg_replace('/\s+/', '', trim((string) $numeroCni)) ?? '';
        $this->numeroCni = $trimmed !== '' ? $trimmed : null;
        return $this;
    }

    public function getAnneeObtention(): ?string
    {
        return $this->anneeObtention;
    }

    public function setAnneeObtention(?string $anneeObtention): self
    {
        $trimmed = trim((string) $anneeObtention);
        $this->anneeObtention = $trimmed !== '' ? $trimmed : null;
        return $this;
    }

    public function getNumeroDiplome(): ?string
    {
        return $this->numeroDiplome;
    }

    public function setNumeroDiplome(?string $numeroDiplome): self
    {
        $trimmed = trim((string) $numeroDiplome);
        $this->numeroDiplome = $trimmed !== '' ? $trimmed : null;
        return $this;
    }

    public function getMention(): ?string
    {
        return $this->mention;
    }

    public function setMention(?string $mention): self
    {
        $trimmed = trim((string) $mention);
        $this->mention = $trimmed !== '' ? $trimmed : null;
        return $this;
    }

    public function getMoyenne(): ?float
    {
        return $this->moyenne;
    }

    public function setMoyenne(?float $moyenne): self
    {
        $this->moyenne = $moyenne;
        return $this;
    }

    public function getSoumisPar(): ?User
    {
        return $this->soumisPar;
    }

    public function setSoumisPar(?User $soumisPar): self
    {
        $this->soumisPar = $soumisPar;
        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
