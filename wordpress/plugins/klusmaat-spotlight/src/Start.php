<?php
declare(strict_types=1);

namespace Klusmaat\Spotlight;

final class Start
{
    public static function haken(): void
    {
        add_action('init', [Opslag::class, 'bijwerken'], 20);
        Tonen::haken();
        Klusser::haken();
        Beheer::haken();
        add_action('klusmaat_dagelijks', [Plekken::class, 'dagelijks']);
        add_action('delete_user', [Opslag::class, 'wisKlusser']);
        add_filter('klusmaat_mail_voorbeeld', static fn (array $v, string $type): array => str_starts_with($type, 'klusser_spotlight') ? $v + ['pagina' => 'Tuin in Wouw', 'tot' => '31 januari 2027', 'klikken' => 14, '_knop' => ['Naar Mijn klussen', home_url('/')]] : $v, 10, 2);
        add_filter('klusmaat_mail_typen', static function (array $t): array {
            $v = '{voornaam} {pagina} {tot} {klikken}';
            return $t + [
                'klusser_spotlight_aan' => ['doelgroep' => 'klusser', 'naam' => 'Spotlight staat aan', 'aan' => true, 'uitleg' => 'Als je een plek aanzet.', 'onderwerp' => 'Je staat bovenaan: {pagina}', 'intro' => 'Je staat vanaf vandaag bovenaan op de pagina {pagina}, {voornaam}. Dat loopt tot en met {tot} en stopt vanzelf.', 'variabelen' => $v],
                'klusser_spotlight_afgewezen' => ['doelgroep' => 'klusser', 'naam' => 'Spotlight afgewezen', 'aan' => true, 'uitleg' => 'Als je een aanvraag afwijst.', 'onderwerp' => 'Je aanvraag voor {pagina}', 'intro' => 'Je aanvraag om bovenaan te staan op {pagina} gaat niet door, {voornaam}. Je hoeft niets te betalen.', 'variabelen' => $v],
                'klusser_spotlight_eindigt' => ['doelgroep' => 'klusser', 'naam' => 'Spotlight stopt bijna', 'aan' => true, 'uitleg' => 'Drie dagen voor het einde. Er wordt nooit vanzelf verlengd.', 'onderwerp' => 'Je plek op {pagina} stopt op {tot}', 'intro' => 'Je plek bovenaan op {pagina} stopt op {tot}, {voornaam}. Tot nu toe openden {klikken} bezoekers je profiel via deze plek. Wil je door? Vraag dan na die dag een nieuwe plek aan.', 'variabelen' => $v],
            ];
        });
    }
}
