<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Remet le schema en phase avec ce que le code ecrit deja.
 *
 * Plusieurs colonnes sont declarees dans les $fillable des modeles, ecrites
 * par les controleurs et lues par les vues, mais n'existent dans aucune base
 * (ni en dev, ni sur une base fraichement migree) : la migration qui les
 * creait n'a jamais ete ecrite ou a ete perdue.
 *
 * Consequences constatees avant ce correctif :
 *   - check-in direct ET check-in normal : « Unknown column 'actual_check_in' »
 *   - fermeture d'une session de caisse  : « Unknown column 'closed_by' »
 *   - verification d'un paiement         : « Unknown column 'verified_at' »
 *   - tableau de bord caisse             : requete sur 'checked_in_by'
 *
 * Chaque ajout est garde par hasColumn : la migration peut tourner sur une
 * base de prod partiellement a jour sans rien casser.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            if (! Schema::hasColumn('transactions', 'actual_check_in')) {
                $table->dateTime('actual_check_in')->nullable()->after('check_in_time');
            }
            if (! Schema::hasColumn('transactions', 'checked_in_by')) {
                $table->unsignedBigInteger('checked_in_by')->nullable();
            }
            if (! Schema::hasColumn('transactions', 'special_requests')) {
                $table->text('special_requests')->nullable();
            }
            if (! Schema::hasColumn('transactions', 'id_type')) {
                $table->string('id_type')->nullable();
            }
            if (! Schema::hasColumn('transactions', 'id_number')) {
                $table->string('id_number')->nullable();
            }
            if (! Schema::hasColumn('transactions', 'nationality')) {
                $table->string('nationality')->nullable();
            }
            if (! Schema::hasColumn('transactions', 'late_checkout')) {
                $table->boolean('late_checkout')->default(false);
            }
        });

        Schema::table('customers', function (Blueprint $table) {
            foreach ([
                'identification_type' => fn () => $table->string('identification_type')->nullable(),
                'identification_number' => fn () => $table->string('identification_number')->nullable(),
                'nationality' => fn () => $table->string('nationality')->nullable(),
                'company' => fn () => $table->string('company')->nullable(),
                'notes' => fn () => $table->text('notes')->nullable(),
                'preferences' => fn () => $table->text('preferences')->nullable(),
                'special_requests' => fn () => $table->text('special_requests')->nullable(),
                'payment_preferences' => fn () => $table->string('payment_preferences')->nullable(),
                'last_visit' => fn () => $table->dateTime('last_visit')->nullable(),
                'loyalty_points' => fn () => $table->integer('loyalty_points')->default(0),
            ] as $colonne => $creer) {
                if (! Schema::hasColumn('customers', $colonne)) {
                    $creer();
                }
            }
        });

        Schema::table('payments', function (Blueprint $table) {
            foreach ([
                'payment_date' => fn () => $table->dateTime('payment_date')->nullable(),
                'verified_by' => fn () => $table->unsignedBigInteger('verified_by')->nullable(),
                'verified_at' => fn () => $table->dateTime('verified_at')->nullable(),
                'payment_gateway_response' => fn () => $table->text('payment_gateway_response')->nullable(),
                // Morada Lodge encaisse en FCFA : XOF est la seule valeur attendue.
                'currency' => fn () => $table->string('currency', 3)->default('XOF'),
                'exchange_rate' => fn () => $table->decimal('exchange_rate', 12, 6)->nullable(),
                'fees' => fn () => $table->decimal('fees', 12, 2)->nullable(),
                'tax' => fn () => $table->decimal('tax', 12, 2)->nullable(),
                'notes' => fn () => $table->text('notes')->nullable(),
            ] as $colonne => $creer) {
                if (! Schema::hasColumn('payments', $colonne)) {
                    $creer();
                }
            }
        });

        Schema::table('cashier_sessions', function (Blueprint $table) {
            foreach ([
                'closed_by' => fn () => $table->unsignedBigInteger('closed_by')->nullable(),
                'verified_by' => fn () => $table->unsignedBigInteger('verified_by')->nullable(),
                'verified_at' => fn () => $table->dateTime('verified_at')->nullable(),
                'terminal_id' => fn () => $table->string('terminal_id')->nullable(),
                'opening_note' => fn () => $table->text('opening_note')->nullable(),
                'total_cash' => fn () => $table->decimal('total_cash', 14, 2)->default(0),
                'total_card' => fn () => $table->decimal('total_card', 14, 2)->default(0),
                'total_transfer' => fn () => $table->decimal('total_transfer', 14, 2)->default(0),
                'total_mobile_money' => fn () => $table->decimal('total_mobile_money', 14, 2)->default(0),
                'total_other' => fn () => $table->decimal('total_other', 14, 2)->default(0),
                'total_refunds' => fn () => $table->decimal('total_refunds', 14, 2)->default(0),
                'expected_balance' => fn () => $table->decimal('expected_balance', 14, 2)->nullable(),
                'declared_amount' => fn () => $table->decimal('declared_amount', 14, 2)->nullable(),
                'actual_amount' => fn () => $table->decimal('actual_amount', 14, 2)->nullable(),
                'shortage_amount' => fn () => $table->decimal('shortage_amount', 14, 2)->nullable(),
                'excess_amount' => fn () => $table->decimal('excess_amount', 14, 2)->nullable(),
            ] as $colonne => $creer) {
                if (! Schema::hasColumn('cashier_sessions', $colonne)) {
                    $creer();
                }
            }
        });
    }

    public function down(): void
    {
        // Volontairement vide : ces colonnes portent des donnees metier
        // (heure d'arrivee reelle, ecarts de caisse, verifications de
        // paiement). Les supprimer ferait perdre de l'historique, et le
        // code ne sait de toute facon pas fonctionner sans elles.
    }
};
