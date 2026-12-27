<?php

namespace Tests\Feature;

use App\Models\Image;
use App\Models\Room;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * Une ligne dans la table `images` ne prouve pas que le fichier existe.
 *
 * Le 17 décembre 2026, trente photos ont été enregistrées en base alors
 * qu'aucun fichier n'a survécu : la fiche de la chambre annonçait « 3
 * photos » et n'affichait que des images cassées, sans rien expliquer.
 *
 * Ces tests verrouillent les deux garanties qui manquaient :
 *   — le back-office dit clairement qu'un fichier est absent ;
 *   — le site public ne montre jamais d'image cassée au client.
 */
class PhotosChambresTest extends TestCase
{
    use DatabaseTransactions;

    private function chambre(): Room
    {
        $room = Room::first();
        $this->assertNotNull($room, 'Aucune chambre en base de test.');

        return $room;
    }

    private function admin(): User
    {
        $user = User::where('role', 'Super')->first() ?? User::where('role', 'Admin')->first();
        $this->assertNotNull($user, 'Aucun administrateur en base de test.');

        return $user;
    }

    /** Le fichier n'existe pas : le modèle doit le dire. */
    public function test_une_photo_sans_fichier_est_signalee_absente(): void
    {
        $room = $this->chambre();

        $image = new Image(['room_id' => $room->id, 'url' => 'fichier-qui-n-existe-pas.jpeg']);

        $this->assertFalse($image->existeSurDisque($room));
        $this->assertSame(
            'img/room/'.$room->number.'/fichier-qui-n-existe-pas.jpeg',
            $image->cheminRelatif($room)
        );
    }

    /** Le fichier existe : le modèle le confirme et rend une URL encodée. */
    public function test_une_photo_avec_fichier_est_reconnue_et_son_url_encodee(): void
    {
        $room = $this->chambre();

        // Nom volontairement pénible : c'est exactement celui que produit
        // un envoi depuis WhatsApp.
        $nom = 'WhatsApp Image 2026-12-17 at 16.07.06 (1).jpeg';
        $dossier = public_path('img/room/'.$room->number);

        if (! is_dir($dossier)) {
            mkdir($dossier, 0755, true);
        }
        file_put_contents($dossier.'/'.$nom, 'x');

        try {
            $image = new Image(['room_id' => $room->id, 'url' => $nom]);

            $this->assertTrue($image->existeSurDisque($room));

            $url = $image->getRoomImage($room);
            $this->assertStringContainsString('%20', $url, "Les espaces du nom de fichier ne sont pas encodés : {$url}");
            $this->assertStringNotContainsString(' ', parse_url($url, PHP_URL_PATH) ?? '');
        } finally {
            @unlink($dossier.'/'.$nom);
            @rmdir($dossier);
        }
    }

    /** Le back-office annonce clairement les fichiers manquants. */
    public function test_le_back_office_signale_les_fichiers_absents(): void
    {
        $room = $this->chambre();

        $image = Image::create([
            'room_id' => $room->id,
            'url' => 'photo-disparue-'.uniqid().'.jpeg',
        ]);

        $html = $this->actingAs($this->admin())
            ->get('/room/'.$room->id)
            ->assertStatus(200)
            ->getContent();

        $this->assertStringContainsString('Fichier absent du serveur', $html);
        $this->assertStringContainsString($image->url, $html);
    }

    /** Le site public ne montre jamais d'image cassée au client. */
    public function test_le_site_public_remplace_une_photo_absente(): void
    {
        $room = $this->chambre();

        $manquant = 'photo-disparue-'.uniqid().'.jpeg';
        Image::create(['room_id' => $room->id, 'url' => $manquant]);

        $html = $this->get('/chambre/'.$room->id)->assertStatus(200)->getContent();

        $this->assertStringNotContainsString(
            $manquant,
            $html,
            'Le site public pointe vers un fichier absent : le visiteur verra une image cassée.'
        );
    }
}
