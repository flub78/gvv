<?php
/**
 *    GVV Gestion vol à voile
 *    Copyright (C) 2011  Philippe Boissel & Frédéric Peignot
 *
 *    This program is free software: you can redistribute it and/or modify
 *    it under the terms of the GNU General Public License as published by
 *    the Free Software Foundation, either version 3 of the License, or
 *    (at your option) any later version.
 *
 *    This program is distributed in the hope that it will be useful,
 *    but WITHOUT ANY WARRANTY; without even the implied warranty of
 *    MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 *    GNU General Public License for more details.
 *
 *    You should have received a copy of the GNU General Public License
 *    along with this program.  If not, see <http://www.gnu.org/licenses/>.
 *
 * Résolveur de club (conception multi-clubs §4) : détermine, avant
 * CodeIgniter, le club servi par une requête ou une commande, et installe
 * son contexte.
 *
 *  - Instance (sans paths.php, ou paths.php avec un club) : un seul club,
 *    comportement historique.
 *  - Hébergement commun (paths.php sans club) :
 *      web : l'adresse de la requête est cherchée dans l'index des adresses,
 *            jamais recopiée ; adresse secondaire redirigée vers l'adresse
 *            principale ; adresse de la console : contexte plateforme ;
 *            autre adresse inconnue refusée ; club désactivé indisponible ;
 *      ligne de commande : club donné par GVV_TENANT, validé contre les
 *            déclarations de la plateforme ; « php index.php plateforme … »,
 *            sans GVV_TENANT : contexte plateforme.
 *
 * Chargeable avant CodeIgniter.
 */
require_once __DIR__ . '/Gvv_storage.php';
require_once __DIR__ . '/Contexte_club.php';
require_once __DIR__ . '/Plateforme_clubs.php';

class Resolveur_club {

    const OK = 'ok';
    const REDIRECTION = 'redirection';
    const INCONNU = 'inconnu';
    const DESACTIVE = 'desactive';
    const REFUS = 'refus';
    const ERREUR = 'erreur';

    /**
     * Point d'entrée (index.php) : installe le contexte, ou répond et arrête.
     */
    public static function demarrer() {
        if (PHP_SAPI === 'cli' || defined('STDIN')) {
            $r = self::resoudre_commande(getenv('GVV_TENANT'), false,
                isset($_SERVER['argv'][1]) ? $_SERVER['argv'][1] : null);
            if ($r['statut'] !== self::OK) {
                fwrite(STDERR, 'GVV : ' . $r['message'] . "\n");
                exit(1);
            }
        } else {
            $r = self::resoudre_requete(
                isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : '',
                isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : '/'
            );
            if ($r['statut'] !== self::OK) {
                self::repondre($r);
                exit;
            }
        }
        Contexte_club::installer($r['contexte']);
    }

    /**
     * Résout une requête web.
     *
     * @param string $hote valeur de l'en-tête Host
     * @param string $uri  chemin demandé (REQUEST_URI)
     * @param array|null|false $paths contenu de paths.php ; false : le lire
     * @return array statut, et selon le statut contexte, url (redirection) ou message
     */
    public static function resoudre_requete($hote, $uri, $paths = false) {
        if ($paths === false) {
            try {
                $paths = Gvv_storage::lire_paths();
            } catch (Exception $e) {
                return self::erreur('paths.php invalide : ' . $e->getMessage());
            }
        }
        if ($paths === null || isset($paths['club'])) {
            return self::ok(Contexte_club::pour_instance($paths));
        }

        $data_root = $paths['data_root'];
        $adresse = Plateforme_clubs::normaliser_hote($hote);
        if ($adresse === null) {
            return array('statut' => self::INCONNU, 'message' => 'adresse invalide');
        }
        try {
            $index = Plateforme_clubs::lire_index($data_root);
        } catch (RuntimeException $e) {
            return self::erreur($e->getMessage());
        }
        if (!isset($index[$adresse]) || !is_string($index[$adresse])) {
            return self::console($data_root, $adresse);
        }
        $club = $index[$adresse];
        try {
            $declaration = Plateforme_clubs::lire_declaration($data_root, $club);
        } catch (RuntimeException $e) {
            return self::erreur($e->getMessage());
        }
        if (!in_array($adresse, $declaration['adresses'], true)) {
            // Index en retard sur les déclarations : jamais de repli sur un autre club
            return self::erreur("index des adresses périmé : $adresse n'est plus une adresse du club $club");
        }
        if ($declaration['statut'] !== 'actif') {
            return array('statut' => self::DESACTIVE, 'message' => 'club désactivé');
        }
        if ($adresse !== $declaration['adresses'][0]) {
            $chemin = (is_string($uri) && $uri !== '' && $uri[0] === '/') ? $uri : '/';
            return array(
                'statut' => self::REDIRECTION,
                'url' => rtrim($declaration['adresse_principale'], '/') . $chemin,
            );
        }
        return self::ok(Contexte_club::pour_club($data_root, $club, $declaration));
    }

