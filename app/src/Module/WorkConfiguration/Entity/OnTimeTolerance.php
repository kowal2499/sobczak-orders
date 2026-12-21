<?php

namespace App\Module\WorkConfiguration\Entity;

use App\Module\WorkConfiguration\Repository\OnTimeToleranceRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * Widełki terminowości miernika "Ukończone zadania produkcyjne (w terminie)" - jeden wiersz
 * na całą firmę. Brak wiersza oznacza wartość domyślną z OnTimeToleranceProvider.
 */
#[ORM\Entity(repositoryClass: OnTimeToleranceRepository::class)]
#[ORM\Table(name: 'on_time_tolerance')]
class OnTimeTolerance
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private ?int $id = null;

    #[ORM\Column(type: 'smallint')]
    private int $toleranceDays;

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $updatedAt;

    public function __construct(int $toleranceDays)
    {
        $this->toleranceDays = $toleranceDays;
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getToleranceDays(): int
    {
        return $this->toleranceDays;
    }

    public function setToleranceDays(int $toleranceDays): void
    {
        $this->toleranceDays = $toleranceDays;
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function getUpdatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }
}
