<?php
declare(strict_types=1);

namespace Klusmaat\Core\Tests;

use Klusmaat\Winkel\Link;

final class WinkelTest extends TestCase
{
    public function testLinksNaarWinkelAffiliateEnVastProduct(): void
    {
        $z = Link::ZOEK_PRAXIS;
        $this->assertSame('https://www.praxis.nl/search?text=ontluchtingssleutel', Link::maak('Ontluchtingssleutel', '', '', $z, ''));
        $this->assertSame('https://www.praxis.nl/search?text=sanitairkit', Link::maak('Sanitaire siliconenkit (schimmelwerend)', '', '', $z, ''));
        $this->assertSame('', Link::maak('Oude doek', '', '', $z, ''));
        $this->assertSame('/winkel/?s=verf%20wit', Link::maak('muurverf', 'verf wit', '', '/winkel/?s={term}', ''));
        $this->assertSame('https://a.nl/c?u=https%3A%2F%2Fb.nl%2Fp%2F1', Link::maak('hamer', '', 'https://b.nl/p/1', $z, 'https://a.nl/c?u={url}'));
    }
}
