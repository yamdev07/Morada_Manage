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

    // ── Le role Restaurant : ce qu'il peut, ce qu'il ne peut pas ─────

    /**
     * Portee retenue avec l'exploitant : prendre et suivre les commandes,
     * consulter la carte, tenir les reservations de table.
     */
    public function test_le_service_en_salle_atteint_son_poste_de_travail(): void
    {
        $serveur = $this->utilisateur('Restaurant');

        foreach (['/restaurant', '/restaurant/orders', '/restaurant/menus', '/restaurant/reservations'] as $url) {
            $this->actingAs($serveur)->get($url)->assertOk();
        }
    }

    public function test_le_service_en_salle_ne_voit_pas_les_recettes(): void
    {
        $this->actingAs($this->utilisateur('Restaurant'))
            ->get('/restaurant/sales')
            ->assertRedirect();
    }

    public function test_le_service_en_salle_ne_touche_pas_a_la_carte(): void
    {
        $serveur = $this->utilisateur('Restaurant');

        foreach (['/restaurant/menus/create', '/restaurant/categories'] as $url) {
            $this->actingAs($serveur)->get($url)->assertRedirect();
        }
    }

    /**
     * Le point de depart : un serveur n'avait d'autre choix que le role
     * Receptionist, qui ouvre les arrivees, les paiements et la caisse.
     */
    public function test_le_service_en_salle_na_aucun_acces_a_lhotel(): void
    {
        $serveur = $this->utilisateur('Restaurant');

        foreach (['/checkin/direct', '/transaction', '/customer', '/cashier/dashboard', '/room'] as $url) {
            $reponse = $this->actingAs($serveur)->get($url);
            $this->assertNotEquals(200, $reponse->getStatusCode(), "Le service en salle atteint $url");
        }
    }

    /**
     * /home etait dans un groupe checkrole qui ne nomme pas ce role :
     * CheckRole repondait par un redirect()->back(), soit la page de
     * connexion. Le serveur n'aurait jamais pu entrer.
     */
    public function test_apres_connexion_le_serveur_arrive_au_restaurant(): void
    {
        $this->actingAs($this->utilisateur('Restaurant'))
            ->get('/home')
            ->assertRedirect(route('restaurant.index'));
    }

    public function test_les_autres_arrivent_toujours_au_tableau_de_bord(): void
    {
        $this->actingAs($this->utilisateur('Receptionist'))
            ->get('/home')
            ->assertRedirect(route('dashboard.index'));
    }

    public function test_le_role_peut_etre_attribue_depuis_le_formulaire(): void
    {
        $super = User::where('role', 'Super')->first();

        if (! $super) {
            $this->markTestSkipped('Aucun Super en base.');
        }

        $email = 'serveur-'.uniqid().'@test.local';

        $this->actingAs($super)->post('/user', [
            'name' => 'Serveur Test',
            'email' => $email,
            'password' => 'motdepasse1',
            'password_confirmation' => 'motdepasse1',
            'role' => 'Restaurant',
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('users', ['email' => $email, 'role' => 'Restaurant']);
    }

    /**
     * Masquer par CSS ne suffirait pas : le chiffre ne doit pas figurer
     * dans la page envoyee, ou il se lirait dans le code source.
     */
    public function test_la_recette_du_jour_nest_pas_dans_la_page_du_serveur(): void
    {
        $html = $this->actingAs($this->utilisateur('Restaurant'))
            ->get('/restaurant')->assertOk()->getContent();

        foreach (['Encaissé aujourd\'hui', 'Plats les plus commandés', 'restaurant/sales'] as $indice) {
            $this->assertStringNotContainsString($indice, $html, "La page du serveur contient : $indice");
        }
    }
}
