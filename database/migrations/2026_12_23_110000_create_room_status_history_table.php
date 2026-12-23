<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Historique des changements de statut des chambres.
 *
 * RoomController ecrit dans room_status_history a trois endroits
 * (passage en « sale », mise a jour automatique depuis les reservations)
 * et la lit dans statusHistory(), mais la table n'a jamais ete creee :
 * « Base table or view not found: 1146 ».
 *
 * La page /room/{id}/status-history renvoyait donc une 500, et les deux
 * chemins d'ecriture plantaient egalement.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('room_status_history')) {
            return;
        }

        Schema::create('room_status_history', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('room_id');
            $table->unsignedBigInteger('old_status_id')->nullable();
            $table->unsignedBigInteger('new_status_id')->nullable();
            $table->unsignedBigInteger('changed_by')->nullable();
            $table->string('reason')->nullable();
            $table->dateTime('changed_at')->nullable();
            $table->timestamps();

            // La page d'historique filtre sur room_id et trie sur changed_at.
            $table->index(['room_id', 'changed_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('room_status_history');
    }
};
