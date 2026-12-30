<?php
declare(strict_types=1);

namespace Klusmaat\Core\Tests;

use Klusmaat\Hulp\Vragen;
use Klusmaat\Hulp\Zoek;

final class ZoekTest extends TestCase
{
    public function testGewoneVragenKomenOpDeGoedePagina(): void
    {
        foreach ([
            'mijn kraan lekt' => ['kraan-en-toilet', 'druppelt'],
            'WC loopt door!' => ['kraan-en-toilet', 'loopt'],
            'gootsteen zit verstopt' => ['afvoer-ontstoppen', 'gootsteen'],
            'daklekkage' => ['lekkage', 'dak'],
            'aardlek slaat uit' => ['storing-zoeken', 'aardlek'],
            'inductie aansluiten' => ['groepenkast', 'inductie'],
        ] as $vraag => [$slug, $variant]) {
            $this->assertSame(['vraag' => $slug, 'variant' => $variant], Zoek::vraag($vraag), $vraag);
        }
        $this->assertNull(Zoek::vraag('auto wassen'));
        $this->assertNull(Zoek::vraag('   '));
    }

    public function testEenTikfoutMag(): void
    {
        foreach (['lekage' => 'lekkage', 'schuting' => 'schutting-en-tuinhuis', 'stoppen slaan door' => 'storing-zoeken', 'verwarmign' => null, 'parket leggen' => null] as $t => $v) {
            $this->assertSame($v, \Klusmaat\Hulp\Zoek::vraag($t)['vraag'] ?? null, $t);
        }
    }

    public function testEigenZoekwoordenTellenMee(): void
    {
        $this->assertNull(Zoek::vraag('dakgoot schoonmaken'));
        $this->assertSame('buiten-schilderen', Zoek::vraag('dakgoot schoonmaken', ['buiten-schilderen' => ['dakgoot schoonmaken']])['vraag'] ?? null);
    }

    public function testPlaatsWordtHerkend(): void
    {
        $plaatsen = ['roosendaal' => 'Roosendaal', 'bergen-op-zoom' => 'Bergen op Zoom'];
        $this->assertSame('roosendaal', Zoek::plaats('loodgieter Roosendaal', $plaatsen));
        $this->assertSame('bergen-op-zoom', Zoek::plaats('schilder in bergen', $plaatsen));
        $this->assertSame('', Zoek::plaats('schilder', $plaatsen));
    }

    public function testPersoonsgegevensWordenNietBewaard(): void
    {
        foreach (['jan@voorbeeld.nl', '0612345678', 'kerkstraat 12', 'een heel lange zin met veel te veel woorden'] as $t) {
            $this->assertSame('', Zoek::teBewaren($t), $t);
        }
        $this->assertSame('dakgoot schoonmaken', Zoek::teBewaren('Dakgoot schoonmaken?'));
    }

    public function testElkeVraagIsCompleet(): void
    {
        foreach (Vragen::LIJST as $slug => $v) {
            foreach (['vak', 'titel', 'naam', 'lead', 'woorden', 'uitleg', 'bon', 'zelf', 'varianten'] as $veld) {
                $this->assertTrue(!empty($v[$veld]), "$slug mist $veld");
            }
        }
    }
}
