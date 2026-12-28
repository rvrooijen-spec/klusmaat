<?php
declare(strict_types=1);

namespace Klusmaat\Core\Tests;

use Klusmaat\Core\KlusmaatFout;
use Klusmaat\Core\Telefoon;

final class TelefoonTest extends TestCase
{
    public function testAltijdDezelfdeVorm(): void
    {
        foreach ([
            '06 12345678' => '0612345678', '06-12 34 56 78' => '0612345678', '+31 6 12345678' => '0612345678', '+31 (0)6 12345678' => '0612345678',
            '0031612345678' => '0612345678', '31612345678' => '0612345678', '612345678' => '0612345678', '0165-123456' => '0165123456', '(0165) 12 34 56' => '0165123456',
            '+31 165 123456' => '0165123456', '+32 470 12 34 56' => '0032470123456', '+32 (0)470 12 34 56' => '0032470123456', '0032 470123456' => '0032470123456', '+48 600 100 200' => '0048600100200', '' => '', 'abc' => '',
        ] as $in => $uit) {
            $this->assertSame($uit, Telefoon::normaal((string) $in), (string) $in);
            $this->assertSame($uit, Telefoon::normaal($uit), 'nog een keer ' . $in);
        }
        $this->assertSame('31612345678', Telefoon::internationaal('06 12345678'));
        $this->assertSame('32470123456', Telefoon::internationaal('+32 470123456'));
    }

    public function testEenVanDeTweeIsGenoeg(): void
    {
        $f = static fn (string $a, string $b): array => array_keys(Telefoon::controleer($a, $b)['fouten']);
        $this->assertSame([], $f('0612345678', ''));
        $this->assertSame([], $f('', '0165123456'));
        $this->assertSame([], $f('0612345678', '0165123456'));
        $this->assertSame([], $f('+32470123456', ''));
        $this->assertSame(['telefoon'], $f('', ''));
        $this->assertSame(['telefoon'], $f('0165123456', ''));
        $this->assertSame(['telefoon'], $f('061234567', ''));
        $this->assertSame(['telefoon'], $f('0612', '0165123456'));
        $this->assertSame(['telefoon_vast'], $f('', '12'));
        $this->assertSame(['telefoon_vast'], $f('0612345678', 'abc'));
        $this->assertSame(['telefoon'], $f('abc', '0165123456'));
        $this->assertSame('0612345678', Telefoon::controleer('', '06 12345678')['telefoon'], '06 in het vaste vak');
    }

    public function testBewaardInVasteVormEnGewistOpVerzoek(): void
    {
        $id = $this->kern->aanvragen->plaats($this->klusInvoer(['telefoon' => '', 'telefoon_vast' => '0165 12 34 56']))['id'];
        $k = $this->kern->aanvragen->volledig($id);
        $this->assertSame(['', '0165123456'], [$k['telefoon'], $k['telefoon_vast']]);
        $this->assertSame('0612345678', $this->kern->aanvragen->volledig($this->kern->aanvragen->plaats($this->klusInvoer())['id'])['telefoon']);
        $this->kern->aanvragen->wisGegevensVanEmail('jan@example.nl', 1);
        $this->assertSame('', $this->kern->aanvragen->volledig($id)['telefoon_vast']);
        $this->verwachtFout(KlusmaatFout::ONGELDIG, fn () => $this->kern->aanvragen->plaats($this->klusInvoer(['telefoon' => ''])));
        $this->assertSame(['mobiel' => '', 'vast' => '0165123456'], Telefoon::van(['telefoon' => '0165 123456']), 'oude klus');
    }
}
