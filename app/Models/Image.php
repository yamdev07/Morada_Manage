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
     * Chemin du fichier relatif a /public, ou null si la photo est hebergee
     * ailleurs (adresse complete) et qu'on ne peut donc rien verifier.
     */
    public function cheminRelatif(?Room $room = null): ?string
    {
        $url = ltrim((string) $this->url, '/');

        if ($url === '') {
            return null;
        }

        if (str_starts_with($url, 'http://') || str_starts_with($url, 'https://')) {
            return null;
        }

        if (str_starts_with($url, 'img/') || str_starts_with($url, 'storage/')) {
            return $url;
        }

        $numero = ($room ?? $this->room)?->number;
        if ($numero === null || $numero === '') {
            return $url;
        }

        return 'img/room/'.$numero.'/'.$url;
    }

    /**
     * Le fichier est-il reellement present sur le serveur ?
     *
     * Une ligne en base ne prouve rien : trente photos ont ete enregistrees
     * le 17 decembre 2026 alors qu'aucun fichier n'a survecu. La fiche de la
     * chambre annoncait « 3 photos » et n'affichait que des images cassees.
     * Les vues doivent pouvoir le dire au lieu de le laisser deviner.
     */
    public function existeSurDisque(?Room $room = null): bool
    {
        $chemin = $this->cheminRelatif($room);

        // Photo hebergee ailleurs : on la suppose valable, faute de pouvoir
        // la verifier sans requete reseau a chaque affichage.
        if ($chemin === null) {
            return ltrim((string) $this->url, '/') !== '';
        }

        return is_file(public_path($chemin));
    }

    /**
     * Alias historique, conserve pour les vues qui l'utilisent encore.
     */
    public function getImageUrl()
    {
        return $this->getRoomImage();
    }
}
