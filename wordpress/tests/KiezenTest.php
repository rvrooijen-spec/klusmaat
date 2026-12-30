<?php
declare(strict_types=1);

namespace Klusmaat\Core\Tests;

final class KiezenTest extends TestCase
{
    /** @return array{id:int,token:string} */
    private function klusMetTwee(): array
    {
        $k = $this->kern->aanvragen->plaats($this->klusInvoer());
        foreach ([10, 11] as $u) {
            $this->goedgekeurdeKlusser($u);
            $this->kern->oppakken->uitvoeren($k['id'], $u);
        }
        return $k;
    }

    public function testNaKeuzeZietAlleenDeGekozenKlusserDeKlant(): void
    {
        $a = $this->kern->aanvragen;
        $k = $this->klusMetTwee();
        $this->assertSame($k['id'], $a->kies($k['token'], 11));
        $this->assertSame('Jan de Vries', $a->mijnKlussen(11)[0]['naam']);
        $ander = $a->mijnKlussen(10)[0];
        $this->assertSame(['', '', '', '', '', '', true], [$ander['naam'], $ander['email'], $ander['telefoon'], $ander['telefoon_vast'], $ander['adres'], $ander['postcode'], $ander['afgevallen']]);
        $this->assertSame(false, isset($a->voorKlusser($k['id'], 10)['naam']));
        $this->assertSame('Jan de Vries', $a->voorKlusser($k['id'], 11)['naam']);
        $this->assertSame([false, true], [$a->heeftOpgepakt($k['id'], 10), $a->heeftOpgepakt($k['id'], 11)]);
        $this->assertSame([11], $a->teBeoordelen($k['id']));
        $this->assertSame(0, $a->kies($k['token'], 10), 'Een gesloten klus kan niet opnieuw worden gekozen.');
        $this->assertSame([$k['id'], 11], $a->heropen($k['token']));
        $this->assertSame('Jan de Vries', $a->mijnKlussen(10)[0]['naam']);
        $this->assertSame([10, 11], $a->teBeoordelen($k['id']));
        $this->assertSame([], $this->kern->controle->uitvoeren());
    }

    public function testKiezenKanAlleenUitWieOppakte(): void
    {
        $k = $this->klusMetTwee();
        $this->goedgekeurdeKlusser(12);
        $fout = false;
        try {
            $this->kern->aanvragen->kies($k['token'], 12);
        } catch (\Klusmaat\Core\KlusmaatFout) {
            $fout = true;
        }
        $this->assertTrue($fout);
        $this->assertSame('open', $this->kern->aanvragen->volledig($k['id'])['status']);
    }

    public function testStandMetEnZonderDatum(): void
    {
        $a = $this->kern->aanvragen;
        $k = $this->klusMetTwee();
        $a->zetStand($k['id'], 10, 'afspraak', '2027-01-04');
        $this->assertSame(['afspraak', '2027-01-04'], [$a->mijnKlussen(10)[0]['stand'], $a->mijnKlussen(10)[0]['afspraak_op']]);
        $a->zetStand($k['id'], 10, 'klaar', '2027-01-04');
        $this->assertSame(null, $a->mijnKlussen(10)[0]['afspraak_op']);
        foreach ([['raar', ''], ['afspraak', '2027-02-31']] as [$s, $d]) {
            $fout = false;
            try {
                $a->zetStand($k['id'], 10, $s, $d);
            } catch (\Klusmaat\Core\KlusmaatFout) {
                $fout = true;
            }
            $this->assertTrue($fout, $s . $d);
        }
    }
}
