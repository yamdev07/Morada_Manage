<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreImageRequest extends FormRequest
{
    public function authorize()
    {
        return true;
    }

    public function rules()
    {
        return [
            // Les photos du lodge arrivent de WhatsApp : .jpeg le plus souvent.
            // « jpeg » et « webp » etaient absents de la liste ; un .jpeg passait
            // par chance, parce que Laravel devine « jpg » depuis le type MIME.
            // Autant l'ecrire.
            'image' => 'required|file|mimes:png,jpg,jpeg,webp|max:2048',
        ];
    }

    public function messages()
    {
        // Le serveur refuse tout fichier de plus de 2 Mo (upload_max_filesize)
        // et le jette AVANT que Laravel ne le voie : la regle « max » ne se
        // declenche donc jamais dans ce cas, c'est « required » qui echoue.
        // Sans ce message, l'utilisateur lit « le champ image est obligatoire »
        // alors qu'il vient de choisir une photo, et il recommence en boucle.
        $limite = $this->limiteEnMo();

        return [
            'image.required' => "Aucune photo reçue. Si vous en avez bien choisi une, "
                ."c'est qu'elle dépasse {$limite} Mo : le serveur l'a refusée avant l'envoi. "
                .'Réduisez son poids, puis réessayez.',
            'image.file' => "La photo n'est pas arrivée entière. Elle est probablement trop lourde "
                ."(maximum {$limite} Mo).",
            'image.max' => "Cette photo est trop lourde. Maximum {$limite} Mo.",
            'image.mimes' => 'Format non accepté. Utilisez une photo JPG, JPEG, PNG ou WEBP.',
        ];
    }

    /** Plafond reel du serveur, en Mo, arrondi vers le bas. */
    private function limiteEnMo(): string
    {
        $enOctets = static function (string $valeur): int {
            $nombre = (int) $valeur;

            return match (strtolower(substr(trim($valeur), -1))) {
                'g' => $nombre * 1024 * 1024 * 1024,
                'm' => $nombre * 1024 * 1024,
                'k' => $nombre * 1024,
                default => $nombre,
            };
        };

        $plafond = min(
            $enOctets((string) ini_get('upload_max_filesize')) ?: PHP_INT_MAX,
            $enOctets((string) ini_get('post_max_size')) ?: PHP_INT_MAX,
            2048 * 1024, // la regle de validation ci-dessus
        );

        return rtrim(rtrim(number_format($plafond / 1048576, 1, ',', ' '), '0'), ',');
    }
}
