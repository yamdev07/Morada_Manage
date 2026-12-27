<?php

use App\Http\Controllers\ActivityController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\AuthorizationController;
use App\Http\Controllers\AvailabilityController;
use App\Http\Controllers\CashierSessionController;
use App\Http\Controllers\ChartController;
use App\Http\Controllers\CheckInController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\FacilityController;
use App\Http\Controllers\FrontendController;
use App\Http\Controllers\HousekeepingController;
use App\Http\Controllers\ImageController;
use App\Http\Controllers\NotificationsController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\RestaurantCategoryController;
use App\Http\Controllers\RestaurantController;
use App\Http\Controllers\RoomController;
use App\Http\Controllers\RoomStatusController;
use App\Http\Controllers\TransactionController;
use App\Http\Controllers\TransactionRoomReservationController;
use App\Http\Controllers\TypeController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| contains the "web" middleware group. Now create something great!
|
*/
// ==================== ROUTES FRONTEND (Site Vitrine) ====================
Route::get('/', [FrontendController::class, 'home'])->name('frontend.home');
Route::get('/chambres', [FrontendController::class, 'rooms'])->name('frontend.rooms');
Route::get('/chambre/{id}', [FrontendController::class, 'roomDetails'])->name('frontend.room.details');
Route::get('/restaurant-vitrine', [FrontendController::class, 'restaurant'])->name('frontend.restaurant');
Route::get('/services', [FrontendController::class, 'services'])->name('frontend.services');
Route::get('/contact', [FrontendController::class, 'contact'])->name('frontend.contact');
Route::post('/contact/submit', [FrontendController::class, 'contactSubmit'])->name('frontend.contact.submit');
Route::post('/restaurant/reservation', [FrontendController::class, 'restaurantReservationStore'])
    ->name('restaurant.reservation.store');
Route::post('/reservation/request', [FrontendController::class, 'reservationRequest'])->name('frontend.reservation.request');
Route::get('/reservation', [FrontendController::class, 'reservationForm'])->name('frontend.reservation');
Route::post('/reservation/submit', [FrontendController::class, 'submitReservation'])->name('frontend.reservation.submit');

Route::get('/api/available-rooms', [FrontendController::class, 'availableRooms'])->name('api.available-rooms');

// ==================== ROUTES D'AUTHENTIFICATION ====================
Route::view('/login', 'auth.login')->name('login.index');
Route::post('/login', [AuthController::class, 'login'])->name('login');

// ==================== ROUTE LOGOUT GLOBALE ====================
Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

// ==================== ROUTE LOGOUT URGENCE ====================
Route::get('/logout-now', function () {
    try {
        $userName = auth()->check() ? auth()->user()->name : 'Utilisateur';

        \Illuminate\Support\Facades\Auth::logout();
        session()->flush();
        session()->invalidate();
        session()->regenerateToken();

        \Illuminate\Support\Facades\Cookie::queue(\Illuminate\Support\Facades\Cookie::forget('laravel_session'));
        \Illuminate\Support\Facades\Cookie::queue(\Illuminate\Support\Facades\Cookie::forget('XSRF-TOKEN'));

        return redirect('/login')->with('success', '✅ Déconnexion réussie. Au revoir '.$userName.' !');

    } catch (\Exception $e) {
        return redirect('/login')->with('error', 'Erreur de déconnexion: '.$e->getMessage());
    }
})->name('logout.now');

// ==================== FORGOT PASSWORD ====================
Route::group(['middleware' => 'guest'], function () {
    Route::get('/forgot-password', fn () => view('auth.passwords.email'))->name('password.request');
    Route::post('/forgot-password', [AuthController::class, 'forgotPassword'])->name('password.email');
    Route::get('/reset-password/{token}', fn (string $token) => view('auth.reset-password', ['token' => $token]))
        ->name('password.reset');
    Route::post('/reset-password', [AuthController::class, 'resetPassword'])->name('password.update');
});

// ==================== ROUTES D'AUTORISATION ====================
// Retirees : AuthorizationController n'a aucune de ces quatre methodes, ces
// routes ne pouvaient que renvoyer une 500. Rien dans l'interface n'y menait.

// ==================== ROUTES SUPER ADMIN SEULEMENT ====================
Route::group(['middleware' => ['auth', 'checkrole:Super']], function () {
    Route::resource('user', UserController::class);
    Route::post('/user/{user}/reset-password', [UserController::class, 'resetPassword'])
        ->name('user.password.reset');

    // Routes supplementaires retirees : UserController n'implemente ni
    // resetPassword, ni toggleStatus, ni activity, ni export. Aucun lien de
    // l'interface n'y menait, elles ne pouvaient que renvoyer une 500.
});

