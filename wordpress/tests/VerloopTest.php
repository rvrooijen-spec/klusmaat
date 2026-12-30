<?php
declare(strict_types=1);

namespace Klusmaat\Core\Tests;

final class VerloopTest extends TestCase
{
    private function ouder(int $id, string $kolom, int $dagen): void
    {
        $this->db->execute("UPDATE klusmaat_aanvragen SET {$kolom} = ? WHERE id = ?", [gmdate('Y-m-d H:i:s', time() - $dagen * 86400), $id]);
    }

    public function testVraagtPasNaDeTermijnEnMaarEenKeer(): void
    {
        $a = $this->kern->aanvragen;
        $id = $a->plaats($this->klusInvoer())['id'];
        $this->assertSame([], $a->teVragen(30));
        $this->ouder($id, 'aangemaakt_op', 31);
        $this->assertSame([$id], $a->teVragen(30));
        $this->assertTrue($a->markeerGevraagd($id));
        $this->assertSame(false, $a->markeerGevraagd($id));
        $this->assertSame([], $a->teVragen(30));
    }

    public function testZonderVraagNooitGesloten(): void
    {
        $a = $this->kern->aanvragen;
        $id = $a->plaats($this->klusInvoer())['id'];
        $this->ouder($id, 'aangemaakt_op', 400);
        $this->assertSame([], $a->sluitVerlopen(14));
        $a->markeerGevraagd($id);
        $this->assertSame([], $a->sluitVerlopen(14));
        $this->ouder($id, 'vraag_op', 15);
        $this->assertSame([$id], $a->sluitVerlopen(14));
        $this->assertSame('gesloten', $a->volledig($id)['status']);
        $this->assertSame([], $this->kern->logboek->verifieer());
    }

    public function testVerlengenBegintOpnieuw(): void
    {
        $a = $this->kern->aanvragen;
        $id = $a->plaats($this->klusInvoer())['id'];
        $this->ouder($id, 'aangemaakt_op', 60);
        $a->markeerGevraagd($id);
        $this->assertTrue($a->verleng($id));
        $this->assertSame([], $a->teVragen(30));
        $this->ouder($id, 'verlengd_op', 31);
        $this->assertSame([$id], $a->teVragen(30));
        $a->sluitenDoorKlant($id);
        $this->assertSame(false, $a->verleng($id));
    }
}
