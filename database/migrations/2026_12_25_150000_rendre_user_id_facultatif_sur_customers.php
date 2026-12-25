<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Un client de passage n'a pas forcement de compte.
 *
 * customers.user_id etait NOT NULL : impossible d'enregistrer quelqu'un
 * sans lui creer un compte, donc sans lui reclamer une adresse e-mail,
 * puisque users.email est obligatoire et unique. A la reception, le
 * contournement etait d'y mettre l'identifiant de la personne a
 * l'accueil — si bien que la fiche du client affichait l'adresse et
 * l'avatar du receptionniste.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->unsignedBigInteger('user_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->unsignedBigInteger('user_id')->nullable(false)->change();
        });
    }
};