// ==================== ROUTES ADMIN + RÉCEPTIONNISTES (AVEC RESTRICTIONS) ====================
Route::group(['middleware' => ['auth', 'checkrole:Super,Admin,Receptionist', 'admin.restrict', 'receptionist.restrict']], function () {

    // ==================== IMAGES ====================
    Route::post('/room/{room}/image/upload', [ImageController::class, 'store'])->name('image.store')
        ->middleware('checkrole:Super,Admin');
    Route::delete('/image/{image}', [ImageController::class, 'destroy'])->name('image.destroy')
        ->middleware('checkrole:Super,Admin');

    // ==================== ROUTE RACCOURCIE ====================
    Route::get('/createIdentity', function () {
        return redirect()->route('transaction.reservation.createIdentity');
    })->name('quick.createIdentity');

    // ==================== RÉSERVATIONS (ACCESSIBLE AUX RÉCEPTIONNISTES) ====================
    Route::prefix('transaction/reservation')->name('transaction.reservation.')->group(function () {
        Route::get('/createIdentity', [TransactionRoomReservationController::class, 'createIdentity'])->name('createIdentity');
        Route::get('/pickFromCustomer', [TransactionRoomReservationController::class, 'pickFromCustomer'])->name('pickFromCustomer');
        Route::post('/search-by-email', [TransactionRoomReservationController::class, 'searchByEmail'])->name('searchByEmail');
        Route::post('/storeCustomer', [TransactionRoomReservationController::class, 'storeCustomer'])->name('storeCustomer');
        Route::get('/{customer}/viewCountPerson', [TransactionRoomReservationController::class, 'viewCountPerson'])->name('viewCountPerson');
        Route::get('/{customer}/chooseRoom', [TransactionRoomReservationController::class, 'chooseRoom'])->name('chooseRoom');
        Route::get('/{customer}/{room}/{from}/{to}/confirmation', [TransactionRoomReservationController::class, 'confirmation'])->name('confirmation');
        Route::post('/{customer}/{room}/payDownPayment', [TransactionRoomReservationController::class, 'payDownPayment'])->name('payDownPayment');
        Route::get('/customer/{customer}/reservations', [TransactionRoomReservationController::class, 'showCustomerReservations'])->name('customerReservations');
        Route::get('/api/checkouts-today', [TransactionRoomReservationController::class, 'getRoomsBeingCheckedOutToday'])
            ->name('api.checkouts-today');
        Route::post('/api/check-room-availability', [TransactionRoomReservationController::class, 'checkRoomAvailabilityToday'])
            ->name('api.check-room-availability');
        Route::post('/create-waiting', [TransactionRoomReservationController::class, 'createWaitingReservation'])
            ->name('create-waiting')
            ->middleware('checkrole:Super,Admin,Receptionist');
        Route::get('/{customer}/with-checkouts', [TransactionRoomReservationController::class, 'showAvailableRoomsWithCheckouts'])
            ->name('with-checkouts');
    });

    // ==================== CLIENTS (ACCESSIBLE AUX RÉCEPTIONNISTES) ====================
    Route::resource('customer', CustomerController::class);

    // Suppression nécessite autorisation pour réceptionnistes
    Route::delete('/customer/{customer}', [CustomerController::class, 'destroy'])->name('customer.destroy')
        ->middleware('checkrole:Super,Admin');

    // ==================== TYPES DE CHAMBRES ====================
    Route::prefix('type')->name('type.')->group(function () {
        // Routes CRUD complètes pour admins
        Route::middleware('checkrole:Super,Admin')->group(function () {
            Route::get('/create', [TypeController::class, 'create'])->name('create');
            Route::post('/', [TypeController::class, 'store'])->name('store');
            Route::get('/{type}/edit', [TypeController::class, 'edit'])->name('edit');
            Route::put('/{type}', [TypeController::class, 'update'])->name('update');
            Route::delete('/{type}', [TypeController::class, 'destroy'])->name('destroy');
        });

        // Routes de lecture pour tous (admins et réceptionnistes)
        Route::get('/', [TypeController::class, 'index'])->name('index');

        // IMPORTANT: La route show DOIT être définie APRÈS les routes spécifiques
        Route::get('/{type}', [TypeController::class, 'show'])->name('show');
    });

    // ==================== CHAMBRES ====================
    Route::prefix('room')->name('room.')->group(function () {
        // Routes CRUD complètes pour admins - TOUTES AVANT LA ROUTE {room}
        Route::middleware('checkrole:Super,Admin')->group(function () {
            // La route create DOIT être la première
            Route::get('/create', [RoomController::class, 'create'])->name('create');
            Route::post('/', [RoomController::class, 'store'])->name('store');
            Route::get('/{room}/edit', [RoomController::class, 'edit'])->name('edit');
            Route::put('/{room}', [RoomController::class, 'update'])->name('update');
            Route::delete('/{room}', [RoomController::class, 'destroy'])->name('destroy');

            // === NOUVELLES ROUTES POUR MAINTENANCE ===
            Route::post('/{room}/maintenance-toggle', [RoomController::class, 'toggleMaintenance'])
                ->name('maintenance.toggle');
            Route::post('/{room}/mark-dirty', [RoomController::class, 'markDirty'])
                ->name('mark-dirty');
            Route::post('/{room}/mark-clean', [RoomController::class, 'markClean'])
                ->name('mark-clean');
            Route::get('/{room}/status-history', [RoomController::class, 'statusHistory'])
                ->name('status.history');
            Route::post('/sync-statuses', [RoomController::class, 'syncStatuses'])
                ->name('sync.statuses');
            // =========================================
        });

        // Routes de lecture pour tous (admins et réceptionnistes)
        Route::get('/', [RoomController::class, 'index'])->name('index');

        // IMPORTANT: La route show DOIT être définie EN DERNIER
        Route::get('/{room}', [RoomController::class, 'show'])->name('show');
    });
    // ==================== STATUTS DE CHAMBRES ====================
    // Seulement pour admins
    // except('show') : RoomStatusController n'a pas de methode show().
    Route::resource('roomstatus', RoomStatusController::class)->except(['show'])->middleware('checkrole:Super,Admin');

    // ==================== TRANSACTIONS (ACCESSIBLE AUX RÉCEPTIONNISTES) ====================
    Route::prefix('transaction')->name('transaction.')->group(function () {
        // Routes CRUD complètes SANS paramètres d'abord
        Route::get('/', [TransactionController::class, 'index'])->name('index');
        Route::get('/create', [TransactionController::class, 'create'])->name('create');
        Route::post('/', [TransactionController::class, 'store'])->name('store');

        // Routes avec segments supplémentaires AVANT la route générique {transaction}
        Route::get('/export/{type}', [TransactionController::class, 'export'])->name('export')
            ->middleware('checkrole:Super,Admin');

        // Groupe pour les routes avec paramètre {transaction} et segments supplémentaires
        Route::prefix('{transaction}')->group(function () {
            // === ROUTE LATE CHECKOUT ===
            Route::post('/late-checkout', [TransactionController::class, 'lateCheckout'])
                ->name('late-checkout')
                ->middleware('checkrole:Super,Admin,Receptionist');

            // Routes avec segments supplémentaires
            Route::get('/edit', [TransactionController::class, 'edit'])->name('edit')
                ->middleware('checkrole:Super,Admin,Receptionist');
            Route::get('/invoice', [TransactionController::class, 'invoice'])->name('invoice')
                ->middleware('checkrole:Super,Admin,Receptionist');
            Route::get('/history', [TransactionController::class, 'history'])->name('history')
                ->middleware('checkrole:Super,Admin,Receptionist');
            Route::get('/extend', [TransactionController::class, 'extend'])->name('extend')
                ->middleware('checkrole:Super,Admin,Receptionist');
            Route::post('/extend', [TransactionController::class, 'processExtend'])->name('extend.process')
                ->middleware('checkrole:Super,Admin,Receptionist');

            // Gestion des statuts
            Route::put('/update-status', [TransactionController::class, 'updateStatus'])->name('updateStatus')
                ->middleware('checkrole:Super,Admin,Receptionist');
            Route::post('/arrived', [TransactionController::class, 'markAsArrived'])->name('mark-arrived')
                ->middleware('checkrole:Super,Admin,Receptionist');
            Route::post('/departed', [TransactionController::class, 'markAsDeparted'])->name('mark-departed')
                ->middleware('checkrole:Super,Admin,Receptionist');

            // API/AJAX
            Route::get('/check-payment', [TransactionController::class, 'checkPaymentStatus'])->name('check-payment')
                ->middleware('checkrole:Super,Admin,Receptionist');
            Route::get('/can-complete', [TransactionController::class, 'checkIfCanComplete'])->name('can-complete')
                ->middleware('checkrole:Super,Admin,Receptionist');
            Route::get('/check-availability', [TransactionController::class, 'checkAvailability'])->name('checkAvailability')
                ->middleware('checkrole:Super,Admin,Receptionist');
            Route::get('/details', [TransactionController::class, 'showDetails'])->name('showDetails')
                ->middleware('checkrole:Super,Admin,Receptionist');

            // RESTful routes
            Route::put('/', [TransactionController::class, 'update'])->name('update')
                ->middleware('checkrole:Super,Admin,Receptionist');

            // Actions critiques nécessitant autorisation
            Route::middleware('checkrole:Super,Admin')->group(function () {
                Route::delete('/', [TransactionController::class, 'destroy'])->name('destroy');
                Route::delete('/cancel', [TransactionController::class, 'cancel'])->name('cancel');
            });

            // Restauration seulement pour admins
            Route::post('/restore', [TransactionController::class, 'restore'])->name('restore')
                ->middleware('checkrole:Super,Admin');

            // IMPORTANT: La route show DOIT ÊTRE ICI, DANS LE GROUPE
            Route::get('/', [TransactionController::class, 'show'])->name('show')
                ->middleware('checkrole:Super,Admin,Receptionist');
        });
    });
    // ==================== ÉQUIPEMENTS ====================
    // Seulement pour admins
    // except('show') : FacilityController n'a pas de methode show().
    Route::resource('facility', FacilityController::class)->except(['show'])->middleware('checkrole:Super,Admin');

    // ==================== PAIEMENTS (ACCESSIBLE AUX RÉCEPTIONNISTES) ====================
    Route::prefix('payments')->name('payments.')->group(function () {
        Route::get('/', [PaymentController::class, 'index'])->name('index');

        Route::get('/{payment}/details', [PaymentController::class, 'getDetails'])->name('details');

        // Routes avec paramètre {payment}
        Route::prefix('{payment}')->group(function () {
            Route::get('/invoice', [PaymentController::class, 'invoice'])->name('invoice');

            // Annulation nécessite autorisation
            Route::delete('/cancel', [PaymentController::class, 'cancel'])->name('cancel')
                ->middleware('checkrole:Super,Admin');

            // Retirees : PaymentController n'a ni restore() ni markAsExpired().
        });

        // Export seulement pour admins
        Route::get('/export', [PaymentController::class, 'export'])->name('export')
            ->middleware('checkrole:Super,Admin');
    });

    // ==================== PAIEMENTS POUR TRANSACTIONS ====================
    Route::prefix('transaction/{transaction}/payment')->name('transaction.payment.')->group(function () {
        Route::get('/create', [PaymentController::class, 'create'])->name('create');
        Route::post('/store', [PaymentController::class, 'store'])->name('store');
        Route::get('/check-status', [PaymentController::class, 'checkTransactionStatus'])->name('check-status');
        Route::get('/force-sync', [PaymentController::class, 'forceSync'])->name('force-sync');
    });

    // ==================== ALIAS PAIEMENTS ====================
    Route::get('/payment', [PaymentController::class, 'index'])->name('payment.index');
    Route::get('/payment/{payment}/invoice', [PaymentController::class, 'invoice'])->name('payment.invoice');

    // ==================== CHARTS ====================
    Route::get('/get-dialy-guest-chart-data', [ChartController::class, 'dailyGuestPerMonth']);
    Route::get('/get-dialy-guest/{year}/{month}/{day}', [ChartController::class, 'dailyGuest'])->name('chart.dailyGuest');

    // ==================== CAISSE (ACCESSIBLE AUX RÉCEPTIONNISTES) ====================
    Route::prefix('cashier')->name('cashier.')->group(function () {
        // Routes sans paramètres d'abord
        Route::get('/sessions', [CashierSessionController::class, 'index'])->name('sessions.index');
        Route::get('/sessions/create', [CashierSessionController::class, 'create'])->name('sessions.create');
        Route::post('/sessions', [CashierSessionController::class, 'store'])->name('sessions.store');
        Route::get('/live-stats', [CashierSessionController::class, 'liveStats'])->name('live-stats');

        // Routes avec paramètre {cashierSession}
        Route::prefix('sessions/{cashierSession}')->group(function () {
            Route::get('/', [CashierSessionController::class, 'show'])->name('sessions.show');
            // La cloture passe par destroy() ci-dessous, que l'interface
            // utilise reellement. La route /close pointait vers une methode
            // close() inexistante : un second chemin de cloture, casse, sur
            // des donnees financieres.

            // ✅ CORRIGÉ : Ajout du middleware checkrole pour les réceptionnistes
            Route::delete('/', [CashierSessionController::class, 'destroy'])->name('sessions.destroy')
                ->middleware('checkrole:Super,Admin,Receptionist');

            Route::get('/report', [CashierSessionController::class, 'report'])->name('sessions.report');
        });

        // Autres routes
        Route::get('/daily-report', [CashierSessionController::class, 'dailyReport'])->name('daily-report');
        Route::get('/dashboard', [CashierSessionController::class, 'dashboard'])->name('dashboard');
        // Retirees : getCurrentSession() et sessionSummary() n'existent pas.
    });
});