    /**
     * Adresse absente de l'index : celle de la console, ou inconnue.
     * plateforme.php n'est lu que dans ce cas, jamais pour un club.
     */
    private static function console($data_root, $adresse) {
        try {
            $plateforme = Plateforme_clubs::lire_plateforme($data_root);
        } catch (RuntimeException $e) {
            return self::erreur($e->getMessage());
        }
        if ($plateforme === null || Plateforme_clubs::hote_de_l_adresse($plateforme['adresse_console']) !== $adresse) {
            return array('statut' => self::INCONNU, 'message' => 'adresse inconnue');
        }
        return self::ok(Contexte_club::pour_plateforme($data_root, $plateforme));
    }

    /**
     * Résout une commande.
     *
     * @param string|false $tenant valeur de GVV_TENANT (false ou '' si absente)
     * @param array|null|false $paths contenu de paths.php ; false : le lire
     * @param string|null $commande premier argument de index.php (contrôleur)
     * @return array statut, et contexte ou message
     */
    public static function resoudre_commande($tenant, $paths = false, $commande = null) {
        $tenant = ($tenant === false || $tenant === null) ? '' : (string) $tenant;
        if ($paths === false) {
            try {
                $paths = Gvv_storage::lire_paths();
            } catch (Exception $e) {
                return self::erreur('paths.php invalide : ' . $e->getMessage());
            }
        }
        // Premier segment de la commande : « plateforme », « plateforme/index »…
        $segments = explode('/', strtolower(trim((string) $commande, '/')));
        $plateforme = $segments[0] === Contexte_club::PLATEFORME;
        if ($paths === null || isset($paths['club'])) {
            if ($plateforme) {
                return array('statut' => self::REFUS, 'message' =>
                    'les commandes de la plateforme n\'existent que sur une installation commune à plusieurs clubs');
            }
            $club = $paths === null ? '' : $paths['club'];
            if ($tenant !== '' && $tenant !== $club) {
                return array('statut' => self::REFUS, 'message' => $club === ''
                    ? 'GVV_TENANT est défini, mais cette installation ne sert qu\'un club : retirez GVV_TENANT'
                    : "GVV_TENANT désigne $tenant, mais cette installation sert le club $club");
            }
            return self::ok(Contexte_club::pour_instance($paths));
        }

        $data_root = $paths['data_root'];
        if ($plateforme) {
            if ($tenant !== '') {
                return array('statut' => self::REFUS, 'message' =>
                    'les commandes de la plateforme ne s\'exécutent dans aucun club : retirez GVV_TENANT');
            }
            try {
                $reglages = Plateforme_clubs::lire_plateforme($data_root);
            } catch (RuntimeException $e) {
                return self::erreur($e->getMessage());
            }
            if ($reglages === null) {
                return array('statut' => self::REFUS, 'message' => 'plateforme non configurée : créez '
                    . Plateforme_clubs::fichier_plateforme($data_root) . ' d\'après application/config/plateforme.example.php');
            }
            return self::ok(Contexte_club::pour_plateforme($data_root, $reglages));
        }
        if ($tenant === '') {
            return array('statut' => self::REFUS, 'message' =>
                'installation commune à plusieurs clubs : désignez le club par GVV_TENANT=<club>');
        }
        if (!Plateforme_clubs::club_declare($data_root, $tenant)) {
            return array('statut' => self::REFUS, 'message' => "GVV_TENANT : club $tenant inconnu");
        }
        try {
            $declaration = Plateforme_clubs::lire_declaration($data_root, $tenant);
        } catch (RuntimeException $e) {
            return self::erreur($e->getMessage());
        }
        // Un club désactivé reste accessible en ligne de commande, à l'opérateur.
        return self::ok(Contexte_club::pour_club($data_root, $tenant, $declaration));
    }

    /**
     * Réponse HTTP d'une résolution refusée. Aucune donnée de club, aucune
     * valeur de la requête dans la page.
     */
    public static function repondre(array $r) {
        switch ($r['statut']) {
            case self::REDIRECTION:
                header('Location: ' . $r['url'], true, 301);
                return;
            case self::INCONNU:
                self::page(404, 'Adresse inconnue', 'Aucun club n\'est servi à cette adresse.',
                    'No club is served at this address.');
                return;
            case self::DESACTIVE:
                self::page(503, 'Service indisponible', 'Ce service est momentanément indisponible.',
                    'This service is temporarily unavailable.');
                return;
            default:
                error_log('GVV Resolveur_club : ' . $r['message']);
                self::page(500, 'Erreur de configuration',
                    'Le service ne peut pas répondre : la configuration du serveur est incomplète.',
                    'The service cannot answer: the server configuration is incomplete.');
        }
    }

    private static function page($code, $titre, $fr, $en) {
        http_response_code($code);
        header('Content-Type: text/html; charset=utf-8');
        echo '<!DOCTYPE html><html lang="fr"><head><meta charset="utf-8"><title>' . $titre
            . '</title></head><body style="font-family:sans-serif;margin:3em"><h1>' . $titre
            . '</h1><p>' . $fr . '</p><p lang="en">' . $en . '</p></body></html>';
    }

    private static function ok(Contexte_club $contexte) {
        return array('statut' => self::OK, 'contexte' => $contexte);
    }

    private static function erreur($message) {
        return array('statut' => self::ERREUR, 'message' => $message);
    }
}
