<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Image extends Model
{
    use HasFactory;

    protected $fillable = [
        'room_id',
        'url',
    ];

    public function room()
    {
        return $this->belongsTo(Room::class);
    }

    /**
     * URL publique de la photo.
     *
     * ImageController range le fichier dans public/img/room/{numero}/ et
     * n'enregistre en base que son nom. L'URL doit donc etre rebatie avec
     * le numero de la chambre : sans lui, elle designe un fichier qui
     * n'existe nulle part et le navigateur affiche une image cassee.
     *
     * @param  Room|null  $room  la chambre, quand l'appelant l'a deja sous
     *                           la main, pour eviter une requete de plus
     */
    public function getRoomImage(?Room $room = null)
    {
        $url = ltrim((string) $this->url, '/');

        if ($url === '') {
            return \App\Helpers\Helper::defaultRoomImage();
        }

        // Adresse complete enregistree telle quelle
        if (str_starts_with($url, 'http://') || str_starts_with($url, 'https://')) {
            return $url;
        }

        // Chemin deja relatif a /public : on le respecte
        if (str_starts_with($url, 'img/') || str_starts_with($url, 'storage/')) {
            return asset($url);
        }

        // Cas courant : seul le nom du fichier est en base
        $numero = ($room ?? $this->room)?->number;
        if ($numero !== null && $numero !== '') {
            return asset('img/room/'.rawurlencode((string) $numero).'/'.rawurlencode($url));
        }

        return asset($url);
    }

    /**
     * Alias historique, conserve pour les vues qui l'utilisent encore.
     */
    public function getImageUrl()
    {
        return $this->getRoomImage();
    }
}
