<?php

namespace App\Entity;

use App\Module\Agreement\ValueObject\AgreementLineStatus;
use App\Module\Production\Entity\Factor;
use App\Module\Production\Entity\FactorSource;
use App\Module\Tag\Entity\TagAssignment;
use App\Repository\AgreementLineRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Annotation\Groups;

#[ORM\Entity(repositoryClass: AgreementLineRepository::class)]
#[ORM\Table(name: 'agreement_line')]
class AgreementLine
{
    const STATUS_WAITING = AgreementLineStatus::WAITING->value;
    const STATUS_MANUFACTURING = AgreementLineStatus::MANUFACTURING->value;
    const STATUS_WAREHOUSE = AgreementLineStatus::WAREHOUSE->value;
    const STATUS_ARCHIVED = AgreementLineStatus::ARCHIVED->value;
    const STATUS_DELETED = AgreementLineStatus::DELETED->value;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    #[Groups(['_main', '_linePanel'])]
    private int $id;

    #[ORM\Column(type: 'datetime')]
    #[Groups(['_main', '_linePanel'])]
    private $confirmedDate;

    #[ORM\ManyToOne(targetEntity: Product::class, inversedBy: 'agreementLines')]
    #[ORM\JoinColumn(nullable: false)]
    #[Groups('_main')]
    private $Product;

    #[ORM\ManyToOne(targetEntity: Agreement::class, inversedBy: 'agreementLines')]
    #[ORM\JoinColumn(nullable: false)]
    #[Groups('_main')]
    private $Agreement;

    #[ORM\OneToMany(mappedBy: 'agreementLine', targetEntity: Production::class, cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[Groups(['_main', '_linePanel'])]
    private $productions;

    #[ORM\OneToMany(mappedBy: 'agreementLine', targetEntity: Factor::class, cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[Groups(['_main', '_linePanel'])]
    private $factors;

    #[ORM\Column(type: 'boolean')]
    private bool $archived;

    #[ORM\Column(type: 'smallint', nullable: true)]
    #[Groups(['_main', '_linePanel'])]
    private ?int $status = null;

    #[ORM\Column(type: 'boolean')]
    private bool $deleted;

    #[ORM\Column(type: 'text', nullable: true)]
    #[Groups(['_main', '_linePanel'])]
    private $description;

    #[ORM\Column(type: 'float', nullable: true)]
    #[Groups(['_main', '_linePanel'])]
    private $factor;

    #[ORM\OneToMany(targetEntity: TagAssignment::class, mappedBy: 'contextId')]
    #[Groups(['_main', '_linePanel'])]
    private $tags;

    #[ORM\Column(type: 'datetime', nullable: true)]
    #[Groups(['_main', '_linePanel'])]
    private $productionStartDate;

    #[ORM\Column(type: 'datetime', nullable: true)]
    #[Groups(['_main', '_linePanel'])]
    private $productionCompletionDate;

    #[ORM\Column(type: 'string', length: 64, nullable: true)]
    #[Groups(['_main', '_linePanel'])]
    private ?string $internalNumber = null;

    public function __construct()
    {
        $this->productions = new ArrayCollection();
        $this->tags = new ArrayCollection();
        $this->factors = new ArrayCollection();
    }

    /**
     * @return Collection|TagAssignment[]
     */
    public function getTags(): Collection
    {
        return $this->tags;
    }

