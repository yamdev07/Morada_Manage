<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\TestCase;

/**
 * Une vue qui appelle route('nom-qui-n-existe-pas') ne previent de rien
 * tant que personne n'ouvre la page : Laravel leve alors une exception
 * et la page entiere tombe en 500. C'est arrive deux fois en production
 * — room.mark-clean sur la liste des chambres, housekeeping.clean-room
 * sur le menage — et onze autres attendaient leur tour.
 *
 * Ce test les trouve tous d'un coup, sans avoir a ouvrir chaque page.
 */
class RoutesDesVuesTest extends TestCase
{
    public function test_aucune_vue_n_appelle_une_route_inexistante()
    {
        $definies = [];
        foreach (Route::getRoutes() as $route) {
            if ($nom = $route->getName()) {
                $definies[$nom] = true;
            }
        }

        $fautives = [];

        foreach ($this->vues() as $chemin) {
            $lignes = explode("\n", (string) file_get_contents($chemin));

            foreach ($lignes as $index => $ligne) {
                if (! preg_match_all("/route\(\s*'([a-zA-Z0-9_.\-]+)'/", $ligne, $trouves)) {
                    continue;
                }

                foreach ($trouves[1] as $nom) {
                    if (isset($definies[$nom])) {
                        continue;
                    }

                    // Un appel entoure de Route::has('<nom>') est deliberement
                    // facultatif : la vue sait que la route peut manquer.
                    if ($this->protegePar($lignes, $index, $nom)) {
                        continue;
                    }

                    $relatif = str_replace(base_path().DIRECTORY_SEPARATOR, '', $chemin);
                    $fautives[] = str_replace('\\', '/', $relatif).':'.($index + 1)." -> route('$nom')";
                }
            }
        }

        $this->assertSame([], $fautives, "Ces vues tomberont en 500 des qu'elles s'afficheront :\n  ".implode("\n  ", $fautives)."\n");
    }

    /** @return list<string> */
    private function vues(): array
    {
        $chemins = [];
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(resource_path('views')));

        foreach ($it as $fichier) {
            if (str_ends_with($fichier->getFilename(), '.blade.php')) {
                $chemins[] = $fichier->getPathname();
            }
        }

        return $chemins;
    }

    private function protegePar(array $lignes, int $index, string $nom): bool
    {
        for ($i = max(0, $index - 6); $i <= $index; $i++) {
            if (str_contains($lignes[$i], "Route::has('$nom')")) {
                return true;
            }
        }

        return false;
    }
}
