<?php

namespace App\Repositories\Implementation;

use App\Models\Customer;
use App\Models\User;
use App\Repositories\Interface\CustomerRepositoryInterface;
use Illuminate\Support\Str;

class CustomerRepository implements CustomerRepositoryInterface
{
    public function get($request)
    {
        return Customer::with('user')->orderBy('id', 'DESC')
            ->when($request->search, function ($query) use ($request) {
                // Groupe ferme : sinon un filtre ajoute a cette requete
                // serait neutralise par les OR qui suivent.
                $query->where(function ($requete) use ($request) {
                    $terme = '%'.$request->search.'%';
                    $requete->where('name', 'Like', $terme)
                        ->orWhere('id', 'Like', $terme)
                        ->orWhere('phone', 'Like', $terme)
                        ->orWhere('email', 'Like', $terme)
                        ->orWhereHas('user', function ($compte) use ($terme) {
                            $compte->where('email', 'Like', $terme)
                                ->where('role', 'Customer');
                        });
                });
            })
            ->paginate(8)
            ->appends($request->all());
    }

    public function count($request)
    {
        return Customer::with('user')->orderBy('id', 'DESC')
            ->when($request->q, function ($query) use ($request) {
                $query->where('name', 'Like', '%'.$request->q.'%')
                    ->orWhere('id', 'Like', '%'.$request->q.'%');
            })
            ->count();
    }

    /**
     * Enregistre un client.
     *
     * Le compte n'est cree que si une adresse e-mail est fournie :
     * users.email est obligatoire et unique, donc exiger un compte
     * revenait a exiger une adresse, ce qu'un client de passage refuse
     * parfois. L'adresse et le telephone sont desormais copies sur la
     * fiche elle-meme, faute de quoi la recherche par e-mail ne trouvait
     * rien : elle interroge customers, pas users.
     */
    public static function store($request)
    {
        $user = null;

        if (filled($request->email)) {
            $user = User::create([
                'name' => $request->name,
                'email' => $request->email,
                'password' => bcrypt($request->birthdate),
                'role' => 'Customer',
                'random_key' => Str::random(60),
            ]);

            if ($request->hasFile('avatar')) {
                $path = public_path('img/user/'.$user->name.'-'.$user->id);
                $file = $request->file('avatar');

                (new ImageRepository)->uploadImage($path, $file);

                $user->avatar = $file->getClientOriginalName();
                $user->save();
            }
        }

        return Customer::create([
            'name' => $request->name,
            'email' => $request->email,
            'phone' => $request->phone,
            'address' => $request->address,
            'job' => $request->job,
            'birthdate' => $request->birthdate,
            'gender' => $request->gender,
            'user_id' => $user?->id,
        ]);
    }
}
