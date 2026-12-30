<?php
declare(strict_types=1);

namespace Klusmaat\Core\Tests;

use Klusmaat\Core\Email;
use Klusmaat\Core\KlusmaatFout;

/** De proefklusser en echte klussers zien nooit iets van elkaar. En: teruggeven, heropenen en geen dubbele klussen. */
final class ProefTest extends TestCase
{
    private function code(callable $f): string
    {
        try {
            $f();
            return '';
        } catch (KlusmaatFout $e) {
            return $e->getMessage();
        }
    }

    public function testProefEnEchtZijnGescheiden(): void
    {
        $echt = $this->goedgekeurdeKlusser(10);
        $this->kern->klussers->maakProef(20);
        $a = $this->kern->aanvragen;
        $e = $a->plaats($this->klusInvoer())['id'];
        $p = $a->plaats($this->klusInvoer(), null, true)['id'];
        $ids = static fn (array $r): array => array_map(static fn (array $x): int => (int) $x['id'], $r);
        $this->assertSame([$e], $ids($a->lijstVoorKlusser($echt, [2], [5])));
        $this->assertSame([$p], $ids($a->lijstVoorKlusser(20, [2], [5])));
        $this->assertSame('Deze klus is niet gevonden.', $this->code(fn () => $this->kern->oppakken->uitvoeren($e, 20)));
        $this->assertSame('Deze klus is niet gevonden.', $this->code(fn () => $this->kern->oppakken->uitvoeren($p, $echt)));
        $this->assertSame('Deze klus is niet gevonden.', $this->code(fn () => $a->voorKlusser($e, 20)));
        $this->assertSame(1, $a->overzichtBeheer(null, 10, 0)['totaal']);
        $this->assertSame(1, count($this->kern->klussers->overzicht('goedgekeurd')));
    }

    public function testTeruggevenMaaktPlekVrij(): void
    {
        $this->bouw(new \Klusmaat\Core\Config(false));
        $a = $this->kern->aanvragen;
        $k = $a->plaats($this->klusInvoer());
        $this->goedgekeurdeKlusser(10);
        $this->kern->oppakken->uitvoeren($k['id'], 10);
        $this->assertTrue($a->heeftOpgepakt($k['id'], 10));
        $this->kern->oppakken->teruggeven($k['id'], 10);
        $this->assertTrue(!$a->heeftOpgepakt($k['id'], 10));
        $this->assertSame([], $a->mijnKlussen(10));
        $this->assertSame([], $a->lijstVoorKlusser(10, [2], [5]));
        $this->assertTrue(!isset($a->voorKlusser($k['id'], 10)['naam']));
        $v = $a->voorKlant($k['token']);
        $this->assertSame([0, 0, 1], [(int) $v['opgepakt_aantal'], count($v['klussers']), count($v['teruggegeven'])]);
        $this->assertSame([], $this->kern->controle->uitvoeren());
        $this->assertTrue($this->code(fn () => $this->kern->oppakken->uitvoeren($k['id'], 10)) !== '');
        $this->assertTrue($this->code(fn () => $this->kern->oppakken->teruggeven($k['id'], 10)) !== '');
    }

    public function testKlantHeropentZelfMaarNietNaHetBeheer(): void
    {
        $a = $this->kern->aanvragen;
        $k = $a->plaats($this->klusInvoer());
        $a->sluitenMetLink($k['token']);
        $a->heropen($k['token']);
        $this->assertSame('open', $a->voorKlant($k['token'])['status']);
        $a->sluitenDoorBeheerder($k['id'], 1);
        $this->assertTrue(!$a->magHeropen($k['id']));
        $this->assertTrue($this->code(fn () => $a->heropen($k['token'])) !== '');
    }

    public function testZelfdeSleutelWordtNietTweeKeerAangenomen(): void
    {
        $t = str_repeat('a', 43);
        $this->assertSame($t, $this->kern->aanvragen->plaats($this->klusInvoer(), $t)['token']);
        $dubbel = false;
        try {
            $this->kern->aanvragen->plaats($this->klusInvoer(), $t);
        } catch (\Klusmaat\Core\DatabaseFout $e) {
            $dubbel = $e->duplicaat;
        }
        $this->assertTrue($dubbel);
    }

    public function testTypefoutenInMail(): void
    {
        foreach (['jan@gmial.com' => 'jan@gmail.com', 'jan@gmail.con' => 'jan@gmail.com', 'jan@hotmial.nl' => 'jan@hotmail.nl', 'jan@ziggo.n' => 'jan@ziggo.nl', 'jan@bedrijf.con' => 'jan@bedrijf.com'] as $fout => $goed) {
            $this->assertSame($goed, Email::voorstel($fout));
        }
        foreach (['jan@gmail.com', 'jan@mail.com', 'jan@email.com', 'jan@ymail.com', 'jan@hotmail.be', 'jan@outlook.nl', 'jan@icloud.com', 'jan@live.nl', 'jan@example.nl', 'jan@bakker.bv'] as $goed) {
            $this->assertSame('', Email::voorstel($goed));
        }
    }
}