// ==================== ROUTES POUR TOUS LES UTILISATEURS AUTHENTIFIÉS ====================
Route::group(['middleware' => ['auth', 'checkrole:Super,Admin,Customer,Housekeeping,Receptionist']], function () {
    // ==================== DASHBOARD ====================
    Route::prefix('dashboard')->name('dashboard.')->group(function () {
        Route::get('/', [DashboardController::class, 'index'])->name('index');
        Route::get('/data', [DashboardController::class, 'getDashboardData'])->name('data');
        Route::get('/stats', [DashboardController::class, 'updateStats'])->name('stats');
        Route::get('/debug', [DashboardController::class, 'debug'])->name('debug');
    });

    // Voir plus bas : la page d'atterrissage depend du role.

    // ==================== ACTIVITY LOG ====================
    Route::prefix('activity')->name('activity.')->group(function () {
        Route::get('/', [ActivityController::class, 'index'])->name('index');
        Route::get('/all', [ActivityController::class, 'all'])->name('all');
        Route::get('/export/{format?}', [ActivityController::class, 'export'])->name('export');
        Route::post('/cleanup', [ActivityController::class, 'cleanup'])->name('cleanup');
        Route::get('/statistics', [ActivityController::class, 'statistics'])->name('statistics');

        // Routes avec paramètre {id}
        Route::prefix('{id}')->group(function () {
            Route::get('/', [ActivityController::class, 'show'])->name('show');
            Route::get('/details', [ActivityController::class, 'getDetails'])->name('details');
        });
    });

    // ==================== NOTIFICATIONS ====================
    Route::view('/notification', 'notification.index')->name('notification.index');
    Route::get('/mark-all-as-read', [NotificationsController::class, 'markAllAsRead'])->name('notification.markAllAsRead');
    Route::get('/notification-to/{id}', [NotificationsController::class, 'routeTo'])->name('notification.routeTo');

    // ==================== PROFIL ====================
    Route::prefix('profile')->name('profile.')->group(function () {
        // Routes sans paramètres d'abord
        Route::get('/', [ProfileController::class, 'index'])->name('index');
        // 'edit' n'existe pas dans le contrôleur : la page profil (index) contient déjà les formulaires d'édition.
        Route::get('/edit', [ProfileController::class, 'index'])->name('edit');
        Route::put('/update', [ProfileController::class, 'update'])->name('update');
        Route::post('/update-info', [ProfileController::class, 'updateInfo'])->name('update.info');
        Route::post('/update-password', [ProfileController::class, 'updatePassword'])->name('update.password');
        Route::post('/update-avatar', [ProfileController::class, 'updateAvatar'])->name('update.avatar');

        // Route show en dernier.
        // Le closure passait l'identifiant BRUT (une chaine) a
        // UserController::show(User $user) : TypeError, la page /profile/{id}
        // renvoyait une 500. Le model binding ne s'applique pas ici, on
        // resout donc le modele nous-memes.
        Route::get('/{user?}', function ($user = null) {
            if (! $user) {
                return redirect()->route('profile.index');
            }

            return app()->make(UserController::class)->show(\App\Models\User::findOrFail($user));
        })->name('profile.show');
    });

    // ==================== RAPPORTS ====================
    Route::get('/reports', [ReportController::class, 'index'])->name('reports.index');

    // ==================== RÉSERVATIONS CLIENTS ====================
    Route::get('/my-reservations', [TransactionController::class, 'myReservations'])->name('transaction.myReservations')
        ->middleware('checkrole:Customer');

    Route::get('/my-transaction/{transaction}', [TransactionController::class, 'show'])->name('transaction.show.customer')
        ->middleware('checkrole:Customer');

});

