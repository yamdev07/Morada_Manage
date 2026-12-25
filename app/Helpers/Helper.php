<?php

namespace App\Helpers;

use Carbon\Carbon;
use Illuminate\Support\Str;

class Helper
{
    /**
     * Taux de conversion EUR vers CFA (1€ = 655,957 FCFA)
     */
    const CFA_EXCHANGE_RATE = 655.957;

    /**
     * Resout la premiere photo existante parmi plusieurs candidats.
     *
     * Permet aux vues de savoir si une section illustree a de quoi s'afficher,
     * et de basculer sur une variante sans photo le cas echeant.
     *
     * @param  string|array  $candidates  chemins relatifs a /public ou URL absolues
     * @return string|null   URL utilisable, ou null si aucune photo disponible
     */
    public static function photo($candidates)
    {
        foreach ((array) $candidates as $candidate) {
            if (! $candidate) {
                continue;
            }

            $resolue = self::photoSiPresente((string) $candidate);
            if ($resolue !== null) {
                return $resolue;
            }
        }

        return null;
    }

    /**
     * Valide un candidat, ou null s'il ne donnerait rien a l'ecran.
     *
     * Une URL absolue vers un autre domaine est acceptee telle quelle : on
     * ne peut pas verifier un fichier distant. Une URL absolue vers notre
     * propre site, elle, est verifiee sur le disque. Sans ce controle, une
     * photo effacee ou jamais arrivee sur le serveur produit une image
     * cassee dans le navigateur, alors que le candidat suivant aurait pu
     * prendre le relais.
     */
    private static function photoSiPresente(string $candidat): ?string
    {
        if (Str::startsWith($candidat, ['http://', 'https://', '//'])) {
            $chemin = self::cheminLocalDeLUrl($candidat);
            if ($chemin === null) {
                return $candidat;
            }

            return is_file(public_path($chemin)) ? $candidat : null;
        }

        $relative = ltrim($candidat, '/');

        return is_file(public_path($relative)) ? asset($relative) : null;
    }

    /**
     * Chemin relatif a /public si l'URL designe ce site, sinon null.
     */
    private static function cheminLocalDeLUrl(string $url): ?string
    {
        $hote = parse_url($url, PHP_URL_HOST);
        if (! $hote) {
            return null;
        }

        $notres = [];
        $configure = parse_url((string) config('app.url'), PHP_URL_HOST);
        if ($configure) {
            $notres[] = strtolower($configure);
        }
        if (app()->bound('request')) {
            $courant = request()->getHost();
            if ($courant) {
                $notres[] = strtolower($courant);
            }
        }

        if (! in_array(strtolower($hote), $notres, true)) {
            return null;
        }

        return ltrim(rawurldecode((string) parse_url($url, PHP_URL_PATH)), '/');
    }

    /**
     * Image de repli des chambres, avec empreinte de version.
     *
     * L'empreinte change des que le fichier est remplace : les navigateurs
     * qui gardaient l'ancienne plaque en cache rechargent automatiquement.
     */
    public static function defaultRoomImage()
    {
        $chemin = 'img/default/default-room.png';
        $version = @filemtime(public_path($chemin)) ?: 1;

        return asset($chemin).'?v='.$version;
    }

    /**
     * Formater un montant en Francs CFA
     */
    public static function formatCFA($amount, $decimals = 0, $showSymbol = true)
    {
        if (! is_numeric($amount)) {
            return $showSymbol ? '0 FCFA' : '0';
        }

        // Arrondir et formater avec séparateur de milliers
        $formatted = number_format(round($amount), $decimals, ',', ' ');

        return $showSymbol ? $formatted.' FCFA' : $formatted;
    }

    /**
     * Convertir EUR en CFA (utilitaire d'import de données ; sortie en FCFA)
     */
    public static function convertEuroToCFA($euros, $showSymbol = true)
    {
        if (! is_numeric($euros)) {
            return $showSymbol ? '0 FCFA' : '0';
        }

        $cfa = $euros * self::CFA_EXCHANGE_RATE;

        return self::formatCFA($cfa, 0, $showSymbol);
    }

    /**
     * Obtenir le mois actuel
     */
    public static function thisMonth()
    {
        return Carbon::parse(Carbon::now())->format('m');
    }

    /**
     * Obtenir l'année actuelle
     */
    public static function thisYear()
    {
        return Carbon::parse(Carbon::now())->format('Y');
    }

    /**
     * Formater une date avec le jour de la semaine
     */
    public static function dateDayFormat($date)
    {
        if (empty($date)) {
            return 'N/A';
        }

        try {
            return Carbon::parse($date)->isoFormat('dddd, D MMM YYYY');
        } catch (\Exception $e) {
            return 'Date invalide';
        }
    }

    /**
     * Formater une date simple
     */
    public static function dateFormat($date)
    {
        if (empty($date)) {
            return 'N/A';
        }

        try {
            return Carbon::parse($date)->isoFormat('D MMM YYYY');
        } catch (\Exception $e) {
            return 'Date invalide';
        }
    }

