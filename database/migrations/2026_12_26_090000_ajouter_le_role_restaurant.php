<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Un role propre au service en salle.
 *
 * Sans lui, donner a un serveur de quoi saisir une commande obligeait a
 * en faire un Receptionist : il heritait alors des arrivees, des
 * paiements de sejour et des sessions de caisse.
 *
 * Portee retenue : prendre et suivre les commandes, consulter la carte,
 * tenir les reservations de table. Ni recettes, ni modification de la
 * carte, ni annulation.
 */
return new class extends Migration
{
    private const AVANT = "enum('Super','Admin','Customer','Receptionist','Housekeeping')";

    private const APRES = "enum('Super','Admin','Customer','Receptionist','Housekeeping','Restaurant')";

    public function up(): void
    {
        DB::statement('ALTER TABLE users MODIFY role '.self::APRES);
    }

    public function down(): void
    {
        // Les comptes du service perdraient leur role : on les bascule en
        // Receptionist, faute de quoi MySQL les viderait en silence.
        DB::table('users')->where('role', 'Restaurant')->update(['role' => 'Receptionist']);

        DB::statement('ALTER TABLE users MODIFY role '.self::AVANT);
    }
};
