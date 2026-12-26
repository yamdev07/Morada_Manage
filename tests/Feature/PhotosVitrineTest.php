<?php

namespace Tests\Feature;

use App\Helpers\Helper;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Le site vitrine ne doit jamais montrer la plaque « Photographie à venir »
 * à un visiteur : c'est un aveu de chantier sur la page d'un hôtel.
 *
 * Le mécanisme prévu est une liste de candidats par emplacement
 * (\App\Helpers\Helper::photo) : d'abord le nom réservé au propriétaire,
 * puis une vraie photo de la galerie. Ces tests vérifient que la liste
 * aboutit toujours, page par page.
 *
 * Lecture seule : aucune écriture en base.
 */
class PhotosVitrineTest extends TestCase
{
    public static function pagesVitrine(): array
    {
        return [
            'accueil' => ['/'],
            'chambres' => ['/chambres'],
            'restaurant' => ['/restaurant-vitrine'],
            'experiences' => ['/services'],
            'contact' => ['/contact'],
            'reservation' => ['/reservation'],
        ];
    }

    #[DataProvider('pagesVitrine')]
    public function test_aucune_plaque_photographie_a_venir(string $url): void
    {
        $reponse = $this->get($url);
        $reponse->assertStatus(200);

        $html = $reponse->getContent();
        $plaques = substr_count($html, 'Photographie à venir');

        $this->assertSame(
            0,
            $plaques,
            "La page {$url} affiche {$plaques} plaque(s) « Photographie à venir » au visiteur."
        );
    }

    /** Les pages intérieures ont toutes un bandeau illustré, pas un aplat sombre. */
    #[DataProvider('pagesInterieures')]
    public function test_la_page_a_une_photo_d_en_tete(string $url): void
    {
        $html = $this->get($url)->assertStatus(200)->getContent();

        $this->assertMatchesRegularExpression(
            '#<div class="m-hero-media">\s*<img src="[^"]+"#',
            $html,
            "La page {$url} n'a aucune photo d'en-tête : le bandeau est vide."
        );
    }

    public static function pagesInterieures(): array
    {
        return [
            'chambres' => ['/chambres'],
            'restaurant' => ['/restaurant-vitrine'],
            'experiences' => ['/services'],
            'contact' => ['/contact'],
        ];
    }

    /**
     * Les quatre temps forts de la page Expériences ont chacun une photo.
     * C'est le trou qui a été signalé : quatre plaques sur une seule page.
     */
    public function test_les_quatre_experiences_sont_illustrees(): void
    {
        $html = $this->get('/services')->assertStatus(200)->getContent();

        // Blade échappe les entités : « Nature & excursions » sort en
        // « Nature &amp; excursions » dans le HTML servi.
        $texte = html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        foreach (['La piscine', 'La table du terroir', 'Nature & excursions', 'Événements privés'] as $titre) {
            $this->assertStringContainsString($titre, $texte);
        }

        // Quatre blocs m-split, donc quatre balises <img> de contenu attendues
        // dans la section des temps forts.
        preg_match('#Quatre façons de(.*?)Toujours compris#s', $texte, $m);
        $this->assertNotEmpty($m, 'La section des temps forts est introuvable.');

        $this->assertSame(
            4,
            substr_count($m[1], '<img src='),
            'Les quatre temps forts ne sont pas tous illustrés.'
        );
    }

    /** Chaque chaîne de candidats déclarée dans les vues doit aboutir. */
    #[DataProvider('emplacements')]
    public function test_la_chaine_de_candidats_aboutit(array $candidats, string $ou): void
    {
        $this->assertNotNull(
            Helper::photo($candidats),
            "Aucun fichier n'existe pour l'emplacement « {$ou} » : la plaque s'affichera."
        );
    }

    public static function emplacements(): array
    {
        return [
            'temps fort — piscine' => [[
                'img/morada/exp-piscine.jpg',
                'img/morada/galerie/hero-restaurant-piscine.jpg',
                'img/morada/galerie/piscine-01.jpg',
            ], 'La piscine'],
            'temps fort — restaurant' => [[
                'img/morada/exp-restaurant.jpg',
                'img/morada/galerie/restaurant-02.jpg',
                'img/morada/galerie/restaurant-03.jpg',
            ], 'La table du terroir'],
            'temps fort — nature' => [[
                'img/morada/exp-nature.jpg',
                'img/morada/galerie/exterieur-02.jpg',
                'img/morada/galerie/exterieur-01.jpg',
            ], 'Nature & excursions'],
            'temps fort — événements' => [[
                'img/morada/exp-evenements.jpg',
                'img/morada/galerie/bar-02.jpg',
                'img/morada/galerie/bar-01.jpg',
            ], 'Événements privés'],
            'en-tête — restaurant' => [[
                'img/morada/head-restaurant.jpg',
                'img/morada/restaurant.jpg',
                'img/morada/exp-restaurant.jpg',
                'img/morada/galerie/restaurant-01.jpg',
                'img/morada/galerie/hero-restaurant-piscine.jpg',
            ], 'bandeau Restaurant'],
            'en-tête — chambres' => [[
                'img/morada/head-chambres.jpg',
                'img/morada/lodge-01.jpg',
                'img/morada/galerie/exterieur-02.jpg',
                'img/accueil.jpg',
            ], 'bandeau Chambres'],
            'en-tête — expériences' => [[
                'img/morada/head-services.jpg',
                'img/morada/exp-piscine.jpg',
                'img/morada/galerie/hero-facade.jpg',
                'img/accueil.jpg',
            ], 'bandeau Expériences'],
            'en-tête — contact' => [[
                'img/morada/head-contact.jpg',
                'img/morada/entree.jpg',
                'img/accueil.jpg',
            ], 'bandeau Contact'],
        ];
    }
}
