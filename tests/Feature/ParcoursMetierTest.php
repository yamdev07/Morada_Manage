<?php

namespace Tests\Feature;

use App\Models\CashierSession;
use App\Models\Customer;
use App\Models\Room;
use App\Models\Transaction;
use App\Models\Type;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * Parcours metier reels : on soumet les formulaires, on ne se contente pas
 * d'ouvrir les pages.
 *
 * Les smoke-tests existants verifient qu'une page ne plante pas. Ils ne
 * voient donc rien quand l'enregistrement, lui, echoue : le check-in direct
 * repondait « Erreur lors du check-in direct » sans qu'aucun test ne bouge.
 * Ces tests-ci verifient l'effet en base, pas le code HTTP.
 */
class ParcoursMetierTest extends TestCase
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

    private function chambreLibre(): Room
    {
        $type = Type::firstOrCreate(
            ['name' => 'Type parcours (test)'],
            ['information' => 'Test', 'base_price' => 30000, 'capacity' => 2, 'is_active' => true]
        );

        return Room::create([
            'type_id' => $type->id,
            'room_status_id' => Room::STATUS_AVAILABLE,
            'number' => 'PARC-'.uniqid(),
            'name' => 'Chambre parcours',
            'capacity' => 2,
            'price' => 30000,
            'view' => 'Test',
        ]);
    }

    private function client(): Customer
    {
        return Customer::create([
            'name' => 'Client parcours',
            'email' => 'parcours-'.uniqid().'@test.local',
            'phone' => '97000000',
            'address' => 'Cove',
            'job' => 'Test',
            'birthdate' => '1990-01-01',
            'gender' => 'Male',
            'user_id' => User::query()->value('id'),
        ]);
    }

    private function sejour(Room $room, string $statut = 'reservation'): Transaction
    {
        return Transaction::create([
            'user_id' => User::query()->value('id'),
            'customer_id' => $this->client()->id,
            'room_id' => $room->id,
            'check_in' => now()->startOfDay(),
            'check_out' => now()->addDays(2)->startOfDay(),
            'status' => $statut,
            'person_count' => 2,
        ]);
    }

    // ──────────────────────────────────────────────
    //  CHECK-IN DIRECT  (le bug signale)
    // ──────────────────────────────────────────────

    public function test_le_checkin_direct_enregistre_vraiment_le_client_et_le_sejour(): void
    {
        $user = $this->receptionniste();
        $room = $this->chambreLibre();

        $clientsAvant = Customer::count();
        $sejoursAvant = Transaction::count();

        $reponse = $this->actingAs($user)->post('/checkin/process-direct-checkin', [
            'room_id' => $room->id,
            'check_in' => now()->format('Y-m-d'),
            'check_out' => now()->addDays(2)->format('Y-m-d'),
            'customer_name' => 'Arrivee Directe',
            'customer_phone' => '97123456',
            'customer_email' => 'direct-'.uniqid().'@test.local',
            'person_count' => 2,
            'notes' => 'Test parcours',
        ]);

        $reponse->assertSessionHasNoErrors();

        // Le symptome signale : « on n'arrive pas a voir ou les clients ont
        // ete enregistres ». S'ils ne sont pas en base, c'est que la
        // transaction a ete annulee.
        $this->assertEquals(
            $clientsAvant + 1,
            Customer::count(),
            "Le client n'a pas ete enregistre : le check-in direct a fait un rollback."
        );

        $this->assertEquals(
            $sejoursAvant + 1,
            Transaction::count(),
            "Le sejour n'a pas ete cree."
        );

        $client = Customer::where('name', 'Arrivee Directe')->latest('id')->first();
        $this->assertNotNull($client, 'Le client est introuvable dans la liste.');

        $sejour = Transaction::where('customer_id', $client->id)->first();
        $this->assertNotNull($sejour, 'Aucun sejour rattache au client.');
        $this->assertEquals('active', $sejour->status);
        $this->assertNotNull($sejour->user_id, 'transactions.user_id est NOT NULL : il doit etre renseigne.');
        $this->assertNotNull($sejour->actual_check_in, "L'heure d'arrivee reelle n'a pas ete enregistree.");
        $this->assertEquals($user->id, $sejour->checked_in_by, 'Le receptionniste qui a fait le check-in n\'est pas trace.');
    }

    public function test_le_client_cree_par_checkin_direct_apparait_dans_la_liste(): void
    {
        $user = $this->receptionniste();
        $room = $this->chambreLibre();
        $nom = 'Visible Liste '.uniqid();

        $this->actingAs($user)->post('/checkin/process-direct-checkin', [
            'room_id' => $room->id,
            'check_in' => now()->format('Y-m-d'),
            'check_out' => now()->addDay()->format('Y-m-d'),
            'customer_name' => $nom,
            'customer_phone' => '97123456',
            'person_count' => 1,
        ]);

        // On verifie d'abord la base : assertSee seul serait un faux positif,
        // le terme recherche etant reaffiche dans le champ de recherche.
        $this->assertDatabaseHas('customers', ['name' => $nom]);

        // La liste est paginee a 8 : on cherche le client explicitement.
        $reponse = $this->actingAs($user)->get('/customer?search='.urlencode($nom));

        $reponse->assertOk();
        $reponse->assertSee($nom);
    }

    public function test_le_checkin_direct_refuse_une_chambre_deja_occupee(): void
    {
        $user = $this->receptionniste();
        $room = $this->chambreLibre();

        // Un sejour actif occupe deja la chambre sur la periode
        $this->sejour($room, 'active');

        $sejoursAvant = Transaction::count();

        $this->actingAs($user)->post('/checkin/process-direct-checkin', [
            'room_id' => $room->id,
            'check_in' => now()->format('Y-m-d'),
            'check_out' => now()->addDay()->format('Y-m-d'),
            'customer_name' => 'Double Occupation',
            'customer_phone' => '97123456',
            'person_count' => 1,
        ]);

        $this->assertEquals(
            $sejoursAvant,
            Transaction::count(),
            'Une chambre deja occupee a quand meme ete attribuee.'
        );
    }

    // ──────────────────────────────────────────────
    //  CHECK-IN SUR RESERVATION EXISTANTE
    // ──────────────────────────────────────────────

    public function test_le_checkin_dune_reservation_existante_fonctionne(): void
    {
        $user = $this->receptionniste();
        $room = $this->chambreLibre();
        $sejour = $this->sejour($room);

        $reponse = $this->actingAs($user)->post("/checkin/{$sejour->id}", [
            'adults' => 2,
            'children' => 0,
            'id_type' => 'cni',
            'id_number' => 'B123456',
            'nationality' => 'Beninoise',
            'special_requests' => 'Etage calme',
        ]);

        $reponse->assertSessionHasNoErrors();

        $sejour->refresh();
        $this->assertEquals('active', $sejour->status, "Le sejour n'est pas passe en actif.");
        $this->assertNotNull($sejour->actual_check_in, "L'heure d'arrivee n'a pas ete enregistree.");
    }

    // ──────────────────────────────────────────────
    //  CLIENTS
    // ──────────────────────────────────────────────

    public function test_on_peut_enregistrer_un_client_depuis_le_formulaire(): void
    {
        $user = $this->receptionniste();
        $avant = Customer::count();

        $reponse = $this->actingAs($user)->post('/customer', [
            'name' => 'Nouveau Client',
            'address' => 'Cotonou',
            'job' => 'Commercant',
            'birthdate' => '1988-05-12',
            'gender' => 'Male',
            'email' => 'nouveau-'.uniqid().'@test.local',
            'phone' => '97555555',
        ]);

        $reponse->assertSessionHasNoErrors();
        $this->assertEquals($avant + 1, Customer::count(), "Le client n'a pas ete enregistre.");
    }

    public function test_la_liste_des_clients_saffiche(): void
    {
        $client = $this->client();

        $reponse = $this->actingAs($this->receptionniste())
            ->get('/customer?search='.urlencode($client->name));

        $reponse->assertOk();
        $reponse->assertSee($client->name);
    }

    // ──────────────────────────────────────────────
    //  CAISSE
    // ──────────────────────────────────────────────

    public function test_on_peut_ouvrir_puis_fermer_une_session_de_caisse(): void
    {
        $user = $this->receptionniste();

        CashierSession::where('user_id', $user->id)->where('status', 'active')->delete();

        $reponse = $this->actingAs($user)->post('/cashier/sessions', [
            'notes' => 'Ouverture test',
        ]);
        $reponse->assertSessionHasNoErrors();

        $session = CashierSession::where('user_id', $user->id)
            ->where('status', 'active')->latest('id')->first();

        $this->assertNotNull($session, "La session de caisse n'a pas ete ouverte.");

        // La cloture passe par destroy(), c'est ce que fait l'interface.
        // Elle ecrit closed_by, expected_balance, shortage_amount...
        $this->actingAs($user)->delete("/cashier/sessions/{$session->id}", [
            'final_balance' => 0,
        ]);

        $this->assertNotEquals(
            'active',
            $session->fresh()->status,
            "La session de caisse n'a pas pu etre fermee."
        );
    }

    // ──────────────────────────────────────────────
    //  PAGES REPAREES
    // ──────────────────────────────────────────────

    public function test_reserver_pour_un_client_existant_saffiche(): void
    {
        // Le bouton « Reserver pour un client existant » de la liste des
        // transactions pointait vers une methode qui n'existait pas.
        $client = $this->client();

        $reponse = $this->actingAs($this->receptionniste())
            ->get('/transaction/reservation/pickFromCustomer?q='.urlencode($client->name));

        $reponse->assertOk();
        $reponse->assertSee($client->name);
        // Le template affichait un numero indonesien code en dur.
        $reponse->assertDontSee('+6281233808395');
    }

    public function test_marquer_une_chambre_comme_nettoyee_fonctionne(): void
    {
        $room = $this->chambreLibre();
        $room->update(['room_status_id' => 3]); // sale

        $reponse = $this->actingAs($this->receptionniste())
            ->post("/housekeeping/room/{$room->id}/mark-cleaned");

        $reponse->assertSessionHasNoErrors();

        $this->assertNotEquals(
            3,
            $room->fresh()->room_status_id,
            "La chambre est restee marquee comme sale."
        );
    }

    // ──────────────────────────────────────────────
    //  INTEGRITE DES ROUTES
    // ──────────────────────────────────────────────

    public function test_aucune_route_ne_pointe_vers_du_code_inexistant(): void
    {
        // 19 routes pointaient vers des methodes de controleur absentes :
        // chacune renvoyait une 500 des qu'on l'atteignait, dont les boutons
        // « chambre nettoyee » et « reserver pour un client existant ».
        // Ce test empeche la situation de revenir.
        $casses = [];

        foreach (\Illuminate\Support\Facades\Route::getRoutes() as $route) {
            $action = $route->getAction('uses');

            if (! is_string($action) || ! str_contains($action, '@')) {
                continue;
            }

            [$classe, $methode] = explode('@', $action);

            if (! class_exists($classe)) {
                $casses[] = $route->uri().' -> classe absente : '.$classe;
                continue;
            }

            if (! method_exists($classe, $methode)) {
                $casses[] = $route->uri().' -> '.class_basename($classe).'::'.$methode.'() absente';
            }
        }

        $this->assertSame([], $casses, "Routes pointant vers du code inexistant :\n".implode("\n", $casses));
    }

    public function test_le_tableau_de_bord_caisse_compte_les_checkins_sans_planter(): void
    {
        // Il interroge checked_in_by et actual_check_in : deux colonnes qui
        // n'existaient pas, ce qui faisait planter la requete.
        $reponse = $this->actingAs($this->receptionniste())->get('/cashier/dashboard');

        $reponse->assertOk();
    }
}
