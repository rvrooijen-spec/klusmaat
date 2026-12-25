<?php
declare(strict_types=1);

namespace Klusmaat\Core;

/** De instellingen van versie 1. In WordPress komen ze uit het beheerscherm. */
final class Config
{
    public const MOMENTEN = ['zo_snel_mogelijk', 'binnen_een_week', 'binnen_een_maand', 'flexibel'];
    /** Wanneer de klant gebeld wil worden. Geen keuze betekent: maakt niet uit. */
    public const BELMOMENTEN = ['ochtend', 'middag', 'avond', 'zaterdag'];

    public function __construct(
        public readonly bool $creditsAan = true,
        public readonly int $gratisCredits = 6,
        public readonly int $kostenPerKlus = 1,
        public readonly int $maxKlussersPerKlus = 3,
        public readonly string $logGeheim = '',
        /** Hoogste aantal klussers dat een klant zelf mag kiezen. Niet hoger dan de standaard = geen keuze. */
        public readonly int $maxKlussersKlant = 0,
    ) {
        if ($gratisCredits < 0 || $kostenPerKlus < 0 || $maxKlussersPerKlus < 1) {
            throw new \InvalidArgumentException('Ongeldige instelling: credits mogen niet negatief zijn en er moet minstens 1 klusser per klus kunnen zijn.');
        }
    }
}