/*
| Le restaurant etait pose dans le groupe commun, ouvert aussi aux roles
| Customer et Housekeeping : un client de l'hotel, des lors qu'il avait
| un compte, atteignait /restaurant/sales et y lisait le chiffre
| d'affaires. Le bloc a donc son propre controle.
|
| La reservation de table du site vitrine, elle, reste publique : elle
| passe par restaurant/reservation, hors de ce groupe.
|
| Le role Restaurant entre ici, mais pas partout : le sous-groupe plus
| bas lui ferme les recettes, la carte et les annulations. Il a ete cree
| pour qu'un serveur n'ait plus a etre Receptionist, ce qui lui donnait
| les arrivees, les paiements de sejour et la caisse.
*/
Route::group(['middleware' => ['auth', 'checkrole:Super,Admin,Receptionist,Restaurant']], function () {
    // ==================== RESTAURANT ====================
    Route::prefix('restaurant')->name('restaurant.')->group(function () {
        // Hub du service
        Route::get('/', [RestaurantController::class, 'index'])->name('index');

        // Commandes
        Route::get('/orders', [RestaurantController::class, 'orders'])->name('orders');
        Route::post('/orders', [RestaurantController::class, 'storeOrder'])->name('orders.store');

        Route::prefix('orders/{id}')->group(function () {
            Route::get('/', [RestaurantController::class, 'showOrder'])->name('orders.show');
            Route::put('/', [RestaurantController::class, 'updateOrder'])->name('orders.update');
            // L'annulation reste un geste de gestion : réservée aux responsables
            Route::put('/cancel', [RestaurantController::class, 'cancelOrder'])->name('orders.cancel')
                ->middleware('checkrole:Super,Admin,Receptionist');
        });

        // Réservations de table
        Route::get('/reservations', [RestaurantController::class, 'reservations'])->name('reservations');
        Route::post('/reservations', [RestaurantController::class, 'storeReservation'])->name('reservations.store');
        Route::put('/reservations/{id}', [RestaurantController::class, 'updateReservation'])->name('reservations.update');

        // Carte (consultation)
        Route::get('/menus', [RestaurantController::class, 'menus'])->name('menus');

        // Facture d'une commande : le serveur la remet au client
        Route::get('/orders/{id}/invoice', [RestaurantController::class, 'invoice'])->name('orders.invoice');
        Route::put('/orders/{id}/guest-name', [RestaurantController::class, 'updateGuestName'])->name('orders.guest-name');

        // API AJAX
        Route::get('/api/customers', [RestaurantController::class, 'getCustomers'])->name('api.customers');
        Route::get('/api/menus', [RestaurantController::class, 'getMenus'])->name('api.menus');

        // Recettes et gestion de la carte : hors de portee du service
        Route::middleware('checkrole:Super,Admin,Receptionist')->group(function () {
            Route::get('/sales', [RestaurantController::class, 'sales'])->name('sales');

            Route::get('/menus/create', [RestaurantController::class, 'create'])->name('menus.create');
            Route::post('/menus', [RestaurantController::class, 'store'])->name('menus.store');
            Route::get('/menus/{id}/edit', [RestaurantController::class, 'edit'])->name('menus.edit');
            Route::put('/menus/{id}', [RestaurantController::class, 'update'])->name('menus.update');
            Route::patch('/menus/{id}/availability', [RestaurantController::class, 'toggleAvailability'])
                ->name('menus.availability');
            Route::delete('/menus/{id}', [RestaurantController::class, 'destroy'])->name('menus.destroy');

            // Catégories de la carte
            Route::get('/categories', [RestaurantCategoryController::class, 'index'])->name('categories');
            Route::post('/categories', [RestaurantCategoryController::class, 'store'])->name('categories.store');
            Route::put('/categories/{id}', [RestaurantCategoryController::class, 'update'])->name('categories.update');
            Route::delete('/categories/{id}', [RestaurantCategoryController::class, 'destroy'])->name('categories.destroy');

            // Anciennes URLs de création de menu
            Route::redirect('/create', '/restaurant/menus/create')->name('create');
        });
    });
});