    /**
     * @return Collection|Production[]
     */
    public function getProductions(): Collection
    {
        $productions = $this->productions->toArray();

        usort($productions, function (Production $a, Production $b) {
            $deptSlugA = \App\Module\Production\ValueObject\DepartmentEnum::tryFrom($a->getDepartmentSlug());
            $deptSlugB = \App\Module\Production\ValueObject\DepartmentEnum::tryFrom($b->getDepartmentSlug());

            $orderA = $deptSlugA?->getOrder() ?? 999;
            $orderB = $deptSlugB?->getOrder() ?? 999;

            // Najpierw sortuj po kolejności działu
            $orderComparison = $orderA <=> $orderB;

            // Jeśli kolejność jest taka sama, sortuj po id (jeśli istnieje)
            if ($orderComparison === 0) {
                $idA = $a->getId() ?? PHP_INT_MAX;
                $idB = $b->getId() ?? PHP_INT_MAX;
                return $idA <=> $idB;
            }

            return $orderComparison;
        });

        return new ArrayCollection($productions);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getConfirmedDate(): ?\DateTimeInterface
    {
        return $this->confirmedDate;
    }

    public function setConfirmedDate(\DateTimeInterface $confirmedDate): self
    {
        $this->confirmedDate = $confirmedDate;

        return $this;
    }

    public function getProduct(): ?Product
    {
        return $this->Product;
    }

    public function setProduct(?Product $Product): self
    {
        $this->Product = $Product;

        return $this;
    }

    public function getAgreement(): ?Agreement
    {
        return $this->Agreement;
    }

    public function setAgreement(?Agreement $Agreement): self
    {
        $this->Agreement = $Agreement;

        return $this;
    }


    public function addProduction(Production $production): self
    {
        if (!$this->productions->contains($production)) {
            $this->productions[] = $production;
            $production->setAgreementLine($this);
        }

        return $this;
    }

    public function removeProduction(Production $production): self
    {
        if ($this->productions->contains($production)) {
            $this->productions->removeElement($production);
            // set the owning side to null (unless already changed)
            if ($production->getAgreementLine() === $this) {
                $production->setAgreementLine(null);
            }
        }

        return $this;
    }

    public function getArchived(): ?bool
    {
        return $this->archived;
    }

    public function setArchived(bool $archived): self
    {
        $this->archived = $archived;

        return $this;
    }

    public function getDeleted(): ?bool
    {
        return $this->deleted;
    }

    public function setDeleted(bool $deleted): self
    {
        $this->deleted = $deleted;

        return $this;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): self
    {
        $this->description = $description;

        return $this;
    }

    public function getFactor(): ?float
    {
        return $this->factor;
    }

    public function setFactor(?float $factor): self
    {
        $this->factor = $factor;

        return $this;
    }

    public static function getStatuses(): array
    {
        $statuses = [];
        foreach (AgreementLineStatus::cases() as $status) {
            $statuses[$status->value] = $status->label();
        }

        return $statuses;
    }

    public function getStatus(): ?int
    {
        return $this->status;
    }

    public function setStatus(?int $status): self
    {
        $this->status = $status;

        return $this;
    }

    public function getProductionCompletionDate(): ?\DateTimeInterface
    {
        return $this->productionCompletionDate;
    }

    public function setProductionCompletionDate(?\DateTimeInterface $productionCompletionDate): self
    {
        $this->productionCompletionDate = $productionCompletionDate;

        return $this;
    }

    /**
     * @return \DateTimeInterface|null
     */
    public function getProductionStartDate(): ?\DateTimeInterface
    {
        return $this->productionStartDate;
    }

    /**
     * @param \DateTimeInterface|null $productionStartDate
     */
    public function setProductionStartDate(?\DateTimeInterface $productionStartDate): void
    {
        $this->productionStartDate = $productionStartDate;
    }

    /** @return Collection|Factor[] */
    public function getFactors(): Collection
    {
        return $this->factors;
    }

    public function getFactorFromCollection(): ?Factor
    {
        foreach ($this->factors as $factor) {
            if ($factor->getSource() === FactorSource::AGREEMENT_LINE) {
                return $factor;
            }
        }
        return null;
    }

    public function getInternalNumber(): ?string
    {
        return $this->internalNumber;
    }

    public function setInternalNumber(?string $internalNumber): self
    {
        $this->internalNumber = $internalNumber;

        return $this;
    }

    /**
     * Pełny numer linii do wyświetlenia: numer zamówienia + opcjonalny sufiks wewnętrzny.
     */
    public function getDisplayNumber(): ?string
    {
        $orderNumber = $this->Agreement ? $this->Agreement->getOrderNumber() : null;

        if ($this->internalNumber !== null && $this->internalNumber !== '') {
            return $orderNumber . '-' . $this->internalNumber;
        }

        return $orderNumber;
    }
}
