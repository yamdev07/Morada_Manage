<?php

namespace Tests\Feature;

use App\Models\Image;
use App\Models\Room;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * Le site vitrine affichait des photos de stock Unsplash — des chambres
 * d'autres hotels — a la place des photos du lodge. La carte comptait
 * meme les vraies photos dans un badge tout en montrant celle d'un
 * inconnu, et basculait sur « Photographie a venir » quand Unsplash ne
 * repondait pas.
 */
class PhotosReellesTest extends TestCase
{
    use DatabaseTransactions;

    public static function pagesVitrine(): array
    {
        return [
            'accueil' => ['/'],
            'chambres' => ['/chambres'],
            'restaurant' => ['/restaurant-vitrine'],
            'services' => ['/services'],
            'contact' => ['/contact'],
            'reservation' => ['/reservation'],
        ];
    }

    /** @dataProvider pagesVitrine */
    public function test_aucune_photo_de_stock_sur_le_site_public(string $url)
    {
        $html = $this->get($url)->assertStatus(200)->getContent();

        $this->assertStringNotContainsString(
            'unsplash.com',
            $html,
            "La page $url sert encore une photo de stock au lieu d'une photo du lodge."
        );
    }

    /**
     * Depose une vraie photo sur le disque et la rattache a une chambre,
     * pour que le test porte sur une situation reelle plutot que de se
     * taire quand la base d'essai est vide.
     */
    private function chambreAvecPhoto(): array
    {
        $chambre = Room::first();
        $this->assertNotNull($chambre, 'La base d essai doit contenir au moins une chambre.');

        $nom = 'photo-de-test-'.uniqid().'.jpg';
        $dossier = public_path('img/room/'.$chambre->number);
        if (! is_dir($dossier)) {
            mkdir($dossier, 0755, true);
        }
        $chemin = $dossier.'/'.$nom;
        imagejpeg(imagecreatetruecolor(60, 40), $chemin);
        $this->fichiersCrees[] = $chemin;

        $image = Image::create(['room_id' => $chambre->id, 'url' => $nom]);

        return [$chambre->fresh()->load('images'), $image, $nom];
    }

    private array $fichiersCrees = [];

    protected function tearDown(): void
    {
        foreach ($this->fichiersCrees as $f) {
            @unlink($f);
        }
        $this->fichiersCrees = [];
        parent::tearDown();
    }

    public function test_la_liste_des_chambres_montre_les_photos_du_lodge()
    {
        [$chambre, , $nom] = $this->chambreAvecPhoto();

        $html = $this->get('/chambres')->assertStatus(200)->getContent();

        $this->assertStringContainsString(
            'img/room/'.rawurlencode($chambre->number).'/'.rawurlencode($nom),
            $html,
            'La liste publique doit servir la photo deposee au back-office.'
        );
    }

    public function test_la_fiche_publique_montre_la_photo_de_la_chambre_en_grand()
    {
        [$chambre, , $nom] = $this->chambreAvecPhoto();

        $html = $this->get('/chambre/'.$chambre->id)->assertStatus(200)->getContent();

        $this->assertStringContainsString('id="mainRoomImage"', $html);
        $this->assertStringContainsString(
            rawurlencode($nom),
            $html,
            "L'image principale doit etre la photo de la chambre, pas une photo de stock."
        );
        $this->assertStringNotContainsString('unsplash.com', $html);
    }

    /**
     * firstImage() ne doit jamais renvoyer une photo dont le fichier a
     * disparu : c'est ce qui servait des carres casses aux clients.
     */
    public function test_une_photo_absente_du_disque_n_est_jamais_servie()
    {
        [$chambre, $image, ] = $this->chambreAvecPhoto();

        // On efface le fichier en laissant la ligne en base : exactement
        // l'etat ou se trouvaient les trente photos du 17 decembre.
        @unlink($this->fichiersCrees[0]);

        $url = $chambre->fresh()->load('images')->firstImage();

        $this->assertStringNotContainsString(
            $image->url,
            $url,
            'Une photo dont le fichier a disparu ne doit jamais etre servie.'
        );
    }
}