/*
| Page d'atterrissage apres connexion.
|
| Elle etait dans un groupe checkrole qui ne nomme pas le role
| Restaurant : CheckRole repondait par un redirect()->back(), juste
| apres la connexion, c'est-a-dire vers la page de connexion. Un
| serveur n'aurait pas pu entrer. Elle ne demande donc plus qu'un
| compte, et oriente selon le role.
*/
Route::get('/home', function () {
    return auth()->user()->role === 'Restaurant'
        ? redirect()->route('restaurant.index')
        : redirect()->route('dashboard.index');
})->middleware('auth')->name('home');

// ==================== DISPONIBILITÉ DES CHAMBRES ====================
Route::group(['middleware' => ['auth', 'checkrole:Super,Admin,Customer,Housekeeping,Receptionist']], function () {
    Route::prefix('availability')->name('availability.')->group(function () {
        // Routes sans paramètres d'abord
        Route::get('/dashboard', [AvailabilityController::class, 'dashboard'])->name('dashboard');
        Route::get('/search', [AvailabilityController::class, 'search'])->name('search');
        Route::get('/calendar', [AvailabilityController::class, 'calendar'])->name('calendar');
        Route::get('/inventory', [AvailabilityController::class, 'inventory'])->name('inventory');

        // Routes avec paramètre {room}
        Route::prefix('room/{room}')->group(function () {
            Route::get('/', [AvailabilityController::class, 'roomDetail'])->name('room.detail');
            Route::get('/conflicts', [AvailabilityController::class, 'showConflicts'])->name('room.conflicts');
        });

        // Retiree : AvailabilityController::reserveWithoutConflict() n'existe pas.

        // API AJAX
        Route::get('/check-availability', [AvailabilityController::class, 'checkAvailability'])->name('check.availability');
        Route::get('/calendar-cell-details', [AvailabilityController::class, 'calendarCellDetails'])->name('calendar.cell.details');

        // Export seulement pour admins
        Route::post('/export', [AvailabilityController::class, 'export'])->name('export')
            ->middleware('checkrole:Super,Admin');
    });
});

