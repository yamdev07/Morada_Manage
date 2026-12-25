<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * Deux symptomes signales par la reception :
 *
 *   « les noms que j'ai enregistres sont dans le PC mais je n'arrive pas a
 *     les retrouver dans la recherche des clients »
 *   « il y a aussi des clients qui ne veulent pas donner leur mail »
 *
 * Les deux tenaient a la meme cause : l'adresse e-mail etait obligatoire
 * parce qu'un compte etait systematiquement cree, et la recherche
 * interrogeait l'adresse de ce compte — celui du receptionniste pour les
 * fiches ouvertes a l'arrivee — au lieu de celle de la fiche client.
 */
class ClientSansCompteTest extends TestCase
{
    use DatabaseTransactions;

    private function receptionniste(): User
    {
        $user = User::whereIn('role', ['Super', 'Admin', 'Receptionist'])->first();

        if (! $user) {
            $this->markTestSkipped('Aucun utilisateur habilite en base.');
        }

        return $user;
    }

    // ── Enregistrer sans adresse e-mail ──────────────────────────────

    public function test_un_client_peut_etre_enregistre_sans_adresse_email(): void
    {
        $nom = 'Sans Mail '.uniqid();

        $reponse = $this->actingAs($this->receptionniste())->post('/customer', [
            'name' => $nom,
            'address' => 'Cove',
            'job' => 'Commercant',
            'birthdate' => '1990-01-01',
            'gender' => 'Male',
            'phone' => '97555444',
        ]);

        $reponse->assertSessionHasNoErrors();
        $this->assertDatabaseHas('customers', ['name' => $nom, 'phone' => '97555444']);

        $client = Customer::where('name', $nom)->first();
        $this->assertNull($client->user_id, 'Aucun compte ne doit etre cree sans adresse.');
        $this->assertNull($client->contact_email);
    }

    public function test_avec_une_adresse_le_compte_est_bien_cree(): void
    {
        $nom = 'Avec Mail '.uniqid();
        $email = 'avecmail-'.uniqid().'@test.local';

        $this->actingAs($this->receptionniste())->post('/customer', [
            'name' => $nom,
            'address' => 'Cove',
            'job' => 'Commercant',
            'birthdate' => '1990-01-01',
            'gender' => 'Male',
            'email' => $email,
        ])->assertSessionHasNoErrors();

        $client = Customer::where('name', $nom)->first();
        $this->assertNotNull($client->user_id, 'Une adresse fournie doit ouvrir un compte.');
        $this->assertSame($email, $client->email, "L'adresse doit aussi figurer sur la fiche.");
        $this->assertDatabaseHas('users', ['email' => $email, 'role' => 'Customer']);
    }

    // ── Retrouver un client ──────────────────────────────────────────

    /**
     * La fiche ouverte a l'arrivee porte l'adresse sur le client lui-meme.
     * C'est precisement celle que la recherche du check-in ignorait.
     */
    public function test_la_recherche_du_checkin_trouve_par_nom_telephone_et_adresse(): void
    {
        $marqueur = uniqid();
        $client = Customer::create([
            'name' => 'Trouvable '.$marqueur,
            'email' => 'trouvable-'.$marqueur.'@test.local',
            'phone' => '9788'.random_int(1000, 9999),
            'address' => 'Cove',
            'job' => 'Test',
            'birthdate' => '1990-01-01',
            'gender' => 'Male',
            'user_id' => null,
        ]);

        foreach (['Trouvable '.$marqueur, $client->phone, $client->email] as $terme) {
            $reponse = $this->actingAs($this->receptionniste())
                ->getJson('/api/customers?search='.urlencode($terme));

            $reponse->assertOk();
            $this->assertContains(
                $client->id,
                array_column($reponse->json(), 'id'),
                "La recherche du check-in ne trouve pas le client avec : $terme"
            );
        }
    }

    public function test_la_liste_des_clients_trouve_aussi_par_adresse_de_la_fiche(): void
    {
        $marqueur = uniqid();
        $client = Customer::create([
            'name' => 'Liste '.$marqueur,
            'email' => 'liste-'.$marqueur.'@test.local',
            'phone' => '9777'.random_int(1000, 9999),
            'address' => 'Cove',
            'job' => 'Test',
            'birthdate' => '1990-01-01',
            'gender' => 'Male',
            'user_id' => null,
        ]);

        foreach ([$client->name, $client->phone, $client->email] as $terme) {
            $this->actingAs($this->receptionniste())
                ->get('/customer?search='.urlencode($terme))
                ->assertOk()
                ->assertSee($client->name);
        }
    }

    // ── Les pages ne doivent pas casser sans compte ──────────────────

    public function test_les_pages_client_tiennent_sans_compte_lie(): void
    {
        $client = Customer::create([
            'name' => 'Sans Compte '.uniqid(),
            'phone' => '97111222',
            'address' => 'Cove',
            'job' => 'Test',
            'birthdate' => '1990-01-01',
            'gender' => 'Male',
            'user_id' => null,
        ]);

        $user = $this->receptionniste();

        foreach (['/customer', '/customer/'.$client->id, '/customer/'.$client->id.'/edit'] as $url) {
            $this->actingAs($user)->get($url)->assertOk();
        }
    }

    /**
     * La vignette etait fabriquee par un service distant, avec le nom du
     * client dans l'adresse, et sa couleur tiree au sort a chaque rendu.
     */
    public function test_la_vignette_du_client_est_locale_et_stable(): void
    {
        $client = Customer::create([
            'name' => 'Ada Lovelace',
            'phone' => '97333222',
            'address' => 'Cove',
            'job' => 'Test',
            'birthdate' => '1990-01-01',
            'gender' => 'Female',
            'user_id' => null,
        ]);

        $vignette = $client->avatar_url;

        $this->assertStringStartsWith('data:image/svg+xml;base64,', $vignette);
        $this->assertStringNotContainsString('ui-avatars.com', $vignette);
        $this->assertSame($vignette, $client->fresh()->avatar_url, 'La couleur doit rester la meme.');
        $this->assertStringContainsString('AL', base64_decode(substr($vignette, 26)));
    }
}
