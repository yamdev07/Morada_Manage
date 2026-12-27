<?php

namespace Tests\Feature;

use App\Models\Room;
use App\Models\RoomStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class BackOfficeChambresTest extends TestCase
{
    use DatabaseTransactions;

    private function admin(): User
    {
        return User::where('role', 'Super')->first()
            ?? User::where('role', 'Admin')->first()
            ?? User::first();
    }

    private function chambre(): Room
    {
        return Room::first();
    }

    public function test_la_liste_des_chambres_s_ouvre()
    {
        $this->actingAs($this->admin())->get('/room')->assertStatus(200);
    }

    /**
     * Des qu'une seule chambre est sale, la liste affiche le bouton
     * « Marquer comme propre ». Ce bouton pointe vers une route qui
     * n'existe pas : la page entiere tombe en 500 pour tout le monde,
     * y compris pour les chambres saines listees a cote.
     */
    public function test_la_liste_s_ouvre_meme_avec_une_chambre_sale()
    {
        $chambre = $this->chambre();
        $chambre->update(['room_status_id' => Room::STATUS_DIRTY]);

        $this->actingAs($this->admin())->get('/room')->assertStatus(200);
    }

    public function test_marquer_une_chambre_propre_la_rend_disponible()
    {
        $chambre = $this->chambre();
        $chambre->update(['room_status_id' => Room::STATUS_DIRTY]);

        $reponse = $this->actingAs($this->admin())
            ->post(route('room.mark-clean', $chambre->id));

        $reponse->assertRedirect();
        $reponse->assertSessionHas('success');

        $this->assertSame(
            Room::STATUS_AVAILABLE,
            $chambre->fresh()->room_status_id,
            'La chambre devrait etre redevenue disponible.'
        );
    }

    /**
     * markDirty cherchait le statut par le code « dirty » alors que la
     * table enregistre « DRT » : la recherche ne trouvait jamais rien et
     * le menage recevait « Dirty status not found » a chaque tentative.
     */
    public function test_marquer_une_chambre_sale_fonctionne()
    {
        $chambre = $this->chambre();
        $chambre->update(['room_status_id' => Room::STATUS_AVAILABLE]);

        $reponse = $this->actingAs($this->admin())
            ->post(route('room.mark-dirty', $chambre->id));

        $reponse->assertRedirect();
        $reponse->assertSessionHas('success');

        $this->assertSame(
            Room::STATUS_DIRTY,
            $chambre->fresh()->room_status_id,
            'La chambre devrait etre signalee a nettoyer.'
        );
    }

    public function test_le_changement_de_proprete_laisse_une_trace()
    {
        $chambre = $this->chambre();
        $chambre->update(['room_status_id' => Room::STATUS_DIRTY]);
        $avant = DB::table('room_status_history')->where('room_id', $chambre->id)->count();

        $this->actingAs($this->admin())->post(route('room.mark-clean', $chambre->id));

        $this->assertSame(
            $avant + 1,
            DB::table('room_status_history')->where('room_id', $chambre->id)->count(),
            "Le passage au propre doit etre consigne dans l'historique."
        );
    }

    public function test_le_statut_a_nettoyer_existe_en_base()
    {
        $this->assertNotNull(
            RoomStatus::find(Room::STATUS_DIRTY),
            'Le statut 6 « Dirty » doit exister, sinon la clef etrangere refuse tout marquage.'
        );
    }
}