// ==================== CHECK-IN AVANCÉ (RÉCEPTIONNISTES + ADMINS) ====================
Route::group(['middleware' => ['auth', 'checkrole:Super,Admin,Receptionist']], function () {
    Route::prefix('checkin')->name('checkin.')->group(function () {
        // Routes sans paramètres d'abord
        Route::get('/', [CheckInController::class, 'index'])->name('index');
        Route::get('/search', [CheckInController::class, 'search'])->name('search');
        Route::get('/direct', [CheckInController::class, 'directCheckIn'])->name('direct');
        Route::post('/process-direct-checkin', [CheckInController::class, 'processDirectCheckIn'])->name('process-direct-checkin');
        Route::get('/availability/check', [CheckInController::class, 'checkAvailability'])->name('availability');

        // Routes avec paramètre {transaction}
        Route::prefix('{transaction}')->group(function () {
            Route::get('/', [CheckInController::class, 'show'])->name('show');
            Route::post('/', [CheckInController::class, 'store'])->name('store');
            Route::post('/quick', [CheckInController::class, 'quickCheckIn'])->name('quick');
        });
    });

    // La vue dédiée 'checkin.dashboard' n'a jamais été créée : on redirige vers la page check-in.
    Route::redirect('/checkin-dashboard', '/checkin')->name('checkin.dashboard');

    // ==================== CAISSE RÉCEPTION ====================
    // ⚠️ CES ROUTES ONT ÉTÉ SUPPRIMÉES CAR ELLES ÉTAIENT EN DOUBLE
    // Elles sont déjà définies dans le groupe principal plus haut
});

// ==================== HOUSEKEEPING POUR RÉCEPTION ====================
Route::prefix('housekeeping')->name('housekeeping.')->middleware(['auth', 'checkrole:Super,Admin,Housekeeping,Receptionist'])->group(function () {
    // Dashboard et listes
    Route::get('/', [HousekeepingController::class, 'index'])->name('index');
    Route::get('/dashboard', [HousekeepingController::class, 'index'])->name('dashboard');
    Route::get('/to-clean', [HousekeepingController::class, 'toClean'])->name('to-clean');
    Route::get('/quick-list/{status}', [HousekeepingController::class, 'quickList'])->name('quick-list');

    // ✅ AJOUTE CETTE ROUTE ICI
    Route::post('/room/{room}/mark-cleaned', [HousekeepingController::class, 'markAsCleaned'])
        ->name('mark-cleaned')
        ->middleware('checkrole:Super,Admin,Housekeeping');

    // Rapports et statistiques
    // Appelee par les deux boutons de la page inspections. Son absence
    // faisait echouer route() dans Blade, donc toute la page en 500.
    Route::post('/bulk-complete-inspections', [HousekeepingController::class, 'bulkCompleteInspections'])
        ->name('bulk-complete-inspections');
    Route::post('/complete-detailed-inspection/{room}', [HousekeepingController::class, 'completeDetailedInspection'])
        ->name('complete-detailed-inspection');
    Route::get('/reports', [HousekeepingController::class, 'reports'])->name('reports');
    Route::get('/daily-report', [HousekeepingController::class, 'dailyReport'])->name('daily-report');
    // Retiree : HousekeepingController::stats() n'existe pas (monthly-stats, si).
    Route::get('/schedule', [HousekeepingController::class, 'schedule'])->name('schedule');
    Route::get('/monthly-stats', [HousekeepingController::class, 'monthlyStats'])->name('monthly-stats');

    // Maintenance et inspections
    Route::get('/maintenance', [HousekeepingController::class, 'maintenance'])->name('maintenance');
    Route::get('/inspections', [HousekeepingController::class, 'inspections'])->name('inspections');

    // Mobile
    Route::get('/mobile', [HousekeepingController::class, 'mobile'])->name('mobile');
    Route::get('/scan', [HousekeepingController::class, 'scan'])->name('scan');
    Route::post('/scan/process', [HousekeepingController::class, 'processScan'])->name('scan.process');

    // API pour scan mobile
    Route::post('/api/scan', [HousekeepingController::class, 'scanApi'])->name('api.scan.process');

    // Routes avec paramètre {room}
    Route::prefix('room/{room}')->group(function () {
        // Actions seulement pour housekeeping staff
        Route::middleware('checkrole:Super,Admin,Housekeeping')->group(function () {
            Route::post('/start-cleaning', [HousekeepingController::class, 'startCleaning'])->name('start-cleaning');
            Route::post('/finish-cleaning', [HousekeepingController::class, 'finishCleaning'])->name('finish-cleaning');
            Route::post('/mark-inspection', [HousekeepingController::class, 'markInspection'])->name('mark-inspection');
            Route::post('/mark-maintenance', [HousekeepingController::class, 'markMaintenance'])->name('mark-maintenance');
            Route::post('/complete-inspection', [HousekeepingController::class, 'completeInspection'])->name('complete-inspection');
            Route::get('/maintenance-form', [HousekeepingController::class, 'showMaintenanceForm'])->name('maintenance-form');
            Route::post('/end-maintenance', [HousekeepingController::class, 'endMaintenance'])->name('end-maintenance');
        });

        // Gestion avancée seulement pour admins
        Route::middleware('checkrole:Super,Admin')->group(function () {
            Route::post('/assign-cleaner', [HousekeepingController::class, 'assignCleaner'])->name('assign-cleaner');
            Route::post('/update-priority', [HousekeepingController::class, 'updatePriority'])->name('update-priority');
        });
    });

    // Export seulement pour admins
    Route::post('/export', [HousekeepingController::class, 'export'])->name('export')
        ->middleware('checkrole:Super,Admin');
});