    /**
     * Formater une date avec l'heure
     */
    public static function dateFormatTime($date)
    {
        if (empty($date)) {
            return 'N/A';
        }

        try {
            return Carbon::parse($date)->isoFormat('D MMM YYYY H:mm:ss');
        } catch (\Exception $e) {
            return 'Date invalide';
        }
    }

    /**
     * Formater une date avec l'heure (sans année)
     */
    public static function dateFormatTimeNoYear($date)
    {
        if (empty($date)) {
            return 'N/A';
        }

        try {
            return Carbon::parse($date)->isoFormat('D MMM, hh:mm a');
        } catch (\Exception $e) {
            return 'Date invalide';
        }
    }

    /**
     * Calculer la différence de jours entre deux dates
     */
    /**
     * Calculer la différence de jours entre deux dates
     */
    public static function getDateDifference($check_in, $check_out)
    {
        if (empty($check_in) || empty($check_out)) {
            return 0;
        }

        try {
            $check_in = Carbon::parse($check_in);
            $check_out = Carbon::parse($check_out);

            // CORRECTION ICI : check_in -> check_out (pas check_out -> check_in)
            return $check_in->diffInDays($check_out);

        } catch (\Exception $e) {
            // Log l'erreur pour debug
            \Log::error('Erreur dans getDateDifference:', [
                'check_in' => $check_in,
                'check_out' => $check_out,
                'error' => $e->getMessage(),
            ]);

            return 0;
        }
    }

    /**
     * Obtenir le pluriel d'un mot
     */
    public static function plural($value, $count)
    {
        return Str::plural($value, $count);
    }

    /**
     * Obtenir une couleur selon le nombre de jours
     */
    public static function getColorByDay($day)
    {
        if (! is_numeric($day)) {
            return 'bg-secondary';
        }

        if ($day == 1) {
            return 'bg-danger';
        } elseif ($day > 1 && $day < 4) {
            return 'bg-warning';
        } else {
            return 'bg-success';
        }
    }

    /**
     * Calculer le total d'un paiement
     */
    public static function getTotalPayment($day, $price)
    {
        if (! is_numeric($day) || ! is_numeric($price)) {
            return 0;
        }

        return $day * $price;
    }

    /**
     * Formater une durée en jours avec pluriel
     */
    public static function formatDays($days)
    {
        if (! is_numeric($days)) {
            return '0 jours';
        }

        $days = intval($days);

        if ($days === 0) {
            return 'Moins d\'un jour';
        } elseif ($days === 1) {
            return '1 jour';
        } else {
            return $days.' jours';
        }
    }

    /**
     * Formater un montant en devise.
     * L'hôtel opère exclusivement en Francs CFA (FCFA), donc tout montant
     * est formaté en FCFA quelle que soit la devise demandée.
     */
    public static function formatCurrency($amount, $currency = null)
    {
        return self::formatCFA($amount);
    }

    /**
     * Générer un code de réservation unique
     */
    public static function generateReservationCode($prefix = 'RES')
    {
        return $prefix.'-'.strtoupper(Str::random(6)).'-'.Carbon::now()->format('Ymd');
    }

    /**
     * Calculer la TVA (20% pour la France)
     */
    public static function calculateVAT($amount, $rate = 20)
    {
        if (! is_numeric($amount)) {
            return 0;
        }

        return ($amount * $rate) / 100;
    }

    /**
     * Formater un numéro de téléphone français
     */
    public static function formatPhoneNumber($phone)
    {
        if (empty($phone)) {
            return '';
        }

        // Nettoyer le numéro
        $phone = preg_replace('/[^0-9]/', '', $phone);

        // Formater selon la longueur
        if (strlen($phone) === 10) {
            return preg_replace('/(\d{2})(\d{2})(\d{2})(\d{2})(\d{2})/', '+33 $1 $2 $3 $4 $5', $phone);
        }

        return $phone;
    }

    /**
     * Message d'erreur destine a l'utilisateur.
     *
     * Le detail technique d'une exception (requete SQL, noms de tables et de
     * colonnes, chemins sur le serveur) ne doit jamais arriver dans le
     * navigateur : c'est une carte du systeme offerte a un attaquant. On
     * journalise tout, et on ne renvoie qu'une phrase neutre accompagnee d'une
     * reference courte, que le support retrouve dans laravel.log.
     */
    public static function erreurSure(\Throwable $e, string $message): string
    {
        $reference = strtoupper(substr(md5($e->getFile().$e->getLine().microtime()), 0, 6));

        \Illuminate\Support\Facades\Log::error('['.$reference.'] '.$message, [
            'exception' => get_class($e),
            'message' => $e->getMessage(),
            'fichier' => $e->getFile().':'.$e->getLine(),
        ]);

        if (config('app.debug') && ! app()->isProduction()) {
            return $message.' ['.$reference.'] '.$e->getMessage();
        }

        return $message.' (reference '.$reference.')';
    }
}
