<?php

namespace Tests\Feature;

use App\Models\Image;
use App\Models\Room;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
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

    /**
     * Le vrai parcours : un administrateur envoie une photo depuis la fiche
     * de la chambre. Le fichier doit atterrir sur le disque, à l'endroit
     * exact que la page relit ensuite pour l'afficher.
     */
    public function test_un_envoi_depuis_le_back_office_depose_le_fichier_et_l_affiche(): void
    {
        $room = $this->chambre();
        $dossier = public_path('img/room/'.$room->number);
        $nom = 'essai-envoi-'.uniqid().'.jpg';

        $reponse = $this->actingAs($this->admin())->post(
            '/room/'.$room->id.'/image/upload',
            ['image' => UploadedFile::fake()->image($nom, 1400, 1000)]
        );

        try {
            $reponse->assertRedirect(route('room.show', ['room' => $room->id]));
            $reponse->assertSessionHas('success');
            $reponse->assertSessionMissing('failed');

            // 1. La ligne existe en base...
            $image = Image::where('room_id', $room->id)->where('url', $nom)->first();
            $this->assertNotNull($image, "Aucune fiche de photo n'a été créée.");

            // 2. ... et le fichier existe vraiment, au bon endroit.
            $this->assertFileExists($dossier.'/'.$nom);
            $this->assertTrue($image->existeSurDisque($room));

            // 3. La photo a bien été redimensionnée à 1000 px au plus.
            [$largeur, $hauteur] = getimagesize($dossier.'/'.$nom);
            $this->assertLessThanOrEqual(1000, max($largeur, $hauteur));

            // 4. La fiche de la chambre l'affiche, sans bandeau d'alerte.
            $html = $this->actingAs($this->admin())
                ->get('/room/'.$room->id)
                ->assertStatus(200)
                ->getContent();

            $this->assertStringContainsString($image->getRoomImage($room), $html);
            $this->assertStringNotContainsString('Fichier absent du serveur', $html);
        } finally {
            @unlink($dossier.'/'.$nom);
            @rmdir($dossier);
        }
    }

    /**
     * Une photo refusée ne doit laisser aucune trace : c'est l'inverse de
     * ce qui s'est produit le 17 décembre, où la base gardait des fiches
     * sans fichier.
     */
    public function test_un_envoi_refuse_ne_cree_aucune_fiche(): void
    {
        $room = $this->chambre();
        $avant = Image::where('room_id', $room->id)->count();

        $this->actingAs($this->admin())
            ->post('/room/'.$room->id.'/image/upload', [
                'image' => UploadedFile::fake()->create('document.pdf', 120, 'application/pdf'),
            ])
            ->assertSessionHasErrors('image');

        $this->assertSame(
            $avant,
            Image::where('room_id', $room->id)->count(),
            'Un envoi refusé a quand même créé une fiche de photo.'
        );
    }

    /**
     * Les photos du lodge arrivent de WhatsApp : extension .jpeg et nom
     * truffé d'espaces et de parenthèses. La règle de validation ne liste
     * que « png,jpg » ; ce test vérifie qu'un .jpeg passe quand même, et
     * qu'un tel nom survit à l'aller-retour jusqu'à l'affichage.
     */
    public function test_une_photo_jpeg_au_nom_whatsapp_passe_de_bout_en_bout(): void
    {
        $room = $this->chambre();
        $dossier = public_path('img/room/'.$room->number);
        $nom = 'WhatsApp Image 2026-12-17 at 16.07.06 (1).jpeg';

        $reponse = $this->actingAs($this->admin())->post(
            '/room/'.$room->id.'/image/upload',
            ['image' => UploadedFile::fake()->image($nom, 1200, 900)]
        );

        try {
            $reponse->assertSessionHasNoErrors();
            $reponse->assertSessionHas('success');

            $image = Image::where('room_id', $room->id)->where('url', $nom)->first();
            $this->assertNotNull($image, 'Un fichier .jpeg a été refusé par la validation.');
            $this->assertFileExists($dossier.'/'.$nom);

            // L'adresse servie doit être encodée, sinon espaces et
            // parenthèses cassent le lien dans certains navigateurs.
            $url = $image->getRoomImage($room);
            $this->assertStringContainsString('%20', $url);
            $this->assertStringContainsString('%281%29', $url);
        } finally {
            @unlink($dossier.'/'.$nom);
            @rmdir($dossier);
        }
    }

    /**
     * Le serveur refuse tout fichier de plus de 2 Mo. Le message doit dire
     * pourquoi, en français, sinon l'utilisateur lit « le champ image est
     * obligatoire » alors qu'il vient de choisir une photo.
     */
    public function test_une_photo_trop_lourde_est_refusee_avec_un_message_clair(): void
    {
        $room = $this->chambre();
        $avant = Image::where('room_id', $room->id)->count();

        $reponse = $this->actingAs($this->admin())->post(
            '/room/'.$room->id.'/image/upload',
            ['image' => UploadedFile::fake()->create('enorme.jpg', 5000, 'image/jpeg')]
        );

        $reponse->assertSessionHasErrors('image');

        $message = session('errors')->first('image');
        $this->assertStringContainsString('lourde', $message, "Message peu clair : {$message}");
        $this->assertStringContainsString('Mo', $message);

        $this->assertSame(
            $avant,
            Image::where('room_id', $room->id)->count(),
            'Une photo refusée a créé une fiche.'
        );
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
