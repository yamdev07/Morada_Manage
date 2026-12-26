<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Qui peut entrer dans le module restaurant.
 *
 * Constat avant correction : le bloc restaurant est pose dans un groupe
 * checkrole:Super,Admin,Customer,Housekeeping,Receptionist. Un client de
 * l'hotel, qui dispose d'un compte des lors qu'il a donne son adresse,
 * atteint donc le chiffre d'affaires du restaurant.
 */
class AccesRestaurantTest extends TestCase
{
    use DatabaseTransactions;

    private function utilisateur(string $role): User
    {
        return User::create([
            'name' => 'Test '.$role,
            'email' => Str::lower($role).'-'.uniqid().'@test.local',
            'password' => bcrypt('motdepasse'),
            'role' => $role,
            'random_key' => Str::random(60),
        ]);
    }

    public function test_un_client_ne_doit_pas_voir_le_chiffre_daffaires_du_restaurant(): void
    {
        $reponse = $this->actingAs($this->utilisateur('Customer'))->get('/restaurant/sales');

        $this->assertNotEquals(
            200,
            $reponse->getStatusCode(),
            "Un client de l'hotel atteint le chiffre d'affaires du restaurant."
        );
    }

    public function test_une_femme_de_chambre_ne_doit_pas_prendre_de_commande(): void
    {
        $reponse = $this->actingAs($this->utilisateur('Housekeeping'))->get('/restaurant/orders');

        $this->assertNotEquals(
            200,
            $reponse->getStatusCode(),
            'Le menage atteint la prise de commande du restaurant.'
        );
    }

    public function test_un_client_ne_doit_pas_voir_la_gestion_des_commandes(): void
    {
        $reponse = $this->actingAs($this->utilisateur('Customer'))->get('/restaurant/orders');

        $this->assertNotEquals(200, $reponse->getStatusCode());
    }
}
