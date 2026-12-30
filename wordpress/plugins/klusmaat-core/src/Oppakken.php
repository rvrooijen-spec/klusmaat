<?php
declare(strict_types=1);

namespace Klusmaat\Core;

/**
 * Een klusser pakt een klus op: plek vastleggen, credits afschrijven en gegevens vrijgeven,
 * alles in één transactie. Gaat er iets mis, dan wordt alles teruggedraaid.
 *
 * Gelijktijdige aanvragen: de plek wordt vastgelegd met één voorwaardelijke UPDATE op het
 * tellertje van de klus, en de credits met één voorwaardelijke UPDATE op het saldo. De database
 * handelt twee tegelijk dus na elkaar af; de tweede ziet de uitkomst van de eerste.
 */
final class Oppakken
{
    public function __construct(
        private Database $db,
        private Config $config,
        private Credits $credits,
        private Logboek $logboek,
    ) {
    }

    /** @return array{aanvraag_id:int, kosten:int, saldo:int|null} */
    public function uitvoeren(int $aanvraagId, int $userId): array
    {
        return $this->db->transactional(function () use ($aanvraagId, $userId): array {
            $klusser = $this->db->fetchRow('SELECT status, proef FROM ' . $this->db->tabel('klussers') . ' WHERE user_id = ?', [$userId]);
            if (($klusser['status'] ?? '') !== 'goedgekeurd') {
                throw new KlusmaatFout(KlusmaatFout::NIET_GOEDGEKEURD, 'Je account is nog niet goedgekeurd.');
            }

            $aanvragen = $this->db->tabel('aanvragen');
            $klus = $this->db->fetchRow("SELECT status, proef FROM {$aanvragen} WHERE id = ?", [$aanvraagId]);
            // Een proefklus is er alleen voor de proefklusser, en een echte klus nooit.
            if ($klus === null || (int) $klus['proef'] !== (int) $klusser['proef']) {
                throw new KlusmaatFout(KlusmaatFout::NIET_GEVONDEN, 'Deze klus is niet gevonden.');
            }
            if ($klus['status'] !== 'open') {
                throw new KlusmaatFout(KlusmaatFout::KLUS_NIET_OPEN, 'Deze klus is gesloten.');
            }
            $al = $this->db->fetchRow('SELECT stand FROM ' . $this->db->tabel('ontgrendelingen') . ' WHERE aanvraag_id = ? AND user_id = ?', [$aanvraagId, $userId]);
            if ($al !== null) {
                throw new KlusmaatFout(KlusmaatFout::AL_OPGEPAKT, $al['stand'] === Aanvragen::TERUG ? 'Je hebt deze klus teruggegeven. Je kunt hem niet nog een keer oppakken.' : 'Je hebt deze klus al opgepakt.');
            }

            $plek = $this->db->execute(
                "UPDATE {$aanvragen} SET opgepakt_aantal = opgepakt_aantal + 1 WHERE id = ? AND status = 'open' AND opgepakt_aantal < max_klussers",
                [$aanvraagId]
            );
            if ($plek === 0) {
                $nu = $this->db->fetchValue("SELECT status FROM {$aanvragen} WHERE id = ?", [$aanvraagId]);
                if ($nu !== 'open') {
                    throw new KlusmaatFout(KlusmaatFout::KLUS_NIET_OPEN, 'Deze klus is gesloten.');
                }
                throw new KlusmaatFout(KlusmaatFout::KLUS_VOL, 'Deze klus heeft al het maximale aantal klussers.');
            }

            $kosten = $this->config->creditsAan ? $this->config->kostenPerKlus : 0;
            try {
                $this->db->insert(
                    'INSERT INTO ' . $this->db->tabel('ontgrendelingen') . ' (aanvraag_id, user_id, kosten, aangemaakt_op) VALUES (?, ?, ?, ?)',
                    [$aanvraagId, $userId, $kosten, gmdate('Y-m-d H:i:s')]
                );
            } catch (DatabaseFout $e) {
                if ($e->duplicaat) {
                    throw new KlusmaatFout(KlusmaatFout::AL_OPGEPAKT, 'Je hebt deze klus al opgepakt.');
                }
                throw $e;
            }

            $saldo = null;
            if ($kosten > 0) {
                $saldo = $this->credits->boek($userId, -$kosten, 'oppakken', '', $aanvraagId, 0);
            }
            $this->logboek->schrijf('klusser', $userId, 'klus_opgepakt', 'aanvraag', $aanvraagId, ['kosten' => $kosten]);

            return ['aanvraag_id' => $aanvraagId, 'kosten' => $kosten, 'saldo' => $saldo];
        });
    }

    /**
     * De klusser doet de klus toch niet. Zijn plek komt vrij en hij ziet de gegevens van de klant niet meer.
     * De regel blijft staan, zodat te zien is wie de gegevens heeft gehad, en zodat hij de klus niet steeds opnieuw kan oppakken.
     * Alleen zolang de klus open staat, en niet als er credits voor zijn betaald.
     */
    public function teruggeven(int $aanvraagId, int $userId): void
    {
        $this->db->transactional(function () use ($aanvraagId, $userId): void {
            $weg = $this->db->execute('UPDATE ' . $this->db->tabel('ontgrendelingen') . ' SET stand = ?, stand_op = ?, afspraak_op = NULL WHERE aanvraag_id = ? AND user_id = ? AND stand <> ? AND kosten = 0', [Aanvragen::TERUG, gmdate('Y-m-d H:i:s'), $aanvraagId, $userId, Aanvragen::TERUG]);
            $vrij = $weg === 1 ? $this->db->execute('UPDATE ' . $this->db->tabel('aanvragen') . " SET opgepakt_aantal = opgepakt_aantal - 1 WHERE id = ? AND status = 'open' AND opgepakt_aantal > 0", [$aanvraagId]) : 0;
            if ($vrij !== 1) {
                throw new KlusmaatFout(KlusmaatFout::ONGELDIG, 'Deze klus kun je niet teruggeven.');
            }
            $this->logboek->schrijf('klusser', $userId, 'klus_teruggegeven', 'aanvraag', $aanvraagId);
        });
    }
}
