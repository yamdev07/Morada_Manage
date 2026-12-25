<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Le statut « A nettoyer » manquait a l'appel.
 *
 * Room::STATUS_DIRTY vaut 6 et le libelle « A nettoyer » existe depuis
 * longtemps, mais room_statuses s'arrete a 5. Chaque fois que le menage
 * essaie de marquer une chambre liberee comme sale, MySQL refuse la clef
 * etrangere ; l'exception est attrapee et consignee, donc rien ne se voit,
 * sinon qu'aucune chambre n'est jamais signalee a nettoyer.
 *
 * Trace laissee en production : « Auto-mark error: SQLSTATE[23000] …
 * rooms_room_status_id_foreign … set room_status_id = 6 ».
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::table('room_statuses')->where('id', 6)->exists()) {
            return;
        }

        DB::table('room_statuses')->insert([
            'id' => 6,
            'name' => 'Dirty',
            'code' => 'DRT',
            'information' => 'Room needs cleaning after guest departure',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        // On ne retire la ligne que si plus aucune chambre ne s'y rattache,
        // sous peine de casser la clef etrangere.
        if (! DB::table('rooms')->where('room_status_id', 6)->exists()) {
            DB::table('room_statuses')->where('id', 6)->delete();
        }
    }
};