// ==================== ROUTES HOUSEKEEPING SUPPLÉMENTAIRES ====================
Route::middleware(['auth', 'checkrole:Super,Admin,Housekeeping,Receptionist'])->group(function () {
    // API pour mobile
    Route::post('/housekeeping/api/scan', [HousekeepingController::class, 'scanApi'])
        ->name('housekeeping.api.scan');

    // Route alternative pour finish-cleaning
    Route::post('/housekeeping/room/{room}/finish', [HousekeepingController::class, 'finishCleaning'])
        ->name('housekeeping.finish');

    // Route de test retiree : un GET qui modifiait des donnees (marquage
    // en masse des chambres comme sales), accessible en permanence et hors
    // de tout garde-fou de debug.
});

// ==================== HOUSEKEEPING STAFF SEULEMENT ====================
Route::group(['middleware' => ['auth', 'checkrole:Super,Admin,Housekeeping']], function () {
    // Routes déjà définies ci-dessus
});

// ==================== ROUTE ADMIN ====================
Route::get('/admin', function () {
    return redirect()->route('dashboard.index');
})->name('admin');

// ==================== STATISTIQUES RÉCEPTIONNISTES ====================
Route::group(['middleware' => ['auth', 'checkrole:Super,Admin,Receptionist']], function () {
    Route::prefix('receptionist')->name('receptionist.')->group(function () {
        Route::get('/stats', [App\Http\Controllers\ReceptionistSessionController::class, 'getPersonalStats'])
            ->name('stats');
        Route::get('/history', [App\Http\Controllers\ReceptionistSessionController::class, 'getSessionHistory'])
            ->name('history');
        Route::get('/session/{id}', [App\Http\Controllers\ReceptionistSessionController::class, 'getSessionDetails'])
            ->name('session.details');
    });
});

