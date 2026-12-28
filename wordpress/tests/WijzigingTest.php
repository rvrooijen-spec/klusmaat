<?php
declare(strict_types=1);

namespace Klusmaat\Core\Tests;

use Klusmaat\Core\KlusmaatFout;

final class WijzigingTest extends TestCase
{
    public function testKlantVoegtMobielToe(): void
    {
        $a = $this->kern->aanvragen;
        $r = $a->plaats($this->klusInvoer(['telefoon' => '', 'telefoon_vast' => '0165 123456']));
        $this->verwachtFout(KlusmaatFout::ONGELDIG, fn () => $a->voegMobielToe($r['token'], '0165 123456'));
        $this->verwachtFout(KlusmaatFout::NIET_GEVONDEN, fn () => $a->voegMobielToe('onzin', '0612345678'));
        $this->assertSame(true, $a->voegMobielToe($r['token'], '+31 6 12345678'));
        $k = $a->volledig($r['id']);
        $this->assertSame(['0612345678', '0165123456'], [$k['telefoon'], $k['telefoon_vast']]);
        $this->assertSame(false, $a->voegMobielToe($r['token'], '0687654321'), 'er staat al een nummer');
    }

    public function testNietBijEenGeslotenKlus(): void
    {
        $r = $this->kern->aanvragen->plaats($this->klusInvoer(['telefoon' => '', 'telefoon_vast' => '0165123456']));
        $this->kern->aanvragen->sluitenMetLink($r['token']);
        $this->assertSame(false, $this->kern->aanvragen->voegMobielToe($r['token'], '0612345678'));
    }
}
