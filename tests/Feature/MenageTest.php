<?php

namespace Tests\Feature;

use App\Models\Room;
use App\Models\Type;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Le menage ne pouvait jamais signaler une chambre a nettoyer.
 *
 * Room::STATUS_DIRTY vaut 6 et le libelle existe, mais la ligne
 * correspondante manquait dans room_statuses : MySQL refusait la clef
 * etrangere, l'exception etait attrapee et consignee, et plus rien ne se
 * passait. Le journal de production en portait la trace a chaque passage.
 */
class MenageTest extends TestCase
{
    use DatabaseTransactions;

    public function test_le_statut_a_nettoyer_existe_en_base(): void
    {
        $this->assertTrue(
            DB::table('room_statuses')->where('id', Room::STATUS_DIRTY)->exists(),
            'room_statuses n\'a pas de ligne pour STATUS_DIRTY : toute mise a jour vers ce statut echoue.'
        );
    }

    public function test_chaque_statut_du_code_a_sa_ligne_en_base(): void
    {
        $constantes = [
            'STATUS_AVAILABLE' => Room::STATUS_AVAILABLE,
            'STATUS_OCCUPIED' => Room::STATUS_OCCUPIED,
            'STATUS_MAINTENANCE' => Room::STATUS_MAINTENANCE,
            'STATUS_RESERVED' => Room::STATUS_RESERVED,
            'STATUS_CLEANING' => Room::STATUS_CLEANING,
            'STATUS_DIRTY' => Room::STATUS_DIRTY,
        ];

        $presents = DB::table('room_statuses')->pluck('id')->all();

        foreach ($constantes as $nom => $id) {
            $this->assertContains($id, $presents, "$nom = $id n'existe pas dans room_statuses.");
        }
    }

    public function test_une_chambre_peut_vraiment_etre_marquee_a_nettoyer(): void
    {
        $type = Type::firstOrCreate(
            ['name' => 'Type menage (test)'],
            ['information' => 'Test', 'base_price' => 30000, 'capacity' => 2, 'is_active' => true]
        );

        $chambre = Room::create([
            'type_id' => $type->id,
            'room_status_id' => Room::STATUS_OCCUPIED,
            'number' => 'MEN-'.uniqid(),
            'name' => 'Chambre menage',
            'capacity' => 2,
            'price' => 30000,
            'view' => 'Test',
        ]);

        $chambre->update(['room_status_id' => Room::STATUS_DIRTY, 'needs_cleaning' => 1]);

        $this->assertSame(Room::STATUS_DIRTY, $chambre->fresh()->room_status_id);
        $this->assertSame('À nettoyer', $chambre->fresh()->status_label);
    }
}