// ==================== ROUTES DEBUG ====================
// Deux durcissements par rapport a « if (env('APP_DEBUG', false)) » :
//   - config() au lieu de env() : une fois config:cache passe, env() renvoie
//     null et le garde-fou devenait un hasard plutot qu'une regle ;
//   - exclusion explicite de la production, pour que laisser APP_DEBUG a true
//     par inadvertance sur le serveur n'ouvre pas ce bloc.
//
// La route /test-delete-customer/{id} a ete supprimee : un simple GET
// supprimait definitivement un client ET son compte utilisateur, sans
// confirmation. Un prechargement de navigateur ou un robot d'indexation
// suffisait a detruire des donnees.
if (config('app.debug') && ! app()->isProduction()) {
    Route::get('/test-route/{id}', function ($id) {
        return response()->json([
            'id' => $id,
            'route_exists' => Route::has('transaction.extend'),
            'url' => route('transaction.extend', $id),
            'all_routes' => collect(Route::getRoutes())->map(function ($route) {
                return [
                    'uri' => $route->uri(),
                    'name' => $route->getName(),
                    'methods' => $route->methods(),
                ];
            })->filter(function ($route) {
                return str_contains($route['uri'], 'transaction');
            })->values(),
        ]);
    })->name('test.route');

    Route::get('/test-email-check/{email}', function ($email) {
        $customer = \App\Models\Customer::where('email', $email)->first();
        if ($customer) {
            return response()->json([
                'exists' => true,
                'customer' => [
                    'name' => $customer->name,
                    'email' => $customer->email,
                    'phone' => $customer->phone,
                    'reservation_count' => $customer->transactions()->count(),
                ],
            ]);
        }

        return response()->json(['exists' => false]);
    });

    Route::get('/debug-routes', function () {
        $routes = collect(Route::getRoutes())->map(function ($route) {
            return [
                'method' => implode('|', $route->methods()),
                'uri' => $route->uri(),
                'name' => $route->getName(),
                'action' => $route->getActionName(),
            ];
        });

        return response()->json($routes);
    });

    Route::get('/test-status/{id}', function ($id) {
        $transaction = \App\Models\Transaction::find($id);
        if (! $transaction) {
            return 'Transaction not found';
        }

        return response()->json([
            'id' => $transaction->id,
            'status' => $transaction->status,
            'status_label' => $transaction->status_label,
            'status_color' => $transaction->status_color,
            'status_icon' => $transaction->status_icon,
            'check_in' => $transaction->check_in,
            'check_out' => $transaction->check_out,
            'is_reservation' => $transaction->isReservation(),
            'is_active' => $transaction->isActive(),
            'is_completed' => $transaction->isCompleted(),
            'is_cancelled' => $transaction->isCancelled(),
            'can_be_cancelled' => $transaction->canBeCancelled(),
            'is_fully_paid' => $transaction->isFullyPaid(),
            'total_price' => $transaction->getTotalPrice(),
            'total_paid' => $transaction->getTotalPayment(),
            'remaining' => $transaction->getRemainingPayment(),
        ]);
    });

    Route::get('/test-auto-status', function () {
        \Artisan::call('transactions:update-statuses');

        return response()->json([
            'output' => \Artisan::output(),
            'success' => true,
        ]);
    })->name('test.auto-status');

    Route::get('/test-payment-validation/{id}', function ($id) {
        $transaction = \App\Models\Transaction::find($id);
        if (! $transaction) {
            return response()->json(['error' => 'Transaction not found'], 404);
        }

        return response()->json([
            'transaction_id' => $transaction->id,
            'can_complete' => $transaction->isFullyPaid(),
            'total_price' => $transaction->getTotalPrice(),
            'total_paid' => $transaction->getTotalPayment(),
            'remaining' => $transaction->getRemainingPayment(),
            'payment_rate' => $transaction->getPaymentRate(),
            'test_scenarios' => [
                'should_block_completed' => ! $transaction->isFullyPaid() && $transaction->status === 'active',
                'should_allow_completed' => $transaction->isFullyPaid() && $transaction->status === 'active',
            ],
        ]);
    });

    Route::get('/test-availability/{roomId}', function ($roomId) {
        $room = \App\Models\Room::find($roomId);
        if (! $room) {
            return response()->json(['error' => 'Room not found'], 404);
        }

        $checkIn = now()->format('Y-m-d');
        $checkOut = now()->addDays(2)->format('Y-m-d');

        return response()->json([
            'room_id' => $room->id,
            'room_number' => $room->number,
            'check_in' => $checkIn,
            'check_out' => $checkOut,
            'is_available' => $room->isAvailableForPeriod($checkIn, $checkOut),
            'room_status' => $room->room_status_id,
            'is_occupied_today' => $room->isOccupiedOnDate(now()),
            'next_available_date' => $room->next_available_date,
            'available_periods' => $room->getAvailablePeriods(now(), now()->addDays(30), 1),
        ]);
    });

    Route::get('/test-checkin/{transactionId}', function ($transactionId) {
        $transaction = \App\Models\Transaction::find($transactionId);
        if (! $transaction) {
            return response()->json(['error' => 'Transaction not found'], 404);
        }

        return response()->json([
            'transaction_id' => $transaction->id,
            'customer' => $transaction->customer->name,
            'room' => $transaction->room->number,
            'check_in_date' => $transaction->check_in->format('Y-m-d'),
            'check_out_date' => $transaction->check_out->format('Y-m-d'),
            'status' => $transaction->status,
            'can_be_checked_in' => $transaction->canBeCheckedIn(),
            'can_be_checked_out' => $transaction->canBeCheckedOut(),
            'is_fully_paid' => $transaction->isFullyPaid(),
            'actual_check_in' => $transaction->actual_check_in,
            'actual_check_out' => $transaction->actual_check_out,
            'room_availability' => $transaction->room->isAvailableForPeriod(
                $transaction->check_in,
                $transaction->check_out,
                $transaction->id
            ),
        ]);
    });

    // Route /test-permissions retiree : elle rendait la vue
    // 'test-permissions', qui n'existe pas. Elle ne pouvait que planter.

    Route::get('/test-simple-conflicts/{room}', [AvailabilityController::class, 'showConflictsSimple'])
        ->name('test.simple.conflicts');

    Route::get('/test-receptionist-access', function () {
        $user = auth()->user();
        if (! $user) {
            return 'Non connecté';
        }

        $routes = [
            'transaction.index' => Route::has('transaction.index'),
            'transaction.create' => Route::has('transaction.create'),
            'restaurant.index' => Route::has('restaurant.index'),
            'housekeeping.index' => Route::has('housekeeping.index'),
            'customer.index' => Route::has('customer.index'),
            'availability.dashboard' => Route::has('availability.dashboard'),
        ];

        return response()->json([
            'user_role' => $user->role,
            'routes' => $routes,
            'can_access_transaction' => in_array($user->role, ['Super', 'Admin', 'Receptionist']),
            'can_access_restaurant' => in_array($user->role, ['Super', 'Admin', 'Receptionist', 'Customer', 'Housekeeping']),
            'can_access_housekeeping_view' => in_array($user->role, ['Super', 'Admin', 'Receptionist', 'Housekeeping']),
        ]);
    })->middleware('auth');
}

// ==================== ROUTE D'URGENCE ====================
Route::get('/force-logout-all', function () {
    \Illuminate\Support\Facades\Auth::logout();
    session()->flush();
    session()->invalidate();
    session()->regenerateToken();
    \Illuminate\Support\Facades\Cookie::queue(\Illuminate\Support\Facades\Cookie::forget('laravel_session'));
    \Illuminate\Support\Facades\Cookie::queue(\Illuminate\Support\Facades\Cookie::forget('XSRF-TOKEN'));

    return redirect('/login')->with('success', 'Déconnexion forcée réussie.');
});

// ==================== API POUR RECHERCHE DE CLIENTS ====================
Route::middleware(['auth', 'checkrole:Super,Admin,Receptionist'])->group(function () {
    Route::get('/api/customers', [CustomerController::class, 'apiSearch'])->name('api.customers.search');

});

// ==================== ROUTE FALLBACK ====================
Route::fallback(function () {
    if (auth()->check()) {
        return redirect()->route('dashboard.index')->with('error', 'Page non trouvée.');
    }

    return redirect()->route('login.index')->with('error', 'Page non trouvée. Veuillez vous connecter.');
});
